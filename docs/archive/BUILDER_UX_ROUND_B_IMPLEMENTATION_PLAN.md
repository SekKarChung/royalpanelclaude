# Round B Implementation Plan - Theme Builder UX (for the "Mini" model)

Prerequisite: Round A (`BUILDER_UX_ROUND_A_IMPLEMENTATION_PLAN.md`) is already applied. Confirmed present in code: `countUnpublishedChanges`, `updateGoLiveCounter`, `setBrandDraftPending`, `_serverDraftPages`, `tbPublishCount`, `round_a_ux_contract_test.js`.

Project root (all paths are relative to it): `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`
Run all commands from that root, in PowerShell. PHP is `C:\xampp\php\php.exe` (PHP 8.0.30 - no PHP 8.1+ syntax).

## 0. Global rules (read before every step)

1. Match edits on the **Find text**, never on line numbers. Line numbers are hints only.
2. JS files in `assets/js/builder/*.js`: ES5 only (`var`, `function`, no arrow functions, no `let`/`const`, no template literals). `Promise`, `fetch` and `.finally(` are already used in the file and are allowed. Use double quotes and a 2-space indent.
3. PHP: `declare(strict_types=1);` at the top of new files, double quotes, 4-space indent, `array()` or `[]` both allowed. No `match`, no enums, no readonly, no `str_contains`-only logic that breaks 8.0 (`str_contains` is fine in 8.0).
4. **Asset Mirror Law**: edit only `assets/...`; at the end (Step 9) copy to `public/assets/...` and verify with `Get-FileHash`. Never hand-edit `public/`.
5. Never rename or delete an existing element `id`. Only add new ids.
6. Do not remove existing comments or docstrings unrelated to your change.
7. After each Step, run its **Verification** lines. If one fails, fix it before continuing. Do not skip ahead.
8. `tests/theme_builder/block_contract_test.php` requires exactly two occurrences of `bm.add("smm-custom-html"`. Do not touch `smm-blocks.js`.

## Round B scope (what changes for the user)

| # | Change | Files |
|---|---|---|
| B1 | One "Go live" publishes **every** unpublished page **and** the brand colours together, with a visible list | `editor-app.js`, `themes-builder.php`, `appearance.php`, `builder.css` |
| B2 | Real "Preview on your phone": signed 30-minute link + QR drawn locally (no third party) | new lib, `appearance.php`, `index.php`, `editor-app.js`, `themes-builder.php`, vendor file |
| B3 | Go live checks get a "Show me" button that selects the problem element | `editor-app.js`, `builder.css` |
| B4 | Selecting a theme-built part explains why it is locked | `friendly-inspector.js`, `builder.css` |
| B5 | Two more one-tap Quick fixes: "Centre the text", "Make the text bold" | `friendly-inspector.js` |
| B6 | Slimmer top bar and shorter ... menu in Simple mode | `themes-builder.php`, `builder.css` |
| B7 | Brand-colour draft state is read from the server on load, so the Go live counter is correct after a refresh | `appearance.php`, `editor-app.js` |

Out of scope (do NOT build): per-page URL deep links in the preview link, editing from the phone, undo for publish-everything.

---

## STEP 0 - Baseline

Run:
```powershell
npm run test:builder:js
C:\xampp\php\php.exe tests\theme_builder\validator_test.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\preview_contract_test.php
git status --short | Select-Object -First 40
```
Write down any test that already fails. A pre-existing failure is not your job; a **new** failure after a step is.

Verification:
- `npm run test:builder:js` ends with exit code 0 (check with `$LASTEXITCODE`).

---

## STEP 1 - Server: preview-link helper library (NEW FILE)

### File: `core/lib/theme_builder_preview_link.php` (create)
Current State: does not exist.
Context injection: `$conn` is a `PDO` (MySQL, exceptions on). Theme name is a string such as `Perfect`. Existing sibling libs: `core/lib/theme_builder_schema.php`, `core/lib/theme_builder_pages.php` (all use `if (!function_exists(...))` guards).

Action: create the file with exactly this content:
```php
<?php
declare(strict_types=1);

// Short-lived, read-only links that let an admin look at the SAVED DRAFT of the
// storefront on another device (for example a phone) without signing in.
// Only a SHA-256 hash of each token is stored, so a database leak cannot be
// turned back into working links.

if (!function_exists("themeBuilderPreviewLinkEnsureTable")) {
    function themeBuilderPreviewLinkEnsureTable($conn): void
    {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS theme_builder_preview_links (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                theme_name VARCHAR(100) NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_tbpl_hash (token_hash),
                KEY idx_tbpl_theme_exp (theme_name, expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        );
    }
}

if (!function_exists("themeBuilderPreviewLinkCreate")) {
    /**
     * Creates a link valid for $ttlSeconds (default 30 minutes).
     * Returns the plain token (48 lowercase hex characters).
     */
    function themeBuilderPreviewLinkCreate(
        $conn,
        string $theme,
        int $ttlSeconds = 1800,
    ): string {
        themeBuilderPreviewLinkEnsureTable($conn);

        // Housekeeping: drop expired rows for every theme.
        $conn->exec(
            "DELETE FROM theme_builder_preview_links WHERE expires_at < NOW()",
        );

        // Cap: keep at most 20 live links per theme (delete the oldest extras).
        $countStmt = $conn->prepare(
            "SELECT COUNT(*) FROM theme_builder_preview_links WHERE theme_name = :theme",
        );
        $countStmt->execute(["theme" => $theme]);
        $extra = (int) $countStmt->fetchColumn() - 19;
        if ($extra > 0) {
            $oldStmt = $conn->prepare(
                "SELECT id FROM theme_builder_preview_links
                 WHERE theme_name = :theme ORDER BY id ASC LIMIT " . (int) $extra,
            );
            $oldStmt->execute(["theme" => $theme]);
            foreach ($oldStmt->fetchAll(PDO::FETCH_COLUMN) as $oldId) {
                $conn
                    ->prepare("DELETE FROM theme_builder_preview_links WHERE id = :id")
                    ->execute(["id" => (int) $oldId]);
            }
        }

        $token = bin2hex(random_bytes(24));
        $ttlSeconds = max(60, min(86400, $ttlSeconds));
        $insert = $conn->prepare(
            "INSERT INTO theme_builder_preview_links
                (theme_name, token_hash, expires_at, created_at)
             VALUES (:theme, :hash, DATE_ADD(NOW(), INTERVAL " . $ttlSeconds . " SECOND), NOW())",
        );
        $insert->execute([
            "theme" => $theme,
            "hash" => hash("sha256", $token),
        ]);

        return $token;
    }
}

if (!function_exists("themeBuilderPreviewLinkIsValid")) {
    /** True only for an unexpired token that was issued for this theme. */
    function themeBuilderPreviewLinkIsValid(
        $conn,
        string $theme,
        string $token,
    ): bool {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return false;
        }
        try {
            $stmt = $conn->prepare(
                "SELECT 1 FROM theme_builder_preview_links
                 WHERE theme_name = :theme
                   AND token_hash = :hash
                   AND expires_at > NOW()
                 LIMIT 1",
            );
            $stmt->execute([
                "theme" => $theme,
                "hash" => hash("sha256", $token),
            ]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable $e) {
            // Table missing or database error: treat as "not valid".
            return false;
        }
    }
}
```

