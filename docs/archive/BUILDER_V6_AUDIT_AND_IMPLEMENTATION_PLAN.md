# BUILDER V6 — AUDIT & IMPLEMENTATION PLAN (Runtime Resilience, Canvas Keyboard Delegation & Reactive Blocks)

**Audience**: Mini Codex model executor. Follow every Step sequentially and literally. Do not improvise, do not skip steps, and do not alter variable names.
**Scope**: `/admin/appearance/themes/Perfect/builder` and all underlying core libraries, modules, templates, assets, and tests.
**Runtime Environment**: PHP 8.0.30 (`C:\xampp\php\php.exe`), Node.js (v20+), Windows PowerShell.
**Standard Requirements**: 
- In all `assets/js/builder/*.js` files: Strict ES5 syntax (no arrow functions, no `let`/`const`, no template literals, 2-space indentation, double quotes for strings).
- In PHP files: Strict PHP 8.0 compatibility (no PHP 8.1+ features like standalone `array_is_list` without polyfill, `readonly`, `never`, or enums).
- Asset Mirror Law: Never edit files in `public/` directly. Always edit `assets/`, then execute Step 8 to mirror to `public/assets/` and verify identical SHA256 hashes.

---

## 1. Executive Summary & Defect Inventory

A rigorous audit of the visual theme builder and its complete execution pipeline uncovered 5 critical defects, 2 high-impact functional deadzones, and 1 store-breaking PHP 8.0 compatibility fatal error:

| ID | Severity | File | Defect Description | Impact |
|---|---|---|---|---|
| **D-1** | **CRITICAL (Fatal Crash)** | `core/lib/layout_renderer.php` & `core/lib/theme_builder_http.php` | Missing `array_is_list()` polyfill on PHP 8.0.30. Called on lines 811, 816, 953, and 1101 of `layout_renderer.php`, and line 102 of `theme_builder_http.php`. | When `layout_renderer.php` is loaded standalone by storefront requests (`index.php:755`) or unit tests (`renderer_test.php:5`), PHP crashes with `Fatal error: Uncaught Error: Call to undefined function array_is_list()`. |
| **D-2** | **HIGH (WYSIWYG Breakage)** | `assets/js/builder/editor-app.js` | Missing responsive visibility CSS rules in `bld-canvas-styles`. | The canvas iframe lacks `@media` queries for `.bld-hide-desktop`, `.bld-hide-tablet`, and `.bld-hide-mobile`. Toggling viewports to Mobile or Tablet in the builder fails to hide responsive elements, breaking WYSIWYG parity with the live storefront. |
| **D-3** | **HIGH (Keyboard Deadzone)** | `assets/js/builder/editor-app.js` | Shortcuts (`Delete`, `Ctrl+S`, `Ctrl+Z`, `Ctrl+D`, `Alt+Arrows`) bound only to parent `document`. | Clicking inside the canvas iframe places focus on the iframe document (`frame.contentDocument`). Events originate inside the iframe and do not bubble to the parent document. Pressing `Delete`, `Ctrl+S`, `Ctrl+Z`, or `Ctrl+D` while working on the canvas fails completely. |
| **D-4** | **HIGH (Policy Bypass & Missing ID)** | `assets/js/builder/smm-blocks.js` | Deferred block registration bypasses block policy and omits `data-id` attributes on DOM elements. | 13 deferred blocks (`recent-orders-table`, `referral-widget`, etc.) call raw `bm.add` without `data-id` in attributes. `applyPageBlockRestrictions` runs before they exist, so they leak onto restricted pages (e.g. `login`, `terms`) on initial load, then get permanently hidden on subsequent page switches because their DOM elements lack `data-id`. |
| **D-5** | **MEDIUM (Stale Schema Notice)** | `core/module/admin/appearance.php` | Migration required view hardcodes version 6 and `20260609_theme_builder_v6.sql`. | Current schema version is 7 (`THEME_BUILDER_SCHEMA_VERSION = 7`). If an administrator triggers the migration screen, running `v6.sql` leaves the builder locked with a version mismatch. |
| **D-6** | **MEDIUM (Network Spam & Null Risk)** | `assets/js/builder/friendly-inspector.js` | Text inputs `image-src`, `image-alt`, `link-url`, `link-label`, and `href` commit on raw `input` event without debouncing. Unchecked DOM queries for dimension inputs. | Partial typing generates invalid URLs, 404 network spam, and editor re-render churn. Missing DOM elements in width/height handlers risk `TypeError: Cannot read properties of null (reading 'value')`. |
| **D-7** | **LOW (Code Ambiguity)** | `assets/js/builder/friendly-inspector.js` | Inverted naming in `toggleClass(component, className, visible)` hides elements when `visible` is false, creating cognitive dissonance with standard DOM `classList.toggle`. | Explicit boolean branching (`if (control.checked) removeClass else addClass`) eliminates ambiguity and ensures deterministic state updates. |

---

## 2. Suggestions on Improvements Needed

1. **Multi-Viewport Visual Guides**:
   - Provide visual width indicator labels (e.g., `Desktop: 1200px`, `Tablet: 768px`, `Mobile: 375px`) alongside the device switcher to help administrators design responsive layouts with pixel accuracy.
2. **Contextual DOM Breadcrumb Bar**:
   - Add a breadcrumb indicator above or below the canvas (e.g., `Section > Row > Column > Button`) so nested elements within multi-level grids can be selected with a single click.
3. **Preset Template Exporter**:
   - Allow saving customized section layouts as reusable custom blocks in the Block Manager, enabling administrators to duplicate design patterns across `dashboard`, `services`, and `faq` without manual re-creation.
