# Theme Builder â€” Comprehensive Audit Round 2 (18 October 2026)

Audit of `/admin/appearance/themes/Perfect/builder` and every file it depends on:
frontend JS/CSS, PHP endpoints and the theme-builder libraries, database
save/publish/preview flow, and the browser UX. Three independent auditors
covered canvas/UI, backend/security, and frontend JS/static logic; the Lead
triaged every finding, fixed the confirmed defects, and re-verified the whole
suite. Detailed audited reports and evidence live in
`artifacts/audit2/` (canvas, backend, JS reports + screenshots/probes).

## Post-audit follow-up — hover labels/overlays drifted away from the hovered element (19 October 2026)

User report: hovering a “Form fields” element highlighted the field correctly, but
an amber **FORM FIELDS** label was painted far below it (over the section footer),
so the element name appeared to belong to the wrong area.

Root cause: the builder fits each device to the viewport by CSS-scaling the
canvas iframe (`frame.style.transform = scale(...)`), while GrapesJS's internal
zoom stays at 1. GrapesJS paints its hover/selection chrome — `.gjs-highlighter`,
the amber `.gjs-badge` component name, the `.gjs-toolbar` and the resize handles —
in its **parent tools layer**, positioned with unscaled coordinates, so at 68 %
zoom those overlays drift progressively further from the real element. The
in-iframe dashed outline (`.gjs-hovered`) and the builder's own blue hover chip
(`#bld-hover-chip`) were already correct; only the parent-layer chrome was wrong.
The highlighter had previously been suppressed for this exact reason, but the
badge/toolbar/resizers were missed.

Fix (`assets/css/admin/builder.css`, `assets/js/builder/editor-app.js`):
- `.gjs-badge` / `.gjs-com-badge` are always hidden — the in-iframe blue chip
  already names the hovered element at the correct place.
- `updateCanvasScale()` now toggles `body.bld-canvas-scaled` whenever the applied
  scale is below 100 %; while that class is present, the parent-layer
  `.gjs-toolbar`, `.gjs-resizer` and `.gjs-resizer-h` are hidden too (the builder
  ships its own correctly-positioned floating toolbar and the inspector provides
  width/height controls). At 100 % (e.g. the Phone device) the native overlays
  are aligned and remain available.

Verification: hover-matrix probe (input, heading, button; Desktop 68 %, Tablet
75 %, Phone 100 %) — blue chip anchored at the element's top-left in every case,
no visible parent-layer badge/toolbar/resizer; dashboard selection screenshot
clean; new regression test `hover label stays anchored to the hovered element`
asserts the chip offset (14–22 px above, ≤2 px left) and that `.gjs-badge` stays
hidden. Screenshots: `artifacts/hover-repro/05-fixed-spent-input.png`,
`08-selection-fixed.png`.

Environment: dedicated fixture app (`royalpanel_builder_test`, port 8011) and
an isolated clone of the live database (`royalpanel_design_test`, port 8010)
were used for all mutations; the live app on port 8005 was only opened
read-only. 28/29 builder pages were boot-checked; all loaded with **0 console
errors / 0 page errors**.

## Baseline before fixes

| Gate | Result |
| --- | --- |
| `npm run test:builder:js` | PASS |
| `npm run test:builder:php` | PASS |
| `npm run test:builder:db` | PASS |
| Full authenticated builder e2e | **92/92 PASS** |
| Boot-check every builder page | 28/28 clean (0 console/page errors) |
| Independent audits | 1 HIGH + 3 MEDIUM + 12 LOW/INFO canvas; 0 BLOCKER/HIGH + 3 MEDIUM + 8 LOW backend; 3 HIGH + 2 MEDIUM + 9 LOW/INFO frontend JS |

So the page was already largely healthy; the audits found a set of real
correctness/contract/UX defects that only appear in edge paths, all fixed below.

## Confirmed defects fixed in this round

### High

