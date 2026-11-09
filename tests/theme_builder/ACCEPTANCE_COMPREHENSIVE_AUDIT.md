
## Comprehensive Audit Implementation — Executed Scope (PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md)

Executed against `PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md`
(performance of every step is listed below with its evidence). Suite commands:

- `npm run test:builder:js` — lint + all JS contract suites
- `npm run test:builder:php` — PHP validator/renderer/contract suites
- `node _smoke.js` — live browser verification (login → builder → page switch → review → phone preview)

### Steps executed and verified

| # | Step area | Evidence |
|---|-----------|----------|
| 1 | Page registry aliases + slug validation (F01/F02) | `themeBuilderPageAliases`, normalized/validated DB pages, custom.twig excluded from the reverse map; account→dashboard |
| 2 | Shared preview renderer (`core/lib/theme_builder_preview_renderer.php`) | pane render + inert document; unsafe fragment tests: 0 scripts, 0 iframes, no hostile href, disabled controls, non-breaking style, escaped title |
| 2.1 | Strict renderer mode (`renderBuilderSectionFragments(..., $strict)`) | publish preflight uses strict=true; tolerant mode unchanged |
| 2.2 | Renderer tests | `renderer_test.php`: 38 passed, 0 failed |
| 3 | Preview snapshots migration | `20261010_theme_builder_preview_snapshots.sql` applied twice → identical fingerprints; schema gate green |
| 4 | Snapshot library (`theme_builder_preview_link.php`) | 48-hex tokens, hash-only storage, TTL clamp 60–3600, retention cap 20, transaction, expiry checks; `preview_link_contract_test.php` all checks passed |
| 5 | appearance.php Actions A–F | preview/compare/version-preview use the shared pane helper; occurrence always 1; pages-status decision table (`has_unpublished_changes`); theme-settings-save EXPECTED_CHECKSUM_REQUIRED + DRAFT_CONFLICT transaction; preview-link POST snapshot flow; boot `previewSnapshotReady` |
| 6 | index.php isolated snapshot branch | GET token → byte-identical inert document + strict CSP (`default-src 'none'`), POST → 405, malformed/expired → 404, cookie alone changes nothing; custom route preserves the requested slug; published-only rendering for normal routes |
| 7 | custom.php own-row lookup | valid slug → own page_name; unknown → 404; never queries literal `custom`; storefront custom route shows its own title/content |
| 8 | smm-blocks hydration stamps + late-response ownership | `stampHydratedTree` after every reset/add branch; owner page/generation capture + wrapper walk; registered-section drop policy |
| 9 | editor-interactions `builderViewportGeometry` + `collectBlockIds` | pure helpers exported; Mobile 375×667, landscape swap, Tablet 768×1024, fit-scale clamp; recursive collector with isKnown callback |
| 10 | section-library `readyMade` metadata | 8 ready-made IDs exposed via `detailsById`/`isReadyMade` and block metadata |
| 11 | Bounded CSRF retry | per-request retry counter + shared refresh promise; FormData/JSON/_csrf clone; no caller mutation |
| 12 | Page switch generation guard | selector reverts to activePage immediately; commit only after successful load; failure restores the captured snapshot and keeps the old page; header audience restores selector+canvas on failure |
| 13 | Empty state chrome + `builderReady` | guidance is canvas DOM chrome (`bldEmptyCanvasChrome`), zero component/revision/undo impact; ready only after full page load; error panel blocks the helper |
| 14 | Instance ID preflight + brand checksum | duplicate/missing IDs fail before save; `brandState.draftChecksum` from settings-load/save; pages-status `_serverDraftPages` maps `has_unpublished_changes` |
| 15 | Upload owner | completion writes only to the captured owner + generation; stale → “Picture uploaded. Select an element to use it.”; section-bg keeps its own owner |
| 16 | IME ownership + flushPending | delayed commits always use captured owner; composition flushes synchronously; `flushPending()` never throws; width presets replace previous styles |
| 17 | Native undo guard | Ctrl/Cmd+Z/Y/D inside fields stay native; canvas undo flushes pending then clears the stale inspector commit cache |
| 18 | Viewport geometry + revert await | frames use the shared geometry helper (no rotate/translate); revert awaits the reload in both branches and restores the in-memory snapshot on failure |
| 19 | Verified publish batch | one frozen manifest, sequential verified publishes, per-item DRAFT_MISSING/DRAFT_CONFLICT, single checklist completion after verified successes |
| 20 | Compare panes | panes use only server-provided assets/body class/CSS; sandboxed iframes; stale review mismatches disable Confirm |
| 21 | Phone preview | flush → save → POST snapshot flow; localhost hosts hide the QR and show the honest local message; only backend URL used |
| 22 | Saved sections + Makeover | recursive policy check before insert; placement-aware insertion; staged Makeover replace with snapshot restore; palette routes through Brand candidate state; nudges say “uses the default layout” |
| 31 | builder.css | overlay width `min(320px, calc(100vw - 72px))`, scroll containment, focus outlines on chrome/library cards, hidden cards non-interactive, pane label style |
| 32 | themes-builder.php | welcome copy matches persistence model; video cards render only when the asset exists (no filenames); phone preview disabled with a readable reason when snapshots are unavailable |
| 33 | Validator uniqueness | one shared `seen_instances` map (INSTANCE_ID_DUPLICATE), REGISTERED_SECTION_ATTRIBUTE_FORBIDDEN for forged keys |
| 34 | Validator tests | `validator_test.php`: 58 passed, 0 failed (duplicate across slots/nested, unique pass, forged key, INSTANCE_ID_INVALID retained) |
| 40–45 | Asset mirrors | 6/6 modified builder assets copied to `public/` with byte-identical SHA-256 (editor-app, smm-blocks, friendly-inspector, editor-interactions, section-library, builder.css) |

