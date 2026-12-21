<?php
/**
 * Test for the Contact Form 7 form tracking adapter
 * (register/form-tracking.php).
 *
 * Run on a test site only, with Contact Form 7 active:
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-cf7-form-tracking.php
 *
 * Creates two temporary forms and removes them, and restores the tracking
 * settings to what they were before it ran. Sends no email. Does nothing
 * outside WP-CLI.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

use function Lumn\Utilities\lumn_ut_form_tracking_provider_detected;
use function Lumn\Utilities\lumn_ut_form_tracking_get_contact_form_7_list;
use function Lumn\Utilities\lumn_ut_form_tracking_get_form_config;
use function Lumn\Utilities\lumn_ut_form_tracking_sanitize_config;
use function Lumn\Utilities\lumn_ut_form_tracking_forms_table_callback;
use function Lumn\Utilities\lumn_ut_health_check_form_configuration;
use function Lumn\Utilities\lumn_ut_tracking_default_settings;

$lumn_cf7_failures = 0;
$lumn_cf7_check = function ($label, $ok) use (&$lumn_cf7_failures) {
    WP_CLI::line(($ok ? 'PASS ' : 'FAIL ') . $label);
    if (!$ok) {
        $lumn_cf7_failures++;
    }
};

if (!class_exists('WPCF7_ContactForm')) {
    WP_CLI::error('Contact Form 7 must be active to run this test.');
}

// WP-CLI has already sent output, so the relay can't set its cookie here.
// lumn_ut_form_tracking_submit() resolves the form's location last, just
// before relaying, so watching that lookup shows whether a submission got
// past every opt-in level. It does not check the event itself: submit a
// form in a browser for that (docs/TRACKING.md, "Form tracking (Step 3)"
// under manual testing).
$lumn_cf7_reached = 0;
$lumn_cf7_watch = function ($value) use (&$lumn_cf7_reached) {
    $lumn_cf7_reached++;
    return $value;
};

$option_names = array('lumn_ut_tracking_settings', 'lumn_ut_form_tracking_config', 'lumn_ut_tracking_last_modified', 'lumn_ut_maintenance_cf7_daily', 'lumn_ut_maintenance_cf7_since');
$originals = array();
foreach ($option_names as $name) {
    $originals[$name] = get_option($name, null);
}
$form_ids = array();

try {
    $make_form = function ($title) use (&$form_ids) {
        $form = WPCF7_ContactForm::get_template(array('title' => $title));
        $form->save();
        $form_ids[] = $form->id();
        return $form;
    };
    $tracked = $make_form('Request an Appointment');
    $untracked = $make_form('Newsletter');

    $defaults = lumn_ut_tracking_default_settings();
    $lumn_cf7_check('provider setting exists and defaults to off', array_key_exists('form_tracking_contact_form_7', $defaults) && $defaults['form_tracking_contact_form_7'] === false);
    $lumn_cf7_check('Contact Form 7 is detected', lumn_ut_form_tracking_provider_detected('contact_form_7') === true);
    $lumn_cf7_check('submission hook is registered', has_action('wpcf7_mail_sent', 'Lumn\Utilities\lumn_ut_form_tracking_handle_contact_form_7_submission') !== false);

    $names = array_column(lumn_ut_form_tracking_get_contact_form_7_list(), 'name', 'id');
    $lumn_cf7_check('forms are listed by ID and title', ($names[$tracked->id()] ?? '') === 'Request an Appointment' && ($names[$untracked->id()] ?? '') === 'Newsletter');

    $blank = $make_form('Blank');
    wp_update_post(array('ID' => $blank->id(), 'post_title' => ''));
    $names = array_column(lumn_ut_form_tracking_get_contact_form_7_list(), 'name', 'id');
    $lumn_cf7_check('untitled form falls back to "Form {id}"', ($names[$blank->id()] ?? '') === 'Form ' . $blank->id());

    $key = 'contact_form_7:' . $tracked->id();
    $clean = lumn_ut_form_tracking_sanitize_config(array($key => array('enabled' => '1', 'form_type' => 'appointment', 'location_id' => 'lumn-test')));
    $lumn_cf7_check('per-form settings survive saving', !empty($clean[$key]['enabled']) && $clean[$key]['form_type'] === 'appointment');

    update_option('lumn_ut_form_tracking_config', array());
    $lumn_cf7_check('a new form is off by default', lumn_ut_form_tracking_get_form_config('contact_form_7', $tracked->id())['enabled'] === false);

    ob_start();
    lumn_ut_form_tracking_forms_table_callback();
    $table = ob_get_clean();
    $lumn_cf7_check('Tracked Forms table shows Contact Form 7 forms', strpos($table, '<h4>Contact Form 7</h4>') !== false && strpos($table, '[' . $key . '][enabled]') !== false);

    $issues = implode("\n", lumn_ut_health_check_form_configuration());
    $lumn_cf7_check('Health Check flags an unconfigured form', strpos($issues, '"Request an Appointment" (ID ' . $tracked->id() . ', Contact Form 7)') !== false);

    // Opt-in chain, driven through CF7's own hook.
    add_filter('option_lumn_ut_locations', $lumn_cf7_watch);
    add_filter('default_option_lumn_ut_locations', $lumn_cf7_watch);
    $send = function ($form) use (&$lumn_cf7_reached) {
        $lumn_cf7_reached = 0;
        do_action('wpcf7_mail_sent', $form);
        return $lumn_cf7_reached > 0;
    };
    $on = array('master' => true, 'form_tracking' => true, 'form_tracking_contact_form_7' => true);
    update_option('lumn_ut_form_tracking_config', $clean);

    foreach (array('master' => 'tracking', 'form_tracking' => 'Form Tracking', 'form_tracking_contact_form_7' => 'provider') as $level => $label) {
        update_option('lumn_ut_tracking_settings', array_merge($on, array($level => false)));
        $lumn_cf7_check($label . ' off: submission is stopped', $send($tracked) === false);
    }

    update_option('lumn_ut_tracking_settings', $on);
    $lumn_cf7_check('form not enabled: submission is stopped', $send($untracked) === false);
    $lumn_cf7_check('form enabled: submission passes every opt-in level', $send($tracked) === true);
    $lumn_cf7_check('an unexpected argument is ignored', $send(null) === false);
} finally {
    remove_filter('option_lumn_ut_locations', $lumn_cf7_watch);
    remove_filter('default_option_lumn_ut_locations', $lumn_cf7_watch);
    foreach ($form_ids as $id) {
        wp_delete_post($id, true);
    }
    foreach ($originals as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value);
        }
    }
}

if ($lumn_cf7_failures > 0) {
    WP_CLI::error($lumn_cf7_failures . ' check(s) failed.');
}
WP_CLI::success('All LUMN Contact Form 7 tracking checks passed.');
