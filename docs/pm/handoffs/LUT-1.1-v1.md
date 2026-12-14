LUT-1.1 | HANDOFF v1
Session: main
Date-time: 2026-12-14 12:08 MST (UTC-07:00)
Status: Done
Skill: LUMN Plan and Build: Code skill, Version 4.1 | Updated 2026-11-29 07:17 MST
Milestone: PM setup

PLAIN-ENGLISH TOP
1. What happened: the Plan and Build standard is installed on its own branch, with a charter, status file, CLAUDE.md workflow section and read-only settings. No plugin code changed.
2. What the owner needs to do: review and, when happy, merge https://github.com/getlumn/lumn-utilities/pull/4 (only Elizabeth merges). Separately, see parked item 1 about a possible API key on an old branch.
3. What comes next: the PM decides on the five conflicts below, then writes the first build serial.

WHAT WAS DONE
- Prefix in use: LUT (new). Last serial before this one: none. No earlier serials, no CLAUDE.md, no status or progress files existed.
- Open pull requests before this serial: none.
- Branches on GitHub before this serial: main, test (1 commit ahead of main, 0 behind), feature/maintenance-checklist (not merged; 9 commits of its own, 100 behind main; last commit 2026-04-01).
- Current CLAUDE.md workflow rules before this serial: none (no CLAUDE.md existed). The only workflow rules were in README.md (listed under conflicts).
- Plugins confirmed available: plan-build-code (LUMN Project Tools) loaded and followed; Superpowers present (brainstorming, writing-plans, subagent-driven-development, executing-plans, test-driven-development, systematic-debugging, requesting-code-review, verification-before-completion, finishing-a-development-branch and others listed).
- Created: docs/pm/CHARTER.md, docs/pm/STATUS.md, docs/pm/handoffs/LUT-1.1-v1.md, CLAUDE.md (PM workflow section), .claude/settings.json.
- Superpowers skills that ran: using-superpowers (session start). No build skills were needed; this serial writes docs and settings only.
- Claude Code settings format checked against the current docs on 2026-12-14: https://code.claude.com/docs/en/settings and https://code.claude.com/docs/en/permissions (space-star rule form, e.g. Bash(git log *); allow rules in a committed project file take effect after each teammate trusts the folder).

SETTINGS ADDED (.claude/settings.json, permissions.allow)
    git status, git status *, git log *, git diff *, git show *,
    git branch, git branch -a, git branch -r, git ls-files *, git ls-tree *,
    git rev-parse *, git remote -v, git worktree list,
    gh pr list *, gh pr view *, gh pr diff *, gh pr checks *, gh run list *, gh run view *,
    php -l *   (test command: the repo has no test suite, so PHP lint is the closest check)
- Left out on purpose: bare "git branch *" (would cover branch deletion), git fetch (writes refs), anything that writes, pushes or deploys.

CONFLICTS FOUND (older rules that conflict with the standard; none changed)
1. README.md "Day-to-day workflow": commit straight onto `test` with `git add .` and push. Conflicts with serial and milestone branches, one pull request per milestone, commit messages starting with the serial; `git add .` can also pick up stray or secret files.
2. README.md "Development happens on the test branch before being merged into main". The standard targets main through pull requests. PM decision needed: do serial and milestone pull requests target main, or test first and then main?
3. README.md "Test deployment pipeline": every push to `test` deploys to the Kinsta test site. Under the standard Code deploys to dev itself (rail 3). PM decision needed: may Code push or merge a branch into `test` to prove a serial, or is that an owner action?
4. README.md "Updates": `main` is production and sites update from tagged releases. The standard agrees that only the owner merges to main and releases, but README does not say who may tag a release. The charter now says only the owner.
5. docs/TRACKING.md tracks its history as "Step 1" to "Step 4". That is an older numbering scheme, not serials. Low impact; the PM may want future steps written as serials.

PROOF OF DONE
- Pull request: https://github.com/getlumn/lumn-utilities/pull/4, base main, branch LUT-1.1-install-standard. File list checked with gh pr view after the final push (see chat).
- settings.json parses as strict JSON (python3 -m json.tool: ok).
- Requirements checklist:
    [x] 1 Report prefix, last serial, CLAUDE.md rules, status files, branches, pull requests
    [x] 2 plan-build-code and Superpowers confirmed
    [x] 3 CHARTER.md, STATUS.md, handoffs folder with this handoff
    [x] 4 CLAUDE.md PM workflow section
    [x] 5 Conflicts listed, not changed
    [x] 6 Read-only and test commands pre-approved, docs checked first
    [x] No plugin PHP, JS or CSS change, no version bump, no deploy, no live-site contact, no secrets
- Review findings: none run; docs-only change.

PULL REQUEST
https://github.com/getlumn/lumn-utilities/pull/4 : ready for the owner's review and merge. Merging does not tag a release, so client sites are not updated by it.

CALLS CODE MADE
1. Worked in a separate folder (git worktree at ../lumn-utilities-LUT-1.1) instead of the repo folder. Why: the repo folder is on `test`, 88 commits behind, with the owner's uncommitted changes (README.md edited, deploy-test.yml renamed to deploytest.yml); switching branches there would have meant stashing or risking that work. Cost if wrong: none; the folder can be removed after merge with git worktree remove.
2. Branched from origin/main and pointed the pull request at main. Why: the standard targets main and main is the repo's default branch. Cost if wrong: retarget the pull request to test (see conflict 2).
3. Wrote STATUS.md with LUT-1.1 as Done with its pull request open. The install serial is allowed to write shared files (rule 6.7).
4. Used php -l as "the test command" because the repo has no test suite or composer setup.

SMALL QUESTIONS ANSWERED IN CODE
- Who is the owner and who may merge? Answer: owner Elizabeth Frederickson; only Elizabeth merges.

BIG QUESTIONS FOR THE PM
- None (status Done). Conflicts 2 and 3 need PM decisions before the first build serial.

PARKED (noticed, not touched)
1. Branch feature/maintenance-checklist has commit messages saying "bake default webhook URL and API key into plugin source". If a real key is in that branch, it is in GitHub history. I did not open the files. Owner: check, and if a real key is there, rotate it and remove the branch.
2. The same branch holds an unrelated Replit TypeScript monorepo (replit.md, lumn-utilities/ subfolder). Likely stale; owner to decide whether to delete it.
3. The owner's local `test` checkout has uncommitted changes: README.md edited and .github/workflows/deploy-test.yml renamed to deploytest.yml. Left untouched.
4. The local `test` checkout is 88 commits behind origin/test.

Handoff file saved: docs/pm/handoffs/LUT-1.1-v1.md, in PR https://github.com/getlumn/lumn-utilities/pull/4
