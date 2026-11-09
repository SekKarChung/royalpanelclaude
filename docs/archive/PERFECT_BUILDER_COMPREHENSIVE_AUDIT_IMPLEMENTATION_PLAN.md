# Perfect theme builder: audited repair and usability implementation plan

Audit date: 10 October 2026. Repository root: `C:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`.

This is an implementation specification. The audit did not apply these repairs or publish the user's drafts. Execute the steps in order. Every `File:` section owns changes to that file only. Names introduced in pseudocode are new local variables or helpers; preserve existing response envelopes, permission checks, schema limits, and error helpers unless a replacement below explicitly changes them.

## 1. Audit evidence and completion limits

The authenticated local application was available at `http://127.0.0.1:8005`. The builder page selector contained 30 entries: 28 built-in pages, the `account` alias, and the database custom page `updates`. The read-only browser sweep visited all 30 entries. It found registered sections for 29 entries; `updates` did not load a registered section. No initial-sweep JavaScript page errors were reported. This proves initial rendering coverage, not successful save/publish coverage.

Additional browser probes covered header audience switching, the Makeover template list, landscape dimensions, inspector/native undo behavior, and click insertion of 31 dashboard-compatible blocks. Those blocks' captured save payloads were submitted to the real validation endpoint. Thirty passed. `recent-orders-table` returned HTTP 422 with 16 `INSTANCE_ID_INVALID` errors on hydrated row/cell descendants. No draft or live layout was written by these probes; builder mutation requests were intercepted except the read-only validator.

| Existing check | Audit result | What it does not establish |
| --- | --- | --- |
| `npm run test:builder:js` | Passed lint, syntax and existing unit/contract checks | Many checks match source text; they do not reproduce browser races |
| `npm run test:builder:php` | Passed existing suites; preview suite had 4 skips | Header/footer guest/auth coverage was skipped because the test searched for content markers |
| `npm run test:builder:db` | Both database tests skipped without a configured test DSN | No transactional or concurrent endpoint integration proof |
| Existing Playwright suite | Not completed | Later npm/Playwright runtime files were unavailable; do not report this suite as passed |
| Canonical/public asset comparison | Six relevant mirrors matched at audit time | Mirrors must be checked again after implementation |
| Actual publish/upload/order/payment actions | Not executed | Must be verified against an isolated fixture database and application |

Nonsecret local evidence is under `test-results/comprehensive-audit/`: `inventory.json`, `page-results.json`, `probe-results.json`, and `block-validation-results.json`. These files are ignored test artifacts, not source fixtures. Do not commit browser cookies, authentication state, credentials, preview tokens, or customer data.

## 2. Prioritized findings

Evidence labels: **R** = reproduced browser/server behavior; **S** = concrete source path and conditional, without executing the destructive action; **T** = test coverage defect. P1 repairs block release; P2 repairs are required usability work in this plan.

| ID | Priority / evidence | Finding and user impact | Repair steps |
| --- | --- | --- | --- |
| F01 | P1 R/S/T | Guest header asks for marker occurrence 2 although Twig emits one audience branch. Selector reverts to authenticated preview. Existing preview tests skip the case. | 2, 5, 23 |
| F02 | P1 R/S | Custom pages return empty preview although `custom.twig` exists. Storefront routing loses the original slug, so published custom layouts can resolve to dashboard. | 1, 2, 5–7, 24 |
| F03 | P1 S | Empty-state helper removes/re-adds GrapesJS models; its own component events schedule it again. Failed boots can become dirty or repeatedly mutate the canvas. | 13, 27 |
| F04 | P1 R/S | Recent Orders hydration adds descendants without stable instance IDs, blocking validation/save. | 8, 14, 25 |
| F05 | P1 R/S | Draft existence is counted as unpublished change even when draft/live checksums match. Go live counters remain misleading. | 5, 14, 19, 24 |
| F06 | P1 S | Multi-page publish releases busy state between jobs, treats a missing draft as success, and completes onboarding before verified batch success. | 5, 19, 28 |
| F07 | P1 S | Before/after preview precedes saving current edits, inherits draft canvas CSS, and uses wrong header/footer override keys. Review can differ from what is published. | 2, 5, 19–20, 23, 28 |
| F08 | P1 S | Phone URL points to the root, is not bound to page/audience, and activates draft rendering in normal client controller flow. Read-only behavior is not enforced. | 2–6, 21, 29 |
| F09 | P1 S | CSRF flag resets before recursive retry; repeated failures can refresh/retry without a bound. FormData/query tokens are not consistently carried forward. | 11, 26 |
| F10 | P1 S | Stale page-load results can update active page; failure restoration uses an already-changed selector. Revert does not await reload. | 12, 18, 27 |
| F11 | P1 S | Image upload completion applies to current inspector selection; IME selection changes can detach the composing field and leave pending commits blocked. | 15–16, 27 |
| F12 | P2 R/S | Ctrl+Z in inspector text triggers canvas undo; focused field and model can disagree. | 17, 27 |
| F13 | P2 R/S | Landscape rotates the entire iframe instead of reflowing a landscape viewport. Geometry formulas then use incompatible axes. | 9, 18, 30 |
| F14 | P2 R/S | Makeover dropdown filters the obsolete `Page Templates` category after library decoration renames categories. Saved sections ignore insertion placement and recursive page restrictions. | 9–10, 22, 30 |
| F15 | P2 S | Makeover removes old custom content before validating its replacement, and palette changes bypass Brand draft state. | 22, 28, 30 |
| F16 | P2 S | Modal focus includes hidden buttons; library disclosure state can become stale; overlay inspector can cover floating controls. | 9, 18, 31–32 |
| F17 | P2 R/S | Welcome promises every change stays private although logo/favicon changes can apply immediately; Help can expose missing-video developer instructions. | 22, 32 |
| F18 | P2 S | Instance validation checks syntax but not global uniqueness. Imported/saved duplicate identifiers can collide in scoped styles. | 14, 33–34 |
| F19 | P1 S | Component renderer tests an undeclared `$strict`; section strict mode is not passed into children. A failed block template can disappear while publication/review appears successful. | 2.1–2.2 |

## 3. Execution rules and invariant contracts

1. Begin with `git status --short` from the repository root. Do not reset existing work. Read the current function before replacing it; line numbers in this document are approximate. Search using the named function or literal anchor. If an anchor changed, compare the stated behavior before applying the replacement. Do not create a duplicate function with the same name.
2. Keep layout schema **7**, mode **`section-slots-with-node-overrides-v2`**, registered section keys, base-node identifiers, existing SMM block restrictions, sanitization, and optimistic layout checksums. Do not weaken validation to hide F04.
3. Preserve customer-facing order, payment, ticket, login, refill, and API functionality. Builder/compare/phone previews use mock data and must not call transaction endpoints. Do not add fake forms that submit real operations.
4. Use existing GrapesJS, Twig, PDO, DOM APIs, Node `node:assert/strict`, and Playwright `@playwright/test`. Do not add a UI framework or replace the editor. No `UndoManager.startTransaction()` assumption: use only APIs present in the installed GrapesJS distribution.
5. New response fields are additive. `has_unpublished_changes` compares persisted content; `dirty` means local edits differ from the saved snapshot. Draft row existence is a concurrency/storage fact, not the user-facing change indicator.
6. Side-effectful integration checks run against an isolated fixture app/database, never the current user's live theme. The normal audit profile rejects mutation routes and permits `/validate` only. A skipped DB test does not satisfy a release checkpoint.
7. Keep canonical asset changes under `assets/`; update `public/assets/` only in the explicit mirror steps. Do not edit vendor bundles.

### New frontend state contract

```text
pageState = {
  dirty, revision, savedRevision, savedChecksum,
  publishedChecksum, hasUnpublishedChanges, loadedStatus,
  savePromise, publishPromise
}
brandState = {
  draftChecksum, publishedChecksum, hasUnpublishedChanges,
  localDirty, revision, savedRevision
}
editorBusy = null | 'loading' | 'saving' | 'reviewing' | 'publishing' | 'reverting'
loadGeneration and inspectorOwnerGeneration are monotonically increasing integers.
PublishManifestItem = {
  kind: 'page' | 'brand', slug, label, checksum, revision
}
```

`setDirty(false)` is permitted only when the completed response belongs to the same page and the captured revision still equals the current revision. Rendering mock data, selection, canvas chrome, opening panels, zoom and rotating devices never increment revision.

## Step 1 — File: `core/lib/theme_builder_pages.php`

**Context injection:** no new imports. Existing types: PDO connection in `$conn`; registry `array<string,array{label:string,template:string,css:?string,sections:array}>`; functions `themeBuilderPages`, `themeBuilderResolvePageSlug`, `themeBuilderAssetManifest`.

**Current state:** database aliases are appended as custom pages before alias resolution. `account` becomes an extra selector entry. Multiple custom slugs map to `custom.twig`, so reverse template lookup cannot identify the requested custom page.

**Action A — Find** the `$aliases = [...]` array inside `themeBuilderResolvePageSlug`. Move that exact dictionary, unchanged, into the following new helper above `themeBuilderPages`; replace the local dictionary assignment with `$aliases = themeBuilderPageAliases();`.

```php
function themeBuilderPageAliases(): array
{
    return [
        'account' => 'dashboard',
        'new-order' => 'neworder', 'new_order' => 'neworder',
        'mass-order' => 'massorder', 'mass_order' => 'massorder',
        'child_panels' => 'child-panels', 'childpanels' => 'child-panels',
        'add-funds' => 'addfunds', 'add_funds' => 'addfunds',
        'reset-password' => 'resetpassword', 'reset_password' => 'resetpassword',
        'transfer-funds' => 'transferfunds', 'transfer_funds' => 'transferfunds',
        'view-ticket' => 'viewticket', 'view_ticket' => 'viewticket',
        'blog-post' => 'blogpost', 'blog_post' => 'blogpost',
    ];
}
```

**Action B — Find** `$slug = $dbPage["page_get"];` inside the DB-page loop. Replace that statement and its `if (!isset($pages[$slug]))` condition with:

```php
$slug = strtolower(trim((string) ($dbPage['page_get'] ?? '')));
if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug)) {
    continue;
}
if (isset(themeBuilderPageAliases()[$slug]) || isset($pages[$slug])) {
    continue;
}
if (!isset($pages[$slug])) {
```

Retain the existing custom registry entry body. Do not normalize invalid slugs by deleting characters, because that can merge two pages. In `themeBuilderTemplateToSlug`, omit `custom.twig` from the reverse map; custom routes use the preserved requested slug in Step 6.

- **Verification:** `account` resolves to dashboard but appears zero times as a separate custom entry. `updates` remains registered as `custom.twig` / `page-main`. Registry aliases, labels and CSS manifest for the 28 built-ins are unchanged.

## Step 2 — File: `core/lib/theme_builder_preview_renderer.php` (new)

**Context injection:** require `theme_builder_pages.php`, `theme_builder_preview_data.php`, `theme_builder_html_sanitizer.php`, `layout_renderer.php`, `autoload.php` using `__DIR__`. Types: `Twig\Environment`, layout `?array`, audience `'auth'|'guest'`, section fragments from `renderBuilderSectionFragments`, overrides from `renderBuilderNodeOverrides`. Existing preview sanitizer: `themeBuilderPrepareTrustedPreviewHtml`.

**Current state:** preview, comparison and historical preview duplicate rendering and marker logic in the controller. New helper owns their shared render contract; it does not query the database or publish anything.

**Action A — Add this exact marker helper:**

```php
function themeBuilderPreviewMarkers(string $page): array
{
    $kind = $page === 'header' ? 'HEADER' : ($page === 'footer' ? 'FOOTER' : 'CONTENT');
    return ['<!-- BLD:' . $kind . ':START -->', '<!-- BLD:' . $kind . ':END -->', 1];
}
```

