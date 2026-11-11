# Perfect Theme Builder — Re-check Audit and Implementation Plan (for the "Mini" model)

Audit date: 9 November 2026. Project root (all paths relative to it): `C:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`
Scope: `/admin/appearance/themes/Perfect/builder` — controller `core/module/admin/appearance_builder.php`, libs `core/lib/theme_builder_*.php`, `core/lib/layout_renderer.php`, template `core/temp/admin/appearance/themes-builder.php`, JS `assets/js/builder/*.js`, storefront wiring in `index.php`.

---

## 0. Audit method and honest limits

| Check | Result |
| --- | --- |
| `npm run test:builder:js` (lint + 25 contract/unit scripts) | PASS (exit 0) |
| PHP suites validator/migrator/renderer/template/endpoint/block/html_sanitizer/preview_contract/preview_link_contract | PASS **only under PHP 8.3** (WinGet PHP). Under XAMPP PHP 8.0.30, `preview_contract_test.php` dies in `vendor/composer/platform_check.php` |
| `node build_builder_assets.cjs --check` | "Builder deployment assets are current" |
| `assets/` vs `public/assets/` builder JS/CSS | byte-identical (no DIFF) |
| Browser run of the live builder | **NOT performed.** The only server with the app on the documented port (8005, XAMPP PHP 8.0.30) returns HTTP 500 (Finding F01), and driving the admin login requires credentials that must not be entered by the assistant. All findings below come from reading source plus the passing static suites. Items marked **(static)** have not been reproduced in a browser. |
| `test:builder:db`, Playwright | Not run (need isolated fixture DB + admin credentials) |

Items from earlier plans (`PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md`) that were re-read and found **already implemented**: custom-page lookup by own slug in `/preview` (F02), pending state by checksum comparison (`pages-status`, `theme-settings-load`), bounded CSRF retry, page-load generation guards, frozen publish manifest with verification, sample-data compare errors, POST-only mutation actions, control-character-safe href check. Do not redo them.

---

## 1. Findings

Priority: P1 = blocks use/testing, P2 = real user-visible defect, P3 = correctness/robustness/perf, P4 = polish.

| ID | Pri | Finding (evidence) | Fix step |
| --- | --- | --- | --- |
| F01 | P1 | **Runtime PHP mismatch.** `composer.json` requires `php >=8.2`; `vendor/composer/platform_check.php` enforces it. The server on `127.0.0.1:8005` and `cron_manager.php` run `C:\xampp\php\php.exe` = 8.0.30 → every request is a fatal `RuntimeException` (HTTP 500), `logs/cron_manager.log` contains the failure. `QUICK_START.md` still says "PHP 8.0.30"; `PRODUCTION_DEPLOYMENT.md` says 8.2+. `npm run test:builder:php` fails midway on 8.0. | 6 |
| F02 | P2 | **Conflict errors are not recognised as conflicts.** `handleBuilderRequestError` (editor-app.js) tests `error.code === "CHECKSUM_MISMATCH"` (never emitted) or "checksum" in the message. The server emits `DRAFT_CHANGED` ("The saved draft changed before save. Reload and retry."), `DRAFT_CONFLICT`, `DRAFT_CHECKSUM_MISMATCH`, `PREVIEW_CHANGED` (HTTP 409). For the most common one (`DRAFT_CHANGED`) the user gets no "Reload latest" button. | 3 |
| F03 | P2 | **Brand colour save gets stuck after a 409.** `saveThemeColorSettings` keeps the stale `brandState.draftChecksum`; the Save handler's `.catch` shows a generic message and discards `error.code`. Every retry conflicts again until a full page reload. | 3 |
| F04 | P2 | **`beforeunload` guard only checks the active page** (`activeState().dirty`) and ignores `brandState.localDirty`. Additionally `saveDraft` success clears `dirty` only when `activePage === snapshot.page`, so a save that completes after the user switched pages leaves the old page permanently "dirty" (wrong counter, would give false unload prompts once F04 is widened). | 3 |
| F05 | P2 | **Switching pages silently discards an unsaved Brand candidate** (e.g. Makeover palette): `switchToPage` always calls `window.cancelColorPreview()`, which sets `brandState.localDirty = false`. | 3 |
| F06 | P2 | **"Preview in a new tab" shows the last saved draft, not what is on the canvas.** Handler `tbPreviewTab` calls `fetchCompareData(page)` without saving (the phone preview does save first). It also passes `data.css` (which the server never returns) as the `fallbackBodyClass` argument of `buildCompareDocument`, and opens the tab without clearing `window.opener`. | 3 |
| F07 | P2 | **Custom pages (e.g. `updates`) preview with sample content in 3 places.** Only `/preview` loads the page's own title/content (`$previewExtraData`). `/compare-pages` (before/after + new tab), `/version-preview` (restore thumbnails) and `/preview-link` (phone) call `themeBuilderRenderPreviewPane(...)` without the 7th `$extraData` argument. | 1A |
| F08 | P3 | `theme-settings-publish` calls `preg_match(..., $expectedChecksum)` on unvalidated input; a JSON array/number gives an uncaught `TypeError` (HTML 500 instead of JSON 400). `theme-settings-save` accepts `expected_checksum: ""` in validation but then always treats it as a conflict. | 1B |
| F09 | P3 | `theme-settings-publish` has no "unchanged" short-circuit (pages have one): every click on an already-live palette creates a new `theme_builder_theme_setting_versions` row and bumps the version. | 1C |
| F10 | P3 | `save-branding` writes the logo file to `uploads/builder/` **before** validating the favicon; if the favicon is rejected (type/size) or the DB update fails, the already-moved logo file is orphaned forever. | 1D |
| F11 | P3 | `pages-status` runs one query per page (≈30) and decodes + re-hashes every full `layout_json` on each call; it is called on load and 700 ms after every publish. | 1E |
| F12 | P3 | `requestBuilderJson` reports **every** non-JSON response as "Your admin session may have expired", including PHP fatals (HTTP 5xx). This is exactly what F01 produces and hides the real cause. | 3 |
| F13 | P3 | `preview-link` returns the root-relative URL `"/?bld_preview=..."`; client resolves it against `SITE_URL`, so a panel installed under a sub-path would point at the wrong root. | 1F |
| F14 | P3 | Export button forces a draft save (`force: true`) even when nothing changed (rewrites `updated_at`, can hit a needless conflict). | 3 |
| F15 | P4 | Mojibake (`â”€â”€`, `â€”`) in 13 lines of `editor-app.js`: comments plus one user-visible `console.warn` string (line ≈10872). | 4 |
| F16 | P3 | **Storefront re-renders every request.** `index.php` (≈line 836-945) renders section fragments and `renderBuilderLayoutCss()` for content + header + footer layouts on every page view, plus 4-6 DB reads; the stored `layout_css` column written at save/publish is never used. (Improvement, see §3 — not scheduled below.) | — |

