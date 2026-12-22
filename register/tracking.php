<?php
namespace Lumn\Utilities;

/**
 * LUMN Tracking / SEO Tools - feature-flag API, settings registration, and
 * the safe data-layer abstraction. See docs/TRACKING.md for the full
 * developer guide and register/tracking-registry.php for the feature and
 * event registries this file enforces.
 *
 * HARD RULE (see docs/TRACKING.md for the full product requirement): every
 * function in this file fails closed. Nothing here may enqueue a script,
 * touch window.dataLayer, or push an event unless an administrator has
 * explicitly turned on the master switch - and, per event, the specific
 * feature toggle that event belongs to - from
 * LUMN Utilities -> SEO & Tracking. A missing option, an unrecognized
 * feature name, or an unrecognized event name always means disabled.
 * Installing or updating this plugin must never change what a site already
 * sends to GTM/GA4/dataLayer.
 */

// ---------------------------------------------------------------------
// Settings storage
// ---------------------------------------------------------------------

// Reads the stored tracking settings, merged onto the all-false defaults
// so any option that has never been saved - or any key a future version
// of this plugin no longer recognizes - resolves to disabled rather than
// being silently dropped or (worse) treated as enabled.
function lumn_ut_get_tracking_settings() {
    $stored = get_option(LUMN_UT_TRACKING_OPTION, array());
    if (!is_array($stored)) {
        $stored = array();
    }
    $defaults = lumn_ut_tracking_default_settings();
    return array_merge($defaults, array_intersect_key($stored, $defaults));
}

// register_setting() sanitize_callback. Only ever writes back keys this
// version of the plugin recognizes, coerced to real booleans - an admin
// (or a stray REST/import tool) can never smuggle an unrecognized or
// truthy-but-not-boolean value into the option.
function lumn_ut_tracking_sanitize_settings($input) {
    $clean = lumn_ut_tracking_default_settings();
    if (is_array($input)) {
        foreach ($clean as $key => $default) {
            $clean[$key] = !empty($input[$key]);
        }
    }
    if (function_exists('Lumn\Utilities\lumn_ut_tracking_touch_last_modified')) {
        lumn_ut_tracking_touch_last_modified();
    }
    return $clean;
}

// ---------------------------------------------------------------------
// Central feature-flag API - the one authoritative place the rest of the
// plugin (and future tracking features) must go through to decide whether
// tracking may run. Do not read the lumn_ut_tracking_settings option
// directly from anywhere else.
// ---------------------------------------------------------------------

// The master switch. Every other tracking capability - including
// individual feature toggles and the debugger - is meaningless while this
// is off, because lumn_ut_tracking_feature_enabled() below short-circuits
// to false whenever this is false.
function lumn_ut_tracking_is_enabled() {
    $settings = lumn_ut_get_tracking_settings();
    return !empty($settings['master']);
}

/**
 * Whether one named feature may run right now. Fails closed on every axis:
 * - master switch off -> false
 * - $feature not present in lumn_ut_tracking_feature_registry() -> false
 *   (an unrecognized/misspelled feature name is never treated as enabled)
 * - that feature's own toggle off -> false
 *
 * Future tracking code (form handlers, click listeners, the debugger,
 * etc.) must gate itself through this function - or, client-side, through
 * the equivalent LumnTracking.isFeatureEnabled() - rather than reading
 * options directly.
 */
function lumn_ut_tracking_feature_enabled($feature) {
    if (!lumn_ut_tracking_is_enabled()) {
        return false;
    }

    $registry = lumn_ut_tracking_feature_registry();
    if (!isset($registry[$feature])) {
        return false;
    }

    $settings = lumn_ut_get_tracking_settings();
    return !empty($settings[$feature]);
}

/**
 * Whether one form provider (e.g. 'gravity_forms') may track submissions
 * right now. Layers a third gate on top of lumn_ut_tracking_feature_enabled():
 * master -> 'form_tracking' feature -> this specific provider's own
 * toggle. Fails closed the same way on every axis - master off, Form
 * Tracking off, an unrecognized provider name, or that provider's own
 * toggle off all resolve to false. Provider adapters (register/form-tracking.php)
 * must check this before ever calling lumn_ut_tracking_relay_event() -
 * per-form eligibility (register/form-tracking.php's
 * lumn_ut_form_tracking_get_form_config()) is checked on top of this, not
 * instead of it.
 */
