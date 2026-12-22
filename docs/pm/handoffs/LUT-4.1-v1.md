LUT-4.1 | HANDOFF v1
Session: main (no PM prompt; serial number proposed by Code)
Date-time: 2026-12-22 10:18 MST (UTC-07:00)
Status: Waiting on owner
Skill: LUMN Plan and Build: Code skill, Version 4.1 | Updated 2026-11-29 07:17 MST
Milestone: Elementor Pro form tracking (only serial)

PLAIN-ENGLISH TOP
1. What happened: SEO & Tracking can now detect and track Elementor Pro forms, both the classic Form widget and the newer Atomic Form. The code is written, but it has not been run with Elementor itself yet.
2. What the owner needs to do: do not merge until a real Elementor form has been submitted on a test site. Then review the pull request from branch LUT-4-elementor-form-tracking (https://github.com/getlumn/lumn-utilities/tree/LUT-4-elementor-form-tracking).
3. What comes next: the Elementor test, then merge, version bump and release, all with the owner's go.

WHAT WAS DONE
- New adapter: register/form-tracking-elementor.php. Wired into register/form-tracking.php, tracking-registry.php, tracking-debugger.php and index.php.
- Browser listeners: public/js/lumn-tracking-forms.js. Tracked Forms shows which pages an Elementor form is on.
- Docs: docs/TRACKING.md, admin/tracking-page.php. Plan: docs/superpowers/plans/2026-12-22-lut-4.1-elementor-form-tracking.md
- Superpowers skills used: writing-plans, requesting-code-review (one independent reviewer).

PROOF
- tests/lut-elementor-form-tracking.php: 28 of 28 checks pass, with sample Elementor page data and stand-ins for Elementor's own objects. It failed before the change. The Contact Form 7 test still passes.
- Browser, with a stand-in for Elementor's form endpoint and simulated success events: one event on success, none on an error response, none after reload, response unchanged.
- Review: two important findings (forms inside Elementor Components; missing Atomic tests), both fixed.
- NOT TESTED: any real Elementor or Elementor Pro install. Installing it on the throwaway site was blocked by the session's safety check.

CALLS CODE MADE
1. A submission counts when Elementor tells the visitor it succeeded.
2. Copied pages that keep the same Elementor form ID share one setting.
3. Form names built from a dynamic tag are not sent, because they can resolve to visitor information.

STATUS (for the records serial)
- Milestone "Elementor Pro form tracking": LUT-4.1, Waiting on owner, branch LUT-4-elementor-form-tracking.

README ADDITIONS (for the records serial)
- README.md lines 39 and 94 list the supported form plugins; add Contact Form 7 and Elementor Pro.

PARKED (noticed, not touched)
1. Saving the tracking settings while a form plugin is deactivated drops that plugin's saved form settings, although docs/TRACKING.md says it doesn't. Existing behavior for all form plugins.

Handoff file saved: docs/pm/handoffs/LUT-4.1-v1.md, on branch https://github.com/getlumn/lumn-utilities/tree/LUT-4-elementor-form-tracking
