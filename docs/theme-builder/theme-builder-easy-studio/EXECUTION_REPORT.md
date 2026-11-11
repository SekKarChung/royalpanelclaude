# Easy Studio execution report

Date: 2026-11-10

Steps 1 to 13 were applied in plan order by one script that enforced the plan's match rules. Their verifications ran together after the last edit, not between steps. The same edits had passed step-independent checks on a scratch copy first.

| Step | Result | Notes |
| --- | --- | --- |
| 0 Baseline | PASS | 6 files in `backups/easy-studio-pre/`. `test:builder:js` and `test:builder:php` exit 0 before edits. |
| 1 Switch and module load | PASS | `php -l` clean. |
| 2 Module | PASS | `node --check` exit 0. |
| 3 Build list | PASS | One `easy-studio` entry. |
| 4 Unit tests | PASS | `easy_studio_test.cjs` passes. `package.json` valid. |
| 5 Editor connection | PASS | `node --check` exit 0. Two `ThemeBuilderEasyStudio` lines. |
| 6 Template controls | PASS | `ftSwap` 1, `ft-easy-label` 4. |
| 7 Home and Site style markup | PASS | Two heading lines. |
| 8 CSS | PASS | `designer_v2_contract_test` 35 of 35. Brace balance 0. |
| 9 Template wording | PASS | No stale phrases left. |
| 10 Editor wording | PASS | No `press Go live` left. |
| 11 Picture field | PASS | `inspector_image_contract_test` passes. |
| 12 Existing tests updated | PASS | Five `data-easy-step-goto` lines. Old Save label removed from both specs. Edited specs were not executed. |
| 13 New tests | PASS | Contract test 15 of 15. Browser spec lists 6 tests but was not executed. |
| 14 Build and automated checks | PASS | Build, `--check`, `test:builder:js`, `test:builder:php` all exit 0. Three new asset copies exist. |
| 15 Browser tests | FAIL | Full run `artifacts/builder-release-58f9ce4b`: 99 passed, 2 failed, 13 did not run. All 6 Easy Studio tests passed. Targeted rerun `artifacts/builder-release-7fedca49`: 8 passed, 1 failed, 13 did not run. |
| 16 Visual checks | NOT RUN | Needs an admin login to the real builder. |

## Mismatches and failures

1. `builder-usability.spec.js:327` "preview add: exactly one section is added from the preview" failed in both runs. `#ftDelete` stays hidden after the added section is selected, so the floating toolbar did not appear. Root cause not confirmed. The 13 later tests in that serial group have not run against Easy Studio.
2. `builder-zzz-first-owner.spec.js:29` failed in the full run (a heading click selected its section) and passed in the targeted rerun. It depends on test order. Earlier reports describe the same intermittent behaviour.

Seen in failure screenshots, in Phone preview at 1440 px:
- The labelled floating toolbar wraps onto two rows.
- The footer breadcrumb is clipped by the sample note and View as control.

Step 16 visual checks remain NOT RUN.

## Follow-up fix (supersedes the Step 15 failure above)

Cause of failure 1, measured with a temporary test: in Phone preview the labelled toolbar wrapped across the full preview width, and its Move up button covered the click point. The section moved to the top and scrolled out of view, which hid the toolbar. The problem occurred with Easy Studio and not with `?studio=guided`.

Changes outside the original plan, appended to `assets/css/admin/builder.css`:
- Toolbar labels are hidden when the preview device is Phone.
- The sample-data note is hidden when a section is selected, so the breadcrumb has room.
- The View as control is limited to 170 px.

After the rebuild, `test:builder:js` and `test:builder:php` exit 0. Full browser suite `artifacts/builder-release-00cb4bc4`: 114 passed, 0 failed, 0 did not run.

## Second improvement round (real-screen review)

Applied after reviewing screenshots of the running builder. Previous CSS, template and editor files are in `backups/easy-studio-round1/`. The last CSS rule (notices do not block clicks) was added after that backup.

- Escape closes the More menu first. In Easy Studio it clears the selection and no longer leaves the builder.
- Desktop preview fills the canvas height. Phone and tablet previews are centred.
- Guide bar is one row. Duplicate tip notice removed. Phone-view notice no longer appears over Home.
- Edit panel: compact selection header, full-width text field, tab labels no longer cut off.
- Breadcrumb uses plain words (Heading, not H1).
- Pages list is shorter per row and shows more pages. Colour looks have names.
- Review dialog text sizes corrected and wording changed to publish. Home primary buttons use the primary colour.
- Notices let clicks pass through to the preview, except their own buttons.

`editor_ux_contract_test.js` had one pinned wording updated to match the new copy. Two tests were added to `builder-easy-studio.spec.js`.

Results: `test:builder:js` and `test:builder:php` exit 0. Full browser suite `artifacts/builder-release-46db0349`: 116 passed, 0 failed, 0 did not run.

Step 16 manual visual checklist remains NOT RUN.
