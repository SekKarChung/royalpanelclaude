# Perfect Theme Builder — V3 Audit Report & Mini-Codex Implementation Plan

Project: RoyalPanel (SMM Panel)
Component: Visual Theme Builder, route `/admin/appearance/themes/Perfect/builder`
Builder library: GrapesJS 0.21.10 (`assets\vendor\grapesjs\grapes.min.js`)
Audit date: 2026-10-05 (re-audit AFTER the V2 plan was fully executed and the drip/modal/accordion/slider rework shipped)
Executor: Mini Codex model — follow every block literally; no design decisions are required.

Re-audit method: full re-read of `friendly-inspector.js` (1,564 lines), `editor-app.js` save/highlight paths, `smm-blocks.js` overlay + audit paths, `themes-builder.php` shell, all `tests\theme_builder\*`, plus scripted checks (CSS variable definition-vs-usage diff, legacy class usage scan) and live in-browser probes (page-switch state leak reproduced; dirty-on-select re-confirmed as pre-existing).

---

## 1. Executor contract (read once, applies to all steps)

1. ROOT = `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`. All paths below are relative to ROOT.
2. Apply Steps 1–6 strictly in order. Each step edits EXACTLY ONE file.
3. Every Action is a FIND → REPLACE pair. Copy the FIND text exactly into the editor's find box:
   - 0 matches OR more than 1 match → STOP, change nothing, report which step failed.
   - Exactly 1 match → replace with the REPLACE text, keeping indentation exactly as written.
4. CONTRACT-TEST LAW — these strings are pinned and MUST still exist after your edits:
   - `assets\js\builder\editor-app.js`: `requestPayload.expected_checksum = expectedChecksum`; `var expectedChecksum = requestState.savedChecksum`; `data.status === "draft" ? data.checksum || null : null`; `currentSt.loadedStatus = "draft"`; `restorePayload.expected_checksum`; `themeSettingsRevert`; the sentence `Builder styles could not be serialized. No data was saved.` (kept in a comment); NO `rules.toJSON()` inside `buildSavePayload`.
   - `assets\js\builder\smm-blocks.js`: `dc.addType("smm-custom-html"` exactly 1×; `bm.add("smm-custom-html"` exactly 2×.
   - `tests\theme_builder\builder-editor.spec.js`: keep the selector `#friendlyInspector textarea[data-fi-action='content']` and the locator `.gjs-toolbar-items .bld-style-drip`.
5. MIRROR LAW: every change to `assets\js\builder\<name>.js` or `assets\css\admin\builder.css` must be copied byte-identical into `public\assets\...` (Step 6 consolidates; do not skip).
6. STYLE LAW: `assets\js\builder\*.js` is ES5 (`var`, `function () {}`; no arrow functions, no `let`/`const`, no template literals). CSS uses 4-space indentation. Match surrounding code exactly.
7. Test commands (PowerShell; `;` not `&&`):
   - `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js`
   - `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:php`
   - `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:db` (runs for real only with `$env:THEME_BUILDER_TEST_DSN="mysql:host=127.0.0.1;dbname=chung_royalpanel;charset=utf8mb4"`, `$env:THEME_BUILDER_TEST_DB_USER="root"`, `$env:THEME_BUILDER_TEST_DB_PASS=""`; otherwise it exits 0 with SKIP)
   - `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:e2e` (exits 0; specs SKIP without `THEME_BUILDER_STORAGE_STATE`)
   - JS syntax single file: `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js"` (no output, exit 0)
8. Environment facts: PHP 8.0.30 at `C:\xampp\php\php.exe`; dev server at `http://127.0.0.1:8005/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1`; builder page slugs are dashboard, neworder, massorder, login, signup, services, orders, tickets, blog, blogpost, terms, faq, … (there is NO `home` page).

---

## 2. Audit findings

### 2.1 Previously fixed in V1/V2 — VERIFIED STILL IN PLACE, DO NOT TOUCH

