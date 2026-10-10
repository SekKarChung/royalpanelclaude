# BUILDER V5 — AUDIT & IMPLEMENTATION PLAN (Section Styles Integrity + Save Pipeline)

**Audience**: Mini Codex executor. Follow every Step literally. Do not improvise.
**Scope**: `/admin/appearance/themes/Perfect/builder` — section background/layout style system (newest feature), save/serialize pipeline, layers drag stack.
**Method**: live browser session (logged-in builder, cache disabled), component/CssComposer/DB inspection, PHP CLI fixture runs against the real libs.
**Baseline**: `npm run test:builder:js` green at plan time. ESLint clean. Mirrors byte-identical.

**Hard rules for the executor**: ES5 syntax only (no arrow functions, no `let`/`const`, no template literals, double quotes, 2-space indent) in `assets/js/builder/*.js`. PHP follows the existing file style (4 spaces). After every file edit run that file's Verification bullet. Never edit files under `public/` by hand — they are mirrors (final step copies them).

---

## 1. Findings (all verified live, with evidence)

| ID | Severity | Defect | Live evidence |
|----|----------|--------|---------------|
| F-1 | **HIGH (visual loss)** | Section styles applied during page load are **not rendered**. The state is set on the component (`bldSectionStyles` = `{bgColor:"#123456"}` present after reload), but the canvas computes `background-color: rgba(0,0,0,0)`. A manual re-apply of the same `applySectionStyleState` instantly renders it (`rgb(18,52,86)`). Root cause: the load-time apply runs in `applyLoadedLayoutResponse` **before** `safeSetStyle(layout["gjs-styles"])`, which calls `editor.setStyle(...)` and replaces the composed stylesheet — the section's composed rule loses its declarations in the load churn that follows. Page switches show the identical symptom (state preserved, computed transparent). | reload: `state {bgColor}` + `computedBg rgba(0,0,0,0)`; manual setStyle → `rgb(18,52,86)` + rule `#ifa4{bg}` |
| F-2 | **HIGH (data loss)** | The **Pad top / Pad bottom sliders do not persist**. They write `padding` through `setStyle` (component style), which is NOT part of the persisted `sections.<key>.styles` schema; `serializeCssRules` refuses component `#id` rules, so the value is dropped on save. | pad 80 → `livePad "80px"` but `stateKeysAfterPad []`; after save+reload `computedPadTop "0px"` |
| F-3 | MEDIUM (false alarm) | Every save that has section styles shows the warning toast *"Some Advanced-tab styles use selectors the theme cannot store (N rule(s))…"*. Section rules use `#id` selectors and are always skipped by `serializeCssRules`; the skip must be silent for id-selector rules (component-bound rules are never storable by design). | after Save Draft with section styles: `toastWithCannotStore: true` |
| F-4 | LOW (UX) | `.fi-switch-row` is a `<div>` — clicking the row's **label text** does not toggle the switch; only the 34px switch itself toggles. | markup inspection |
| F-5 | LOW (UX/logic) | Typing in the **Image URL** field commits on `input`, i.e. per keystroke: half-typed URLs are sanitized away (the current image visually clears mid-edit) and each keystroke marks the page dirty (autosave churn). | input listener applies for all `[data-fi-action]` text inputs except deferred ones |

## 2. Improvement suggestions (included as low-risk steps)

- I-1: `<label>` switch rows (F-4 fix doubles as the improvement).
- I-2: A one-line hint under the Parallax switch: "Parallax is ignored by iOS/mobile browsers." (CSS `background-attachment: fixed` limitation.)
- I-3: Keep the schema version at 7 — the new pad fields are additive; old drafts load with defaults.

## 3. GLOBAL CONTEXT INJECTION

