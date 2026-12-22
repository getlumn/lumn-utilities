LUT-4.1 | HANDOFF v1
Session: main (no PM prompt; serial number proposed by Code)
Date-time: 2026-12-22 10:35 MST (UTC-07:00)
Status: Waiting on owner
Skill: LUMN Plan and Build: Code skill, Version 4.1 | Updated 2026-11-29 07:17 MST
Milestone: Elementor Pro form tracking (only serial)

PLAIN-ENGLISH TOP
1. What happened: SEO & Tracking can now detect and track Elementor Pro forms, both the classic Form widget and the newer Atomic Form. It was tested with real form submissions in Elementor 4.4.4 with PRO Elements 4.4.2 (the free, GPL build of Elementor Pro's code) on a throwaway site.
2. What the owner needs to do: review and merge https://github.com/getlumn/lumn-utilities/pull/7.
3. What comes next: the owner publishes release v5.12.0. The owner asked for the version bump, so index.php in this pull request says 5.12.0 and client sites are offered the update as soon as it is merged.

WHAT WAS DONE
- New adapter: register/form-tracking-elementor.php. Wired into register/form-tracking.php, tracking-registry.php, tracking-debugger.php and index.php.
- Browser listeners: public/js/lumn-tracking-forms.js. Tracked Forms shows which pages an Elementor form is on.
- Docs: docs/TRACKING.md, admin/tracking-page.php. Plan: docs/superpowers/plans/2026-12-22-lut-4.1-elementor-form-tracking.md
- Superpowers skills used: writing-plans, requesting-code-review (one independent reviewer).

PROOF
- tests/lut-elementor-form-tracking.php: 28 of 28 checks pass, with sample Elementor page data and stand-ins for Elementor's own objects. It failed before the change. The Contact Form 7 test still passes.
- Browser, real submissions: classic form, global widget form and Atomic Form each sent one event, and none after reload. A missing required field (classic), a failed email (classic and Atomic) and forms not enabled (classic and Atomic) sent none.
- Found and fixed in this test: a classic form that redirects to a thank-you page sent its event just as the page was closing. When that page is on the same site, the event now fires there. Atomic Forms wait one second before redirecting, so they were left as they are (read in Elementor's code, not run).
- Popup form: listed under its popup, and a direct post to Elementor's form endpoint queued the event. Not clicked through in an open popup.
- Free Elementor only: shows as not detected.
- Review: two important findings (forms inside Elementor Components; missing Atomic tests), both fixed.
- The redirect fix came after that review and has not had its own.
- NOT TESTED: the licensed Elementor Pro zip, Elementor versions other than 4.4.4, Components in a real page, the Kinsta test site, and pages where Perfmatters delays scripts.

CALLS CODE MADE
1. A submission counts when Elementor tells the visitor it succeeded.
2. Copied pages that keep the same Elementor form ID share one setting.
3. A classic form that redirects to another website sends its event right before leaving, so it can still be cut off.
4. Form names built from a dynamic tag are not sent, because they can resolve to visitor information.

STATUS (for the records serial)
- Milestone "Elementor Pro form tracking": LUT-4.1, Waiting on owner, branch LUT-4-elementor-form-tracking.

README ADDITIONS (for the records serial)
- README.md lines 39 and 94 list the supported form plugins; add Contact Form 7 and Elementor Pro.

PARKED (noticed, not touched)
1. Saving the tracking settings while a form plugin is deactivated drops that plugin's saved form settings, although docs/TRACKING.md says it doesn't. Existing behavior for all form plugins.

Handoff file saved: docs/pm/handoffs/LUT-4.1-v1.md, on branch https://github.com/getlumn/lumn-utilities/tree/LUT-4-elementor-form-tracking
