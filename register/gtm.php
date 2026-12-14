<?php
namespace Lumn\Utilities;

/**
 * LUMN-managed Google Tag Manager container (5.10.0).
 *
 * LUMN installs its own GTM container (LUMN Fleet or LUMN CMO) on every
 * hosted client site. This file owns that one setting: validation, the
 * PHP API the /ga4-setup skill calls (through Novamira or WP-CLI), a
 * short change history, the guards that stop anyone without the
 * company_super_admin role changing it from wp-admin, the front-end
 * snippet output, and Perfmatters delay exclusions.
 *
 * This is separate from LUMN Tracking (register/tracking*.php): that
 * layer only ever pushes events to an existing data layer and never
 * injects GTM. Nothing here changes any LUMN Tracking setting or event.
 *
 * Rendering (the "LUMN Tags" tab and the Health Check row) lives in
 * admin/gtm-page.php. Loaded after register/dev-notes.php, whose
 * LUMN_UT_DEV_NOTES_ROLE constant ('company_super_admin') is reused here.
 */

const LUMN_UT_GTM_OPTION = 'lumn_ut_gtm_container_id';
const LUMN_UT_GTM_HISTORY_OPTION = 'lumn_ut_gtm_container_history';
const LUMN_UT_GTM_SETTINGS_GROUP = 'lumn_ut_gtm_settings_group';
const LUMN_UT_GTM_HISTORY_LIMIT = 20;
const LUMN_UT_GTM_ID_PATTERN = '/^GTM-[A-Z0-9]{6,12}$/';

// ---------------------------------------------------------------------
// Role check
// ---------------------------------------------------------------------

/**
 * True when the user (default: current user) holds the company_super_admin
 * role. Checked by role, not capability, because the requirement is the
 * role itself: an ordinary administrator must never pass.
 */
function lumn_ut_gtm_user_has_lumn_role($user = null) {
    if (!$user instanceof \WP_User) {
        $user = wp_get_current_user();
    }
    if (!$user || !$user->exists()) {
        return false;
    }
    return in_array(LUMN_UT_DEV_NOTES_ROLE, (array) $user->roles, true);
}

// ---------------------------------------------------------------------
// Validation and API
// ---------------------------------------------------------------------

/**
 * Returns the trimmed ID ('' allowed, meaning "not set"), or a WP_Error.
 */
function lumn_ut_gtm_validate_container_id($id) {
    if (!is_string($id)) {
        return new \WP_Error('lumn_ut_gtm_invalid', __('The GTM container ID must be text.', 'lumn-utilities'));
    }
    $id = trim($id);
    if ($id === '' || preg_match(LUMN_UT_GTM_ID_PATTERN, $id)) {
        return $id;
    }
    return new \WP_Error(
        'lumn_ut_gtm_invalid',
        __('The GTM container ID must be empty, or "GTM-" followed by 6 to 12 uppercase letters or digits (for example GTM-AB12CD3).', 'lumn-utilities')
    );
}

function lumn_ut_gtm_get_container_id() {
    $value = get_option(LUMN_UT_GTM_OPTION, '');
    if (!is_string($value) || !preg_match(LUMN_UT_GTM_ID_PATTERN, $value)) {
        return '';
    }
    return $value;
}

/**
 * Validates and saves the container ID. Works from WP-CLI and from code
 * run as any user (the /ga4-setup skill calls it through Novamira), so it
 * deliberately bypasses the wp-admin role guard below.
 *
 * @return true|\WP_Error
 */
function lumn_ut_gtm_set_container_id($id) {
    $clean = lumn_ut_gtm_validate_container_id($id);
    if (is_wp_error($clean)) {
        return $clean;
    }

    lumn_ut_gtm_api_flag(true);
    try {
        update_option(LUMN_UT_GTM_OPTION, $clean, true);
    } finally {
        lumn_ut_gtm_api_flag(false);
    }

    if (get_option(LUMN_UT_GTM_OPTION, '') !== $clean) {
        return new \WP_Error('lumn_ut_gtm_not_saved', __('The GTM container ID could not be saved.', 'lumn-utilities'));
    }
    return true;
}

/**
 * Tracks whether lumn_ut_gtm_set_container_id() is mid-save. Call with a
 * bool to set it, with no argument to read it.
 */
function lumn_ut_gtm_api_flag($set = null) {
    static $active = false;
    if ($set !== null) {
        $active = (bool) $set;
    }
    return $active;
}

// ---------------------------------------------------------------------
// Settings registration and save guards
// ---------------------------------------------------------------------

