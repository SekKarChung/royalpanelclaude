# Theme Builder â€” Production Readiness Report

## Comprehensive audit round 2 (canvas, backend, frontend JS) â€” 18 October 2026

Three independent audits (browser canvas/feature sweep, backend/security/DB
endpoints, and frontend JS static/logic) covered the builder page and every file
it depends on. No blocker was found; every confirmed defect was fixed and
re-verified:

- **Silent data loss on locked theme elements** â€” removed the client-only
  auto-registration path; locked elements stay read-only and the Done button
  still works.
- **Phantom â€œUnsaved changesâ€** on pages with saved content (post-load style
  re-apply now runs under the hydration guard) â€” page stays â€œAll changes savedâ€.
- **Clientâ†”server validation mismatches** â€” link/image addresses are normalized
  to save-safe URLs (`/page`, `https://â€¦`, `mailto:`, `tel:`,
  `/uploads/builder/â€¦`), and base-node theme text strips `< >` / Twig markup,
  enforces 2000 chars and explains it inline.
- **Component budget** â€” one insertion-budget gate now covers click-add,
  replace-selected and makeover; live-data blocks no longer save preview rows
  (root-only payload, verified 30 canvas nodes â†’ 0 saved children).
- **Publish contract** â€” CSRF 403 / checksum 400 / safely handled non-string
  checksums; re-publishing an unchanged draft no longer creates duplicate
  version rows.
- **Validator** â€” HTML fragments that escape the synthetic wrapper are now
  validated (escaped `<script>` rejected).
- **JSON body** â€” empty `{}` accepted.
- **UX/feedback** â€” filter-specific â€œSaved/Recentâ€ empty states, friendly
  oversized-logo message (no raw 413), modal focus restore, single save-error
  toast, icon-font CORS for sandboxed previews, section background validation
  messages, link-kind switching no longer snaps back.
- **Post-audit hover fix (19 Oct)** — the amber GrapesJS component badge (and
  the parent-layer toolbar/resize handles) drifted away from the hovered element
  whenever the canvas was CSS-scaled, producing the reported “FORM FIELDS” label
  far below the form field. They are now suppressed while scaled; the builder’s
  own in-iframe hover chip and floating toolbar remain, always anchored to the
  element. Covered by a new hover-geometry regression test.

Verification: JS/PHP/DB suites green (validator 60/60 including the new
wrapper-escape case), new regression tests for every high/medium fix
(inspector URL/base-text/locked-element e2e, dynamic-block payload, endpoint
publish contract/idempotency), full authenticated builder e2e **96/96 passed**
on the final build, live app read-only smoke (panel renders, 0 console errors, no
phantom dirty state, font CORS OK), 28/28 builder pages boot clean, 25/25 asset
pairs hash-identical. Residual LOW/INFO findings and a prioritized improvement
list are in `BUILDER_AUDIT_AND_IMPROVEMENTS.md`; per-area audit reports and
evidence are under `artifacts/audit2/`.

## Edit panel (right sidebar) redesign â€” 18 October 2026

The Edit panel was rebuilt for owners with no programming knowledge. It now
opens with a friendly identity card (type icon, plain-language name such as
Heading / Paragraph / Picture / Button / Section, a quote of the selected words,
where it lives and a â€œDoneâ€ button), uses friendly breadcrumbs without
anonymous `Div` steps, promotes the one-tap fixes directly under the header, and
renames the three tabs to task names with icons: **Words Â· Style Â· Devices**.

Every style group is a rounded card with a live value summary
(`Large Â· Centred`, `16px inside`, `14px rounded`, `All devices`, â€¦), plain
labels replace CSS jargon (`Text weight`, `Align text`, `Space inside`, `Corner
roundness`, `Shadow strength`, `Quick background styles`), and the Style tab
lands on the two everyday groups (Spacing and Text style). The section editor
gained one-tap **Quick section styles** (Plain / Card / Brand tint / Picture),
friendly background fields, and an explanation that the choices affect the whole
section. The Devices tab shows three device cards with large labelled switches,
and the empty state is now a guided three-step start. Pictures show a live
preview above the URL/upload controls, and text fields carry a
â€œdouble-click the text on the pageâ€ tip.

