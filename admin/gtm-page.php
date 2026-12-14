<?php
namespace Lumn\Utilities;

/**
 * Rendering for the LUMN-managed GTM container (register/gtm.php): the
 * "LUMN Tags" tab under SEO & Tracking and its Health Check row. Both are
 * shown only to company_super_admin users; everyone else gets no tab and
 * no row.
 */

const LUMN_UT_GTM_TAB = 'lumntags';

function lumn_ut_render_gtm_tags_tab() {
    if (!lumn_ut_gtm_user_has_lumn_role()) {
        return; // the tab router never sends anyone else here; belt and braces
    }

    $current = lumn_ut_gtm_get_container_id();

    echo '<h2>' . esc_html__('LUMN Tags', 'lumn-utilities') . '</h2>';
    echo '<p>' . esc_html__('LUMN manages this Google Tag Manager container for the site; only LUMN super admins can see or change it.', 'lumn-utilities') . '</p>';

    settings_errors();

    echo '<p><strong>' . esc_html__('Current container', 'lumn-utilities') . ':</strong> ';
    echo $current !== '' ? '<code>' . esc_html($current) . '</code>' : esc_html__('not set', 'lumn-utilities');
    echo '</p>';

    echo '<form method="post" action="' . esc_url(admin_url('options.php')) . '">';
    settings_fields(LUMN_UT_GTM_SETTINGS_GROUP);
    echo '<table class="form-table" role="presentation"><tbody><tr>';
    echo '<th scope="row"><label for="lumn-ut-gtm-container-id">' . esc_html__('GTM container ID', 'lumn-utilities') . '</label></th>';
    echo '<td><input type="text" class="regular-text code" id="lumn-ut-gtm-container-id" name="' . esc_attr(LUMN_UT_GTM_OPTION) . '" value="' . esc_attr($current) . '" placeholder="GTM-XXXXXXX" />';
    echo '<p class="description">' . esc_html__('"GTM-" followed by 6 to 12 uppercase letters or digits. Leave empty to remove the container from the site.', 'lumn-utilities') . '</p></td>';
    echo '</tr></tbody></table>';
    submit_button(__('Save container', 'lumn-utilities'));
    echo '</form>';

    echo '<h3>' . esc_html__('Change history', 'lumn-utilities') . '</h3>';
    $history = lumn_ut_gtm_get_history();
    if (empty($history)) {
        echo '<p>' . esc_html__('No changes recorded yet.', 'lumn-utilities') . '</p>';
        return;
    }

    echo '<table class="widefat striped"><thead><tr>';
    foreach (array(__('When', 'lumn-utilities'), __('User', 'lumn-utilities'), __('From', 'lumn-utilities'), __('To', 'lumn-utilities'), __('Via', 'lumn-utilities')) as $heading) {
        echo '<th>' . esc_html($heading) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($history as $entry) {
        $when = isset($entry['time']) ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $entry['time']) : '';
        $who = !empty($entry['user_login']) ? $entry['user_login'] : __('(no user)', 'lumn-utilities');
        $old = isset($entry['old']) && $entry['old'] !== '' ? $entry['old'] : __('(empty)', 'lumn-utilities');
        $new = isset($entry['new']) && $entry['new'] !== '' ? $entry['new'] : __('(empty)', 'lumn-utilities');
        $via = isset($entry['via']) ? $entry['via'] : '';
        echo '<tr><td>' . esc_html($when) . '</td><td>' . esc_html($who) . '</td><td><code>' . esc_html($old) . '</code></td><td><code>' . esc_html($new) . '</code></td><td>' . esc_html($via) . '</td></tr>';
    }
    echo '</tbody></table>';
}

/**
 * Health Check row, in the same shape lumn_ut_health_run_checks() uses.
 */
function lumn_ut_gtm_health_check() {
    $id = lumn_ut_gtm_get_container_id();
    return array(
        'label' => __('LUMN GTM container', 'lumn-utilities'),
        'status' => $id !== '' ? 'good' : 'info',
        'message' => $id !== ''
            /* translators: %s: GTM container ID */
            ? sprintf(__('LUMN GTM container: set (%s)', 'lumn-utilities'), $id)
            : __('LUMN GTM container: not set', 'lumn-utilities'),
        'can_verify' => true,
    );
}