function lumn_ut_gtm_register_setting() {
    register_setting(LUMN_UT_GTM_SETTINGS_GROUP, LUMN_UT_GTM_OPTION, array(
        'type' => 'string',
        'default' => '',
        'show_in_rest' => false,
        'sanitize_callback' => 'Lumn\Utilities\lumn_ut_gtm_sanitize_setting',
    ));
}
add_action('admin_init', 'Lumn\Utilities\lumn_ut_gtm_register_setting');

/**
 * Settings API sanitize callback (wp-admin form). A bad value is rejected
 * with an admin error and the stored value kept.
 */
function lumn_ut_gtm_sanitize_setting($value) {
    $clean = lumn_ut_gtm_validate_container_id($value);
    if (is_wp_error($clean)) {
        add_settings_error(LUMN_UT_GTM_OPTION, 'lumn_ut_gtm_invalid', $clean->get_error_message(), 'error');
        return lumn_ut_gtm_get_container_id();
    }
    return $clean;
}

/**
 * options.php checks this capability before saving anything in the group.
 * Only company_super_admin users get a capability they hold.
 */
function lumn_ut_gtm_option_page_capability($capability) {
    return lumn_ut_gtm_user_has_lumn_role() ? 'read' : 'do_not_allow';
}
add_filter('option_page_capability_' . LUMN_UT_GTM_SETTINGS_GROUP, 'Lumn\Utilities\lumn_ut_gtm_option_page_capability');

/**
 * Pure decision for the pre_update guard, kept separate so it can be
 * tested without a real wp-admin request.
 */
function lumn_ut_gtm_guard_should_block($is_admin_request, $is_cli, $in_api, $user_has_role) {
    if ($in_api || $is_cli) {
        return false;
    }
    return $is_admin_request && !$user_has_role;
}

/**
 * Second line of defence for any wp-admin route other than the settings
 * group (another plugin's form, a crafted request): keep the old value.
 */
function lumn_ut_gtm_pre_update_guard($value, $old_value) {
    $block = lumn_ut_gtm_guard_should_block(
        is_admin() && !wp_doing_cron(),
        defined('WP_CLI') && WP_CLI,
        lumn_ut_gtm_api_flag(),
        lumn_ut_gtm_user_has_lumn_role()
    );
    return $block ? $old_value : $value;
}
add_filter('pre_update_option_' . LUMN_UT_GTM_OPTION, 'Lumn\Utilities\lumn_ut_gtm_pre_update_guard', 10, 2);
// The history is guarded the same way, so a blocked user can't wipe or
// rewrite the record of changes (e.g. via options.php?option_page=options).
add_filter('pre_update_option_' . LUMN_UT_GTM_HISTORY_OPTION, 'Lumn\Utilities\lumn_ut_gtm_pre_update_guard', 10, 2);

/**
 * add_option() has no pre_ filter, so a first-ever write from admin-side
 * code would skip the guard above. sanitize_option_* runs on both the add
 * and update paths; late priority so it sees the Settings API's result.
 */
function lumn_ut_gtm_sanitize_guard($value, $option, $original_value = null) {
    $block = lumn_ut_gtm_guard_should_block(
        is_admin() && !wp_doing_cron(),
        defined('WP_CLI') && WP_CLI,
        lumn_ut_gtm_api_flag(),
        lumn_ut_gtm_user_has_lumn_role()
    );
    if (!$block) {
        return $value;
    }
    return $option === LUMN_UT_GTM_HISTORY_OPTION ? lumn_ut_gtm_get_history() : lumn_ut_gtm_get_container_id();
}
add_filter('sanitize_option_' . LUMN_UT_GTM_OPTION, 'Lumn\Utilities\lumn_ut_gtm_sanitize_guard', 99, 3);
add_filter('sanitize_option_' . LUMN_UT_GTM_HISTORY_OPTION, 'Lumn\Utilities\lumn_ut_gtm_sanitize_guard', 99, 3);

// ---------------------------------------------------------------------
// Change history
// ---------------------------------------------------------------------

function lumn_ut_gtm_get_history() {
    $history = get_option(LUMN_UT_GTM_HISTORY_OPTION, array());
    return is_array($history) ? $history : array();
}

