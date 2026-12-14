<?php
/**
 * Test helper: calls the public API from WP-CLI with one argument.
 *
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-set.php GTM-TEST123
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-set.php clear
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-set.php show
 *
 * "clear" passes an empty string (removes the container); "show" only
 * reads the current value and history. Does nothing outside WP-CLI.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

$lumn_gtm_arg = isset($args[0]) ? (string) $args[0] : 'show';

if ($lumn_gtm_arg !== 'show') {
    $lumn_gtm_value = $lumn_gtm_arg === 'clear' ? '' : $lumn_gtm_arg;
    $lumn_gtm_result = \Lumn\Utilities\lumn_ut_gtm_set_container_id($lumn_gtm_value);
    if (is_wp_error($lumn_gtm_result)) {
        WP_CLI::line('lumn_ut_gtm_set_container_id(' . var_export($lumn_gtm_value, true) . ') => WP_Error ' . $lumn_gtm_result->get_error_code() . ': ' . $lumn_gtm_result->get_error_message());
    } else {
        WP_CLI::line('lumn_ut_gtm_set_container_id(' . var_export($lumn_gtm_value, true) . ') => ' . var_export($lumn_gtm_result, true));
    }
}

WP_CLI::line('lumn_ut_gtm_get_container_id() => ' . var_export(\Lumn\Utilities\lumn_ut_gtm_get_container_id(), true));
foreach (array_slice(\Lumn\Utilities\lumn_ut_gtm_get_history(), 0, 5) as $lumn_gtm_entry) {
    WP_CLI::line(sprintf(
        'history: %s user=%s %s -> %s via %s',
        gmdate('Y-m-d H:i:s', (int) $lumn_gtm_entry['time']) . 'Z',
        $lumn_gtm_entry['user_login'] !== '' ? $lumn_gtm_entry['user_login'] : '(none)',
        $lumn_gtm_entry['old'] !== '' ? $lumn_gtm_entry['old'] : '(empty)',
        $lumn_gtm_entry['new'] !== '' ? $lumn_gtm_entry['new'] : '(empty)',
        $lumn_gtm_entry['via']
    ));
}