function lumn_ut_tracking_form_provider_enabled($provider) {
    if (!lumn_ut_tracking_feature_enabled('form_tracking')) {
        return false;
    }

    $providers = lumn_ut_tracking_form_provider_registry();
    if (!isset($providers[$provider])) {
        return false;
    }

    $settings = lumn_ut_get_tracking_settings();
    return !empty($settings['form_tracking_' . $provider]);
}

/**
 * Whether $event_key may actually fire right now - the feature-level
 * check above PLUS, when register/tracking-config.php (Step 6) is
 * loaded, that event's own per-event override
 * (lumn_ut_tracking_event_enabled()). Falls back to the plain
 * feature-level check if that file somehow isn't loaded (defensive only
 * - the real plugin bootstrap in index.php always loads it), so this
 * never becomes a hard dependency between the two files.
 */
function lumn_ut_tracking_event_may_fire($event_key, $feature) {
    if (function_exists('Lumn\Utilities\lumn_ut_tracking_event_enabled')) {
        return lumn_ut_tracking_event_enabled($event_key);
    }
    return lumn_ut_tracking_feature_enabled($feature);
}

// ---------------------------------------------------------------------
// Safe data-layer abstraction (PHP side)
// ---------------------------------------------------------------------

/**
 * Pushes one standardized LUMN event to the site's existing
 * window.dataLayer, for code that renders server-side (e.g. a shortcode
 * or template that wants to fire an event as part of its own output).
 * Purely client-side interactions (a click on a tel:/mailto: link, a form
 * submit handled by JS) should use the LumnTracking.pushEvent() JS
 * counterpart instead - see public/js/lumn-tracking.js.
 *
 * $event_key is a key from lumn_ut_tracking_event_registry(), e.g.
 * 'LUMN_PHONE_CLICK'. $params may only contain keys that event's registry
 * entry declares in its 'params' list (plus the base params every event
 * accepts - see lumn_ut_tracking_base_event_params()); anything else is
 * silently dropped rather than passed through, and every value is run
 * through sanitize_text_field() and must be scalar - this function will
 * never forward an array/object (e.g. a raw $_POST of form fields) into
 * the data layer. See docs/TRACKING.md "PII / PHI restrictions".
 *
 * Returns true if an event was queued, false if it was suppressed for any
 * reason (tracking disabled, feature disabled, unrecognized event key,
 * or the tracking script isn't enqueued on this request).
 */
function lumn_ut_tracking_push_event($event_key, $params = array(), $source = null) {
    if (!lumn_ut_tracking_is_enabled()) {
        return false;
    }

    $registry = lumn_ut_tracking_event_registry();
    if (!isset($registry[$event_key])) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf('[LUMN Tracking] lumn_ut_tracking_push_event() called with unrecognized event key "%s" - ignored.', $event_key));
        }
        return false;
    }

    $event = $registry[$event_key];

    if (!lumn_ut_tracking_event_may_fire($event_key, $event['feature'])) {
        return false;
    }

    if (!wp_script_is(LUMN_UT_TRACKING_SCRIPT_HANDLE, 'enqueued') && !wp_script_is(LUMN_UT_TRACKING_SCRIPT_HANDLE, 'done')) {
        // The tracking script is only enqueued when tracking is enabled
        // (see lumn_ut_tracking_public_scripts() below), so this should
        // already be true whenever we reach this point on a normal
        // front-end request. This is a safety net for anything called
        // outside a normal page render (e.g. admin-post.php), where
        // there is no front-end script queue to attach an inline script
        // to.
        return false;
    }

    $payload = lumn_ut_tracking_build_payload($event, $params);

    $inline = 'window.dataLayer = window.dataLayer || []; window.dataLayer.push(' . wp_json_encode($payload) . ');';
    if (lumn_ut_tracking_feature_enabled('debugger')) {
        $debug_detail = array('key' => $event_key, 'event' => $event['name'], 'source' => $source, 'detail' => $payload);
        $inline .= ' if (window.dispatchEvent && window.CustomEvent) { window.dispatchEvent(new CustomEvent("lumn:tracking:event", {detail: ' . wp_json_encode($debug_detail) . '})); }';
    }

    wp_add_inline_script(LUMN_UT_TRACKING_SCRIPT_HANDLE, $inline);

    return true;
}