Verification:
- `C:\xampp\php\php.exe -l core\lib\theme_builder_preview_link.php` prints `No syntax errors detected`.

---

## STEP 2 - Server: migration file (NEW FILE, documentation + manual path)

### File: `core/module/admin/migrations/20261010_theme_builder_preview_links.sql` (create)
Current State: does not exist. (The table is also created lazily by `themeBuilderPreviewLinkEnsureTable`, so this file is the manual/DBA path only.)

Action: create with exactly:
```sql
-- Theme builder: short-lived storefront draft-preview links.
CREATE TABLE IF NOT EXISTS theme_builder_preview_links (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    theme_name VARCHAR(100) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tbpl_hash (token_hash),
    KEY idx_tbpl_theme_exp (theme_name, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```
Do NOT add this table to `core/lib/theme_builder_schema.php` `$requiredColumns` (that would make the builder refuse to open until migrated).

Verification:
- File exists: `Test-Path core\module\admin\migrations\20261010_theme_builder_preview_links.sql` -> `True`.

---

## STEP 3 - Server: `preview-link` action and `status` field in `appearance.php`

### File: `core/module/admin/appearance.php`
Current State: ~5380 lines. Builder actions are an `if / elseif ($builderAction == "...")` chain. `pages-status` ends with `exit();` immediately before `} elseif ($builderAction == "compare-pages") {`. `theme-settings-load` ends its JSON with `"checksum" => $row["checksum"] ?? null,`.
Context injection: helpers `themeBuilderJsonResponse(array)`, `themeBuilderJsonError(string $code, string $message, int $status)`, `themeBuilderRequireCsrf(array $input)` already exist and are used by `compare-pages`. Variables `$conn`, `$builderThemeName`, `$builderPageSlug` are in scope. `require_once __DIR__ . "/../../lib/..."` is the include pattern used in this file.

#### 3A. Add `status` to the settings-load response (B7)
Find:
```php
                        "checksum" => $row["checksum"] ?? null,
                        "updated_at" => $row["updated_at"] ?? null,
                    ]);
                    exit();
                } elseif ($builderAction == "theme-settings-save") {
```
Replace with:
```php
                        "checksum" => $row["checksum"] ?? null,
                        "status" => $row["status"] ?? null,
                        "updated_at" => $row["updated_at"] ?? null,
                    ]);
                    exit();
                } elseif ($builderAction == "theme-settings-save") {
```
(If the Find text is not unique or not found because indentation differs, locate the `echo json_encode([ "success" => true, "color_vars" => $colorVars,` block inside `theme-settings-load` and add the single line `"status" => $row["status"] ?? null,` after the `"checksum"` line.)

#### 3B. Add the `preview-link` action
Find (the start of the next action, directly after `pages-status`):
```php
                } elseif ($builderAction == "compare-pages") {
```
Replace with (new branch inserted BEFORE it, `compare-pages` line kept at the end):
```php
                } elseif ($builderAction == "preview-link") {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header("Content-Type: application/json; charset=utf-8");
                    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
                        themeBuilderJsonError(
                            "METHOD_NOT_ALLOWED",
                            "Use POST to create a preview link.",
                            405,
                        );
                    }
                    themeBuilderRequireCsrf([
                        "_csrf" => (string) ($_SERVER["HTTP_X_CSRF_TOKEN"] ??
                            ($_GET["_csrf"] ?? "")),
                    ]);
                    require_once __DIR__ .
                        "/../../lib/theme_builder_preview_link.php";
                    try {
                        $previewTtl = 1800;
                        $previewToken = themeBuilderPreviewLinkCreate(
                            $conn,
                            $builderThemeName,
                            $previewTtl,
                        );
                    } catch (Throwable $e) {
                        error_log(
                            "[builder] preview-link failed: " . $e->getMessage(),
                        );
                        themeBuilderJsonError(
                            "PREVIEW_LINK_FAILED",
                            "Could not create a preview link.",
                            500,
                        );
                    }
                    themeBuilderJsonResponse([
                        "success" => true,
                        "token" => $previewToken,
                        "expires_in" => $previewTtl,
                    ]);
                    exit();
                } elseif ($builderAction == "compare-pages") {
```

Verification:
- `C:\xampp\php\php.exe -l core\module\admin\appearance.php` -> `No syntax errors detected`.
- `Select-String -Path core\module\admin\appearance.php -Pattern 'builderAction == "preview-link"'` returns exactly 1 match.
- `Select-String -Path core\module\admin\appearance.php -Pattern '"status" => \$row\["status"\]'` returns at least 1 match.
- VERIFY (read, do not change): open `themeBuilderRequireCsrf` (`Select-String -Path core\module\admin\appearance.php -Pattern 'function themeBuilderRequireCsrf' -Context 0,25`). Confirm it accepts the token via the `_csrf` key of the array it receives. If it ALSO reads `$_SERVER["HTTP_X_CSRF_TOKEN"]` itself, leave as is. If it reads only `$_GET["_csrf"]`, change the array value above to `(string) ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "")` and set `$_GET["_csrf"] = that value;` on the line before the call.

---

## STEP 4 - Server: storefront shows drafts when a valid preview token is present

### File: `index.php` (project root)
Current State: ~1260 lines. `session_start();` is at ~line 109. `$settings` is set at ~line 93, `$conn` at ~line 95. The closure `$applyBuilderLayout = function (...) use ($conn, $twig, $user, $settings, $currency, $categories, $newsList): array {` starts at ~line 670. Inside it `$fetchPublishedLayout` runs a query with `AND status = 'published'` (~line 696) and the colour query uses `AND status = 'published'` (~line 762).
Context injection: `THEME` may be a constant; the existing code resolves the theme with `defined("THEME") ? THEME : $settings["site_theme"] ?? "Perfect"`. Reuse exactly that expression.

#### 4A. Detect a valid token right after the session starts
Find (first occurrence, near line 109):
```php
session_start();
```
(If `session_start();` is wrapped in a condition, add the new block on the first line AFTER the statement that actually starts the session.)

Replace with:
```php
session_start();

// Theme builder: a valid, unexpired preview token shows the SAVED DRAFT of the
// storefront (read-only) so an admin can check it on another device.
$builderPreviewActive = false;
if (
    $conn &&
    (isset($_GET["bld_preview"]) || isset($_COOKIE["bld_preview"]))
) {
    require_once __DIR__ . "/core/lib/theme_builder_preview_link.php";
    $bldPreviewToken = (string) ($_GET["bld_preview"] ??
        ($_COOKIE["bld_preview"] ?? ""));
    $bldPreviewTheme = defined("THEME")
        ? THEME
        : $settings["site_theme"] ?? "Perfect";
    if (
        themeBuilderPreviewLinkIsValid(
            $conn,
            (string) $bldPreviewTheme,
            $bldPreviewToken,
        )
    ) {
        $builderPreviewActive = true;
        if (isset($_GET["bld_preview"]) && !headers_sent()) {
            setcookie("bld_preview", $bldPreviewToken, [
                "expires" => time() + 1800,
                "path" => "/",
                "httponly" => true,
                "samesite" => "Lax",
                "secure" => !empty($_SERVER["HTTPS"]),
            ]);
        }
        if (!headers_sent()) {
            header("Cache-Control: no-store, private");
            header("X-Robots-Tag: noindex, nofollow");
        }
    }
}
```