**Action B — Add** `themeBuilderRenderPreviewPane(Twig\Environment $twig, string $theme, string $page, string $audience, ?array $layout, string $brandCss = '', array $extraData = []): array` using this exact flow:

```text
resolved = themeBuilderResolvePageSlug(page)
if resolved is null: throw InvalidArgumentException('PAGE_NOT_SUPPORTED')
audience = audience === 'guest' ? 'guest' : 'auth'
registry = themeBuilderPages()[resolved]
data = array_replace(themeBuilderPreviewData(resolved, audience), extraData)
if resolved == header:
  sectionVariable = 'builder_header_sections'
  overrideVariable = 'builder_header_node_overrides'
else if resolved == footer:
  sectionVariable = 'builder_footer_sections'
  overrideVariable = 'builder_footer_node_overrides'
else:
  sectionVariable = 'builder_sections'
  overrideVariable = 'builder_node_overrides'
layoutCss = ''
if layout is not null:
  if !themeBuilderIsRuntimeLayoutSupported(layout): throw RuntimeException('LAYOUT_UNSUPPORTED')
  data[sectionVariable] = renderBuilderSectionFragments(layout, data, twig, true)
  data[overrideVariable] = renderBuilderNodeOverrides(layout)
  layoutCss = (string) renderBuilderLayoutCss(layout)
rendered = twig.render(registry['template'], data)
[start, end, occurrence] = themeBuilderPreviewMarkers(resolved)
fragment = themeBuilderExtractMarkedFragment(rendered, start, end, occurrence)
if fragment is null: throw RuntimeException('PREVIEW_MARKER_MISSING')
if trim(fragment) == '': throw RuntimeException('PREVIEW_EMPTY')
return {
  html: themeBuilderPrepareTrustedPreviewHtml(fragment),
  css: brandCss + '\n' + layoutCss,
  assets: resolve the existing themeBuilderAssetManifest for resolved/audience,
  body_class: a fixed audience class derived from mock data, not canvas DOM,
  page: resolved, audience: audience, has_layout: layout is not null
}
```

The verified signature is `renderBuilderSectionFragments(array $layout, array $userData = [], $twig = null, bool $strict = false): array`. Pass mock `data` as argument 2 and Twig as argument 3. Do not catch renderer errors and return empty success. Convert exceptions into existing JSON errors at the controller boundary.

For a custom registry entry, `extraData` supplies its escaped title and sanitized configured content from the requested page. Render the existing `custom.twig`; it already has content markers and the registered `page-main` wrapper. Never return empty HTML merely because the registry template is `custom.twig`.

**Action C — Add an inert document builder** with the following explicit DOM rules. Use `DOMDocument`, not regex-only stripping:

```text
Parse the already-sanitized fragment inside a temporary HTML document.
Remove script, iframe, object, embed, base and meta[http-equiv] nodes.
Remove attributes whose lowercase name starts with 'on'.
For every form: remove action, method, target; set data-preview-form='true'.
For every input/select/textarea/button: set disabled='disabled'.
For every a/area: remove href and target; set aria-disabled='true'.
Remove any meta refresh, SVG script, and srcdoc attribute.
Keep static images and approved stylesheet URLs only.
Stylesheet URLs must come from the existing local theme asset manifest.
CSS source is server-rendered brand/layout CSS, never editor.Canvas.getCss/head.
Return a complete HTML document with charset, viewport and escaped title.
```

When embedding CSS in a `<style>` element, neutralize case-insensitive `</style` as `<\/style` before concatenation. Escape all attribute values using `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. Do not allow a custom page or layout to supply an arbitrary base URL. Add a visible “Preview with sample data” label. Phone preview shows this inert snapshot of the selected page, not a functional customer session.

- **Verification:** render header and footer for both audiences and obtain one nonempty fragment per case. Custom `updates` yields `page-main`. Header/footer override fixtures change the expected node. A fragment containing a submitting form, script, link and inline event becomes inert. Compare documents contain no editor CSS/chrome.

## Step 2.1 — File: `core/lib/layout_renderer.php`

**Context injection:** existing `renderBuilderSectionFragments`, `renderBuilderChildren`, `renderBuilderComponent`, Twig-like `$twig`, `Throwable`, `RuntimeException`; new optional `bool $strict=false` parameter. No new imports. Default public rendering stays tolerant; explicit validation/publish/compare rendering is strict.

**Current state:** around line 275, component catch uses `isset($strict) && $strict`, but `renderBuilderComponent` has no `$strict` argument. Section strict mode therefore cannot detect a nested component template failure.

**Action A — Find** the signatures of `renderBuilderChildren` and `renderBuilderComponent`. Add `bool $strict = false` after `$twig = null` in both. Exact resulting signatures:

```php
function renderBuilderChildren($components, array $userData, $twig = null, bool $strict = false): string
function renderBuilderComponent($component, array $userData, $twig = null, bool $strict = false): string
```

Retain their existing function bodies and surrounding function-existence guards. Inside `renderBuilderChildren`, replace `renderBuilderComponent($component, $userData, $twig)` with `renderBuilderComponent($component, $userData, $twig, $strict)`. Inside `renderBuilderComponent`, pass `$strict` as the fourth argument of every recursive `renderBuilderChildren` call. Replace `if (isset($strict) && $strict)` with `if ($strict)`.

**Action B — Find** `$renderSlot` inside `renderBuilderSectionFragments`. Add `$strict` to its `use (...)` capture and pass it to `renderBuilderChildren($components, $userData, $twig, $strict)`. Keep existing strict section catch/rethrow and tolerant logging path unchanged. Existing publish renderer must call section rendering with fourth argument `true`; shared preview helper already does.

- **Verification:** an injected nested Twig-render failure throws in strict mode and returns tolerant output in default mode. Publish must fail before persisting a missing-block layout, rather than reporting success.

## Step 2.2 — File: `tests/theme_builder/renderer_test.php`

**Context injection:** existing PHP assertion helpers and layout fixtures, `layout_renderer.php`; fake Twig-like object with a `render` method throwing `RuntimeException`. No database.

**Action — Add tests** with a permitted dynamic block such as `balance-widget`, mock authenticated user data, and a Twig test double whose render always throws. Test a top-level block and the same block nested inside a custom section:

```text
renderBuilderSectionFragments(layout, authMock, throwingTwig, true)
  -> assert exception; previous exception identifies block template failure
renderBuilderSectionFragments(layout, authMock, throwingTwig, false)
  -> assert no thrown exception; tolerant behavior retained