4. **Automated Asset Mirror Verification Hook**:
   - Introduce a pre-commit or build step that automatically mirrors `assets/` into `public/assets/` to ensure development and production environments never diverge.

---

## 3. Pre-Flight Verification Checkpoint

Execute these baseline commands from `RoyalPanel_1462026` to verify existing tests are intact before making changes:

```powershell
C:\xampp\php\php.exe tests\theme_builder\preview_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\validator_test.php
C:\xampp\php\php.exe tests\theme_builder\block_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
node tests\theme_builder\base_node_utils_test.js
node tests\theme_builder\bootstrap_contract_test.js
node tests\theme_builder\editor_interactions_test.js
node tests\theme_builder\editor_selection_contract_test.js
node tests\theme_builder\editor_serialization_test.js
node tests\theme_builder\editor_ux_contract_test.js
node tests\theme_builder\editor_save_contract_test.js
node tests\theme_builder\inspector_image_contract_test.js
```
*Expected Result*: All baseline test suites pass.

---

## 4. File-by-File Implementation Steps

### STEP 1: `core/lib/layout_renderer.php`
**Context Injection**:
- File: `core/lib/layout_renderer.php`
- Language: PHP 8.0
- Function dependencies: `array_is_list` (introduced in PHP 8.1; requires idempotent polyfill on PHP 8.0).
- Callers: `index.php` (storefront), `appearance.php` (preview/save/publish), `tests/theme_builder/renderer_test.php`.

**Current State**:
Lines 1 to 8 load dependent files and immediately declare `renderDashboardLayout()`. When `layout_renderer.php` is included without `theme_builder_migrator.php`, calls to `array_is_list()` on lines 811, 816, 953, and 1101 crash with `Error: Call to undefined function array_is_list()`.

**Action**: Find the top `require_once` block and inject the `array_is_list` polyfill before function declarations.

**Find**:
```php
require_once __DIR__ . "/theme_builder_pages.php";
require_once __DIR__ . "/theme_builder_base_nodes.php";
require_once __DIR__ . "/theme_builder_html_sanitizer.php";

if (!function_exists("renderDashboardLayout")) {
```

**Replacement Code**:
```php
require_once __DIR__ . "/theme_builder_pages.php";
require_once __DIR__ . "/theme_builder_base_nodes.php";
require_once __DIR__ . "/theme_builder_html_sanitizer.php";

// Polyfill for PHP < 8.1
if (!function_exists("array_is_list")) {
    function array_is_list(array $array): bool
    {
        if ($array === []) {
            return true;
        }
        return array_keys($array) === range(0, count($array) - 1);
    }
}

if (!function_exists("renderDashboardLayout")) {
```

**Verification**:
Run the standalone renderer test directly via CLI:
```powershell
C:\xampp\php\php.exe tests\theme_builder\renderer_test.php
```
*Expected Output*: `renderer_test: 33 passed, 0 failed out of 33` and `renderer_test: PASS`.

---

### STEP 2: `core/lib/theme_builder_http.php`
**Context Injection**:
- File: `core/lib/theme_builder_http.php`
- Language: PHP 8.0
- Function dependencies: `array_is_list` used in `themeBuilderReadJsonBody()` line 102.

**Current State**:
File defines `ThemeBuilderHttpException` and helper functions without defining the `array_is_list` polyfill.

**Action**: Find the class definition and insert the `array_is_list` polyfill directly before `ThemeBuilderHttpException`.

**Find**:
```php
<?php
declare(strict_types=1);

final class ThemeBuilderHttpException extends RuntimeException
```

**Replacement Code**:
```php
<?php
declare(strict_types=1);

// Polyfill for PHP < 8.1
if (!function_exists("array_is_list")) {
    function array_is_list(array $array): bool
    {
        if ($array === []) {
            return true;
        }
        return array_keys($array) === range(0, count($array) - 1);
    }
}

final class ThemeBuilderHttpException extends RuntimeException
```

**Verification**:
```powershell
C:\xampp\php\php.exe -l core\lib\theme_builder_http.php
```
*Expected Output*: `No syntax errors detected in core/lib/theme_builder_http.php`.

---

### STEP 3: `core/module/admin/appearance.php`
**Context Injection**:
- File: `core/module/admin/appearance.php`
- Global constants: `THEME_BUILDER_SCHEMA_VERSION = 7` (from `core/lib/theme_builder_pages.php`).
- Context: HTML error screen rendered when `themeBuilderSchemaStatus($conn)['ready']` is false.

**Current State**:
Lines 1634 and 1646 hardcode "Database migration version 6 must be applied..." and `20260609_theme_builder_v6.sql`.

**Action**: Find the migration card HTML block and replace with dynamic reference to `THEME_BUILDER_SCHEMA_VERSION` and `20260609_theme_builder_v7.sql`.

**Find**:
```html
                          <div class="card">
                            <h1>Theme Builder Migration Required</h1>
                            <p>Database migration version 6 must be applied before the theme builder can load.</p>
                            <p><strong>Missing tables:</strong></p>
                            <ul>
                              <?php foreach (
                                  $builderSchemaStatus["missing"]
                                  as $missingTable
                              ): ?>
                                <li><code><?= htmlspecialchars(
                                    $missingTable,
                                ) ?></code></li>
                              <?php endforeach; ?>
                            </ul>
                            <p>Run <code>core/module/admin/migrations/20260609_theme_builder_v6.sql</code> against your database, then reload this page.</p>
                          </div>
```