Verified-OK areas (no defect found): CSRF on all mutation routes, POST-only enforcement, row locking + checksum compare in save/publish/restore, `GET_LOCK` release paths in publish, preview snapshot token handling (48 hex, SHA-256 at rest, strict CSP, no-store, `Referrer-Policy: no-referrer`, exit before logging), upload MIME sniffing via `finfo` with extension derived from detected type, `/uploads/` whitelist server in `index.php`, bootstrap JSON uses `JSON_HEX_*`, page `<option>` labels escaped.

---

## 2. Execution rules (read before every step)

1. Work in PowerShell from the project root. Use **PHP 8.3**: `$env:PATH = "C:\Users\karch\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe;" + $env:PATH` then `php -v` must print 8.3.x. Do not use `C:\xampp\php\php.exe` for tests.
2. Match edits on the **Find text**, never on line numbers (numbers are hints).
3. JS in `assets/js/builder/*.js`: ES5 style as in the file (`var`, `function`, no arrow functions, no `let/const`, no template literals), double quotes, 2-space indent. ESLint config is `eslint.config.mjs` (ecmaVersion 2021, `no-undef` on).
4. PHP: double quotes, 4-space indent, no syntax newer than 8.2.
5. **Asset law**: edit only `assets/...`; Step 4 rebuilds `.min.js` and mirrors to `public/assets/...`. Never hand-edit `public/` or `*.min.js`.
6. Never rename/delete existing element ids, response keys or error codes; only add.
7. Do not edit `smm-blocks.js` (tests require exactly two `bm.add("smm-custom-html"` occurrences).
8. After each step run its **Verification**. If it fails, fix before moving on.

---

## STEP 0 — Baseline

```powershell
$env:PATH = "C:\Users\karch\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe;" + $env:PATH
php -v
npm run test:builder:js
npm run test:builder:php
node build_builder_assets.cjs --check
```

**Verification:** `php -v` shows 8.3; JS suite exit 0; every PHP suite prints PASS; asset check prints "Builder deployment assets are current". If anything fails now, stop and report — do not start edits.

---

## STEP 1 — Backend: `core/module/admin/appearance_builder.php`

**Context to keep in mind:** variables available at file scope: `$conn` (PDO), `$builderThemeName` (string), `$builderPageSlug` (string, validated), `$builderAction`, `$user`. Functions already loaded: `themeBuilderTemplateForPage()`, `themeBuilderRenderPreviewPane($twig,$theme,$page,$audience,?array $layout,string $brandCss="",array $extraData=[])`, `themeBuilderJsonError()`, `themeBuilderJsonResponse()`, `themeBuilderPaneBrandCss()`, `themeBuilderCanonicalize()`. Do not use `declare(strict_types)` in this file (it is not set).

### 1A — Custom-page content in compare / version-preview / phone preview (F07)

**1A-1. Add helper.** Find (near top of file, directly after the `themeBuilderFallbackBlockData` block):

```php
$builderThemeName = route(3);
```

Replace with:

```php
if (!function_exists("themeBuilderCustomPageExtraData")) {
    /**
     * Title/content overrides for a database custom page (template
     * custom.twig). Returns [] for any other page or on any DB error so
     * callers can always pass the result as $extraData.
     */
    function themeBuilderCustomPageExtraData($conn, string $pageSlug): array
    {
        if (themeBuilderTemplateForPage($pageSlug) !== "custom.twig") {
            return [];
        }
        try {
            $stmt = $conn->prepare(
                "SELECT page_name, page_content FROM pages WHERE page_get = :slug LIMIT 1",
            );
            $stmt->execute(["slug" => $pageSlug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        if (!$row) {
            return [];
        }
        $extra = [];
        $title = (string) ($row["page_name"] ?? "");
        if ($title !== "") {
            $extra["title"] = $title;
        }
        $content = (string) ($row["page_content"] ?? "");
        if (trim($content) !== "") {
            $extra["contentText"] = $content;
        }
        return $extra;
    }
}

$builderThemeName = route(3);
```

**1A-2. compare-pages.** Find:

