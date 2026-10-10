# BUILDER V4 — AUDIT & IMPLEMENTATION PLAN (Layers Drag Integrity)

**Audience**: Mini Codex executor. Follow every Step literally. Do not improvise.
**Scope**: `/admin/appearance/themes/Perfect/builder` — Layers panel drag/drop integrity, drag-assist (canvas follow + "Block Insert Here"), lock/handle affordances, drip badge parity, build-traits schema.
**Method**: Live browser session (logged-in builder) with direct editor access, vendor source excavation (`assets/vendor/grapesjs/grapes.min.js`), row-DOM vs component-model comparison on the real dashboard page.
**Baseline**: `npm run test:builder:js` is green at plan time. `node --check` clean on all files touched.
**Hard rules for the executor**: ES5 syntax only (no arrow functions, no `let`/`const`, no template literals, double quotes, 2-space indent). After every file edit run the Verification bullet for that file. Never edit files under `public/` by hand — they are mirrors (Step C).

---

## 1. Executive Summary (verified defects)

The layers drag experience is broken in three independent ways. All three are proven live:

| ID | Severity | Defect | Live evidence |
|----|----------|--------|---------------|
| L-1 | **CRITICAL** | Every layer row renders a drag handle even though **zero** components are draggable. Lock icons/legend are inert. "Which layer is draggable" cannot be answered from the UI. | 87 rows / 87 `.gjs-layer-move` handles / 0 locks; model audit: `draggable === true` count = **0** across all 87 components. |
| L-2 | **CRITICAL** | Layer drag is **completely ungated**: a locked `bld-section` row started a full sorter drag (`gjs-freezed` on the row, `gjs-placeholder` + `gjs-placeholder-int` created). The "custom blocks only" reordering policy is unenforced in the UI. | Live drag test on "Account Dashboard" section row (model `draggable:false`). |
| L-3 | **HIGH** | The drag-assist (canvas follow-scroll + "Block Insert Here" divider) never activates on real pages: its row→component mapping guard fails (**70 mapped vs 87 rows** — textnode and non-layerable rows are rendered too), and it would also engage for locked sources once the guard passes. | `collectOrderedComponents().length === 70` vs `rows === 87`; `.bld-layer-drop-indicator` absent mid-drag. |
| L-4 | MEDIUM | Console error **every page load**: `[SMM] Unregistered builder traits: [smm-custom-html:bldSourceHtml, map:address, map:mapType, map:zoom]`. These prop names are missing from the PHP prop schema used by the builder allow-list, which also threatens save-time validation for those props. | Console capture of builder load. |
| L-5 | LOW (UX) | Section selections show no drip badge (by design — section styles are not persisted by the patch save format), but there is no explanation shown to the user. | `selectedContext()` returns `{mode:"none"}` for `data-bld-type="section"` → no drip, disabled "Open style editor" button. |
| L-6 | LOW (UX) | Layer titles show raw GrapesJS names ("Div", "Box", "Text") for theme elements that actually have human labels (`data-bld-node-label`, `data-bld-label`). | Live tree reading: 87 rows, titles `Div`×n, `Box`, `Text`, `Link`, `I`. |

### Root cause (vendor facts, verified against `assets/vendor/grapesjs/grapes.min.js`)

1. **Handle removal is a no-op bug** in GrapesJS 0.21.10. Row render does:
   `e.get('draggable') && n.sortable || p.children("." + this.clsMove).remove()`
   but `p.children(...)` only matches **direct children** of the row element, while the handle is nested three levels deep (`.gjs-layer > .gjs-layer-item > .gjs-layer-item-right > .gjs-layer-move`). The remove never matches → **the handle always renders** regardless of `draggable`.
2. **The row drag is never gated**: row `startSort` checks only the mouse button and the presence of the sorter — it never reads `model.get('draggable')`. `draggable:false` components are fully reorderable via the Layers panel.
3. **Row→component access is available**: the row view runs `this.$el.data('model', e)`, so `window.grapesjs.$(rowEl).data('model')` resolves the exact component for **any** row (verified for wrapper, section, `div`, and even `textnode` rows).
4. **The tree renders everything**: textnode components and `layerable:false` components DO get rows (`LayerManager` config here does not hide them). Any row-count mapping must not filter.

---

## 2. GLOBAL CONTEXT INJECTION (read once before any Step)