#### 4B. Pass the flag into the closure
Find:
```php
    $applyBuilderLayout = function (array $finalData, string $templateDir) use (
        $conn,
```
Replace with:
```php
    $applyBuilderLayout = function (array $finalData, string $templateDir) use (
        $builderPreviewActive,
        $conn,
```

#### 4C. Layout query: prefer draft only in preview mode
Find:
```php
            $stmt = $conn->prepare(
                "SELECT layout_json
                 FROM theme_layouts
                 WHERE theme_name = :theme_name
                   AND page_slug = :page_slug
                   AND status = 'published'
                 ORDER BY updated_at DESC, id DESC
                 LIMIT 1",
            );
```
Replace with:
```php
            $layoutStatusSql = $builderPreviewActive
                ? "status IN ('draft', 'published')"
                : "status = 'published'";
            $layoutOrderSql = $builderPreviewActive
                ? "CASE WHEN status = 'draft' THEN 0 ELSE 1 END, updated_at DESC, id DESC"
                : "updated_at DESC, id DESC";
            $stmt = $conn->prepare(
                "SELECT layout_json
                 FROM theme_layouts
                 WHERE theme_name = :theme_name
                   AND page_slug = :page_slug
                   AND " . $layoutStatusSql . "
                 ORDER BY " . $layoutOrderSql . "
                 LIMIT 1",
            );
```
Also add `$builderPreviewActive,` to the `$fetchPublishedLayout = function (string $pageSlug) use (` list. Find:
```php
        $fetchPublishedLayout = function (string $pageSlug) use (
            $conn,
```
Replace with:
```php
        $fetchPublishedLayout = function (string $pageSlug) use (
            $builderPreviewActive,
            $conn,
```
(The inner closure is nested in the outer one; `$builderPreviewActive` is available there because Step 4B imported it.)

#### 4D. Colour query: prefer draft only in preview mode
Find:
```php
                "SELECT color_vars_json
                                 FROM theme_builder_theme_settings
                                 WHERE theme_name=:theme
                                   AND status = 'published'
                                 LIMIT 1",
```
Replace with:
```php
                $builderPreviewActive
                    ? "SELECT color_vars_json
                                 FROM theme_builder_theme_settings
                                 WHERE theme_name=:theme
                                   AND status IN ('draft', 'published')
                                 ORDER BY CASE WHEN status = 'draft' THEN 0 ELSE 1 END
                                 LIMIT 1"
                    : "SELECT color_vars_json
                                 FROM theme_builder_theme_settings
                                 WHERE theme_name=:theme
                                   AND status = 'published'
                                 LIMIT 1",
```

Verification:
- `C:\xampp\php\php.exe -l index.php` -> `No syntax errors detected`.
- `Select-String -Path index.php -Pattern 'builderPreviewActive'` returns at least 7 matches (declaration, condition, 2 `use` lists, 2 ternaries in 4C, 1 in 4D).
- Behaviour check (needs XAMPP running; skip if not): in the builder open ... menu -> Preview on your phone (after Step 7) and open the link in a private window; the page must show the draft. Without the link the live page is unchanged.
- VERIFY (read, do not change): `Select-String -Path index.php -Pattern 'cache' -CaseSensitive:$false | Select-Object -First 15`. If a full-page HTML cache is applied before this code, add `&& !$builderPreviewActive` to the condition that serves cached pages. If none exists, change nothing.

---

## STEP 5 - Vendor the QR library (offline, no third party)

### File: `assets/vendor/qrcode-generator/qrcode.js` (create by download)
Current State: does not exist. Library: `qrcode-generator` 1.4.4 (MIT licence, by Kazuhiko Arase). It defines the global function `qrcode(typeNumber, errorCorrectionLevel)`.

Action:
```powershell
New-Item -ItemType Directory -Force assets\vendor\qrcode-generator | Out-Null
Invoke-WebRequest -Uri "https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js" -OutFile "assets\vendor\qrcode-generator\qrcode.js"
(Get-Item assets\vendor\qrcode-generator\qrcode.js).Length
Select-String -Path assets\vendor\qrcode-generator\qrcode.js -Pattern "createDataURL" | Select-Object -First 1
```
Do NOT put it in `assets/js/builder/` (the ES5 linter scans that folder).

Verification:
- File length is greater than 20000 bytes and the `createDataURL` match is printed.
- If the download fails (offline), stop and report; do not write a QR encoder by hand.

---

## STEP 6 - Template: `core/temp/admin/appearance/themes-builder.php`

Context injection: the file is PHP + HTML. `$builderAssetVersion("assets/...")` returns a cache-busting string and `site_url("assets/...")` returns the URL. Existing ids that must not change: `tbPhonePreview`, `bldPhoneModal`, `bldPhoneQr`, `bldPhoneUrl`, `bldPhoneCopy`, `bldPhoneFallback`, `bldPhoneClose`, `bldGoLiveChecks`, `bldGoLiveConfirm`, `bldGoLivePage`, `tbGridOverlay`, `tbDarkCanvas`.

#### 6A. Load the QR library before `editor-app.js`
Find:
```php
<script src="<?= site_url(
    "assets/js/builder/editor-app.js",
) ?>?v=<?= $builderAssetVersion("assets/js/builder/editor-app.js") ?>"></script>
```
Replace with:
```php
<script src="<?= site_url(
    "assets/vendor/qrcode-generator/qrcode.js",
) ?>?v=<?= $builderAssetVersion(
    "assets/vendor/qrcode-generator/qrcode.js",
) ?>"></script>
<script src="<?= site_url(
    "assets/js/builder/editor-app.js",
) ?>?v=<?= $builderAssetVersion("assets/js/builder/editor-app.js") ?>"></script>
```

#### 6B. Turn on the phone preview menu item
Find:
```html
<button type="button" id="tbPhonePreview" role="menuitem" hidden><i class="fa-solid fa-qrcode" aria-hidden="true"></i><span><strong>Preview on your phone</strong><small>Coming soon</small></span></button>
```
Replace with:
```html
<button type="button" id="tbPhonePreview" role="menuitem"><i class="fa-solid fa-qrcode" aria-hidden="true"></i><span><strong>Preview on your phone</strong><small>Scan a code to see your saved draft</small></span></button>
```

#### 6C. Rewrite the phone modal text (lines ~780-799)
Find:
```html
    <div class="bld-modal__eye">Open on your phone</div>
    <h2 class="bld-modal__title" id="bldPhoneTitle">Continue on your phone</h2>
    <p class="bld-phone-intro">Scan the code with your phone camera, then sign in as an admin to keep editing. Your work stays private - only signed-in admins can open this.</p>
```
Replace with:
```html
    <div class="bld-modal__eye">Preview on your phone</div>
    <h2 class="bld-modal__title" id="bldPhoneTitle">See your draft on your phone</h2>
    <p class="bld-phone-intro">Point your phone camera at the code. You will see your saved draft, exactly as it will look after you go live. Nobody can change anything from this link.</p>
```
Find:
```html
        <label class="fi-label" for="bldPhoneUrl">Editor address</label>
```
Replace with:
```html
        <label class="fi-label" for="bldPhoneUrl">Preview address</label>
```
Find:
```html
    <p class="bld-phone-fallback" id="bldPhoneFallback" hidden>The QR image could not be loaded. Copy the link below instead.</p>
```
Replace with:
```html
    <p class="bld-phone-expiry" id="bldPhoneExpiry"></p>
    <p class="bld-phone-fallback" id="bldPhoneFallback" hidden>The QR code could not be drawn. Copy the preview address instead.</p>
```
Find:
```html
<img id="bldPhoneQr" alt="QR code that opens this editor on your phone" width="168" height="168" loading="lazy">
```
Replace with:
```html
<img id="bldPhoneQr" alt="QR code that opens a private preview of your draft on your phone" width="168" height="168">
```

