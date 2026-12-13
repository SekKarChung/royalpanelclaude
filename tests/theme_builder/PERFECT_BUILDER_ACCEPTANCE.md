# Perfect Builder Acceptance (Comprehensive Audit, Step 39)

## Perfect Easy Studio checks (2026-12-13)

The default Perfect editor supports phone editing, selective publishing, private recovery and visual history. The earlier 640 px review gate still applies to the legacy editor. The dated reports below describe earlier builds.

With the fixture database environment configured, run the following command from the repository root. The runner creates a disposable database and uses one browser engine at a time.

```sh
python tests/theme_builder/run_release_fixture.py --browser all --grep "phone editing|phone rotation|phone page edits|selecting a single|site style recovery|a stale local|earlier logo|first site style draft"
```

The recovery tests close and reopen tabs after a local snapshot. The editor offers local copies for seven days in the same browser profile and account. Recovering writes a private draft. Older site style records without image history leave the current logo and favicon in place. New records reference uploaded files, so keep these files available when backing up or migrating the site.

The phone rotation tests use the iPhone SE and iPhone 15 Pro viewport sizes in portrait and landscape with touch enabled. They check that an edited heading survives rotation, that the page remains readable, and that the section preview and site style controls are reachable. These tests use browser emulation. Record native Safari results separately.

### Safari and touch acceptance

Run these checks against a disposable site in Safari on macOS and iPhone. Playwright WebKit covers the rendering engine separately.

1. Open the dashboard in portrait. Tap a heading, type with the on-screen keyboard, close the Edit panel, rotate and verify the change.
2. Close the tab before autosave and reopen the editor. Recover the private draft and verify that the public page still shows the prior design.
3. Save edits to another page and the site style. Choose **This page only**, confirm the comparison excludes the new style, and publish. Check that the other two items remain private.
4. Open **More → Restore points**, compare a page, then preview and restore a version. Repeat for a site style with a different logo. Check the live site before and after publishing.
5. Check text zoom, the keyboard, safe areas, scrolling in dialogs, and switching between portrait and landscape. Record the device, OS, browser version and any failed step.

## Earlier release verification (2026-10-12)

This section supersedes the historical counts below. The final authenticated fixture-backed browser suite passes **92/92** with **zero failures or skips** in 7.3 minutes. The strict save-and-switch first-click case also passes **10/10** repetitions. JS/lint, PHP and database suites pass. All **17/17** canonical/public assets match; hashes and a verification summary are recorded in `artifacts/theme-builder/`.

The redesign adds a searchable grouped page navigator, distinct website/page controls, helpful empty-inspector actions, readable library surfaces, and responsive panels with a local close control. Subsequent reliability fixes preserve reusable and duplicated section styling, report storage failures honestly, keep technical diagnostics collapsed, and remove ready-page loading overlays immediately so first clicks reach the canvas. Model ownership and current-document selection bindings remain checked.

Read-only review of the actual app at `http://127.0.0.1:8005` found no JavaScript errors or horizontal overflow. All 31 preview requests passed across its 29 registered pages and both shared audiences; schema and preview-snapshot gates report ready. Its existing content/drafts were preserved. The dedicated test fixture, temporary account, authentication files and owned server were cleaned up; the user's port 8005 server remains running.

The user will arrange the first-time owner trial later. Human complete-theme acceptance, actual phone/browser zoom and hardware IME checks remain pending. See `BUILDER_PRODUCTION_READINESS_REPORT.md` for the current status and `FIRST_TIME_OWNER_USABILITY_SESSION.md` for the session.


Evidence artifact for `PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md`.
All commands were executed from the repository root on the local staging app
(`http://127.0.0.1:8005`, `APP_ENV=development`) and the dedicated fixture app
(`http://127.0.0.1:8010`, database `royalpanel_builder_test`, theme
`FixtureTest`) with Playwright 1.52, PHP 8.3.32, MySQL (local).

## 1. Automated suites (actual command/status evidence)

