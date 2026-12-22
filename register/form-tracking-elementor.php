<?php
namespace Lumn\Utilities;

/**
 * LUMN Form Tracking - Elementor Pro adapter. See docs/TRACKING.md
 * "Elementor Pro Forms".
 *
 * Elementor's own forms exist only in Elementor Pro, in two separate
 * systems: the classic Form widget, and the Atomic Form (Elementor 4.0+).
 * Neither is a post type - a form is an element inside a page's saved
 * Elementor data - so this adapter needs more code than the others to
 * list forms and lives in its own file. Like every adapter, all it does
 * with a successful submission is call lumn_ut_form_tracking_submit().
 */

// Free Elementor on its own has no form widget, so it doesn't count.
function lumn_ut_form_tracking_elementor_forms_detected() {
    return defined('ELEMENTOR_PRO_VERSION');
}

// ---------------------------------------------------------------------
// Reading forms out of saved Elementor data
// ---------------------------------------------------------------------

// The saved element tree of one page/popup/template, or an empty array.
function lumn_ut_form_tracking_elementor_get_elements($post_id) {
    $data = get_post_meta((int) $post_id, '_elementor_data', true);
    if (is_string($data) && $data !== '') {
        $data = json_decode($data, true);
    }
    return is_array($data) ? $data : array();
}

/**
 * array('id', 'name') if this element is a form, else null.
 *
 * The name is always the one saved in the editor. A name built from an
 * Elementor dynamic tag is ignored: it resolves per visitor and could hold
 * a user's details or a URL parameter.
 */
function lumn_ut_form_tracking_elementor_parse_form($element) {
    if (!is_array($element) || empty($element['id']) || !is_scalar($element['id'])) {
        return null;
    }
    // Inside an Elementor Component, 'id' is a hash made for that one
    // placement and 'origin_id' is the form's own ID, which the list uses.
    $id = (string) (!empty($element['origin_id']) && is_scalar($element['origin_id']) ? $element['origin_id'] : $element['id']);
    $settings = isset($element['settings']) && is_array($element['settings']) ? $element['settings'] : array();

    if (($element['widgetType'] ?? '') === 'form') {
        // Elementor doesn't save a setting left at its default.
        $name = $settings['form_name'] ?? 'New Form';
    } elseif (($element['elType'] ?? '') === 'e-form') {
        $name = $settings['form-name'] ?? '';
        if (is_array($name)) {
            $name = ($name['$$type'] ?? '') === 'string' ? ($name['value'] ?? '') : '';
        }
    } else {
        return null;
    }

    $name = is_string($name) ? trim($name) : '';
    return array('id' => $id, 'name' => $name !== '' ? $name : 'Form ' . $id);
}

// Every form in an element tree, at any depth.
function lumn_ut_form_tracking_elementor_find_forms($elements) {
    $found = array();
    foreach (is_array($elements) ? $elements : array() as $element) {
        if (!is_array($element)) {
            continue;
        }
        $form = lumn_ut_form_tracking_elementor_parse_form($element);
        if ($form) {
            $found[] = $form;
        }
        if (!empty($element['elements'])) {
            $found = array_merge($found, lumn_ut_form_tracking_elementor_find_forms($element['elements']));
        }
    }
    return $found;
}

// Finds an element by ID the way Elementor does, including its own filter,
// which is how Elementor looks inside Components.
function lumn_ut_form_tracking_elementor_find_element($elements, $element_id) {
    foreach (is_array($elements) ? $elements : array() as $element) {
        if (!is_array($element)) {
            continue;
        }
        if (isset($element['id']) && (string) $element['id'] === (string) $element_id) {
            return $element;
        }
        $inner = apply_filters('elementor/utils/find_element_recursive/inner_elements', $element['elements'] ?? array(), $element);
        $child = lumn_ut_form_tracking_elementor_find_element($inner, $element_id);
        if ($child) {
            return $child;
        }
    }
    return null;
}

/**
 * The form an element on a page stands for. A global widget has its own
 * element ID on every page it's placed on, so it resolves to the form in
 * its template - the one Tracked Forms lists.
 */
function lumn_ut_form_tracking_elementor_resolve_form($post_id, $element_id) {
    $element = lumn_ut_form_tracking_elementor_find_element(lumn_ut_form_tracking_elementor_get_elements($post_id), $element_id);
    if ($element && !empty($element['templateID'])) {
        $forms = lumn_ut_form_tracking_elementor_find_forms(lumn_ut_form_tracking_elementor_get_elements($element['templateID']));
        return $forms ? $forms[0] : null;
    }
    return lumn_ut_form_tracking_elementor_parse_form($element);
}

function lumn_ut_form_tracking_handle_elementor_submission($post_id, $element_id) {
    $form = lumn_ut_form_tracking_elementor_resolve_form($post_id, $element_id);
    if ($form) {
        lumn_ut_form_tracking_submit('elementor_forms', $form['id'], $form['name']);
    }
}