**Replacement Code**:
```html
                          <div class="card">
                            <h1>Theme Builder Migration Required</h1>
                            <p>Database migration version <?= htmlspecialchars((string) THEME_BUILDER_SCHEMA_VERSION, ENT_QUOTES, "UTF-8") ?> must be applied before the theme builder can load.</p>
                            <p><strong>Missing tables:</strong></p>
                            <ul>
                              <?php foreach (
                                  $builderSchemaStatus["missing"]
                                  as $missingTable
                              ): ?>
                                <li><code><?= htmlspecialchars(
                                    $missingTable,
                                ) ?></code></li>
                              <?php endforeach; ?>
                            </ul>
                            <p>Run <code>core/module/admin/migrations/20260609_theme_builder_v7.sql</code> against your database, then reload this page.</p>
                          </div>
```

**Verification**:
```powershell
C:\xampp\php\php.exe -l core\module\admin\appearance.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
```
*Expected Output*: `endpoint_contract_test: PASS`.

---

### STEP 4: `assets/js/builder/friendly-inspector.js`
**Context Injection**:
- File: `assets/js/builder/friendly-inspector.js`
- Environment: Browser ES5
- Key Functions: `applyControl(editor, control, options)`, `isDeferredTextControl(control)`.
- Global Scope: `ThemeBuilderFriendlyInspector`.

#### Sub-step 4A: Safe Null Navigation for Width & Height Controls
**Current State**:
Lines 344-380 query DOM elements with `document.querySelector('[data-fi-action="..."]').value` directly without null guards.

**Action**: Find the `width-value`, `max-width-value`, and `height-value` cases in `applyControl` and apply safe element existence checks.

**Find**:
```javascript
      case "width-value":
      case "width-unit":
        var wMode = document.querySelector('[data-fi-action="width-mode"]');
        if (wMode && wMode.value === "custom") {
          num = document.querySelector('[data-fi-action="width-value"]').value;
          unit = document.querySelector('[data-fi-action="width-unit"]').value;
          setStyle(component, "width", num + unit);
        }
        break;
      case "max-width-value":
      case "max-width-unit":
        num = document.querySelector(
          '[data-fi-action="max-width-value"]',
        ).value;
        unit = document.querySelector(
          '[data-fi-action="max-width-unit"]',
        ).value;
        setStyle(component, "max-width", num ? num + unit : "");
        break;
      case "height-mode":
        if (val === "auto") {
          setStyle(component, "height", "");
        } else {
          var hVal = document.querySelector('[data-fi-action="height-value"]');
          var hUnit = document.querySelector('[data-fi-action="height-unit"]');
          num = hVal ? hVal.value : "100";
          unit = hUnit ? hUnit.value : "px";
          setStyle(component, "height", num + unit);
        }
        break;
      case "height-value":
      case "height-unit":
        var hMode = document.querySelector('[data-fi-action="height-mode"]');
        if (hMode && hMode.value === "custom") {
          num = document.querySelector('[data-fi-action="height-value"]').value;
          unit = document.querySelector('[data-fi-action="height-unit"]').value;
          setStyle(component, "height", num + unit);
        }
        break;
```

**Replacement Code**:
```javascript
      case "width-value":
      case "width-unit":
        var wMode = document.querySelector('[data-fi-action="width-mode"]');
        if (wMode && wMode.value === "custom") {
          var wValEl = document.querySelector('[data-fi-action="width-value"]');
          var wUnitEl = document.querySelector('[data-fi-action="width-unit"]');
          num = wValEl ? wValEl.value : "100";
          unit = wUnitEl ? wUnitEl.value : "px";
          setStyle(component, "width", num + unit);
        }
        break;
      case "max-width-value":
      case "max-width-unit":
        var mwValEl = document.querySelector(
          '[data-fi-action="max-width-value"]',
        );
        var mwUnitEl = document.querySelector(
          '[data-fi-action="max-width-unit"]',
        );
        num = mwValEl ? mwValEl.value : "";
        unit = mwUnitEl ? mwUnitEl.value : "px";
        setStyle(component, "max-width", num ? num + unit : "");
        break;
      case "height-mode":
        if (val === "auto") {
          setStyle(component, "height", "");
        } else {
          var hVal = document.querySelector('[data-fi-action="height-value"]');
          var hUnit = document.querySelector('[data-fi-action="height-unit"]');
          num = hVal ? hVal.value : "100";
          unit = hUnit ? hUnit.value : "px";
          setStyle(component, "height", num + unit);
        }
        break;
      case "height-value":
      case "height-unit":
        var hMode = document.querySelector('[data-fi-action="height-mode"]');
        if (hMode && hMode.value === "custom") {
          var hValEl = document.querySelector('[data-fi-action="height-value"]');
          var hUnitEl = document.querySelector('[data-fi-action="height-unit"]');
          num = hValEl ? hValEl.value : "100";
          unit = hUnitEl ? hUnitEl.value : "px";
          setStyle(component, "height", num + unit);
        }
        break;
```

#### Sub-step 4B: Explicit Visibility Toggle Logic
**Current State**:
Lines 502-510 call `toggleClass(component, "bld-hide-...", control.checked)` relying on an inverted parameter name.

**Action**: Find the visibility cases in `applyControl` and make the class toggle explicit based on `control.checked`.

**Find**:
```javascript
      case "visible-desktop":
        toggleClass(component, "bld-hide-desktop", control.checked);
        break;
      case "visible-tablet":
        toggleClass(component, "bld-hide-tablet", control.checked);
        break;
      case "visible-mobile":
        toggleClass(component, "bld-hide-mobile", control.checked);
        break;
```

