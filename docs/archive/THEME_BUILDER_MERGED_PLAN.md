# Theme builder: merged execution plan (decision record)

Decision: the main plan is `docs/theme-builder-ux-2026-11-10/IMPLEMENTATION_PLAN.md` (Steps 1–15). Two pieces are taken from `THEME_BUILDER_GUIDED_STUDIO_IMPLEMENTATION_PLAN.md`. Guide me (Steps 5–6 of that file) is deferred.

## Status

| Piece | Source | Status |
| --- | --- | --- |
| Action-first edit panel (CSS reorder: text box before the extra notes) | Guided Studio Step 2.3 | **Applied** to `assets/css/admin/builder.css`, appended block "Round E / Step 2 (goal merge)". Backup: `backups/goal-merge-pre/builder.css`. `designer_v2_contract_test` 35/35, `round_c_ux_contract_test` passes. Browser check still to do. |
| Lock note shorter + simpler empty state (JS text) | Guided Studio Steps 2.1–2.2 | **Applied** in `friendly-inspector.js`. Covered by the JS suite. |
| Publish dialog: pinned footer, v2 title and confirm labels | Guided Studio Step 4 | **Applied** (markup in `themes-builder.php`, `publishConfirmLabel()` and title in `editor-app.js`, CSS block "Round E / Step 4"). Backups in `backups/goal-merge-pre/`. `npm run test:builder:js` exit 0. Browser check still to do. |
| Notice lane limit (max 2, no duplicates) | Guided Studio Step 1 | **Applied** in `editor-app.js` and `builder.css`. Browser check not run. |
| Guide me task coach | Guided Studio Steps 5–6 | **Applied** (`task-coach.js`, `#bldCoach`, ⋯ menu item, tests). Stand-in-page browser harness 16/16; real-page browser check not run. |
| Canvas label without the word "Section:" | Guided Studio Step 3 | **Applied** in `editor-app.js`. Browser check not run. |

## Main plan progress

- Step 1 (`assets/js/builder/beginner-workspace.js`, new file, copied verbatim from the main plan): **created**. Lints clean, `node --check` passes, no fetch/serialisation. Not yet loaded by the template and not in `build_builder_assets.cjs`; that is Step 2 onward.
- Step 2 (guided markup in `themes-builder.php`, Actions A–H): **applied**. Every new id appears once; the module loads before `editor-app.js`; backup `backups/goal-merge-pre/themes-builder.step2-pre.php`. Checks: 9 PHP contract suites pass on PHP 8.3 (`C:/Users/karch/AppData/Local/Microsoft/WinGet/Packages/PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe/php.exe`); the XAMPP PHP 8.0.30 cannot run `preview_contract` because `vendor/` requires PHP 8.2+. The shell-class assertion in `designer_v2_contract_test.js` was updated for the new `bld-guided` class. Browser check: not done.
- Steps 3–8, 13, 14: **applied and tested** (see `docs/theme-builder-guided-execution-report.md`). Step 4 (inspector scope) and Step 5 (CSS) applied. `npm run test:builder:js` exit 0; `npm run lint:builder` exit 0; PHP 8.3 suites exit 0.
- Steps 9–12 (Playwright specs): **written and listed** (`npx playwright test --list`: 108 tests, 13 files, exit 0). **Not run**; need an admin login for a copy site.
- Step 15: report written with NOT RUN entries for browser checks.

## Order

1. Main plan Steps 1–15 as written (the main plan's Step 1 is the presentation module; its Step 3 covers the dialog).
2. Inside main-plan Step 3: apply the publish-dialog pieces from the Guided Studio file.
3. Inside main-plan Step 4: apply the lock-note and empty-state text changes.
4. Add the notice lane step and the canvas label change.
5. Revisit Guide me once Studio Home guidance is stable.

## Rules that stay in force
- Edit source only; `npm run build:builder` generates `.min.js` and `public/`.
- Keep CRLF line endings in existing files.
- A UI state never enables publish; the existing frozen-manifest and comparison checks remain the gate.
- Back up each file before editing (`backups/`).

## Not verified
- No browser check of the reordered edit panel yet (needs an admin login on a copy site).
- The main plan itself has not been executed.