#### 6D. Go live modal: list of everything that will publish (B1)
Find:
```html
        <div><strong>Page: <span id="bldGoLivePage">this page</span></strong><span>Your saved draft replaces the live version of this page. Only this page changes - every other page stays exactly as it is.</span></div>
```
Replace with:
```html
        <div><strong>Page: <span id="bldGoLivePage">this page</span></strong><span>Your saved draft replaces the live version of this page.</span></div>
```
Find:
```html
    <div class="bld-golive-checks" id="bldGoLiveChecks" aria-live="polite" hidden></div>
```
Replace with:
```html
    <div class="bld-golive-list" id="bldGoLiveList" hidden></div>
    <div class="bld-golive-checks" id="bldGoLiveChecks" aria-live="polite" hidden></div>
```

#### 6E. Simpler ... menu in Simple mode (B6)
Hide the "View" group (grid overlay, dark canvas) in Simple mode by tagging it as Pro-only. Find:
```html
          <div class="tb-more-menu__label" role="presentation">View</div>
          <button type="button" id="tbGridOverlay" role="menuitem"
```
Replace with:
```html
          <div class="tb-more-menu__label tb-pro-only" role="presentation">View</div>
          <button type="button" id="tbGridOverlay" role="menuitem" class="tb-pro-only"
```
Find:
```html
          <button type="button" id="tbDarkCanvas" role="menuitem"
```
Replace with:
```html
          <button type="button" id="tbDarkCanvas" role="menuitem" class="tb-pro-only"
```
(The `title="..."` attributes that follow each button stay unchanged.)

Verification:
- `C:\xampp\php\php.exe -l core\temp\admin\appearance\themes-builder.php` -> no syntax errors.
- `Select-String -Path core\temp\admin\appearance\themes-builder.php -Pattern 'bldGoLiveList|bldPhoneExpiry|qrcode-generator'` returns 3 distinct matches.
- `Select-String -Path core\temp\admin\appearance\themes-builder.php -Pattern 'Coming soon'` returns 0 matches.
- `C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php` passes.

---

## STEP 7 - JS: phone preview with signed link and local QR

### File: `assets/js/builder/editor-app.js`
Context injection (names that already exist in this file): `getEndpoints(page)`, `activePage`, `activeState()`, `saveDraft(options)`, `requestBuilderJson(url, options)`, `CSRF`, `SITE_URL`, `toast(message, type, ms)`, `openBuilderModal(modal, focusEl)`, `closeBuilderModal(modal)`, `on(el, evt, fn)`. Library global: `window.qrcode`.

#### 7A. Register the endpoint
Find:
```js
      themeSettingsLoad: base + "/theme-settings-load",
```
Replace with:
```js
      themeSettingsLoad: base + "/theme-settings-load",
      previewLink: base + "/preview-link",
```

#### 7B. Replace the phone button handler (inside `setupPreviewTools`)
Find (the whole handler body; the lines start with `on(phoneBtn, "click", function () {`):
```js
      on(phoneBtn, "click", function () {
        var url = window.location.href;
        if (phoneUrl) phoneUrl.value = url;
        // Round A: no external QR service. The menu item is hidden until the
        // signed draft-preview link ships (Round B). Never send the admin
        // address to a third party.
        if (phoneQr) {
          phoneQr.hidden = true;
          if (phoneFallback) phoneFallback.hidden = false;
        }
        openBuilderModal(phoneModal, phoneCopy || phoneClose);
      });
```
Replace with:
```js
      var phoneExpiry = document.getElementById("bldPhoneExpiry");

      // The QR code is drawn in the browser. Nothing is sent to a third party.
      function renderLocalQr(text) {
        if (!phoneQr) return;
        try {
          if (typeof window.qrcode !== "function") {
            throw new Error("QR library missing");
          }
          var qr = window.qrcode(0, "M");
          qr.addData(text);
          qr.make();
          phoneQr.src = qr.createDataURL(4, 8);
          phoneQr.hidden = false;
          if (phoneFallback) phoneFallback.hidden = true;
        } catch (error) {
          phoneQr.hidden = true;
          if (phoneFallback) phoneFallback.hidden = false;
        }
      }

      on(phoneBtn, "click", function () {
        if (phoneBtn.disabled) return;
        phoneBtn.disabled = true;
        var savePromise = activeState().dirty
          ? saveDraft({ silent: true, force: true })
          : Promise.resolve();
        savePromise
          .then(function () {
            return requestBuilderJson(getEndpoints(activePage).previewLink, {
              method: "POST",
              headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": CSRF,
              },
              credentials: "same-origin",
              body: "{}",
            });
          })
          .then(function (res) {
            if (!res || !res.token) {
              throw new Error("No preview link was returned.");
            }
            var url =
              SITE_URL.replace(/\/+$/, "") +
              "/?bld_preview=" +
              encodeURIComponent(res.token);
            if (phoneUrl) phoneUrl.value = url;
            var minutes = Math.max(
              1,
              Math.round((Number(res.expires_in) || 1800) / 60),
            );
            if (phoneExpiry) {
              phoneExpiry.textContent =
                "This link stops working in about " + minutes + " minutes.";
            }
            renderLocalQr(url);
            openBuilderModal(phoneModal, phoneCopy || phoneClose);
          })
          .catch(function (error) {
            toast(
              (error && error.message
                ? error.message
                : "Could not create the preview link.") +
                " Save your draft and try again.",
              "error",
              5000,
            );
          })
          .finally(function () {
            phoneBtn.disabled = false;
          });
      });
```

#### 7C. Fix the copy-button wording
Find:
```js
            toast("Editor link copied. Open it on your phone.", "success", 2600);
```
Replace with:
```js
            toast("Preview link copied. Open it on your phone.", "success", 2600);
```
Find (inside the copy handler):
```js
          var value = phoneUrl ? phoneUrl.value : window.location.href;
```
Replace with:
```js
          var value = phoneUrl ? phoneUrl.value : "";
```

Verification:
- `node --check assets/js/builder/editor-app.js` exits 0.
- `Select-String -Path assets\js\builder\editor-app.js -Pattern 'api.qrserver'` returns 0 matches.
- `Select-String -Path assets\js\builder\editor-app.js -Pattern 'previewLink'` returns at least 2 matches.
- `npm run lint:builder` exits 0 (ES5 rule).

---

## STEP 8 - JS: "Go live with everything" (B1 + B7) in `editor-app.js`

Context injection: `_serverDraftPages` (map slug -> boolean), `_brandDraftPending` (boolean), `pageStates` (map slug -> `{dirty, loadedStatus, ...}`), `stateFor(slug)`, `normalizePageSlug(slug)`, `currentPage()`, `BUILDER_PAGES` (map slug -> label), `executePublishWorkflow(page)` (existing, defined near the comment `// -- Pre-publish checks (review screen) -----`), `invalidatePageStatusDots()`, `updateGoLiveCounter()`, `setBrandDraftPending(bool)`, `escapeHtml(str)`, `handleBuilderRequestError(err)`, `getEndpoints(page)` (keys `status`, `publish`, `themeSettingsLoad`, `themeSettingsPublish`), `CSRF`.

