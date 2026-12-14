# CLAUDE.md

## PM workflow

This project follows the LUMN Plan and Build standard, Version 4.1. Project details are in `docs/pm/CHARTER.md`; serials and milestones are in `docs/pm/STATUS.md`; handoffs are in `docs/pm/handoffs/`.

- Tracking, serials, prompts, handoffs, who gets asked and the safety rails: follow the `plan-build-code` skill from the LUMN Project Tools plugin.
- Building: follow the Superpowers plugin (writing-plans, subagent-driven-development or executing-plans, test-driven-development, systematic-debugging, requesting-code-review, verification-before-completion).
- The settings in `plan-build-code` section 4 answer Superpowers' setup questions (worktrees, finishing a branch, never working on main). Do not ask the owner those.
- Where `plan-build-code` and Superpowers differ, `plan-build-code` decides who gets asked and what is tracked; Superpowers decides how the work is built.
- This section replaces any older workflow rule in this repository. Older rules that conflict are listed in `docs/pm/handoffs/LUT-1.1-v1.md` for the PM to decide on.