// Shared by lumn_ut_tracking_push_event() and lumn_ut_tracking_public_scripts()
// (the latter exposes the same allowlist/denylist rules to JS rather than
// duplicating them) to build the base event/category/action + filtered,
// sanitized params payload for one event.
function lumn_ut_tracking_build_payload($event, $params) {
    $payload = array(
        'event' => $event['name'],
        'lumn_event_category' => $event['category'],
        'lumn_event_action' => $event['action'],
    );

    $allowed_keys = array_merge(lumn_ut_tracking_base_event_params(), isset($event['params']) ? $event['params'] : array());
    $forbidden_keys = lumn_ut_tracking_forbidden_param_keys();

    foreach ((array) $params as $key => $value) {
        if (!is_string($key) || !in_array($key, $allowed_keys, true)) {
            continue; // not declared for this event - dropped, not passed through
        }
        if (in_array(strtolower($key), $forbidden_keys, true)) {
            continue; // defense-in-depth PII/PHI guard, even on declared keys
        }
        if (!is_scalar($value)) {
            continue; // arrays/objects (e.g. a raw form-fields dump) are never accepted
        }
        $payload[$key] = sanitize_text_field((string) $value);
    }

    return $payload;
}

// ---------------------------------------------------------------------
// Cross-request event relay (PHP side)
// ---------------------------------------------------------------------
//
// Some server-side hooks that know a LUMN event should fire (e.g. a form
// plugin's "submission was saved successfully" hook) run at a point where
// lumn_ut_tracking_push_event() can't reliably reach the browser that
// needs to see it - most notably when the confirmation is a redirect to a
// different page/URL, where anything queued via wp_add_inline_script() on
// this request is never actually output (the response is just a redirect
// header). It can also matter for some AJAX submission flows, where the
// response the hook fires within isn't the document the visible page's
// window.dataLayer lives in (e.g. a hidden iframe).
//
// The relay below is a safe, generic alternative for exactly that case:
// queue the (already-filtered, already-safe) event in a short-lived,
// non-sensitive cookie, and let the front end
// (LumnTracking.consumeRelay() in public/js/lumn-tracking.js) pick it up
// and push it at the right moment - either automatically on the next page
// load, or immediately once a provider-specific JS signal confirms the
// confirmation is actually visible (see public/js/lumn-tracking-forms.js).
// Nothing PII-bearing is ever eligible to enter this cookie - see the
// allowlist/denylist filtering below, identical to a direct push.

const LUMN_UT_TRACKING_RELAY_COOKIE = 'lumn_ut_pending_form_event';
const LUMN_UT_TRACKING_RELAY_MAX_QUEUED = 5;
const LUMN_UT_TRACKING_RELAY_TTL = 300; // 5 minutes - long enough for a redirect + page load, short enough to never linger

/**
 * Queues one standardized LUMN event for the front end to pick up and
 * push on its own, rather than pushing it directly on this request. Same
 * fail-closed gating and same param allowlist/denylist/scalar filtering
 * as lumn_ut_tracking_push_event() - the only difference is *where* the
 * event actually reaches window.dataLayer.
 *
 * Returns true if the event was queued, false if it was suppressed
 * (tracking disabled, unrecognized event key, or headers already sent so
 * the cookie couldn't be set).
 */