#### 8A. Make `executePublishWorkflow` report success or failure
Find:
```js
      .catch(handleBuilderRequestError)
      .finally(function () {
        isPublishing = false;
        setBuilderBusy(false);
        toggleAudienceSelect();
      });
  }
```
Replace with:
```js
      .then(function () {
        return true;
      })
      .catch(function (error) {
        handleBuilderRequestError(error);
        return false;
      })
      .finally(function () {
        isPublishing = false;
        setBuilderBusy(false);
        toggleAudienceSelect();
      });
  }
```

#### 8B. Add the new functions
Find the comment line:
```js
  // -- Pre-publish checks (review screen) -----
```
Insert the following block IMMEDIATELY BEFORE that line (do not modify the comment):
```js
  // -- Go live with everything: pages + brand colours -----
  // Uses only existing endpoints. Pages are published one after another so a
  // failure in one page never blocks the others; one summary toast follows.
  function listPendingPublishItems() {
    var current = normalizePageSlug(currentPage());
    var items = [];
    var seen = {};
    function addPage(slug) {
      if (seen[slug]) return;
      seen[slug] = true;
      items.push({
        kind: "page",
        slug: slug,
        label: (BUILDER_PAGES && BUILDER_PAGES[slug]) || slug,
      });
    }
    var currentState = stateFor(current);
    if (
      currentState.dirty ||
      currentState.loadedStatus === "draft" ||
      _serverDraftPages[current]
    ) {
      addPage(current);
    }
    Object.keys(_serverDraftPages).forEach(function (slug) {
      if (!_serverDraftPages[slug]) return;
      var st = pageStates[slug];
      // Published in this session: live even if the status list is stale.
      if (st && st.loadedStatus === "published" && !st.dirty) return;
      addPage(slug);
    });
    Object.keys(pageStates).forEach(function (slug) {
      var st = pageStates[slug];
      if (st && (st.dirty || st.loadedStatus === "draft")) addPage(slug);
    });
    if (_brandDraftPending) {
      items.push({ kind: "brand", label: "Brand colours" });
    }
    return items;
  }

  function publishOtherPage(slug) {
    return requestBuilderJson(getEndpoints(slug).status, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (st) {
        if (!st || !st.draft || !st.draft.exists || !st.draft.checksum) {
          // Nothing saved on the server for this page, so there is nothing to publish.
          return true;
        }
        return requestBuilderJson(getEndpoints(slug).publish, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({ expected_checksum: st.draft.checksum }),
        }).then(function () {
          _serverDraftPages[slug] = false;
          if (pageStates[slug]) {
            pageStates[slug].loadedStatus = "published";
            pageStates[slug].dirty = false;
          }
          return true;
        });
      })
      .catch(function () {
        return false;
      });
  }

  function publishBrandDraft() {
    // Always re-read the draft checksum from the server: it changes every
    // time the colours are saved.
    return requestBuilderJson(getEndpoints(activePage).themeSettingsLoad, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (res) {
        if (!res || res.status !== "draft" || !res.checksum) {
          setBrandDraftPending(false);
          return true;
        }
        return requestBuilderJson(getEndpoints(activePage).themeSettingsPublish, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({ expected_checksum: res.checksum }),
        }).then(function () {
          setBrandDraftPending(false);
          return true;
        });
      })
      .catch(function () {
        return false;
      });
  }

  function publishEverything() {
    var items = listPendingPublishItems();
    var current = normalizePageSlug(currentPage());
    var summary = { done: [], failed: [] };
    var chain = Promise.resolve();
    items.forEach(function (item) {
      chain = chain.then(function () {
        var job;
        if (item.kind === "brand") {
          job = publishBrandDraft();
        } else if (item.slug === current) {
          job = executePublishWorkflow(current);
        } else {
          job = publishOtherPage(item.slug);
        }
        return job.then(
          function (ok) {
            (ok ? summary.done : summary.failed).push(item.label);
          },
          function () {
            summary.failed.push(item.label);
          },
        );
      });
    });
    return chain.then(function () {
      invalidatePageStatusDots();
      updateGoLiveCounter();
      if (summary.failed.length) {
        toast(
          "These did not go live: " +
            summary.failed.join(", ") +
            ". Everything else is live. Open the item, save it, and press Go live again.",
          "error",
          9000,
        );
      } else if (summary.done.length > 1) {
        toast("Everything is live: " + summary.done.join(", ") + ".", "success", 6000);
      }
    });
  }

  function renderGoLiveList() {
    var host = document.getElementById("bldGoLiveList");
    var confirmBtn = document.getElementById("bldGoLiveConfirm");
    if (!host) return;
    var items = listPendingPublishItems();
    var multiple =
      items.length > 1 || (items.length === 1 && items[0].kind === "brand");
    if (!multiple) {
      host.hidden = true;
      host.innerHTML = "";
      if (confirmBtn) confirmBtn.textContent = "Yes, go live";
      return;
    }
    var html = "<strong>These go live together</strong><ul>";
    items.forEach(function (item) {
      html +=
        '<li><i class="fa-solid ' +
        (item.kind === "brand" ? "fa-palette" : "fa-file-lines") +
        '" aria-hidden="true"></i><span>' +
        escapeHtml(item.label) +
        "</span></li>";
    });
    html += "</ul>";
    host.innerHTML = html;
    host.hidden = false;
    if (confirmBtn) {
      confirmBtn.textContent =
        items.length === 1
          ? "Yes, make it live"
          : "Yes, go live with all " + items.length;
    }
  }

```

#### 8C. Show the list when the review opens, and drop the old "colours are separate" toast
Find:
```js
      renderGoLiveChecks();
      loadGoLiveCompare(publishPage);
      openBuilderModal(goLiveModal, goLiveConfirm);
      if (_brandDraftPending) {
        toast(
          "Your colour changes are separate. Open Brand and press Make colours live to publish them too.",
          "info",
          6000,
        );
      }
      return;
```
Replace with:
```js
      renderGoLiveChecks();
      renderGoLiveList();
      loadGoLiveCompare(publishPage);
      openBuilderModal(goLiveModal, goLiveConfirm);
      return;
```

#### 8D. Confirm button publishes everything when more than one item is pending
Find:
```js
      on(goLiveConfirm, "click", function () {
        closeBuilderModal(goLiveModal);
        checkChecklistStep(5);
        executePublishWorkflow(normalizePageSlug(currentPage()));
      });
```
Replace with:
```js
      on(goLiveConfirm, "click", function () {
        closeBuilderModal(goLiveModal);
        checkChecklistStep(5);
        var pendingItems = listPendingPublishItems();
        if (
          pendingItems.length > 1 ||
          (pendingItems.length === 1 && pendingItems[0].kind === "brand")
        ) {
          publishEverything();
          return;
        }
        executePublishWorkflow(normalizePageSlug(currentPage()));
      });
```

#### 8E. Read the colour draft state from the server (B7)
Find:
```js
      resetBuilderColorControlsToDefaults();
      applyLoadedColorVars(response.color_vars || {});
      return response;
```
Replace with:
```js
      resetBuilderColorControlsToDefaults();
      applyLoadedColorVars(response.color_vars || {});
      setBrandDraftPending(response.status === "draft");
      return response;
```