### Live browser verification (login → builder → flows)

- Admin session via real login; builder boots with `previewSnapshotReady:true`, `schemaReady:true`.
- Page switching: dashboard → services → back commits selector + URL together.
- Go-live review: comparison panes load (compare-pages 200) with the Before/After hint.
- Phone preview: snapshot created; local origin shown with the local-address message and no misleading QR.
- Console: only pre-existing font CSP warnings; no builder errors.

### Suites at completion

- `npm run test:builder:js` — PASS (all contract suites; Round B includes the updated publish-batch and storefront-snapshot assertions).
- `npm run test:builder:php` — PASS (validator 58, renderer 38, template 65, endpoint 11, block 171, sanitizer 57, preview 20245, preview_link contract).
- Mirror hash check — 6/6 MATCH.

### Original audit environment notes (superseded)

- The dev server must run with `APP_ENV=development` (otherwise ALLOWED_HOSTS blocks requests).
- The cloned-session trick expires with the 3-hour sliding window; re-login via the form for fresh verification sessions.
- At the initial audit these mutation tests skipped because no fixture DSN was configured. The final fixture-backed verification below supersedes that status: publish/version, settings publication, preview-snapshot HTTP checks, and all nine integration scenarios ran against `royalpanel_builder_test`.

## Final verification update — 2026-10-12

The comprehensive acceptance checklist's former “fixture environment missing” statements are superseded by the later fixture-backed run:

- Fixture DB and HTTP release checks completed against `royalpanel_builder_test`.
- Full Playwright suite: **78 passed, 0 failed, 0 skipped**, including all nine integration scenarios and the final first-owner journey.
- Builder JS/PHP suites and cross-feature regression suites passed after the final fixes.
- The fixture app/admin were cleaned up; no test overrides remain on Perfect theme rows.
- A real first-time non-technical owner has not yet completed a moderated usability task. Actual phone, 200% zoom, and hardware IME checks also remain outstanding.

### Incremental onboarding fix (2026-10-12)

The first-run guide is now remembered only after the user chooses to start editing or launch the tour. The JS contract suite passes, and both authenticated browser cases passed (dismiss/reopen and start/tour acknowledgement). The full fixture-backed Playwright run now passes **78/78**. The authenticated first-owner journey runs last and clears its Perfect-theme rows afterward so later tests retain a clean starting state. Editing is available down to 640px; authenticated checks at 720px pass with the main actions visible, no horizontal overflow, and the compact footer breadcrumb fully visible. This is a viewport proxy rather than actual browser zoom. Fixture seed/cleanup was also made deterministic for the reserved `FixtureTest` namespace, including history/snapshot rows; repeat seed and cleanup leave no fixture rows. A moderated non-technical owner session is still required; its facilitator script is [FIRST_TIME_OWNER_USABILITY_SESSION.md](FIRST_TIME_OWNER_USABILITY_SESSION.md).