// ---------------------------------------------------------------------
// Submission hooks
// ---------------------------------------------------------------------

add_action('plugins_loaded', function () {
    if (!lumn_ut_form_tracking_elementor_forms_detected()) {
        return;
    }
    add_action('elementor_pro/forms/new_record', 'Lumn\Utilities\lumn_ut_form_tracking_handle_elementor_classic_submission', 10, 2);
    foreach (array('wp_ajax_', 'wp_ajax_nopriv_') as $prefix) {
        add_action($prefix . 'elementor_pro_atomic_forms_send_form', 'Lumn\Utilities\lumn_ut_form_tracking_watch_elementor_atomic_submission', 0);
    }
});

/**
 * Classic Form widget. new_record fires once the form's actions have run,
 * including when one failed (e.g. the email didn't send) and the visitor
 * is about to see an error - so success has to be checked. Only the form's
 * own settings are read from $record, never its fields.
 */
function lumn_ut_form_tracking_handle_elementor_classic_submission($record, $ajax_handler = null) {
    if (!is_object($record) || !method_exists($record, 'get_form_settings')) {
        return;
    }
    if (!is_object($ajax_handler) || empty($ajax_handler->is_success)) {
        return;
    }
    // edit_post_id is the page the element is on; form_post_id is the
    // template's when the form is a global widget.
    $post_id = $record->get_form_settings('edit_post_id') ?: $record->get_form_settings('form_post_id');
    lumn_ut_form_tracking_handle_elementor_submission($post_id, $record->get_form_settings('id'));
}

/**
 * Atomic Form. Elementor offers no "submission succeeded" hook here, so
 * this holds the response it is about to send and checks its success flag
 * as the request ends (wp_send_json() always finishes through wp_die()).
 * The response is passed on untouched. If a future Elementor version
 * changes this, no event is sent; the form itself is unaffected.
 */
function lumn_ut_form_tracking_watch_elementor_atomic_submission() {
    if (!lumn_ut_tracking_form_provider_enabled('elementor_forms')) {
        return;
    }
    ob_start();
    add_filter('wp_die_ajax_handler', 'Lumn\Utilities\lumn_ut_form_tracking_finish_elementor_atomic_submission');
}

function lumn_ut_form_tracking_finish_elementor_atomic_submission($handler) {
    remove_filter('wp_die_ajax_handler', 'Lumn\Utilities\lumn_ut_form_tracking_finish_elementor_atomic_submission');

    $response = json_decode((string) ob_get_contents(), true);
    // Elementor has verified the nonce, and that this form exists on this
    // page, before it can report success.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    if (is_array($response) && !empty($response['success']) && isset($_POST['post_id'], $_POST['form_id']) && is_scalar($_POST['form_id'])) {
        lumn_ut_form_tracking_handle_elementor_submission(absint($_POST['post_id']), sanitize_text_field(wp_unslash($_POST['form_id'])));
    }
    // phpcs:enable
    return $handler;
}

// ---------------------------------------------------------------------
// Form listing (admin screens only)
// ---------------------------------------------------------------------

/**
 * Best-effort listing, same shape as the other providers plus 'where': the
 * titles of the pages, popups and templates each form is on. Copies of a
 * page that keep the same element ID share one entry.
 */
function lumn_ut_form_tracking_get_elementor_forms_list() {
    global $wpdb;

    if (!lumn_ut_form_tracking_elementor_forms_detected()) {
        return array();
    }

    $post_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
         WHERE p.post_type <> 'revision' AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
         AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)
         ORDER BY p.ID ASC",
        '%' . $wpdb->esc_like('"widgetType":"form"') . '%',
        '%' . $wpdb->esc_like('"elType":"e-form"') . '%'
    ));

    $list = array();
    foreach ($post_ids as $post_id) {
        $title = lumn_ut_form_tracking_elementor_place_label($post_id);
        foreach (lumn_ut_form_tracking_elementor_find_forms(lumn_ut_form_tracking_elementor_get_elements($post_id)) as $form) {
            if (!isset($list[$form['id']])) {
                $list[$form['id']] = array('id' => $form['id'], 'name' => $form['name'], 'where' => array());
            }
            $list[$form['id']]['where'][] = $title;
        }
    }

    // Keys like "1234567" become integers; the values keep string IDs.
    return array_values($list);
}

// "Contact Us", or "Popup: Book Now" for something in Elementor's library.
function lumn_ut_form_tracking_elementor_place_label($post_id) {
    $title = trim(wp_strip_all_tags(get_the_title($post_id)));
    if ($title === '') {
        $title = '#' . $post_id;
    }
    $type = get_post_type($post_id) === 'elementor_library' ? (string) get_post_meta($post_id, '_elementor_template_type', true) : '';
    if ($type === '') {
        return $title;
    }
    $type = $type === 'widget' ? 'global widget' : str_replace('-', ' ', $type);
    return ucfirst($type) . ': ' . $title;
}
