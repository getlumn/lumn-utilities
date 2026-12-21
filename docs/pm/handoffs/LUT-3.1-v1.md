LUT-3.1 | HANDOFF v1
Session: main (no PM prompt; serial number proposed by Code)
Date-time: 2026-12-21 14:28 MST (UTC-07:00)
Status: Waiting on owner
Skill: LUMN Plan and Build: Code skill, Version 4.1 | Updated 2026-11-29 07:17 MST
Milestone: Contact Form 7 tracking (only serial)

PLAIN-ENGLISH TOP
1. What happened: SEO & Tracking now detects Contact Form 7 (CF7) and can track its forms the way it does for Gravity Forms and Formidable Forms. Gravity Forms support already existed and was not changed.
2. What the owner needs to do: review and merge the pull request from branch LUT-3-cf7-form-tracking (https://github.com/getlumn/lumn-utilities/tree/LUT-3-cf7-form-tracking).
3. What comes next: a version bump and release, when the owner wants it on client sites. Until then no site changes.

WHAT WAS DONE
- CF7 adapter, detection and form list: register/form-tracking.php, register/tracking-registry.php. Health Check: register/tracking-debugger.php.
- Immediate delivery in the browser, with or without jQuery: public/js/lumn-tracking-forms.js.
- Wording and docs: admin/tracking-page.php, index.php (comment), register/tracking.php (comment), docs/TRACKING.md.
- Test: tests/lut-cf7-form-tracking.php (WP-CLI only; restores what it changes).
- Plan: docs/superpowers/plans/2026-12-21-lut-3.1-cf7-form-tracking.md
- Superpowers skills used: brainstorming, writing-plans, requesting-code-review (one independent reviewer).

PROOF (throwaway local WordPress 7.2, CF7 6.2.6, PHP 8.3, Chromium)
- WP-CLI test: 15 of 15 checks pass. It failed before the change.
- Browser submissions, lumn_form_submit events seen:
    enabled form                 1, none after reload
    enabled form, no jQuery      1, none after reload
    validation error             0
    form not enabled             0
    email fails to send          0
    JavaScript off               queued for the next page load
- Event sent: lumn_form_id, lumn_form_name, lumn_form_type, lumn_form_provider only. No typed value.
- Settings page: type and enabled choices save and reload.
- Review: no critical or important findings; three minor ones fixed.
- Not tested: the shared Kinsta test site, a page behind Perfmatters delay, and live Gravity Forms or Formidable submissions (neither plugin was available; their code paths are unchanged).

CALLS CODE MADE
1. A submission counts when CF7 fires wpcf7_mail_sent. A site whose CF7 email is broken sends no event. Cost if wrong: one hook to change.
2. Forms set to skip their email (CF7 skip_mail or demo_mode) still count, because some sites use skip_mail while collecting real leads another way.
3. No version bump and no push to the test branch (it auto-deploys).

STATUS (for the records serial)
- Milestone "Contact Form 7 tracking": LUT-3.1, Waiting on owner, branch LUT-3-cf7-form-tracking.

README ADDITIONS (for the records serial)
- README.md lines 39 and 94 list the supported form plugins; add Contact Form 7.

PARKED (noticed, not touched)
1. lumn-tracking-forms.js stops if jQuery has not loaded yet. Where jQuery is delayed, Gravity Forms and Formidable AJAX submissions would be reported on the next page load instead of right away. Found by reading the code, not reproduced.

Handoff file saved: docs/pm/handoffs/LUT-3.1-v1.md, on branch https://github.com/getlumn/lumn-utilities/tree/LUT-3-cf7-form-tracking
