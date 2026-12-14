LUT-2.1 | HANDOFF v1
Session: main
Date-time: 2026-12-14 12:32 MST (UTC-07:00)
Status: Waiting on owner
Skill: LUMN Plan and Build: Code skill, Version 4.1 | Updated 2026-11-29 07:17 MST
Milestone: Protected GTM setting (only and last serial)

PLAIN-ENGLISH TOP
1. What happened: the protected GTM setting is built (version 5.10.0) and deployed to the LUMN Test staging site. The API, the front-end snippet, rejection of a bad value, clearing, and Perfmatters "never delay" are proven there. Pull request: https://github.com/getlumn/lumn-utilities/pull/5 (open, not merged, no tag).
2. What the owner needs to do: run the signed-in checks in OWNER STEPS below on https://stg-lumntestq-staging.kinsta.cloud (as a company_super_admin user, then as a plain administrator), plus four WP-CLI commands over SSH, and paste the results back. Code could not sign in (you chose to do these yourself), and could not read WP-CLI output (see calls 6 and 7).
3. What comes next: when those checks pass, the PM marks LUT-2.1 Done and the owner reviews and merges PR #5. Releasing 5.10.0 to client sites is a separate owner step (tag/release).

WHAT WAS DONE
- Read: docs/pm/CHARTER.md and CLAUDE.md (written in LUT-1.1; still only on PR #4, not on main), docs/TRACKING.md, register/tracking*.php, admin/tracking*.php, register/dev-notes.php.
- Role pattern found: the plugin already names the role in one constant, LUMN_UT_DEV_NOTES_ROLE = 'company_super_admin' (register/dev-notes.php:29). The Developers tab gates on a capability granted to that role. For this feature Code checks the role itself (user's roles contain LUMN_UT_DEV_NOTES_ROLE), because the requirement is "only that role", and a capability could be granted to other roles.
- New: register/gtm.php (option, validation, API, history, guards, output, Perfmatters filter) and admin/gtm-page.php (LUMN Tags tab, Health Check row).
- Changed: admin/tracking-page.php (tab added to the nav and router only for the role), admin/tracking-debugger-page.php (Health row only for the role), index.php (loads the two files; Version 5.10.0; there is no version constant), docs/TRACKING.md (new section "LUMN-managed GTM container (5.10.0)", plus a note on the "never injects a GTM snippet" line).
- Test files (each exits unless run under WP-CLI): tests/lut-gtm-smoke.php (self-checks; restores the value and history), tests/lut-gtm-set.php (calls the API with one argument), tests/lut-gtm-perfmatters.php (switches Perfmatters delay-all and LUMN Tracking on for a check, then restores a backup).
- Plan: docs/superpowers/plans/2026-12-14-lut-2.1-protected-gtm.md
- Superpowers skills used: writing-plans, executing-plans (inline), requesting-code-review (one independent reviewer; fix loop round 1), verification-before-completion.
- Perfmatters filter: perfmatters_delay_js_exclusions, documented at https://perfmatters.io/docs/filters/ (and https://perfmatters.io/docs/delay-javascript/). Perfmatters' saved options are never written by the plugin.
- Activity Log: when aal_insert_log() exists (the "Activity Log" plugin by Aryo, active on staging), each change is also written there. The option history (last 20) is always kept, because the tab must show it.

PROOF OF DONE
- php -l, every changed PHP file:
    No syntax errors detected in admin/gtm-page.php
    No syntax errors detected in admin/tracking-debugger-page.php
    No syntax errors detected in admin/tracking-page.php
    No syntax errors detected in index.php
    No syntax errors detected in register/gtm.php
    No syntax errors detected in tests/lut-gtm-perfmatters.php
    No syntax errors detected in tests/lut-gtm-set.php
    No syntax errors detected in tests/lut-gtm-smoke.php
- Deploy: branch fast-forwarded into test (no force push); GitHub Actions "Deploy to Kinsta Test Environment" succeeded each time, last run 49373122276 at 2026-12-14T19:29:14Z. The deploy target is the LUMN Test staging environment (stg-lumntestq-staging.kinsta.cloud). The site's "live" environment returns HTTP 522 and was not touched.
- API through WP-CLI (Kinsta tool: wp eval-file .../tests/lut-gtm-set.php GTM-TEST123), then homepage fetched anonymously:
    HTTP 200
       2 <!-- LUMN GTM: GTM-TEST123 -->     (one head snippet, one noscript)
       1 ns.html?id=GTM-TEST123
       1 ns.html?id=GTM-TCDJVPN6          (a different container the site already loads elsewhere)
- Bad value (wp eval-file .../lut-gtm-set.php gtm-bad12), then homepage:
       2 <!-- LUMN GTM: GTM-TEST123 -->     (unchanged; "gtm-bad12" appears nowhere)
- Clear (wp eval-file .../lut-gtm-set.php clear), then homepage:
    LUMN GTM markers after clear: 0
- Perfmatters, Delay JavaScript "all" on staging (helper "on"), GTM-TEST123 set:
    pmdelayedscript total: 31
    inline GTM snippet (googletagmanager.com/gtm.js) x2   => <script> (not delayed)
    <script id="lumn-ut-tracking-js-extra"> (lumnTrackingConfig) => not delayed
    lumn-tracking.min.js, -events, -forms, -video => no type="pmdelayedscript"
  Same settings with the ID cleared:
    DELAYED <script async src="https://www.googletagmanager.com/gtag/js?id=G-R6W81J1T5L" type="pmdelayedscript" ...
    DELAYED (site's own inline GTM)
    not-delayed lumn-ut-tracking-js-extra, lumn-ut-tracking-js, -events-js, -forms-js, -video-js
  This shows the exclusion comes from our filter, and googletagmanager.com is excluded only while a LUMN ID is set.
  Restored (helper "off"): pmdelayedscript 0, lumn-tracking tags 5, LUMN GTM markers 0. That matches the page before any change (lumn-tracking tags 5).
- Final state on staging: no LUMN container ID set; Perfmatters inactive as before; LUMN Tracking settings as before.
- Requirements checklist:
    [x] 1 Option + validation; not in Import / Export (export/import use a fixed option list, register/tracking-config.php)
    [x] 2 API get/set; works from WP-CLI (proven above) and as any user; change history + Activity Log
    [x] 3 LUMN Tags tab, role-only (code + review; signed-in check: OWNER STEPS A and B)
    [x] 4 Settings-group capability + pre_update guard; also guards the history option and the first-ever add_option path (code + review; crafted POST check: OWNER STEP C)
    [x] 5 Head on wp_head p1, noscript on wp_body_open p1, marker comment, once; skips admin/login/feed/REST/AJAX/Customizer preview
    [x] 6 Perfmatters filter; proven on staging
    [x] 7 Health Check row, role-only (OWNER STEP A/B to see it)
    [x] 8 Version 5.10.0; docs/TRACKING.md entry
    [ ] Signed-in UI checks and WP-CLI text output: OWNER STEPS
- Review findings (independent reviewer, commit 602a8b7): nothing serious. Fixed in b085376: (1) a user without the role could wipe the history through options.php: history now guarded; (2) delete_option wasn't recorded: now recorded; (4) a first-ever add_option from admin code skipped the guard: sanitize_option guard added; smoke-test check that passed regardless: fixed, plus wiring checks. Not changed, by design: a blocked options.php save still shows "Settings saved" (only seen by someone crafting requests); the guard protects wp-admin, not code an administrator runs (any admin can run code through other plugins).

OWNER STEPS (staging: https://stg-lumntestq-staging.kinsta.cloud)
A. Signed in as a user with the company_super_admin role:
   1. Open https://stg-lumntestq-staging.kinsta.cloud/wp-admin/admin.php?page=lumn-ut-tracking&tab=lumntags
      Expect: a "LUMN Tags" tab, the line about LUMN managing the tag, "Current container: not set", the field, and the history table.
   2. Enter GTM-TEST123, click Save container. Open the homepage, View Source, search "LUMN GTM": expect it exactly twice (head and body).
   3. Enter gtm-bad, Save: expect a red error and the value still GTM-TEST123.
   4. Health Check tab, Run Health Check: expect a row "LUMN GTM container: set (GTM-TEST123)".
B. Signed in as a plain administrator (without company_super_admin):
   1. SEO & Tracking: expect no LUMN Tags tab. The URL in A1 shows the Dashboard instead.
   2. Health Check, Run: expect no "LUMN GTM container" row.
C. Crafted POST, as the same plain administrator:
   1. Open https://stg-lumntestq-staging.kinsta.cloud/wp-admin/options.php, find lumn_ut_gtm_container_id, change it to GTM-HACK123, click Save Changes at the bottom.
   2. Expect: the homepage still shows "LUMN GTM: GTM-TEST123" and never GTM-HACK123.
D. Over SSH on staging, from the site root (~/public), paste the output back:
       wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-smoke.php
       wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-set.php gtm-bad12
       wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-set.php show
       wp eval-file wp-content/plugins/lumn-utilities/tests/lut-gtm-set.php clear
   Expect "Success: All LUMN GTM smoke checks passed.", a WP_Error line for gtm-bad12, the history list, then the value cleared. The last command also clears the test ID.

PULL REQUEST
https://github.com/getlumn/lumn-utilities/pull/5 : base main, branch LUT-2.1-protected-gtm, 4 code commits plus this handoff. Ready for the owner's review after OWNER STEPS pass. Do not tag until then.

CALLS CODE MADE
1. Role check by role, not capability (see WHAT WAS DONE). Cost if wrong: another role that should manage GTM would need adding to lumn_ut_gtm_user_has_lumn_role().
2. googletagmanager.com is excluded from Perfmatters delay only while a LUMN container ID is set; lumn-tracking and lumnTrackingConfig are always excluded. Why: on sites without a LUMN container, their own delayed GTM stays as they chose ("no change to existing tracking behavior"). Side effect: once a LUMN ID is set, every googletagmanager.com script on the page is undelayed, including a client's own GTM or gtag (shown on staging). Cost if wrong: one-line change.
3. History is kept in the option always, and also in Activity Log when it's active, because the tab must show the history whichever is active.
4. Extra guards beyond the spec, from review: the history option has the same role guard, and a sanitize_option guard covers first-ever add_option writes. Deletion can't be blocked by WordPress filters, but it is recorded.
5. Test helpers live in tests/ inside the plugin and exit unless run under WP-CLI. They will ship to client sites with the release unless excluded (parked item 1).
6. The Kinsta WP-CLI tool runs commands but never returns their output (its operation IDs are rejected or "not found"), and it accepts no quotes, commas or $, so "wp eval '<code>'" can't be sent. The API was called through wp eval-file helpers, and results were proven from the public homepage.
7. SSH to staging with the owner's existing Kinsta key was blocked by this session's safety check. Code did not retry or work around it. Novamira is not connected to this Claude Code session (no tool, no config entry), so it could not be used either.
8. Worked in a separate worktree (../lumn-utilities-LUT-2.1) branched from origin/main; the owner's local test folder was not touched.
9. Deployed by fast-forwarding test to this branch. The prompt said test was 1 commit ahead of main, but it was 1 commit behind (main had merge b4d32d7), so nothing on test was lost.

SMALL QUESTIONS ANSWERED IN CODE
- Signed-in UI checks: owner will do them (OWNER STEPS).
- Perfmatters check: owner approved turning on Perfmatters delay-all and LUMN Tracking on staging only, then back. Correction: LUMN Tracking was already on before the check; the helper restored the true original state from its backup.
- WP-CLI proof: owner asked whether Code can run it through Novamira. Not possible from this session (call 7); the commands are in OWNER STEP D.

STATUS (for the records serial)
- Milestone "Protected GTM setting": LUT-2.1, Waiting on owner (OWNER STEPS), PR https://github.com/getlumn/lumn-utilities/pull/5, handoff docs/pm/handoffs/LUT-2.1-v1.md.

IN FLIGHT
- Branch LUT-2.1-protected-gtm is deployed on staging through test (test = 1427315, this branch minus the handoff commit). No migration. No live or client-site change. No tag.

PARKED (noticed, not touched)
1. Client releases include tests/ and docs/. Consider a .gitattributes "export-ignore" for tests/ (check first that Plugin Update Checker installs from GitHub's archive zip).
2. LUMN Test "live" environment (lumntestq.kinsta.cloud) returns HTTP 522.
3. The staging site already loads another GTM container (GTM-TCDJVPN6) and gtag G-R6W81J1T5L. Client sites with their own GTM will run two containers once LUMN's is set: possible double-counting, worth a decision in /ga4-setup.
4. Once a LUMN ID is set, the existing Health Check "Google Tag Manager" row and the fleet reporter (register/fleet-reporter.php) will see gtm.js on the site. Expected, but it changes what they report.
5. LUT-1.1 (PR #4) is still open, so CLAUDE.md and docs/pm/CHARTER.md are not on main yet. This branch adds docs/pm/handoffs/ only.
6. The Kinsta MCP tool can't return WP-CLI output (call 6). Worth reporting, since /ga4-setup relies on Novamira or WP-CLI.

Handoff file saved: docs/pm/handoffs/LUT-2.1-v1.md, in PR https://github.com/getlumn/lumn-utilities/pull/5
