# Theme Builder Redesign — Phased Implementation Plan

Source: `THEME_BUILDER_UX_REDESIGN_RECOMMENDATIONS.md` (the design). This file is the execution plan: what is built, what is still open, and the exact checks for each phase. Project root (relative paths): `RoyalPanel_1462026/`.

Rule for every phase: ship behind `?designer=new` until its acceptance checks pass and a non-technical owner has tested it. The current builder stays the default until the final phase.

## Status at a glance

| Phase | Scope | Status |
| --- | --- | --- |
| 0 Foundations | Research, copy audit, design tokens, instrumentation, split `editor-app.js` | **Not started** (research needs people; split is a separate refactor) |
| 1 Quick wins | Flag, slim top bar, grouped pages, private-changes banner, plain errors, light presets | **Built and tested** (see Phase 1 gaps) |
| 2 Look + Publish | 3-question Look kit, auto-contrast, Publish review, History timeline, logo as private change | Planned |
| 3 Editor shell | Rail, Add gallery with ghost preview, Edit panel (Words/Look/Show-Hide), inline text, tablet/phone layout | Planned |
| 4 Home and onboarding | Studio Home, first-run wizard, starter kits, search-anything | Planned |
| 5 SMM extras | Service showcase picker, View-as states, trust kit, announcement scheduler | Planned |
| 6 Pro split and polish | Pro shell, roles, activity log, accessibility audit, translations and RTL | Planned |

## Phase 0 — Foundations (partly open)

Goal: decisions and measurement before large UI changes.

| Step | Work | Files | Done when |
| --- | --- | --- | --- |
| 0.1 | Baseline usability run of today's builder with 5 owners using Appendix C of the recommendation | none (research) | Times and failures recorded per task |
| 0.2 | Copy audit: list every visible string containing a developer term (section, component, node, selector, CSS, HTML, checksum, slug) | `core/temp/admin/appearance/themes-builder.php`, `assets/js/builder/*.js`, `assets/js/builder/i18n-en.js` | Audit list exists; Phase 1 strings covered |
| 0.3 | Design tokens for the editor chrome (`--ui-*` roles from §9) on `:root`, light and dark under `prefers-color-scheme` guard | `assets/css/admin/builder.css` | Tokens defined; `contrast_check.js` passes for each role pair |
| 0.4 | Instrumentation events (no personal or customer data): page opened, publish started/finished, error code shown, Look changed, Simple↔Pro switch | new `assets/js/builder/telemetry.js` (+ `.min.js` via build) | Events fire in browser console with `?debug` |
| 0.5 | Split `editor-app.js` (13,000+ lines) into feature modules behind the existing `window.ThemeBuilder*` pattern | `assets/js/builder/editor-app.js` → several files, `build_builder_assets.cjs` FILES list | Each module lints; full JS suite passes unchanged |

Checks: `npm run test:builder:js`; `node build_builder_assets.cjs --check`.

## Phase 1 — Quick wins (built behind `?designer=new`)

What was built:

| Item | Where | Check |
| --- | --- | --- |
| Flag `?designer=new` adds `bld-designer-v2` to the shell | `core/temp/admin/appearance/themes-builder.php` (top of shell) | `designer_v2_contract_test.js` |
| Top bar slimmed in v2: Preview, Save, Search, Theme switch and save timestamp hidden (Undo, Redo, Device, Go live, More stay) | `assets/css/admin/builder.css` (end of file) | contract test |
| Page dropdown grouped: Customer area · Sign-in pages · Shared parts · Content pages · Your pages (custom pages) | `themes-builder.php` (`$builderPageGroups`, `optgroup`) | contract test; default list unchanged when flag is off |
| Amber "editing private changes" strip, shown only for the active page with unpublished work; tab title gets a ✏ marker | `themes-builder.php` (`#bldDesignerBanner`), `editor-app.js` (`updateDesignerBanner`) | contract test |
| Plain-language messages for `NO_DRAFT`, `LAYOUT_INVALID`, `RENDER_FAILED`, `PUBLISH_LOCKED`, `PREVIEW_SNAPSHOTS_UNAVAILABLE` | `editor-app.js` (`friendlyBuilderErrorMessage`) | contract test |
| Two light colour presets: Clean white, Soft sky | `editor-app.js` (`COLOR_PRESETS`) | contract test |