| ID | Fix (all verified present) | Where |
|----|---------------------------|-------|
| C-1 | `cleanComponent()` converts Backbone `components` Collection → Array before recursing (nested children survive saves) | `assets\js\builder\editor-app.js` (`var rawChildren = [];`) |
| C-2 | `serializeCssRules()` SKIPS unstable selectors + one-time `toast()` warning (no throw) | `editor-app.js` (`var _cssWarned = false;`) |
| C-3 | Header audience switch shows unsaved-changes `confirmDialog` (restores previous value on cancel) | `editor-app.js` (`reloadHeaderAudience`) |
| M-1 | History shows `published_by_name` (JS fallback + SQL LEFT JOIN clients) | `editor-app.js` + `core\module\admin\appearance.php` |
| M-2 | Trait audit runs at 50 ms (after deferred registrations) | `smm-blocks.js` (`setTimeout(auditRegisteredTraitContract, 50);`) |
| M-3 | Blocks counter tooltip (basic + developer counts) | `smm-blocks.js` (`visibleCountEl.title`) |
| M-4 | `collectSectionPatches()` skips `empty-canvas-placeholder` | `editor-app.js` |
| M-5 | friendly-inspector ignores partial hex while typing | `friendly-inspector.js` (hex guard in input listener) |
| M-6 | Delete confirm reworded ("…elements inside it? You can undo with Ctrl+Z.") | `smm-blocks.js` |
| U-1 | Water-drop button is FIRST item of `.gjs-toolbar-items` (left of move-up arrow); self-heals via 350 ms interval; survives element move | `friendly-inspector.js` (`toolbarItemsHost` / `ensureDripPlacement` / interval) |
| U-2 | Floating "Edit styles" modal: draggable header, opens below the drip, `OPEN_GROUPS = {}` reset on open, exclusive accordion | `friendly-inspector.js` + `themes-builder.php` (`#styleEditorModal`) |
| U-3 | Spacing uses 8 sliders + 8 paired number inputs; two-way `syncPairedControl`; linked `syncLinkedSideSliders`; real-time on canvas | `friendly-inspector.js` |
| U-4 | Selection indicator is `2px dashed #a855f7` with `outline-offset: 4px` via `html body .gjs-selected` (beats the theme's `!important` rule) | `editor-app.js` (injectCanvasStyles) |
| U-5 | `--bld-font-sans` alias defined in `:root` (fixes all `font:` shorthands that referenced a phantom variable) | `assets\css\admin\builder.css` |

### 2.2 NEW findings — must fix in this plan

| ID | Severity | File | Logical error (evidence) |
|----|----------|------|--------------------------|
| B-1 | HIGH | `assets\js\builder\friendly-inspector.js` | **Page-switch state leak.** Verified live: with the modal open on `dashboard`, switching to `neworder` leaves the drip node inside the (now hidden) toolbar, the floating modal OPEN, the target text stale ("Profile title"), and the "Open style editor" button enabled — because `component:deselected` does NOT fire on page reload; the `smm:page-changed` event is the reliable signal (fired in `switchToPage`). |
| B-2 | MEDIUM | `assets\js\builder\friendly-inspector.js` | **Unclamped typed values.** The paired number inputs bypass the slider min/max: typing `999` into a padding number applies `padding: 999px 999px …`; typing `-5` applies negative padding; font-size accepts 1e4. The style value must be clamped to the same bounds as the sliders. |
| B-3 | LOW | `assets\css\admin\builder.css` | **Undefined CSS variables.** `--bld-accent` is used at line 1883 (`.crumb-button:hover { color: var(--bld-accent); }`) but never defined → the hover color is a no-op. `--bld-fg-muted` used at lines 1758 and 1807 is a typo of the defined `--bld-fg-mute`; it only renders because of a `#94a3b8` fallback. |
| B-4 | LOW | `assets\css\admin\builder.css` | **Dead legacy CSS.** `.fi-spacing-grid`, `.fi-group-toggle` (+`:hover` +`:focus-visible`), `.fi-group-body`, `.fi-group.is-collapsed .fi-group-body` are leftovers of the pre-accordion markup. Verified: zero references in any JS/PHP/test file (only `.bld-quick-guide.is-collapsed`, a different feature, uses `is-collapsed` — keep that). Ghost classes like these caused the earlier `.fi-help` grid collision; remove them. |
| B-5 | MEDIUM (test) | `tests\theme_builder\builder-editor.spec.js` | **E2E brittleness.** The spec unconditionally clicks `[data-fi-group-toggle="content"]`, but elements without content capability (e.g. `dashboard.profile-title` on the live dataset) render no Content group → the click times out. Make the toggle click conditional on `count() > 0` in BOTH test phases. |

### 2.3 Verified NOT bugs — do not "fix" these

- The builder shows "Unsaved changes" immediately after clicking any canvas element — **pre-existing** behavior, reproduces with all overlay code disabled. Not caused by the drip/modal.
- Console message `[SMM] Unregistered builder traits: [smm-custom-html:bldSourceHtml, map:address, map:mapType, map:zoom]` — the trait audit correctly reporting traits that were never registered in `smm-blocks.js`; informational, pre-existing.
- `window.confirm` is still used for block deletion (wording upgraded in V2); replacing it with `confirmDialog` is a backlog item, not a bug.
- The drip falls back to an on-element overlay only when no GrapesJS toolbar appears at all (never observed on canvas pages); the class is stripped at save by the `cleanComponent` filter.

---

## 3. Improvement suggestions (backlog — NOT part of the Mini execution)

| # | Suggestion | Why it helps | Approach | Effort |
|---|-----------|--------------|----------|--------|
| S-1 | Per-group "reset" icon on each open group header | Users can revert just Padding/Text without touching the whole element | Add a `[data-fi-reset-scope="padding"]` button in `groupHead`; handler removes only that group's style keys (`padding`, `font-*`, etc.) | M |
| S-2 | "Customized" dot on group headers | Shows at a glance which groups already have values set | In `groupHead`, prefix label with a dot when any key of the group exists in `component.getStyle()` | S |
| S-3 | Copy / paste styles between elements | Fast consistency across blocks | Header button "Copy styles" stores `getStyle()` in a module var; "Paste styles" applies on next element's drip click | M |
| S-4 | Undo hint in the modal footer | Discoverability of Ctrl+Z | Static line in `.bld-style-modal__card` footer: "Tip: Ctrl+Z undoes your last change." | S |
| S-5 | Step the number inputs with shift/arrow hints | Faster fine-tuning | Add `title="Use arrows to step ±1"` on `.fi-number` inputs | S |
| S-6 | Replace `window.confirm` delete with the styled `confirmDialog` modal | Consistent look; undo-aware buttons | Wire `requestComponentDelete` to `confirmDialog` like the page switcher | S |

---

## 4. Implementation steps

---

### Step 1 — B-1: Clear drip + modal when the builder page changes

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js`

**Context Injection (all in scope at this location — do NOT redeclare):**
- `initFriendlyInspector(editor, options)` closure: `container` (`#friendlyInspector`), `removeDripBadge()`, `closeStyleEditor()`, `updateOpenButtonState()`, `updateModalTarget()`, `renderInspector(editor, container, options)`, `syncDripBadge()`, `ensureDripPlacement(selected, attempt)`, `toolbarItemsHost()`, and vars `dripBadge`, `dripOwner`, `modalUserMoved`.
- `editor.trigger("smm:page-changed", pageSlug)` is fired by `switchToPage()` in `editor-app.js` BEFORE the canvas reloads — listen to that event.
- `removeDripBadge()` already removes the button from the toolbar and nulls `dripBadge`/`dripOwner`; `closeStyleEditor()` sets `modal.hidden = true`.

**Current State:** the 350 ms self-heal `setInterval` block is the LAST statement inside `initFriendlyInspector`. Nothing listens to `smm:page-changed`, so drip/modal/button states survive a page switch (live-verified leak: dripCount 1, modal open, target "Profile title" after switching dashboard→neworder).

**Action — one FIND → REPLACE pair.**

FIND this exact text:

```js
    setInterval(function () {
      var selected = editor.getSelected();
      if (!selected) return;
      var ctx = selectedContext(editor);
      if (!ctx.component) return;
      if (dripOwner !== selected || !dripBadge || !dripBadge.isConnected) {
        syncDripBadge();
        return;
      }
      var items = toolbarItemsHost();
      if (items && items.querySelector(".bld-style-drip") !== dripBadge) {
        ensureDripPlacement(selected, 0);
      }
    }, 350);
```

REPLACE with this exact text:

```js
    setInterval(function () {
      var selected = editor.getSelected();
      if (!selected) return;
      var ctx = selectedContext(editor);
      if (!ctx.component) return;
      if (dripOwner !== selected || !dripBadge || !dripBadge.isConnected) {
        syncDripBadge();
        return;
      }
      var items = toolbarItemsHost();
      if (items && items.querySelector(".bld-style-drip") !== dripBadge) {
        ensureDripPlacement(selected, 0);
      }
    }, 350);

    // Page switches rebuild the canvas without firing component:deselected;
    // clear the drip, the floating editor, and the derived button state.
    editor.on("smm:page-changed", function () {
      removeDripBadge();
      closeStyleEditor();
      updateOpenButtonState();
      updateModalTarget();
      renderInspector(editor, container, options);
    });
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js"` → no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js" -Pattern "smm:page-changed"` → exactly 1 match.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → all JS tests pass.

---

### Step 2 — B-2: Clamp typed numeric values to the slider bounds

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js`

**Context Injection:**
- `applyControl(editor, control, options)` is module-scope; at its top these three lines exist verbatim: `var component = context.component;` / `var action = control.getAttribute("data-fi-action");` / `var val = control.value;`.
- The padding case reads `control.value` again for the linked branch (the line `top = control.value;` appears in BOTH the padding and the margin case — the FIND strings below disambiguate them by their regex lines).
- `container.addEventListener("change", ...)` inside `initFriendlyInspector` currently SKIPS re-render for `range`/`number` controls; `syncPairedControl(control)` is defined in the same closure.
- Slider bounds (from `sideSlider`): padding 0–160, margin −60–160. Paired number-input attributes: font-size 8–200, line-height 0.5–4 step 0.1, border-width 0–60, border-radius 0–500.

**Current State:** typing `999` into the padding "Top" number input applies `padding: 999px` to the canvas; typing `-5` applies negative padding. The slider visually clamps but the style does not.

**Action — six FIND → REPLACE pairs (apply in this order).**

**(2a) Add the shared clamp helper at module scope.**

FIND this exact text:

```js
  // Collapsible style groups: open state survives re-renders and is
  // reset every time the floating editor is opened.
  var OPEN_GROUPS = {};

  function groupIsOpen(key) {
    return OPEN_GROUPS[key] === true;
  }
```

REPLACE with this exact text:

```js
  // Collapsible style groups: open state survives re-renders and is
  // reset every time the floating editor is opened.
  var OPEN_GROUPS = {};

  function groupIsOpen(key) {
    return OPEN_GROUPS[key] === true;
  }

  // Safe numeric bounds for live-typed fields (mirrors the slider ranges).
  var VALUE_LIMITS = {
    "font-size": [8, 200],
    "line-height": [0.5, 4],
    "border-width": [0, 60],
    "border-radius": [0, 500],
    "padding-top": [0, 160],
    "padding-right": [0, 160],
    "padding-bottom": [0, 160],
    "padding-left": [0, 160],
    "margin-top": [-60, 160],
    "margin-right": [-60, 160],
    "margin-bottom": [-60, 160],
    "margin-left": [-60, 160],
  };

  function clampNumericValue(action, value) {
    var limits = VALUE_LIMITS[action];
    if (!limits || value === "" || value === undefined) return value;
    var numeric = Number(value);
    if (isNaN(numeric)) return value;
    return String(Math.min(limits[1], Math.max(limits[0], numeric)));
  }
```

**(2b) Clamp the primary value read in `applyControl`.**

FIND this exact text:

```js
    var component = context.component;
    var action = control.getAttribute("data-fi-action");
    var val = control.value;
```

REPLACE with this exact text:

```js
    var component = context.component;
    var action = control.getAttribute("data-fi-action");
    var val = clampNumericValue(action, control.value);
```

**(2c) Linked padding must use the clamped value.**

FIND this exact text:

```js
        if (linked && /^padding-(top|right|bottom|left)$/.test(action)) {
          top = control.value;
        }
```

REPLACE with this exact text:

```js
        if (linked && /^padding-(top|right|bottom|left)$/.test(action)) {
          top = val;
        }
```

**(2d) Linked margin must use the clamped value.**

FIND this exact text:

```js
        if (linked && /^margin-(top|right|bottom|left)$/.test(action)) {
          top = control.value;
        }
```

REPLACE with this exact text:

```js
        if (linked && /^margin-(top|right|bottom|left)$/.test(action)) {
          top = val;
        }
```

**(2e) Clamp all four padding sides right before `setStyle`.**

FIND this exact text:

```js
        setStyle(
          component,
          "padding",
          fourSideValue(top, right, bottom, left, unit),
        );
```

REPLACE with this exact text:

```js
        top = clampNumericValue("padding-top", top);
        right = clampNumericValue("padding-right", right);
        bottom = clampNumericValue("padding-bottom", bottom);
        left = clampNumericValue("padding-left", left);
        setStyle(
          component,
          "padding",
          fourSideValue(top, right, bottom, left, unit),
        );
```

**(2f) Clamp all four margin sides right before `setStyle`.**

FIND this exact text:

```js
        setStyle(
          component,
          "margin",
          fourSideValue(top, right, bottom, left, unit),
        );
```

REPLACE with this exact text:

```js
        top = clampNumericValue("margin-top", top);
        right = clampNumericValue("margin-right", right);
        bottom = clampNumericValue("margin-bottom", bottom);
        left = clampNumericValue("margin-left", left);
        setStyle(
          component,
          "margin",
          fourSideValue(top, right, bottom, left, unit),
        );
```

**(2g) Normalize the number field on commit (blur / Enter).**

FIND this exact text:

```js
      // Sliders and number fields already applied their value on "input";
      // re-rendering here is redundant and would swallow clicks that happen
      // while the field is blurring (e.g. clicking a group header right
      // after typing a number).
      if (control.type !== "range" && control.type !== "number") {
        renderInspector(editor, container, options);
      }
    });
