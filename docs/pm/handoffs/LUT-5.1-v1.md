LUT-5.1 | HANDOFF v1
Session: main (prompt sent as LU-3.1; the owner chose LUT-5.1 in Code, because this project's prefix is LUT and LUT-3.1 is taken)
Date-time: 2026-12-23 13:11 MST
Status: Waiting on owner
Skill: LUMN Plan and Build: Code skill, Version 4.2 | Updated 2026-12-22 22:51 MST
Milestone: GA4 rollout fixes

PLAIN-ENGLISH TOP
1. What happened: when the Appointments URL includes a #anchor or a ?query, only links that carry it count as appointment clicks. With /contact/#appointment, plain /contact/ links no longer count.
2. What the owner needs to do: review and merge https://github.com/getlumn/lumn-utilities/pull/8 (open the link, then Merge pull request, then Confirm merge). Merging offers 5.12.1 to client sites. First check that the Book / Schedule buttons on the two anchor sites named in the prompt link to the anchor or to /lumn-social-url-appointments/; any that link to the plain page stop counting.
3. What comes next: update one anchor site, click a Contact link and a Book button, and check the events. Then create release v5.12.1.

WHAT WAS DONE
- Matching: public/js/lumn-tracking-events.js and the Debugger's copy in public/js/lumn-tracking-debugger.js.
- Help text on the Appointments field: register/fields.php. Comment only: register/engagement-tracking.php.
- Version 5.12.1 in index.php; new CHANGELOG.md; docs/TRACKING.md updated (tied to this code).
- Plan: docs/superpowers/plans/2026-12-23-lut-5.1-appointment-url-matching.md
- Superpowers skills used: test-driven-development. Plan and one independent code review done in the usual layout, without loading those skills.

PROOF
- node tests/lut-appointment-url-matching.js: all checks pass, each case against both scripts. Before the change, 24 failed.
- tests/lut-appointment-url-settings.php (WP-CLI): all pass. Before the change, only the help text check failed.
- Other test scripts: Contact Form 7, GTM smoke and Elementor all pass. The Elementor one ran without Elementor Pro installed, using its built-in stand-ins and a defined version constant. lut-gtm-set.php and lut-gtm-perfmatters.php are helpers, not tests, and were not run.
- Real clicks in Chromium on a throwaway WordPress 7.2, Appointments URL = /contact/#appointment, lumn_appointment_click pushed to dataLayer:
    link                              5.12.0   5.12.1
    /contact/                         yes      no
    /contact                          yes      no
    /contact/#map                     yes      no
    /contact/?utm_source=x            yes      no
    /contact/#appointment             yes      yes
    /lumn-social-url-appointments/    yes      yes
- The Debugger's Scan This Page listed the same two links on 5.12.1.
- Redirect: 301, Location: /contact/#appointment. The browser landed on the anchor.
- NOT TESTED: the Kinsta test site, any live site, and pages where Perfmatters delays scripts.

REQUIREMENTS
    [x] 1 Fragment and query rule
    [x] 2 No fragment and no query: unchanged
    [x] 3 Redirect counts and keeps the fragment
    [x] 4 Debugger follows the rule. No PHP copy exists: Health Check, Event Catalog and server-side events don't compare appointment URLs
    [x] 5 Help text
    [x] 6 Version 5.12.1 and changelog line

REVIEW
- One independent reviewer: no critical or important findings. Minor: per-location override fields have no help text (parked).

PULL REQUEST
- https://github.com/getlumn/lumn-utilities/pull/8, ready for the owner to merge. Not merged by Code: the charter says main is production and only the owner merges. No database migration.

CALLS CODE MADE
1. Query values are compared exactly, including upper and lower case. If wrong: a link with different casing doesn't count.
2. The rule covers per-location Appointments overrides too, since they share the list. If any configured URL is plain /contact/, plain /contact/ links still count.
3. The repository had no changelog, so CHANGELOG.md is new. WordPress may show it in the plugin's update details.
4. The two script copies stay separate, because the Debugger must work when tracking is off. One test runs both.

SMALL QUESTIONS ANSWERED IN CODE
- Serial number: LUT-5.1.

NOTE FOR THE PM
- The query rule also changes any site whose Appointments URL is a scheduler link with parameters: links to it without those parameters stop counting. The prompt names only the two anchor sites, and Code did not check client settings.

STATUS (for the records serial)
- Milestone "GA4 rollout fixes": LUT-5.1, Waiting on owner, branch LUT-5.1. Use the LUT prefix in later prompts; next free number is LUT-6.1, or LUT-5.2 for another round.

PARKED (noticed, not touched)
1. Help text on the per-location Appointments override field.

Handoff file saved: docs/pm/handoffs/LUT-5.1-v1.md, in PR https://github.com/getlumn/lumn-utilities/pull/8
