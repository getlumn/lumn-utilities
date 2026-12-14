<?php
/**
 * Smoke test for the LUMN-managed GTM container (register/gtm.php).
 *
 * Run on a test site only:  wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-smoke.php
 *
 * Restores the container ID and its history to what they were before it
 * ran. Does nothing outside WP-CLI.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

use function Lumn\Utilities\lumn_ut_gtm_get_container_id;
use function Lumn\Utilities\lumn_ut_gtm_set_container_id;
use function Lumn\Utilities\lumn_ut_gtm_get_history;
use function Lumn\Utilities\lumn_ut_gtm_guard_should_block;
use function Lumn\Utilities\lumn_ut_gtm_output_head;
use function Lumn\Utilities\lumn_ut_gtm_output_body;

$lumn_gtm_failures = 0;
$lumn_gtm_check = function ($label, $ok) use (&$lumn_gtm_failures) {
    WP_CLI::line(($ok ? 'PASS ' : 'FAIL ') . $label);
    if (!$ok) {
        $lumn_gtm_failures++;
    }
};

$orig_id = get_option('lumn_ut_gtm_container_id', null);
$orig_history = get_option('lumn_ut_gtm_container_history', null);

try {
    // Guard decision
    $lumn_gtm_check('guard blocks admin request without role', lumn_ut_gtm_guard_should_block(true, false, false, false) === true);
    $lumn_gtm_check('guard allows admin request with role', lumn_ut_gtm_guard_should_block(true, false, false, true) === false);
    $lumn_gtm_check('guard allows API inside admin request without role', lumn_ut_gtm_guard_should_block(true, false, true, false) === false);
    $lumn_gtm_check('guard allows WP-CLI', lumn_ut_gtm_guard_should_block(true, true, false, false) === false);
    $lumn_gtm_check('guard ignores non-admin requests', lumn_ut_gtm_guard_should_block(false, false, false, false) === false);

    // Set, read back, history (start from an empty history; restored below)
    delete_option('lumn_ut_gtm_container_history');
    $before = 0;
    $lumn_gtm_check('set GTM-TEST123 returns true', lumn_ut_gtm_set_container_id('GTM-TEST123') === true);
    $lumn_gtm_check('get returns GTM-TEST123', lumn_ut_gtm_get_container_id() === 'GTM-TEST123');
    $h = lumn_ut_gtm_get_history();
    $lumn_gtm_check('history newest entry is GTM-TEST123 via api', isset($h[0]) && $h[0]['new'] === 'GTM-TEST123' && $h[0]['via'] === 'api');
    $lumn_gtm_check('setting same value adds no history', lumn_ut_gtm_set_container_id('GTM-TEST123') === true && count(lumn_ut_gtm_get_history()) === $before + 1);
    $lumn_gtm_check('padded value is trimmed', lumn_ut_gtm_set_container_id('  GTM-ABC1234 ') === true && lumn_ut_gtm_get_container_id() === 'GTM-ABC1234');

    // Rejections leave the value unchanged
    foreach (array('GTM-abc123', 'GTM-12345', 'GTM-1234567890123', 'UA-123456', 'GTM-TEST 123', '<script>') as $bad) {
        $r = lumn_ut_gtm_set_container_id($bad);
        $lumn_gtm_check('rejects ' . $bad, is_wp_error($r) && lumn_ut_gtm_get_container_id() === 'GTM-ABC1234');
    }

    // Output: once only, with marker
    ob_start();
    lumn_ut_gtm_output_head();
    lumn_ut_gtm_output_head();
    lumn_ut_gtm_output_body();
    lumn_ut_gtm_output_body();
    $out = ob_get_clean();
    $lumn_gtm_check('head + body markers printed exactly twice', substr_count($out, '<!-- LUMN GTM: GTM-ABC1234 -->') === 2);
    $lumn_gtm_check('one gtm.js loader', substr_count($out, 'googletagmanager.com/gtm.js') === 1);
    $lumn_gtm_check('one noscript iframe', substr_count($out, 'googletagmanager.com/ns.html?id=GTM-ABC1234') === 1);

    // Perfmatters exclusions
    $ex = apply_filters('perfmatters_delay_js_exclusions', array());
    $lumn_gtm_check('perfmatters exclusions include all three', in_array('googletagmanager.com', $ex, true) && in_array('lumn-tracking', $ex, true) && in_array('lumnTrackingConfig', $ex, true));

    // History cap
    for ($i = 0; $i < 22; $i++) {
        lumn_ut_gtm_set_container_id(sprintf('GTM-CAP%04d', $i));
    }
    $lumn_gtm_check('history capped at 20', count(lumn_ut_gtm_get_history()) === 20);

    // Wiring: the guards are registered
    $lumn_gtm_check('pre_update guard registered on the option', has_filter('pre_update_option_lumn_ut_gtm_container_id') !== false);
    $lumn_gtm_check('pre_update guard registered on the history', has_filter('pre_update_option_lumn_ut_gtm_container_history') !== false);
    $lumn_gtm_check('settings group capability filter registered', has_filter('option_page_capability_lumn_ut_gtm_settings_group') !== false);
    $lumn_gtm_check('capability filter denies a user without the role', apply_filters('option_page_capability_lumn_ut_gtm_settings_group', 'manage_options') === 'do_not_allow');

    // Deleting is recorded
    $count = count(lumn_ut_gtm_get_history());
    delete_option('lumn_ut_gtm_container_id');
    $h = lumn_ut_gtm_get_history();
    $lumn_gtm_check('delete_option is recorded', $h[0]['new'] === '' && $h[0]['old'] === 'GTM-CAP0021');
    lumn_ut_gtm_set_container_id('GTM-CAP0021');

    // Clearing
    $lumn_gtm_check('empty clears', lumn_ut_gtm_set_container_id('') === true && lumn_ut_gtm_get_container_id() === '');
    $ex = apply_filters('perfmatters_delay_js_exclusions', array());
    $lumn_gtm_check('googletagmanager.com not excluded when no ID set', !in_array('googletagmanager.com', $ex, true));
} finally {
    // Restore without leaving test entries behind.
    if ($orig_id === null) {
        delete_option('lumn_ut_gtm_container_id');
    } else {
        update_option('lumn_ut_gtm_container_id', $orig_id);
    }
    if ($orig_history === null) {
        delete_option('lumn_ut_gtm_container_history');
    } else {
        update_option('lumn_ut_gtm_container_history', $orig_history, false);
    }
}

if ($lumn_gtm_failures > 0) {
    WP_CLI::error($lumn_gtm_failures . ' check(s) failed.');
}
WP_CLI::success('All LUMN GTM smoke checks passed.');