```

REPLACE with this exact text:

```js
      // Sliders and number fields already applied their value on "input";
      // re-rendering here is redundant and would swallow clicks that happen
      // while the field is blurring (e.g. clicking a group header right
      // after typing a number).
      if (control.type === "number") {
        var typedAction = control.getAttribute("data-fi-action");
        var clamped = clampNumericValue(typedAction, control.value);
        if (clamped !== control.value) {
          control.value = clamped;
          syncPairedControl(control);
        }
      } else if (control.type !== "range") {
        renderInspector(editor, container, options);
      }
    });
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js"` → no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js" -Pattern "clampNumericValue"` → exactly 11 matches (1 function definition + 10 call sites).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → all JS tests pass.
- Manual spot check (optional, dev server on port 8005): type `999` in the padding Top number field, click elsewhere → the field shows `160`, the element's padding is `160px`; type `-5` → the field shows `0`.

---

### Step 3 — B-3: Define `--bld-accent` and fix the `--bld-fg-muted` typo

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css`

**Context Injection:**
- The `:root { … }` variable block starts at line 8; the accents section contains `--bld-amber`, `--bld-amber-d`, `--bld-cyan`, `--bld-blue`.
- `.crumb-button:hover, .crumb-button:focus-visible { color: var(--bld-accent); }` (around line 1883) is the only consumer of `--bld-accent`; it currently renders no color change because the variable does not exist and has no fallback.
- `--bld-fg-muted` is used at line ~1758 (`.builder-error-panel__close`) and line ~1807 (`.fi-note`); the correct defined variable is `--bld-fg-mute`. Both usages include a `#94a3b8` fallback that currently masks the typo.