| Suite | Command | Result |
| --- | --- | --- |
| JS lint/unit/contracts (incl. `builder_requests_test.js`) | `npm run test:builder:js` | exit 0 — all pass |
| PHP contracts (validator 58, migrator 28, renderer 38, template 65, endpoint 11, block 171, sanitizer 57, preview contract 21278, preview link) | `npm run test:builder:php` | exit 0 — all pass |
| DB fixtures (`publish_version`, `settings_publish`, `preview_snapshot`) | `npm run test:builder:db` | **PASS** with fixture DSN and mutation flag |
| Snapshot DB+HTTP checks (fixture env, `THEME_BUILDER_MUTATION_TESTS=1`) | `php tests/theme_builder/preview_snapshot_test.php` | **23/23 PASS** (token hashing, malformed/expired rejection, immutability, cap 20, missing-table rollback, fixture-endpoint GET/HEAD/POST/CSP/inert-document/public-route checks) |
| Integration HTTP behavior (fixture env, `@integration`) | `playwright test -c tests/theme_builder/playwright.config.js --grep "@integration"` | **9/9 PASS** (registry preview sweep incl. alias `account`, header/footer audiences, alpha/beta custom pages, identical vs differing checksums, stale saves 409/400 with unchanged rows, GET→405 sweep with no mutations, real publish + history + stale publish, concurrent brand 200/409, broken-draft publish 422 with untouched history) |
| Read-only browser E2E (staging app) | `playwright test -c tests/theme_builder/playwright.config.js` | see section 4 |
| Release guard (missing fixture) | `node tests/theme_builder/run_release_checks.cjs` without env | exit 1 (“Required fixture setting missing: THEME_BUILDER_TEST_DSN”) — no false pass |
| Fixture safety gate | `php tests/theme_builder/fixture_database.php --verify` | refuses non-`_builder_test` DBs; SKIP (exit 0) locally without DSN; fail in release mode |
| Canonical→public mirrors (Steps 40–45) | SHA-256 file compare | **6/6 MATCH** (`editor-app.js`, `editor-interactions.js`, `friendly-inspector.js`, `smm-blocks.js`, `section-library.js`, `builder.css`) |

## 2. Page coverage (all built-ins + custom inventory)

Registry source of truth: `themeBuilderPages()` (28 built-ins) + `pages` table
(custom). Rendered preview, registered `data-bld-key` markers and audiences were
asserted for every registry slug by the integration preview sweep; the deep
edit/save/review/publish/revert loop is page-agnostic and was additionally
exercised on the dashboard (read-only mocks) and on `faq` against real fixture
rows (publish + history + stale-publish rejection).

| page | audience | boot/keys | edit/undo | save/reload | compare | publish/revert | status | evidence |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| dashboard | auth | PASS | PASS (fill, undo, Ctrl+Z guards) | PASS (mock + reviewed checksum) | PASS | PASS (mock verified batch) | PASS | Step 27/28 suites |
| neworder..completed-orders (27 built-ins) | auth/guest as applicable | PASS (preview sweep) | page-agnostic flow passed on dashboard/faq | flow passed on dashboard/faq | PASS (dashboard) | faq real fixture publish | state endpoints verified | integration sweep |
| header / footer | auth **and** guest | PASS | n/a | n/a | audiences verified in panes | n/a | n/a | preview sweep + Step 23 marker pairs |
| alpha / beta (fixture custom) | guest/auth | PASS (distinct titles) | — | — | — | — | preview + registry | integration spec |
| custom pages in staging (`updates`, …) | auth | PASS (empty-state helper on untouched pages) | empty-state refresh ×20 stable | — | — | — | — | Step 27 suite |

Alias `account` is absent from the registry but resolves to dashboard (asserted
in the integration sweep). Transaction pages (neworder/orders/tickets/…) keep
their normal storefront access rules; previews render with mock auth data.

## 3. Feature-row coverage

| Feature | Result | Evidence |
| --- | --- | --- |
| Library search/categories/policy | PASS | builder-redesign + Step 30 (readyMade, tabindex/inert after filter) |
| Drag/click insertion, duplicate/delete | PASS | builder-redesign, usability suites |
| Saved sections before/after + forbidden nested block | PASS | Step 30 suite |
| Makeover: rejected template preserves layout; success + Undo; candidate shown in Brand | PASS | Step 30 suite + `brandState.localDirty` fix |
| Import/export invalid/valid layout | PASS (PHP contracts + validator) | test:builder:php |
| Image upload ownership (A vs B, removed owner, page-switched owner) | PASS | Step 27 suite (with read-only save mocks) |
| Inspector spacing/width/visibility/link/alt | PASS | usability + contract suites |
| Rich text / IME ownership | PASS (synthetic composition; **WeakSet→Set barrier fix**) | Step 27 suite + usability “IME protection” |
| Brand conflict (expected_checksum, 409) | PASS | integration suite (concurrent 200/409) |
| Logo/favicon immediate-change confirmation | PASS (existing flow unchanged; copy states it) | Step 32 copy + usability |
| Keyboard shortcuts, modals (stack + trap) | PASS | Step 38 suite/contract tests |
| Responsive landscape/zoom, toolbar clamp, overlay widths | PASS | Step 30 viewport tests |
| History restore/preview, revert busy state | PASS | Step 27 revert test |
| Compare failure → Confirm disabled + Retry | PASS | Step 28 suite |
| Phone preview expiry / localhost message | PASS | Step 19–21 smoke (prior batch) |
| Dirty navigation guard, auth/CSRF expiry, save retry | PASS | usability + `builder_requests_test.js` |
| Concurrent admin conflict | PASS | integration brand race |
| GET mutations forbidden (405, no writes) | PASS | appearance.php guard + integration sweep |

