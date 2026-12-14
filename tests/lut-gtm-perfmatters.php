<?php
/**
 * Test-site helper for the Perfmatters "not delayed" check.
 *
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-perfmatters.php on
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-perfmatters.php off
 *
 * "on" backs up Perfmatters' active state and options and the LUMN
 * Tracking settings, then activates Perfmatters with Delay JavaScript set
 * to "all" and turns LUMN Tracking's master switch on. "off" restores the
 * backup exactly. Test sites only; does nothing outside WP-CLI.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

$lumn_backup_key = 'lumn_ut_test_perfmatters_backup';
$lumn_mode = isset($args[0]) ? (string) $args[0] : '';
$lumn_pm_file = 'perfmatters/perfmatters.php';

if (!function_exists('activate_plugin')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

if ($lumn_mode === 'on') {
    if (get_option($lumn_backup_key, null) === null) {
        add_option($lumn_backup_key, array(
            'pm_active' => is_plugin_active($lumn_pm_file),
            'pm_options' => get_option('perfmatters_options', null),
            'tracking' => get_option('lumn_ut_tracking_settings', null),
        ), '', false);
    }

    $pm = get_option('perfmatters_options', array());
    if (!is_array($pm)) {
        $pm = array();
    }
    if (!isset($pm['assets']) || !is_array($pm['assets'])) {
        $pm['assets'] = array();
    }
    $pm['assets']['delay_js'] = '1';
    $pm['assets']['delay_js_behavior'] = 'all';
    update_option('perfmatters_options', $pm);

    if (!is_plugin_active($lumn_pm_file)) {
        activate_plugin($lumn_pm_file);
    }

    $tracking = get_option('lumn_ut_tracking_settings', array());
    if (!is_array($tracking)) {
        $tracking = array();
    }
    $tracking['master'] = true;
    update_option('lumn_ut_tracking_settings', $tracking);

    WP_CLI::success('Perfmatters delay-all and LUMN Tracking master switched on (backup saved).');
} elseif ($lumn_mode === 'off') {
    $backup = get_option($lumn_backup_key, null);
    if (!is_array($backup)) {
        WP_CLI::error('No backup found; nothing restored.');
    }

    foreach (array('pm_options' => 'perfmatters_options', 'tracking' => 'lumn_ut_tracking_settings') as $k => $opt) {
        if ($backup[$k] === null) {
            delete_option($opt);
        } else {
            update_option($opt, $backup[$k]);
        }
    }
    if (!$backup['pm_active'] && is_plugin_active($lumn_pm_file)) {
        deactivate_plugins($lumn_pm_file);
    }
    delete_option($lumn_backup_key);

    WP_CLI::success('Perfmatters and LUMN Tracking restored from backup.');
} else {
    WP_CLI::error('Pass "on" or "off".');
}
