/**
 * Test for how a clicked link is matched against the configured
 * Appointments URL. Runs the real front-end files, with no install needed:
 *   node tests/lut-appointment-url-matching.js
 *
 * Two files carry this matching and must agree: lumn-tracking-events.js
 * (what visitors trigger) and the copy in lumn-tracking-debugger.js (what
 * the Tracking Debugger's "Scan This Page" shows). Every case runs
 * against both.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const JS_DIR = path.join(__dirname, '..', 'public', 'js');
const SITE = 'https://example.com';
const REDIRECT = SITE + '/lumn-social-url-appointments/';

const read = (file) => fs.readFileSync(path.join(JS_DIR, file), 'utf8');

const APPOINTMENT_EVENT = {
    name: 'lumn_appointment_click',
    category: 'appointment',
    action: 'appointment_click',
    feature: 'appointment_click_tracking',
    params: []
};

function fakeAnchor(href) {
    const anchor = {
        getAttribute: (name) => (name === 'href' ? href : null),
        closest: (selector) => (selector === 'a[href]' ? anchor : null)
    };
    return anchor;
}

function fakeWindow(page) {
    const window = { URL, URLSearchParams, location: new URL(page), addEventListener() {}, dispatchEvent() {} };
    window.self = window.top = window;
    return window;
}

// Clicks the link and returns what reached window.dataLayer.
function click(appointmentUrls, href, page, extraConfig) {
    const window = fakeWindow(page);
    window.lumnTrackingConfig = Object.assign({
        enabled: true,
        features: { appointment_click_tracking: true },
        events: { LUMN_APPOINTMENT_CLICK: APPOINTMENT_EVENT },
        appointmentUrls
    }, extraConfig);
    let onClick = null;
    const document = {
        cookie: '',
        addEventListener: (type, handler) => { onClick = type === 'click' ? handler : onClick; }
    };
    const context = vm.createContext({ window, document, console });
    vm.runInContext(read('lumn-tracking.js'), context);
    vm.runInContext(read('lumn-tracking-events.js'), context);
    onClick({ target: fakeAnchor(href) });
    return JSON.parse(JSON.stringify(window.dataLayer || []));
}

// An element that accepts anything, so the debugger panel can build itself.
function fakeElement() {
    return {
        style: {}, classList: { add() {}, remove() {}, toggle() {} },
        appendChild() {}, setAttribute() {}, addEventListener() {}
    };
}

// Returns the event key the debugger's page scan would show for the link.
function preview(appointmentUrls, href, page) {
    const window = fakeWindow(page);
    window.lumnTrackingDebuggerConfig = { features: {}, events: { LUMN_APPOINTMENT_CLICK: APPOINTMENT_EVENT }, appointmentUrls };
    const document = {
        body: fakeElement(),
        createElement: fakeElement,
        createTextNode: fakeElement,
        getElementsByTagName: () => [],
        querySelector: () => null,
        querySelectorAll: () => []
    };
    // The function is private to the file, so expose it just before the end.
    const end = '})(window, document);';
    const source = read('lumn-tracking-debugger.js');
    const at = source.lastIndexOf(end);
    const exposed = source.slice(0, at) + 'window.__preview = classifyAnchorForPreview;\n' + source.slice(at);
    vm.runInContext(exposed, vm.createContext({ window, document, console, Set }));
    return window.__preview(fakeAnchor(href)).key;
}

let failures = 0;
function check(label, ok) {
    console.log((ok ? 'PASS ' : 'FAIL ') + label);
    if (!ok) {
        failures++;
    }
}

function expectMatch(configured, href, expected, page = SITE + '/about/') {
    const urls = [].concat(configured);
    const label = '[' + urls.join(', ') + '] ' + href + (expected ? ' counts' : ' does not count');
    const pushed = click(urls, href, page).filter((e) => e.event === 'lumn_appointment_click').length;
    check('click:    ' + label, pushed === (expected ? 1 : 0));
    check('debugger: ' + label, (preview(urls, href, page) === 'LUMN_APPOINTMENT_CLICK') === expected);
}

// A configured #fragment must be on the link.
const anchor = '/contact/#appointment';
expectMatch(anchor, '/contact/#appointment', true);
expectMatch(anchor, '/contact#appointment', true);
expectMatch(anchor, SITE + '/Contact/#Appointment', true);
expectMatch(anchor, '/contact/?utm_source=x#appointment', true);
expectMatch(anchor, '#appointment', true, SITE + '/contact/');
expectMatch(anchor, '/contact/', false);
expectMatch(anchor, '/contact', false);
expectMatch(anchor, '/contact/#map', false);
expectMatch(anchor, '/contact/#appointment-form', false);
expectMatch(anchor, '/contact/?utm_source=x', false);
expectMatch(anchor, '/other/#appointment', false);

// Every configured query key=value must be on the link; extras are fine.
const query = '/contact/?book=1';
expectMatch(query, '/contact/?book=1', true);
expectMatch(query, '/contact/?book=1&utm_source=x', true);
expectMatch(query, '/contact/?utm_source=x&book=1#form', true);
expectMatch(query, '/contact/', false);
expectMatch(query, '/contact/?book=2', false);
expectMatch(query, '/contact/?book=10', false);
expectMatch('/contact/?a=1&b=2', '/contact/?b=2&a=1', true);
expectMatch('/contact/?a=1&b=2', '/contact/?a=1', false);

// Both parts configured: both are required.
expectMatch('/contact/?book=1#form', '/contact/?book=1#form', true);
expectMatch('/contact/?book=1#form', '/contact/?book=1', false);
expectMatch('/contact/?book=1#form', '/contact/#form', false);

// Neither configured: path-only, exactly as before.
const plain = '/request-an-appointment/';
expectMatch(plain, '/request-an-appointment/', true);
expectMatch(plain, '/request-an-appointment', true);
expectMatch(plain, '/request-an-appointment/#form', true);
expectMatch(plain, '/request-an-appointment/?utm_source=x', true);
expectMatch(plain, '/request-an-appointment/thanks/', false);
expectMatch('/contact/#', '/contact/', true);

// Full scheduler URL on another domain.
const scheduler = 'https://casmedispa.glossgenius.com/booking-flow';
expectMatch(scheduler, scheduler, true);
expectMatch(scheduler, scheduler + '?utm_source=x', true);
expectMatch(scheduler, 'https://casmedispa.glossgenius.com/', false);

// The redirect link is listed next to the configured URL and has no
// fragment of its own, so it keeps counting.
expectMatch([anchor, REDIRECT], '/lumn-social-url-appointments/', true);
expectMatch([anchor, REDIRECT], '/lumn-social-url-appointments', true);
expectMatch([anchor, REDIRECT], '/contact/', false);
expectMatch(['http://[bad', anchor], '/contact/#appointment', true);

// The event itself is unchanged: no URL, query or fragment in it.
check('payload:  only the event name, category and action are sent', JSON.stringify(
    click(['/contact/?book=1#form'], '/contact/?book=1&utm_source=x#form', SITE + '/')
) === JSON.stringify([{
    event: 'lumn_appointment_click',
    lumn_event_category: 'appointment',
    lumn_event_action: 'appointment_click'
}]));

// Appointment URL Patterns stay path-only.
check('patterns: a pattern link still counts whatever its fragment', click(
    [anchor], '/schedule/downtown/#map', SITE + '/',
    { features: { appointment_click_tracking: true, cta_classification: true }, appointmentUrlPatterns: ['/schedule/'] }
).length === 1);

console.log(failures ? failures + ' check(s) failed.' : 'All checks passed.');
process.exit(failures ? 1 : 0);