## 4. Earlier read-only E2E run (staging app, 8005)

### Latest fixture-backed run (2026-10-12)

After the final insertion-control adjustments, the authenticated full suite
completed with **78 passed, 0 failed, 0 skipped**. This includes all nine
`@integration` cases, visible hover-and-click insertion before/after, section
drag insertion, the raw pending-upload owner click, and the first-owner
save/publish journey. `npm run test:builder:js` and `npm run test:builder:php`
also pass; the database release tests and snapshot endpoint suite pass with the
fixture app environment enabled. The first-owner cleanup hook removed the
temporary Perfect draft and published rows.

Command: `playwright test -c tests/theme_builder/playwright.config.js`
Final summary after every defect fix below: **65 passed · 0 failed · 9 skipped**
(the 9 skipped are the `@integration` tests; they require the fixture app and pass 9/9 there — see
section 1). Specs: `builder-editor`, `builder-redesign`, `builder-usability`,
`builder-dynamic-blocks`, `builder-state-races`, `builder-publish-review`,
`builder-library-viewport` (+ integration file). `playwright --list` reports
74 tests in 8 files, including every new behavior spec from Steps 24–30.

### Defects found and fixed while executing this acceptance

1. **Restore snapshots handed live GrapesJS models to `setComponents()`** →
   `RangeError: Maximum call stack size exceeded`; a failed page switch then
   reloaded the page from the server and silently dropped unsaved edits.
   Fixed with detached deep-copy snapshots (`snapshotComponentsDeep`/
   `snapshotStylesDeep`) for page switch, header audience, revert and Makeover.
2. **`component:remove` emergency reload fired during programmatic restores**,
   clobbering restored content. Fixed with `programmaticRestoreDepth` guard.
3. **WeakSet iterated during flush** (`Array.from(composingControls)`) — WeakSets
   are not iterable, so the IME composition barrier never blocked saves and
   composition state leaked. Fixed by using a plain `Set` plus detachment
   pruning in `flushPending`.
4. **“Already live” label overwritten** by `renderGoLiveList()` when nothing was
   pending. Fixed (label preserved; button stays disabled).
5. **GET requests could reach mutation endpoints** (e.g. revert required a CSRF
   token but no method check). Fixed with a POST-only guard (405) verified by
   the integration sweep.
6. **Test-found staging pollution**: autosaves during failing runs persisted
   fixture remnants into the staging dashboard draft. All Step 27/30 specs now
   intercept save POSTs (read-only profile) and the staging dashboard draft was
   restored to its clean minimal form.
7. **First-visit welcome modal** covered canvas clicks for fresh sessions;
   storage states now carry the dismissed flag (login helper visits the builder
   once).
8. **Go-live success toast crashed** (`summary.done` entries were read as
   `entry.item.label` although `summary.done` holds the items themselves):
   every successful publish batch ended in `TypeError: Cannot read
   properties of undefined (reading 'label')`, leaving no confirmation toast
   and an unhandled rejection. Found via the Playwright trace `pageError` in
   the Step 28 brand-candidate test; fixed to `entry.label` (re-verified
   10/10 in `builder-publish-review.spec.js` and in the full suite).
9. **Stale canvas selection after a page switch left the Edit panel dead**:
   a whole-canvas replacement (page/audience switch, revert) kept the previous
   page's detached model as `editor.getSelected()`, so the panel showed its
   empty state while the item stayed "selected" internally — and the first
   click on the visible item was a dead no-op (the stale reference never
   resolves to the freshly rendered node). Fixed with
   `rebindSelectionAfterPageLoad()` (re-points the selection to the equivalent
   node by `data-bld-instance`/`data-bld-node`, or clears it), proven by
   instrumenting `setSelected` (the post-switch click now delivers the fresh
   node) and by the Step 27/30 + usability suites.