**Current State:** `--bld-accent` is undefined (dead hover color); `--bld-fg-muted` is a misspelling of `--bld-fg-mute`.

**Action — three FIND → REPLACE pairs.**

**(3a) Define the accent alias in `:root`.**

FIND this exact text:

```css
    --bld-amber: #e8a93b;
    --bld-amber-d: #c8861d;
    --bld-cyan: #5ee7d4;
    --bld-blue: #6ba0ff;
```

REPLACE with this exact text:

```css
    --bld-amber: #e8a93b;
    --bld-amber-d: #c8861d;
    --bld-cyan: #5ee7d4;
    --bld-blue: #6ba0ff;
    --bld-accent: var(--bld-blue);
```

**(3b) Fix the `.fi-note` color.**

FIND this exact text:

```css
.fi-note {
    font-size: 10.5px;
    color: var(--bld-fg-muted, #94a3b8);
```

REPLACE with this exact text:

```css
.fi-note {
    font-size: 10.5px;
    color: var(--bld-fg-mute);
```

**(3c) Fix the `.builder-error-panel__close` color.**

FIND this exact text:

```css
.builder-error-panel__close {
    background: none;
    border: none;
    color: var(--bld-fg-muted, #94a3b8);
```

REPLACE with this exact text:

```css
.builder-error-panel__close {
    background: none;
    border: none;
    color: var(--bld-fg-mute);
```