Phase 1 gaps (deliberately deferred, with reasons):

| Gap | Why deferred | Moves to |
| --- | --- | --- |
| Logo/favicon as private changes | Needs server work: `save-branding` writes `settings` directly and publish must carry brand images | Phase 2 |
| 🔒 popover on canvas hover for locked parts | The Edit panel already explains locked items (B4); a canvas popover needs the Phase 3 canvas layer | Phase 3 |
| Renaming "Go live" to "Publish" | Existing tests and copy reference "Go live"; rename needs a coordinated test update | Phase 2 |
| Regrouping the ⋯ menu into 5 groups | The menu already has labelled groups (round A); moving items touches several existing tests | Phase 2 |
| Browser verification of the v2 layout | No admin login was available to the assistant; needs an owner or staging login | Manual step below |

Manual check for Phase 1 (needs an admin login on staging, not live data):
1. Open `/admin/appearance/themes/Perfect/builder?designer=new`. Top bar shows fewer controls; Undo, Redo, Device, Go live and ⋯ are visible.
2. Page dropdown shows group headings; choosing a page in each group loads it.
3. Edit any text. The amber strip appears and the tab title starts with ✏. Save; the strip stays until Go live.
4. Open the page without `?designer=new`: the old top bar and flat dropdown appear unchanged.

## Phase 2 — Look + Publish

Goal: colours and logo are understandable; going live shows exactly what changes.

| Step | Work | Files | Acceptance |
| --- | --- | --- | --- |
| 2.1 | Make logo and favicon private changes: `save-branding` writes to a draft row; publish copies them with the brand | `core/module/admin/appearance_builder.php` (`save-branding`, `theme-settings-publish`), migration for a `brand_images` field in `theme_builder_theme_settings` | Logo change is hidden from visitors until Go live; both draft and live checksums include images |
| 2.2 | Look kit UI: pick a look (presets, light and dark), main colour, accent, background light/dark, fonts, button shape; other roles derived | `themes-builder.php` (Brand drawer markup), `editor-app.js` (brand drawer) | 3 questions on screen; derived roles listed in More options |
| 2.3 | Auto-contrast: each text/background pair checked; "Fix it for me" picks the nearest passing colour | `editor-app.js` (`updateColorReadability`), reuse `contrast_check.js` maths | Warning shows the failing pair; Fix results pass ≥ 4.5:1 |
| 2.4 | Publish review: "what will change" list grouped by page, Check step, compare, "Undo this publish" | `themes-builder.php` (`bldGoLiveModal`), `editor-app.js` (`loadGoLiveCompare`, publish batch), `appearance_builder.php` (`pages-status` adds per-page change summary) | Each changed page listed with counts; Undo restores previous published checksum |
| 2.5 | History timeline with thumbnails and plain summaries; restore goes to private changes | `themes-builder.php` (`bldHistoryModal`), `editor-app.js` (history renderer), `appearance_builder.php` (`history` adds summary) | Restore never publishes directly; Undo toast present |
| 2.6 | Rename "Go live" → "Publish" in v2 and in tooltips; keep "Go live" in v1 | `themes-builder.php`, `editor-app.js` | Existing round-A tests updated only where they assert the label; v1 label unchanged |
| 2.7 | Regroup the ⋯ menu into: Preview · Versions · View · Settings · Saved sections & backup | `themes-builder.php` (`tbMoreMenu`) | Every existing menu id still present and bound |

Checks: JS and PHP suites; new `tests/theme_builder/designer_v2_phase2_contract_test.js`; `preview_contract_test.php` and `preview_link_contract_test.php` after 2.1 (brand images change preview CSS).

## Phase 3 — Editor shell

Goal: the four-place navigation and direct editing on the canvas.