```php
    $cmpBuildPane = function (
        ?array $layout,
        string $brandCss,
    ) use (
        $cmpTwig,
        $builderThemeName,
        $builderPageSlug,
        $cmpAudience,
    ): array {
        try {
            return themeBuilderRenderPreviewPane(
                $cmpTwig,
                $builderThemeName,
                $builderPageSlug,
                $cmpAudience,
                $layout,
                $brandCss,
            );
```

Replace with:

```php
    $cmpExtra = themeBuilderCustomPageExtraData($conn, $builderPageSlug);
    $cmpBuildPane = function (
        ?array $layout,
        string $brandCss,
    ) use (
        $cmpTwig,
        $builderThemeName,
        $builderPageSlug,
        $cmpAudience,
        $cmpExtra,
    ): array {
        try {
            return themeBuilderRenderPreviewPane(
                $cmpTwig,
                $builderThemeName,
                $builderPageSlug,
                $cmpAudience,
                $layout,
                $brandCss,
                $cmpExtra,
            );
```

**1A-3. version-preview.** Find:

```php
            $pvLayout,
            $pvBrandCss,
        );
```

Replace with:

```php
            $pvLayout,
            $pvBrandCss,
            themeBuilderCustomPageExtraData($conn, $builderPageSlug),
        );
```

**1A-4. preview-link.** Find:

```php
            is_array($previewLayout) ? $previewLayout : null,
            themeBuilderPaneBrandCss($previewBrandColorVars),
        );
```

Replace with:

```php
            is_array($previewLayout) ? $previewLayout : null,
            themeBuilderPaneBrandCss($previewBrandColorVars),
            themeBuilderCustomPageExtraData($conn, $previewLinkPage),
        );
```

(Leave the existing `/preview` block that builds `$previewExtraData` unchanged.)