**Verification:**
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css" -Pattern "--bld-fg-muted"` → 0 matches.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css" -Pattern "--bld-accent"` → exactly 2 matches (1 definition in `:root` + 1 usage in `.crumb-button`).

---

### Step 4 — B-4: Delete the dead legacy CSS blocks

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css`

**Context Injection:**
- Verified in the audit: the classes `.fi-spacing-grid`, `.fi-group-toggle`, `.fi-group-body`, `.fi-group.is-collapsed` appear ONLY in this stylesheet (and its public mirror). The live accordion uses `fi-group__toggle`, `fi-group__body`, `fi-group.is-open` — different class names; deleting the legacy rules cannot affect the running UI.
- `.bld-quick-guide.is-collapsed` rules (around line 2143) belong to the Quick-start guide panel — DO NOT touch them.

**Current State:** leftover rules from the pre-accordion markup occupy the stylesheet and previously caused a layout collision (the `.fi-help` grid-span bug).

**PRE-CHECK (run first; if it returns any match, STOP and report):**
`Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\*.js","c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\temp\admin\appearance\themes-builder.php","c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\tests\theme_builder\*.js" -Pattern "fi-spacing-grid|fi-group-toggle|fi-group-body"` → expected: 0 matches.

**Action — two FIND → REPLACE pairs (delete).**
If the replace tool refuses an empty replacement, replace the block PLUS one adjacent blank line with a single blank line — the goal is that the block text is gone.