function lumn_ut_tracking_relay_event($event_key, $params = array(), $source = null) {
    if (!lumn_ut_tracking_is_enabled()) {
        return false;
    }

    $registry = lumn_ut_tracking_event_registry();
    if (!isset($registry[$event_key])) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf('[LUMN Tracking] lumn_ut_tracking_relay_event() called with unrecognized event key "%s" - ignored.', $event_key));
        }
        return false;
    }

    if (!lumn_ut_tracking_event_may_fire($event_key, $registry[$event_key]['feature'])) {
        return false;
    }

    if (headers_sent()) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[LUMN Tracking] Could not queue a relay event - headers were already sent.');
        }
        return false;
    }

    $payload = lumn_ut_tracking_build_payload($registry[$event_key], $params);
    unset($payload['event'], $payload['lumn_event_category'], $payload['lumn_event_action']); // recomputed client-side from eventKey, not carried in the cookie

    $queue = lumn_ut_tracking_read_relay_queue();
    $queue_item = array('eventKey' => $event_key, 'params' => $payload);
    if ($source !== null && $source !== '') {
        // Debug-only provenance label (e.g. "Gravity Forms") for the
        // Tracking Debugger's Recent Events feed - see
        // docs/TRACKING.md "Debugger event sources". Sanitized as plain
        // text like any other value that ends up client-readable; never
        // part of the dataLayer payload itself (stripped by
        // LumnTracking.pushEvent(), which only reads 'eventKey'/'params').
        $queue_item['source'] = sanitize_text_field((string) $source);
    }
    $queue[] = $queue_item;
    if (count($queue) > LUMN_UT_TRACKING_RELAY_MAX_QUEUED) {
        $queue = array_slice($queue, -LUMN_UT_TRACKING_RELAY_MAX_QUEUED);
    }

    // Not httponly: the front end (not PHP) is what actually consumes and
    // clears this. Not a security concern - the cookie can only ever hold
    // the same PII-free, allowlisted shape any other LUMN event does, and
    // pushEvent() re-validates it again anyway (see
    // LumnTracking.consumeRelay()) before anything reaches the data layer.
    setcookie(LUMN_UT_TRACKING_RELAY_COOKIE, wp_json_encode($queue), array(
        'expires' => time() + LUMN_UT_TRACKING_RELAY_TTL,
        'path' => '/',
        'secure' => is_ssl(),
        'httponly' => false,
        'samesite' => 'Lax',
    ));

    return true;
}

function lumn_ut_tracking_read_relay_queue() {
    if (!isset($_COOKIE[LUMN_UT_TRACKING_RELAY_COOKIE])) {
        return array();
    }
    $decoded = json_decode(wp_unslash($_COOKIE[LUMN_UT_TRACKING_RELAY_COOKIE]), true);
    return is_array($decoded) ? $decoded : array();
}

// ---------------------------------------------------------------------
// Front-end script - only enqueued when tracking is enabled. When
// disabled (the default on every existing install), this hook does
// nothing at all: no script tag, no localized config, no dataLayer
// initialization.
// ---------------------------------------------------------------------

