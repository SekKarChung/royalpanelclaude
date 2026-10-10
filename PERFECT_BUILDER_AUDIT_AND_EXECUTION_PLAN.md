# Perfect Theme Builder — Rounded Audit & Mini-Model Execution Plan

**Author role:** Lead Software Architect
**Scope:** `/admin/appearance/themes/Perfect/builder` and every file it loads
**Executor:** "Mini" code model — follow this document literally. Do not improvise.
**Rule:** Every edit is a Search & Replace with the EXACT original text shown below. If any original text is not found, STOP and report — do not guess.

---

## 0. GLOBAL CONTEXT FOR THE EXECUTOR (read before any edit)

### 0.1 Environment facts (verified)
| Fact | Value |
|---|---|
| Workspace root | `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026` |
| PHP binary | `C:\xampp\php\php.exe` (PHP 8.0.30 — NO PHP 8.1+ functions may be introduced) |
| Node | `node` v22 available on PATH |
| ESLint / Playwright | **NOT installed in node_modules** → never run `npm run lint:builder` or `npm run test:builder:e2e`. Use raw `node tests/...` commands below |
| Builder route | `/admin/appearance/themes/Perfect/builder?page=<slug>` |
| Local server | Start with `.\START_ROYALPANEL.bat` (prints the local URL). Admin credentials required for manual checks |

### 0.2 THE ASSET MIRROR LAW (most important operational rule)
`dev_router.php` serves `/assets/...` requests from **`public/assets/...` FIRST** and only falls back to root `assets/...`. The browser therefore loads the copy in `public/`.

**Therefore, EVERY time you edit any file under `assets/` you MUST then copy it to `public/assets/` and verify with a hash check, or your fix will not be visible and no test will catch it.**

Exact commands (PowerShell, run from workspace root):
```powershell
Copy-Item "assets\js\builder\editor-app.js" "public\assets\js\builder\editor-app.js" -Force
Copy-Item "assets\js\builder\friendly-inspector.js" "public\assets\js\builder\friendly-inspector.js" -Force
Copy-Item "assets\js\builder\smm-blocks.js" "public\assets\js\builder\smm-blocks.js" -Force
```
Hash verification (must print `True` for each pair):
```powershell
(Get-FileHash "assets\js\builder\editor-app.js").Hash -eq (Get-FileHash "public\assets\js\builder\editor-app.js").Hash
(Get-FileHash "assets\js\builder\friendly-inspector.js").Hash -eq (Get-FileHash "public\assets\js\builder\friendly-inspector.js").Hash
(Get-FileHash "assets\js\builder\smm-blocks.js").Hash -eq (Get-FileHash "public\assets\js\builder\smm-blocks.js").Hash
```
Cache-busting is automatic: `themes-builder.php` appends `filemtime()` of the **root** `assets/` file to the URL, and both copies are updated, so no manual cache clearing is needed.

### 0.3 Prohibited actions
- DO NOT run `git commit`, `git push`, `git checkout`, or any git write command.
- DO NOT run `npm install` / `npm ci`.
- DO NOT edit files under `public/` directly — always edit `assets/` then copy.
- DO NOT edit: `assets/vendor/grapesjs/grapes.min.js`, any `core/temp/client/Perfect/*.twig`, `core/lib/layout_renderer.php`, `core/lib/theme_builder_validator.php`, `core/lib/theme_builder_base_nodes.php`, `core/lib/theme_builder_preview_data.php`.
- DO NOT introduce PHP 8.1 syntax (`readonly`, `never`, `enum`, first-class callable `...`).

### 0.4 Fix registry (what this plan fixes)
| ID | Severity | File | One-line description |
|---|---|---|---|
| F-01 | Critical (JS crash) | `assets/js/builder/friendly-inspector.js` | Selecting an `<img>` inside a custom block throws `TypeError: Cannot read properties of undefined (reading 'indexOf')` because `attrWhitelist` is only defined for base nodes |
| F-02 | Critical (broken feature) | `assets/js/builder/editor-app.js` | "Restore to draft" from Version History always fails with HTTP 409 `DRAFT_CHANGED` when a draft exists, because the client never sends `expected_checksum` (server requires it, see `appearance.php` lines ~3093–3113) |
| F-03 | High (dead button) | `assets/js/builder/editor-app.js` | The "Revert Draft" button (`#bldColorRevert`) in the Color Scheme drawer has no event handler; the server endpoint `theme-settings-revert` exists but is never called |
| F-04 | High (acceptance B03/B04 fails) | `assets/js/builder/smm-blocks.js` | After a page switch the block panel still shows blocks that are unavailable for that page: `block.set("hidden", …)` does not hide rendered `.gjs-block` DOM elements in the bundled GrapesJS, and the DOM-toggling code was never implemented |
| F-05 | Medium (fragile) | `assets/js/builder/smm-blocks.js` | `bm.add("smm-custom-html", …)` is registered TWICE with the same id (line ~3506 "Advanced" and line ~3624 "Layout"); the second registration is silently ignored by the BlockManager collection |
| F-06 | Low (hardening) | `core/module/admin/appearance.php` | `theme-settings-save` uses a non-constant-time CSRF comparison (`$csrfHeader !== $_SESSION["csrf_token"]`) instead of `hash_equals()` used everywhere else |
| F-07 | Verify-only (do NOT change code) | `assets/js/builder/editor-app.js` | If StyleManager edits are applied to a page-SECTION via the Advanced tab, `serializeCssRules()` may abort the save with "Builder styles could not be serialized." — this is an intentional fail-closed contract. Verify manually; if it fails, REPORT ONLY (no code change) |