Verification:
- `node --check assets/js/builder/editor-app.js` exits 0; `npm run lint:builder` exits 0.
- `Select-String -Path assets\js\builder\editor-app.js -Pattern 'function publishEverything|function listPendingPublishItems|function renderGoLiveList|function publishBrandDraft|function publishOtherPage'` returns 5 matches.
- `Select-String -Path assets\js\builder\editor-app.js -Pattern 'Your colour changes are separate'` returns 0 matches.
- `npm run test:builder:js` still exits 0. If `editor_ux_contract_test.js` or `v6_integrity_contract_test.js` fails on a text assertion about the removed toast, update only that assertion string to match the new code.
- VERIFY (read): when the admin switches pages in the builder, does the previous page get saved as a draft? Run `Select-String -Path assets\js\builder\editor-app.js -Pattern 'switchPage|loadPageContent\(' | Select-Object -First 12`. If switching does NOT save, `publishOtherPage` skips such a page silently (nothing on the server). In that case add this sentence to the final report: "Pages edited but not saved before switching are not published." Do not change behaviour.

---

## STEP 9 - JS: "Show me" buttons on Go live checks (B3) in `editor-app.js`

Context injection: `collectPrePublishIssues()` builds `issues` from four arrays: `missingAlt`, `emptyLinks`, `placeholderText`, `tinyText` (arrays of text labels). `renderGoLiveChecks()` turns `issues` into HTML. `editor` is the GrapesJS instance. `closeBuilderModal(modal)` and `toast()` exist.

#### 9A. Remember the components, not just their labels
Do each replacement below inside `collectPrePublishIssues`.

Find: `    var missingAlt = [];`
Replace: `    var missingAlt = [];\n    var missingAltTargets = [];`

Find: `        missingAlt.push(componentDisplayLabel(component));`
Replace: `        missingAlt.push(componentDisplayLabel(component));\n        missingAltTargets.push(component);`

Find: `        icon: "fa-regular fa-image",`
Replace: `        icon: "fa-regular fa-image",\n        targets: missingAltTargets,`

Find: `    var emptyLinks = [];`
Replace: `    var emptyLinks = [];\n    var emptyLinkTargets = [];`

Find: `        emptyLinks.push(componentDisplayLabel(component));`
Replace: `        emptyLinks.push(componentDisplayLabel(component));\n        emptyLinkTargets.push(component);`

Find: `        icon: "fa-solid fa-link-slash",`
Replace: `        icon: "fa-solid fa-link-slash",\n        targets: emptyLinkTargets,`

Find: `    var placeholderText = [];`
Replace: `    var placeholderText = [];\n    var placeholderTargets = [];`

Find: `          placeholderText.push(componentDisplayLabel(component));`
Replace: `          placeholderText.push(componentDisplayLabel(component));\n          placeholderTargets.push(component);`

Find: `        icon: "fa-solid fa-keyboard",`
Replace: `        icon: "fa-solid fa-keyboard",\n        targets: placeholderTargets,`

Find: `    var tinyText = [];`
Replace: `    var tinyText = [];\n    var tinyTargets = [];`

Find: `            tinyText.push(componentDisplayLabel(component));`
Replace: `            tinyText.push(componentDisplayLabel(component));\n            tinyTargets.push(component);`

Find: `        icon: "fa-solid fa-text-height",`
Replace: `        icon: "fa-solid fa-text-height",\n        targets: tinyTargets,`

#### 9B. Render the button and handle the click
In `renderGoLiveChecks`, Find:
```js
    issues.forEach(function (issue) {
      html +=
        '<div class="bld-golive-check"><i class="fa-solid ' +
        issue.icon +
        '" aria-hidden="true"></i><div><strong>' +
        escapeHtml(issue.title) +
        "</strong><span>" +
        escapeHtml(issue.detail) +
        "</span></div></div>";
    });
```
Replace with:
```js
    issues.forEach(function (issue, issueIndex) {
      var fixButton = "";
      if (issue.targets && issue.targets.length) {
        fixButton =
          '<button type="button" class="bld-golive-fix" data-fix-issue="' +
          issueIndex +
          '">' +
          (issue.targets.length > 1 ? "Show me the first one" : "Show me") +
          "</button>";
      }
      html +=
        '<div class="bld-golive-check"><i class="fa-solid ' +
        issue.icon +
        '" aria-hidden="true"></i><div><strong>' +
        escapeHtml(issue.title) +
        "</strong><span>" +
        escapeHtml(issue.detail) +
        "</span>" +
        fixButton +
        "</div></div>";
    });
```
Then Find (the line right after the hint paragraph is added):
```js
    host.innerHTML = html;
  }
```
(the one at the END of `renderGoLiveChecks`, after `These are suggestions - you can still go live and fix them later.`). Replace with:
```js
    host.innerHTML = html;
    host.onclick = function (event) {
      var btn =
        event.target && event.target.closest
          ? event.target.closest("[data-fix-issue]")
          : null;
      if (!btn) return;
      var issue = issues[parseInt(btn.getAttribute("data-fix-issue"), 10)];
      var target = issue && issue.targets ? issue.targets[0] : null;
      if (!target) return;
      var modal = document.getElementById("bldGoLiveModal");
      if (modal) closeBuilderModal(modal);
      try {
        editor.select(target);
        var targetEl = target.getEl ? target.getEl() : null;
        if (targetEl && targetEl.scrollIntoView) {
          targetEl.scrollIntoView({ block: "center" });
        }
      } catch (error) {
        // Selection is a convenience; the modal is already closed.
      }
      toast(
        "Selected it for you. Fix it in the Edit panel, then press Go live again.",
        "info",
        5000,
      );
    };
```

Verification:
- `node --check assets/js/builder/editor-app.js` exits 0; `npm run lint:builder` exits 0.
- `Select-String -Path assets\js\builder\editor-app.js -Pattern 'data-fix-issue'` returns at least 2 matches.
- `Select-String -Path assets\js\builder\editor-app.js -Pattern 'targets: (missingAltTargets|emptyLinkTargets|placeholderTargets|tinyTargets)'` returns 4 matches.

---

## STEP 10 - JS: locked-part note and two more Quick fixes (B4, B5) in `friendly-inspector.js`

### File: `assets/js/builder/friendly-inspector.js`
Context injection: inside `renderInspector(editor, container, options)`: `isBaseNode` (true when the selected element is built into the theme), `html` (string being built), `quickFixHtml`, `quickAllowedProperties` (array or null), `hasChildren`, `tag`, `quickTextTags`. `applyControl` has `case "quick-text-larger":` and `setStyle(component, property, value)`.

#### 10A. Locked-part note
Find:
```js
    var html = "";

    function groupHead(key, label, icon) {
```
(the FIRST occurrence that sits directly after `var binding = attrs["data-bld-bind"] || "";` inside `renderInspector`.)
Replace with:
```js
    var html = "";

    if (isBaseNode) {
      html +=
        '<div class="fi-lock-note" role="note">' +
        '<i class="fa-solid fa-lock" aria-hidden="true"></i>' +
        "<div><strong>Built into your theme</strong>" +
        "<span>You can change how this looks and, where allowed, its text. " +
        "It cannot be deleted or moved, so your site always keeps working.</span></div>" +
        "</div>";
    }

    function groupHead(key, label, icon) {
```