**(4a) Remove `.fi-spacing-grid` (the old 2-column grid).**

FIND this exact text:

```css
.fi-spacing-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 6px;
}
```

REPLACE with this exact text:

```css
/* (.fi-spacing-grid removed — superseded by .fi-slider-row) */
```

**(4b) Remove the legacy accordion block.**

FIND this exact text:

```css
/* ─── Accordion Groups ────────────────────────────────────── */
.fi-group-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    padding: 8px 12px;
    background: none;
    border: none;
    color: var(--bld-fg);
    font: 600 12px/1.4 var(--bld-font-sans);
    cursor: pointer;
    min-height: 40px;
    border-radius: 6px;
}

.fi-group-toggle:hover {
    background: color-mix(in srgb, var(--bld-fg) 6%, transparent);
}

.fi-group-toggle:focus-visible {
    outline: 2px solid var(--bld-cyan, #06b6d4);
    outline-offset: 2px;
}

.fi-group-body {
    padding: 4px 0;
}

.fi-group.is-collapsed .fi-group-body {
    display: none;
}
```

REPLACE with this exact text:

```css
/* (legacy .fi-group-toggle / .fi-group-body accordion removed — the live
   accordion uses .fi-group__toggle / .fi-group__body / .fi-group.is-open) */
```

**Verification:**
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css" -Pattern "fi-spacing-grid|fi-group-toggle|fi-group-body"` → 0 matches.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css" -Pattern "bld-quick-guide.is-collapsed"` → still 2 matches (untouched).
- Live check after Step 6 (dev server on port 8005): open the drip modal, expand "Spacing" → sliders and the accordion render exactly as before.

---

### Step 5 — B-5: Make the E2E content-group toggle conditional

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\tests\theme_builder\builder-editor.spec.js`