| Step | Work | Files | Acceptance |
| --- | --- | --- | --- |
| 3.1 | Left rail with icon + label: Home · Pages · Add · Look · Help; one drawer at a time; remembered per admin | `themes-builder.php`, `builder.css`, `editor-app.js` | Keyboard and screen-reader names present; rail state saved in localStorage (per-viewer convenience only) |
| 3.2 | Add gallery: goal tabs, thumbnails, "Works on this page" badge, hover ghost preview, click to add below selection | `section-library.js` (catalog grouping and thumbnails), `editor-app.js` | Adding by click works without drag; "N more areas work on other pages" footer links to the right page |
| 3.3 | Edit panel with three groups: Words, Look, Show/Hide, plus More options | `friendly-inspector.js` (group rendering), `i18n-en.js` | Simple mode shows ≤ 6 controls for a text item |
| 3.4 | Inline text editing on double-click with mini toolbar (bold, italic, link) | `editor-app.js` (RTE hooks), `friendly-inspector.js` | IME composition not interrupted; autosave not triggered mid-composition |
| 3.5 | Floating toolbar on selection: move up/down, duplicate, hide on devices, delete, edit (with labels) | `editor-app.js` | Keyboard alternative for move (↑/↓ with Move mode) |
| 3.6 | Tablet and phone layout: bottom tab bar, bottom-sheet edit panel, compressed top bar | `builder.css` (media queries), `themes-builder.php` | Touch targets ≥ 44 px; no horizontal page scroll at 375 px |
| 3.7 | Locked-part 🔒 chip on hover with one-sentence popover (replaces toast on attempted delete) | `editor-app.js`, `friendly-inspector.js` | Deleting a locked part shows the popover, not a failure toast |

Checks: JS and PHP suites; browser checks at 1280, 768 and 375 px; `builder-editor.spec.js` and `builder-navigation.spec.js` Playwright suites when a fixture is available (`npm run test:builder:e2e`).

## Phase 4 — Home and onboarding

| Step | Work | Files | Acceptance |
| --- | --- | --- | --- |
| 4.1 | Studio Home: status strip (live / private changes / never published), next-best-action card by rules, goal cards | `themes-builder.php` (new home screen shown when `?designer=new` and no `page` parameter), `editor-app.js` | Each goal card opens the right flow in ≤ 2 clicks |
| 4.2 | First-run wizard (≤ 2 minutes, skippable each step): name + logo, pick a look, starting pages, done | `themes-builder.php`, `editor-app.js`; wizard completion stored in localStorage and in an admin setting for cross-device | Skipping any step leaves a usable site; wizard appears once |
| 4.3 | Starter kits: 5 looks with sample copy, applied as private changes with Undo | `appearance_builder.php` (kit presets as data), `editor-app.js` | Applying a kit creates private changes only |
| 4.4 | Checklist moves to Home (6 items); merge welcome tour, spotlight and checklist | `themes-builder.php`, `editor-app.js` | Only one hint visible at a time |
| 4.5 | Search anything: sentences map to actions ("change my logo") | `editor-app.js` (command palette reuse) | Top 20 help phrases each resolve to an action |

## Phase 5 — SMM extras

| Step | Work | Files | Acceptance |
| --- | --- | --- | --- |
| 5.1 | Service showcase picker: searchable checklist of services, drag order, display style (table, cards, by category) | `smm-blocks.js` (service block options), `appearance_builder.php` (`block-data` returns the chosen services) | Preview shows the chosen services; storefront renders them with the same rules |
| 5.2 | Pricing display options: price per 1,000, "starting from" badge, discount badge | `smm-blocks.js`, `layout_renderer.php` | Option values validated by `theme_builder_validator.php` |
| 5.3 | Order-form tuning: hide optional fields, rename labels, helper text per service type | `neworder` template markup via blocks; validator | Required fields cannot be hidden |
| 5.4 | Trust kit: payment logos, live orders counter (real data), guarantee text, contact buttons | `smm-blocks.js`, `index.php` (counter query) | Counter uses the same query as the admin dashboard |
| 5.5 | Announcement scheduler (start/end, pages, dismissible) and one-click templates | `appearance_builder.php` (new `announcements` option), `layout_renderer.php` | Expired announcements do not render; date validation server-side |
| 5.6 | View-as states on any page (Visitor, New customer, Customer with orders, Low balance, Admin) with sample data labelled | `theme_builder_preview_data.php`, `themes-builder.php` | Sample data is never a real order; label visible |
| 5.7 | Phone-first default for customer pages | `editor-app.js` (default device per page) | Phone default for customer-facing pages only |

## Phase 6 — Pro split, roles and polish