#### 10B. New quick-fix cases
Find:
```js
      case "reset-group":
        var resetProps = String(control.getAttribute("data-reset-props") || "")
```
Replace with:
```js
      case "quick-center":
        setStyle(component, "text-align", "center");
        break;
      case "quick-bold":
        setStyle(component, "font-weight", "700");
        break;
      case "reset-group":
        var resetProps = String(control.getAttribute("data-reset-props") || "")
```

#### 10C. Show the two buttons next to "Make the text larger"
Find:
```js
        "<span>Make the text larger</span></button>";
    }
    if (quickFixHtml) {
```
Replace with:
```js
        "<span>Make the text larger</span></button>";
      if (
        !isBaseNode ||
        (quickAllowedProperties &&
          quickAllowedProperties.indexOf("text-align") !== -1)
      ) {
        quickFixHtml +=
          '<button type="button" class="fi-quickfix" data-fi-action="quick-center">' +
          '<i class="fa-solid fa-align-center" aria-hidden="true"></i>' +
          "<span>Centre the text</span></button>";
      }
      if (
        !isBaseNode ||
        (quickAllowedProperties &&
          quickAllowedProperties.indexOf("font-weight") !== -1)
      ) {
        quickFixHtml +=
          '<button type="button" class="fi-quickfix" data-fi-action="quick-bold">' +
          '<i class="fa-solid fa-bold" aria-hidden="true"></i>' +
          "<span>Make the text bold</span></button>";
      }
    }
    if (quickFixHtml) {
```

Verification:
- `node --check assets/js/builder/friendly-inspector.js` exits 0; `npm run lint:builder` exits 0.
- `Select-String -Path assets\js\builder\friendly-inspector.js -Pattern 'quick-center|quick-bold|fi-lock-note'` returns at least 5 matches.
- `node tests/theme_builder/editor_selection_contract_test.js` and `node tests/theme_builder/inspector_image_contract_test.js` pass.

---

## STEP 11 - CSS (B1, B3, B4, B6) in `assets/css/admin/builder.css`

Current State: ~119 KB. Existing custom properties used in this file: `--bld-fg-mute`, `--bld-font-mono`. The Round A block is already at the end of the file.
Action: APPEND the following to the END of the file (do not edit existing rules):
```css

/* ---- Round B: Go live list, Show me, lock note, phone preview, Simple-mode top bar ---- */
.bld-golive-list {
  margin: 12px 0;
  padding: 12px 14px;
  border: 1px solid rgba(255, 255, 255, 0.14);
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.04);
}
.bld-golive-list strong {
  display: block;
  margin-bottom: 8px;
  font-size: 13px;
}
.bld-golive-list ul {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 6px;
}
.bld-golive-list li {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
}
.bld-golive-fix {
  display: inline-block;
  margin-top: 8px;
  padding: 6px 12px;
  border: 1px solid currentColor;
  border-radius: 8px;
  background: transparent;
  color: inherit;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}
.bld-golive-fix:hover,
.bld-golive-fix:focus-visible {
  background: rgba(255, 255, 255, 0.1);
}
.fi-lock-note {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  margin: 0 0 12px;
  padding: 10px 12px;
  border: 1px dashed rgba(255, 255, 255, 0.25);
  border-radius: 10px;
  font-size: 12px;
  line-height: 1.45;
}
.fi-lock-note strong {
  display: block;
  font-size: 12px;
}
.fi-lock-note span {
  display: block;
  opacity: 0.85;
}
.bld-phone-expiry {
  margin: 8px 0 0;
  font-size: 12px;
  opacity: 0.8;
}
body.bld-mode-simple .tb-command-trigger span,
body.bld-mode-simple .tb-command-trigger kbd {
  display: none;
}
body.bld-mode-simple #tbTimestamp {
  display: none !important;
}
body.bld-mode-simple .tb-eyebrow {
  display: none;
}
```

Verification:
- `Select-String -Path assets\css\admin\builder.css -Pattern 'Round B:'` returns 1 match.
- Brace balance: `$t = Get-Content assets\css\admin\builder.css -Raw; ($t.ToCharArray() | Where-Object { $_ -eq '{' }).Count -eq ($t.ToCharArray() | Where-Object { $_ -eq '}' }).Count` prints `True`.

---

## STEP 12 - Tests

### File: `tests/theme_builder/round_b_ux_contract_test.js` (create)
Context injection: Node, CommonJS. Reads source files as text. Same style as `tests/theme_builder/round_a_ux_contract_test.js` (a list of `[name, boolean]` pairs, exit code 1 on failure).

Action: create with exactly:
```js
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const inspector = read("assets/js/builder/friendly-inspector.js");
const css = read("assets/css/admin/builder.css");
const template = read("core/temp/admin/appearance/themes-builder.php");
const appearance = read("core/module/admin/appearance.php");
const indexPhp = read("index.php");
const lib = read("core/lib/theme_builder_preview_link.php");

const assertions = [
  ["publishEverything exists", editor.includes("function publishEverything")],
  ["pending list helper exists", editor.includes("function listPendingPublishItems")],
  ["go live list rendered", editor.includes("function renderGoLiveList") && template.includes('id="bldGoLiveList"')],
  ["executePublishWorkflow reports failure", editor.includes("handleBuilderRequestError(error);\n        return false;")],
  ["brand draft read from server", editor.includes('setBrandDraftPending(response.status === "draft")')],
  ["settings-load returns status", appearance.includes('"status" => $row["status"] ?? null')],
  ["preview-link action exists", appearance.includes('$builderAction == "preview-link"')],
  ["preview-link is POST only", /preview-link[\s\S]{0,400}REQUEST_METHOD/.test(appearance)],
  ["preview token hashed", lib.includes('hash("sha256", $token)')],
  ["preview token format checked", lib.includes("[a-f0-9]{48}")],
  ["storefront honours preview flag", indexPhp.includes("$builderPreviewActive") && indexPhp.includes("bld_preview")],
  ["storefront sends noindex for previews", indexPhp.includes("X-Robots-Tag: noindex")],
  ["no third-party QR call", !editor.includes("api.qrserver.com")],
  ["QR drawn locally", editor.includes("window.qrcode(0") && template.includes("qrcode-generator/qrcode.js")],
  ["phone item enabled", !/id="tbPhonePreview"[^>]*hidden/.test(template)],
  ["Show me buttons", editor.includes("data-fix-issue") && css.includes(".bld-golive-fix")],
  ["lock note", inspector.includes("fi-lock-note") && css.includes(".fi-lock-note")],
  ["extra quick fixes", inspector.includes('case "quick-center"') && inspector.includes('case "quick-bold"')],
  ["View menu group is Pro-only", /tb-more-menu__label tb-pro-only"[^>]*>View</.test(template)],
  ["old separate-colour toast removed", !editor.includes("Your colour changes are separate")],
];

const failures = assertions.filter(function (a) {
  return !a[1];
});
assertions.forEach(function (a) {
  console.log((a[1] ? "PASS " : "FAIL ") + a[0]);
});
if (failures.length) {
  console.error(failures.length + " Round B assertion(s) failed.");
  process.exit(1);
}
console.log("Round B UX contract: all " + assertions.length + " checks passed.");
```

### File: `tests/theme_builder/preview_link_contract_test.php` (create)
Context injection: plain PHP CLI script; no database. Same style as the other `tests/theme_builder/*_test.php` files (print PASS/FAIL, `exit(1)` on failure).