function lumn_ut_tracking_public_scripts() {
    if (!lumn_ut_tracking_is_enabled()) {
        return;
    }

    $script_path = LUMN_UTILITIES_PLUGIN_PATH . 'public/js/lumn-tracking.js';
    $events_script_path = LUMN_UTILITIES_PLUGIN_PATH . 'public/js/lumn-tracking-events.js';
    $forms_script_path = LUMN_UTILITIES_PLUGIN_PATH . 'public/js/lumn-tracking-forms.js';
    $video_script_path = LUMN_UTILITIES_PLUGIN_PATH . 'public/js/lumn-tracking-video.js';
    if (!file_exists($script_path)) {
        return;
    }

    wp_enqueue_script(
        LUMN_UT_TRACKING_SCRIPT_HANDLE,
        plugins_url('public/js/lumn-tracking.js', LUMN_UTILITIES_PLUGIN_PATH . 'index.php'),
        array(),
        filemtime($script_path),
        true
    );

    $features = array();
    foreach (lumn_ut_tracking_feature_registry() as $key => $meta) {
        $features[$key] = lumn_ut_tracking_feature_enabled($key);
    }

    $events = array();
    foreach (lumn_ut_tracking_event_registry() as $key => $event) {
        $events[$key] = array(
            'name' => $event['name'],
            'feature' => $event['feature'],
            'category' => $event['category'],
            'action' => $event['action'],
            'params' => array_merge(lumn_ut_tracking_base_event_params(), $event['params']),
        );
    }

    $form_providers = array();
    foreach (lumn_ut_tracking_form_provider_registry() as $key => $meta) {
        $form_providers[$key] = lumn_ut_tracking_form_provider_enabled($key);
    }

    $classification_config = function_exists('Lumn\Utilities\lumn_ut_tracking_get_classification_config')
        ? lumn_ut_tracking_get_classification_config()
        : array('appointment_url_patterns' => array(), 'appointment_domains' => array(), 'external_link_excluded_domains' => array());

    wp_localize_script(LUMN_UT_TRACKING_SCRIPT_HANDLE, 'lumnTrackingConfig', array(
        'enabled' => true,
        'features' => $features,
        'events' => $events,
        'forbiddenParamKeys' => lumn_ut_tracking_forbidden_param_keys(),
        'appointmentUrls' => lumn_ut_tracking_known_appointment_urls(),
        'directionsUrls' => lumn_ut_tracking_known_directions_urls(),
        'formProviders' => $form_providers,
        'downloadExtensions' => lumn_ut_tracking_download_extensions(),
        'appointmentUrlPatterns' => $classification_config['appointment_url_patterns'],
        'appointmentDomains' => $classification_config['appointment_domains'],
        'externalLinkExcludedDomains' => $classification_config['external_link_excluded_domains'],
        'globalUrlExclusions' => function_exists('Lumn\Utilities\lumn_ut_tracking_get_url_exclusions') ? lumn_ut_tracking_get_url_exclusions() : array(),
        'anchorExclusions' => function_exists('Lumn\Utilities\lumn_ut_tracking_get_anchor_exclusions') ? lumn_ut_tracking_get_anchor_exclusions() : array(),
        'eventOverrides' => function_exists('Lumn\Utilities\lumn_ut_tracking_get_event_overrides') ? lumn_ut_tracking_get_event_overrides() : array(),
        'debug' => lumn_ut_tracking_feature_enabled('debugger'),
        // Whether the front-end Tracking Debugger overlay is active for
        // THIS viewer right now (register/tracking-debugger.php) - deliberately
        // independent of the "debug" feature-toggle flag above, so the
        // overlay can show events for an admin who has turned it on for
        // themselves without needing the site-wide Debugger feature toggle
        // also on (and vice versa: the toggle still drives console logging
        // for anyone, overlay on or not). See debugLog() in this file's
        // companion public/js/lumn-tracking.js.
        'overlayActive' => function_exists('Lumn\Utilities\lumn_ut_debug_overlay_should_render') ? lumn_ut_debug_overlay_should_render() : false,
    ));

    // Automatic + explicit click detection (phone/email/appointment/
    // directions links and data-lumn-event markup). Depends on the core
    // script above for LumnTracking.pushEvent() / config. Loaded whenever
    // tracking is enabled overall - it self-checks the relevant feature
    // toggles at runtime and does nothing (no listener attached) if none
    // of them are on. See public/js/lumn-tracking-events.js.
    if (file_exists($events_script_path)) {
        wp_enqueue_script(
            LUMN_UT_TRACKING_SCRIPT_HANDLE . '-events',
            plugins_url('public/js/lumn-tracking-events.js', LUMN_UTILITIES_PLUGIN_PATH . 'index.php'),
            array(LUMN_UT_TRACKING_SCRIPT_HANDLE),
            filemtime($events_script_path),
            true
        );
    }

    // Form-submission relay consumption (gform_confirmation_loaded /
    // frmFormComplete / wpcf7mailsent / Elementor listeners). See public/js/lumn-tracking-forms.js -
    // it self-bails if Form Tracking / every provider is off.
    if (file_exists($forms_script_path)) {
        wp_enqueue_script(
            LUMN_UT_TRACKING_SCRIPT_HANDLE . '-forms',
            plugins_url('public/js/lumn-tracking-forms.js', LUMN_UTILITIES_PLUGIN_PATH . 'index.php'),
            array(LUMN_UT_TRACKING_SCRIPT_HANDLE),
            filemtime($forms_script_path),
            true
        );
    }

    // Native HTML5 <video> play/progress/complete tracking. See
    // public/js/lumn-tracking-video.js - it self-bails (no listener
    // attached) if Video Tracking is off, and does nothing for a page
    // with no <video> elements.
    if (file_exists($video_script_path)) {
        wp_enqueue_script(
            LUMN_UT_TRACKING_SCRIPT_HANDLE . '-video',
            plugins_url('public/js/lumn-tracking-video.js', LUMN_UTILITIES_PLUGIN_PATH . 'index.php'),
            array(LUMN_UT_TRACKING_SCRIPT_HANDLE),
            filemtime($video_script_path),
            true
        );
    }
}
add_action('wp_enqueue_scripts', 'Lumn\Utilities\lumn_ut_tracking_public_scripts');