**Replacement Code**:
```javascript
      case "visible-desktop":
        if (control.checked) {
          component.removeClass("bld-hide-desktop");
        } else {
          component.addClass("bld-hide-desktop");
        }
        break;
      case "visible-tablet":
        if (control.checked) {
          component.removeClass("bld-hide-tablet");
        } else {
          component.addClass("bld-hide-tablet");
        }
        break;
      case "visible-mobile":
        if (control.checked) {
          component.removeClass("bld-hide-mobile");
        } else {
          component.addClass("bld-hide-mobile");
        }
        break;
```

#### Sub-step 4C: Debounce Text Inputs (`image-src`, `image-alt`, `link-url`, `link-label`, `href`)
**Current State**:
Lines 1605-1608 only include `content` and `button-label` in `isDeferredTextControl(control)`. Typing in `image-src` or `link-url` commits on every keystroke.

**Action**: Expand `isDeferredTextControl` to cover all text URL and label fields.

**Find**:
```javascript
    function isDeferredTextControl(control) {
      var action = control && control.getAttribute("data-fi-action");
      return action === "content" || action === "button-label";
    }
```

**Replacement Code**:
```javascript
    function isDeferredTextControl(control) {
      var action = control && control.getAttribute("data-fi-action");
      return (
        action === "content" ||
        action === "button-label" ||
        action === "image-src" ||
        action === "image-alt" ||
        action === "link-url" ||
        action === "link-label" ||
        action === "href"
      );
    }
```

**Verification**:
```powershell
node --check assets/js/builder/friendly-inspector.js
node tests/theme_builder/inspector_image_contract_test.js
```
*Expected Output*: Both commands exit 0; `inspector_image_contract_test: PASS`.

---

### STEP 5: `assets/js/builder/editor-app.js`
**Context Injection**:
- File: `assets/js/builder/editor-app.js`
- Environment: Browser ES5
- Global Keydown Handler: `handleGlobalKeydown(e)`.
- Canvas Initialization: `installInertCanvasGuards(doc)` (called in `initBuilder` and on iframe reload).
- Canvas Styles: `injectCanvasStyles()`.

#### Sub-step 5A: Forward Canvas Iframe Keydown Events
**Current State**:
Lines 3688-3701 attach a keydown listener to the iframe `doc` that only traps `Enter` on form submissions. Editor keyboard shortcuts are bound to parent `document` at line 5076, leaving the iframe in a keyboard deadzone.

**Action 5A.1**: In `installInertCanvasGuards(doc)`, add `doc.addEventListener("keydown", handleGlobalKeydown);`.

**Find**:
```javascript
    // Suppress Enter-key form submissions inside the canvas sandbox.
    doc.addEventListener(
      "keydown",
      function (event) {
        if (event.key !== "Enter") return;
        var form = event.target.closest("form");
        if (form) {
          event.preventDefault();
          event.stopImmediatePropagation();
        }
      },
      true,
    );
  }
```

**Replacement Code**:
```javascript
    // Suppress Enter-key form submissions inside the canvas sandbox.
    doc.addEventListener(
      "keydown",
      function (event) {
        if (event.key !== "Enter") return;
        var form = event.target.closest("form");
        if (form) {
          event.preventDefault();
          event.stopImmediatePropagation();
        }
      },
      true,
    );

    // Forward iframe keydown events to global editor shortcuts
    doc.addEventListener("keydown", handleGlobalKeydown);
  }
```

**Action 5A.2**: Find the anonymous `document.addEventListener("keydown", function (e) { ... })` at line 5076, extract it as named function `handleGlobalKeydown(e)`, make input detection inspect `e.target` directly, and register it on `document`.

**Find**:
```javascript
  // ── Keyboard shortcuts ──────────────────────────────────────────────────
  document.addEventListener("keydown", function (e) {
    var colorDrawer = document.getElementById("bldColorDrawer");
    if (
      e.key === "Escape" &&
      colorDrawer &&
      colorDrawer.classList.contains("is-open")
    ) {
      e.preventDefault();
      window.cancelColorPreview();
      colorDrawer.classList.remove("is-open");
      return;
    }
    if (colorDrawer && colorDrawer.classList.contains("is-open")) return;

    // Modal handling (before editor shortcuts)
    var openModals = document.querySelectorAll(".bld-modal.is-open");
    var openModal = openModals.length
      ? openModals[openModals.length - 1]
      : null;
    if (openModal) {
      if (e.key === "Escape") {
        e.preventDefault();
        if (openModal === modal) {
          closeModal(false);
        } else {
          closeBuilderModal(openModal);
        }
        return;
      }
      trapModalTab(e, openModal);
      return;
    }

    // Help modal — '?' key (only if no text field is focused)
    if (
      e.key === "?" &&
      document.activeElement.tagName !== "INPUT" &&
      document.activeElement.tagName !== "TEXTAREA"
    ) {
      e.preventDefault();
      var sm = document.getElementById("bldShortcutsModal");
      var closeHelp = document.getElementById("bldShortcutsClose");
      if (sm) openBuilderModal(sm, closeHelp);
      return;
    }
    // Delete selected custom component. Backspace is always reserved for text.
    if (document.body.classList.contains("builder-is-busy")) return;
    if (e.key === "Escape" && document.body.classList.contains("is-preview-mode")) {
      e.preventDefault();
      var previewButton = document.getElementById("tbPreviewMode");
      if (previewButton) previewButton.click();
      return;
    }
    var meta = e.metaKey || e.ctrlKey;
    if (meta && !e.shiftKey && (e.key === "k" || e.key === "K")) {
      e.preventDefault();
      openCommandPalette();
      return;
    }
    if (
      e.altKey &&
      (e.key === "ArrowUp" || e.key === "ArrowDown") &&
      !document.activeElement.matches("input,textarea,select") &&
      !_isRteActive
    ) {
      e.preventDefault();
      moveSelectedComponent(e.key === "ArrowUp" ? -1 : 1);
      return;
    }
    if (EditorInteractions.shouldDeleteSelectedComponent(e)) {
      e.preventDefault();
      deleteSelectedComponent();
      return;
    }
    if (meta && e.shiftKey && (e.key === "s" || e.key === "S")) {
      e.preventDefault();
      // Ctrl/Cmd+Shift+S: Publish (documented in help modal)
      var publishBtn = document.getElementById("tbPublish");
      if (publishBtn && !publishBtn.disabled) {
        publishBtn.click();
      }
    } else if (meta && !e.shiftKey && (e.key === "s" || e.key === "S")) {
      e.preventDefault();
      saveDraft({ silent: false, force: true });
    } else if (meta && !e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      editor.UndoManager.undo();
    } else if (meta && e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      editor.UndoManager.redo();
    } else if (meta && !e.shiftKey && (e.key === "d" || e.key === "D")) {
      e.preventDefault();
      duplicateSelectedComponent();
    } else if (e.key === "Escape") {
      var activeElement = document.activeElement;
      var isEditingField =
        activeElement &&
        (activeElement.matches("input,textarea,select") ||
          activeElement.isContentEditable);
      if (!isEditingField && !_isRteActive) {
        var backButton = document.getElementById("tbBack");
        if (backButton) backButton.click();
      }
    }
  });
```