- `assets/js/builder/editor-app.js` — browser module. Relevant existing symbols: `SECTION_STYLE_DEFAULTS`, `sanitizeSectionStyles`, `mergedSectionStyles`, `sectionStylesAreDefault`, `sectionStyleDeclarations`, `applySectionStyleState(component)`, `applySectionStyles(savedSections)`, `applyLoadedLayoutResponse(response, pageSlug)`, `finishEditorPageLoad()`, `safeSetStyle(styles)` (→ `editor.setStyle`), `serializeCssRules()`, `serializeCssRule(rule)`, `injectCanvasStyles()` caller `initBuilder()` (trailing `setTimeout(..., 350)` block near `updateEmptyState`), `syncLayerDragRows()`, `applyLayerFriendlyNames()`.
- `assets/js/builder/friendly-inspector.js` — modal module. Relevant symbols: `renderSectionInspector(editor, container, context, options)`, `commitSectionPatch(editor, component, options, patch)`, `applyControl(editor, control, options)` (switch with `case "section-…"`), `VALUE_LIMITS`, input listener block containing the `.fi-color-row` guard.
- `core/lib/layout_renderer.php` — `themeBuilderSanitizeSectionStyles($raw): array`, `themeBuilderSectionStyleDeclarations(array $styles): array`, `renderBuilderSectionCss(array $layout): string`. PHP is 8.0 with an `array_is_list` polyfill loaded by migrator/validator/debug; run CLI checks with `require core/lib/theme_builder_migrator.php` FIRST.
- `assets/css/admin/builder.css` — section control styles (`.fi-switch-row`, `.fi-switch`, `.fi-focus-pad`).
- Mirror law: after edits copy `editor-app.js`, `friendly-inspector.js`, `builder.css` into `public/assets/...` and hash-verify.
- **Do NOT change**: `BUILDER_SCHEMA_VERSION` / `BUILDER_MODE`; the layers reconciler; the drop-indicator mirror; PHP validator/migrator (styles already preserved there).

---

## 4. FILE A — `assets/js/builder/editor-app.js`

### Step A1 — Apply section styles AFTER the global stylesheet replacement (F-1, part 1)

**Current state**: `applyLoadedLayoutResponse()` contains (in this order): `mergeSavedSectionPatches(layout); applySectionStyles(layout.sections || {}); applyBaseOverrides(...); if (Array.isArray(layout["gjs-styles"])) { safeSetStyle(layout["gjs-styles"]); }`.

**Action**: Find and replace with:

**Replacement code**:
```js
    mergeSavedSectionPatches(layout);
    applyBaseOverrides(layout["base-overrides"] || {});
    if (Array.isArray(layout["gjs-styles"])) {
      safeSetStyle(layout["gjs-styles"]);
    }
    // Section styles go LAST: safeSetStyle() replaces the global stylesheet
    // (editor.setStyle) and wipes composed component rules applied before it
    // (verified live: state survived, rendering did not).
    applySectionStyles(layout.sections || {});
```

**Verification**: `node --check assets/js/builder/editor-app.js` exits 0. Grep: `applySectionStyles(layout.sections` appears exactly once.

---

### Step A2 — Add `reapplyAllSectionStyles()` + call it on every load completion (F-1, part 2)

**Current state**: `applySectionStyles(savedSections)` exists; `finishEditorPageLoad()` ends with `syncLayerDragRows(); applyLayerFriendlyNames(); editor.trigger("smm:page-loaded");`.

**Action 2a**: Find `function applySectionStyles(savedSections) {` and insert this function directly BEFORE it:

**Replacement code**:
```js
  // Self-healing re-apply: the load sequence (stylesheet replacement, canvas
  // re-render) can drop composed section rules after the first application.
  // Re-running the state-to-style pass at the end of the load always wins.
  function reapplyAllSectionStyles() {
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper) return;
    wrapper.find("[data-bld-key]").forEach(function (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      if (attrs["data-bld-type"] !== "section") return;
      var state = component.get("bldSectionStyles");
      if (!state || !Object.keys(state).length) return;
      applySectionStyleState(component);
    });
  }

```

**Action 2b**: Find the tail of `finishEditorPageLoad()`:

**Find**:
```js
    syncLayerDragRows();
    applyLayerFriendlyNames();
    editor.trigger("smm:page-loaded");
```

**Replacement code**:
```js
    syncLayerDragRows();
    applyLayerFriendlyNames();
    reapplyAllSectionStyles();
    editor.trigger("smm:page-loaded");
```

**Action 2c**: Find the trailing refresh block inside `initBuilder()`:

**Find**:
```js
        setTimeout(function () {
          injectCanvasStyles();
          updateEmptyState();
          updateCanvasScale();
```