/**
 * Every URL that should count as "this site's configured {$name} link" for
 * automatic click detection: the site-wide lumn_social_url_{$name} option,
 * each Practice Location's per-location {$name}_url override, AND this
 * site's own /lumn-social-url-{$name}/ redirect endpoint(s)
 * (register/redirects.php) - the site-wide redirect path, plus one per
 * Practice Location that has a slug, e.g.
 * /lumn-social-url-appointments/downtown/. Many sites link buttons
 * directly at this redirect (so the destination can be changed in one
 * place without editing page content) rather than at the destination URL
 * itself - without including it here, a click on such a button would
 * never match, since the browser only ever sees the redirect's own
 * same-site URL as the link's href, never where it 301s to.
 *
 * A redirect URL is only included when it would actually redirect
 * somewhere: the site-wide redirect path only when the site-wide option
 * is set, and a location's redirect path only when that location has its
 * own override OR the site-wide option is set (matching
 * lumn_ut_social_url_redirects()'s own override-else-site-wide-fallback
 * logic) - never invents a URL for a dead link nobody configured.
 *
 * Shared by lumn_ut_tracking_known_appointment_urls() and
 * lumn_ut_tracking_known_directions_urls() below.
 */
function lumn_ut_tracking_known_social_urls($name, $override_key) {
    $urls = array();

    $site_wide = get_option('lumn_social_url_' . $name);
    $site_wide_configured = is_string($site_wide) && $site_wide !== '';
    if ($site_wide_configured) {
        $urls[] = $site_wide;
        $urls[] = home_url('/lumn-social-url-' . $name . '/');
    }

    if (function_exists('Lumn\Utilities\lumn_ut_get_locations')) {
        foreach (lumn_ut_get_locations() as $location) {
            $has_override = !empty($location[$override_key]);
            if ($has_override) {
                $urls[] = $location[$override_key];
            }
            if (($has_override || $site_wide_configured) && !empty($location['slug'])) {
                $urls[] = home_url('/lumn-social-url-' . $name . '/' . $location['slug'] . '/');
            }
        }
    }

    return array_values(array_unique(array_filter($urls, 'is_string')));
}

/**
 * Every "known appointment link" this site has configured - see
 * lumn_ut_tracking_known_social_urls() above. Used client-side to
 * automatically classify a plain <a href="..."> as an appointment click
 * without relying on button text - see public/js/lumn-tracking-events.js.
 */
function lumn_ut_tracking_known_appointment_urls() {
    return lumn_ut_tracking_known_social_urls('appointments', 'appointments_url');
}

/**
 * Every "known directions/maps link" this site has configured - see
 * lumn_ut_tracking_known_social_urls() above. Used client-side to
 * automatically classify a plain <a href="..."> as a directions click
 * without relying on link text - matched in addition to (not instead of)
 * the generic known-maps-domain heuristic in
 * public/js/lumn-tracking-events.js, so a configured link on a domain
 * that heuristic doesn't recognize (e.g. a custom short-link service)
 * still fires lumn_directions_click.
 */
function lumn_ut_tracking_known_directions_urls() {
    return lumn_ut_tracking_known_social_urls('googlemaps', 'googlemaps_url');
}

// ---------------------------------------------------------------------
// Settings registration (WordPress Settings API - same pattern used by
// the shortcode settings page in register/fields.php)
// ---------------------------------------------------------------------