**Replacement Code**:
```javascript
  // ── Keyboard shortcuts (Unified Parent + Canvas Listener) ────────────────
  function handleGlobalKeydown(e) {
    var colorDrawer = document.getElementById("bldColorDrawer");
    if (
      e.key === "Escape" &&
      colorDrawer &&
      colorDrawer.classList.contains("is-open")
    ) {
      e.preventDefault();
      window.cancelColorPreview();
      colorDrawer.classList.remove("is-open");
      return;
    }
    if (colorDrawer && colorDrawer.classList.contains("is-open")) return;

    // Modal handling (before editor shortcuts)
    var openModals = document.querySelectorAll(".bld-modal.is-open");
    var openModal = openModals.length
      ? openModals[openModals.length - 1]
      : null;
    if (openModal) {
      if (e.key === "Escape") {
        e.preventDefault();
        if (openModal === modal) {
          closeModal(false);
        } else {
          closeBuilderModal(openModal);
        }
        return;
      }
      trapModalTab(e, openModal);
      return;
    }

    // Determine if focus or event target is inside an editable field
    var target = e.target;
    var isTargetInput =
      target &&
      (target.tagName === "INPUT" ||
        target.tagName === "TEXTAREA" ||
        target.tagName === "SELECT" ||
        target.isContentEditable ||
        (EditorInteractions && EditorInteractions.isEditableTarget(target)));

    // Help modal — '?' key (only if no text field is focused)
    if (
      e.key === "?" &&
      !isTargetInput &&
      document.activeElement.tagName !== "INPUT" &&
      document.activeElement.tagName !== "TEXTAREA"
    ) {
      e.preventDefault();
      var sm = document.getElementById("bldShortcutsModal");
      var closeHelp = document.getElementById("bldShortcutsClose");
      if (sm) openBuilderModal(sm, closeHelp);
      return;
    }
    // Delete selected custom component. Backspace is always reserved for text.
    if (document.body.classList.contains("builder-is-busy")) return;
    if (e.key === "Escape" && document.body.classList.contains("is-preview-mode")) {
      e.preventDefault();
      var previewButton = document.getElementById("tbPreviewMode");
      if (previewButton) previewButton.click();
      return;
    }
    var meta = e.metaKey || e.ctrlKey;
    if (meta && !e.shiftKey && (e.key === "k" || e.key === "K")) {
      e.preventDefault();
      openCommandPalette();
      return;
    }
    if (
      e.altKey &&
      (e.key === "ArrowUp" || e.key === "ArrowDown") &&
      !isTargetInput &&
      !_isRteActive
    ) {
      e.preventDefault();
      moveSelectedComponent(e.key === "ArrowUp" ? -1 : 1);
      return;
    }
    if (EditorInteractions.shouldDeleteSelectedComponent(e)) {
      e.preventDefault();
      deleteSelectedComponent();
      return;
    }
    if (meta && e.shiftKey && (e.key === "s" || e.key === "S")) {
      e.preventDefault();
      // Ctrl/Cmd+Shift+S: Publish (documented in help modal)
      var publishBtn = document.getElementById("tbPublish");
      if (publishBtn && !publishBtn.disabled) {
        publishBtn.click();
      }
    } else if (meta && !e.shiftKey && (e.key === "s" || e.key === "S")) {
      e.preventDefault();
      saveDraft({ silent: false, force: true });
    } else if (meta && !e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      editor.UndoManager.undo();
    } else if (meta && e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      editor.UndoManager.redo();
    } else if (meta && !e.shiftKey && (e.key === "d" || e.key === "D")) {
      e.preventDefault();
      duplicateSelectedComponent();
    } else if (e.key === "Escape") {
      if (!isTargetInput && !_isRteActive) {
        var backButton = document.getElementById("tbBack");
        if (backButton) backButton.click();
      }
    }
  }

  document.addEventListener("keydown", handleGlobalKeydown);
```

#### Sub-step 5B: Inject Visibility Media Queries into Canvas
**Current State**:
Lines 4793-4796 of `injectCanvasStyles()` lack `@media` queries for `.bld-hide-desktop`, `.bld-hide-tablet`, and `.bld-hide-mobile`.

**Action**: Find the end of `bld-canvas-styles` declaration array and add the 3 media queries matching `core/lib/layout_renderer.php`.