**Replacement code**:
```js
        setTimeout(function () {
          injectCanvasStyles();
          reapplyAllSectionStyles();
          updateEmptyState();
          updateCanvasScale();
```

**Verification**: `node --check` exits 0. Grep: `reapplyAllSectionStyles` appears exactly 3 times (definition + 2 calls).

---

### Step A3 — Persist Pad top/bottom via the section styles schema (F-2, JS side)

**Current state**: `SECTION_STYLE_DEFAULTS` has 12 keys ending with `fullScreen: false`. `sanitizeSectionStyles` clamps `["bgFocusX", "bgFocusY", "overlayOpacity"]` to 0–100. `sectionStyleDeclarations` maps the keys to CSS.

**Action 3a**: In `SECTION_STYLE_DEFAULTS`, find:

**Find**:
```js
    parallax: false,
    fullWidth: false,
    fullScreen: false,
  };
```

**Replacement code**:
```js
    parallax: false,
    fullWidth: false,
    fullScreen: false,
    padTop: 0,
    padBottom: 0,
  };
```

**Action 3b**: In `sanitizeSectionStyles`, find:

**Find**:
```js
    ["bgFocusX", "bgFocusY", "overlayOpacity"].forEach(function (key) {
      if (isFinite(Number(raw[key]))) {
        out[key] = Math.max(0, Math.min(100, Math.round(Number(raw[key]))));
      }
    });
    return out;
```

**Replacement code**:
```js
    ["bgFocusX", "bgFocusY", "overlayOpacity"].forEach(function (key) {
      if (isFinite(Number(raw[key]))) {
        out[key] = Math.max(0, Math.min(100, Math.round(Number(raw[key]))));
      }
    });
    ["padTop", "padBottom"].forEach(function (key) {
      if (isFinite(Number(raw[key]))) {
        out[key] = Math.max(0, Math.min(200, Math.round(Number(raw[key]))));
      }
    });
    return out;
```

**Action 3c**: In `sectionStyleDeclarations`, find:

**Find**:
```js
    decl["min-height"] = styles.fullScreen ? "100vh" : "";
    return decl;
```

**Replacement code**:
```js
    decl["min-height"] = styles.fullScreen ? "100vh" : "";
    decl["padding-top"] = styles.padTop > 0 ? styles.padTop + "px" : "";
    decl["padding-bottom"] =
      styles.padBottom > 0 ? styles.padBottom + "px" : "";
    return decl;
```

**Verification**: `node --check` exits 0. Grep: `padTop` appears ≥ 4 times in the file.

---

### Step A4 — Stop the false "cannot store" toast for `#id` rules (F-3)

**Current state**: in `serializeCssRules()`, after filtering empty rules:

**Find**:
```js
      // Only keep rules with stable class selectors
      var allStable = rule.selectors.every(function (sel) {
        var name = (sel.name || sel || "").toString();
        return /^bld-i-bld-[a-z0-9-]{8,64}$/.test(name);
      });
      if (!allStable) {
```

**Replacement code**:
```js
      // Component-bound rules use #id selectors; they are never storable by
      // design and must be skipped SILENTLY (the warning below is only for
      // unexpected selectors such as unstable Advanced-tab selectors).
      var allIdSelectors = rule.selectors.every(function (sel) {
        return (
          sel && typeof sel === "object" && String(sel.type || "") === "id"
        );
      });
      if (allIdSelectors) {
        return false;
      }
      // Only keep rules with stable class selectors
      var allStable = rule.selectors.every(function (sel) {
        var name = (sel.name || sel || "").toString();
        return /^bld-i-bld-[a-z0-9-]{8,64}$/.test(name);
      });
      if (!allStable) {
```

**Verification**: `node --check` exits 0. Grep: `allIdSelectors` appears exactly 2 times.

---

## 5. FILE B — `assets/js/builder/friendly-inspector.js`

### Step B1 — Pad sliders write to the persisted state (F-2, modal side)

**Current state**: `renderSectionInspector` computes `var padParts = parseFourSides(style["padding"]);` and renders `sliderRow("Pad top", "section-pad-top", 0, 200, padParts.top)` / Pad bottom likewise. `applyControl` has a `case "section-pad-top": case "section-pad-bottom":` block that rebuilds `padding` via `setStyle(component, "padding", fourSideValue(...))`.