| Step | Work | Files | Acceptance |
| --- | --- | --- | --- |
| 6.1 | Pro shell: rail adds Outline, Assets, Code; Pro-only controls hidden in Simple (not greyed) | `themes-builder.php`, `builder.css`, `editor-app.js` | Simple users never see Pro controls; switch is instant and non-destructive |
| 6.2 | Roles: Designer (edit, no publish) and Owner (publish); server-side enforcement | `appearance_builder.php` (publish and brand-publish checks), migration for role | A Designer receives 403 on publish endpoints |
| 6.3 | Activity log: who published what and when; visible in History | new table via migration, `appearance_builder.php` (publish writes row) | Log row written in the same transaction as publish |
| 6.4 | Accessibility audit (WCAG 2.2 AA): keyboard, focus, landmarks, live regions, reduced motion, 200% zoom | all builder files | Automated checks pass; manual keyboard pass recorded |
| 6.5 | Localisation: all strings in `i18n-en.js`; add locale files; right-to-left pass | `i18n-en.js` and new locale files, `builder.css` (logical properties) | RTL screenshots reviewed; no hard-coded English in templates |
| 6.6 | Switch the default to v2 once Phase 3–5 acceptance is recorded; keep `?designer=classic` as a fallback for one release | `themes-builder.php` (flag inversion) | Fallback link works; v1 tests still pass |

## Cross-phase rules

1. Never remove an existing element `id`; hide with CSS if a control moves.
2. Any change to publish, save or brand data needs `appearance_builder.php` tests (`endpoint_contract_test.php`, `settings_publish_test.php` with a DSN) and must not break the checksum rules.
3. Every new string goes into `i18n-en.js` (from Phase 3 onward).
4. Edit only `assets/...`; run `npm run build:builder` to regenerate `public/` and `.min.js`.
5. Each phase lands as its own change, with the feature flag still in front of it.

## Final verification for each phase

```
npm run test:builder:js
npm run test:builder:php
node build_builder_assets.cjs --check
```

Plus the phase's manual checklist, a screenshot at 1280, 768 and 375 px, and sign-off by one non-technical owner.

## Progress log (latest session)

Done and verified in the browser (designer v2, `?designer=new`):
- 0.2 Copy audit: `THEME_BUILDER_COPY_AUDIT.md` (26 developer terms counted from source).
- 0.3 Semantic `--ui-*` tokens mapped onto the existing `--bld-*` palette.
- 0.4 Local-only telemetry module `assets/js/builder/telemetry.js` (no network; no personal data). Events: page opened, publish started, error shown, undo used.
- 2.2 Look kit: background Light/Dark, main colour, accent colour; other colours derived into the existing seven inputs, which move under "More options".
- 2.3 Readability "Fix text readability for me" button (keeps 4.5:1 rule).
- 2.6 "Publish" wording in the top bar, banner and tooltip. v1 unchanged.
- 2.7 More-menu groups already match the target (Preview, Versions, View, Editor settings, Saved sections and backup).
- 3.1 Rail labels: Home, Pages, Add, Look, Help. Structure (Pro) hidden in Simple mode.
- 3.7 Lock chip on canvas hover for theme parts.
- 4.1 Studio Home: status strip with live pending count, recommended next step, eight goal cards that call existing controls, Home button on the rail.

Still open (not started or needs a decision):
- 0.1 Owner baseline usability runs (needs people).
- 0.5 Split editor-app.js into modules (large refactor; needs its own session).
- 2.1 Logo and favicon as private changes (needs a database migration; needs approval).
- 2.4 Per-page change summary in the Publish review (needs a server summary endpoint).
- 3.2–3.5 Already exist in v1 (goal chips, inline text, floating toolbar); v2 polish not done.
- 3.3 Edit panel split into Words, Look, Show/Hide (not started).
- 3.6 Tablet and phone layout for the editor shell (not started).
- 4.2 First-run wizard, 4.3 starter kits, 4.4 checklist merge, 4.5 search-anything (not started).
- Phase 5 SMM extras and Phase 6 Pro split, roles, activity log, accessibility audit and translations (not started).
- Default switch to v2 (Phase 6.6) is intentionally not done.

## Progress log (second session)