Nothing was removed: every existing control, `data-fi-*` action, tab key and the
underlying save/validation contracts are unchanged. The panel keeps a light
editor theme and narrow-width layouts.

Verification: Playwright functional probe on the isolated clone (quick section
styles write the expected surface/brand colours and can be cleared, presets,
device toggles, Done and light chrome all pass with zero console errors);
38/38 inspector-related end-to-end tests on the final build; **full
authenticated builder suite 92/92 passed**; live app read-only check renders the
new panel with zero console errors; JS/lint/UX contract suites pass; 25/25
canonical/public asset pairs hash-identical; screenshots under
`artifacts/inspector-v8/`. Details: `BUILDER_EDIT_PANEL_REDESIGN.md`.

## V7 ready-made section library, design overhaul and undo/budget repairs â€” 18 October 2026

The Add content library grew from 67 to 101 blocks (+34 new ready-made sections,
86 sections total) with a single palette-aware design language. Every page in
the builder now offers page-appropriate sections: dashboard 29 -> 42 visible
sections and 4 -> 16 recommended; across the 19 builder pages 207 -> 308
visible sections and 47 -> 145 recommendations. Basic elements (card, badge,
list, quote, section, row, column, button, heading, text, image, link, divider)
received designed defaults. Library cards were redesigned (231 px compact cards
with cropped 16:9 artwork, Recommended/Ready-made chips, purpose line, Preview
and Add section actions, per-category visible counts, page-specific header
summary, recommended-first ordering), and the whole library is palette-aware
(brand colour, background, surface, text and border resolve from theme CSS
variables). See `BUILDER_V7_SECTION_LIBRARY_SPEC.md` for the catalog,
`tests/theme_builder/BUILDER_V7_VERIFICATION.md` for the independent audit.

Repairs shipped with v7:

- Undo history: one section insertion used to fill the 200-record undo stack
  (every descendant instance stamp was recorded), so adding two sections then
  pressing Undo once disabled further undo. Instance stamping now runs outside
  undo tracking and the stack limit is 6000; add x2 -> undo x2 walks N+2 ->
  N+1 -> N with Undo staying enabled and Redo working.
- Component-budget UX: the server keeps its 250-component-per-layout safety
  limit, but the builder now mirrors it. A section that would overflow the
  budget is refused with plain-language guidance before it is inserted, and an
  over-budget draft fails before the network request instead of returning a
  late technical 422.
- 404 page policy: numeric page keys ("404") were silently int-cast by PHP, so
  section containers were rejected on save for that page. Fixed by string
  casting registry page keys; all five 404 ready-made sections now save.
- Blog page console errors: malformed `width=60"` SVG attribute in the Perfect
  (and FixtureTest) blog template is now quoted; the builder console is clean.
- Library preview modal now passes accent/secondary palette variables into the
  sandboxed design preview so previews use the real brand colours.
- New catalogue contract tests cover pack/catalog/policy agreement, and the
  independent QA audit validates every visible section payload through the
  read-only `/builder/validate` endpoint (308/308 page/block pairs pass).

Release checks for this update: JS/lint suites, PHP builder suites, database
suite, 25/25 canonical/public asset parity, an isolated insert-save-reload
smoke, a server-side PHP render proof of the saved draft (20 KB HTML with real
h1/h2/p/a content and 130 style rules, no unsafe markup), and the independent
19-page visual audit (0 high/medium defects, 0 overflow, 0 validation
failures). The running user app was never mutated; all mutation verification
used the isolated clone/fixture databases.

## Drag, add and reorder repairs â€” 14 October 2026

Replaced desktop library drag with a pointer gesture that resolves placement in the scaled iframe, shows an insertion indicator, and adds once on release. Edge scrolling uses visible canvas boundaries. During a drag the inspector stays in its current state, autosave waits, and the preview geometry stays stable. Cancel, blur, page changes and lost pointer capture clean up the gesture.