function lumn_ut_gtm_record_change($old, $new) {
    $old = is_string($old) ? $old : '';
    $new = is_string($new) ? $new : '';
    if ($old === $new) {
        return;
    }

    $user = wp_get_current_user();
    if (lumn_ut_gtm_api_flag()) {
        $via = 'api';
    } elseif (defined('WP_CLI') && WP_CLI) {
        $via = 'wp-cli';
    } elseif (is_admin()) {
        $via = 'admin';
    } else {
        $via = 'other';
    }

    $entry = array(
        'time' => time(),
        'user_id' => $user ? (int) $user->ID : 0,
        'user_login' => ($user && $user->exists()) ? $user->user_login : '',
        'old' => $old,
        'new' => $new,
        'via' => $via,
    );

    $history = lumn_ut_gtm_get_history();
    array_unshift($history, $entry);
    $history = array_slice($history, 0, LUMN_UT_GTM_HISTORY_LIMIT);
    update_option(LUMN_UT_GTM_HISTORY_OPTION, $history, false);

    // Also write to the Activity Log plugin when it's active.
    if (function_exists('aal_insert_log')) {
        aal_insert_log(array(
            'action' => 'updated',
            'object_type' => 'Options',
            'object_subtype' => '',
            'object_name' => sprintf('%s: %s → %s', LUMN_UT_GTM_OPTION, $old === '' ? '(empty)' : $old, $new === '' ? '(empty)' : $new),
            'object_id' => 0,
        ));
    }
}

function lumn_ut_gtm_on_update($old_value, $value) {
    lumn_ut_gtm_record_change($old_value, $value);
}
add_action('update_option_' . LUMN_UT_GTM_OPTION, 'Lumn\Utilities\lumn_ut_gtm_on_update', 10, 2);

// First-ever save goes through add_option(), not update_option().
function lumn_ut_gtm_on_add($option, $value) {
    lumn_ut_gtm_record_change('', $value);
}
add_action('add_option_' . LUMN_UT_GTM_OPTION, 'Lumn\Utilities\lumn_ut_gtm_on_add', 10, 2);

// delete_option() can't be blocked by a filter, but it is recorded.
function lumn_ut_gtm_on_delete($option) {
    if ($option === LUMN_UT_GTM_OPTION) {
        lumn_ut_gtm_record_change(lumn_ut_gtm_get_container_id(), '');
    }
}
add_action('delete_option', 'Lumn\Utilities\lumn_ut_gtm_on_delete');

// ---------------------------------------------------------------------
// Front-end output
// ---------------------------------------------------------------------

function lumn_ut_gtm_should_output() {
    if (lumn_ut_gtm_get_container_id() === '') {
        return false;
    }
    if (is_admin() || is_feed() || is_customize_preview()) {
        return false;
    }
    if ((defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()) {
        return false;
    }
    // wp-login.php never fires wp_head, but be explicit.
    if (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php') {
        return false;
    }
    return true;
}

function lumn_ut_gtm_output_head() {
    static $printed = false;
    if ($printed || !lumn_ut_gtm_should_output()) {
        return;
    }
    $printed = true;
    $id = lumn_ut_gtm_get_container_id();

    echo "\n<!-- LUMN GTM: " . esc_html($id) . " -->\n";
    echo "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':\n"
        . "new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],\n"
        . "j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=\n"
        . "'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);\n"
        . "})(window,document,'script','dataLayer','" . esc_js($id) . "');</script>\n";
}
add_action('wp_head', 'Lumn\Utilities\lumn_ut_gtm_output_head', 1);

function lumn_ut_gtm_output_body() {
    static $printed = false;
    if ($printed || !lumn_ut_gtm_should_output()) {
        return;
    }
    $printed = true;
    $id = lumn_ut_gtm_get_container_id();

    echo "\n<!-- LUMN GTM: " . esc_html($id) . " -->\n";
    echo '<noscript><iframe src="' . esc_url('https://www.googletagmanager.com/ns.html?id=' . $id) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
}
add_action('wp_body_open', 'Lumn\Utilities\lumn_ut_gtm_output_body', 1);

// ---------------------------------------------------------------------
// Perfmatters: never delay GTM or LUMN tracking
// ---------------------------------------------------------------------

/**
 * perfmatters_delay_js_exclusions (https://perfmatters.io/docs/filters/)
 * adds strings matched against a script's src or inline content. This
 * only filters the list at run time; Perfmatters' saved settings are
 * never touched.
 *
 * googletagmanager.com is added only when a LUMN container is set, so a
 * site without one keeps whatever delay behavior it already chose for
 * its own GTM.
 */
function lumn_ut_gtm_perfmatters_exclusions($exclusions) {
    if (!is_array($exclusions)) {
        $exclusions = array();
    }
    $add = array('lumn-tracking', 'lumnTrackingConfig');
    if (lumn_ut_gtm_get_container_id() !== '') {
        $add[] = 'googletagmanager.com';
    }
    foreach ($add as $needle) {
        if (!in_array($needle, $exclusions, true)) {
            $exclusions[] = $needle;
        }
    }
    return $exclusions;
}
add_filter('perfmatters_delay_js_exclusions', 'Lumn\Utilities\lumn_ut_gtm_perfmatters_exclusions');