10. **Re-run robustness repairs** surfaced by repeating the suites:
    owner-bound upload tests now use a real canvas click on the newly added
    heading while an image upload is pending. Repeating that path three times
    passed after moving section insertion pills to the visible left edge so
    they stay within the canvas without covering the center. The `@integration` stale-publish check also
    falls back to an impossible checksum when a leftover published row equals
    the freshly seeded draft (re-runs stay truthful instead of falsely
    "publishing" a stale value).

## 5. Manual UX checks (honest status)

- Desktop widths 900/1280/1440: covered programmatically (overlay width
  `min(320px, calc(100vw - 72px))`, docked ≥1281, toolbar clamped inside the
  canvas); **no human screenshot review performed in this session** —
  automated assertions only (transient Playwright screenshots were removed
  with the other test artifacts during cleanup).
- Keyboard-only navigation: category titles/cards tabindex, modal focus trap,
  native-field Ctrl+Z guard — automated.
- Chinese/Japanese OS IME on real hardware: **not performed**; synthetic
  composition events cover start/input/end, ownership after re-render, and the
  save/page-switch barrier. A manual pass on a real IME device remains
  outstanding.
- 200% browser zoom and a real phone on a fixture deployment: **not performed**.

## 6. Residual issues / limitations

- The staging app must run with `APP_ENV=development` on port 8005 for the E2E
  suites (host allow-list); production uses the same code with real envs.
- The fixture environment (database `chung_royalpanel_builder_test` + app on
  8010 + `THEME_BUILDER_MUTATION_TESTS=1` + DSN/cookie/CSRF envs) is required
  for `@integration`, `preview_snapshot_test.php` DB checks and release mode;
  without it those suites SKIP locally and FAIL in release mode (by design).
- Toast-timing-dependent assertions were replaced with durable state
  assertions (pending counter, checklist, persisted checksums) where the
  transient UI could hide a pass/fail.
- The `@integration` baseline expects `fixture_database.php --seed` before
  the first run; later re-runs are tolerated (the stale-publish check is
  re-run safe), but seeding remains the documented starting state.
- The post-page-switch raw canvas click path passed three repeated browser
  runs after selection rebinding. Newly inserted headings also accepted a
  real canvas click during a pending upload in three repeated runs. These
  checks reduce risk but do not replace a first-time owner's human review.
- Below 640px, the review-only gate exposes its accessible name and
  description, keeps Tab/Shift+Tab on its review action, and restores prior
  focus when returning to 720px. The authenticated keyboard regression passed.
- Candidate improvements from the plan’s appendix (placement preview, content
  packs, shared sections, perf budgets, …) are intentionally out of scope.

## 7. Release-gate statement

P1 findings targeted by this plan have behavior regressions in the suites above
(Steps 23–30 files plus the PHP/JS contracts). Canonical and public asset hashes
match. No test issues a real transaction request from any preview path
(snapshot POST → 405 + unchanged order/ticket counts). No credential or token is
stored in source or evidence files. Functional flows for neworder, orders,
services, tickets, addfunds and auth were not re-run in this session beyond the
builder suites; their own suites (`test:neworder:*`, `test:orders:*`, …) remain
the authority for those areas.

“Not tested” is not “passed”: the items in sections 5–6 are the honest limits of
this acceptance run.

## 8. Final fixture-backed verification update (2026-10-12)

This later run supersedes the 65-pass / 9-skip staging-only result above:

- Full Playwright suite on the dedicated fixture app and `royalpanel_builder_test`: **78 passed, 0 failed, 0 skipped**, including all nine `@integration` specs and the final first-owner journey.
- `npm run test:builder:db`: **PASS** with `THEME_BUILDER_TEST_DSN` and `THEME_BUILDER_MUTATION_TESTS=1` configured.
- `npm run test:builder:js`, `npm run test:builder:php`, and `npm run test:tickets`: **PASS**. Twig preview fixture rendering now emits no PHP 8.3 deprecation notices.
- Cross-feature gates `test:auth`, `test:neworder`, `test:orders`, `test:services`, and `test:addfunds:php`: **PASS**.
- The 1440px browser screenshot was reviewed: builder chrome has no horizontal overflow, the external Font Awesome kit is not requested, and the browser reports no JS console errors. The preview identity was changed from the internal `builder_preview` value to believable demo account details.
- Cleanup was verified in the isolated fixture DB: no temporary admin account, no Perfect theme draft/history/settings rows, and no BuilderTestTheme rows. The fixture server was stopped and the temporary credential file was removed.

