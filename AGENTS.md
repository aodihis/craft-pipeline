# AGENTS.md

Rules for any agent working in this repo. This file is constraints, not a description of the code. For how things work, read `docs/`.

## Keep it dead simple

- Do the simplest thing that works. No abstraction until the same code exists three times.
- No new dependency, config option, interface, layer or file unless the task cannot be done without it.
- No speculative features, "for later" hooks or backward-compat shims.
- Prefer deleting code to adding code. Prefer plain functions and small classes.
- If two designs work, pick the one with less code. If you are unsure it is simple enough, it is not.
- Don't refactor, rename or reformat code unrelated to the task.

## Docs are the source of truth

- Read `docs/README.md` first, then only the docs the task touches. Always read `docs/rules/` before writing code.
- `docs/rules/` binds you. Follow it exactly. If a rule is wrong, change the rule first, in its own commit, then the code.
- `docs/decision/` (engineering) and `docs/product/` (product) record why. Don't reopen an Accepted or Rejected decision. To change one, write a new numbered file and mark the old one Superseded. Never renumber, never delete.
- A change that alters behaviour, layout, a rule or a decision updates the matching doc in the same change. Docs and code never disagree.
- A change that adds, removes or alters user-facing behaviour (triggers, steps, settings, permissions, editor UI, run log, or public APIs like custom steps) updates `docs/user-docs/` in the same change—and refreshes any affected screenshots under `docs/user-docs/.gitbook/assets/`.
- Keep docs short and in the existing style. Don't add a doc when an existing one fits. Don't record in docs what the code already shows.
- Don't invent facts about Craft 6, Laravel or a library. Check the source in `vendor/` or the official docs.

## Working rules

- Smallest change that does the task. Touch the fewest files.
- Run the lint and format commands in `docs/rules/tooling.md` before you say you are done. Fix what they report. Never silence a rule to pass.
- Don't edit `tools/`, `vendor/`, `node_modules/` or `public/build/` by hand. `public/build/` changes only through a build.
- Write tests per the `unit-testing` and `test-audit` skills. No tests for code that has no behaviour.
- Don't commit, push or change git config unless asked.
- Say plainly what you did not do or could not verify.

## Skills

Skills live in `.agents/skills/`. `.claude/skills` is a symlink to it. Edit only in `.agents/skills/`. Use a skill when its description matches the task.