add_action('admin_init', function () {
    register_setting(LUMN_UT_TRACKING_SETTINGS_GROUP, LUMN_UT_TRACKING_OPTION, array(
        'type' => 'array',
        'sanitize_callback' => 'Lumn\Utilities\lumn_ut_tracking_sanitize_settings',
        'default' => lumn_ut_tracking_default_settings(),
    ));

    add_settings_section(
        'lumn_ut_tracking_master_section',
        __('Master Switch', 'lumn-utilities'),
        'Lumn\Utilities\lumn_ut_tracking_master_section_callback',
        LUMN_UT_TRACKING_SETTINGS_GROUP
    );

    add_settings_field(
        'lumn_ut_tracking_master_field',
        __('Enable LUMN SEO & Tracking', 'lumn-utilities'),
        'Lumn\Utilities\lumn_ut_tracking_master_field_callback',
        LUMN_UT_TRACKING_SETTINGS_GROUP,
        'lumn_ut_tracking_master_section'
    );

    add_settings_section(
        'lumn_ut_tracking_features_section',
        __('Feature Toggles', 'lumn-utilities'),
        'Lumn\Utilities\lumn_ut_tracking_features_section_callback',
        LUMN_UT_TRACKING_SETTINGS_GROUP
    );

    foreach (lumn_ut_tracking_feature_registry() as $key => $meta) {
        add_settings_field(
            'lumn_ut_tracking_feature_' . $key,
            $meta['label'],
            'Lumn\Utilities\lumn_ut_tracking_feature_field_callback',
            LUMN_UT_TRACKING_SETTINGS_GROUP,
            'lumn_ut_tracking_features_section',
            array('key' => $key, 'meta' => $meta)
        );
    }
});

function lumn_ut_tracking_master_section_callback() {
    echo '<p>' . esc_html__('Off by default on every install, including existing sites this plugin is updated on. Nothing below can run - no event is ever pushed to the data layer, and no LUMN tracking script is even loaded on the front end - until this is turned on.', 'lumn-utilities') . '</p>';
}

function lumn_ut_tracking_master_field_callback() {
    $settings = lumn_ut_get_tracking_settings();
    echo '<label><input type="checkbox" name="' . esc_attr(LUMN_UT_TRACKING_OPTION) . '[master]" value="1"' . checked(!empty($settings['master']), true, false) . ' /> ' . esc_html__('Enabled', 'lumn-utilities') . '</label>';
    echo '<p class="description">' . esc_html__('LUMN Utilities never creates a GTM container/tag, a GA4 property, or its own analytics cookies. It only ever pushes standardized events into the data layer your site already has - GTM (or whatever is already listening on window.dataLayer) decides what happens with them.', 'lumn-utilities') . '</p>';
}

function lumn_ut_tracking_features_section_callback() {
    echo '<p>' . esc_html__('Each feature below also requires the master switch above. A feature marked "Coming soon" has no tracking code wired up to it yet in this version of the plugin - turning it on now is safe (it still does nothing) and means it will start working automatically, with no further setup, once that feature ships.', 'lumn-utilities') . '</p>';
    echo '<p><strong>' . esc_html__('Before enabling any of these:', 'lumn-utilities') . '</strong> ' . esc_html__('turning one on exposes the matching event to this site\'s existing window.dataLayer. If this site already has a Google Tag Manager container configured, that container - not LUMN Utilities - decides what (if anything) happens when it sees the event. LUMN Utilities never creates or modifies a GTM trigger/tag, a GA4 property, or sends anything to Google directly.', 'lumn-utilities') . '</p>';
}

function lumn_ut_tracking_feature_field_callback($args) {
    $key = $args['key'];
    $meta = $args['meta'];
    $settings = lumn_ut_get_tracking_settings();

    echo '<label><input type="checkbox" name="' . esc_attr(LUMN_UT_TRACKING_OPTION) . '[' . esc_attr($key) . ']" value="1"' . checked(!empty($settings[$key]), true, false) . ' /> ' . esc_html($meta['label']) . '</label>';
    if (empty($meta['implemented'])) {
        echo ' <span class="lumn-ut-tracking-badge">' . esc_html__('Coming soon', 'lumn-utilities') . '</span>';
    }
    if (!empty($meta['description'])) {
        echo '<p class="description">' . esc_html($meta['description']) . '</p>';
    }
}

// ---------------------------------------------------------------------
// Admin menu - "SEO & Tracking" submenu page, same pattern as the
// Practice Locations page in register/locations.php.
// ---------------------------------------------------------------------

add_action('admin_menu', function () {
    add_submenu_page(
        'lumn-ut-shortcode-settings',
        __('SEO & Tracking', 'lumn-utilities'),
        __('SEO & Tracking', 'lumn-utilities'),
        LUMN_UT_TRACKING_CAPABILITY,
        LUMN_UT_TRACKING_PAGE_SLUG,
        'Lumn\Utilities\lumn_ut_tracking_page_callback'
    );
});
