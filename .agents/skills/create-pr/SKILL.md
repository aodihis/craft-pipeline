---
name: create-pr
description: Use when creating or updating a pull request in this repository. Covers pre-PR review and verification, capturing and attaching UI screenshot evidence via feature-screenshots when the PR changes visible UI, and formatting the PR description cleanly.
---

# Create Pull Request

Follow this checklist whenever creating or updating a pull request.

## 1) Verify the branch

Before opening or updating a PR:

1. Run the `review-fix` skill on the branch changes and address confirmed findings.
2. Run the project checks in `docs/rules/tooling.md` for every changed area:
   - PHP: `composer lint`, `composer fmt:check`, and `pest`.
   - Frontend: `npm run lint`, `npm run fmt:check`, `npm run test:coverage`, and `npm run build` (commit `public/build/` when frontend files changed).
3. Push the branch to `origin`.

## 2) Capture UI evidence when visible UI changed

Whenever the PR changes visible UI (Vue pages/components under `resources/js/`, Craft UI screens using `CpScreenResponse` / `Ui`, plugin settings UI, or editor validation/error states), **always attach screenshot evidence** using the [feature-screenshots](../feature-screenshots/SKILL.md) skill:

1. If frontend assets changed, publish the latest `public/build/` to the local Craft 6 project configured in `.env.e2e` (`ddev php craft vendor:publish --tag=pipeline --force` in `CRAFT_E2E_DIR`).
2. Capture focused screenshots at a consistent viewport (`1280x720`, light theme) covering the changed states (default, active/open, error/validation states), saved in the session scratch directory (never committed to the repo).
3. Inspect every captured image before uploading; retake any shot that is clipped, shows stray toasts, or exposes private data.
4. Upload and attach the images using `gh pr edit <number> -R <owner>/<repo> --body-file body.md --attach ./image.png` (requires `gh >= 2.99.0`), and verify the `user-attachments/assets` URL count matches the number of attached images.

If the PR has no visible UI changes, state that no screenshots apply. If no browser or local Craft site is available, say plainly why screenshots were skipped.

## 3) Write the PR body

Write the PR description to a scratch file and pass `--body-file` (avoids shell escaping issues on Windows/PowerShell):

- **Summary:** concise bullet list of what changed.
- **Screenshots:** one-line caption per image with relative `./filename.png` references replaced by `gh pr edit --attach` (omit when no UI changed).
- **Verification:** exact commands run and their results, plus anything skipped or unverified.