**Context Injection:**
- Playwright spec, ES module; `page` is the Playwright Page.
- Both occurrences of the toggle click live inside the SAME `test()` function body → the two helper consts MUST have different names (`contentToggle`, `contentToggle2`) or the file will fail to parse (duplicate `const`).
- Reason for the change: `dashboard.profile-title` on the live dataset renders NO Content group (only Spacing/Text/Visibility), so an unconditional click on `[data-fi-group-toggle="content"]` times out. When the group IS present (other datasets/elements), the textarea stays hidden inside the collapsed group unless the toggle is clicked.

**Current State:** both phases click `page.locator('[data-fi-group-toggle="content"]')` unconditionally.

**Action — two FIND → REPLACE pairs.**

**(5a) First phase (initial select).**

FIND this exact text:

```js
    await page.locator(".gjs-toolbar-items .bld-style-drip").click();
    await page.locator('[data-fi-group-toggle="content"]').click();

    const editableNode = page.locator(
```

REPLACE with this exact text:

```js
    await page.locator(".gjs-toolbar-items .bld-style-drip").click();
    const contentToggle = page.locator('[data-fi-group-toggle="content"]');
    if (await contentToggle.count()) {
      await contentToggle.click();
    }

    const editableNode = page.locator(
```

**(5b) Second phase (after reload).**

FIND this exact text:

```js
    await page.locator(".gjs-toolbar-items .bld-style-drip").click();
    await page.locator('[data-fi-group-toggle="content"]').click();
    await expect(editableNode).toHaveValue(`${marker} saved twice`);
```

REPLACE with this exact text:

```js
    await page.locator(".gjs-toolbar-items .bld-style-drip").click();
    const contentToggle2 = page.locator('[data-fi-group-toggle="content"]');
    if (await contentToggle2.count()) {
      await contentToggle2.click();
    }
    await expect(editableNode).toHaveValue(`${marker} saved twice`);
```

**Verification:**
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\tests\theme_builder\builder-editor.spec.js" -Pattern "contentToggle"` → exactly 6 matches (2 const declarations + 2 `count()` calls + 2 `click()` calls).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:e2e` → exit code 0 with "2 skipped" (proves the spec parses; the specs skip because `THEME_BUILDER_STORAGE_STATE` is not set).

---

### Step 6 — Mirror the two changed asset files and run the full verification suite

**Files:** 2 source files → 2 mirror copies (byte-for-byte).

**Context Injection:**
- MIRROR LAW: `public\assets\...` is served by the dev router first and must be byte-identical to `assets\...`.
- Files changed in Steps 1–4: `assets\js\builder\friendly-inspector.js` and `assets\css\admin\builder.css`. (Steps 5 edits a test file — no mirror.)

**Action — copy commands (PowerShell, run one at a time):**

```powershell
Copy-Item -Force "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js" "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\public\assets\js\builder\friendly-inspector.js"
Copy-Item -Force "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\css\admin\builder.css" "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\public\assets\css\admin\builder.css"
```

**Verification A — byte-identity:**

```powershell
$r="c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026"; foreach($f in "js\builder\friendly-inspector.js","css\admin\builder.css"){ $a=(Get-FileHash "$r\assets\$f").Hash; $b=(Get-FileHash "$r\public\assets\$f").Hash; if($a -eq $b){echo "MATCH: $f"}else{echo "DIFF: $f"} }
```

Expected output: `MATCH` for both files.

**Verification B — full suites (run in this order):**

```powershell
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:php
$env:THEME_BUILDER_TEST_DSN="mysql:host=127.0.0.1;dbname=chung_royalpanel;charset=utf8mb4"; $env:THEME_BUILDER_TEST_DB_USER="root"; $env:THEME_BUILDER_TEST_DB_PASS=""; cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:db
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:e2e
```

Expected: all JS tests PASS; all PHP suites PASS (the Twig deprecation notices are pre-existing PHP 8.0 noise); DB tests PASS (4/4 + 3/3); E2E exits 0 with 2 skipped.

---

## 5. Final verification summary (run once after Step 6)