Coalesced repeated sidebar, dirty-state, autosave and empty-state work during component-tree creation. Native library roots remain movable after insertion. The destination label no longer squeezes beside Replace and stretches the library. Empty-state guidance now recognizes inserted ready-made sections.

Corrected the downward move index for the bundled GrapesJS API. Queued DOM reconciliation aligns the visible component order with the current model after insertion, moving, mounting and redo, despite the DOM-only insertion guides.

### Manual review evidence

In the isolated FixtureTest app at port 8010: two section drops, a basic heading drop, and click-to-add worked; a complete section could be undone/redone in one action; moving up/down and undoing/redoing the move produced the correct sibling order; saving privately and reopening preserved the exact seven-item sequence. No console warnings or errors were observed. Production build succeeded and 18 canonical/public asset pairs match. Automated suites have not been rerun for these changes; historical passing results below do not validate this update.

Review fixture rows/assets and the temporary account were removed, fixture settings restored, and the owned port-8010 server stopped. The user app at port 8005 was not used for mutation review. Automatic approval review blocked deletion of the helper folder `C:\Users\karch\AppData\Local\Temp\codex_builder_drag_bb6f6ceae987481193772ac6ec5c6150`; those temporary files remain.


## Further design refinement â€” 14 October 2026

The new sections now use distinct split, checklist, card, banner and compact layouts. The library includes a page-specific Recommended filter and badges. Library-authored static sections have genuine sandboxed design previews at desktop and 375px phone widths, using the selected palette. Dynamic data blocks retain labelled layout illustrations. Preview height adapts to the window so the Add action remains visible.

Added four styled basic elements: Card, Badge, Bullet list and Quote. These use native editable components and are permitted by the server block policy on every registered page. Production assets rebuilt successfully. Local UI review covered recommendations, desktop/phone design previews and the 14 basic elements. The historical automated release result below has not been rerun for this refinement.

## Library update â€” 14 October 2026

Added 18 page-specific editorial sections; redesigned welcome, feature, pricing, service, FAQ and article templates; refined basic elements and added a local image placeholder. Section availability follows the server page policy. New three- and four-column presets use wrapping grids. Existing saved page content is unchanged by library definitions.

Production asset build passed and deployed copies were regenerated, including the new SVG. The authenticated local builder displayed the new Getting started section and page-specific library counts. The 92-test release result below predates this library update; automated suites have not been rerun for these changes. Human acceptance remains pending.


**Scope:** `/admin/appearance/themes/Perfect/builder` and its editor, APIs, preview renderer, layout persistence and deployment assets.
**Date:** 2026-10-12
**Reviewed application:** `http://127.0.0.1:8005/`

## Release status

**Engineering release checks passed; human acceptance pending.** The latest full authenticated browser run passed **92/92**, with **0 failures and 0 skips**, in 7.3 minutes. The strict save-and-switch first-click regression passed **10/10** consecutive repetitions. No first-time owner session or actual phone/zoom/IME session has been performed. The user will arrange the owner session later; these acceptance requirements remain before final production sign-off. Automated coverage does not prove the absence of every bug or establish every novice's independent success.

## Latest verification

| Check | Result |
| --- | --- |
| Production asset build | PASS; eight plain scripts, eight minified scripts and CSS synchronized |
| Canonical/public deployment parity | PASS; 17/17 matching pairs, SHA-256 hashes recorded |
| JavaScript syntax, lint, contracts and contrast suite | PASS on latest source |
| PHP builder suite | PASS; 32 migration checks and 21488 preview checks |
| Dedicated database suite | PASS; page/version, brand settings and immutable snapshot checks |
| Full authenticated browser suite | PASS; 92/92, no failures or skips, 7.3 minutes |
| Actual app bootstrap at port 8005 | No JavaScript errors or horizontal page overflow; Save enabled; current minified assets load |
| Actual app setup gates | `schemaReady=true`, `previewSnapshotReady=true` |
| Actual app read-only previews | 31/31 PASS, covering 29 registered pages and both shared audiences |
| Human first-use and real-device acceptance | Not performed |

