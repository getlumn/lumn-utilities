# LUMN Utilities: project charter

Standard: LUMN Plan and Build, Version 4.1
Installed by: LUT-1.1, 2026-12-14 12:08 MST

## Serial prefix

`LUT`. Serials are written `LUT-N.R` with a dash and no leading zeros (for example LUT-1.1, LUT-2.3).
There were no serials in this repository before LUT-1.1.

## Goal

Maintain and extend the LUMN Utilities plugin used on LUMN-hosted client sites.

## People

- Owner: Elizabeth Frederickson. Pastes prompts and handoffs between the PM chat and Claude Code, answers small questions, runs production releases.
- Who may merge: only Elizabeth Frederickson. Claude Code never merges.
- PM: the Claude chat that writes serialized prompts.
- Code: Claude Code, building with Superpowers inside each prompt's goal and limits.

## What is live

- The released LUMN Utilities plugin on LUMN client sites (production version 5.9.1 at install time).
- `main` is production. Client sites update through Plugin Update Checker from this repository's `main` branch and GitHub Releases. A tag or release on `main` reaches client sites.
- `test` auto-deploys to a Kinsta test WordPress environment through GitHub Actions on every push (`.github/workflows/deploy-test.yml`).

## Hard rules

1. Claude Code never merges a pull request, never tags or publishes a release, and never deploys to production.
2. No contact with any live client site unless the prompt is Tier 3 and records the owner's go.
3. No version bump unless the prompt asks for one.
4. Installing or updating the plugin must never change a site's existing tracking behavior (see `docs/TRACKING.md`). New features stay opt-in and off by default.
5. No protected health information in code, fixtures, prompts or handoffs. Website forms collect only basic contact and scheduling details.
6. Keep changes additive: existing shortcodes, options and REST routes keep working for sites that have not opted in.

## Spending limit

None. No spending of any kind without the owner's go recorded in a Tier 3 prompt.

## Where secrets live

Never in the repository, a prompt, a handoff or chat. Deploy credentials live in GitHub Actions secrets for this repository. Site-level values (for example the fleet reporter constants) live in each site's `wp-config.php` on the server, not in plugin source.