Action: create with exactly:
```php
<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$lib = (string) file_get_contents($root . "/core/lib/theme_builder_preview_link.php");
$failures = [];

function check(string $name, bool $ok, array &$failures): void
{
    echo ($ok ? "PASS " : "FAIL ") . $name . PHP_EOL;
    if (!$ok) {
        $failures[] = $name;
    }
}

require_once $root . "/core/lib/theme_builder_preview_link.php";

check("create function defined", function_exists("themeBuilderPreviewLinkCreate"), $failures);
check("validate function defined", function_exists("themeBuilderPreviewLinkIsValid"), $failures);
check("table is created lazily", str_contains($lib, "CREATE TABLE IF NOT EXISTS theme_builder_preview_links"), $failures);
check("only hashes are stored", str_contains($lib, 'hash("sha256", $token)'), $failures);
check("expiry is checked in SQL", str_contains($lib, "expires_at > NOW()"), $failures);

// A malformed token must be rejected BEFORE any database access (null connection would fatal otherwise).
$rejected = true;
foreach (["", "abc", str_repeat("g", 48), str_repeat("a", 47), str_repeat("A", 48)] as $bad) {
    if (themeBuilderPreviewLinkIsValid(null, "Perfect", $bad) !== false) {
        $rejected = false;
    }
}
check("malformed tokens are rejected without a database", $rejected, $failures);

if ($failures) {
    fwrite(STDERR, count($failures) . " check(s) failed." . PHP_EOL);
    exit(1);
}
echo "preview_link_contract_test: all checks passed." . PHP_EOL;
```

### File: `package.json`
Find (inside `test:builder:js`, the very end of that string):
```
node tests/theme_builder/round_a_ux_contract_test.js"
```
Replace with:
```
node tests/theme_builder/round_a_ux_contract_test.js && node tests/theme_builder/round_b_ux_contract_test.js"
```
Find (inside `test:builder:php`, the end of that string):
```
php tests/theme_builder/preview_contract_test.php"
```
Replace with:
```
php tests/theme_builder/preview_contract_test.php && php tests/theme_builder/preview_link_contract_test.php"
```
(The scripts are on one JSON line each in the real file; if the file shows them wrapped, edit the same text without adding line breaks.)

Verification:
- `node tests/theme_builder/round_b_ux_contract_test.js` ends with `all 20 checks passed.`
- `C:\xampp\php\php.exe tests\theme_builder\preview_link_contract_test.php` ends with `all checks passed.`
- `node -e "JSON.parse(require('fs').readFileSync('package.json','utf8'))"` prints nothing (valid JSON).

---

## STEP 13 - Mirror to `public/assets` and run everything

Action:
```powershell
$pairs = @(
  @("assets\js\builder\editor-app.js",            "public\assets\js\builder\editor-app.js"),
  @("assets\js\builder\friendly-inspector.js",    "public\assets\js\builder\friendly-inspector.js"),
  @("assets\css\admin\builder.css",               "public\assets\css\admin\builder.css"),
  @("assets\vendor\qrcode-generator\qrcode.js",   "public\assets\vendor\qrcode-generator\qrcode.js")
)
foreach ($p in $pairs) {
  New-Item -ItemType Directory -Force (Split-Path $p[1]) | Out-Null
  Copy-Item $p[0] $p[1] -Force
  $a = (Get-FileHash $p[0]).Hash; $b = (Get-FileHash $p[1]).Hash
  "{0}  {1}" -f ($(if ($a -eq $b) {"MATCH"} else {"DIFFERENT"})), $p[0]
}
npm test
C:\xampp\php\php.exe tests\theme_builder\block_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
```
If `public\assets\css\admin\builder.css` is not the project's real mirror path, run `Get-ChildItem public -Recurse -Filter builder.css | Select-Object FullName` and mirror to the path that already exists.

Verification:
- Every line prints `MATCH`.
- `npm test` exits 0 (`$LASTEXITCODE -eq 0`).
- The three PHP tests pass. `publish_version_test` and `settings_publish_test` may print SKIP without `THEME_BUILDER_TEST_DSN`; that is expected.

---

## STEP 14 - Manual acceptance (a person does this in the browser)

| # | Action | Expected |
|---|---|---|
| 1 | Edit Home, save. Open Brand, change a colour, press **Save colours (private)**. Edit Dashboard, save. Press **Go live**. | Review lists Home, Dashboard and Brand colours. Button reads "Yes, go live with all 3". |
| 2 | Press the button. | One summary toast "Everything is live". The Go live counter badge disappears. The storefront shows all three changes. |
| 3 | Change a colour, save privately, **refresh the browser**. | Go live badge still shows 1 (B7). |
| 4 | Go live with only the colour change. | Button reads "Yes, make it live"; colours go live. |
| 5 | ... menu -> **Preview on your phone**. | Modal shows a QR code and a link containing `?bld_preview=`. No request to `api.qrserver.com` in the browser Network tab. |
| 6 | Open the link in a private window. | Storefront shows the saved draft. Close the private window, open the plain site URL: shows the live version. |
| 7 | Wait 31 minutes (or in the database run `UPDATE theme_builder_preview_links SET expires_at = NOW() - INTERVAL 1 MINUTE`) and reload the link. | Shows the live version, not the draft. |
| 8 | Add an image with no description, press Go live. | A "picture has no description" check shows a **Show me** button; clicking it closes the review and selects the image. |
| 9 | Select a theme-built element (for example the header logo). | Edit panel starts with "Built into your theme". |
| 10 | Select a text element. | Quick fixes include "Centre the text" and "Make the text bold"; both change the canvas immediately. |
| 11 | Switch to Simple mode. | ... menu has no "View" group; Search shows only the magnifier icon. |

---

## ROLLBACK
```powershell
git checkout -- index.php core/module/admin/appearance.php core/temp/admin/appearance/themes-builder.php assets/js/builder/editor-app.js assets/js/builder/friendly-inspector.js assets/css/admin/builder.css package.json
Remove-Item core\lib\theme_builder_preview_link.php, core\module\admin\migrations\20261010_theme_builder_preview_links.sql, tests\theme_builder\round_b_ux_contract_test.js, tests\theme_builder\preview_link_contract_test.php -ErrorAction SilentlyContinue
Remove-Item -Recurse assets\vendor\qrcode-generator, public\assets\vendor\qrcode-generator -ErrorAction SilentlyContinue
```
Then re-copy the three reverted asset files to `public/assets` (Step 13 mirror loop) and run `npm test`. Optional database cleanup: `DROP TABLE IF EXISTS theme_builder_preview_links;`.

> WARNING: `git checkout --` also discards Round A edits if Round A is not yet committed. Commit Round A first (`git add -A; git commit -m "Round A UX"`), then start Round B.

## Known limits (state these in the final report)
- A preview link shows the **saved** draft only. Unsaved canvas edits are saved automatically when the phone preview button is pressed.
- A preview link lets anyone who has it read the draft storefront for 30 minutes. It cannot change anything and is not indexed by search engines.
- Pages that need a signed-in customer (dashboard, orders) still ask the phone to log in as a normal customer.
- "Go live with everything" publishes pages one by one. If one fails, the others still go live and the summary names the failures.
- Unpublished edits on a page that was left without saving are not included.