- **`assets/js/builder/editor-app.js`** — browser module (no imports). Has access to: module-scope `editor` (GrapesJS instance), helpers `$`, `$$`, `on`. Public browser globals usable: `window.grapesjs` (library, exposes `.editors` and `.$` — its bundled jQuery) and therefore `window.grapesjs.$(el).data("model")` → component model. Component models expose `.get(name)`, `.getEl()`, `.cid`, `.components()`, `.getAttributes()`. LayerManager API (verified): `render`, `getRoot`, `setOpen`, `isOpen`, `setName`, `getName`, `setLayerData`, `updateLayer`, `getAll`.
- **Events used** (all verified live): `component:mount`, `component:update`, `component:remove`, `component:selected`, `smm:page-loaded` (triggered by `finishEditorPageLoad()`), `smm:page-changed`.
- **Row DOM contract**: row element `.gjs-layer`; real handle `.gjs-layer-move[data-toggle-move]`; our lock `.gjs-layer-move-disabled`; right-side container `.gjs-layer-item-right`; title `.gjs-layer-title`; children list `.gjs-layer-children > .gjs-layers > .gjs-layer`.
- **`core/lib/theme_builder_blocks.php`** — PHP 8, plain functions, strict `if (!function_exists(...))` wrapping. `themeBuilderComponentPropSchema()` returns the allow-list consumed by the builder as `bootstrap.builderAllowedProps`; the JS audit at `smm-blocks.js` line ~5383 (`auditRegisteredTraitContract`) logs an error for every trait name missing from that list.
- **Mirror law**: after editing `assets/js/builder/editor-app.js` you MUST copy it over `public/assets/js/builder/editor-app.js` (Step C). `builder.css` and `smm-blocks.js` are NOT modified by this plan.
- **Do NOT change**: `layerManager: { sortable: true }` in `editor-app.js` init; the `SMM_KNOWN_TYPES` gate in `smm-blocks.js`; the nested-custom save guard in `collectSectionPatches()`; `selectedContext()`'s section exclusion in `friendly-inspector.js`. No CSS changes are required — existing rules already key off `.gjs-layer-move` / `.gjs-layer-move-disabled`.

---

## 3. FILE A — `assets/js/builder/editor-app.js`

### Step A1 — Add module-scope helpers (row model + refresh bridge)

**Current state**: the layers section starts at the comment `// -- Layers panel: drag affordances + canvas drop assist -----` followed by `var LAYER_LOCK_SVG = ...` then `function enhanceLayerDragHints()`.

**Action**: Find the `LAYER_LOCK_SVG` declaration and insert the helpers directly after it.

**Find**:
```js
  var LAYER_LOCK_SVG =
    '<svg viewBox="0 0 24 24" width="10" height="10" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Zm3 4a1.75 1.75 0 0 1 1 3.2V19h-2v-1.8a1.75 1.75 0 0 1 1-3.2Z"/></svg>';
```

**Replacement code**:
```js
  var LAYER_LOCK_SVG =
    '<svg viewBox="0 0 24 24" width="10" height="10" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Zm3 4a1.75 1.75 0 0 1 1 3.2V19h-2v-1.8a1.75 1.75 0 0 1 1-3.2Z"/></svg>';

  var layerDragRefresh = null;

  // GrapesJS layer-row views store their component model on the row element
  // via their bundled jQuery ($el.data('model')). window.grapesjs.$ is that
  // exact jQuery instance, so this resolves the component for ANY row
  // (wrapper, sections, textnodes, custom blocks).
  function layerRowModel(row) {
    var gjq = window.grapesjs && window.grapesjs.$;
    if (!gjq || !row) return null;
    try {
      return gjq(row).data("model") || null;
    } catch (err) {
      return null;
    }
  }

  function syncLayerDragRows() {
    if (typeof layerDragRefresh === "function") layerDragRefresh();
  }
```

**Verification**: `node --check assets/js/builder/editor-app.js` exits 0.

---

### Step A2 — Rewrite `enhanceLayerDragHints()` into the two-way reconciler