1. **Silent data loss on locked theme elements (JS F-03).**
   Clicking any action in a read-only theme-element panel auto-registered the
   element client-side with a `data-bld-node="auto.*"` definition. The element
   then opened editable, but the save collector only serializes
   PHP-bootstrap definitions, so its edits were silently dropped â€” save said
   success, reload discarded the styling. *Fix:* removed the auto-register path
   entirely; locked elements stay locked, and the **Done** button still clears
   the selection (it is handled before the read-only bail-out). Regression test
   added in `builder-editor.spec.js`.
2. **Pages with saved custom content flipped to â€œUnsaved changesâ€ ~2 s after
   load with no user input (canvas F1).** The post-load deferred pass
   (re-applying section styles/canvas colours after the loading flag cleared)
   emitted `component:update` events that marked the page dirty, triggering the
   switch-page guard and a phantom autosave. *Fix:* the pass now runs under the
   existing hydration suppression flag. Verified: status stays â€œAll changes
   savedâ€ after 5 s on a contentful page.
3. **Client/server URL mismatch (JS F-02).** Link/min image inputs stored raw
   text (`services`, `www.example.com`), but the server only accepts
   `/â€¦`, `#â€¦`, `http(s)://`, `mailto:`, `tel:`, `data:image/...` â€” so ordinary
   owner input failed at save with a technical 422. *Fix:* client normalizes
   page names to `/â€¦`, bare domains to `https://â€¦`, emails to `mailto:`, phone
   numbers to `tel:`, picture filenames to `/uploads/builder/â€¦`, converts
   protocol-relative `//host` to `https://host`, and shows an inline message for
   values it cannot make safe. Regression test added.
4. **Base-node theme text accepted `<`, `>`, `{{ }}`, `{% %}` and > 2000
   characters (JS F-01)**, which the server rejects at save. *Fix:* theme text
   is normalized in the inspector and in `writeBaseNodeContent` /
   `syncBaseNodeContentOverride` (covers inline editing too), the textarea has
   `maxlength=2000`, and a friendly inline warning explains removed characters.
   Regression test asserts the saved payload cannot contain `<`/`>`.

### Medium

5. **Component-budget guard inconsistency (JS F-05).** The 250-component cap was
   only checked on click-add, and even there a thrown serializer error was
   swallowed; replace-selected and makeover insertions bypassed it. *Fix:* a
   single `ensureInsertionBudget()` gate now runs on click-add, replace and
   ready-made/makeover apply (subtracting replaced content), with the friendly
   â€œpage is fullâ€ message at insert time.
6. **Dynamic data blocks saved preview rows (JS F-04).** `recent-orders-table`
   and other live-data blocks serialized builder-only sample/hydrated rows into
   layouts and counted them against the component budget, although the
   storefront renderer ignores saved children. *Fix:* a single server helper
   (`themeBuilderDynamicRenderIgnoredTypes()`) now feeds
   `builderDynamicPreviewBlocks` in the bootstrap; the serializer stores only
   the block root, and the budget ignores preview descendants. Verified with a
   browser capture: canvas 30 nodes â†’ saved payload root with 0 children.
   Extended `builder-dynamic-blocks.spec.js`.
7. **Publish error contract (backend F-01/F-02/F-03).** A CSRF failure returned
   HTTP 200 with no `code`; an invalid checksum returned HTTP 200
   `INVALID_CHECKSUM`; a non-string `expected_checksum` threw an uncaught
   TypeError â†’ empty HTTP 500. *Fix:* CSRF â†’ 403 `CSRF_INVALID`, checksum â†’
   400 `INVALID_CHECKSUM`, array/scalar checksums validated safely; all publish
   errors now use the standard JSON contract. Regression tests added to
   `builder-endpoints.integration.spec.js`.
8. **Non-idempotent publish (backend F-08).** Re-publishing an unchanged draft
   created duplicate version/history rows (the fixture showed v1â€“v4 with
   identical checksums). *Fix:* publishing a draft whose checksum + layout equal
   the live row is a no-op (`unchanged: true`, same version, no new history row).
   Covered by the new endpoint regression test.
9. **`themeBuilderReadJsonBody` rejected `{}` as â€œnot a JSON objectâ€ (backend
   F-04)** because `array_is_list([])` is true. *Fix:* the raw body's first
   non-space character now decides object vs array, so `{}` is accepted while
   arrays/scalars are still rejected.