Done (designer v2, behind ?designer=new; verified in browser unless noted):
- 4.4 Setup checklist: the floating checklist is hidden in v2; the four steps appear on Studio Home, mirrored from the same checkboxes, with a count.
- 4.5 Search on Studio Home: plain words map to the same goals as the cards (logo, publish, phone, undo, help, and so on). Unknown words get a hint with examples and no guess.
- 4.3 Starter looks: four existing presets (Gold dark, Clean white, Ocean, Emerald). Each one applies through the existing preset and "Save colours (private)", so it stays a private change.
- 4.2 Setup guide: three steps (pick a look, check the phone view, publish or look around first). Shown once per browser; the flag is a per-viewer convenience only. Logo upload is not part of the guide, because logo changes go live immediately (see 2.1).
- 3.6 Tablet layout (641 to 1024 px): the workspace label and mode pill are hidden, so the top bar fits in two rows. Verified at 768 px. Phone widths (under 640 px) keep the existing review-only gate by design. Bottom tab bar and bottom sheets are not built.
- 3.3 Edit panel tabs read Words, Look, and Show or hide in v2. The labels are set in code and covered by a contract check; I could not click a canvas element in the browser to see the tabs.
- 0.2 Copy audit and 0.3 tokens, 0.4 telemetry, 2.2 Look kit, 2.3 readability fix, 2.6 Publish wording, 3.1 rail, 3.7 lock chip, 4.1 Studio Home: from the first session.

Still open:
- 2.1 Logo and favicon as private changes: needs a database migration on the live database, which needs approval.
- 0.1 Owner usability runs: need real owners; not possible from here.
- 0.5 Split editor-app.js into modules: a separate refactor.
- 3.2, 3.4, 3.5 are already present in v1 and need v2 polish only.
- 3.6 bottom tab bar and bottom-sheet edit panel: not built.
- 4.5 search covers keyword phrases only; there is no fuzzy matching.
- Phase 5 (service showcase, pricing options, order-form tuning, trust kit, announcement scheduler, View-as states, phone-first defaults): not started.
- Phase 6 (Pro shell, roles, activity log, accessibility audit, translations and right-to-left, default switch): not started.

## Progress log (third session)

Done (designer v2, behind ?designer=new):
- 6.4 Accessibility audit (browser, automated): all visible buttons and fields in the editor chrome and on Studio Home have accessible names and labels; images have alt text; the document language is set. Fixed: Studio Home and guide touch targets raised to 46 px; the guide's headings now come after the page h1.
- 6.5 Translatable copy: 15 Studio Home, banner and card strings moved to keys in i18n-en.js; the template marks them with data-i18n and the editor applies them. Wizard step text, kit names and the rest of the editor are still English.
- 5.6 View as (preview only): a "View as: new customer" option changes the sample data on the builder preview. The default view is unchanged, and the preview contract test still passes (21348 of 21348). The canvas reloads only when there are no unsaved edits. Low balance was removed: the dashboard does not show the balance, so the option would look the same as the default.

Not done, with reasons:
- 2.1 Logo and favicon as private changes: needs a database migration on the live database.
- 6.2 Roles and 6.3 Activity log: need a new table or access flag, so they also need the migration approval.
- 6.6 Default switch to v2: a product decision, not made here.
- 0.1 Owner usability runs: need real owners.
- 0.5 Split editor-app.js: a separate refactor.
- 3.6 Bottom tab bar and bottom sheets: phone widths are gated to review-only by design, so there is no phone editing for them to serve.
- 5.1, 5.2, 5.3, 5.4, 5.5, 5.7: service showcase, pricing options, order-form tuning, trust kit, announcement scheduler and phone-first default each need new block options, validator rules or stored settings. They were not started.
- 6.5 Full translation: the wizard, kits and rest of the editor are still English-only.

## Progress log (fourth session): logo and favicon drafts (2.1), tested on a copy

Decision (from the user): test the migration on a copy first; ask again before applying it to the live database.

Built:
- Migration `core/module/admin/migrations/20261110_brand_image_drafts.php`: adds two nullable columns, brand_logo_draft and brand_favicon_draft, to the brand settings table. It is idempotent.
- Helper `core/lib/theme_builder_brand_images.php`: detects the columns, reads the pending images, and compares them with the live images.
- Save-branding in draft mode (`mode=draft`, v2 only, columns required): keeps the image in the draft row. The live settings row is not changed. Without the columns, the original live behaviour is used.
- Settings load reports pending images as unpublished changes and returns the pending paths.
- Publish treats a pending image as a change (it is not a no-op), copies the image into the live settings row, and clears the draft image columns, all in one transaction.
- Revert discards the pending images with the draft row (already the behaviour).
- Editor: v2 uploads are drafts with no live-change confirmation, and the wording says "private until you Publish". The flag comes from the server (`brandImageDrafts`), so the live site keeps its current wording until the migration is applied.

