<?php
/**
 * Test for the PHP side of appointment link matching: the URL list handed
 * to the browser, the /lumn-social-url-appointments/ redirect
 * (register/redirects.php) and the Appointments field's help text. The
 * comparison itself only exists in JavaScript - see
 * tests/lut-appointment-url-matching.js.
 *
 * Run on a test site only:
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-appointment-url-settings.php
 *
 * Restores the Appointments URL to what it was. Does nothing outside WP-CLI.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

use function Lumn\Utilities\lumn_ut_tracking_known_appointment_urls;
use function Lumn\Utilities\lumn_ut_social_url_redirects;
use function Lumn\Utilities\lumn_ut_register_utilities_fields;

$lumn_appt_failures = 0;
$lumn_appt_check = function ($label, $ok) use (&$lumn_appt_failures) {
    WP_CLI::line(($ok ? 'PASS ' : 'FAIL ') . $label);
    if (!$ok) {
        $lumn_appt_failures++;
    }
};

// Where the redirect would send the visitor. The handler exits right after
// wp_redirect(), so stop it there with an exception instead.
$lumn_appt_redirect_target = function ($request_uri) {
    $stop = function ($location, $status) {
        throw new RuntimeException($status . ' ' . $location);
    };
    $previous = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : null;
    $_SERVER['REQUEST_URI'] = $request_uri;
    add_filter('wp_redirect', $stop, 1, 2);
    $result = '';
    try {
        lumn_ut_social_url_redirects();
    } catch (RuntimeException $e) {
        $result = $e->getMessage();
    }
    remove_filter('wp_redirect', $stop, 1);
    $_SERVER['REQUEST_URI'] = $previous;
    return $result;
};

$lumn_appt_option = 'lumn_social_url_appointments';
$lumn_appt_original = get_option($lumn_appt_option, null);

try {
    require_once ABSPATH . 'wp-admin/includes/admin.php';
    lumn_ut_register_utilities_fields();

    foreach (array('/contact/#appointment', '/contact/?book=1', '/request-an-appointment/') as $url) {
        update_option($lumn_appt_option, $url);
        $known = lumn_ut_tracking_known_appointment_urls();
        $lumn_appt_check($url . ' is saved and sent to the browser unchanged', in_array($url, $known, true));
        $lumn_appt_check($url . ' also lists the redirect link', in_array(home_url('/lumn-social-url-appointments/'), $known, true));
        $lumn_appt_check($url . ' is where the redirect goes, whole', $lumn_appt_redirect_target('/lumn-social-url-appointments/') === '301 ' . $url);
    }

    $lumn_appt_help = function ($option) {
        global $wp_settings_fields;
        $field = $wp_settings_fields['lumn_ut_shortcode_settings']['lumn_ut_social_section'][$option];
        ob_start();
        call_user_func($field['callback'], $field['args']);
        return ob_get_clean();
    };
    $lumn_appt_check('the Appointments field explains adding "#something"', strpos($lumn_appt_help($lumn_appt_option), '#something') !== false);
    $lumn_appt_check('the Payments field does not', strpos($lumn_appt_help('lumn_social_url_payments'), '#something') === false);
} finally {
    if ($lumn_appt_original === null) {
        delete_option($lumn_appt_option);
    } else {
        update_option($lumn_appt_option, $lumn_appt_original);
    }
}

if ($lumn_appt_failures) {
    WP_CLI::error($lumn_appt_failures . ' check(s) failed.');
}
WP_CLI::success('All checks passed.');