10. **Validator synthetic-wrapper escape (backend F-05).** A content fragment
    like `</div><script>alert(1)</script><div>` escaped the synthetic wrapper
    and only the first `<div>` was validated, so the payload saved (the render
    sanitizer still removed it, but the contract was bypassed and content was
    silently truncated). *Fix:* every top-level parsed element is validated;
    the escaped `<script>` is rejected. Regression case 41 added to
    `validator_test.php`.
11. **Library â€œSaved/Recentâ€ empty states showed search copy (canvas F3).**
    Now filter-specific: â€œNothing saved yetâ€¦â€ / â€œNo recent sections yetâ€¦â€ /
    â€œNo recommendations for this page yetâ€¦â€ with the matching icon/context line
    (â€œYour saved sections for â€¦â€) instead of â€œ11 recommended for â€¦â€.
12. **Oversized logo upload gave no useful feedback (canvas F4).** A >4 MB file
    hit a raw HTTP 413 with only a console error; the browser-side guard now
    rejects files over 4 MB before any request, shows a toast + drawer status,
    and upload failures also surface a friendly toast.
13. **Escape-closing a preview modal dropped keyboard focus to `<body>`
    (canvas F5).** Modal close now restores the opener focus when possible and
    otherwise lands on the owning panel, never `<body>`.
14. **Duplicate save-failure toast (canvas F6).** The save path + shortcut
    handler each showed â€œFailed to fetchâ€; errors are now marked as already
    handled so only one toast plus the retry banner appears.
15. **Icon webfonts blocked by CORS in sandboxed preview frames (canvas F7).**
    Sandboxed previews have an opaque origin; the dev router and both
    `.htaccess` files now send `Access-Control-Allow-Origin: *` for
    woff/woff2/ttf/eot. Verified `font/woff2` + CORS header on the clone.
16. **Section background controls silently ignored invalid values (JS F-06).**
    Invalid background image URL / colour values now show an inline message
    instead of doing nothing.
17. **Link-kind switch snapped back to â€œpageâ€** because the empty value was
    committed and re-rendered immediately; switching to Website/Email/Phone now
    waits for the owner to type.

### Not defects (verified by the Lead)

- **Double-click inline text editing** (canvas F2): verified manually â€” after a
  real double-click the heading becomes `contenteditable`, typing â€œTESTâ€
  updated the canvas text, and the page correctly became dirty. The audit
  probe checked the wrong document/timing.
- **Light/dark toggle `aria-pressed`** (canvas F8): `aria-pressed="true"` means
  â€œlight chrome onâ€; in dark mode it is `false` and the title says â€œSwitch to
  the light editorâ€ â€” consistent, not inverted.
- **Page count 29 vs 28** (canvas F9): the builder registry includes `404` and
  `updates` in addition to the 28 product pages; all boot cleanly.

## Verification after fixes

| Gate | Result |
| --- | --- |
| JS suite (`npm run test:builder:js`) | PASS (includes new contract probes) |
| PHP suite (`test:builder:php` incl. new validator case 41) | PASS — validator 60/60 |
| DB suite (`test:builder:db`) | PASS |
| Full authenticated builder e2e | **96/96 passed (17.8 min, exit 0)** on the final build (suite grew from 92 to 96 with the new regression cases) |
| Functional probes | F1 no phantom dirty, F3 filter copy, F4 oversize logo (no request + friendly message), F5 focus restore, F6 single toast, F-04 dynamic payload root-only, URL/base-text/locked-element e2e tests — all pass |
| Live app read-only smoke | 0 console errors, panel renders, no phantom dirty state, icon-font CORS OK |
| Boot-check all pages | 28/28 clean |
| Asset mirror | 25/25 canonical/public pairs hash-identical |

## Residual findings and improvement suggestions

These are documented but **not changed** in this round (low risk or product
decision needed); each is a candidate for the next polish pass.