Verified on a copy database (chung_royalpanel_copy, a full dump of the live database; the live database was not changed):
- Migration applied twice with no error.
- Draft upload: live logo stays empty, draft logo set, page reports unpublished changes, colour checksum unchanged.
- Publish with the draft checksum: live logo set, draft cleared, no unpublished changes; a second publish reports "Already live"; the storefront references the uploaded file.
- Editor upload in the drawer (real file input): status says "Saved as a private change", the confirmation dialog is skipped, live logo unchanged.
- Revert after a draft upload: the pending favicon is discarded.
- Live server (8005): flag off, original wording, no draft columns.
- Designer v2 contract checks: 35 of 35; JS and PHP suites pass.

Not done:
- Applying the migration to the live database (needs approval).
- Roles (6.2) and the activity log (6.3) need their own migrations and were not started.
- Test artifacts: the copy database and the full dump live under `backups/brand-draft-copy-test/`. The dump contains customer data, so keep it out of version control (`backups/` is already in `.gitignore`).

Applied to the live database after approval (fourth session): migration 20261110_brand_image_drafts ran on chung_royalpanel and is idempotent. Live logo and favicon are unchanged; the live builder now reports brandImageDrafts = true and no unpublished changes. Backup taken first: backups/brand-draft-copy-test/live-full-2026-11-09.sql.
The copy database chung_royalpanel_copy was dropped after the test; the backup dump can recreate it.

## Progress log (fifth session, after "approve recommendations")

Done:
- 6.2 Roles and 6.3 activity log, tested on a copy database (chung_royalpanel_copy, from a fresh dump taken before this change):
  - Migration `core/module/admin/migrations/20261111_builder_roles_and_activity.php`: adds clients.builder_role (NULL = owner, 'designer' = edit only) and the theme_builder_activity table. Idempotent.
  - Helpers `core/lib/theme_builder_roles.php`: role check and activity writes, both safe before the migration.
  - Page publish and colour publish are refused for designers (403, ROLE_CANNOT_PUBLISH) and each writes an activity row in the same transaction.
  - New endpoints: `activity` (recent publishes, read-only) and `set-builder-role` (owner only, POST, CSRF).
  - Studio Home shows the last five publishes, and a note to designers that only the owner can publish.
  - Copy tests: owner publish works and is logged; designer publish, colour publish and role change are refused; owner can set and clear a role; invalid role refused; home list and designer note appear.
  - Not done: the history modal does not yet list activity (Studio Home does), and revert and restore are not logged yet.
- 5.7 Phone-first for customer-facing pages in v2 (Customer area and sign-in pages). Set directly, so the "Check the phone view" checklist step is not ticked by it. Verified in browser: dashboard opens in phone view, step not ticked.

Partly done:
- 5.3 Order-form tuning: the order form already has editable text for its title and submit button. Per-field labels and helper text need new base-node definitions, which change the server validator. Not added without approval.

Not started: 5.1 service showcase, 5.2 pricing options, 5.4 trust kit, 5.5 announcement scheduler (needs a migration approval).
Waiting on approval: applying the roles and activity-log migration to the live database.

## Progress log (sixth session)

- Roles (6.2) and activity log (6.3): applied to the live database after approval. Backup: backups/brand-draft-copy-test/live-full-2026-11-10-pre-roles-live.sql. Live check: the activity endpoint works and the owner account can publish. No live content changed.
- Trust kit (5.4): added as a safe static block, "Trust kit" in the Sections group. Contents: a payment-names row (Visa, Mastercard, PayPal, Bank transfer), a short line ("Secure payments. Questions? Contact us any time."), and two buttons ("Contact support", "Message us on WhatsApp", linking to "#" until the owner sets the real link in the Edit panel). Registered in theme_builder_blocks.php and smm-blocks.js. Both suites pass. The block appears in the editor's block list. NOT verified: adding it to a page and its storefront rendering, because adding it would create a private draft on the live site.
- Block contract count updated from 112 to 113 (one new registry entry).

Still open: 5.1 service showcase, 5.2 pricing options, 5.5 announcement scheduler (needs migration approval), 5.3 per-field labels, activity in the history panel, revert and restore logging, owner usability runs, default switch to v2, editor split, bottom tab bar.