The optional HTTP subsection of the PHP snapshot test was not configured. Authenticated browser tests cover the snapshot endpoints, guest footer snapshots and guest Login snapshots. Database tests use `royalpanel_builder_test` and the test app at port 8010. Mutation tests did not target the user app at port 8005; its existing content and drafts were preserved.

## UI and workflow improvements

- Website actions and page/device controls occupy separate toolbar rows. Page selection has a visible â€œEditing pageâ€ label; Save and Go live stay in the action area.
- Pages opens a searchable page navigator with shared, public and member groups, a current-page marker, and explicit â€œNot live yetâ€ status. It uses the existing guarded page-switch workflow and locks during loading.
- â€œAdd contentâ€ and â€œSite styleâ€ navigation labels describe the task. Panel titles use a consistent readable UI font.
- The empty Edit panel offers ready-made page and site-style starting actions connected to the existing workflows.
- On small screens, empty panels collapse to keep the preview visible. A selected item retains its editing controls during resize. The Edit panel has a close button that returns keyboard focus to its toggle.
- Light-mode save-state text and library headings use readable foreground/surface colours; coloured dots communicate state alongside words.
- Existing Simple/Pro separation, onboarding, tooltips, keyboard controls, focus protection and preview/recovery tools remain available.

## Reliability fixes

- Header and Footer previews handle guests and signed-in members. Saving one audience preserves hidden-branch edits, and failed switches restore the previous canvas and edits.
- Phone snapshots and publish comparisons use the selected audience; preview navigation uses canonical demo menu data.
- Desktop is a genuine 1280Ã—900 viewport scaled to fit, with corrected frame margins and geometry.
- Removing a selected element clears detached selection controls. Explicit display styles honor the hidden attribute.
- Ready-made CSS strings are parsed into style maps. Temporary component-ID rules persist against stable instance classes. Migration preserves both stable selector shapes.
- Duplicating a loaded section copies its design to new IDs. Reusable sections retain descendant styles when reopened, inserted with fresh IDs, saved and reloaded.
- Reusable-section storage failures report failure, retain the save dialog and allow retry. Failed deletion does not report success.
- Validation feedback starts with a plain-language message; technical diagnostics remain hidden until explicitly requested.
- Inspector selection follows model ownership in the current canvas tree rather than a temporarily disconnected view. Registered-node click selection and inert guards bind to current canvas documents.
- Loading overlays disappear as soon as the page is ready, preventing transparent overlays from swallowing the first click and stale fade timers from hiding a later page loader. The strict save-and-switch first-click regression passed ten consecutive repetitions after this fix.
- Build preparation resolves paths from the build script, reads inputs before writing and synchronizes all public assets. The release runner builds before checking.

Earlier work also added stale-write rejection, busy-state ownership, save-before-publish review, honest partial-publish results, rollback recovery, image ownership during asynchronous uploads, inert immutable previews and public-render sanitization. The current browser suite exercises these paths alongside the redesigned interface.

## Review artifacts

- [Editor on the actual app](artifacts/theme-builder/editor-desktop.png)
- [Page navigator on the actual app](artifacts/theme-builder/pages-desktop.png)
- [Release verification summary](artifacts/theme-builder/release-verification.json)
- [Deployment asset hashes](artifacts/theme-builder/asset-parity.json)
- [Production release procedure](tests/theme_builder/PRODUCTION_RELEASE.md)
- [First-time owner session](tests/theme_builder/FIRST_TIME_OWNER_USABILITY_SESSION.md)

## Remaining acceptance

The user will arrange the owner session later. Run the eleven-task, 45â€“60 minute session with that first-time non-technical owner. Record unassisted completion, draft/live understanding, first publish time, total time and confidence. Inspect the published public/member pages and shared chrome. Complete actual phone/browser, 200% zoom and relevant hardware IME checks. Fix observed issues and record the evidence before claiming the full novice-owner goal has been achieved.

## Cleanup

Reserved fixture rows, Perfect fixture rows and the temporary fixture account were removed. Fixture schema verification passed after cleanup. The owned server at port 8010 was stopped and temporary credentials, authentication state, helpers and test outputs were removed. The user's server at port 8005 remains running.