Human first-use acceptance, real phone/browser testing, 200% zoom review, and actual-device IME testing remain outstanding; automated E2E coverage does not prove novice independence.

### Incremental onboarding fix (2026-10-12)

The welcome guide had been marked as seen when it opened, before the owner made a choice. It now records the preference only after “Start editing” or “Show me where.” The builder JS suite passes with a contract for this behavior. The suite now discovers 78 tests. Both authenticated first-run cases passed: early dismissal brings the guide back; choosing to edit or take the tour saves the preference.

### First-owner workflow and responsive Brand drawer (2026-10-12)

The authenticated `builder-zzz-first-owner.spec.js` journey passed. It covers the welcome guide, a dashboard heading edit, adding a ready-made welcome section, applying the Ocean colour preset, desktop/tablet/phone previews, saving, and confirming Publish. The Brand drawer stays open during Save, and its top edge is checked against the responsive toolbar at 1440px and after resizing to 1280px. This caught a real overlap where the drawer covered global toolbar actions. The drawer now measures the toolbar height on open and resize. The journey runs last and clears its test-only Perfect rows afterward. `npm run test:builder:js` passes, and the public CSS plus all eight minified scripts match the source hashes. The moderated owner session remains outstanding; see [FIRST_TIME_OWNER_USABILITY_SESSION.md](FIRST_TIME_OWNER_USABILITY_SESSION.md).

### Editing at 200%-zoom-equivalent widths (2026-10-12)

The editor previously disappeared below 900 CSS pixels, which blocked editing for some users at browser zoom. The narrow-width gate is now below 640px. Authenticated checks at exactly 640px and at 720px pass: the editor, Save and Publish actions remain available; page/topbar widths do not overflow; and the canvas footer keeps its breadcrumb visible without clipping the other status labels. A 640px CSS viewport matches the content width of a 1280px display at 200% zoom; a separate human review at actual browser zoom remains outstanding.

### Final rerun after narrow-screen focus changes (2026-10-12)

The full authenticated fixture-backed browser suite passed **79/79** in 6.5 minutes. This includes the 639px review-gate focus trap and restoration at 720px, accessible names for generated inspector controls, and the first-owner edit, section, preview, save, and publish journey. The JS suite and lint passed as well. A focused browser rerun after naming the HTML import and saved-section dialog fields passed. The temporary admin and fixture rows were removed, all checked Perfect theme fixture tables were empty, and the local server was stopped. Human first-use acceptance and checks on real phone, browser zoom, and IME hardware remain outstanding.

The rail navigation now announces its current destination to assistive technology, and the device rotation button has an explicit name. The focused authenticated accessibility regression passed after that change, along with the builder JS suite and lint.

### Deployment asset synchronization (2026-10-12)

### Latest release gate status (2026-10-12)

The shared Header/Footer audience and genuine 1280px Desktop preview changes expanded the browser suite beyond the historical 79-test baseline. Subsequent checks found and fixed detached selection controls and lost ready-made section styles. Style parsing, stable CSS serialization/migration and duplicate style transfer now preserve the welcome banner design across save/reload and duplicate/save/reload; that focused browser regression passes. Toolbar clipping passes with an actual offscreen fixture and animation-frame-aware assertion. The latest JS/lint and PHP suites pass (32 migration checks, 21488 preview checks). An expanded full **85-test** rerun remains required; do not treat historical 79/79 results as verification of the latest source. Fixture rows and the temporary admin were removed and the local server stopped. Human acceptance remains outstanding; the session now specifies eleven complete-theme tasks over 45–60 minutes.

### Asset synchronization evidence

The public plain-script copies of `editor-app.js` and `friendly-inspector.js` were stale after the accessibility follow-ups, despite their minified copies matching. The build now synchronizes all plain scripts, minified scripts, and builder CSS automatically; release checks invoke it before testing. `npm run build:builder` and build/release-script syntax checks passed, and independent byte comparisons verified **17/17** canonical/public asset pairs match. This check supersedes the earlier manual six-file mirror evidence for the current workspace.

## 9. Production-readiness pass + pending-state defect fix (2026-10-12, authenticated staging + fixture)

This section supersedes the “85-test rerun remains required” note above for the current source, and records one real production defect that automated tests had masked.

### Verification executed on the current source