- Trust kit (5.4) rendering checked: the storefront renderer produces the payment pills and the contact link from the saved structure (scratch render test, no database writes). Full page check still needed after the block is added to a page.
- Activity logging now covers page publish, colour and logo publish, revert (draft discarded) and restore (version to draft). Studio Home shows the last five entries. The history panel itself does not list them yet.

## Trust kit test on a copy (sixth session, continued)
- Copy of the live database (fresh dump), copy server on port 8091. Trust kit added to the Terms page in the builder, published on the copy, and shown on the storefront (screenshot checked).
- Bug found and fixed: storefront section rendering called themeBuilderIsValidUrl(), which was only loaded in the builder. Any section containing a link failed to render and was dropped silently. layout_renderer.php now loads the validator. No live published layout contained a link, so the live site was not affected; the fix matters before any link block goes live.
- Observed, not changed: on narrow screens the storefront's bottom navigation bar covers the bottom of the trust kit buttons. This is existing storefront layout, not the block.
- Copy database dropped after the test. Both builder suites pass.

## Progress log (seventh session, "apply all")
Applied: activity in the history panel (recent publishes, colours, restores and discards above the restore list, owner and designer alike); team roles screen on Studio Home (owner only; lists the staff admin accounts, not customers, capped at 50; role saved through set-builder-role). Verified on the live site (view only: 5 admin accounts listed, no role changed).

Not applied, by recommendation: default switch to v2 (waits for owner usability runs), editor split (not now), bottom tab bar (phone gate kept).
Still not built: 5.1 service showcase, 5.2 pricing options, 5.5 announcement scheduler (needs migration approval; copy test first), full 5.3 per-field labels (needs new base-node definitions and validator approval), owner usability runs (needs real owners).

## Progress log (eighth session, "proceed all")
- 6.6 Default switch: v2 is now the default; ?designer=classic opens the previous builder (verified in browser both ways).
- 3.6 Tablet bottom bar: at 641 to 1024 px the rail becomes a bottom row (Home, Pages, Add, Look, Help); verified at 768 px.
- 5.2 Pricing options: "Price wording" trait on the services block: "$ per 1k" (default, unchanged), "Starting from $ per 1k", "$ only". Discount badge deliberately left out (no discount data). Verified with sample services.
- 5.1 Service showcase: "Layout" trait (cards or table) and "Only these service numbers" (comma list, empty = all). Verified: all services by default, table layout, filtering to services 1 and 3. Not built: the searchable checklist picker in the Edit panel (the comma list is the stand-in).
- 5.5 Announcement scheduler: "Show from" and "Show until" (YYYY-MM-DD) on announcement blocks; hidden outside the window. Built without a database migration. Verified: future start hidden, past end hidden, window including today shown. The date fields are text inputs, not date pickers.
- 5.3 Order-form labels: Category, Service, Link, Quantity, Average time and Total charge labels are editable, plus a Link helper line. Verified in the builder preview. Not built: per-service-type helper text.
- Team roles and history activity: applied earlier this session.
- Not done: 0.1 owner usability runs (needs real owners); 0.5 editor split (not started: a large refactor with closures that would need a careful pass).

### Session log: block settings, checklist and date pickers (copy-tested)
- Block settings moved into the Edit pane (Item settings section, shown only when the block has settings; Id and Title rows hidden). Verified on a copy: Services preview shows its settings; the library Announcement section (untyped snapshot) still has none, and the typed Announcement Banner block in Marketing has them.
- 5.1 Checklist: the comma list is replaced by a searchable service checklist (read-only endpoint services-list, owner or designer only, capped at 300 services). Verified: list loads, search filters, ticking a service writes its number to the block. Fixed a bug found in the test: the query was passed as three arguments.
- 5.5 Date pickers: show from and show until are native date inputs on the Announcement Banner block. Verified: picking a date writes the value to the block.
- Tests: designer_v2_contract_test 35/35, preview_link_contract_test and recheck_contract_test pass, no failures in the PHP suite.
- Cleanup: copy database dropped and copy server (port 8091) stopped. Ports 8005 and 8008 still listening.
- Still open: storefront check of a hidden announcement on a published page (not done this session); 5.3 per-service-type helper text; 0.1 owner runs; 0.5 editor split.