1. `npm run test:builder:js` → all JS tests pass (eslint + node --check ×6 + 8 contract tests).
2. `npm run test:builder:php` → all PHP suites pass.
3. `npm run test:builder:db` (with the DSN env vars from Step 6) → 4/4 + 3/3 pass.
4. `npm run test:builder:e2e` → exit code 0, 2 skipped.
5. Mirror hashes MATCH for `friendly-inspector.js` and `admin/builder.css`.
6. Grep invariants: `--bld-fg-muted` → 0 matches; `fi-spacing-grid|fi-group-toggle|fi-group-body` → 0 matches in builder.css; `bld-quick-guide.is-collapsed` → 2 matches (untouched); `smm:page-changed` in friendly-inspector.js → 1 match; `clampNumericValue` → 11 matches.

---

## 6. Manual browser acceptance checklist (performed by the human after deployment)

Open `http://127.0.0.1:8005/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1` (do NOT use `page=home` — that slug does not exist).

| # | Check | Expected result |
|---|-------|-----------------|
| 1 | Select an element, open the drip modal, then switch the page via the page selector (confirm "Discard & switch") | After the new page loads: the drip is gone from the toolbar, the modal is CLOSED, the "Open style editor" button is disabled, and its target text shows "No element selected" (B-1 fixed) |
| 2 | Open the drip modal → Spacing → type `999` into the Padding "Top" number box, then click elsewhere | The field snaps to `160` and the element's padding becomes `160px` (B-2 fixed) |
| 3 | Type `-5` into the Padding "Top" number box, then click elsewhere | The field snaps to `0` (B-2 fixed) |
| 4 | Switch to Text → type `500` into the Font Size number box, then click elsewhere | The field snaps to `200`; canvas font-size updates live while typing (B-2 fixed) |
| 5 | Hover any breadcrumb button in the canvas footer | The color shifts to the blue accent (B-3 fixed) |
| 6 | Expand Spacing and then Text (accordion) | Only one group stays open; sliders + number pairing still live (U-2/U-3 regression check after legacy-CSS deletion) |
| 7 | Click an element → drip appears left of the move-up arrow → click the toolbar arrow-up | The drip remains visible after the element moves (U-1 regression check) |
| 8 | Drag a custom block with nested children onto the canvas, Save, reload the page | Nested children are still present after reload (C-1 regression check) |

If any check fails, re-run the corresponding Step's Verification commands first; then report the failing check number plus the browser console output (`[builder]` logs) in the bug report.

---

*End of plan. Total: 6 steps, 2 asset files edited (1 JS + 1 CSS) + 1 test file, 2 mirror copies, 4 test suites, 8 manual acceptance checks. Backlog suggestions S-1..S-6 (Section 3) are intentionally NOT executed. Out of scope: performance tuning, new blocks, database schema changes, replacing window.confirm (see S-6).*

---

## 7. Execution addendum (applied 2026-10-05, after live verification)

Step 1's original single-file fix was empirically insufficient: during the page-load window the 350 ms interval re-placed the drip, and GrapesJS kept a DETACHED old component as "selected" after the canvas reload (so button/target derived state never refreshed). Two implementation deltas were applied on top of the plan and re-verified live:

1. `assets\js\builder\editor-app.js` — `finishEditorPageLoad()` now also executes `editor.trigger("smm:page-loaded");` (deterministic post-load signal used by friendly-inspector).
2. `assets\js\builder\friendly-inspector.js` —
   - `suppressDrip` flag: set in the `smm:page-changed` handler (with a 15 s failsafe timeout), cleared in the `smm:page-loaded` handler; guards at the top of `syncDripBadge()` and `ensureDripPlacement()` block any drip placement during the load window.
   - `selectedContext()` returns `{ mode: "none", component: null }` when the selected component's `view.el.isConnected === false` (detached selection after a page switch), so stale UI state can never render.
   - The `smm:page-loaded` handler refreshes button/target/inspector at load end, plus once more at +400 ms (GrapesJS clears the old selection slightly after the load finishes).

Live verification result (Playwright, browser cache disabled): dashboard→neworder with the modal open → drip count 0, modal hidden, "Open style editor" disabled, target "No element selected"; selecting `neworder.category-nav` afterwards → drip re-arms (count 1), button enabled, target "Category buttons". Full JS/PHP/DB suites pass; E2E exits 0 (2 skipped); all three asset mirrors byte-identical.