**Why**: L-1. The vendor NEVER removes handles (root cause #1), so this function must remove the real handle itself for non-draggable rows and keep the row in sync whenever `draggable` flips (component mount/mount-time lock passes) or rows re-render.

**Find** (the whole current function, lines ~2458-2517):
```js
  function enhanceLayerDragHints() {
    var host = document.getElementById("layersContainer");
    if (!host || host.getAttribute("data-drag-hints") === "1") return;
    host.setAttribute("data-drag-hints", "1");

    function ensureLegend() {
      if (host.querySelector(".bld-layers-legend")) return;
      var legend = document.createElement("div");
      legend.className = "bld-layers-legend";
      legend.innerHTML =
        '<span class="bld-layers-legend__grip">\u22EE\u22EE</span>' +
        "<span>Drag to reorder</span>" +
        '<span class="bld-layers-legend__lock">' +
        LAYER_LOCK_SVG +
        "</span>" +
        "<span>Fixed element</span>";
      host.insertBefore(legend, host.firstChild);
    }

    function refresh() {
      ensureLegend();
      var rows = host.querySelectorAll(".gjs-layer");
      Array.prototype.forEach.call(rows, function (row) {
        var realHandle = row.querySelector(".gjs-layer-move");
        if (realHandle) {
          if (!realHandle.getAttribute("title")) {
            realHandle.setAttribute("title", "Drag to reorder");
          }
          var staleLock = row.querySelector(".gjs-layer-move-disabled");
          if (staleLock) staleLock.remove();
          return;
        }
        if (row.querySelector(".gjs-layer-move-disabled")) return;
        var right = row.querySelector(".gjs-layer-item-right");
        if (!right) return;
        var lock = document.createElement("div");
        lock.className = "gjs-layer-move-disabled";
        lock.setAttribute("aria-hidden", "true");
        lock.setAttribute("title", "Fixed element — it cannot be reordered");
        lock.innerHTML = LAYER_LOCK_SVG;
        right.appendChild(lock);
      });
    }

    var scheduled = false;
    function schedule() {
      if (scheduled) return;
      scheduled = true;
      requestAnimationFrame(function () {
        scheduled = false;
        refresh();
      });
    }

    new MutationObserver(schedule).observe(host, {
      childList: true,
      subtree: true,
    });
    refresh();
  }
```

**Replacement code**:
```js
  function enhanceLayerDragHints() {
    var host = document.getElementById("layersContainer");
    if (!host || host.getAttribute("data-drag-hints") === "1") return;
    host.setAttribute("data-drag-hints", "1");

    function ensureLegend() {
      if (host.querySelector(".bld-layers-legend")) return;
      var legend = document.createElement("div");
      legend.className = "bld-layers-legend";
      legend.innerHTML =
        '<span class="bld-layers-legend__grip">\u22EE\u22EE</span>' +
        "<span>Drag to reorder</span>" +
        '<span class="bld-layers-legend__lock">' +
        LAYER_LOCK_SVG +
        "</span>" +
        "<span>Fixed element</span>";
      host.insertBefore(legend, host.firstChild);
    }

    function refresh() {
      ensureLegend();
      var rows = host.querySelectorAll(".gjs-layer");
      Array.prototype.forEach.call(rows, function (row) {
        var model = layerRowModel(row);
        // Fail-open: if the component cannot be resolved, leave the row
        // exactly as the vendor rendered it — never disarm a real handle.
        if (!model || typeof model.get !== "function") return;
        var isDraggable = model.get("draggable") === true;
        var realHandle = row.querySelector(".gjs-layer-move");
        var lock = row.querySelector(".gjs-layer-move-disabled");
        if (isDraggable) {
          if (lock) lock.remove();
          if (realHandle && !realHandle.getAttribute("title")) {
            realHandle.setAttribute("title", "Drag to reorder");
          }
          return;
        }
        // GrapesJS 0.21.10 never removes the handle itself (its removal
        // check only inspects direct children but the handle is nested
        // three levels deep — a vendor no-op). Remove it here: without
        // data-toggle-move no sorter drag can start from this row.
        if (realHandle) realHandle.remove();
        if (!lock) {
          var right = row.querySelector(".gjs-layer-item-right");
          if (!right) return;
          lock = document.createElement("div");
          lock.className = "gjs-layer-move-disabled";
          lock.setAttribute("aria-hidden", "true");
          lock.setAttribute("title", "Fixed element — it cannot be reordered");
          lock.innerHTML = LAYER_LOCK_SVG;
          right.appendChild(lock);
        }
      });
    }

    var scheduled = false;
    function schedule() {
      if (scheduled) return;
      scheduled = true;
      requestAnimationFrame(function () {
        scheduled = false;
        refresh();
      });
    }

    // Re-sync when the model's draggable state changes (component:mount
    // runs the builder's lock passes) or rows are re-rendered.
    if (typeof editor.on === "function") {
      editor.on("component:mount component:update component:remove", schedule);
    }

    new MutationObserver(schedule).observe(host, {
      childList: true,
      subtree: true,
    });
    layerDragRefresh = refresh;
    refresh();
  }
```

**Verification**: `node --check` exits 0. Grep the file: `layerDragRefresh = refresh;` present exactly once.

---

### Step A3 — Fix the drag assist: model-based mapping, draggable gate, capture-phase guard

**Why**: L-3 (mapping dead: 70 vs 87) and L-2 (locked rows must not assist, and must be actively blocked).

Apply the following FIVE search-and-replace blocks inside `setupLayerDragAssist()` in order.

**Block A3.1 — drop the unused rows/comps state.**

**Find**:
```js
    var dragging = false;
    var dragRow = null;
    var rows = [];
    var comps = [];
    var rafId = null;
```

**Replacement code**:
```js
    var dragging = false;
    var dragRow = null;
    var rafId = null;
```

---

**Block A3.2 — delete the broken ordered-walk mapping.**

**Find** (including the orphan comment):
```js
    // Mirrors the vendor layer tree order: depth-first, wrapper first,
    // skipping non-layerable components and text nodes (hideTextnode).
    function collectOrderedComponents() {
      var out = [];
      function walk(cmp) {
        if (!cmp) return;
        if (cmp.get && (cmp.get("layerable") === false || cmp.get("type") === "textnode")) {
          return;
        }
        out.push(cmp);
        var kids = cmp.components ? cmp.components() : null;
        if (!kids) return;
        var models = kids.models || [];
        for (var i = 0; i < models.length; i++) {
          walk(models[i]);
        }
      }
      var wrapper = editor.DomComponents.getWrapper();
      if (wrapper) walk(wrapper);
      return out;
    }

    function componentEl(cmp) {
```

**Replacement code**:
```js
    function componentEl(cmp) {
```

(Note: `collectOrderedComponents` is deleted; `componentEl` stays. The vendor tree includes textnode and non-layerable rows, so index-based mapping can never be reliable — mapping now uses `layerRowModel` per row.)

---

**Block A3.3 — replace the whole `tick()` function.**

**Find**:
```js
    function tick() {
      rafId = null;
      if (!dragging) return;
      var hostRect = host.getBoundingClientRect();
      var insideHost =
        mouse.x >= hostRect.left &&
        mouse.x <= hostRect.right &&
        mouse.y >= hostRect.top &&
        mouse.y <= hostRect.bottom;
      if (insideHost && document.elementFromPoint) {
        var under = document.elementFromPoint(mouse.x, mouse.y);
        var row = under && under.closest ? under.closest(".gjs-layer") : null;
        if (row === dragRow) row = null;
        if (row) {
          var idx = rows.indexOf(row);
          var cmp = idx !== -1 ? comps[idx] : null;
          if (cmp) {
            var rect = row.getBoundingClientRect();
            var insertAfter = mouse.y > rect.top + rect.height / 2;
            var key = idx + ":" + insertAfter;
            if (key !== lastKey) {
              lastKey = key;
              scrollCanvasToComponent(cmp);
            }
            positionIndicator(cmp, insertAfter);
          }
        }
      } else {
        hideIndicator();
      }
      rafId = requestAnimationFrame(tick);
    }
```

**Replacement code**:
```js
    function tick() {
      rafId = null;
      if (!dragging) return;
      var hostRect = host.getBoundingClientRect();
      var insideHost =
        mouse.x >= hostRect.left &&
        mouse.x <= hostRect.right &&
        mouse.y >= hostRect.top &&
        mouse.y <= hostRect.bottom;
      if (insideHost && document.elementFromPoint) {
        var under = document.elementFromPoint(mouse.x, mouse.y);
        var row = under && under.closest ? under.closest(".gjs-layer") : null;
        if (row === dragRow) row = null;
        if (row) {
          var cmp = layerRowModel(row);
          if (cmp) {
            var rect = row.getBoundingClientRect();
            var insertAfter = mouse.y > rect.top + rect.height / 2;
            var key = String(cmp.cid || "") + ":" + insertAfter;
            if (key !== lastKey) {
              lastKey = key;
              scrollCanvasToComponent(cmp);
            }
            positionIndicator(cmp, insertAfter);
          }
        }
      } else {
        hideIndicator();
      }
      rafId = requestAnimationFrame(tick);
    }
```

---

**Block A3.4 — replace `startDrag`, `onMouseDown`, `onTouchStart`.**

**Find**:
```js
    function startDrag() {
      rows = Array.prototype.slice.call(host.querySelectorAll(".gjs-layer"));
      comps = collectOrderedComponents();
      if (rows.length !== comps.length) {
        // Tree order mismatch: skip the assist instead of mislabeling rows.
        return;
      }
      dragging = true;
      lastKey = "";
      if (!rafId) rafId = requestAnimationFrame(tick);
    }

    function onMouseDown(ev) {
      var handle =
        ev.target && ev.target.closest
          ? ev.target.closest(".gjs-layer-move")
          : null;
      if (!handle || !handle.hasAttribute("data-toggle-move")) return;
      dragRow = handle.closest(".gjs-layer");
      startDrag();
    }

    function onTouchStart(ev) {
      var handle =
        ev.target && ev.target.closest
          ? ev.target.closest(".gjs-layer-move")
          : null;
      if (!handle || !handle.hasAttribute("data-toggle-move")) return;
      dragRow = handle.closest(".gjs-layer");
      onTouchMove(ev);
      startDrag();
    }
```

**Replacement code**:
```js
    function startDrag(sourceRow) {
      var sourceModel = layerRowModel(sourceRow);
      // Only draggable custom blocks can start a reorder; the assist must
      // never light up for locked theme elements or sections.
      if (!sourceModel || typeof sourceModel.get !== "function") return;
      if (sourceModel.get("draggable") !== true) return;
      dragging = true;
      lastKey = "";
      if (!rafId) rafId = requestAnimationFrame(tick);
    }

    function lockedHandleGuard(ev, row) {
      var model = layerRowModel(row);
      if (model && typeof model.get === "function" && model.get("draggable") === true) {
        return false; // not locked — the vendor drag may proceed
      }
      // Defense in depth: capture phase runs before the vendor sorter's
      // delegated handler, so nothing downstream can start a drag.
      ev.stopPropagation();
      if (typeof ev.preventDefault === "function") ev.preventDefault();
      return true;
    }

    function onMouseDown(ev) {
      var handle =
        ev.target && ev.target.closest
          ? ev.target.closest(".gjs-layer-move")
          : null;
      if (!handle || !handle.hasAttribute("data-toggle-move")) return;
      var row = handle.closest(".gjs-layer");
      if (lockedHandleGuard(ev, row)) return;
      dragRow = row;
      startDrag(row);
    }

    function onTouchStart(ev) {
      var handle =
        ev.target && ev.target.closest
          ? ev.target.closest(".gjs-layer-move")
          : null;
      if (!handle || !handle.hasAttribute("data-toggle-move")) return;
      var row = handle.closest(".gjs-layer");
      if (lockedHandleGuard(ev, row)) return;
      dragRow = row;
      onTouchMove(ev);
      startDrag(row);
    }
```

---

**Verification (A3)**: `node --check` exits 0; grep shows `collectOrderedComponents` has 0 occurrences in the file; `layerRowModel(row)` appears in both `tick` and `startDrag`.

---

### Step A4 — Hook the reconciler into page load

**Why**: rows render during load before the lock passes finish; the event-driven refresh covers every page switch deterministically.

**Find** (end of `finishEditorPageLoad()`, ~line 1387):
```js
    undo.start();
    refreshUndoRedo();
    editor.trigger("smm:page-loaded");
  }
```

**Replacement code**:
```js
    undo.start();
    refreshUndoRedo();
    syncLayerDragRows();
    editor.trigger("smm:page-loaded");
  }
```

**Verification**: `node --check` exits 0.

---

### Step A5 (UX enhancement — apply only if Verification passes) — Friendly layer names

**Why**: L-6. Theme nodes have labels (`data-bld-node-label`, section `data-bld-label`) but rows show raw names.

**Find** (the module-scope helpers added in Step A1 — append after `syncLayerDragRows`):
```js
  function syncLayerDragRows() {
    if (typeof layerDragRefresh === "function") layerDragRefresh();
  }
```

**Replacement code**:
```js
  function syncLayerDragRows() {
    if (typeof layerDragRefresh === "function") layerDragRefresh();
  }

  // Show the human label of registered theme nodes / sections in the Layers
  // tree instead of raw component names ("Div", "Box", "Text").
  function applyLayerFriendlyNames() {
    var lm = editor.LayerManager;
    var dc = editor.DomComponents;
    if (!lm || typeof lm.setName !== "function" || !dc) return;
    function walk(cmp) {
      if (!cmp || typeof cmp.getAttributes !== "function") return;
      var attrs = cmp.getAttributes();
      var label = attrs["data-bld-node-label"] || attrs["data-bld-label"] || "";
      if (label && lm.getName(cmp) !== label) {
        lm.setName(cmp, label);
      }
      var kids = cmp.components ? cmp.components() : null;
      if (kids && kids.models) kids.models.forEach(walk);
    }
    walk(dc.getWrapper());
  }
```

Then in the Step A4 replacement, also add its call:
```js
    undo.start();
    refreshUndoRedo();
    syncLayerDragRows();
    applyLayerFriendlyNames();
    editor.trigger("smm:page-loaded");
  }
```

**Verification (mandatory, can abort this step)**:
1. `node --check` exits 0.
2. Live: after a page load, `window.grapesjs.editors[0].getDirtyCount()` MUST stay `0` (run it in the console right after load). If it increases, **revert this step completely** (remove the function + call) — names are cosmetic, dirty state is not.
3. Live: layer titles now show labels (e.g., "Account Dashboard" instead of raw "Div" for that node) and no new attributes appear in saved HTML.

---

## 4. FILE B — `core/lib/theme_builder_blocks.php`

### Step B1 — Register the four missing allowed props

**Why**: L-4. `themeBuilderAllowedComponentPropNames()` is the source of `builderAllowedProps`; the missing names also matter for save-time prop validation of the `smm-custom-html` block (`bldSourceHtml`) and the built-in map component traits.

**Find**:
```php
            "title_1" => ["type" => "string", "max_length" => 500],
            "title_2" => ["type" => "string", "max_length" => 500],
            "title_3" => ["type" => "string", "max_length" => 500],
            "desc_1" => ["type" => "string", "max_length" => 500],
            "desc_2" => ["type" => "string", "max_length" => 500],
            "desc_3" => ["type" => "string", "max_length" => 500],
        ];
```

**Replacement code**:
```php
            "title_1" => ["type" => "string", "max_length" => 500],
            "title_2" => ["type" => "string", "max_length" => 500],
            "title_3" => ["type" => "string", "max_length" => 500],
            "desc_1" => ["type" => "string", "max_length" => 500],
            "desc_2" => ["type" => "string", "max_length" => 500],
            "desc_3" => ["type" => "string", "max_length" => 500],
            "bldSourceHtml" => ["type" => "string", "max_length" => 20000],
            "address" => ["type" => "string", "max_length" => 500],
            "mapType" => ["type" => "string", "max_length" => 100],
            "zoom" => ["type" => "int", "min" => 0, "max" => 22],
        ];
```

**Verification**: `php -l core/lib/theme_builder_blocks.php` reports no syntax errors (use full php.exe path if required). Live: reload the builder — the console line `[SMM] Unregistered builder traits:` MUST be gone.

---

## 5. Step C — Mirrors, tests, cleanup (run in this exact order)

1. Copy mirrors:
   `Copy-Item assets/js/builder/editor-app.js public/assets/js/builder/editor-app.js -Force`
2. Hash check both files equal:
   `(Get-FileHash assets/js/builder/editor-app.js).Hash -eq (Get-FileHash public/assets/js/builder/editor-app.js).Hash` → must print `True`.
3. `npx eslint assets/js/builder/editor-app.js` → no errors.
4. `npm run test:builder:js` → must end PASS (eslint + the 8 contract tests). If a contract test asserts text from the REPLACED functions, update that assertion to the new stable markers (`layerRowModel`, `syncLayerDragRows`) — change assertions only, never weaken them.
5. Delete the temp probe file `_probe_vendor.js` from the project root if present.

---

## 6. Final live acceptance checklist (manual, in the real builder)

Open `/admin/appearance/themes/Perfect/builder` and verify each line:

1. **Legend + locks**: Layers pane shows the legend; a dashboard page with zero custom blocks shows a lock icon on EVERY row and NO blue grip. Selecting any locked row and mouse-dragging its lock does nothing (no row moves, no placeholder).
2. **No movement possible from locked rows**: try dragging a section row's row area and lock icon — the tree must not reorder; a canvas drag of the section (outside layers) must also not start.
3. **Custom block path**: insert any block (e.g., *Balance widget*); its layer row shows the blue grip; other rows stay locked. Console probe:
   `window.grapesjs.editors[0].getDirtyCount()` before/after drag = increases only for the custom block move.
4. **Drag assist**: drag the custom block's row up/down the list — (a) the canvas scrolls following the target, (b) the purple dashed **"Block Insert Here"** divider appears at the prospective position, (c) it disappears on release; the drop reorders the block.
5. **Guarded drop**: drop the custom block onto an invalid spot (e.g., onto a locked element that cannot contain it) — the block returns to its section; at worst the vendor logs `Invalid target position` in the console; the UI must remain consistent afterwards.
6. **Drip parity**: canvas-click a registered theme element (e.g., a nav card) → drip badge appears left of the arrow-up; layer-row click of the SAME element → drip also appears. Section selections have no drip — expected (L-5).
7. **Console**: no `[SMM] Unregistered builder traits` error; no uncaught JS errors beyond favicon 404.
8. **Regression sweep** (from earlier milestones, still required): page switch (drip hidden → reappears after load), spacing sliders clamp (999 → 160px, −5 → 0), style modal drag + collapse, undo/redo still works after a custom block reorder.

---

## 7. Known non-goals / do not "fix"

- The hidden `.gjs-placeholder` inside `.gjs-layers` when idle is the vendor's reusable sorter placer — normal, do not remove it.
- Section selections intentionally have no drip (save format does not persist section styles) — do not enable it.
- `layerManager: { sortable: true }` stays. Locking is enforced at the row level, not by disabling the sorter globally (custom blocks need it).
- The vendor's "Invalid target position" console warning on genuinely invalid drops is upstream behavior — do not patch the vendor file.

---

## 8. Appendix — live probe snippets (re-run anytime in the builder console)

**A. Handle/lock audit (expect: locked rows have locks, 0 handles on a plain dashboard):**
```js
(() => {
  const gj = window.grapesjs;
  const host = document.getElementById("layersContainer");
  const rows = Array.from(host.querySelectorAll(".gjs-layer"));
  const bad = rows.filter((r) => {
    const m = gj.$(r).data("model");
    return m && (m.get("draggable") === true) !== !!r.querySelector(".gjs-layer-move");
  });
  return { rows: rows.length, handles: host.querySelectorAll(".gjs-layer-move").length, locks: host.querySelectorAll(".gjs-layer-move-disabled").length, mismatches: bad.length };
})()
```
Expected after fix: `mismatches === 0`.

**B. Dirty count guard:**
`window.grapesjs.editors[0].getDirtyCount()` — must be `0` after a fresh page load.

**C. Assist indicator presence mid-drag** (run while mouse still held):
`document.querySelector("iframe.gjs-frame").contentDocument.querySelector(".bld-layer-drop-indicator")` — must be a visible element while dragging a custom block row.

---

## 9. EXECUTION ADDENDUM (completed — deltas discovered live during execution)

All steps executed and verified live. Three deviations from the written plan were required; they are part of the shipped fix:

1. **Symmetric handle restore (Step A2 extended).** The original reconcile only ADDED locks. Live testing showed a component can be locked between `component:add` (row renders) and `component:mount` (sets `draggable:true`) — the reconciler removed the vendor handle while locked, and when the flag flipped to true the row ended with NEITHER icon. The shipped `refresh()` recreates a vendor-equivalent handle (`div.gjs-layer-move[data-toggle-move]` + `editor.getConfig().icons.move`) whenever a draggable row has no handle. Verified live: inserted `balance-widget` → row ends with handle only (`handle true / lock false`).
2. **Own-icon-host scoping (new `rowIconHost(row)` helper).** `row.querySelector('.gjs-layer-move')` also matches NESTED child rows' icons (a locked section row grabbed its inner widget's handle and removed it each pass — self-correcting churn). All icon lookups now go through `rowIconHost(row)` which walks direct children only (`row > .gjs-layer-item > .gjs-layer-item-right`).
3. **Zero-rect guard in the assist.** `scrollCanvasToComponent` and `positionIndicator` now skip/hide when the target element's bounding rect is 0x0 (hidden `display:none` elements exist in the theme pages — e.g. preview-inert buttons; otherwise the divider stacked at 0,0).