**Find**:
```javascript
        /* Locked base node subtle dimming */
        '[data-bld-origin="base"]:not([data-bld-can-content="1"]):not([data-bld-node]) { opacity: 0.97; }',
        /* Section full-width toggle: neutralize inner container caps */
        '[data-bld-type="section"].bld-sec-fullwidth .container, [data-bld-type="section"].bld-sec-fullwidth .container-fluid { max-width: 100% !important; width: 100% !important; }',
      ].join("\n");
```

**Replacement Code**:
```javascript
        /* Locked base node subtle dimming */
        '[data-bld-origin="base"]:not([data-bld-can-content="1"]):not([data-bld-node]) { opacity: 0.97; }',
        /* Section full-width toggle: neutralize inner container caps */
        '[data-bld-type="section"].bld-sec-fullwidth .container, [data-bld-type="section"].bld-sec-fullwidth .container-fluid { max-width: 100% !important; width: 100% !important; }',
        /* Responsive visibility */
        "@media (min-width: 1025px) { .bld-hide-desktop { display: none !important; } }",
        "@media (min-width: 769px) and (max-width: 1024px) { .bld-hide-tablet { display: none !important; } }",
        "@media (max-width: 768px) { .bld-hide-mobile { display: none !important; } }",
      ].join("\n");
```

**Verification**:
```powershell
node --check assets/js/builder/editor-app.js
node tests/theme_builder/editor_ux_contract_test.js
```
*Expected Output*: Both commands exit 0; `editor_ux_contract_test: PASS`.

---

### STEP 6: `assets/js/builder/smm-blocks.js`
**Context Injection**:
- File: `assets/js/builder/smm-blocks.js`
- Environment: Browser ES5
- Key Functions: `addBuilderBlock(blockId, definition)`, `stampBlockDataIds()`, `applyPageBlockRestrictions(pageSlug)`.
- Test Constraint: `substr_count($jsSource, 'bm.add("smm-custom-html"') === 2` in `tests/theme_builder/block_contract_test.php` line 77 must be preserved.

#### Sub-step 6A: Ensure `addBuilderBlock` Pre-stamps `data-id`
**Current State**:
Lines 33-38 do not guarantee `definition.attributes["data-id"]` is set prior to GrapesJS block instantiation.

**Action**: Find `addBuilderBlock` and ensure `definition.attributes["data-id"]` is stamped.

**Find**:
```javascript
  function addBuilderBlock(blockId, definition) {
    if (DISABLED_TRANSACTION_BLOCKS[blockId]) {
      return null;
    }
    return bm.add(blockId, definition);
  }
```

**Replacement Code**:
```javascript
  function addBuilderBlock(blockId, definition) {
    if (DISABLED_TRANSACTION_BLOCKS[blockId]) {
      return null;
    }
    definition = definition || {};
    var existingAttrs = definition.attributes || {};
    definition.attributes = Object.assign({}, existingAttrs, {
      "data-id": blockId,
    });
    return bm.add(blockId, definition);
  }
```

#### Sub-step 6B: Switch Deferred Blocks to `addBuilderBlock`
**Current State**:
Lines 3818 to 4477 register 13 deferred blocks using raw `bm.add(...)` without `data-id`.

**Action**: Replace `bm.add` with `addBuilderBlock` for each of the 13 deferred blocks:
1. `recent-orders-table` (line 3818)
2. `services-preview` (line 3890)
3. `announcement-banner` (line 3982)
4. `faq-accordion` (line 4023)
5. `news-slider` (line 4060)
6. `divider` (line 4151)
7. `spacer` (line 4169)
8. `stats-row-preset` (line 4181)
9. `full-dashboard-preset` (line 4206)
10. `referral-widget` (line 4296)
11. `ticket-summary-card` (line 4362)
12. `api-key-card` (line 4439)
13. `stats-banner` (line 4477)

**Find (block 1)**:
```javascript
    bm.add("recent-orders-table", {
```
**Replacement Code (block 1)**:
```javascript
    addBuilderBlock("recent-orders-table", {
```

**Find (block 2)**:
```javascript
    bm.add("services-preview", {
```
**Replacement Code (block 2)**:
```javascript
    addBuilderBlock("services-preview", {
```

**Find (block 3)**:
```javascript
    bm.add("announcement-banner", {
```
**Replacement Code (block 3)**:
```javascript
    addBuilderBlock("announcement-banner", {
```

**Find (block 4)**:
```javascript
    bm.add("faq-accordion", {
```
**Replacement Code (block 4)**:
```javascript
    addBuilderBlock("faq-accordion", {
```

**Find (block 5)**:
```javascript
    bm.add("news-slider", {
```
**Replacement Code (block 5)**:
```javascript
    addBuilderBlock("news-slider", {
```

**Find (block 6)**:
```javascript
    bm.add("divider", {
```
**Replacement Code (block 6)**:
```javascript
    addBuilderBlock("divider", {
```

**Find (block 7)**:
```javascript
    bm.add("spacer", {
```
**Replacement Code (block 7)**:
```javascript
    addBuilderBlock("spacer", {
```

**Find (block 8)**:
```javascript
    bm.add("stats-row-preset", {
```
**Replacement Code (block 8)**:
```javascript
    addBuilderBlock("stats-row-preset", {
```

**Find (block 9)**:
```javascript
    bm.add("full-dashboard-preset", {
```
**Replacement Code (block 9)**:
```javascript
    addBuilderBlock("full-dashboard-preset", {
```

**Find (block 10)**:
```javascript
    bm.add("referral-widget", {
```
**Replacement Code (block 10)**:
```javascript
    addBuilderBlock("referral-widget", {
```

**Find (block 11)**:
```javascript
    bm.add("ticket-summary-card", {
```
**Replacement Code (block 11)**:
```javascript
    addBuilderBlock("ticket-summary-card", {
```