### 0.5 Baseline test results (verified today — after your edits the same commands must still pass)
```text
node --check assets/js/builder/editor-app.js                                     -> no output (OK)
node tests/theme_builder/editor_save_contract_test.js                            -> PASS
node tests/theme_builder/editor_ux_contract_test.js                              -> PASS
node tests/theme_builder/editor_serialization_test.js                            -> 9 passed
node tests/theme_builder/editor_selection_contract_test.js                       -> PASS
node tests/theme_builder/bootstrap_contract_test.js                              -> 14 passed
node tests/theme_builder/base_node_utils_test.js                                 -> PASS
node tests/theme_builder/editor_interactions_test.js                             -> PASS
C:\xampp\php\php.exe tests/theme_builder/validator_test.php                      -> 49 passed
C:\xampp\php\php.exe tests/theme_builder/template_contract_test.php              -> 65 passed
C:\xampp\php\php.exe tests/theme_builder/endpoint_contract_test.php              -> 11 passed
C:\xampp\php\php.exe tests/theme_builder/block_contract_test.php                 -> 171 passed
C:\xampp\php\php.exe tests/theme_builder/preview_contract_test.php               -> 20245 passed
```

### 0.6 Execution order
```text
Step 0: baseline snapshot  -> Step 1: F-01 friendly-inspector.js -> Step 2: F-02 + F-03 + F-04b editor-app.js
-> Step 3: F-04a + F-05 + blocksCount sync smm-blocks.js -> Step 4: F-06 appearance.php
-> Step 5: add regression tests -> Step 6: full suite + asset mirror + manual acceptance
```

---

## STEP 0 — Baseline snapshot (no edits)

**Action:** Run the following commands from the workspace root and confirm the outputs match §0.5 exactly. If any command fails BEFORE your edits, stop and report; do not start editing.

```powershell
C:\xampp\php\php.exe -v
node --check assets/js/builder/editor-app.js
node --check assets/js/builder/friendly-inspector.js
node --check assets/js/builder/smm-blocks.js
node tests/theme_builder/editor_save_contract_test.js
C:\xampp\php\php.exe tests/theme_builder/validator_test.php
```
**Verification:** PHP reports `PHP 8.0.30`; all test commands print `PASS` / exit code 0.

---

## STEP 1 — F-01: fix the friendly-inspector `<img>` crash

### File: `assets/js/builder/friendly-inspector.js`
**Current State:** Inside `renderInspector()`, `attrWhitelist` is declared with `var` INSIDE the `if (isBaseNode)` block (around line 501). The image-field rendering block (around line 554) dereferences `attrWhitelist.indexOf(...)` unconditionally, so when a custom (non-base) `<img>` component is selected, `attrWhitelist` is `undefined` and the function throws `TypeError`, breaking the entire inspector render.

**Context Injection (awareness only):**
- Whole file is one IIFE `(function () { "use strict"; ... })();` exporting `window.initFriendlyInspector`.
- Relevant in-scope variables in `renderInspector(editor, container, options)`: `context`, `isBaseNode` (boolean), `capabilities` (`{content: boolean, attributes: string[], multiple: boolean}`), `tag`, `showContentTextarea`, `showLinkUrl`, `showButtonLabel`, `showImageFields`, `attrs`.
- Loaded by `core/temp/admin/appearance/themes-builder.php` after `base-node-utils.js`. No imports; no PHP changes.

**Action (3 replacements in ONE SearchReplace call on this file):**

**Replacement 1 — Find:**
```js
      // For base nodes, only show controls that capabilities permit
      if (isBaseNode) {
        var attrWhitelist = capabilities.attributes || [];
        showLinkUrl = showLinkUrl && attrWhitelist.indexOf("href") !== -1;
```
**Replace with:**
```js
      // attrWhitelist must exist for BOTH modes: base nodes use their
      // capability whitelist, custom blocks allow every content control.
      var attrWhitelist = capabilities.attributes || [];

      // For base nodes, only show controls that capabilities permit
      if (isBaseNode) {
        showLinkUrl = showLinkUrl && attrWhitelist.indexOf("href") !== -1;
```

**Replacement 2 — Find:**
```js
          if (attrWhitelist.indexOf("src") !== -1) {
```
**Replace with:**
```js
          if (!isBaseNode || attrWhitelist.indexOf("src") !== -1) {
```