**Security / robustness (backend, LOW)**
1. Saving silently migrates/drops invalid CSS rules/selectors instead of
   returning a 422 (`CSS_SELECTOR_INVALID` is effectively unreachable on save),
   and `sections.*.styles` is only sanitized at render time, not validated at
   save â€” malformed styles are silently cleaned. Add a save-time validation
   pass for CSS + section styles with friendly errors.
2. No rate limiting on save/publish/upload/preview-link (admin-only, but a
   stuck client can hammer the DB), and old builder uploads are not garbage
   collected. Add a light per-admin token bucket + periodic orphan cleanup.
3. Read-only GET endpoints (`version-layout`, `compare-pages`,
   `version-preview`) accept CSRF tokens from the query string; with
   `APP_DEBUG` on, query strings can be logged. Prefer headers only.
4. The dev router serves uploads without `nosniff` (production sets it); a
   GIF+PHP polyglot is accepted as an image and served as an image, but add
   `X-Content-Type-Options: nosniff` to dev/static responses for parity.
5. The legacy theme file editor at
   `/admin/appearance/themes/<theme>?file=` lets any admin with the `themes`
   permission write arbitrary Twig/CSS/JS (admin RCE by design, no confirmed
   bypass). If sub-admins with only `themes` permission exist, gate this behind
   a stricter capability or remove it.
6. Protocol-relative URLs (`//host/...`) are accepted by the server URL
   validator; the inspector now normalizes them to `https://`, but a crafted
   payload could still store one. Reject or normalize them server-side.
7. `themeBuilderSchemaStatus()` runs several `information_schema` queries on
   every builder request; cache the result per request/short TTL.
8. Publish is per-page only; add a server-side batch publish for large sites
   (the client already batches; a single transaction would reduce partial
   failures).
9. Brand logo/favicon apply to the live site immediately (by design), unlike
   layouts/brand colours which are draftâ†’publish. Consider making them
   draftable for consistency, or keep the explicit â€œupdates your live site right
   awayâ€ confirmation (current UX).
10. Frontend JS: 13 empty catch blocks mostly guard `localStorage`; the two in
    `smm-blocks.js` dynamic-text updates silently swallow real failures â€” add a
    `console.warn` with block id. Two module-lifetime `setInterval`s are not
    cleared on `destroy` (builder is single-instance today, but clean them up).
    `confirmDialog()` keeps a single global resolver (two overlapping dialogs
    would strand the first promise). Section-background drag adds a
    `pointermove` listener without pointer capture (edge-case leak).
11. ES5 policy: syntax is ES5-clean, but ES6 built-ins are used and ESLint is
    configured with `ecmaVersion: 2021`; decide whether the policy is syntax or
    browser support and enforce accordingly.
12. Test tooling: the ESM `builder_requests_test.js` triggers
    `MODULE_TYPELESS_PACKAGE_JSON` noise; rename it to `.mjs`. PHP CLI (8.3) and
    the XAMPP runtime (8.0.30) differ â€” run the release gate on the runtime
    version too (or pin CI to it), since 8.1+ syntax would pass tests and fail
    on the server.

**Owner-experience improvements (product)**
13. Basic element cards have no explicit â€œAddâ€ button (only section cards do);
    add an Add/Preview action pair for consistency and touch usability.
14. Direct text editing is discoverable only via the Edit panel tip; add a
    subtle â€œdouble-click to editâ€ hint on selected text at first use.
15. The 250-component budget message only appears at insert time; show a small
    â€œpage capacityâ€ indicator in the checklist/status area when a page gets
    close (e.g. â‰¥ 80%).
16. Drag-and-drop insertion, replace-selected mode, makeover apply, history
    restore, import/export and the preview share-link/phone QR were verified by
    automated suites/endpoint tests but not by the independent canvas auditor
    (timebox); add them to the next manual acceptance pass.
17. The builder is not designed for phone-sized admin screens (topbar hides at
    390 px); if mobile editing is a goal, provide a â€œuse a tablet or desktopâ€
    message like the narrow-width gate.
18. Improvement to the Edit panel: the Style tab still exposes ~100 controls on
    complex elements; consider a â€œShow advanced controlsâ€ toggle (Pro-only) so
    Simple mode stays task-focused.