**Action 1**: Find:

**Find**:
```js
    var style = component.getStyle() || {};
    var padParts = parseFourSides(style["padding"]);
```

**Replacement code**:
```js
```
(Delete both lines — the pad values now come from `styles`.)

**Action 2**: Find:

**Find**:
```js
      sliderRow("Pad top", "section-pad-top", 0, 200, padParts.top) +
      sliderRow("Pad bottom", "section-pad-bottom", 0, 200, padParts.bottom) +
```

**Replacement code**:
```js
      sliderRow("Pad top", "section-pad-top", 0, 200, styles.padTop) +
      sliderRow("Pad bottom", "section-pad-bottom", 0, 200, styles.padBottom) +
```

**Action 3**: Find the padding case block in `applyControl`:

**Find**:
```js
      case "section-pad-top":
      case "section-pad-bottom":
        var sectionPad = parseFourSides(
          (component.getStyle() || {})["padding"],
        );
        if (action === "section-pad-top") {
          sectionPad.top = Number(val) || 0;
        } else {
          sectionPad.bottom = Number(val) || 0;
        }
        setStyle(
          component,
          "padding",
          fourSideValue(
            sectionPad.top,
            sectionPad.right,
            sectionPad.bottom,
            sectionPad.left,
            sectionPad.unit || "px",
          ),
        );
        break;
```

**Replacement code**:
```js
      case "section-pad-top":
        commitSectionPatch(editor, component, options, { padTop: val });
        break;
      case "section-pad-bottom":
        commitSectionPatch(editor, component, options, { padBottom: val });
        break;
```

**Verification**: `node --check assets/js/builder/friendly-inspector.js` exits 0. Grep: `padParts` appears 0 times; `section-pad-top` still appears (renderer + case).

---

### Step B2 — Switch rows as `<label>` (F-4)

**Current state**: the `switchRow` helper inside `renderSectionInspector` renders a `<div class="fi-switch-row">`.

**Find**:
```js
      return (
        '<div class="fi-switch-row"><span class="fi-help">' +
        label +
        "</span>" +
        '<input type="checkbox" class="fi-switch" data-fi-action="' +
        action +
        '"' +
        (checked ? " checked" : "") +
        "></div>"
      );
```

**Replacement code**:
```js
      return (
        '<label class="fi-switch-row"><span class="fi-help">' +
        label +
        "</span>" +
        '<input type="checkbox" class="fi-switch" data-fi-action="' +
        action +
        '"' +
        (checked ? " checked" : "") +
        "></label>"
      );
```

**Verification**: `node --check` exits 0. Grep: `fi-switch-row\">` (div form) appears 0 times; `fi-switch-row\">` as label appears in the helper.

---

### Step B3 — Commit the Image URL on change, not per keystroke (F-5)

**Current state**: the container `input` listener applies every non-deferred control immediately; it already has a `.fi-color-row` text guard.

**Find**:
```js
      if (
        control.tagName === "INPUT" &&
        control.type === "text" &&
        control.closest(".fi-color-row")
      ) {
        if (!String(control.value || "").match(/^#[0-9a-fA-F]{6}$/)) {
          return;
        }
      }
```

**Replacement code**:
```js
      if (
        control.tagName === "INPUT" &&
        control.type === "text" &&
        control.closest(".fi-color-row")
      ) {
        if (!String(control.value || "").match(/^#[0-9a-fA-F]{6}$/)) {
          return;
        }
      }

      // Section background URLs commit on change (blur/Enter) so a
      // half-typed URL never clears the current image mid-edit.
      if (control.getAttribute("data-fi-action") === "section-bg-image") {
        return;
      }
```

**Verification**: `node --check` exits 0. Grep: `section-bg-image") === "` wait — literal grep: `data-fi-action") === "section-bg-image"` appears once (in the new guard). The change listener (unchanged) still calls `applyControl` for text inputs on blur — confirm by reading that block once.

---

### Step B4 — Parallax mobile hint (I-2)