**Find (block 12)**:
```javascript
    bm.add("api-key-card", {
```
**Replacement Code (block 12)**:
```javascript
    addBuilderBlock("api-key-card", {
```

**Find (block 13)**:
```javascript
    bm.add("stats-banner", {
```
**Replacement Code (block 13)**:
```javascript
    addBuilderBlock("stats-banner", {
```

#### Sub-step 6C: Apply Page Restrictions After Deferred Registration
**Current State**:
Lines 4550-4554 call `stampBlockDataIds()` and exit `setTimeout(..., 1)` without calling `applyPageBlockRestrictions`.

**Action**: Find the tail of the `setTimeout` block in `assets/js/builder/smm-blocks.js` and call `applyPageBlockRestrictions` for the active page.

**Find**:
```javascript
    // Stamp the deferred blocks registered above (see stampBlockDataIds).
    stampBlockDataIds();
  }, 1);
```

**Replacement Code**:
```javascript
    // Stamp the deferred blocks registered above (see stampBlockDataIds).
    stampBlockDataIds();
    var pageSelect = document.getElementById("tbPageSelect");
    var activePage =
      pageSelect && pageSelect.value ? pageSelect.value : "dashboard";
    applyPageBlockRestrictions(activePage);
  }, 1);
```

**Verification**:
```powershell
node --check assets/js/builder/smm-blocks.js
C:\xampp\php\php.exe tests\theme_builder\block_contract_test.php
```
*Expected Output*: Both commands exit 0; `block_contract_test: 171 passed, 0 failed out of 171` and `block_contract_test: PASS`.

---

### STEP 7: Create Automated Regression Test `tests/theme_builder/v6_integrity_contract_test.js`
**Context Injection**:
- File: `tests/theme_builder/v6_integrity_contract_test.js`
- Runtime: Node.js (CommonJS / ES modules compatible)
- Scope: Assert all D-1 through D-6 contract requirements statically against source code.

**Action**: Create `tests/theme_builder/v6_integrity_contract_test.js` with the exact content below:

```javascript
const fs = require("fs");
const path = require("path");

const root = path.resolve(__dirname, "..", "..");
const layoutRenderer = fs.readFileSync(path.join(root, "core", "lib", "layout_renderer.php"), "utf8");
const httpLib = fs.readFileSync(path.join(root, "core", "lib", "theme_builder_http.php"), "utf8");
const appearance = fs.readFileSync(path.join(root, "core", "module", "admin", "appearance.php"), "utf8");
const inspector = fs.readFileSync(path.join(root, "assets", "js", "builder", "friendly-inspector.js"), "utf8");
const editorApp = fs.readFileSync(path.join(root, "assets", "js", "builder", "editor-app.js"), "utf8");
const smmBlocks = fs.readFileSync(path.join(root, "assets", "js", "builder", "smm-blocks.js"), "utf8");

const assertions = [
  ["D-1: layout_renderer.php defines array_is_list polyfill", layoutRenderer.includes('function array_is_list(array $array): bool')],
  ["D-1: theme_builder_http.php defines array_is_list polyfill", httpLib.includes('function array_is_list(array $array): bool')],
  ["D-2: editor-app.js canvas styles include bld-hide-desktop media query", editorApp.includes('.bld-hide-desktop { display: none !important; }')],
  ["D-2: editor-app.js canvas styles include bld-hide-tablet media query", editorApp.includes('.bld-hide-tablet { display: none !important; }')],
  ["D-2: editor-app.js canvas styles include bld-hide-mobile media query", editorApp.includes('.bld-hide-mobile { display: none !important; }')],
  ["D-3: editor-app.js wires handleGlobalKeydown to canvas iframe", editorApp.includes('doc.addEventListener("keydown", handleGlobalKeydown)')],
  ["D-3: editor-app.js wires handleGlobalKeydown to parent document", editorApp.includes('document.addEventListener("keydown", handleGlobalKeydown)')],
  ["D-4: smm-blocks.js addBuilderBlock pre-stamps data-id", smmBlocks.includes('"data-id": blockId')],
  ["D-4: smm-blocks.js deferred callback calls applyPageBlockRestrictions", smmBlocks.includes('applyPageBlockRestrictions(activePage)')],
  ["D-5: appearance.php migration screen references v7 migration sql", appearance.includes('20260609_theme_builder_v7.sql')],
  ["D-6: friendly-inspector.js isDeferredTextControl includes image-src and link-url", inspector.includes('action === "image-src"') && inspector.includes('action === "link-url"')],
  ["D-7: friendly-inspector.js explicit removeClass/addClass for visible-desktop", inspector.includes('component.removeClass("bld-hide-desktop")') && inspector.includes('component.addClass("bld-hide-desktop")')]
];

let failed = 0;
assertions.forEach(([name, passed]) => {
  if (passed) {
    console.log(`PASS: ${name}`);
  } else {
    console.error(`FAIL: ${name}`);
    failed++;
  }
});

if (failed > 0) {
  process.exitCode = 1;
} else {
  console.log("v6_integrity_contract_test: ALL PASSED");
}
```

**Verification**:
```powershell
node tests/theme_builder/v6_integrity_contract_test.js
```
*Expected Output*: All 12 assertions PASS; exits 0.

---

### STEP 8: Asset Mirror Synchronization & Full Verification Suite
**Context Injection**:
- Law: `public/assets/` is served directly by the web server / `dev_router.php`.
- Action: Synchronize modified assets to `public/assets/` and verify SHA256 hashes are identical.