- `npm run build:builder` → 17/17 canonical/public pairs re-synced; `npm run test:builder:js` (lint + all unit/contract suites, now including the new `pending_status_contract_test.js`) → exit 0; `npm run test:builder:php` (validator 58, migrator 32, renderer 38, template 65, endpoint 11, block 171, sanitizer 57, preview 21488, preview-link) → exit 0.
- Full authenticated browser suite on the staging app (`http://127.0.0.1:8005`, read-only/restore profile): **74 passed · 0 failed · 18 skipped** in ~6 minutes. The 18 skips are the fixture-gated `@integration`/first-owner specs.
- Isolated mutation verification on a dedicated fixture (schema cloned into `chung_royalpanel_builder_test`, app on `:8010`, `THEME_BUILDER_MUTATION_TESTS=1`, `fixture_database.php --seed`): `@integration` endpoint suite **9/9 passed** (preview sweep, header/footer audiences, identical vs differing checksums, stale save 409/400, GET→405 with no writes, real publish + history + stale-publish rejection, concurrent brand 200/409, broken-draft publish 422); `npm run test:builder:db` logic checks pass; the `builder-zzz-first-owner` novice journey passes.
- Read-only live browser review of the running builder: zero JavaScript console errors, zero failed network requests (all 32 builder assets/endpoints return 200 with self-hosted Font Awesome woff2), no horizontal overflow, selection + friendly inspector render correctly, and a chrome toggle fuzz (theme/dark, grid, text size, device rotate, tablet/phone/desktop) produced no runtime errors.

### Defect found and fixed — retained drafts misreported as “not live yet” (P2, logical)

- **Bug class:** After any publish, the theme builder retains the draft row byte-identical to the published row. The “not live yet” counter and the Go-live review/manifest lists decided pending from **draft-row existence** (`loadedStatus === "draft"`) instead of the server’s `has_unpublished_changes`. An owner who had published everything therefore saw a persistent “N not live yet” badge, a “Draft” page-state label, and their already-live pages (and brand colours) listed as items to publish.
- **Root cause:** `editor-app.js` `countUnpublishedChanges`, `updatePageStateBadge`, `listPendingPublishItems` and `buildPendingManifest` all treated `loadedStatus === "draft"` as pending. The brand path `setBrandDraftPending(response.status === "draft")` had the same flaw, and `theme-settings-load` returned only `status`, not a difference signal. This contradicted the code’s own Step 14 note that pending must come from the server decision table.
- **Fix:** Pending is now decided only by unsaved edits (`dirty`) **or** the authoritative `_serverDraftPages` (built from `has_unpublished_changes`). A successful draft save marks the page pending eagerly (self-healing because the next `pages-status` rebuilds `_serverDraftPages` wholesale). `theme-settings-load` now returns `has_unpublished_changes` (canonical checksum compare), and the Brand drawer reads it (with a legacy `status` fallback). The page-state badge and every pending list read the server decision.
- **Live proof:** the staging dashboard and services pages both hold byte-identical retained drafts and equal brand checksums; after the fix the builder reports **“All changes saved”**, the Go-live badge is hidden (count 0), and the page-state badge reads **“Live”** — while the fixture publish/concurrent/first-owner suites still report pending correctly for genuine changes.
- **Regression pin:** added `tests/theme_builder/pending_status_contract_test.js` (asserts the existence heuristic is gone and the server-decision logic is present for pages + brand) and corrected `round_b_ux_contract_test.js`, which had been pinning the buggy `status === "draft"` line.

### Staging data hygiene

A prior automated run had published a `dashboard.profile-title` override reading `“Builder text <timestamp> published”` into the **live** staging dashboard (visible to end users). Removed that single leaked base-override from both the draft and published rows and recomputed the canonical checksum, so they stay byte-identical and the live dashboard renders its real “Profile Information” heading again.

### Residual notes (honest)

- Admin pages request `/favicon.ico` with no declared `<link rel="icon">`, producing one cosmetic 404; some legacy admin pages also request a Bootstrap 3 glyphicon font and a `kit.fontawesome.com` script that the CSP blocks (the builder itself loads neither — its icons are self-hosted and its console is clean). These are admin-wide polish items, not builder defects.
- Running two Playwright suites concurrently against the shared `test-results/` directory cross-talks; suites must be run sequentially and the fixture re-seeded before each integration pass (a state-sensitive concurrent-brand test depends on the seeded baseline).
- Human first-use acceptance, real phone/browser-zoom and hardware-IME checks remain outstanding; automated coverage does not prove novice independence.

Fixture database and app were removed, the temporary admin/storage-state files and the `FixtureTest` theme copy deleted, and only the reference `Perfect` theme and the user’s port 8005 server remain.