**Replacement 3 — Find:**
```js
          if (attrWhitelist.indexOf("alt") !== -1) {
```
**Replace with:**
```js
          if (!isBaseNode || attrWhitelist.indexOf("alt") !== -1) {
```

**Post-edit commands (run from workspace root):**
```powershell
node --check assets/js/builder/friendly-inspector.js
Copy-Item "assets\js\builder\friendly-inspector.js" "public\assets\js\builder\friendly-inspector.js" -Force
(Get-FileHash "assets\js\builder\friendly-inspector.js").Hash -eq (Get-FileHash "public\assets\js\builder\friendly-inspector.js").Hash
```
**Verification:**
- `node --check` prints nothing (syntax OK).
- Hash comparison prints `True`.
- Manual (after Step 3 too): open builder, drop the "Image" block (Layout category), click the image in the canvas → the Design inspector shows "Image URL" and "Alt Text" fields; browser console shows NO `TypeError`.

---

## STEP 2 — F-02 (restore checksum) + F-03 (color revert wiring) + F-04b (search honors policy) in `editor-app.js`

### File: `assets/js/builder/editor-app.js`
**Current State:**
1. `getEndpoints()` (around line 137) lists `themeSettingsLoad/Save/Publish` but NOT `themeSettingsRevert`.
2. The Version History restore click handler (around line 3421) posts `JSON.stringify({ version: selectedVersion })` only. The server (`core/module/admin/appearance.php`, `restore-version` branch, ~line 3093) responds `409 DRAFT_CHANGED` whenever a draft row exists and `expected_checksum` is missing. A draft usually exists (page load + autosave), so "Restore to draft" is effectively broken.
3. The color drawer IIFE (ends around line 4382) binds `#bldColorDrawerClose`, `#bldColorCancel`, `#bldColorApply`, `#bldColorPublish` but never `#bldColorRevert` (button exists in `themes-builder.php` line 400).
4. `setupBlockSearch()` (around line 2363) shows any block whose label matches, even when the block is hidden by the page policy — it must keep policy-hidden blocks hidden (works together with Step 3's `data-policy-hidden` marker).

**Context Injection (awareness only):**
- Entire file is one IIFE. In scope at the insertion points: `SITE_URL`, `CSRF`, `THEME_NAME`, `getEndpoints`, `requestBuilderJson`, `toast`, `on`, `stateFor`, `activePage`, `currentPage`, `normalizePageSlug`, `applyLoadedColorVars`, `drawerEl` (color drawer element), `$$` (querySelectorAll helper).
- Server contracts used here: `POST /builder/restore-version?page=<slug>` body `{ version: int, expected_checksum?: sha256 }` → success `{ success: true, checksum }`; `POST /builder/theme-settings-revert` (theme-wide, no page param needed) body `{}` + `X-CSRF-Token` header → success `{ success: true, data: { color_vars, checksum } }`.

**Action (4 replacements in ONE SearchReplace call on this file):**

**Replacement 1 — Find (endpoint map):**
```js
      themeSettingsLoad: base + "/theme-settings-load",
      themeSettingsSave: base + "/theme-settings-save",
      themeSettingsPublish: base + "/theme-settings-publish",
```
**Replace with:**
```js
      themeSettingsLoad: base + "/theme-settings-load",
      themeSettingsSave: base + "/theme-settings-save",
      themeSettingsPublish: base + "/theme-settings-publish",
      themeSettingsRevert: base + "/theme-settings-revert",
```

**Replacement 2 — Find (history restore request):**
```js
              setBuilderBusy(true);
              requestBuilderJson(getEndpoints(page).restoreVersion, {
                method: "POST",
                headers: {
                  "Content-Type": "application/json",
                  "X-CSRF-Token": CSRF,
                },
                credentials: "same-origin",
                body: JSON.stringify({ version: selectedVersion }),
              })
```
**Replace with:**
```js
              setBuilderBusy(true);
              var restorePayload = { version: selectedVersion };
              var restoreState = stateFor(page);
              // The server requires expected_checksum whenever a draft row
              // already exists for this page (optimistic concurrency).
              if (restoreState.savedChecksum) {
                restorePayload.expected_checksum = restoreState.savedChecksum;
              }
              requestBuilderJson(getEndpoints(page).restoreVersion, {
                method: "POST",
                headers: {
                  "Content-Type": "application/json",
                  "X-CSRF-Token": CSRF,
                },
                credentials: "same-origin",
                body: JSON.stringify(restorePayload),
              })
```

**Replacement 3 — Find (insert color revert handler just before the global exposure line):**
```js
    // Expose cancelColorPreview globally
    window.cancelColorPreview = cancelColorPreview;
```
**Replace with:**
```js
    // Revert Draft: delete the saved color draft and restore published colors
    var revertColorsBtn = document.getElementById("bldColorRevert");
    if (revertColorsBtn) {
      on(revertColorsBtn, "click", function () {
        revertColorsBtn.disabled = true;
        requestBuilderJson(getEndpoints(activePage).themeSettingsRevert, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({}),
        })
          .then(function (res) {
            var data = res && res.data ? res.data : {};
            var vars =
              data.color_vars && typeof data.color_vars === "object"
                ? data.color_vars
                : {};
            applyLoadedColorVars(vars);
            drawerEl.classList.remove("is-open");
            toast(
              "Color draft discarded. Published colors restored.",
              "success",
              4500,
            );
          })
          .catch(function (err) {
            toast(
              err && err.message
                ? err.message
                : "Could not revert color draft.",
              "error",
              6000,
            );
          })
          .finally(function () {
            revertColorsBtn.disabled = false;
          });
      });
    }

    // Expose cancelColorPreview globally
    window.cancelColorPreview = cancelColorPreview;
```

**Replacement 4 — Find (block search filter):**
```js
        // Hide/show individual blocks by label match
        $$("#blocksContainer .gjs-block").forEach(function (b) {
          var label = (b.textContent || "").toLowerCase();
          b.style.display = !q || label.indexOf(q) !== -1 ? "" : "none";
        });
```
**Replace with:**
```js
        // Hide/show individual blocks by label match; blocks hidden by the
        // page policy must stay hidden even when the search text matches.
        $$("#blocksContainer .gjs-block").forEach(function (b) {
          var label = (b.textContent || "").toLowerCase();
          var policyHidden = b.getAttribute("data-policy-hidden") === "1";
          var matches = !q || label.indexOf(q) !== -1;
          b.style.display = matches && !policyHidden ? "" : "none";
        });
```

**Post-edit commands:**
```powershell
node --check assets/js/builder/editor-app.js
node tests/theme_builder/editor_save_contract_test.js
node tests/theme_builder/editor_ux_contract_test.js
Copy-Item "assets\js\builder\editor-app.js" "public\assets\js\builder\editor-app.js" -Force
(Get-FileHash "assets\js\builder\editor-app.js").Hash -eq (Get-FileHash "public\assets\js\builder\editor-app.js").Hash
```
**Verification:**
- `node --check` OK; both contract tests still `PASS`; hash `True`.
- Manual restore check (requires a draft): open builder → save a draft → open "Version history" → Restore any version → confirm → DevTools Network shows `POST .../restore-version?page=dashboard` returning **200** (previously 409) and the canvas reloads with the restored draft.
- Manual color revert check: builder → More menu → "Site colors" → click "Revert Draft" → Network shows `POST .../builder/theme-settings-revert` 200 (or a toast error message about missing published colors if none were ever published — that is the expected fallback) → drawer closes and canvas colors reset to published values.

---

## STEP 3 — F-04a (hide unavailable blocks) + F-05 (duplicate registration) + blocks counter in `smm-blocks.js`

### File: `assets/js/builder/smm-blocks.js`
**Current State:**
1. `applyPageBlockRestrictions(pageSlug)` sets `block.set("hidden", ...)` on the BlockManager models. Verified against the bundled GrapesJS (`assets/vendor/grapesjs/grapes.min.js`): its `blocksVisible` collection does NOT filter by any hidden flag and there is no `change:hidden` listener, so the already-rendered `.gjs-block` buttons in `#blocksContainer` are never hidden. Consequence: after switching pages the panel still shows incompatible blocks; dropping one is rejected with a toast (drag-stop guard) and clicking one shows "This element is not available..." — acceptance matrix B03/B04 fails.
2. `bm.add("smm-custom-html", {...})` is registered twice with the same id (line ~3506 category "Advanced", line ~3624 category "Layout"). The second registration is silently ignored by the BlockManager collection (Backbone `add` with duplicate id) and is dead code.
3. `#blocksCount` in the panel header keeps showing the total block count instead of the count available for the current page.

**Context Injection (awareness only):**
- The file is `window.smmBlocksPlugin = function (editor, opts) { ... }`; in scope inside `applyPageBlockRestrictions`: `bm` (BlockManager), `opts`, `advancedModeEnabled`, `normalizePageSlug`, and the local `policy` variable (`{ visible_ids: string[], advanced_ids: string[], disabled: object }`).
- The frozen `DISABLED_TRANSACTION_BLOCKS` map means `addBuilderBlock()` is a no-op for all disabled ids — **all live blocks are registered synchronously**, so DOM toggling inside `applyPageBlockRestrictions` covers the whole panel (no late-added live blocks exist).
- The block buttons in the DOM carry `data-id` (this is already relied on by `editor-app.js` `setupBlockClickToAdd`).
- GrapesJS renders category wrappers with class `gjs-block-category` inside `#blocksContainer` (already relied on by `setupBlockSearch`).

**Action (3 replacements in ONE SearchReplace call on this file):**

**Replacement 1 — Find (DOM sync inside `applyPageBlockRestrictions`):**
```js
    // Toggle visibility on existing DOM elements instead of full re-render
    // to preserve scroll position and prevent flicker.
    var blocksContainer = document.getElementById("blocksContainer");
    if (blocksContainer) {
      var blockEls = blocksContainer.querySelectorAll(".gjs-block");
      // If container has no block children at all, do initial render
      if (blockEls.length === 0 && bm && typeof bm.render === "function") {
        blocksContainer.innerHTML = "";
        blocksContainer.appendChild(bm.render());
      }
    }
```
**Replace with:**
```js
    // Toggle visibility on existing DOM elements instead of full re-render
    // to preserve scroll position and prevent flicker.
    var blocksContainer = document.getElementById("blocksContainer");
    if (blocksContainer) {
      var blockEls = blocksContainer.querySelectorAll(".gjs-block");
      // If container has no block children at all, do initial render
      if (blockEls.length === 0 && bm && typeof bm.render === "function") {
        blocksContainer.innerHTML = "";
        blocksContainer.appendChild(bm.render());
      }

      // GrapesJS does not react to the 'hidden' model flag on rendered
      // blocks, so apply it to the DOM here. The data-policy-hidden marker
      // lets the block search keep respecting the policy.
      blocksContainer
        .querySelectorAll(".gjs-block")
        .forEach(function (blockEl) {
          var blockId = blockEl.getAttribute("data-id") || "";
          var blockModel = blockId ? bm.get(blockId) : null;
          var isHidden = !blockModel || Boolean(blockModel.get("hidden"));
          blockEl.style.display = isHidden ? "none" : "";
          blockEl.setAttribute("data-policy-hidden", isHidden ? "1" : "0");
        });

      // Hide category headers whose blocks are all hidden
      blocksContainer
        .querySelectorAll(".gjs-block-category")
        .forEach(function (categoryEl) {
          var anyVisible = Array.prototype.some.call(
            categoryEl.querySelectorAll(".gjs-block"),
            function (blockEl) {
              return blockEl.style.display !== "none";
            },
          );
          categoryEl.style.display = anyVisible ? "" : "none";
        });
    }

    // Keep the header counter in sync with the blocks available on this page
    var visibleCountEl = document.getElementById("blocksCount");
    if (visibleCountEl) {
      var visibleTotal =
        (policy.visible_ids || []).length +
        (advancedModeEnabled ? (policy.advanced_ids || []).length : 0);
      visibleCountEl.textContent = String(visibleTotal);
    }
```

**Replacement 2 — Find (delete the duplicate Layout registration):**
```js
  // Custom HTML Block (Layout)
  bm.add("smm-custom-html", {
    label: "Custom HTML",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef3c7"/><polyline points="8,9 4,12 8,15" fill="none" stroke="#d97706" stroke-width="2"/><polyline points="16,9 20,12 16,15" fill="none" stroke="#d97706" stroke-width="2"/><line x1="11" y1="7" x2="13" y2="17" stroke="#d97706" stroke-width="2"/></svg>',
    content: {
      type: "smm-custom-html",
      bldSourceHtml: "<p>Your custom HTML here...</p>",
      attributes: {
        "data-gjs-type": "smm-custom-html",
        "data-bld-block-id": "smm-custom-html",
      },
    },
  });
```
**Replace with:**
```js
  // Custom HTML is registered exactly once (id "smm-custom-html" in the
  // "Advanced" category above). A second registration with the same block id
  // is silently ignored by the BlockManager collection, so it is omitted.
```

**Replacement 3 — Find (guard: ONLY if Replacement 1's first sentence "Toggle visibility..." appears more than once in the file; otherwise skip this replacement):**
```js
  function applyPageBlockRestrictions(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug);
```
**Replace with (adds nothing — DO NOT APPLY. This block exists only to document that there is exactly ONE `applyPageBlockRestrictions` definition; if you find two, stop and report):**
```js
  function applyPageBlockRestrictions(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug);
```
> Executor note: Replacement 3 is a **uniqueness probe** — count occurrences of `function applyPageBlockRestrictions(pageSlug) {` in the file. It must be exactly **1**. If it is not 1, STOP and report. Do not modify anything for this probe.

**Post-edit commands:**
```powershell
node --check assets/js/builder/smm-blocks.js
Copy-Item "assets\js\builder\smm-blocks.js" "public\assets\js\builder\smm-blocks.js" -Force
(Get-FileHash "assets\js\builder\smm-blocks.js").Hash -eq (Get-FileHash "public\assets\js\builder\smm-blocks.js").Hash
```
**Verification:**
- `node --check` OK; hash `True`.
- Manual: open builder on `?page=dashboard`; note the Add-panel shows `balance-widget` etc. and the counter number. Switch the page dropdown to `login`. Within one second the Add panel re-renders visibility: `balance-widget`/`total-spent-card`/`stats-row-preset` are **hidden** (counter drops to only the common Layout/Page-Templates blocks); category headers with no visible block are hidden. Type "balance" into the block search → still no results; clear the search → the hidden blocks stay hidden. Switch back to `dashboard` → `balance-widget` is visible again. Console shows no errors.

---

## STEP 4 — F-06: constant-time CSRF comparison in `theme-settings-save`

### File: `core/module/admin/appearance.php`
**Current State:** Inside the `theme-settings-save` branch (~line 3281), the CSRF check uses `$csrfHeader !== ($_SESSION["csrf_token"] ?? "")`. All other builder endpoints use `hash_equals()`. This is a hardening consistency fix; behavior for valid/invalid tokens is unchanged.

**Context Injection (awareness only):**
- PHP 8.0.30. The surrounding code reads `$csrfHeader` from `HTTP_X_CSRF_TOKEN` / `HTTP_X_CSRF` / JSON body `_csrf`.
- Test `tests/theme_builder/endpoint_contract_test.php` inspects this file; do not rename variables.
- Run `php -l` afterwards; a syntax error here breaks the whole builder route.

**Action (1 replacement):**

**Find:**
```php
                    if (
                        empty($csrfHeader) ||
                        $csrfHeader !== ($_SESSION["csrf_token"] ?? "")
                    ) {
```
**Replace with:**
```php
                    if (
                        empty($csrfHeader) ||
                        !hash_equals(
                            (string) ($_SESSION["csrf_token"] ?? ""),
                            (string) $csrfHeader
                        )
                    ) {
```

**Post-edit commands:**
```powershell
C:\xampp\php\php.exe -l core\module\admin\appearance.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
```
**Verification:** `php -l` prints `No syntax errors detected`; the endpoint contract test prints `PASS` (11 passed). No asset copy needed for PHP files.

---

## STEP 5 — Regression tests for the fixes (source-contract style, consistent with the existing suite)

### File A: `tests/theme_builder/editor_save_contract_test.js`
**Current State:** Verifies save-transport contract strings in `assets/js/builder/editor-app.js`. It does NOT yet assert the new restore-checksum behavior or the color-revert endpoint.

**Context Injection:** Plain Node ESM script using `node:fs` + `node:assert`; variable `source` already holds the file contents of `assets/js/builder/editor-app.js`.

**Action:**

**Find:**
```js
assert.doesNotMatch(
  source,
  /\(e\.key === "Delete" \|\| e\.key === "Backspace"\)/,
  "Backspace must not be a component deletion shortcut",
);

console.log("editor_save_contract_test: PASS");
```
**Replace with:**
```js
assert.doesNotMatch(
  source,
  /\(e\.key === "Delete" \|\| e\.key === "Backspace"\)/,
  "Backspace must not be a component deletion shortcut",
);
assert.match(
  source,
  /themeSettingsRevert: base \+ "\/theme-settings-revert"/,
  "color scheme revert endpoint must be wired in getEndpoints",
);
assert.match(
  source,
  /restorePayload\.expected_checksum = restoreState\.savedChecksum/,
  "history restore must send the current draft checksum",
);

console.log("editor_save_contract_test: PASS");
```

### File B: `tests/theme_builder/inspector_image_contract_test.js` (NEW FILE)
**Action:** Create the file with EXACTLY this content:
```js
import { readFileSync } from "node:fs";
import { strict as assert } from "node:assert";

const source = readFileSync(
  "assets/js/builder/friendly-inspector.js",
  "utf8",
);

assert.match(
  source,
  /var attrWhitelist = capabilities\.attributes \|\| \[\];/,
  "attrWhitelist must be defined for base and custom modes",
);
assert.match(
  source,
  /if \(!isBaseNode \|\| attrWhitelist\.indexOf\("src"\) !== -1\)/,
  "image src control must render for custom blocks",
);
assert.match(
  source,
  /if \(!isBaseNode \|\| attrWhitelist\.indexOf\("alt"\) !== -1\)/,
  "image alt control must render for custom blocks",
);

console.log("inspector_image_contract_test: PASS");
```

### File C: `package.json`
**Current State:** `test:builder:js` runs the contract tests ending with `editor_ux_contract_test.js`.

**Context Injection:** The line is long JSON; use the exact trailing fragment as the search anchor.

**Action:**

**Find:**
```json
&& node tests/theme_builder/editor_ux_contract_test.js",
```
**Replace with:**
```json
&& node tests/theme_builder/editor_ux_contract_test.js && node tests/theme_builder/inspector_image_contract_test.js",
```

**Post-edit commands:**
```powershell
node --check tests/theme_builder/inspector_image_contract_test.js
node tests/theme_builder/editor_save_contract_test.js
node tests/theme_builder/inspector_image_contract_test.js
```
**Verification:** Both tests print `PASS`. (If `editor_save_contract_test.js` fails, your Step 2 replacements did not land EXACTLY as specified — re-check the one-line `restorePayload.expected_checksum = restoreState.savedChecksum;` and the one-line endpoint entry.)

---

## STEP 6 — Final acceptance run

**Action 1 — Full automated suite (run everything, confirm all PASS):**
```powershell
node --check assets/js/builder/base-node-utils.js
node --check assets/js/builder/editor-interactions.js
node --check assets/js/builder/editor-app.js
node --check assets/js/builder/smm-blocks.js
node --check assets/js/builder/friendly-inspector.js
node --check assets/js/builder/bootstrap-guard.js
node tests/theme_builder/base_node_utils_test.js
node tests/theme_builder/editor_interactions_test.js
node tests/theme_builder/editor_selection_contract_test.js
node tests/theme_builder/bootstrap_contract_test.js
node tests/theme_builder/editor_serialization_test.js
node tests/theme_builder/editor_save_contract_test.js
node tests/theme_builder/editor_ux_contract_test.js
node tests/theme_builder/inspector_image_contract_test.js
C:\xampp\php\php.exe tests/theme_builder/validator_test.php
C:\xampp\php\php.exe tests/theme_builder/migrator_test.php
C:\xampp\php\php.exe tests/theme_builder/renderer_test.php
C:\xampp\php\php.exe tests/theme_builder/template_contract_test.php
C:\xampp\php\php.exe tests/theme_builder/endpoint_contract_test.php
C:\xampp\php\php.exe tests/theme_builder/block_contract_test.php
C:\xampp\php\php.exe tests/theme_builder/html_sanitizer_test.php
C:\xampp\php\php.exe tests/theme_builder/preview_contract_test.php
```
**Action 2 — Asset mirror re-check (all three must print `True`):**
```powershell
(Get-FileHash "assets\js\builder\editor-app.js").Hash -eq (Get-FileHash "public\assets\js\builder\editor-app.js").Hash
(Get-FileHash "assets\js\builder\friendly-inspector.js").Hash -eq (Get-FileHash "public\assets\js\builder\friendly-inspector.js").Hash
(Get-FileHash "assets\js\builder\smm-blocks.js").Hash -eq (Get-FileHash "public\assets\js\builder\smm-blocks.js").Hash
```
**Action 3 — Manual browser acceptance (start server with `.\START_ROYALPANEL.bat`, log in as admin, open `/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1`):**
1. Console after load: no uncaught exceptions (acceptance A02).
2. Select the image inside a dropped "Image" block → inspector shows Image URL/Alt Text, no TypeError (F-01).
3. Save draft → open Version history → Restore the latest version → 200 response, canvas reloads (F-02).
4. Color drawer → change Primary → "Save Color Draft" → reopen → "Revert Draft" → button performs the request and shows a toast (F-03).
5. Page switch dashboard → login → dashboard; verify Add-panel hiding + counter as described in Step 3 (F-04; acceptance B03/B04).
6. Block search "balance" on login → zero results; clear → hidden blocks remain hidden (F-04b).
7. F-07 probe: select the page SECTION (click its dashed border), open the Advanced tab, change one StyleManager property, click Save Draft. If save returns 422 with a CSS serialization error, **report it in your summary as an open finding and change NOTHING**.

**Verification:** All automated tests PASS; all three hash checks `True`; manual items 1–6 behave as described. Item 7 is observational only.

---

## 7. Improvement Suggestions (informational — do NOT implement in this pass)

| ID | Suggestion | Rationale |
|---|---|---|
| I-01 | Add a Playwright e2e spec for block-panel hiding and history restore (mirror `tests/theme_builder/builder-editor.spec.js` style, gated by `THEME_BUILDER_STORAGE_STATE`) | The behaviors fixed here are currently only covered by manual acceptance rows B03/B04/F07 |
| I-02 | Surface `saveResponse.warnings` (server already returns them) as an info toast in `saveDraft()` | Admins currently never see layout warnings until publish fails |
| I-03 | On history-restore 409 `DRAFT_CHANGED`, offer an action-toast "Reload draft and retry" that calls `loadPageContent(page, false)` | Better recovery UX for the optimistic-concurrency path |
| I-04 | Add a dev-only startup guard that compares `assets/` vs `public/assets/` mtimes for the builder files and logs a console warning when stale | Prevents the entire class of "fix not visible" incidents documented in §0.2 |
| I-05 | When the width/height mode is switched to "custom" for the first time, prefill the inputs from the component's current computed style instead of the hardcoded 100px | Small UX polish in `friendly-inspector.js` |
| I-06 | Consider blocking the Advanced tab for SECTION components with a clearer toast (same pattern as the base-node toast) once F-07 is confirmed | Fail-closed is correct, but the current message is only visible at save time |

---

## 8. Final report format (what the executor must deliver)

After Step 6, produce a summary containing:
1. Per-fix status: F-01..F-06 → `DONE` + the verification evidence observed; F-07 → observed result (pass/fail/not-tested).
2. Full automated suite output (both JS and PHP blocks).
3. The three hash-check results.
4. Manual acceptance results for the 7 browser items.
5. Any deviation from this plan (must be zero unless a replacement was not found — in that case the exact missing text).

---

## 9. EXECUTION ADDENDUM (2026-10-05) — runtime-discovered fixes applied during execution

During live acceptance the following additional defects were found and fixed. They follow the same file-routing / SearchReplace / verification discipline as Steps 1–5.

### F-08 — Phantom "Unsaved changes" after every full builder load (fixed)
- **File:** `assets/js/builder/editor-app.js` (`initBuilder` final `.then`).
- **Root cause:** `wrapper.set("droppable", false)` runs AFTER `_isLoading` was cleared; it emits a `component:update` cascade (last event: body) that the `BUILDER_CHANGE_EVENTS` listener treats as a user edit → status flips to "Unsaved changes", a 20s autosave countdown starts, and an autosave rewrites the page draft (observed twice: `theme_layouts` id=33 dashboard at 00:15, id=30 login at 00:18). Soft page switches were unaffected.
- **Fix:** wrap the `wrapper.set` call in the existing `isHydratingPreview` suppressor (flag set → change events ignored by the dirty tracker; GrapesJS internals keep working).
- **Verified:** hard reload now shows only one status transition ("All changes saved"), zero post-load change events, no save POST in the network log; the autosaved login draft was byte-restored from a pre-test `mysqldump` backup (checksum was identical, so no content was ever altered).

### F-09 — Canvas asset manifest referenced nonexistent CSS (fixed)
- **File:** `core/lib/theme_builder_pages.php` (`themeBuilderAssetManifest`).
- **Root cause:** manifest listed `css/style.css` (base) and `css/footer.css` (guest) — neither exists on disk; the real guest footer file is `css/footer_NonAuth.css`. Every canvas load produced 404→HTML→MIME-refused stylesheet console errors and guest pages silently lacked the footer CSS.
- **Fix:** removed `css/style.css`; replaced `css/footer.css` with `css/footer_NonAuth.css` (matches the live `footer.twig` link set).
- **Verified:** "Refused to apply style" console errors are gone; all PHP contract tests (template/block/preview) still pass.

### F-04 follow-up — `data-id` stamping (fixed)
- **File:** `assets/js/builder/smm-blocks.js` (`stampBlockDataIds()` helper, called after the sync registrations and again at the end of the deferred `setTimeout` registration callback).
- **Why:** GrapesJS does not render a `data-id` attribute on `.gjs-block` elements, so (a) the initial F-04 DOM-toggle hid ALL blocks, and (b) the pre-existing click-to-add (`setupBlockClickToAdd`) could never resolve a block id. Models' `attributes` are copied onto the rendered element, so stamping `{ "data-id": blockId }` before render fixes both. No index mapping is safe (DOM order is category-grouped, not model order).
- **Verified live:** 35/35 blocks carry `data-id`; login page shows exactly 16 visible / 19 policy-hidden + counter "16"; dashboard shows 31; clicking the Image block adds it, selects it, and the friendly inspector shows Image URL/Alt fields with zero page errors.

### F-05 — reverted (documented deviation)
- Removing the duplicate `bm.add("smm-custom-html", …)` registration broke the pre-existing contract test `block_contract_test.php` assertion 3b (*"smm-custom-html has exactly two block registrations"*). Per the plan's global rule (existing contracts must keep passing; only the three Step-5 test files may be modified), the deletion was reverted to the exact original text. Functionally the second registration is a silent no-op in GrapesJS (Backbone duplicate-id `add` is skipped), so there is no user-facing impact.

### Live browser acceptance results (Playwright, logged-in admin, port 8005)
| Item | Result | Evidence |
|---|---|---|
| F-01 image inspector | PASS | `input[data-fi-action="image-src"]` + `image-alt` rendered, value = block data-URI, no TypeError |
| F-02 history restore | PASS | `200 POST restore-version?page=login` (previously 409), modal closed, canvas reloaded, draft row updated |
| F-03 color revert | PASS | `200 POST theme-settings-save` then `200 POST theme-settings-revert`, toasts shown, draft row deleted, drawer closed |
| F-04 block policy | PASS | 16 visible on login / 31 on dashboard; balance-widget hidden↔visible correctly; category headers collapse |
| F-04b search interplay | PASS | search "balance" → 0 results + empty state; clearing search keeps policy-hidden blocks hidden |
| F-06 CSRF hardening | PASS (static) | `php -l` + endpoint contract test green |
| F-07 section Advanced-tab styling | NOT EXERCISED | interactive StyleManager manipulation out of scope of the automated run; behavior remains fail-closed by design — no code change made |

### DB fixtures / cleanup performed during acceptance
- Backed up `theme_layouts` id=30 (login draft) before the restore test; restored it byte-for-byte afterwards (DELETE + re-INSERT from `mysqldump --where id=30`).
- Inserted a temporary `theme_builder_theme_settings` published row (default palette) to exercise the revert happy path; deleted afterwards. Final state: 0 settings rows, 0 setting-versions rows — identical to pre-test state.