**Action**: Execute the following PowerShell block:
```powershell
Copy-Item "assets\js\builder\friendly-inspector.js" "public\assets\js\builder\friendly-inspector.js" -Force
Copy-Item "assets\js\builder\editor-app.js" "public\assets\js\builder\editor-app.js" -Force
Copy-Item "assets\js\builder\smm-blocks.js" "public\assets\js\builder\smm-blocks.js" -Force

$files = @(
  "js\builder\friendly-inspector.js",
  "js\builder\editor-app.js",
  "js\builder\smm-blocks.js"
)
foreach ($f in $files) {
  $hashSrc = (Get-FileHash "assets\$f").Hash
  $hashDst = (Get-FileHash "public\assets\$f").Hash
  if ($hashSrc -eq $hashDst) {
    Write-Host "MIRROR OK: $f ($hashSrc)" -ForegroundColor Green
  } else {
    Write-Host "MIRROR MISMATCH: $f" -ForegroundColor Red
    exit 1
  }
}
```

**Final Suite Verification**:
Execute the complete test battery:
```powershell
# PHP Test Battery
C:\xampp\php\php.exe tests\theme_builder\renderer_test.php
C:\xampp\php\php.exe tests\theme_builder\preview_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\validator_test.php
C:\xampp\php\php.exe tests\theme_builder\block_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\migrator_test.php
C:\xampp\php\php.exe tests\theme_builder\html_sanitizer_test.php

# Node Test Battery
node tests\theme_builder\v6_integrity_contract_test.js
node tests\theme_builder\base_node_utils_test.js
node tests\theme_builder\bootstrap_contract_test.js
node tests\theme_builder\editor_interactions_test.js
node tests\theme_builder\editor_selection_contract_test.js
node tests\theme_builder\editor_serialization_test.js
node tests\theme_builder\editor_ux_contract_test.js
node tests\theme_builder\editor_save_contract_test.js
node tests\theme_builder\inspector_image_contract_test.js
```
*Expected Result*: 100% of all PHP and Node test suites pass with zero failures.

---

## 9. Execution Addendum — Completed

**Status**: All steps (1–8) executed and verified. 100% of the PHP and Node suites pass with zero failures.

### Per-step verification results

| Step | Verification | Result |
|---|---|---|
| 1 | `renderer_test.php` standalone | `33 passed, 0 failed` → PASS |
| 2 | `php -l theme_builder_http.php` | No syntax errors |
| 3 | `php -l appearance.php` + `endpoint_contract_test.php` | Clean + 11/11 PASS |
| 4 | `node --check` + `inspector_image_contract_test.js` | Clean + PASS |
| 5 | `node --check` + `editor_ux_contract_test.js` | Clean + PASS |
| 6 | `node --check` + `block_contract_test.php` | Clean + 171/171 PASS |
| 7 | `node v6_integrity_contract_test.js` | 12/12 assertions PASS, exit 0 |
| 8 | Mirror hashes + full battery | 3/3 MIRROR OK; PHP 8/8 + Node 9/9 PASS; eslint `--max-warnings=0` exit 0 |

Full battery detail: renderer 33/33 · preview 20245/20245 · validator 49/49 · block 171/171 · template 65/65 · endpoint 11/11 · migrator 28/28 · html_sanitizer 57/57 · all 9 Node suites exit 0.

### Execution deltas (justified deviations from the literal steps)

1. **D-7 follow-through**: after converting the three `visible-*` cases to explicit `removeClass/addClass` branches, the module-level `toggleClass(component, className, visible)` helper became dead code. It was removed — required by the enforced lint law `eslint --max-warnings=0` (would otherwise fail `npm run test:builder:js`).
2. **STEP 5A.2 executed as five ASCII-only chunk replacements** instead of one whole-block replacement: `assets/js/builder/editor-app.js` stores literal mojibake bytes in several comment lines (e.g. `â€”`, `â”€`), so any `original_text` spanning those lines cannot match. The function rename, `isTargetInput` insertion, `?` guard, `Alt+Arrow` guard, and `Escape` branch + `document.addEventListener("keydown", handleGlobalKeydown)` registration were applied as separate replacements anchored on ASCII-only lines. The pre-existing section comment line was left untouched (the planned "(Unified Parent + Canvas Listener)" comment text was omitted to avoid writing non-ASCII into the file).
3. **STEP 6C**: `activePage` resolves from `#tbPageSelect` with a `"dashboard"` fallback, exactly as specified.

### Live browser verification (cache-disabled fresh load, `?page=dashboard`)

- **D-2**: the canvas iframe's `#bld-canvas-styles` contains all three responsive media queries (desktop/tablet/mobile = true/true/true).
- **D-3**: a `?` keydown dispatched **inside the canvas iframe** opens the Help modal (real `.is-open`, `display:flex`); `Ctrl+K` from inside the iframe opens the command palette with focus landing in `#bldCommandInput`; `Escape` from the parent document closes open modals. Note: for synthetic cross-realm `KeyboardEvent`s the `defaultPrevented` flag / `dispatchEvent` return did not reflect the internal `preventDefault()` call (Chromium reporting quirk); the synchronous modal state changes prove the handler path executes.
- **D-4**: all 35 rendered blocks carry `data-id` (including the deferred `recent-orders-table`), and the deferred block is correctly visible on `dashboard` (no leaked-hidden state on first load).

**Files changed**: `core/lib/layout_renderer.php`, `core/lib/theme_builder_http.php`, `core/module/admin/appearance.php`, `assets/js/builder/friendly-inspector.js`, `assets/js/builder/editor-app.js`, `assets/js/builder/smm-blocks.js` (+ mirrored to `public/assets/js/builder/`), new `tests/theme_builder/v6_integrity_contract_test.js`.