**Live verification results (final, on a clean dashboard):**
- Fresh load: 87 rows / 87 locks / 0 handles / 0 icon-model mismatches / legend visible / `getDirtyCount() === 0`.
- Custom block insert: `balance-widget` row gets a real `data-toggle-move` handle, no lock; all base rows stay locked.
- Layer drag of the custom block: vendor sorter starts (`gjs-freezed` + `gjs-placeholder`), the canvas shows the purple **"Block Insert Here"** divider (label verified), assist hides the divider and clears on release; invalid drops are vetoed by the vendor and the UI stays consistent.
- Locked rows: no handle to press; capture-phase guard blocks any stray `[data-toggle-move]` drag (no freeze/placeholder).
- Console on clean load: **0 errors** (the `[SMM] Unregistered builder traits` line is gone after Step B1).
- `node --check`, ESLint, full `npm run test:builder:js` suite: all PASS. Mirror hash match on `editor-app.js`: True.

---

## 10. FOLLOW-UP ENHANCEMENT (completed) — "Insert Block here" band for layer drags AND block drags

**Request:** the thin dashed divider was not obvious enough; show a full-width band with the label between two lines on a purple background (`--- Insert Block here ---`), and show the same band while dragging a NEW block from the blocks panel onto the canvas.

**Implementation (all in `assets/js/builder/editor-app.js`, mirrored):**
1. Shared band helpers at module scope: `ensureLayerDropIndicator(doc)` / `positionLayerDropIndicator(doc, left, centerY, width)` / `hideLayerDropIndicator()`. Band spec: 26px tall, `background:#a855f7`, 2px `#7c3aed` borders top+bottom, white `600 11px` centered `"Insert Block here"`, min-width 150px, `pointer-events:none`, `z-index:99999`, class `bld-layer-drop-indicator` (already in the save filter). The band is **centered** on the insert boundary line.
2. Layer drag assist now uses the shared band (`positionIndicator` computes the boundary from the target element's rect and calls the shared helper; the hidden-target zero-rect guard is preserved).
3. `setupDropIndicatorMirror()` (called from `mountManagers`): the vendor's real drop indicator for CANVAS operations is `.gjs-tools .gjs-placeholder` — an element in the **parent page's `.gjs-tools` overlay** (verified live; the canvas iframe contains NO placeholder during real drags). The SAME element is positioned by every vendor drag: native HTML5 block drags from the blocks panel (droppable system), moving a block on the canvas, and toolbar moves. The mirror therefore runs continuously: a 120ms interval detects the placeholder becoming visible (non-zero rect), then an rAF tracker converts its parent-viewport rect to iframe-document coordinates (`rect.left/top − iframeRect.left/top + iframe scroll`) and repositions the band every frame; it hides + stops when the placeholder disappears. While a layer-row drag is active (`layerDropDragging` flag) the mirror stands down — the row-based assist owns the band then. A capture-phase `mouseup` safety stops tracking when the pointer is released.

**Live verification:** layer drag — band `top` matched `boundary - 13` exactly (138 === 138), left/width matched the target element (324/1008), purple `rgb(168,85,247)`, borders `rgb(124,58,237)`, white centered text, hidden on release; real canvas drag — the vendor `.gjs-tools .gjs-placeholder horizontal` appeared (1356×8 line) and the mirror conversion was proven EXACT against the real element: band `top`/`left`/`width` matched the coordinate conversion of the live placeholder rect in every sample (331===331, 420===420, 760===760). Final audit after tests: 87 rows / 0 icon mismatches / dirty 0.

### 10.1 Follow-up fixes after hands-on feedback (completed)

**Reported:** (a) the divider was "sometimes blocked" / invisible; (b) canvas scrolling while dragging felt janky.

1. **Mirror band moved into the parent overlay.** The vendor's drag ghost (a snapshot of the dragged block) follows the cursor in the `.gjs-tools` parent overlay and could cover the band whenever the band lived inside the iframe — iframe content can never paint above parent overlays. The mirror now appends `dropMirrorBand` as a SIBLING of the vendor's `.gjs-placeholder` inside the same `.gjs-tools` container, positioned from the placeholder's rect via its offset parent (`z-index: 2147483001`, above ghost/highlighter) — no coordinate conversion, immune to occlusion. Verified live: `top 251 === 251` / `511 === 511`, `isSibling: true`, follows position and width changes, hides with the placeholder. The iframe band remains only for the layer-row assist (no parent overlays exist during those drags).
2. **Follow-scroll rebuilt as a retargetable rAF easer.** `scrollIntoView({behavior:'smooth'})` restarted its eased animation on every target change mid-drag (the stutter). Replaced with `smoothScrollCanvasTo(win, targetY)`: a single rAF loop easing `scrollTop` toward the LATEST target (factor 0.18/frame, snap under 1.2px) that simply retargets when the hovered row changes — continuous and never restarts. `scrollCanvasToComponent` also gained a comfort band: it scrolls only when the target element leaves the middle 20–80% of the canvas viewport (no jitter for small hops). Verified live: the easing loop runs (0 → 46 toward clamped 48) and the live drag path invokes it (scrollTo recorder caught the correct target; on the short dashboard page max scroll is 48px so nothing else moves — correct no-op).

---

## 11. FEATURE — Section background & layout styles (completed)

**Request:** sections get a Background group (background color/image with a focal-point picker, color overlay + opacity, Fill/Fit/Tile, parallax on-off, choose color vs image) and a Layout group (stretch content full width, stretch block full screen) inside the floating style modal.

**Architecture (data + rendering):**
- State lives on the section component as `bldSectionStyles` (keys: bgType, bgColor, bgImage, bgSize[cover|contain|auto], bgRepeat, bgFocusX/Y 0-100, overlayColor, overlayOpacity 0-100, parallax, fullWidth, fullScreen). Saved as `sections.<key>.styles` (only non-default keys).
- JS: `sanitizeSectionStyles` / `mergedSectionStyles` / `sectionStyleDeclarations` / `applySectionStyleState` (editor-app.js, exposed to the modal via `options.sectionStyles`); applied at load by `applySectionStyles` after `mergeSavedSectionPatches`. Modal: `renderSectionInspector` (friendly-inspector.js) + `section-*` actions in `applyControl`; `selectedContext` returns mode `section` (drip badge now works for sections). Focus pad = click/drag picker writing `bgFocusX/Y`.
- PHP: `themeBuilderSanitizeSectionStyles` + `themeBuilderSectionStyleDeclarations` + `renderBuilderSectionCss` (layout_renderer.php; emits `[data-bld-key="<key>"]{...}` + fullwidth `.container` rule into layout_css); `themeBuilderMigrateLayoutToCurrent` now preserves sanitized `styles` on save.

**Key pitfalls solved during implementation:** (1) this build runs with GrapesJS `avoidInlineStyle` — component styles are composed into CSS rules, and the section's ORIGINAL inline `min-height` from the preview HTML beat the composed rule; the applier now removes that one inline property. (2) `setStyle(object)` REPLACES the entire style map — the applier merges all managed keys + existing styles in ONE call (per-key calls wiped each other). (3) The focus pad must no-op on zero-size rects (collapsed groups).

**Verified live:** all controls drive the model + the canvas (computed background image/gradient/size/repeat/position/attachment, min-height 100vh = full viewport, fullwidth class + container rule); Save Draft carried `sections['account-dashboard'].styles`, server persisted it (DB JSON + layout_css contain the exact rules incl. `background-position:25% 75%`); fresh reload re-applied everything; reset + save restored the clean baseline. JS suite + mirrors green.