```

The test must exercise the real renderer, not search for the word `$strict` in source. The corresponding endpoint persistence assertion belongs to Step 24.

- **Verification:** renderer suite passes and would fail on the original missing-parameter implementation.

## Step 3 — File: `core/module/admin/migrations/20261010_theme_builder_preview_snapshots.sql` (new)

**Context injection:** SQL only; existing PDO migration runner is unchanged. Existing table `theme_builder_preview_links` stores theme, hash and expiry. New table is separate so the already-run preview-link migration is not silently edited.

**Action — Add this exact schema:**

```sql
CREATE TABLE IF NOT EXISTS theme_builder_preview_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    theme_name VARCHAR(100) NOT NULL,
    page_slug VARCHAR(100) NOT NULL,
    audience VARCHAR(5) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    layout_checksum CHAR(64) DEFAULT NULL,
    brand_checksum CHAR(64) DEFAULT NULL,
    document_html MEDIUMTEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tbps_hash (token_hash),
    KEY idx_tbps_theme_exp (theme_name, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Do not copy rows from the old table: those tokens lack snapshot/page binding. Do not delete existing layout/settings/history records. Run the migration through the repository's migration runner on the fixture database first.

- **Verification:** run twice against the fixture database; second run leaves schema/rows unchanged. A missing snapshot table disables only phone-link creation with `PREVIEW_STORAGE_UNAVAILABLE`, not editor boot/save.

## Step 4 — File: `core/lib/theme_builder_preview_link.php`

**Context injection:** PHP `PDO`, `Throwable`, `random_bytes`, `hash`; new snapshot table from Step 3. New types: snapshot input `{theme,page,audience,html,layout_checksum,brand_checksum}` and lookup result `?array`. Preserve SHA-256 token storage.

**Current state:** `themeBuilderPreviewLinkCreate` creates schema during a request; token binds only theme. `themeBuilderPreviewLinkIsValid` returns a boolean, which cannot supply an immutable preview.

**Action — Replace** creation/validation behavior with the following functions and exact flow. Retain old wrappers only if another caller needs a graceful invalid result; old tokens must never activate draft storefront rendering.

```php
function themeBuilderPreviewSnapshotFind(PDO $conn, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
        return null;
    }
    $stmt = $conn->prepare(
        'SELECT theme_name, page_slug, audience, document_html, expires_at,
                layout_checksum, brand_checksum
         FROM theme_builder_preview_snapshots
         WHERE token_hash = :hash AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute(['hash' => hash('sha256', $token)]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
```

```text
themeBuilderPreviewSnapshotCreate(conn, snapshot, ttl=1800):
  validate page with registry; audience must be auth or guest
  reject empty document_html or strlen(document_html) > 2 * 1024 * 1024
  ttl = max(60, min(3600, ttl))
  token = bin2hex(random_bytes(24))
  begin transaction
  DELETE expired snapshots WHERE expires_at <= NOW()
  INSERT all snapshot fields, hash('sha256',token), expiry, NOW()
  select ids for this theme ordered by id DESC
  delete only ids after the first 20, binding every id as an integer
  commit; return token
  on Throwable: rollback if inTransaction; rethrow
```

No `CREATE TABLE` in this request path. Catch missing-table error at the caller and display a phone-preview availability message. Lookup never executes Twig, layout queries, or client controllers; it returns the saved inert document.

- **Verification:** malformed/expired/old-table-only tokens fail. Same valid token returns identical HTML after later draft edits. Only hashes appear in the DB. Fixture test creates 21 snapshots and confirms retention cap 20; DB errors fail closed.

## Step 5 — File: `core/module/admin/appearance.php`

**Context injection:** existing PDO `$conn`, builder permission and JSON helpers, existing section/layout/settings tables, theme/page normalization, Twig; add `require_once` for Step 2 renderer and Step 4 snapshot library alongside other builder library imports. Existing layout-save/publish optimistic locks and transaction/version allocator remain in place.

**Action A — Find** builder action `preview`, and the literal custom-template empty-HTML branch around line 1677. Remove that special empty success. Replace repeated template/marker rendering with `themeBuilderRenderPreviewPane` from Step 2. Preserve preview's base-template semantics: its layout argument is `null` if the editor separately applies the loaded draft after import. Fetch only the requested custom page title/content for `extraData`; do not fetch unrelated customer records.

As an immediate regression guard, replace every `$previewMode === "guest" ? 2 : 1`, `$cmpMode === "guest" ? 2 : 1`, and equivalent header occurrence expression with `1`. Update the obsolete comment saying guest is the second rendered occurrence. Do not alter Twig's auth/guest branching.

**Action B — Find** `pages-status` around line 3906 and every load/status/settings response that infers pending state from row existence. Replace row-count logic with this exact decision table:

```text
draft_checksum = draft row checksum or null
published_checksum = published row checksum or null
has_draft = draft row exists
has_published = published row exists
has_unpublished_changes = has_draft AND
  (NOT has_published OR NOT hash_equals(published_checksum, draft_checksum))
```

Return `draft_checksum`, `published_checksum`, `has_draft`, `has_published`, `has_unpublished_changes`. Retain legacy response fields for existing callers. Compare normalized/persisted checksums, not raw browser JSON ordering. A new missing draft has `draft_checksum:null`; an unchanged retained draft has `has_draft:true` and `has_unpublished_changes:false`.

**Action C — Find** `theme-settings-save`. Replace its unguarded upsert with this transaction flow:

```text
Require POST, builder permission and valid CSRF before opening transaction.
Validate allowed color variables using the existing allowlist/sanitizer.
Reject absent expected_checksum key with HTTP 400 EXPECTED_CHECKSUM_REQUIRED.
BEGIN
SELECT current draft row for theme FOR UPDATE
if row exists AND supplied expected_checksum != row.checksum:
  ROLLBACK; HTTP 409 DRAFT_CONFLICT; return current checksum
if row does not exist AND expected_checksum is not null:
  ROLLBACK; HTTP 409 DRAFT_CONFLICT
compute canonical normalized settings checksum using existing settings serializer
INSERT or UPDATE draft; keep published unchanged
COMMIT
return success, draft_checksum, published_checksum, has_unpublished_changes
```

Use the existing table unique key to resolve concurrent initial inserts: catch duplicate-key, rollback and return 409, never overwrite the competing draft. Add equivalent checksum expectations to settings publish and page publish if their current handler does not already reject a mismatch. Do not remove existing layout-save protection.

**Action D — Find** `compare-pages` and `version-preview`. Replace each local rendering closure with the shared pane helper. Exact comparison selection:

```text
audience = GET audience === 'guest' ? 'guest' : 'auth'
liveLayout = published layout or null
draftLayout = draft layout if present, otherwise liveLayout
liveBrand = published theme settings
draftBrand = draft theme settings if present, otherwise liveBrand
before = renderPreviewPane(... liveLayout, liveBrandCss)
after = renderPreviewPane(... draftLayout, draftBrandCss)
return before, after, page, audience,
       draft_checksum, published_checksum,
       brand_draft_checksum, brand_published_checksum
```

Historical preview uses the selected history layout and current published Brand settings, with response label `brand_source:'current-published'`. Do not claim a historical Brand snapshot exists. Missing markers or render errors return failed JSON, not a successful blank pane.

**Action E — Find** `preview-link`. Change creation to **POST** with permission/CSRF, JSON `{page,audience,expected_checksum,expected_brand_checksum}`. Explicit flow:

```text
Resolve page strictly; reject unsupported page and invalid audience.
Read saved draft or published fallback and saved Brand draft/published fallback.
If actual saved checksums differ from expectations: return 409 PREVIEW_CHANGED.
Render selected page with mock data using Step 2, build inert full document.
Store snapshot with Step 4 and return URL '/?bld_preview=' + encoded token.
Include page, audience, expires_at and snapshot checksums in response.
Do not accept arbitrary target URL or client HTML.
```

All state-changing builder actions must have method guards; keep GET for `load`, `status`, `pages-status`, `preview`, `compare-pages`, `version-preview`, history/export and listing. Returning the raw token in the URL is necessary for the link, but do not log request bodies/responses containing it.

**Action F — At builder bootstrap generation**, check whether `theme_builder_preview_snapshots` exists using the existing schema-inspection pattern. Expose `previewSnapshotReady:boolean` and a generic unavailable reason in boot JSON. Do not add this optional table to the global `schemaReady` blocking requirement. Renderer/publish strict failures from Step 2.1 must reach the existing error response before the publish transaction commits.

- **Verification:** guest header and custom-page preview return nonempty 200 JSON. Matching draft/live checksums yield pending false. Settings stale checksum yields 409 with no overwrite. Compare header/footer override fixtures appear in both panes. GET preview-link yields 405; POST creates only a sample-data snapshot on the fixture app.

## Step 6 — File: `index.php`

**Context injection:** existing bootstrap `$conn`, requested route slug captured before remapping, current Twig/layout runtime; require snapshot lookup library from Step 4. Types: `?array` snapshot, original slug string. Preview token is not a client login/session credential.

**Current state:** preview query/cookie toggles draft loading while normal client controllers still execute. Custom routes are rewritten to `custom`, and later layout lookup normalizes that fallback to dashboard.

**Action A — Find** the `bld_preview` query/cookie activation near line 114. Replace it with an early isolated branch after the connection exists but **before** client controller dispatch and request-URL logging:

```text
if array_key_exists('bld_preview', GET):
  if GET['bld_preview'] is not string: return generic 404; exit
  if request method not GET or HEAD: return 405; exit
  try snapshot = themeBuilderPreviewSnapshotFind(conn, (string)GET['bld_preview'])
  catch Throwable: return generic 503; exit
  if snapshot is null: return generic 404 'Preview expired or unavailable'; exit
  set Content-Type: text/html; charset=utf-8
  set Cache-Control: no-store, private
  set X-Robots-Tag: noindex, nofollow
  set Referrer-Policy: no-referrer
  set Content-Security-Policy:
    default-src 'none'; script-src 'none'; connect-src 'none';
    form-action 'none'; object-src 'none'; frame-src 'none';
    base-uri 'none'; style-src 'self' 'unsafe-inline';
    img-src 'self' data: https:; font-src 'self' data:;
    frame-ancestors 'self'
  if method == GET: echo snapshot.document_html
  exit
```

Do not allow the theme to override this policy. `base-uri 'none'` means the snapshot must use manifest asset URLs resolved by the document builder, not a `<base>` tag. For HEAD emit the same status/headers without a body. Remove all cookie-driven preview activation and draft-selection branches keyed by that old flag. Normal public routes continue to use published layouts only. Do not disable CSRF or client authentication.

**Action B — Find** `$requestedRouteSlug` and the custom route remap. Preserve its normalized original value before setting the controller to `custom`. In the layout application closure, explicitly capture it using `use (...)`. Replace the custom-page selection with:

```php
$layoutPage = $route[0] === 'custom'
    ? themeBuilderResolvePageSlug($requestedRouteSlug)
    : themeBuilderResolvePageSlug($route[0]);
if ($layoutPage === null) {
    // Continue the existing non-builder render; never fall back to dashboard.
    return;
}
```

Adapt the existing closure's return type: use `return $existingRenderResult` if it returns HTML rather than `void`. The conditional and null behavior must remain identical. Find content/title lookups using `route(0)` after remap and use the preserved slug for database page lookup. Do not derive a custom page by reversing `custom.twig`.

- **Verification:** token requests exit before order/payment/ticket/API controllers and request logging; POST token request is 405. A preview cookie alone changes nothing. A published custom `updates` fixture displays its own title/layout, and dashboard remains unchanged. Normal auth and published storefront tests still pass.

## Step 7 — File: `core/module/client/custom.php`

**Context injection:** existing `$conn`, `$title`, route helper and preserved `$requestedRouteSlug` from Step 6. New imports: none. Types: original custom slug string, nullable fetched page row.

**Action — Find** the page-name SELECT whose parameter is `route(0)`. Replace the bound parameter with the preserved original slug. Use this exact decision flow:

```text
slug = lowercase trim(requestedRouteSlug)
if slug fails /^[a-z0-9][a-z0-9_-]*$/:
  use existing 404 path; return
SELECT requested page using a bound slug parameter
if no row:
  use existing 404 path; return
title = fetched page_name
content = fetched configured content using existing sanitizer/render contract
```

Do not query the literal `custom` controller name and do not substitute dashboard. Preserve existing visibility/access rules on the page row.

- **Verification:** two custom pages with different names/content return their respective content. Unknown slug returns 404. No raw slug is concatenated into SQL.

## Step 8 — File: `assets/js/builder/smm-blocks.js`

**Context injection:** existing closure `editor`, `opts`, `withPreviewMutation`, `markDroppedTree`, `opts.ensureStableInstance`, `opts.markBuilderDirty`; GrapesJS component collections. Types: attached component model and mock `blockData.items`.

**Current state:** initial dropped trees are stamped; Recent Orders hydration resets/adds row descendants after that stamp. New rows lack instance identifiers.

**Action A — Add this exact helper** inside the plugin closure before the dynamic-data switch:

```js
function stampHydratedTree(node) {
  if (!node) return;
  if (typeof opts.ensureStableInstance === "function") {
    opts.ensureStableInstance(node, false);
  }
  if (node.components && typeof node.components === "function") {
    node.components().each(stampHydratedTree);
  }
}
```

Find `case "recent-orders-table":` in the data-injection switch around line 5003, specifically the `blockData.items.forEach` ending immediately before the catch. Insert `stampHydratedTree(model);` after the loop, still inside `withPreviewMutation` and stopped undo tracking. The verified `ensureStableInstance(component, forceNew)` second argument means **force a new ID**, not recursive traversal. Pass `false` to preserve valid existing IDs; the helper above performs recursion. Apply the same post-hydration call to every branch that resets/adds component descendants, including Services Preview. Text-only updates do not need it.

**Action B — Add late-response ownership checks** at the asynchronous block-data request boundary:

```text
capture ownerPage and ownerLoadGeneration when request starts
when response arrives:
  if current page/generation differs: return
  walk model.parent() to editor wrapper
  if wrapper not reached: return
  hydrate inside withPreviewMutation
  stamp new descendants before leaving that mutation scope
```

Expose page/generation getters through existing plugin options in Step 14. Dynamic preview values remain preview-only; do not serialize real order/customer rows as permanent static content. Preserve the runtime renderer's dynamic-block behavior. Hydration must not increment dirty revision or create undo entries.

**Action C — Find** section-ancestor/drop acceptance logic near `markDroppedTree`. Require the destination ancestor to have a `data-bld-key` present in the active page's registered section map and be attached to the current wrapper. An arbitrary nested custom node with `data-bld-type="section"` is not a registered drop slot. Retain all existing base-node locks.

- **Verification:** insert Recent Orders, await mock hydration, validate captured save payload: HTTP 200 and zero missing-ID errors. Repeat with two inserts and trait refresh. Late response after page switch/removal makes no mutation. Hydration adds zero undo entries and keeps dirty revision unchanged after the insertion's original revision.

## Step 9 — File: `assets/js/builder/editor-interactions.js`

**Context injection:** existing exported interaction helpers and module export pattern; no new library. Types: viewport input `{device,landscape,availableWidth,availableHeight,zoom}`, block-tree JSON. Keep browser and test exports in the existing format.

**Action A — Add this pure viewport helper and export it:**

```js
function builderViewportGeometry(input) {
  var phone = input.device === "Mobile";
  var tablet = input.device === "Tablet";
  var width = phone ? 375 : tablet ? 768 : Math.max(1, input.availableWidth);
  var height = phone ? 667 : tablet ? 1024 : Math.max(1, input.availableHeight);
  if ((phone || tablet) && input.landscape) {
    var swap = width; width = height; height = swap;
  }
  var requestedScale = Math.max(0.25, Math.min(2, input.zoom / 100));
  var fitScale = Math.min(1,
    Math.max(1, input.availableWidth) / width,
    Math.max(1, input.availableHeight) / height);
  var scale = Math.min(requestedScale, fitScale);
  return { width: width, height: height, scale: scale,
    displayWidth: width * scale, displayHeight: height * scale };
}
```

Device names must match the editor's existing case-sensitive device IDs; map those once at the caller if the installed IDs differ. Do not change the storefront's breakpoint policy in this repair. A 768px tablet preview reflects the theme's actual CSS at 768px; label that width explicitly so a device name does not promise a different breakpoint.

**Action B — Add a recursive library policy collector** with this exact pseudocode:

```text
collectBlockIds(node, resultSet, isKnown):
  if node is array: recurse each child; return
  if node is not object: return
  read node.type, node.attributes['data-gjs-type'],
       node.attributes['data-bld-block-id']
  add only identifiers for which the caller-supplied isKnown(id) returns true
  recurse node.components if array
  return resultSet
```

The caller supplies `isKnown` using the existing BlockManager catalog (`!!editor.BlockManager.get(id)`), with `section` mapped to `bld-section` before lookup. The caller checks **every collected recognized block ID** against the same page allowlist used by normal drops. Unknown JSON component types still go through existing serializer/server validation; this collector does not grant permission. Use this for saved sections and Makeover insertion. Pass `isKnown` to recursive calls; return the same resultSet. A missing callback throws a TypeError rather than granting permission.

**Action C — Find** `root.ThemeBuilderEditorInteractions = Object.freeze({ ... })`. Retain existing exports and add `builderViewportGeometry: builderViewportGeometry` and `collectBlockIds: collectBlockIds` to that object. The new collector's `resultSet` defaults to a new Set at its public entry point.

- **Verification:** pure tests expect Mobile portrait 375×667, landscape 667×375, Tablet 768×1024 / 1024×768, no rotation. Narrow host scale never exceeds fit. A forbidden deeply nested known SMM block is collected.

## Step 10 — File: `assets/js/builder/section-library.js`

**Context injection:** existing catalog/decorate/filter helpers, block model metadata and page restrictions; no new imports. New metadata: `readyMade:boolean`. Existing visual section previews remain illustrations, not customer data.

**Action A — Find** category decoration and catalog metadata generation. Add `readyMade:true` only to these IDs when present:

```js
var readyMadeIds = new Set([
  "full-dashboard-preset", "template-dashboard-hero", "template-services-grid",
  "template-faq-section", "template-pricing-table", "template-contact-section",
  "template-stats-banner", "template-blog-page"
]);
```

Set other blocks to `readyMade:false`. Preserve categories such as `library-services`; do not restore the obsolete category name to satisfy the wizard.

**Action B — Find** `var updates = { label: entry[1], ... }` inside `decorate`. Add `readyMade: readyMadeIds.has(entry[0])` to that object. Category DOM accessibility belongs to `editor-app.js` and is repaired in Step 38; do not add DOM listener logic to this metadata module.

- **Verification:** wizard queries metadata independent of category labels. Search and page-policy filtering remain combined. Keyboard traversal reaches visible cards only; expand/collapse updates `aria-expanded` immediately.

## Step 11 — File: `assets/js/builder/editor-app.js`

**Context injection:** closure globals `CSRF`, `refreshCsrfToken`, `requestBuilderJson`, fetch/Headers/FormData/URL; new shared `csrfRefreshPromise`. No external imports. Existing response format `{success,code,message,...}`.

**Action — Find** `var isRetryingCsrf = false;` and `function requestBuilderJson(url, options)`. Replace the global flag with a per-request retry counter plus a shared refresh promise. Exact replacement flow:

```text
requestBuilderJson(url, options={}, retryCount=0):
  response = await fetch(url, options)
  if response.status == 401:
    throw Error with code AUTH_EXPIRED
  contentType = lowercase response Content-Type
  if contentType does not include application/json:
    error.code = response.redirected ? AUTH_EXPIRED : RESPONSE_NOT_JSON
    throw error
  payload = await response.json()
  csrfFailure = response.status == 403 AND
    (payload.code == CSRF_INVALID OR payload.message contains 'CSRF')
  if csrfFailure AND retryCount == 0:
    if csrfRefreshPromise is null:
      csrfRefreshPromise = refreshCsrfToken()
        .finally(() => csrfRefreshPromise = null)
    refreshed = await csrfRefreshPromise
    if !refreshed: throw CSRF_INVALID
    retryOptions = clone all original option fields with Object.assign
    retryOptions.headers = new Headers(options.headers || {})
    retryOptions.headers.set('X-CSRF-Token', CSRF)
    if body is FormData:
      clone every original entry into a new FormData
      if original body has '_csrf': clone.set('_csrf', CSRF)
      retryOptions.body = clone
    else if body is a JSON string:
      parse only when Content-Type indicates JSON
      if parsed object has own '_csrf': replace it and stringify
    retryUrl = new URL(url, window.location.href)
    if retryUrl.searchParams.has('_csrf'): set it to CSRF
    return requestBuilderJson(retryUrl.href, retryOptions, 1)
  if !response.ok OR !payload OR payload.success !== true:
    throw existing structured error with payload.code/details/status
  return payload
```

On the retry, another CSRF failure throws immediately. Preserve `AbortSignal`, credentials, cache and redirect options. Do not mutate caller's Headers/FormData. Keep refresh's own fetch outside this helper to avoid self-recursion.

- **Verification:** perpetual CSRF failure makes exactly two original requests and one refresh. Two concurrent failures share one refresh but each gets one retry. FormData file remains present. Aborted page-load signal remains aborted. Non-JSON auth redirect produces one actionable session message.

## Step 12 — File: `assets/js/builder/editor-app.js`

**Context injection:** `loadPageContent`, `setupPageSelector`, `activePage`, `initialPage`, `stateFor`, `loadGeneration`, `buildSavePayload`, registered sections, current preview mode; new `pageSwitchGeneration`. GrapesJS snapshot APIs already used for imports/exports.

**Action A — Find** `function currentPage()`. Replace its body with:

```js
return activePage;
```

The selector is user intent, not proof that a different canvas has finished loading. Update the alias dictionary in `normalizePageSlug` to include `account:'dashboard'`, matching Step 1.

**Action B — Find** selector change handler and `switchToPage`. Replace their control flow with:

```text
on change:
  target = normalize(select.value)
  select.value = activePage immediately
  trigger smm:commit-inspector before reading dirty state
  if target == activePage or publishing/reverting: return
  if unresolved IME composition: show 'Finish typing before changing pages'; return
  if local dirty: offer existing Save / Discard / Cancel
  Save: await successful captured-page save; then switch
  Discard: remember intent but do not clear previous page state yet
  Cancel: no mutation

switchToPage(target):
  requestId = ++pageSwitchGeneration
  oldPage = activePage
  snapshot = current editor components/styles plus state and audience
  set busy loading; disable page selector and mutation actions
  result = await loadPageContent(target, true)
  if requestId != pageSwitchGeneration OR result.stale: return {stale:true}
  commit activePage/select/URL to target only now
  if discard was requested: clear oldPage localDirty only after successful commit
  trigger smm:page-changed(target), reset inspector owner generation
  on failure for current request:
    restore snapshot under hydration/undo guard, not a fresh server fetch
    restore activePage/select/URL/audience and old state
    display destination load error with Retry
  finally only if requestId == pageSwitchGeneration:
    release busy and restore actions
```

Keep `loadPageContent`'s existing fetch abort/generation guard, and require callers to inspect `{stale:true}` before any success side effects. An aborted old request must not hide a newer loader or clear dirty state. Do not call a snapshot-restoring method that saves to server.

**Action C — Find** header audience change handler. Flush inspector first; capture previous audience/snapshot; only commit `_activePreviewMode` after successful rendering. Failed guest/auth change restores both selector and canvas. Preserve saved overrides for both audiences; do not silently clear local overrides while changing the visual branch.

- **Verification:** delayed A→B→C loads finish with C in canvas/URL/selector; old A/B callbacks commit nothing. Failed destination restores unsaved prior content exactly. Failed save leaves the previous page selected. Header guest remains guest after successful load.

## Step 13 — File: `assets/js/builder/editor-app.js`

**Context injection:** existing `updateEmptyState`, canvas document/frame, `installSectionInsertLines`, registered section map, boot error panel ID **`builderErrorPanel`**. New flag `builderReady`; no imports. Empty helpers are canvas chrome, not components.

**Action — Find** `function updateEmptyState()`. Replace its body with this exact flow:

```text
doc = editor.Canvas.getDocument()
if doc/body missing: return; do not schedule a recursive retry here
remove legacy component placeholders once during import/reset only
helper = doc.getElementById('bldEmptyCanvasChrome')
if !builderReady OR visible builderErrorPanel OR no registered section in wrapper:
  if helper: helper.remove()
  return
realCustomRoots = serialized custom roots across registered slots
if realCustomRoots > 0:
  if helper: helper.remove()
  return
if helper exists: return
create one DOM element with id bldEmptyCanvasChrome, data-bld-canvas-chrome=true
textContent = 'This page uses the default layout. Add a section to customize it.'
append to canvas DOM chrome host, never wrapper.append/components.add
buttons are populated from compatible library sections only
button click stops bubbling and calls existing verified insertion function
```

Default functional forms are not an empty page. Do not encourage replacing protected forms. Set `builderReady=true` only after preview, registered sections, overrides and stylesheet setup succeed. On boot failure set false, retain error panel and disable Save/Go live. Loader hidden alone is not readiness.

- **Verification:** invoke empty-state refresh 20 times on a default page: component count, revision, dirty flag and undo count remain unchanged. Failed custom preview shows error, zero ready state and no add buttons/autosave loop.

## Step 14 — File: `assets/js/builder/editor-app.js`

**Context injection:** `stateFor`, `ensureStableInstance`, `buildSavePayload`, serialization tree walkers, SMM plugin options, saved/imported section clone code. Types: serialized schema-7 component, instance ID string.

**Action A — Find** the plugin option `ensureStableInstance: function (component, forceNew)` around line 1115. Retain `forceNew` semantics: `false` preserves valid IDs and `true` creates a new ID for that component only. During clone/duplicate/import-as-new, visit the entire cloned tree and call the helper with `true` for each model. Do not clear IDs when reloading or hydrating the same saved layout. Keep stale `bld-i-bld-*` class removal already present in this helper.

**Action B — Add a serialization preflight** immediately before returning `buildSavePayload`:

```text
seen = Map()
walk every custom component in every before/after slot:
  id = component.attributes['data-bld-instance']
  if type is not bld-section AND id missing/invalid:
    throw existing validation error with component path
  if id matches /^bld-[a-z0-9-]{8,64}$/:
    if seen.has(id): throw INSTANCE_ID_DUPLICATE with first and second paths
    seen.set(id,path)
```

Use the verified regex `/^bld-[a-z0-9-]{8,64}$/` and attribute `data-bld-instance`. Existing validator exempts `bld-section` from a required ID. Preserve that compatibility: require IDs for non-section custom nodes, check uniqueness for every valid ID that is present, and stamp newly created custom sections too. Do not repair/renumber duplicates at publish time; prevent collisions at the clone boundary and report corrupt imported data before save. Keep base-node identity separate from custom instance IDs.

**Action C — Find** SMM plugin initialization options. Add `getCurrentPage: () => activePage` and `getLoadGeneration: () => loadGeneration` for Step 8. Add new page state fields from Section 3, populated from load/status responses. `_serverDraftPages` maps `has_unpublished_changes`, not `draft` row existence.

**Action D — Find** `saveThemeColorSettings(vars)` around line 2580. Replace its JSON body with `JSON.stringify({color_vars: vars, expected_checksum: brandState.draftChecksum})`. Initialize `brandState.draftChecksum` to `null` only when no draft exists; update it from every successful settings-load/save response. A 409 keeps the unsaved candidate and shows conflict recovery; it does not retry with the server's checksum automatically. Use the same expected checksum field when publishing Brand.

- **Verification:** duplicate section IDs differ recursively from the original; saved reload preserves original IDs. Every hydrated custom descendant has a valid ID. Identical persisted draft/live content has zero pending count despite retained draft rows.

## Step 15 — File: `assets/js/builder/friendly-inspector.js`

**Context injection:** existing `applyControl`, `setImageSourceValue`, options.editTarget, image/source actions, GrapesJS model setters; `window.builderUploadImage`. New operation owner `{model,pageGeneration}` from Step 16 owner helper.

**Action — Find** the upload change listener, specifically `.then(function (url) { setImageSourceValue(container, url); ... })` around line 2680. Replace selection-based completion with this exact flow:

```text
before starting upload:
  owner = capture current options.editTarget model and page generation
  action = upload control's image/background action
  mark only this control busy
await builderUploadImage(chosenFile)
on success:
  if owner model is detached OR owner generation != current generation:
    show 'Picture uploaded. Select an element to use it.'; do not mutate another model
    return
  if action is section background: owner.model.addStyle({'background-image': escaped url(...)})
  else: owner.model.addAttributes({src:url}) using existing validated image setter
  increment builder dirty revision once
  if currently displayed editTarget === owner.model:
    refresh this owner's field/message
  otherwise do not query/update the current container's image source field
on failure/finally:
  update busy/message only if captured controls remain attached
```

Reuse the current URL/background sanitizer; never construct CSS from an unescaped uploaded filename. Do not dispatch `change` on a current-selection control to write the captured target. A successful upload itself may be retained in the image library even if the target disappeared.

- **Verification:** delay upload for image A, select image B, resolve upload: A changes and B does not. Switch page/remove A: no model changes. Background upload retains its original section owner. Failed upload leaves existing image unchanged.

## Step 16 — File: `assets/js/builder/friendly-inspector.js`

**Context injection:** existing deferred text timers, `composingControls`, pending controls, last-committed-value cache, `options.editTarget`, render/flush functions; new WeakMap owner metadata. Types: control DOM node, owner GrapesJS model, generation integer.

**Action A — Find** compositionstart/compositionend, deferred commit and `flushPending` handlers. Replace ownership rules with:

```text
On first input/compositionstart, store {model:editTarget,generation} in WeakMap.
Every delayed commit uses that owner, never editor.getSelected().
compositionstart: add control to composingControls; cancel its timer.
compositionend: remove control; synchronously commit its final value to its owner;
                remove owner metadata; notify pending inspector render.
blur: if not composing, commit immediately to owner.
flushPending():
  if any attached composing control: return {ok:false,reason:'composing'}
  commit every other pending control to captured owner
  return {ok:true}
```

If an owner is detached or generation changed, cancel its pending write with a visible message rather than applying it to another model. Do not detach a composing field during selection/tab change: queue the latest render request until compositionend. Removing the entire inspector during a page unload is allowed only after a successful flush. Selection may move on canvas while the composing field finishes its original element.

**Action B — Find** width preset branches. Apply these exact transitions through model style setters:

```js
// Narrow
{ width: "100%", "max-width": "720px", "margin-left": "auto", "margin-right": "auto" }
// Full
{ width: "100%", "max-width": "none", "margin-left": "0", "margin-right": "0" }
// Auto
// Remove width, max-width, margin-left and margin-right from the model style.
```

Use `removeStyle` if supported by the installed component API; otherwise clone style, delete those four keys, and `setStyle`. Do not leave Narrow's maximum width behind.

**Action C — Find** scroll preservation using `.bld-style-modal__body`. Resolve the current docked inspector's scroll container from `container.closest(...)` or the actual right-panel host used in the template. Capture/restore its scrollTop around render. Flush pending controls before changing inspector mode/group; queue group render during composition.

- **Verification:** Japanese/Chinese IME text finishes on A after selecting B, then inspector renders B and Save is not permanently blocked. Narrow→Full and Narrow→Auto remove the cap. Updating a slider near the panel bottom preserves its scroll position.

## Step 17 — File: `assets/js/builder/editor-app.js`

**Context injection:** `handleGlobalKeydown`, canvas undo/redo callbacks, `syncDockedInspector`, inspector commit event; editable targets include inputs, textarea, select and any contenteditable ancestor, including GrapesJS rich text.

**Action A — Find** global undo/redo/duplicate handling. Insert an early native-edit check before canvas shortcuts:

```js
var target = event.target;
var nativeEdit = !!(target && target.closest && target.closest(
  'input,textarea,select,[contenteditable="true"],[contenteditable=""],[role="textbox"]'
));
if (nativeEdit && (event.ctrlKey || event.metaKey) &&
    (event.key.toLowerCase() === "z" || event.key.toLowerCase() === "y" ||
     event.key.toLowerCase() === "d")) {
  return;
}
```

Use `target.isContentEditable` as an additional condition for ancestors whose contenteditable value is inherited. Preserve global Save only after flush; catch its promise and display one error instead of leaving an unhandled rejection. Do not prevent native text undo.

**Action B — Find** canvas Undo/Redo handlers. Flush noncomposing inspector writes first. If composition is active, delay the canvas operation with “Finish typing first.” After canvas undo/redo, clear stale inspector commit cache for the displayed owner and render values from the model when the focus is outside a native editing field. Prevent an old delayed control from writing back the value that undo just removed.

- **Verification:** Ctrl+Z inside inspector text changes native text history without invoking canvas undo. Ctrl+Z with canvas focus undoes insertion once and refreshes inspector. Ctrl+D inside a field does not duplicate canvas content.

## Step 18 — File: `assets/js/builder/editor-app.js`

**Context injection:** viewport helper from Step 9 through existing interaction module export, `updateCanvasScale`, geometry scheduling, frame/host DOM, zoom/orientation state, revert handler. No new packages.

**Action A — Find** `updateCanvasScale`, especially `rotate(90deg)` and `translate` landscape branch. Replace layout calculations with:

```text
geometry = builderViewportGeometry(device,landscape,availableWidth,availableHeight,zoom)
set frame viewport width and height to geometry.width/height CSS px
set corresponding GrapesJS device dimensions so media rendering agrees
set transform-origin to top left
set frame transform to scale(geometry.scale), with no rotate/translate
set frame host display dimensions to geometry.displayWidth/displayHeight
update zoom label from applied scale, not merely requested zoom
```

For floating toolbars convert canvas coordinates with `screenX = frameRect.left + canvasX * scale`, `screenY = frameRect.top + canvasY * scale`. Clamp left/top to visible canvas bounds using `min(max(value,min),max)`. If the right inspector is an overlay, subtract its visible rectangle from available toolbar bounds; do not position a toolbar underneath it. Recalculate after orientation, viewport, zoom, sidebar collapse, inspector open/close and resize.

**Action B — Find** revert handler around line 6888. Return and await `loadPageContent(...)` from both result branches. Keep busy state until the awaited reload resolves or restoration completes. Catch reload failure, restore prior in-memory snapshot and show “Reverted on server; preview reload failed. Retry.” Do not show a clean fresh canvas before it actually loads.

- **Verification:** landscape text remains upright and grid reflows at 667px/1024px. Toolbar stays within visible bounds at 50%, 100%, host resize and open inspector. Revert with delayed reload keeps actions locked; rejected reload produces one handled error.

## Step 19 — File: `assets/js/builder/editor-app.js`

**Context injection:** `executePublishWorkflow`, `publishOtherPage`, `publishBrandDraft`, `publishEverything`, `listPendingPublishItems`, save workflow/status endpoints, checklist updater; new `publishBatchPromise`, `reviewManifest`, `editorBusy`. Types: immutable PublishManifestItem from Section 3.

**Action A — Find** Go live opening handler. Replace pre-save comparison with this exact sequence:

```text
flush inspector; reject unresolved composition
acquire busy 'reviewing'; freeze mutations and page switching
await current page save if dirty (do not publish)
await Brand draft save if localDirty; if no Brand edits, do not create a new draft
refresh pages-status and theme-settings-load
manifest = only has_unpublished_changes items
for each item capture actual saved checksum, page revision and label
Object.freeze every item and manifest
load comparison using those saved checksums/audience
if current revision changes or comparison checksums differ:
  disable Confirm; label 'Changes updated. Refresh preview to continue.'
else enable Confirm
release review busy but preserve manifest; edits invalidate it immediately
```

No pending items: show “Your saved changes are already live,” disable publish. A draft row equal to live does not enter the manifest.

**Action B — Replace** publish workflow ownership using the following explicit batch algorithm:

```text
publishEverything(manifest):
  if publishBatchPromise exists: return it
  if manifest is missing/invalidated: reject REVIEW_REQUIRED
  acquire busy publishing once for the entire batch
  disable all editing, switching, import, restore, Brand save, review Confirm
  summary = {done:[], failed:[]}
  for each frozen item sequentially:
    GET its load/status (settings-load for Brand)
    if draft missing: record DRAFT_MISSING failure; continue
    if draft checksum != item.checksum: record DRAFT_CONFLICT; continue
    POST publish with expected_checksum=item.checksum
    verify response page/theme/checksum match item
    GET status and verify published checksum equals item.checksum
    only after verification: append item to done; clear hasUnpublishedChanges
    clear local dirty only when revision still equals captured revision
    on error: append {item,code,message} to failed; leave its pending state
  if failed empty AND done length > 0: mark checklist Go-live item complete
  render summary with exact successes and failures
  finally:
    await fresh pages/status/Brand pending counts
    release busy once; publishBatchPromise=null; reviewManifest=null
```

Do not call a nested function that releases busy after the current page while other jobs remain. `executePublishWorkflow` becomes a single-page job under this outer owner; remove its own checklist completion and internal finally unlocking when batch-owned. `publishOtherPage` must reject a missing draft, not return true. Preserve backend version allocation/row locks.

Each page publish remains a separate committed transaction. If page 1 succeeds and page 2 fails, report partial success accurately and retry only still-pending items after a new review. Do not claim rollback of pages already published.

**Action C — Find** all `setChecklistItem(5,...)`/equivalent completion calls, including Confirm handler around line 8420. Remove pre-request completion. There must be one completion location after verified successful publication. Counter updates use `hasUnpublishedChanges || dirty`, deduplicated by canonical page slug, plus one Brand item when applicable.

- **Verification:** double-click Confirm produces one batch. Missing draft is failure. Equal checksums produce zero pending items. Inject failure for middle page: exact successes remain live, failed item remains pending, no false “Everything is live” or checklist completion. Settings concurrent conflict is visible and never overwritten.

## Step 20 — File: `assets/js/builder/editor-app.js`

**Context injection:** `fetchCompareData`, `loadGoLiveCompare`, `buildCompareDocument`, snapshot/checksum manifest, selected audience; backend pane `{html,css,assets,body_class}` from Step 5.

**Action A — Find** `buildCompareDocument`. Remove `canvasHeadHtml()` and `canvasBodyClasses()` from comparison construction. Use only each pane's server-provided asset manifest, body class and CSS. Escape asset URLs/classes; reject asset URLs outside the local approved manifest. Embed neutralized CSS as specified in Step 2. Set the comparison iframe `sandbox=""` (no scripts/forms/navigation) and render using `srcdoc`; no `allow-scripts`.

**Action B — Find** `fetchCompareData(page)`. Add explicit `audience` query and captured page/Brand checksums for review verification. Return/await the promise in `loadGoLiveCompare`, so review waits for a successful pane response. Both panes show audience and width labels. Display Brand differences using live Brand on Before and draft Brand on After.

Comparison failure leaves Confirm disabled with Retry. Historical thumbnail/pane failure shows a placeholder with the error, not a blank successful thumbnail. Historical label: “Layout version N · current live brand.”

- **Verification:** change current draft color to red while live is blue: Before stays blue, After red. Unrelated current canvas CSS cannot alter Before. Guest header preview remains guest. A stale compare response cannot replace a newer review pane.

## Step 21 — File: `assets/js/builder/editor-app.js`

**Context injection:** phone preview handler near line 5230, `requestBuilderJson`, `SITE_URL`, `_activePreviewMode`, save/Brand state; snapshot endpoint returns URL/checksums/expiry. No QR library replacement.

**Action — Replace** phone preview flow with:

```text
flush inspector before checking dirty state
capture selected page and audience
if composition unresolved: show finish-typing message; return
await page save if dirty
await Brand draft save if localDirty
POST preview-link with page, audience, expected page/Brand checksums
if checksum conflict: show refresh/save message, do not show stale QR
use only backend-returned URL resolved against SITE_URL
verify URL origin equals SITE_URL origin and path/query matches preview route
if hostname is localhost, 127.0.0.1 or ::1:
  show 'This local address opens on this computer. Use a reachable test address for phone preview.'
  provide Open on this computer; hide Scan-on-phone QR action
otherwise show QR, selected page/audience and expiry time
```

Do not append token to a guessed customer route or enable a preview cookie. Opening the preview displays sample data; it does not sign in as a customer. New snapshot after edits requires a new link; expired link shows regeneration action in the builder.

- **Verification:** Services/guest link displays Services/guest sample content, not root/login. Snapshot remains unchanged after edits. Localhost message prevents a misleading phone QR. No preview token is persisted in localStorage or logged.

## Step 22 — File: `assets/js/builder/editor-app.js`

**Context injection:** `insertMyBlock`, `_pendingInsertion`, current insertion helper, section library metadata, Makeover template population/apply handler, Brand state/setters, onboarding nudges. Recursive collector from Step 9. Types: saved section JSON, compatible template block.

**Action A — Find** `insertMyBlock`. Replace first-section append behavior with:

```text
parse saved JSON without mutating current canvas
collect known block IDs recursively
if any ID forbidden on active page: show incompatible-page message; return
resolve placement from _pendingInsertion/currentInsertionPlacement
require attached registered section and allowed before/after slot
clone tree, clear old instance IDs/classes recursively, stamp new tree
insert at requested slot/index through the same verified normal insertion path
only after success: consume _pendingInsertion and increment dirty revision once
```

Show incompatible saved sections disabled with the reason, rather than letting insertion fail only on server save. Recheck compatibility at click time even if the library was rendered earlier.

**Action B — Find** Makeover template population near `// Ready-made page templates`. Replace category equality `"Page Templates"` with `block.get('readyMade') === true`, excluding hidden/incompatible blocks. Repopulate every modal opening and page-policy change. A keep-content choice remains first; do not use a permanent `data-ready` flag that freezes old-page options.

**Action C — Find** destructive Makeover replacement. Use this exact staging algorithm:

```text
validate selected block exists and is compatible recursively BEFORE removals
snapshot components/styles/Brand candidate and page state
construct a detached clone using the existing component factory
validate registered destination, stable IDs and serializable template structure
if validation fails: stop with old content untouched
under one existing hydration guard:
  remove only custom roots of the targeted registered before/after slots
  do not remove registered wrappers or protected functional base nodes
  insert staged tree at chosen placement
on any insertion error: restore snapshot under hydration guard
after success: mark dirty once; select first editable inserted root
offer one Undo action that restores captured components/styles/Brand state
```

Use the project's existing verified undo grouping if available. Otherwise implement this operation's explicit before/after snapshot undo through the existing action/toast system; do not invent unsupported GrapesJS transaction APIs. Restoration must restore IDs and page identity, not create a new server draft.

**Action D — Find** Makeover palette application and Brand color state. Route palette changes through the same candidate state used by Brand editing. Update candidate vars, `brandState.localDirty`, revision and canvas preview. Saving uses `expected_checksum`; opening Brand must show the new candidate rather than resetting it. Beforeunload includes unsaved Brand candidate. Do not publish Brand automatically from a Makeover.

**Action E — Find** nudges using “empty” solely because there are no custom roots. Replace with “This page uses the default layout.” Show once after `builderReady`, only with compatible actions. Replace unsupported template claims such as “50,000+”/“99.9% uptime” with neutral editable placeholders, unless the administrator explicitly supplied those claims.

- **Verification:** Makeover dropdown has compatible real templates after category decoration. Rejected template leaves all prior content intact. Successful replacement preserves SMM forms and offers one effective Undo. Saved section respects requested before/after position and rejects forbidden nested blocks. Makeover palette survives opening Brand and remains unpublished until Go live.

## Step 23 — File: `tests/theme_builder/preview_contract_test.php`

**Context injection:** existing PHP assertion harness, Twig fixture environment, preview data; require shared renderer from Step 2. No network credentials. Types: page/audience pair and fixture layout.

**Action — Find** the marker assertion using `BLD:CONTENT` for every page and the four header/footer skips. Replace with `themeBuilderPreviewMarkers($page)` and render all four pairs: header/auth, header/guest, footer/auth, footer/guest. These cases must assert, not skip.

Add behavior assertions:

```text
assert marker occurrence is 1 for every pair
assert fragment nonempty and registered wrapper exists
assert auth header contains auth navigation fixture
assert guest header contains login/signup fixture and no auth-only menu
apply header/footer node override fixtures; assert changed text appears
custom fixture page -> custom.twig -> page-main exists and fixture title appears
missing marker fixture -> exception PREVIEW_MARKER_MISSING
```

Normalize fixture scalar values before Twig to eliminate null-related deprecations; do not globally suppress PHP warnings. Do not make assertions by searching controller source.

- **Verification:** `php tests/theme_builder/preview_contract_test.php` passes with zero header/footer skips and no null deprecation output from fixture data.

## Step 24 — File: `tests/theme_builder/builder-endpoints.integration.spec.js` (new)

**Context injection:** import `{test,expect}` from `@playwright/test`; isolated fixture application configured by environment; authenticated storage state provided outside source. Fixture API/database seeding helper from Step 35. No embedded username/password/token.

**Action — Add actual HTTP behavior cases**, not regex/source contracts:

```text
1. Iterate registry from boot data. GET preview for every slug; assert success,
   nonempty fragment and every expected registered data-bld-key.
2. GET header/footer both audiences, custom fixture alpha/beta.
3. Seed identical draft/live checksums. GET pages-status/load/status/settings;
   all have has_unpublished_changes=false.
4. Seed differing draft/live; pending true and exact checksums returned.
5. POST stale page save and stale Brand save; expect 409 and unchanged DB row.
6. GET every mutation endpoint; expect 405 and no row/asset changes.
7. Publish one fixture draft with expected checksum; verify real status endpoint
   and actual persisted published/history rows, not a copied SQL algorithm.
8. Race two authenticated contexts with the same Brand expected checksum:
   one save wins and one gets 409.
9. Force a nested block-template render failure through the fixture Twig loader;
   publish returns failure and published checksum/history count are unchanged.
```

Do not run these write cases unless `THEME_BUILDER_MUTATION_TESTS=1` and the fixture helper verifies the dedicated database name. Each case resets its own fixture and cleans only owned test rows.

- **Verification:** all 28 built-ins and both fixture custom pages pass preview checks. Alias account is absent from registry but its request resolves dashboard. Integration result includes tested endpoint statuses and persisted checksum assertions.

## Step 25 — File: `tests/theme_builder/builder-dynamic-blocks.spec.js` (new)

**Context injection:** import `{test,expect}` from `@playwright/test`; browser access to existing `window.editor`; read-only request profile, validator endpoint; existing block restrictions. No DB mutation required.

**Action — Add this test flow:**

```text
boot dashboard and assert builderReady + account-dashboard section
mock block-data GET with two recent orders and delayed response
insert Recent Orders through visible library click
wait for hydrated tbody rows
intercept save POST and capture JSON; fulfill without writing
POST captured layout to actual validator; assert 200/success and errors.length==0
verify all custom descendants have unique valid instance IDs
repeat after max_items trait refresh and two copies
remove owner/switch page before late response; assert no stale mutation
repeat descendant-creating Services Preview hydration
```

Record revision/undo count around hydration separately from the user insertion. Assert insertion increments once; hydration increments zero.

- **Verification:** the audit's reproduced 422 becomes a passing 200 validator result, with uniqueness and no preview-only dirty changes.

## Step 26 — File: `tests/theme_builder/builder_requests_test.js` (new)

**Context injection:** use existing Node unit-test module style; import `node:assert/strict`, `node:fs`, `node:vm`, and installed `espree`; mocked fetch, Headers, FormData, AbortController. Read canonical editor source without executing a full editor boot.

Extract the real function for behavioral execution with this explicit test setup: parse editor source using `espree.parse(source,{ecmaVersion:'latest',range:true})`; find the IIFE's FunctionExpression body; locate its FunctionDeclaration whose `id.name==='requestBuilderJson'`; slice `source.slice(node.range[0],node.range[1])`. Evaluate only that function in a VM context containing mocked fetch, refreshCsrfToken, CSRF, `csrfRefreshPromise:null`, Headers, FormData, URL, window.location.href, Error, Promise and JSON. This executes the real function body; do not replace it with a copied algorithm or require source strings to contain particular conditionals.

**Action — Add behavior tests** for bounded CSRF retry, concurrent shared refresh, persistent 403, malformed/non-JSON auth response, network rejection, query token replacement, caller immutability, FormData file preservation and aborted signals. Exact bounded assertion:

```text
mock fetch(original) -> 403 CSRF_INVALID both attempts
mock refresh -> succeeds with new token
await assert.rejects(requestBuilderJson(original), error.code==CSRF_INVALID)
assert original call count == 2
assert refresh call count == 1
```

Do not satisfy these tests by checking that source contains `retryCount`.

- **Verification:** `node tests/theme_builder/builder_requests_test.js` passes, including two concurrent requests sharing one refresh while retaining their own retry bounds.

## Step 27 — File: `tests/theme_builder/builder-state-races.spec.js` (new)

**Context injection:** import `{test,expect}` from `@playwright/test`; read-only network interception; existing editor/state test seam and visible controls. No real publishing/upload writes.

**Action — Add behavior cases:**

```text
Page load race: delay first target response; complete later target first;
  assert active page, selector, URL and registered section agree.
Page failure: edit A, discard intent toward B, fail B preview;
  assert A's unsaved text/styles/IDs/revision restored.
Boot failure: return empty custom preview; assert builderErrorPanel visible,
  no ready state, no Save/Go-live, no component-add loop after 2 seconds.
Empty state: refresh 20 times; assert components/revision/undo unchanged.
Upload owner: mock upload promise; select A then B; resolve;
  assert A only changes. Removed/page-switched owner receives no mutation.
IME: dispatch compositionstart/input on A; select B; compositionend;
  assert A owns final text, B inspector eventually appears, flush returns ok.
Native undo: type in inspector; Ctrl+Z; assert canvas undo callback count 0.
Canvas undo: focus canvas; Ctrl+Z; assert model and inspector synchronized.
Revert reload: mock response and delayed load; assert busy until finished.
```

IME browser automation cannot prove every OS input method. Include a manual Chinese/Japanese IME case in Step 39 in addition to synthetic composition-event coverage.

- **Verification:** no unhandled promise errors and no stale callbacks changing a newer page. Failure restoration preserves local unsaved content and checksum expectations.

## Step 28 — File: `tests/theme_builder/builder-publish-review.spec.js` (new)

**Context injection:** import `{test,expect}` from `@playwright/test`; mocked publish/status routes for race/error UX, plus isolated integration fixture for one real path. Manifest/checksum fields from Steps 5/19.

**Action — Add explicit scenario table:**

| Trigger | Required assertion |
| --- | --- |
| Current text edit then Go live | Save finishes before compare; compared checksum equals manifest checksum |
| Edit after review opens | Confirm disabled until preview refreshed |
| Draft/live equal | No pending item and no publish request |
| Double-click Confirm | Exactly one request per manifest item |
| Other page draft disappears | Failure DRAFT_MISSING, no success badge |
| Other admin changes draft after review | 409/conflict, no silent replacement/publish |
| Middle item fails | Earlier success retained; failed item pending; exact partial summary |
| Brand candidate unsaved | Saved with expected checksum before review; Before/After colors differ |
| Whole batch succeeds | Status verified for each item, pending zero, checklist complete |
| Render compare fails | Confirm disabled, Retry visible |

Assert mutation controls remain disabled for the complete batch, including the time between jobs and final status refresh. Verify header/footer audience and overrides in rendered panes. Do not treat a mocked successful response as proof of a real DB transaction; the real path uses Step 24/35 fixtures.

- **Verification:** no false success or checklist completion in any failure scenario. One real fixture publish persists the reviewed checksum and next history version.

## Step 29 — File: `tests/theme_builder/preview_snapshot_test.php` (new)

**Context injection:** PHP assertion harness, isolated PDO fixture DSN, snapshot library/shared renderer; strict mutation-test guard. No real customer records.

**Action — Add database and HTTP checks** for token hash storage, malformed/expired/legacy rejection, immutable HTML, page/audience binding, cap, missing table, and transaction rollback. Add an endpoint-level snapshot check on the fixture app:

```text
create Services/guest snapshot from fixture draft
GET URL without customer cookies -> 200 selected sample content
HEAD -> same headers, empty body
POST URL -> 405 and order/payment/ticket row counts unchanged
inspect CSP: script-src/form-action/connect-src all 'none'
HTML contains no enabled form controls, scripts, href navigation or event attrs
draft change after creation -> GET content byte-identical
preview cookie on a normal public route -> published version only
```

No test may submit an actual payment/order in the user's app. Controller bypass can be proven with fixture controller counters and DB before/after counts.

- **Verification:** tests fail if a snapshot reaches normal client controller dispatch or if token validity alone activates current drafts.

## Step 30 — File: `tests/theme_builder/builder-library-viewport.spec.js` (new)

**Context injection:** import `{test,expect}` from `@playwright/test`; viewport helper, page catalog, read-only save interception; actual editor component models.

**Action — Add cases** for readyMade template visibility after decoration; saved-section before/after insertion; recursive forbidden block rejection; failed Makeover preserving prior layout; successful Makeover plus Undo; Brand candidate persistence; category/search keyboard navigation; upright landscape reflow; toolbar clamping at 50%/100% and inspector overlay widths 900/1280/1440.

For landscape assert both iframe CSS dimensions and actual `contentWindow.innerWidth/innerHeight` match expected logical geometry before scale. `getBoundingClientRect` alone cannot prove reflow. Assert the applied transform contains no `rotate`.

- **Verification:** templates are usable on allowed pages and protected functional base nodes survive every replacement/Undo. No toolbar or insert action is hidden behind the inspector.

## Step 31 — File: `assets/css/admin/builder.css`

**Context injection:** existing dark-theme CSS variables, left library, right inspector, canvas host and modal classes. No new CSS framework. New chrome ID `#bldEmptyCanvasChrome`; visible focus style and disabled-state selectors.

**Action A — Find** right-panel responsive overlay rules at widths ≤1280. Preserve explicit close/open actions and use one owner for panel visibility. Add scroll containment to the actual inspector scroll host: `min-height:0; overflow-y:auto; overscroll-behavior:contain;`. Set inspector width `min(320px, calc(100vw - 72px))` in overlay mode. Do not allow the hidden panel to intercept pointer events.

**Action B — Append scoped rules** using existing card/action class names from this file (do not invent unrelated global button selectors):

```css
#bldEmptyCanvasChrome {
  pointer-events: auto;
  padding: 16px;
  border: 1px dashed var(--bld-border, #475569);
  border-radius: 10px;
  background: var(--bld-panel, #151b27);
  color: var(--bld-text, #e2e8f0);
}
[data-bld-canvas-chrome] button:focus-visible,
.bld-library-item .gjs-block:focus-visible {
  outline: 2px solid #f5b942;
  outline-offset: 3px;
}
```

Also target `.bld-library-item [data-preview-block]:focus-visible` with the same outline. The verified library card class is `.gjs-block`, wrapped by `.bld-library-item`. Minimum interactive target 36×36px; button label font at least 12px; category titles at least 13px. Avoid tiny developer metadata in the normal user flow.

**Action C — Find** landscape frame rules. Remove CSS rotation that duplicates Step 18 JS transform. Render helpers/insert lines as chrome without altering saved markup. Ensure blocked/hidden cards do not retain active pointer/keyboard behavior.

- **Verification:** 900/1280/1440px screenshots show usable library, closeable inspector and visible canvas controls. Focus outline is visible against dark cards. No CSS rotation remains on preview iframe.

## Step 32 — File: `core/temp/admin/appearance/themes-builder.php`

**Context injection:** existing PHP boot JSON, UI modal IDs, Help assets and local video existence checks. No new imports. Types: feature flags for snapshot storage availability; modal focusable elements; hidden panels.

**Action A — Find** welcome copy promising that nothing can change live until Go live. Replace with:

```text
Page layouts and brand colors stay in drafts until you choose Go live.
Logo and favicon changes may apply immediately; review their confirmation before saving.
```

If implementation later changes logo/favicon to drafts, update this copy only after an integration test proves it. This plan does not redesign that persistence model.

**Action B — Find** missing Help video fallback that lists filenames/mirroring instructions. Render a video card only if the asset exists; otherwise show the existing text tutorial. Do not expose developer paths to an administrator seeking guidance. Help should explain: choose a section, click to add, edit selected item, save draft, review, Go live; include “sample data” preview explanation.

**Action C — Add** explicit snapshot-storage availability boot flag. Disable only phone preview with a readable explanation when unavailable. Add page/audience/width labels to comparison and phone modals. Ensure failed boot displays `builderErrorPanel` and Retry, while Save/Go live remain disabled.

For each modal set `role="dialog"`, `aria-modal="true"`, a title ID via `aria-labelledby`, and accessible close label. Hidden third buttons remain hidden and are excluded by the JS trap in the next step. Inert snapshots/compare iframes need no script/form sandbox permissions.

- **Verification:** onboarding claims match actual persistence. Missing video assets show text guidance without filenames. Keyboard/screen-reader labels identify the active dialog and comparison audience.

## Step 33 — File: `core/lib/theme_builder_validator.php`

**Context injection:** existing recursive validator state passed by reference; component path, allowed types, instance ID regex and attribute variable names. New state field `seen_instances:array<string,string>`. No additional dependencies.

**Action A — Find** state initialization in `themeBuilderValidateLayout`. Add `'seen_instances' => []`. Find `INSTANCE_ID_INVALID` branch. Immediately after the valid-ID branch, add this exact check using the existing instance/path variables:

```php
if (preg_match('/^bld-[a-z0-9-]{8,64}$/', $instance) && isset($state['seen_instances'][$instance])) {
    $state['errors'][] = [
        'code' => 'INSTANCE_ID_DUPLICATE',
        'path' => $componentPath,
        'message' => 'Instance ID is already used at ' . $state['seen_instances'][$instance] . '.',
    ];
} elseif (preg_match('/^bld-[a-z0-9-]{8,64}$/', $instance)) {
    $state['seen_instances'][$instance] = $componentPath;
}
```

Apply only when the ID passed existing syntax validation. Use one seen map across all before/after slots and nested children, not a new map per section. Preserve base-node identifiers and existing component-count/depth/style limits.

**Action B — Find** custom component attribute validation. Reject custom serialized roots/descendants claiming `data-bld-key` as a registered wrapper. Registered sections are envelope keys, not arbitrary custom components. Keep valid custom section blocks allowed by type; only forged registry-boundary attributes are rejected. Return `REGISTERED_SECTION_ATTRIBUTE_FORBIDDEN` with the component path.

- **Verification:** same ID in two slots/nested descendants fails; distinct IDs pass. Existing valid layouts remain valid. A nested custom section cannot impersonate the protected registered wrapper.

## Step 34 — File: `tests/theme_builder/validator_test.php`

**Context injection:** existing PHP layout fixture/assertion helpers, schema 7 and validator. No DB or browser.

**Action — Add fixture tests** by cloning the existing passing custom component fixture:

```text
duplicate its instance ID into another section slot -> INSTANCE_ID_DUPLICATE
duplicate into its nested child -> INSTANCE_ID_DUPLICATE
replace all IDs with unique valid IDs -> pass
add forged data-bld-key to custom component -> REGISTERED_SECTION_ATTRIBUTE_FORBIDDEN
existing base-node override ID repeated in its own allowed representation ->
  retain existing base-override semantics; do not treat it as custom instance
```

Keep the existing `INSTANCE_ID_INVALID` test; do not replace it with uniqueness-only validation.

- **Verification:** PHP validator suite passes with new cross-slot/nested identity checks and no weakening of existing validation.

## Step 35 — File: `tests/theme_builder/fixture_database.php` (new)

**Context injection:** PHP `PDO`, environment variables, existing test migration SQL and app fixture config. New helper invoked only by integration tests. No production credential default.

**Action — Add this exact safety gate and fixture lifecycle:**

```text
dsn = getenv('THEME_BUILDER_TEST_DSN')
if dsn empty: print explicit SKIP locally; exit code 0
if CI/release-required mode AND dsn empty: print failure; exit code 1
if getenv('THEME_BUILDER_MUTATION_TESTS') != '1': refuse mutation fixtures
connect with dedicated test username/password from environment
read SELECT DATABASE()
if name does not end in '_builder_test': refuse with nonzero exit
verify fixture app reports the same database name through test-only setup
seed only dedicated fixture theme/page/settings/history and mock SMM rows
create custom pages alpha/beta with distinct titles/content
record fixture-owned row IDs and asset directory
cleanup deletes only recorded rows/assets, never TRUNCATE shared tables
```

Fixture app/test seam must be enabled only in its dedicated local test configuration. Do not add a production-accessible database reset endpoint. For HTTP setup, use an out-of-band CLI fixture command rather than an admin route.

- **Verification:** helper refuses the current app database and absent mutation flag. Release-required mode fails on skip. Fixture lifecycle does not modify rows/assets outside its manifest.

## Step 36 — File: `tests/theme_builder/playwright.config.js`

**Context injection:** existing `defineConfig`, storage-state/baseURL environment variables; no library changes. New specs from Steps 24–30.

**Action — Find** `testMatch: /builder-(editor|redesign|usability)\.spec\.js/`. Replace with:

```js
testMatch: /builder-[a-z-]+\.spec\.js/,
```

Retain `workers:1` until fixture cases use isolated databases per worker. Base URL for this audit was 8005; tests must read `THEME_BUILDER_BASE_URL`, not assume the default 8080 proves the current app. Fixture mutation tests verify their dedicated app/DB before writes. Storage state is supplied from a private ignored file, not checked into the repository.

Do not start the repository's service script during testing if it kills running services/starts cron. Start only the dedicated fixture app; disable transaction cron workers there.

- **Verification:** `playwright --list` includes all newly added behavior specs. Read-only profile blocks mutation routes. Fixture profile refuses to run against the current user's app DB.

## Step 37 — File: `package.json`

**Context injection:** existing npm scripts and installed eslint/Playwright. No new dependency or global `type:module` switch; existing mixed CommonJS/module tests keep their current format.

**Action — Append** `&& node tests/theme_builder/builder_requests_test.js` to `test:builder:js`. Append snapshot test to `test:builder:php` only when its non-DB portion runs without fixtures; put DB assertions under a separate script. Add:

```json
"test:builder:integration": "playwright test -c tests/theme_builder/playwright.config.js --grep @integration",
"test:builder:release": "node tests/theme_builder/run_release_checks.cjs"
```

Tag isolated HTTP mutation tests `@integration`. Read-only E2E still runs without mutation flag and reports integration tests as skipped; **release mode must set the required-fixture flag and fail if any required integration group skipped**. Add that assertion to the fixture helper/release runner rather than trusting an exit-0 skip.

If npm/Playwright installation is missing files, restore project dependencies using the lockfile before claiming tests passed. Do not edit implementation to accommodate a broken test runtime.

- **Verification:** JSON parses; lint/unit/PHP tests run; test listing includes behavior cases; release-required missing fixtures causes nonzero exit, not a false pass.

## Step 37.1 — File: `tests/theme_builder/run_release_checks.cjs` (new)

**Context injection:** CommonJS Node `node:child_process` spawnSync; repository root working directory; dedicated fixture variables from Step 35. No dependencies. Commands are fixed literals, not user-provided shell strings.

**Action — Add this exact runner:**

```js
const { spawnSync } = require('node:child_process');
for (const name of ['THEME_BUILDER_TEST_DSN', 'THEME_BUILDER_BASE_URL']) {
  if (!process.env[name]) {
    console.error(`Required fixture setting missing: ${name}`);
    process.exit(1);
  }
}
if (process.env.THEME_BUILDER_MUTATION_TESTS !== '1') {
  console.error('Release checks require the dedicated mutation fixture.');
  process.exit(1);
}
const env = { ...process.env, THEME_BUILDER_RELEASE_REQUIRED: '1' };
const fixture = spawnSync('php', ['tests/theme_builder/fixture_database.php', '--verify'],
  { env, stdio: 'inherit' });
if (fixture.error || fixture.status !== 0) process.exit(1);
for (const script of ['test:builder:js', 'test:builder:php',
  'test:builder:db', 'test:builder:e2e']) {
  const result = spawnSync('npm', ['run', script], {
    env, stdio: 'inherit', shell: process.platform === 'win32'
  });
  if (result.error || result.status !== 0) process.exit(1);
}
```

`fixture_database.php --verify` validates the dedicated DB/app and exits without reseeding/deleting rows. Required integration tests must fail, not skip, with `THEME_BUILDER_RELEASE_REQUIRED=1`. Existing DB suites need the same required-fixture guard if they use another environment variable; explicitly map the new test DSN to their existing test-connection input in the fixture environment.

- **Verification:** missing DSN/base URL/mutation flag or fixture verification failure returns nonzero before running write tests. Valid fixture executes all suites sequentially.

## Step 37.2 — File: `tests/theme_builder/editor_interactions_test.js`

**Context injection:** existing VM/global module loading and Node assertion style; `window.ThemeBuilderEditorInteractions` exports from Step 9. No browser or DB.

**Action — Append tests** for exact geometry dimensions 375×667, 667×375, 768×1024, 1024×768. Test host width 250/height 400 and requested 100%: scale equals `min(1,250/375,400/667)` within `1e-9`. Test requested 50% fits unchanged when host permits it. Test recursive block-ID collection from an array, a known nested component and unknown generic children; only known catalog IDs enter the resulting set.

- **Verification:** existing interaction suite plus new geometry/policy behavior assertions passes through `test:builder:js`.

## Step 38 — File: `assets/js/builder/editor-app.js`

**Context injection:** existing `trapModalTab`, modal open/close helpers, DOM focus APIs; new `modalStack:HTMLElement[]`, remembered opener WeakMap. No dependency.

**Action A — Find** `trapModalTab` and modal focus selection. Replace with this exact policy:

```text
on modal open: remove duplicate entry, push modal to stack, capture opener
on modal close: remove modal from stack; restore attached visible opener
active modal = last stack entry that remains attached and visible
focusables = query a[href],button,input,textarea,select,[tabindex]
filter out disabled, hidden, tabindex<0, inside [inert], aria-hidden ancestors,
  and nodes with getClientRects().length==0
if none: focus modal with tabindex=-1
on Tab outside active modal or at final item: preventDefault, focus first
on Shift+Tab outside active modal or at first item: preventDefault, focus last
on Escape: close top modal unless an existing noninterruptible operation forbids it
```

Do not choose the last modal in document order. Opening a nested image/confirmation modal traps its own controls until closed. Remove hidden third action from focus candidate list. Avoid focusing detached controls after inspector rerender.

**Action B — Find** category DOM enhancement around line 4825 and library filter category updates around line 4284. Subscribe once per category model to `change:open` with the existing GrapesJS/Backbone `category.on('change:open', callback)` pattern. In the callback set title `aria-expanded` from `category.get('open')`; set the category's `.gjs-blocks-c` contents `inert = !open`; set each `.gjs-block` tabindex to `open && card.style.display !== 'none' ? '0' : '-1'`. Run that callback after filtering too. If the installed GrapesJS category content class differs, use the verified element containing that category's `.gjs-block` cards, not the entire left sidebar. Keep click and Enter/Space insertion single-fire; prevent duplicate synthetic/native activation. Do not place these DOM changes in `section-library.js`.

- **Verification:** Tab/Shift+Tab never reach hidden buttons or background. Nested modal restores parent focus; closing parent restores toolbar opener. Busy publish dialog communicates its locked state and does not accidentally cancel an in-flight publish.

## Step 39 — File: `tests/theme_builder/PERFECT_BUILDER_ACCEPTANCE.md` (new)

**Context injection:** documentation only. Inputs: all previous test results, isolated fixture app, expected registry/section keys, mutation profile. No secrets in recorded evidence.

**Action — Create a results table** with columns `page`, `audience`, `boot/keys`, `library policy`, `edit/undo`, `save/reload`, `compare`, `publish/revert`, `status`, `result/evidence`. Include all built-ins:

```text
dashboard, neworder, massorder, login, signup, services, orders, tickets,
blog, blogpost, terms, faq, addfunds, affiliates, api, subscriptions,
child-panels, kupon, dripfeeds, refill, resetpassword, transferfunds,
verify, viewticket, header, footer, 404, completed-orders
```

Add custom alpha/beta and actual supported custom-page inventory. Run header/footer both auth and guest; pages with audience-dependent views such as Services/Blog must also cover both supported branches. Do not force guest access to customer-only transaction pages: those preview with mock auth data and preserve normal storefront access rules.

For every page use the exact test flow:

```text
boot -> assert builderReady and expected registered keys
verify default functional base controls remain locked where required
insert one compatible section at before and after positions
edit text/style -> native field undo -> canvas undo/redo
save fixture draft -> reload -> serialized IDs/content/style equal saved snapshot
review -> assert reviewed checksum -> publish -> verify live checksum/history
make another draft edit -> revert -> verify previous published state restored
```

Add feature rows for library search/categories, drag/click insertion, duplicate/delete, saved sections, import/export invalid/valid layout, image upload ownership/error, inspector spacing/width/visibility/link/alt, rich text, IME, Brand conflict, logo/favicon immediate-change confirmation, keyboard shortcuts, responsive landscape/zoom, modals, history restore/preview, compare failure, phone expiry/read-only, dirty navigation, auth/CSRF expiry, network loss/save retry and concurrent admin conflict.

Manual UX checks: run on 900px, 1280px and 1440px desktop windows; keyboard-only navigation; Chinese/Japanese OS IME; 200% browser zoom; real reachable phone address on fixture deployment. Include screenshot evidence of the builder after dismissing first-run welcome, not only the welcome overlay. Label exact viewport widths; judge text reflow rather than a rotated screenshot.

**Required release gate:** every P1 finding has a behavior regression test; required DB/HTTP integration groups have zero skips; all expected pages/keys are enumerated; canonical/public hashes match; no unhandled page errors; no real transaction request from any preview; no credential/token leakage; functional SMM suites for neworder, orders, services, tickets, addfunds and auth still pass. Record actual command/status evidence. “Not tested” is not “passed.”

- **Verification:** acceptance document lists actual results and residual limitations. Do not declare the builder perfect/smooth for all features unless every required row passed on the repaired implementation.

## Step 40 — File: `public/assets/js/builder/editor-app.js`

**Context injection:** generated/deployment mirror of canonical `assets/js/builder/editor-app.js`; no independent logic or imports.

**Action — Replace** the entire mirror byte-for-byte with the canonical file after Steps 11–22/38 pass their checks. Use a literal-path file copy. Do not independently search/replace the mirror.

- **Verification:** SHA-256 equals canonical source; browser network response for the served editor-app contains the repaired logic after cache reload.

## Step 41 — File: `public/assets/js/builder/editor-interactions.js`

**Context injection:** mirror of `assets/js/builder/editor-interactions.js`; module export contract unchanged.

**Action — Replace** byte-for-byte with the canonical Step 9 file.

- **Verification:** SHA-256 equals source; browser can access the exported geometry/policy helpers through the existing module pattern.

## Step 42 — File: `public/assets/js/builder/friendly-inspector.js`

**Context injection:** mirror of canonical inspector; no independent changes.

**Action — Replace** byte-for-byte with the canonical Steps 15–16 file.

- **Verification:** SHA-256 equals source; delayed-upload and IME behavior checks run against served assets, not stale cache.

## Step 43 — File: `public/assets/js/builder/smm-blocks.js`

**Context injection:** mirror of canonical SMM block plugin; stable-instance and registered-slot contracts.

**Action — Replace** byte-for-byte with canonical Step 8.

- **Verification:** SHA-256 equals source; served Recent Orders hydration passes actual validator.

## Step 44 — File: `public/assets/js/builder/section-library.js`

**Context injection:** mirror of canonical library; metadata `readyMade`, category and accessibility behavior.

**Action — Replace** byte-for-byte with canonical Step 10.

- **Verification:** SHA-256 equals source; served Makeover list has real compatible templates.

## Step 45 — File: `public/assets/css/admin/builder.css`

**Context injection:** deployment mirror of `assets/css/admin/builder.css`; no independent CSS rules.

**Action — Replace** byte-for-byte with canonical Step 31. Then execute the acceptance commands in the dedicated fixture environment and fill Step 39's result artifact.

- **Verification:** SHA-256 equals source; served screenshots and focus/overlay checks pass. Final report states repaired findings, actual checks completed, skipped/unavailable coverage, and any remaining issues. Do not publish the user's theme as part of this implementation plan execution unless they separately request that release.

## Recommended product improvements after the repair gate

These are intentionally separate backlog items, not prerequisites for fixing the audited bugs. Each must receive its own file-specific plan before implementation:

| Improvement | User-visible behavior | Acceptance target |
| --- | --- | --- |
| Section placement preview | Hover/click a library card to see the registered insertion position before adding | Preview never mutates component tree; click inserts at the shown slot |
| Contextual Help | Explain the selected SMM block with one sentence and sample-data label | No implementation filenames; no unsupported marketing claims |
| Publish recovery summary | Keep a readable list of successful/failed pages with Retry failed changes | Retry creates a fresh checksum review; no replay of completed pages |
| Draft media/settings model | Offer the same draft/review/publish behavior for logo/favicon as colors/layout | Requires backend asset/version design and migration; current immediate behavior stays clearly labeled |
| Library content packs | Additional real visual sections for pricing, trust, FAQ, announcements and support | Every pack has page restrictions, stable IDs, mobile layout and valid server payload |
| Shared section reuse | Opt-in linked reusable header/footer/section instances | Requires explicit linked-vs-copy semantics, ownership and conflict tests |
| Accessibility review hints | Inline contrast/alt/link hints with plain language | Hints do not block unrelated edits or overwrite user content |
| Performance measurements | Record page boot and library-filter timings on the fixture dataset | Define measured budgets after baseline; avoid claiming unmeasured speed gains |

Deliver the repaired implementation with the completed acceptance document. The original audit established several failures and coverage gaps; only the repaired, tested result can establish feature readiness.
