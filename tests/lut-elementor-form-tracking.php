<?php
/**
 * Test for the Elementor Pro form tracking adapter
 * (register/form-tracking-elementor.php).
 *
 * Run on a test site only, with Elementor Pro active:
 *   wp eval-file wp-content/plugins/lumn-utilities/tests/lut-elementor-form-tracking.php
 *
 * Creates temporary drafts and removes them, and restores the tracking
 * settings to what they were before it ran. Sends no email. Does nothing
 * outside WP-CLI.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}

use function Lumn\Utilities\lumn_ut_form_tracking_get_elementor_forms_list;
use function Lumn\Utilities\lumn_ut_form_tracking_elementor_resolve_form;
use function Lumn\Utilities\lumn_ut_form_tracking_provider_detected;
use function Lumn\Utilities\lumn_ut_form_tracking_sanitize_config;
use function Lumn\Utilities\lumn_ut_form_tracking_forms_table_callback;
use function Lumn\Utilities\lumn_ut_health_check_form_configuration;
use function Lumn\Utilities\lumn_ut_tracking_default_settings;

$lumn_el_failures = 0;
$lumn_el_check = function ($label, $ok) use (&$lumn_el_failures) {
    WP_CLI::line(($ok ? 'PASS ' : 'FAIL ') . $label);
    if (!$ok) {
        $lumn_el_failures++;
    }
};

if (!defined('ELEMENTOR_PRO_VERSION')) {
    WP_CLI::error('Elementor Pro must be active to run this test.');
}

// WP-CLI has already sent output, so the relay can't set its cookie here.
// lumn_ut_form_tracking_submit() resolves the form's location last, just
// before relaying, so watching that lookup shows whether a submission got
// past every opt-in level. It does not check the event itself: submit a
// form in a browser for that (docs/TRACKING.md, "Form tracking (Step 3)"
// under manual testing).
$lumn_el_reached = 0;
$lumn_el_watch = function ($value) use (&$lumn_el_reached) {
    $lumn_el_reached++;
    return $value;
};

// Stand-in for Elementor's Form_Record. Any read of the submitted fields
// is a failure.
class Lumn_Test_Elementor_Record {
    public $settings;
    public function __construct($settings) {
        $this->settings = $settings;
    }
    public function get_form_settings($key) {
        return $this->settings[$key] ?? null;
    }
    public function __call($method, $args) {
        throw new Exception('Submitted data was read: ' . $method);
    }
}

$option_names = array('lumn_ut_tracking_settings', 'lumn_ut_form_tracking_config', 'lumn_ut_tracking_last_modified');
$originals = array();
foreach ($option_names as $name) {
    $originals[$name] = get_option($name, null);
}
$post_ids = array();

try {
    $make = function ($title, $data, $args = array(), $template_type = '') use (&$post_ids) {
        $id = wp_insert_post(array_merge(array('post_type' => 'page', 'post_status' => 'draft', 'post_title' => $title), $args));
        $post_ids[] = $id;
        update_post_meta($id, '_elementor_data', wp_slash(is_string($data) ? $data : wp_json_encode($data)));
        if ($template_type !== '') {
            update_post_meta($id, '_elementor_template_type', $template_type);
        }
        return $id;
    };
    $wrap = function ($element) {
        return array(array('id' => 'aaa0001', 'elType' => 'container', 'settings' => array(), 'elements' => array(array('id' => 'aaa0002', 'elType' => 'container', 'settings' => array(), 'elements' => array($element)))));
    };
    $classic = function ($id, $settings) {
        return array('id' => $id, 'elType' => 'widget', 'widgetType' => 'form', 'settings' => $settings, 'elements' => array());
    };
    $atomic = function ($id, $name) {
        return array('id' => $id, 'elType' => 'e-form', 'settings' => array('form-name' => $name), 'elements' => array());
    };

    $page = $make('LUMN Contact', $wrap($classic('7000001', array('form_name' => 'Request an Appointment'))));
    $make('LUMN Contact Copy', $wrap($classic('7000001', array('form_name' => 'Request an Appointment'))));
    $make('LUMN Unnamed', $wrap($classic('f000002', array())));
    $make('LUMN Atomic', $wrap($atomic('f000003', array('$$type' => 'string', 'value' => 'Atomic Contact'))));
    $make('LUMN Dynamic', $wrap($atomic('f000004', array('$$type' => 'dynamic', 'value' => array('name' => 'request-parameter')))));
    $make('LUMN Popup', $wrap($classic('f000005', array('form_name' => 'Popup form'))), array('post_type' => 'elementor_library'), 'popup');
    $template = $make('LUMN Global', array($classic('f000006', array('form_name' => 'Global form'))), array('post_type' => 'elementor_library'), 'widget');
    $global_page = $make('LUMN Global Page', $wrap(array('id' => 'f000007', 'elType' => 'widget', 'widgetType' => 'global', 'templateID' => $template, 'settings' => array(), 'elements' => array())));
    $make('LUMN Trashed', $wrap($classic('f000008', array('form_name' => 'Trashed'))), array('post_status' => 'trash'));
    $make('LUMN Broken', '[{"id":"f000009","widgetType":"form"');

    $defaults = lumn_ut_tracking_default_settings();
    $lumn_el_check('provider setting exists and defaults to off', array_key_exists('form_tracking_elementor_forms', $defaults) && $defaults['form_tracking_elementor_forms'] === false);
    $lumn_el_check('Elementor Pro is detected', lumn_ut_form_tracking_provider_detected('elementor_forms') === true);
    $lumn_el_check('classic and Atomic submission hooks are registered', has_action('elementor_pro/forms/new_record') && has_action('wp_ajax_nopriv_elementor_pro_atomic_forms_send_form') && has_action('wp_ajax_elementor_pro_atomic_forms_send_form'));

    $list = array_column(lumn_ut_form_tracking_get_elementor_forms_list(), null, 'id');
    $lumn_el_check('nested classic form is listed by name', ($list['7000001']['name'] ?? '') === 'Request an Appointment' && $list['7000001']['id'] === '7000001');
    $lumn_el_check('copied pages share one entry that names both', ($list['7000001']['where'] ?? array()) === array('LUMN Contact', 'LUMN Contact Copy'));
    $lumn_el_check('form left at Elementor\'s default name', ($list['f000002']['name'] ?? '') === 'New Form');
    $lumn_el_check('Atomic form is listed by name', ($list['f000003']['name'] ?? '') === 'Atomic Contact');
    $lumn_el_check('dynamic form name is not used', ($list['f000004']['name'] ?? '') === 'Form f000004');
    $lumn_el_check('popup form says it is in a popup', ($list['f000005']['where'] ?? array()) === array('Popup: LUMN Popup'));
    $lumn_el_check('global widget is listed once, from its template', isset($list['f000006']) && !isset($list['f000007']));
    $lumn_el_check('global widget on a page resolves to its template\'s form', lumn_ut_form_tracking_elementor_resolve_form($global_page, 'f000007') === array('id' => 'f000006', 'name' => 'Global form'));
    $lumn_el_check('trashed and malformed pages are skipped', !isset($list['f000008']) && !isset($list['f000009']));

    $key = 'elementor_forms:7000001';
    $clean = lumn_ut_form_tracking_sanitize_config(array(
        $key => array('enabled' => '1', 'form_type' => 'appointment', 'location_id' => 'lumn-test'),
        'elementor_forms:f000006' => array('enabled' => '1', 'form_type' => 'contact', 'location_id' => 'lumn-test'),
    ));
    $lumn_el_check('per-form settings survive saving', !empty($clean[$key]['enabled']) && $clean[$key]['form_type'] === 'appointment');

    update_option('lumn_ut_form_tracking_config', array());
    ob_start();
    lumn_ut_form_tracking_forms_table_callback();
    $table = ob_get_clean();
    $lumn_el_check('Tracked Forms shows the form and its pages', strpos($table, '[' . $key . '][enabled]') !== false && strpos($table, 'On: LUMN Contact, LUMN Contact Copy') !== false);
    $lumn_el_check('Health Check flags an unconfigured form', strpos(implode("\n", lumn_ut_health_check_form_configuration()), '(ID 7000001, Elementor Pro Forms)') !== false);

    // Opt-in chain and success check, called the way Elementor calls them.
    add_filter('option_lumn_ut_locations', $lumn_el_watch);
    add_filter('default_option_lumn_ut_locations', $lumn_el_watch);
    $send = function ($post_id, $element_id, $success = true, $form_post_id = null) use (&$lumn_el_reached) {
        $lumn_el_reached = 0;
        Lumn\Utilities\lumn_ut_form_tracking_handle_elementor_classic_submission(
            new Lumn_Test_Elementor_Record(array('id' => $element_id, 'edit_post_id' => $post_id, 'form_post_id' => $form_post_id ?? $post_id, 'form_name' => 'resolved name')),
            (object) array('is_success' => $success)
        );
        return $lumn_el_reached > 0;
    };
    $on = array('master' => true, 'form_tracking' => true, 'form_tracking_elementor_forms' => true);
    update_option('lumn_ut_form_tracking_config', $clean);
    foreach (array('master' => 'tracking', 'form_tracking' => 'Form Tracking', 'form_tracking_elementor_forms' => 'provider') as $level => $label) {
        update_option('lumn_ut_tracking_settings', array_merge($on, array($level => false)));
        $lumn_el_check($label . ' off: submission is stopped', $send($page, '7000001') === false);
    }
    update_option('lumn_ut_tracking_settings', $on);
    $lumn_el_check('form not enabled: submission is stopped', $send($post_ids[2], 'f000002') === false);
    $lumn_el_check('failed action: submission is stopped', $send($page, '7000001', false) === false);
    $lumn_el_check('form enabled: submission passes every opt-in level', $send($page, '7000001') === true);
    $lumn_el_check('global widget submission passes', $send($global_page, 'f000007', true, $template) === true);

    // Atomic Form: Elementor echoes its JSON response, then wp_die() asks
    // for the handler. Both must come through unchanged.
    $send_atomic = function ($post_id, $element_id, $response) use (&$lumn_el_reached) {
        $lumn_el_reached = 0;
        $_POST = array('post_id' => (string) $post_id, 'form_id' => $element_id, 'form_name' => 'posted name', 'form_fields' => array(array('id' => 'x', 'value' => 'typed')));
        ob_start();
        $level = ob_get_level();
        Lumn\Utilities\lumn_ut_form_tracking_watch_elementor_atomic_submission();
        echo $response;
        $handler = apply_filters('wp_die_ajax_handler', '_ajax_wp_die_handler');
        while (ob_get_level() > $level) {
            ob_end_flush();
        }
        $sent = ob_get_clean();
        $_POST = array();
        return array($lumn_el_reached > 0, $sent === $response && $handler === '_ajax_wp_die_handler' && !has_filter('wp_die_ajax_handler', 'Lumn\Utilities\lumn_ut_form_tracking_finish_elementor_atomic_submission'));
    };
    $atomic_page = $post_ids[3];
    update_option('lumn_ut_form_tracking_config', array('elementor_forms:f000003' => array('enabled' => true, 'form_type' => 'contact', 'location_id' => 'lumn-test')));
    $lumn_el_check('Atomic success: passes every opt-in level, response unchanged', $send_atomic($atomic_page, 'f000003', '{"success":true,"data":{}}') === array(true, true));
    $lumn_el_check('Atomic error: submission is stopped, response unchanged', $send_atomic($atomic_page, 'f000003', '{"success":false,"data":{}}') === array(false, true));
    $lumn_el_check('Atomic unreadable response: submission is stopped, response unchanged', $send_atomic($atomic_page, 'f000003', 'oops {') === array(false, true));
    $lumn_el_check('Atomic form not enabled: submission is stopped', $send_atomic($post_ids[4], 'f000004', '{"success":true}') === array(false, true));

    // A Component supplies its inner elements through Elementor's filter,
    // with hashed IDs.
    $component_page = $make('LUMN Component Page', $wrap(array('id' => 'f000010', 'elType' => 'widget', 'widgetType' => 'e-component', 'settings' => array(), 'elements' => array())));
    $inner = array_merge($atomic('hashed1', array('$$type' => 'string', 'value' => 'Atomic Contact')), array('origin_id' => 'f000003'));
    $component_filter = function ($elements, $element) use ($inner) {
        return ($element['id'] ?? '') === 'f000010' ? array($inner) : $elements;
    };
    add_filter('elementor/utils/find_element_recursive/inner_elements', $component_filter, 10, 2);
    $lumn_el_check('form inside a Component is tracked under its own ID', $send_atomic($component_page, 'hashed1', '{"success":true}') === array(true, true));
    remove_filter('elementor/utils/find_element_recursive/inner_elements', $component_filter, 10);

    $lumn_el_check('unknown form is ignored', $send($page, 'nope') === false);
} finally {
    remove_filter('option_lumn_ut_locations', $lumn_el_watch);
    remove_filter('default_option_lumn_ut_locations', $lumn_el_watch);
    foreach ($post_ids as $id) {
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

if ($lumn_el_failures > 0) {
    WP_CLI::error($lumn_el_failures . ' check(s) failed.');
}
WP_CLI::success('All LUMN Elementor form tracking checks passed.');