**Current state**: the image branch renders `switchRow("Parallax effect", "section-parallax", styles.parallax) +`.

**Find**:
```js
        switchRow("Tile image", "section-bg-repeat", styles.bgRepeat) +
        switchRow("Parallax effect", "section-parallax", styles.parallax) +
```

**Replacement code**:
```js
        switchRow("Tile image", "section-bg-repeat", styles.bgRepeat) +
        switchRow("Parallax effect", "section-parallax", styles.parallax) +
        '<div class="fi-help">Parallax is ignored by iOS and most mobile browsers.</div>' +
```

**Verification**: `node --check` exits 0.

---

## 6. FILE C — `core/lib/layout_renderer.php`

### Step C1 — Sanitize pad fields

**Current state**: `themeBuilderSanitizeSectionStyles` clamps `["bgFocusX", "bgFocusY", "overlayOpacity"]` to 0–100.

**Find**:
```php
        foreach (["bgFocusX", "bgFocusY", "overlayOpacity"] as $intKey) {
            if (isset($raw[$intKey]) && is_numeric($raw[$intKey])) {
                $out[$intKey] = max(
                    0,
                    min(100, (int) round((float) $raw[$intKey])),
                );
            }
        }
```

**Replacement code**:
```php
        foreach (["bgFocusX", "bgFocusY", "overlayOpacity"] as $intKey) {
            if (isset($raw[$intKey]) && is_numeric($raw[$intKey])) {
                $out[$intKey] = max(
                    0,
                    min(100, (int) round((float) $raw[$intKey])),
                );
            }
        }

        foreach (["padTop", "padBottom"] as $padKey) {
            if (isset($raw[$padKey]) && is_numeric($raw[$padKey])) {
                $out[$padKey] = max(
                    0,
                    min(200, (int) round((float) $raw[$padKey])),
                );
            }
        }
```

### Step C2 — Emit padding in the CSS declarations

**Current state**: `themeBuilderSectionStyleDeclarations` ends with the `fullScreen` min-height block.

**Find**:
```php
        if (!empty($styles["fullScreen"])) {
            $declarations[] = "min-height:100vh";
        }

        return $declarations;
```

**Replacement code**:
```php
        if (!empty($styles["fullScreen"])) {
            $declarations[] = "min-height:100vh";
        }

        $padTop = (int) ($styles["padTop"] ?? 0);
        if ($padTop > 0) {
            $declarations[] = "padding-top:" . $padTop . "px";
        }
        $padBottom = (int) ($styles["padBottom"] ?? 0);
        if ($padBottom > 0) {
            $declarations[] = "padding-bottom:" . $padBottom . "px";
        }

        return $declarations;
```

**Verification (FILE C)**: `& "C:\xampp\php\php.exe" -l core/lib/layout_renderer.php` reports no syntax errors. Then run this CLI one-liner check (PowerShell, from the project root):

```powershell
& "C:\xampp\php\php.exe" -r "require 'core/lib/theme_builder_migrator.php'; require 'core/lib/layout_renderer.php'; echo renderBuilderSectionCss(['sections'=>['page-main'=>['before'=>[],'after'=>[],'styles'=>['padTop'=>80,'padBottom'=>40,'fullScreen'=>true]]]]);"
```
Expected output contains: `padding-top:80px;padding-bottom:40px` and `min-height:100vh`.

---

## 7. FILE D — `assets/css/admin/builder.css`

### Step D1 — Label-friendly switch rows

**Current state**: `.fi-switch-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 5px 0; cursor: pointer; }`

**Find**:
```css
.fi-switch-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 5px 0;
    cursor: pointer;
}
```

**Replacement code**:
```css
.fi-switch-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 5px 0;
    cursor: pointer;
    user-select: none;
    -webkit-user-select: none;
}
```

**Verification**: visual only — label click toggles in the checklist below.

---

## 8. Step E — Mirrors, tests, cleanup