**Verification:** `php -l core/module/admin/appearance_builder.php` prints "No syntax errors"; `php tests/theme_builder/endpoint_contract_test.php` PASS; `Select-String -Path core/module/admin/appearance_builder.php -Pattern "themeBuilderCustomPageExtraData"` returns 5 matches (1 definition + 4 calls: compare `$cmpExtra`, version-preview, preview-link, and the definition's guard — count must be ≥5 lines).

### 1B — Checksum input validation (F08)

**Find** (inside `elseif ($builderAction == "theme-settings-publish")`):

```php
    $expectedChecksum = $input["expected_checksum"] ?? null;
    if (
        $expectedChecksum === null ||
        !preg_match('/^[a-f0-9]{64}$/', $expectedChecksum)
    ) {
```

**Replace with:**

```php
    $expectedChecksum = $input["expected_checksum"] ?? null;
    if (
        !is_string($expectedChecksum) ||
        !preg_match('/^[a-f0-9]{64}$/', $expectedChecksum)
    ) {
```

**Find** (inside `theme-settings-save`, a single line, unique):

```php
    $expectedChecksum = $input["expected_checksum"];
```

**Replace with:**

```php
    $expectedChecksum = $input["expected_checksum"];
    if ($expectedChecksum === "") {
        // An empty string means "no draft yet", same as null.
        $expectedChecksum = null;
    }
```

**Verification:** `php -l` clean. With `php -r` is not possible for the endpoint, so rely on Step 3 static test (asserts `!is_string($expectedChecksum) ||` is present) plus the existing `endpoint_contract_test.php` PASS.

### 1C — Settings publish "unchanged" short-circuit (F09)

**Find** (inside `theme-settings-publish`, unique because the page publish uses `$publishedStmt`):

```php
        $published = $pubStmt->fetch(PDO::FETCH_ASSOC);

        $settingsVersionStmt = $conn->prepare(
```

**Replace with:**

```php
        $published = $pubStmt->fetch(PDO::FETCH_ASSOC);

        if (
            $published &&
            hash_equals(
                (string) $published["checksum"],
                (string) $draft["checksum"],
            )
        ) {
            // Already live: do not create a duplicate history row.
            $conn->rollBack();
            $transactionStarted = false;
            $noopRelease = $conn->prepare("SELECT RELEASE_LOCK(:lock_name)");
            $noopRelease->execute(["lock_name" => $lockName]);
            $lockAcquired = false;
            themeBuilderJsonResponse([
                "success" => true,
                "message" => "Already live - nothing to publish",
                "version" => (int) ($published["version"] ?? 0),
                "unchanged" => true,
            ]);
        }

        $settingsVersionStmt = $conn->prepare(
```

**Verification:** `php -l` clean; `php tests/theme_builder/settings_publish_test.php` — if it SKIPs for lack of a DSN, that is acceptable here but **record the skip** in your report (do not claim DB coverage).

### 1D — Branding: no orphaned files (F10)

**D-1.** Find (unique; in `save-branding`):

```php
    $brandingDir = PATH . "/uploads/builder";
```

Replace with:

```php
    $brandingDir = PATH . "/uploads/builder";
    // Files moved into place before the DB update commits. Removed on any
    // failure (validation error, DB error) so no orphan stays on disk.
    $brandingWritten = [];
    $brandingCommitted = false;
    register_shutdown_function(static function () use (
        &$brandingWritten,
        &$brandingCommitted
    ): void {
        if ($brandingCommitted) {
            return;
        }
        foreach ($brandingWritten as $writtenPath) {
            if (is_file($writtenPath)) {
                @unlink($writtenPath);
            }
        }
    });
```

**D-2.** Find:

```php
    ) use ($brandingMimes, $brandingDir): ?string {
```

Replace with:

```php
    ) use ($brandingMimes, $brandingDir, &$brandingWritten): ?string {
```

**D-3.** Find:

```php
        return "uploads/builder/" . $brandName;
    };
```

Replace with:

```php
        $brandingWritten[] = $brandingDir . "/" . $brandName;
        return "uploads/builder/" . $brandName;
    };
```

**D-4.** Find:

```php
        $conn->commit();
        // Clean up replaced files that this builder wrote.
```

Replace with:

```php
        $conn->commit();
        $brandingCommitted = true;
        // Clean up replaced files that this builder wrote.
```

**Verification:** `php -l` clean; `php tests/theme_builder/endpoint_contract_test.php` PASS.

### 1E — `pages-status` in one query (F11)

**Find the block** starting at the comment line `// Decision table (F03): row existence alone cannot say` and ending at the closing brace of the `foreach` that ends with `];\n        }\n    } catch (Throwable $e) {\n        themeBuilderJsonError(\n            "PAGES_STATUS_FAILED"`. Delete from the comment through the end of the `foreach` (keep the surrounding `try {` and the `} catch (Throwable $e) {` that follows), and insert:

```php
        // Decision table (F03): row existence alone cannot say whether a
        // draft differs from what is live, so pending state compares
        // canonically re-hashed checksums. One query for every page.
        $allLayoutsStmt = $conn->prepare(
            "SELECT page_slug, status, layout_json
             FROM theme_layouts
             WHERE theme_name = :theme
               AND status IN ('draft', 'published')",
        );
        $allLayoutsStmt->execute(["theme" => $builderThemeName]);
        $byPage = [];
        while ($layoutRow = $allLayoutsStmt->fetch(PDO::FETCH_ASSOC)) {
            $byPage[(string) $layoutRow["page_slug"]][
                (string) $layoutRow["status"]
            ] = (string) ($layoutRow["layout_json"] ?? "");
        }
        foreach (array_keys(themeBuilderPages()) as $statusPageSlug) {
            $rows = $byPage[$statusPageSlug] ?? [];
            $checksums = ["draft" => null, "published" => null];
            foreach (["draft", "published"] as $statusName) {
                if (!isset($rows[$statusName])) {
                    continue;
                }
                $decodedLayout = trim($rows[$statusName]) !== ""
                    ? json_decode($rows[$statusName], true)
                    : null;
                if (is_array($decodedLayout)) {
                    try {
                        $checksums[$statusName] = themeBuilderLayoutChecksum(
                            $decodedLayout,
                        );
                    } catch (Throwable $e) {
                        $checksums[$statusName] = null;
                    }
                }
            }
            $hasDraft = isset($rows["draft"]);
            $hasPublished = isset($rows["published"]);
            $draftChecksum = $checksums["draft"];
            $publishedChecksum = $checksums["published"];
            $hasUnpublishedChanges =
                $hasDraft &&
                (!$hasPublished ||
                    !hash_equals(
                        (string) $publishedChecksum,
                        (string) $draftChecksum,
                    ));
            $pagesStatus[$statusPageSlug] = [
                "published" => $hasPublished,
                "draft" => $hasDraft,
                "draft_checksum" => $draftChecksum,
                "published_checksum" => $publishedChecksum,
                "has_draft" => $hasDraft,
                "has_published" => $hasPublished,
                "has_unpublished_changes" => $hasUnpublishedChanges,
            ];
        }
```

The response keys per page are identical to before.

**Verification:** `php -l` clean; `Select-String core/module/admin/appearance_builder.php -Pattern 'FROM theme_layouts\s+WHERE theme_name = :theme\s+AND page_slug = :page\s+AND status IN'` must return nothing in the pages-status block (the per-page query is gone); `php tests/theme_builder/endpoint_contract_test.php` PASS.

### 1F — Preview link URL (F13)

Find:

```php
        "url" => "/?bld_preview=" . rawurlencode($previewToken),
```

Replace with:

```php
        "url" => rtrim(site_url(), "/") . "/?bld_preview=" . rawurlencode($previewToken),
```

Then run `php tests/theme_builder/preview_link_contract_test.php` and `php tests/theme_builder/preview_contract_test.php`. **If one of them asserts the old literal `"/?bld_preview="` in a way that now fails, update only that assertion to accept the absolute form** (client code already validates `origin` and the `bld_preview` query value).

**Verification:** both suites PASS.

**STEP 1 checkpoint:** `php -l core/module/admin/appearance_builder.php`; `npm run test:builder:php` all PASS.

---

## STEP 3 — Frontend: `assets/js/builder/editor-app.js`

**Context to keep in mind (all already defined in this one IIFE):** `requestBuilderJson(url, options, retryCount)`, `handleBuilderRequestError(error)`, `friendlyBuilderErrorMessage(error)`, `toast(msg, kind, ttl, {label, run})`, `pageStates` (map slug→state with `dirty`, `revision`, `savedChecksum`), `stateFor(slug)`, `activeState()`, `activePage`, `brandState` (`draftChecksum`, `localDirty`), `saveDraft(options)`, `flushInspectorPending()`, `fetchCompareData(page)`, `buildCompareDocument(pane, fallbackBodyClass, approvedAssets)`, `loadThemeColorSettings()`, `saveThemeColorSettings(vars)`. `brandState` is a `var` declared later in the file than `switchToPage`, which is fine because handlers run after initialisation.

### 3A — Conflict detection (F02)

**Find:**

```js
  function handleBuilderRequestError(error) {
    setStatus("error");
```

**Replace with:**

```js
  var BUILDER_CONFLICT_CODES = {
    DRAFT_CHANGED: true,
    DRAFT_CONFLICT: true,
    DRAFT_CHECKSUM_REQUIRED: true,
    DRAFT_CHECKSUM_MISMATCH: true,
    CHECKSUM_MISMATCH: true,
    PREVIEW_CHANGED: true,
  };

  function isBuilderConflictError(error) {
    if (!error) return false;
    if (error.code && BUILDER_CONFLICT_CODES[String(error.code)] === true) {
      return true;
    }
    return String(error.message || "").indexOf("checksum") !== -1;
  }

  function handleBuilderRequestError(error) {
    setStatus("error");
```

**Find:**

```js
    var isConflict =
      (error && error.code === "CHECKSUM_MISMATCH") ||
      rawMessage.indexOf("checksum") !== -1;
```

**Replace with:**

```js
    var isConflict = isBuilderConflictError(error);
```

**Find** (inside `friendlyBuilderErrorMessage`):

```js
    if (raw.indexOf("checksum") !== -1 || code === "CHECKSUM_MISMATCH") {
```

**Replace with:**

```js
    if (isBuilderConflictError(error)) {
```

`rawMessage` is still used later in the function? Check: if ESLint reports `rawMessage` unused (`no-unused-vars`), delete the line `var rawMessage = error && error.message ? String(error.message) : "";`.

### 3B — Server errors that are not JSON (F12)

**Find:**

```js
        contentTypeError.code = response.redirected
          ? "AUTH_EXPIRED"
          : "RESPONSE_NOT_JSON";
        throw contentTypeError;
```

**Replace with:**

```js
        contentTypeError.code = response.redirected
          ? "AUTH_EXPIRED"
          : "RESPONSE_NOT_JSON";
        if (!response.redirected && response.status >= 500) {
          contentTypeError = new Error(
            "The server hit an error (HTTP " +
              response.status +
              "). Your edits are still on this screen. Try again in a moment, and tell your developer if it keeps happening.",
          );
          contentTypeError.code = "SERVER_ERROR";
          contentTypeError.status = response.status;
        }
        throw contentTypeError;
```

(`contentTypeError` is declared with `var` just above, so reassigning is valid.)

### 3C — Brand save recovers from conflicts (F03)

**Find** (in the `applyBtn` click handler):

```js
        .catch(function () {
          toast("Your colours could not be saved. Please try again.", "error");
```

**Replace with:**

```js
        .catch(function (error) {
          if (error && error.code === "DRAFT_CONFLICT") {
            toast(
              "Your colours were changed in another window. Reload the latest colours, then apply your change again.",
              "error",
              12000,
              {
                label: "Reload latest",
                run: function () {
                  loadThemeColorSettings().catch(function () {
                    toast("The latest colours could not be loaded.", "error");
                  });
                },
              },
            );
            return;
          }
          toast(
            (error && error.message ? error.message + " " : "") +
              "Your colours could not be saved. Please try again.",
            "error",
          );
```

**Find** (in the `publishColorsBtn` click handler `.catch`):

```js
          .catch(function (err) {
            toast(
              (err && err.message ? err.message : "Your colours could not go live.") +
                " Press Save colours first, then try again.",
```

**Replace with:**

```js
          .catch(function (err) {
            if (err && err.code === "DRAFT_CONFLICT") {
              toast(
                "Your colours were changed in another window. Reload the latest colours first.",
                "error",
                12000,
                {
                  label: "Reload latest",
                  run: function () {
                    loadThemeColorSettings().catch(function () {
                      toast("The latest colours could not be loaded.", "error");
                    });
                  },
                },
              );
              return;
            }
            toast(
              (err && err.message ? err.message : "Your colours could not go live.") +
                " Press Save colours first, then try again.",
```

(The remaining arguments of the original `toast(` call — `"error", 6000,` and the closing `);` — stay unchanged.)

### 3D — Unsaved-work guard and stale dirty flag (F04)

**D-1.** Find:

```js
  // beforeunload guard
  window.addEventListener("beforeunload", function (e) {
    if (activeState().dirty) {
```

Replace with:

```js
  // beforeunload guard: any page with unsaved edits, or an unsaved Brand
  // candidate, blocks leaving silently.
  function hasUnsavedWork() {
    if (brandState.localDirty) return true;
    return Object.keys(pageStates).some(function (slug) {
      return pageStates[slug].dirty === true;
    });
  }
  window.addEventListener("beforeunload", function (e) {
    if (hasUnsavedWork()) {
```

**D-2.** In `saveDraft`, find:

```js
            if (
              activePage === snapshot.page &&
              stateFor(snapshot.page).revision === snapshot.revision
            ) {
              currentSt.dirty = false;
```

Replace with:

```js
            if (
              activePage !== snapshot.page &&
              currentSt.revision === snapshot.revision
            ) {
              // The user switched pages while this save was in flight: the
              // saved page is clean now, otherwise it stays "dirty" forever.
              currentSt.dirty = false;
              currentSt.lastSavedAt = Date.now();
              updatePageStateBadge(snapshot.page);
            }

            if (
              activePage === snapshot.page &&
              stateFor(snapshot.page).revision === snapshot.revision
            ) {
              currentSt.dirty = false;
```

### 3E — Keep an unsaved Brand candidate when switching pages (F05)

Find (in `switchToPage`):

```js
      if (typeof window.cancelColorPreview === "function") {
        window.cancelColorPreview();
      }
```

Replace with:

```js
      if (
        typeof window.cancelColorPreview === "function" &&
        !brandState.localDirty
      ) {
        window.cancelColorPreview();
      }
```

### 3F — Preview in new tab shows current work (F06)

**F-1.** Find:

```js
        var page = normalizePageSlug(currentPage());
        var win = window.open("", "_blank");
        if (win) {
```

Replace with:

```js
        var page = normalizePageSlug(currentPage());
        var previewFlush = flushInspectorPending();
        if (previewFlush && previewFlush.ok === false) {
          toast("Finish typing before opening the preview.", "info", 3400);
          return;
        }
        var win = window.open("", "_blank");
        if (win) {
          try {
            win.opener = null;
          } catch (openerError) {
            // Best effort: the preview tab must not control the builder.
          }
```

**F-2.** Find:

```js
        fetchCompareData(page)
          .then(function (data) {
            var docHtml = buildCompareDocument(
              (data && data.draft) || {},
              String((data && data.css) || ""),
            );
```

Replace with:

```js
        var previewSave = activeState().dirty
          ? saveDraft({ silent: true, force: true })
          : Promise.resolve();
        previewSave
          .then(function () {
            return fetchCompareData(page);
          })
          .then(function (data) {
            var docHtml = buildCompareDocument((data && data.draft) || {}, "");
```

The existing `.catch` that closes the window and shows "Could not open the preview. Save your draft and try again." stays.

### 3G — Export does not force a save (F14)

Find:

```js
    saveDraft({ silent: true, force: true })
      .then(function (saveResponse) {
        var page = saveResponse.page || normalizePageSlug(currentPage());
```

Replace with:

```js
    saveDraft({ silent: true, force: false })
      .then(function (saveResponse) {
        var page = saveResponse.page || normalizePageSlug(currentPage());
```

(`saveDraft` returns `{skipped:true, page:operationPage}` when clean, so `page` is still set.)

**STEP 3 checkpoint:**

```powershell
node --check assets/js/builder/editor-app.js
npm run lint:builder
npm run test:builder:js
```

**Verification:** all exit 0. `Select-String assets/js/builder/editor-app.js -Pattern "isBuilderConflictError","hasUnsavedWork","BUILDER_CONFLICT_CODES"` shows definitions and usages. If an older contract test fails because it matched old source text (for example `activeState().dirty` in the unload guard or the exact `force: true` export call), update **only that assertion** to the new text and say which test you changed.

---

## STEP 4 — Mojibake cleanup and asset build (F15)

Run this one-off inline command (it creates no file; do not add scripts to `tools/`):

```powershell
node -e "
const fs=require('fs');const p='assets/js/builder/editor-app.js';
let s=fs.readFileSync(p,'utf8');
s=s.replace('did not fire \u00e2\u20ac\u201d forcing','did not fire - forcing');
s=s.split('\n').map(function(l){
  if(/^\s*\/\//.test(l) && /\u00e2/.test(l)){ return l.replace(/[^\x20-\x7e]/g,'').replace(/\s+$/,''); }
  return l;
}).join('\n');
fs.writeFileSync(p,s);
"
node -e "const s=require('fs').readFileSync('assets/js/builder/editor-app.js','utf8');console.log((s.match(/\u00e2/g)||[]).length)"
```

**Verification:** the second command prints `0`. `node --check assets/js/builder/editor-app.js` exit 0.

Then rebuild and mirror:

```powershell
npm run build:builder
node build_builder_assets.cjs --check
```

If `build:builder` does not mirror into `public/`, copy exactly the changed files:

```powershell
Copy-Item assets\js\builder\editor-app.js public\assets\js\builder\editor-app.js -Force
Copy-Item assets\js\builder\editor-app.min.js public\assets\js\builder\editor-app.min.js -Force
```

**Verification:**

```powershell
(Get-FileHash assets\js\builder\editor-app.js).Hash -eq (Get-FileHash public\assets\js\builder\editor-app.js).Hash
(Get-FileHash assets\js\builder\editor-app.min.js).Hash -eq (Get-FileHash public\assets\js\builder\editor-app.min.js).Hash
```

Both print `True`; the `--check` line prints "Builder deployment assets are current".

---

## STEP 5 — New regression tests

### 5A — File: `tests/theme_builder/recheck_contract_test.js` (new)

Context: same style as `tests/theme_builder/round_c_ux_contract_test.js` (CommonJS, `fs`, `path`, assertion table). Use this exact content:

```js
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const assertions = [
  [
    "conflict codes are recognised",
    editor.includes("DRAFT_CHANGED: true") &&
      editor.includes("function isBuilderConflictError(error)") &&
      editor.includes("var isConflict = isBuilderConflictError(error);"),
  ],
  [
    "HTTP 5xx non-JSON is reported as a server error, not an expired session",
    editor.includes('contentTypeError.code = "SERVER_ERROR"'),
  ],
  [
    "brand save offers Reload latest on DRAFT_CONFLICT",
    editor.includes('error.code === "DRAFT_CONFLICT"') &&
      editor.includes('label: "Reload latest"'),
  ],
  [
    "unload guard covers every page and the brand candidate",
    editor.includes("function hasUnsavedWork()") &&
      editor.includes("if (hasUnsavedWork()) {"),
  ],
  [
    "in-flight save clears dirty on a page the user left",
    editor.includes("activePage !== snapshot.page &&") &&
      editor.includes("currentSt.revision === snapshot.revision"),
  ],
  [
    "page switch keeps an unsaved brand candidate",
    editor.includes('typeof window.cancelColorPreview === "function" &&') &&
      editor.includes("!brandState.localDirty"),
  ],
  [
    "new-tab preview saves first and drops opener",
    editor.includes("win.opener = null") &&
      editor.includes("var previewSave = activeState().dirty"),
  ],
  [
    "new-tab preview no longer passes css as body class",
    !editor.includes('String((data && data.css) || "")'),
  ],
  [
    "export does not force a save",
    editor.includes("saveDraft({ silent: true, force: false })"),
  ],
  [
    "no mojibake left in editor-app.js",
    !/\u00e2/.test(editor),
  ],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) {
    console.log("PASS " + item[0]);
  } else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("recheck_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("recheck_contract_test: all " + assertions.length + " checks passed");
```

### 5B — File: `tests/theme_builder/recheck_contract_test.php` (new)

Context: same helper style as `endpoint_contract_test.php` (static source checks, `declare(strict_types=1);`, exit code 1 on failure).

```php
<?php
declare(strict_types=1);

$source = (string) file_get_contents(
    __DIR__ . "/../../core/module/admin/appearance_builder.php",
);
$pass = 0;
$fail = 0;

function recheckHas(string $needle, string $haystack, string $label): void
{
    global $pass, $fail;
    if (strpos($haystack, $needle) !== false) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function recheckLacks(string $needle, string $haystack, string $label): void
{
    global $pass, $fail;
    if (strpos($haystack, $needle) === false) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

recheckHas('function themeBuilderCustomPageExtraData', $source, "custom page helper defined");
recheckHas('$cmpExtra,', $source, "compare-pages passes custom page data");
recheckHas('themeBuilderCustomPageExtraData($conn, $previewLinkPage)', $source, "preview-link passes custom page data");
recheckHas('themeBuilderCustomPageExtraData($conn, $builderPageSlug),', $source, "version-preview passes custom page data");
recheckHas('!is_string($expectedChecksum) ||', $source, "settings publish validates checksum type");
recheckHas('Already live - nothing to publish', $source, "settings publish has unchanged short-circuit");
recheckHas('$brandingWritten[] =', $source, "branding tracks written files");
recheckHas('$brandingCommitted = true;', $source, "branding marks commit");
recheckHas('$allLayoutsStmt', $source, "pages-status uses one query");
recheckHas('rtrim(site_url(), "/") . "/?bld_preview="', $source, "preview link uses site_url");
recheckLacks('"url" => "/?bld_preview="', $source, "old root-relative preview url removed");

echo "recheck_contract_test: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
```

### 5C — File: `package.json`

Find (inside `"test:builder:js"` value, the end of the long chain):

```
&& node tests/theme_builder/contrast_check.js",
```

Replace with:

```
&& node tests/theme_builder/contrast_check.js && node tests/theme_builder/recheck_contract_test.js",
```

Find (inside `"test:builder:php"`):

```
&& php tests/theme_builder/preview_link_contract_test.php",
```

Replace with:

```
&& php tests/theme_builder/preview_link_contract_test.php && php tests/theme_builder/recheck_contract_test.php",
```

Add a new script line directly above `"test:builder:php"`:

```
    "pretest:builder:php": "php -r \"exit(PHP_VERSION_ID >= 80200 ? 0 : 1);\"",
```

(npm runs `pre<name>` automatically, so tests stop with a clear failure on PHP < 8.2 instead of dying inside Composer.)

**Verification:**

```powershell
node tests/theme_builder/recheck_contract_test.js
php tests/theme_builder/recheck_contract_test.php
npm run test:builder:js
npm run test:builder:php
```

All exit 0 and print PASS lines / "all N checks passed". Confirm the JS test **fails** if you temporarily revert Step 3A (sanity), then restore.

---

## STEP 6 — Runtime PHP alignment (F01)

**Files:** `QUICK_START.md`, `START_ROYALPANEL.bat`, `start_royalpanel.ps1`, `_rp_start2.ps1`, `status_royalpanel.ps1`, `stop_royalpanel.ps1`, `setup_cron_service.ps1`, `start_cron_manager.bat`, `index.php` (project root `C:\Users\karch\Downloads\RoyalPanel_1462026\` holds some of these; use the search below).

6-1. Find every hard-coded XAMPP PHP:

```powershell
Get-ChildItem -Path . , .. -Include *.bat,*.ps1,*.md -File -Depth 0 | Select-String -Pattern 'xampp\\php','php 8\.0','8\.0\.30' | Format-Table Path,LineNumber,Line -AutoSize
```

6-2. In each script that launches PHP, replace the literal `C:\xampp\php\php.exe` with a variable resolved like this (PowerShell scripts):

```powershell
$PhpExe = $env:ROYALPANEL_PHP
if (-not $PhpExe -or -not (Test-Path $PhpExe)) {
    $PhpExe = (Get-Command php -ErrorAction SilentlyContinue).Source
}
if (-not $PhpExe) { throw "PHP 8.2 or newer was not found. Set ROYALPANEL_PHP to its php.exe." }
& $PhpExe -r "exit(PHP_VERSION_ID >= 80200 ? 0 : 1);"
if ($LASTEXITCODE -ne 0) { throw "RoyalPanel needs PHP 8.2+. $PhpExe is older." }
```

For `.bat` files use `if "%ROYALPANEL_PHP%"=="" set ROYALPANEL_PHP=php` and `"%ROYALPANEL_PHP%" -r "exit(PHP_VERSION_ID>=80200?0:1);" || (echo PHP 8.2+ required & exit /b 1)`.

6-3. `QUICK_START.md`: replace the line containing `PHP 8.0.30` with `**Version**: PHP 8.2 or newer (8.3 tested). Set ROYALPANEL_PHP if php.exe is not on PATH.`

6-4. `index.php`: directly after the opening `<?php` line and before the first comment block, insert:

```php
if (PHP_VERSION_ID < 80200) {
    http_response_code(503);
    header("Content-Type: text/plain; charset=utf-8");
    exit("RoyalPanel requires PHP 8.2 or newer. This server runs PHP " . PHP_VERSION . ".");
}
```

6-5. Restart the dev server on 8005 with the PHP 8.3 binary: stop the process listening on 8005 (`Get-NetTCPConnection -LocalPort 8005 | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force }` — this stops only the dev server the user started for this project), then start `php -S 127.0.0.1:8005 dev_router.php` with the 8.3 executable. Also restart `core\module\client\cron\cron_manager.php` under 8.3 (only after the user agrees, because it runs scheduled jobs).

**Verification:** `curl.exe -s -o NUL -w "%{http_code}" http://127.0.0.1:8005/` returns 200 or 302 (not 500); `Get-Content logs\cron_manager.log -Tail 5` shows no new "PHP version" failure.

---

## STEP 7 — Manual acceptance checklist (a human with admin login, on a **fixture/staging** database, not live data)

1. Open `/admin/appearance/themes/Perfect/builder?page=dashboard`. Page loads; Console shows no errors.
2. Open the builder in two tabs. Edit and save in tab A; edit and press Save in tab B → tab B shows the **"Reload latest"** toast (F02).
3. Brand drawer: in tab A save colours; in tab B change a colour and press Save colours → "Reload latest" toast; click it; controls update; change colour again; save succeeds (F03).
4. Make an edit on page `dashboard`, switch to `neworder` choosing "Save & switch", then try to close the tab → no prompt (F04). Make an edit on `neworder` and press Back in the browser → prompt appears.
5. Apply a Makeover palette (unsaved), switch page → drawer palette still pending (F05).
6. Edit a heading without saving; press "Preview in new tab" → new tab shows the edit (F06). Check `window.opener` is `null` in the new tab console.
7. Page selector → custom page `updates`: open Go-live review; both panes show the page's real title/content, not sample text (F07). Create a phone preview link; open it on the same machine; content matches.
8. Brand → press "Make colours live" twice in a row; second press says "Already live" and the version number does not increase (F09).
9. Upload a valid logo plus an invalid favicon (e.g. a `.txt` renamed `.png`) → error shown; `uploads/builder/` has no new `logo-*` file (F10).
10. Stop MySQL briefly or break PHP → save shows "The server hit an error (HTTP 500)…", not "session expired" (F12).
11. Export a clean page → file downloads and the status does not flip to "Saved just now" (F14).

---

## 3. Improvement suggestions (not scheduled; each is a separate future plan)

**Performance / scale**
- Storefront render cost (F16): cache `renderBuilderSectionFragments` + `renderBuilderLayoutCss` output per `(theme, page, published checksum, audience)` in APCu or a file under `core/temp/cache/`; use the stored `layout_css` column when its checksum matches. Invalidate on publish/restore. Expected effect: removes 3 renders and 2-3 queries per page view.
- `editor-app.js` is 13,254 lines in one IIFE. Split by feature (requests/state, save/publish, brand drawer, preview tools, page switching) behind the existing `window.ThemeBuilder*` pattern so each part is unit-testable. The 120 ms always-running `setInterval` in the canvas drag helper should start only while a drag is active.
- Serve `.min.js` with `?v=` already in place; add gzip/brotli at the web server and `Cache-Control: immutable` for versioned builder assets.

**Safety / data**
- Brand history: `theme_builder_theme_setting_versions` is written but there is no "restore previous colours" UI (pages have one). Add `theme-settings-history` + `theme-settings-restore` mirroring `history`/`restore-version`.
- Preview links: add an admin "Revoke links" action (delete rows in `theme_builder_preview_snapshots` for the theme) and raise the per-theme cap of 20 or tell the user when an older link was replaced.
- Soft edit lock / presence: store `last_edited_by` + timestamp on draft rows and warn "Alex has this page open" before the conflict toast is ever needed.
- Uploads: strip EXIF (GPS) from JPEGs server-side, enforce a total quota for `uploads/builder/`, and add a clean-up for unreferenced files (scan published/draft layouts and `settings.site_logo/favicon`).
- Audit trail: write publish/revert/restore events (user id, page, old/new checksum) to an `admin_audit` table.
- Logo/favicon change applies live immediately (the UI already confirms this). Optionally move them into the Brand draft so "Go live" controls everything.

**Usability**
- Brand drawer: add light-theme presets (all eight are dark), contrast checks for primary-button text and border colours (currently only text vs background/surface), and an "undo last palette" step.
- Show the pending-publish list (page names + Brand) as a persistent popover on the Go-live counter.
- Map every server error code to one friendly sentence in `i18n-en.js` instead of switching on message substrings.
- Add screen-reader announcements (`aria-live`) for save/publish status changes.

**Testing**
- Add a Playwright spec for each Step 7 item (use the existing fixture flow in `tests/theme_builder/fixture_database.php`; never against the live database).
- Make `test:builder:db` fail (not skip) in CI when no test DSN is configured, as `run_release_checks.cjs` already does for release mode.
- Pin CI to PHP 8.2/8.3 to match `composer.json`.

---

## 4. Final report the Mini model must produce

List, per step: files changed, commands run, the exact PASS/FAIL counts, any test whose assertion text you had to update (and why), and anything skipped (for example DB suites without a DSN, Step 6-5 restarts). Do not claim browser verification unless Step 7 was actually performed by a human.