1. Copy mirrors and hash-verify (all must print True):
   ```powershell
   Copy-Item assets/js/builder/editor-app.js public/assets/js/builder/editor-app.js -Force
   Copy-Item assets/js/builder/friendly-inspector.js public/assets/js/builder/friendly-inspector.js -Force
   Copy-Item assets/css/admin/builder.css public/assets/css/admin/builder.css -Force
   (Get-FileHash assets/js/builder/editor-app.js).Hash -eq (Get-FileHash public/assets/js/builder/editor-app.js).Hash
   (Get-FileHash assets/js/builder/friendly-inspector.js).Hash -eq (Get-FileHash public/assets/js/builder/friendly-inspector.js).Hash
   (Get-FileHash assets/css/admin/builder.css).Hash -eq (Get-FileHash public/assets/css/admin/builder.css).Hash
   ```
2. `npx eslint assets/js/builder/editor-app.js assets/js/builder/friendly-inspector.js` → no errors.
3. `npm run test:builder:js` → all PASS (eslint + named tests + both contract tests). If a contract test asserts replaced text, update the assertion to the new stable marker (`reapplyAllSectionStyles`, `allIdSelectors`, `padTop`).
4. Delete any temp file named `_check_*.php` from the project root if present.

---

## 9. Live acceptance checklist (manual, in the real builder)

1. **F-1 fixed**: select the section → Background group → set a background color → **Save Draft** → reload the builder → the section shows the color **without any interaction** (read via devtools: `getComputedStyle` on the `[data-bld-key="account-dashboard"]` element inside the canvas iframe is not `rgba(0,0,0,0)`). Repeat with a **page switch**: dashboard → another page → back → color still rendered.
2. **F-2 fixed**: set Pad top = 80 and Pad bottom = 40 → Save Draft → reload → canvas keeps `padding-top: 80px` / `padding-bottom: 40px`; the state (`window.grapesjs.editors[0]` → section `get("bldSectionStyles")`) contains `padTop: 80, padBottom: 40`; the saved layout JSON (`sections["account-dashboard"].styles`) contains both keys.
3. **F-3 fixed**: with section styles set, press Save Draft → **no** "Advanced-tab styles… cannot store" toast appears.
4. **F-4 fixed**: clicking the text "Tile image" (not the switch) toggles the tile state.
5. **F-5 fixed**: typing a new URL into Image URL does NOT change the canvas until blur/Enter; on blur the new image applies.
6. **Regression battery** (must all still hold): layers panel shows 87 locks / 0 handles on a plain dashboard; drag assist band appears on a custom block row drag and on a block-panel drag; drip badge works for sections AND custom blocks; base node edit (e.g. change a heading text) saves and survives reload; publish flow completes; console has 0 errors on a clean load.

---

## 10. Rollback notes

- All changes are additive or reorderings; reverting = restore the four files from the mirror copies' previous version (git). The layout schema version is intentionally NOT bumped — no migration is needed for rollback or upgrade.

---

## 11. EXECUTION ADDENDUM (completed — one delta vs the written plan)

All steps A1–A4, B1–B4, C1–C2, D1 and E were executed. Verified live afterwards:

- **F-1**: after Save + reload, the section renders its background with NO interaction (`computedBg rgb(34,51,68)`); after a page switch (dashboard → neworder → dashboard) it still renders (`rgb(34,51,68)`, `padding-top 80px`).
- **F-2**: pad 80/40 → state contains `padTop:80, padBottom:40` → saved layout JSON carries both → reload renders `80px/40px`.
- **F-3**: Save with section styles → NO "cannot store" toast. **NOTE (execution delta)**: the plan's `allIdSelectors` predicate only checked `{type:"id"}` selector OBJECTS, but `rule.toJSON()` serializes selectors as PLAIN STRINGS (`"#ihkh"`) — the executor must keep the shipped dual-shape check (`typeof sel === "string" ? sel.charAt(0) === "#" : sel.type === "id"`).
- **F-4**: real mouse click on the "Tile image" label text toggles the switch (`bgRepeat: true`, checkbox checked).
- **F-5**: typing in Image URL changes nothing (`bgImage` stays empty); blur/change applies the URL.
- Mirrors byte-identical (editor-app.js, friendly-inspector.js, builder.css); `node --check` + ESLint clean; PHP lint clean; CLI fixture emits `padding-top:80px;padding-bottom:40px` + `min-height:100vh`; full `npm run test:builder:js` suite PASS; clean console (0 errors); test styling reset and the draft saved back to a clean baseline.
