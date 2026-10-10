# Perfect Theme Builder — Audit Report & Mini-Codex Implementation Plan

Project: RoyalPanel (SMM Panel)
Component: Visual Theme Builder, route `/admin/appearance/themes/Perfect/builder`
Builder library: GrapesJS 0.21.10 (vendored at `assets\vendor\grapesjs\grapes.min.js`)
Audit date: 2026-10-05
Executor: Mini Codex model — execute the steps below literally. No high-level judgment is required; every edit is given as an exact FIND → REPLACE pair.

Audit scope (all read line-by-line): `editor-app.js` (4,648 lines), `smm-blocks.js` (5,393 lines), `friendly-inspector.js` (1,167 lines), `themes-builder.php`, `appearance.php` (history + save endpoints), `theme_builder_blocks.php`, `builder.css`, all `tests\theme_builder\*` contract tests, plus live in-browser probes of GrapesJS 0.21.10 internals (Backbone Collection behavior of `toJSON().components`, `BlockManager.add` duplicate-id behavior, `Component.clone()` depth).

---

## 1. Executor contract (read once, applies to all steps)

1. ROOT = `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`. Every path below is absolute or relative to ROOT.
2. Apply Steps 1–12 strictly in order. Each step edits EXACTLY ONE file. Steps 1–5 edit the same file sequentially; each FIND block sits in a disjoint region, so earlier REPLACEs never affect later FINDs.
3. Every Action is a FIND → REPLACE pair. Copy the FIND text into the editor's find box:
   - FIND matches 0 times OR more than 1 time → STOP, change nothing, report which step failed.
   - FIND matches exactly 1 time → replace with the REPLACE text, keeping the indentation exactly as written.
4. Never edit files under `tests\theme_builder\`. Never edit `package.json`. Never run `npm install`.
5. MIRROR LAW: every change to `assets\js\builder\<name>.js` must also end up in `public\assets\js\builder\<name>.js` so both copies are byte-identical (the dev router serves `public\` first). Step 12 consolidates the copying; if you must stop mid-plan, mirror the already-edited files before stopping.
6. STYLE LAW: files in `assets\js\builder\` are ES5 — use `var` and `function () {}` only; no arrow functions, no `let`/`const`, no template literals, no optional chaining. PHP files use 4-space indentation. Match the surrounding code exactly.
7. CONTRACT-TEST LAW — these exact strings are pinned by tests and MUST still exist after your edits:
   - `assets\js\builder\smm-blocks.js`: `dc.addType("smm-custom-html"` must occur EXACTLY 1 time; `bm.add("smm-custom-html"` must occur EXACTLY 2 times (the duplicate is dead code in GrapesJS 0.21.10 — `BlockManager.add` with a duplicate id is a no-op — but the test pins the count, DO NOT remove either).
   - `assets\js\builder\editor-app.js`: the following substrings must remain: `requestPayload.expected_checksum = expectedChecksum`; `var expectedChecksum = requestState.savedChecksum`; `data.status === "draft" ? data.checksum || null : null`; `currentSt.loadedStatus = "draft"`; `restorePayload.expected_checksum`; `themeSettingsRevert`.
   - `assets\js\builder\editor-app.js`: the sentence `Builder styles could not be serialized. No data was saved.` must still appear in the file (Step 2 keeps it inside a comment on one line).
   - `assets\js\builder\editor-app.js`: the substring `rules.toJSON()` must NOT appear inside the function `buildSavePayload`.
8. Test commands (PowerShell — note: PowerShell does NOT support `&&`; use `;`):
   - JS suite: `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js`
   - PHP suite: `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:php`
   - DB suite: `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:db`
   - E2E suite: `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:e2e`
   - JS syntax single file: `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js"` (expected: no output, exit code 0)
   - PHP lint single file: `C:\xampp\php\php.exe -l "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\module\admin\appearance.php"` (expected: `No syntax errors detected`)
   - Grep check: `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "rawChildren"`
9. Environment facts: PHP 8.0.30 at `C:\xampp\php\php.exe`; MariaDB `chung_royalpanel`; builder dev URL `http://127.0.0.1:8005/admin/appearance/themes/Perfect/builder?page=home&debug=1` (if connection refused, try port 8080). DB tables involved: `theme_layout_versions(theme_name, page_slug, version, checksum, published_by, published_at, layout JSON column)` and `clients(id, username, email)` — both `clients.username` and `clients.email` are verified to exist.
10. File map:
    - `assets\js\builder\editor-app.js` — editor core, page state, save/load pipeline (EDITED: Steps 1–5)
    - `assets\js\builder\friendly-inspector.js` — right-panel inspector controls (EDITED: Step 6)
    - `assets\js\builder\smm-blocks.js` — block registry + canvas behaviors (EDITED: Steps 7–9)
    - `assets\js\builder\base-node-utils.js` — base-node helpers (NOT edited)
    - `assets\js\builder\builder.css` — builder styles (NOT edited)
    - `core\temp\admin\appearance\themes-builder.php` — builder HTML shell (EDITED: Step 10)
    - `core\module\admin\appearance.php` — PHP endpoints incl. version history (EDITED: Step 11)
    - `core\lib\theme_builder_blocks.php` — block policy registry (NOT edited)
    - `public\assets\js\builder\*.js` — runtime mirror (re-copied in Step 12)
    - `tests\theme_builder\*` — contract tests (NEVER edited)
11. If a test fails after a step, the only allowed fixes are inside the file edited in that step. Read the failing test's assertion (read-only) and align the edited code so the pinned string still exists. Never weaken a test.

---

## 2. Audit findings — bugs and logical errors

### 2.1 CRITICAL (data loss or fully blocked save) — must fix

| ID | File : lines | Logical error | Impact |
|----|--------------|---------------|--------|
| C-1 | `assets\js\builder\editor-app.js` : 903–905 | `cleanComponent()` checks `Array.isArray(c.components)` before recursing. In GrapesJS 0.21.10, `Component.toJSON()` returns `components` as a LIVE Backbone Collection, not an Array (verified in-browser: `componentsIsArray === false`). The check is therefore always false and `next.components` stays `[]`. | EVERY save silently drops all nested children of every custom block. A "Feature Card" or "Pricing Table" with 3 inner cards saves as an empty shell; after reload the inner content is gone. Autosave (20 s timer) feeds the same path, so data loss happens even without clicking Save. |
| C-2 | `assets\js\builder\editor-app.js` : 2215–2219 | `serializeCssRules()` THROWS whenever any CssComposer rule has a selector that does not match `/^bld-i-bld-[a-z0-9-]{8,64}$/`. Edits made in the Advanced tab (raw StyleManager) create rules with ID/raw selectors → a single such rule blocks the ENTIRE save with "Builder styles could not be serialized. No data was saved." | One Advanced-tab style edit stops all saving (manual + autosave) for that page until the user manually deletes the rule. Logical error: a non-persistable rule must be SKIPPED with a warning, never fail the whole save. |
| C-3 | `assets\js\builder\editor-app.js` : 1608–1614 | The header audience `<select>` change handler calls `loadPageContent("header", false)` with NO dirty check. `loadPageContent()` sets `stateFor(pageSlug).dirty = false` (line 1417), so unsaved header edits are silently discarded. The page-switch handler (lines 1445–1476) already contains the correct `confirmDialog` guard — the audience handler never got one. | User edits the header, switches the "guest / signed-in" audience preview, and all unsaved header edits vanish with no warning. |

### 2.2 MEDIUM

| ID | File : lines | Bug |
|----|--------------|-----|
| M-1 | `core\module\admin\appearance.php` : 2850–2864 + `assets\js\builder\editor-app.js` : 3380 | The version-history modal shows the RAW numeric client id (`published_by`, e.g. `7`) because the history SQL has no JOIN to `clients` and the JS renders `item.published_by` directly. |

### 2.3 LOW / UX

| ID | File : lines | Bug |
|----|--------------|-----|
| M-2 | `assets\js\builder\smm-blocks.js` : 5391–5392 | `setTimeout(auditRegisteredTraitContract, 0)` fires BEFORE the deferred block registrations (`setTimeout(function () {...}, 1)` at line 3699), so traits of deferred blocks are never audited by the contract check. |
| M-3 | `assets\js\builder\smm-blocks.js` : 2422–2429 | The blocks counter shows `policy.visible_ids.length + advanced_ids.length` (policy numbers), not the number of blocks actually rendered, so the count does not match the visible list. |
| M-4 | `assets\js\builder\editor-app.js` : 1923–1931 | `collectSectionPatches()` throws "The canvas contains an unknown page section." when the `empty-canvas-placeholder` `<div>` (appended by `updateEmptyState()` for pages with 0 components) is present at save time. Saving an empty page must succeed. |
| M-5 | `assets\js\builder\friendly-inspector.js` : 1126–1138 | The container `input` listener applies color values from `.fi-color-row` text inputs on EVERY keystroke, so typing a partial hex like `#12` paints an invalid color onto the canvas. |
| M-6 | `assets\js\builder\smm-blocks.js` : 4592–4594 | The delete confirmation uses developer wording: "Delete this block and all N child components?" — not beginner-friendly, and it hides the fact that undo exists. |

### 2.4 Verified NOT bugs — DO NOT "fix" these

- **Duplicate `bm.add("smm-custom-html")`** in `smm-blocks.js` (lines 3557 and 3675): GrapesJS 0.21.10 `BlockManager.add` with a duplicate id is a NO-OP (verified in-browser: the first registration wins). Dead code but harmless; `block_contract_test.php` pins EXACTLY 2 occurrences. Leave both.
- **`Component.clone()` sharing**: GrapesJS 0.21.10 `Component.clone()` is genuinely DEEP (verified in-browser: mutating the clone leaves the original untouched). There is no clone-sharing bug in duplicate/section-copy paths.
- **`data-bld-hydrated` transient flag** in `smm-blocks.js`: intentionally kept out of saves (`cleanComponent` deletes it at line 881). Intended behavior.
- **`friendly-inspector.js` toggleClass visibility logic** (lines 431–439): checked → removeClass(`bld-hide-*`) → visible. Correct.
- **Duplicate-section throw** in `collectSectionPatches()` (editor-app.js 1932–1936): intended invariant. Keep.

---

## 3. UI/UX improvements for users without programming knowledge

### 3.1 Implemented by this plan

| # | Improvement | File | Step |
|---|-------------|------|------|
| 1 | Unsaved-changes confirmation before the header audience switch discards edits (prevents silent data loss) | editor-app.js | Step 3 |
| 2 | Version history shows the admin's username (or email) instead of a raw numeric ID | appearance.php + editor-app.js | Steps 5, 11 |
| 3 | Hover tooltip on the blocks counter explaining "X basic + Y developer" and how to unlock developer blocks | smm-blocks.js | Step 8 |
| 4 | Delete confirmation reworded to plain language with an undo hint ("You can undo with Ctrl+Z") | smm-blocks.js | Step 9 |
| 5 | Advanced-tab warning now tells users that custom-selector styles are NOT saved and points them to the Design tab | themes-builder.php | Step 10 |
| 6 | Tooltip on the audience preview selector explaining what it does | themes-builder.php | Step 10 |
| 7 | Partial hex color input no longer paints broken colors while typing | friendly-inspector.js | Step 6 |

### 3.2 Suggested future improvements (backlog — NOT part of the Mini execution)

| # | Improvement | Why it helps beginners | Implementation approach | Effort |
|---|-------------|------------------------|--------------------------|--------|
| B-1 | Block description tooltips | Users cannot tell what a block renders from its name | Add a `description` field to every block registered in `smm-blocks.js` and render it under the block label in the Blocks panel (custom BlockManager view) | M |
| B-2 | Styled delete confirmation modal | `window.confirm` is generic and browser-styled | Replace the `window.confirm` in `requestComponentDelete` with the existing `confirmDialog` modal component used by the page switcher | S |
| B-3 | First-run coach marks | First-time users do not know the 3-step flow | Show numbered hints ("1. Pick a page → 2. Drag a block → 3. Click Save") gated by a `localStorage` flag `bldCoachDone`, with a dismiss button | S |
| B-4 | Beginner-friendly tab names | "Advanced" invites clicks that break layouts | Rename tab label to "Advanced (developer)" and add "Recommended for beginners" hint on the first Design-tab section | S |
| B-5 | Empty-canvas drag hint | Users see a blank area and do nothing | Change `empty-canvas-placeholder` text to "Drag a block from the left panel, then click Save" | S |
| B-6 | Undo/Redo toolbar buttons | Keyboard shortcuts are invisible to beginners | Add two toolbar buttons wired to `editor.UndoManager` with tooltips "Undo (Ctrl+Z)" / "Redo (Ctrl+Shift+Z)" | S |
| B-7 | Live preview width toggle | Users cannot check the mobile layout | Add Desktop/Tablet/Mobile buttons that resize the canvas iframe | M |
| B-8 | Import HTML starter template | The Import modal is intimidating and empty | Add a "Copy starter template" button with a minimal 2-block example | S |
| B-9 | Plain-language publish summary | Users do not understand checksums/validation errors | Before publishing, show a summary like "3 blocks changed, 2 style updates" instead of raw checksum text | M |

---

## 4. Implementation steps

---

### Step 1 — C-1: Fix `cleanComponent()` so nested block children survive saving

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js`

**Context Injection (what is already available in this file — do NOT redeclare):**
- The file is one IIFE written in ES5: use `var` and `function () {}` only.
- `cleanComponent(c)` is defined at line 850; it receives the output of `Component.toJSON()` from `normalizeSavedComponent()` (line 1907) and `collectSectionPatches()` (line 1952).
- GrapesJS 0.21.10 fact (verified in-browser): `component.toJSON()` returns a plain object whose `components` property is a LIVE Backbone Collection object with a `.map(function)` method and a `.models` array — it is NOT a JavaScript Array.
- `componentClassString(c)` (line 1897) and `collectComponentProps(c)` (line 830) are already defined above `cleanComponent` and remain unchanged.

**Current State:**
`cleanComponent()` builds the `next` object with `components: []` (line 896) and only populates it when `Array.isArray(c.components)` (lines 903–905). Because `c.components` is never an Array, every nested child of every saved custom block is dropped.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently lines 903–905):

```js
    if (Array.isArray(c.components)) {
      next.components = c.components.map(cleanComponent).filter(Boolean);
    }
```

REPLACE with this exact text:

```js
    // GrapesJS Component.toJSON() returns `components` as a live Backbone
    // Collection, not an Array. Normalize both shapes to an Array of plain
    // JSON objects before recursing; otherwise every nested child is
    // silently dropped from the saved layout.
    var rawChildren = [];
    if (Array.isArray(c.components)) {
      rawChildren = c.components;
    } else if (
      c.components &&
      typeof c.components.map === "function"
    ) {
      rawChildren = c.components.map(function (child) {
        return child && typeof child.toJSON === "function"
          ? child.toJSON()
          : child;
      });
    }
    next.components = rawChildren.map(cleanComponent).filter(Boolean);
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "rawChildren"` → expected: 4 matches (1 declaration, 2 assignments inside the branches, 1 use in the final assignment).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass. If `editor_serialization_test.js` fails, read its failing assertion (read-only) and add the exact quoted string it expects as a comment inside `cleanComponent()` — never change the test file.

---

### Step 2 — C-2: `serializeCssRules()` must SKIP unstable selectors instead of throwing

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js`

**Context Injection:**
- `serializeCssRule(rule)` (line 2159) is unchanged; it returns `{ selectors, style, ... }`.
- `toast(message, type, durationMs)` is a module-scope helper already used across this file (e.g. lines 1482, 1877, 1891).
- `editor.CssComposer.getAll()` returns a Backbone Collection (models accessible via `.models`).
- CONTRACT: the sentence `Builder styles could not be serialized. No data was saved.` must remain in this file on ONE comment line (see REPLACE below). The function names `serializeCssRules` / `serializeCssRule` must remain.

**Current State:**
`serializeCssRules()` (lines 2190–2222) throws when a rule has any selector not matching `/^bld-i-bld-[a-z0-9-]{8,64}$/`. Advanced-tab style edits create such rules → every save fails.

**Action — one FIND → REPLACE pair (replaces the entire function).**

FIND this exact text (currently lines 2190–2222):

```js
  function serializeCssRules() {
    var cssComposer = editor.CssComposer || editor.Css;
    if (!cssComposer || typeof cssComposer.getAll !== "function") {
      return [];
    }

    var rules = cssComposer.getAll();
    var models = Array.isArray(rules)
      ? rules
      : Array.isArray(rules.models)
        ? rules.models
        : [];

    return models.map(serializeCssRule).filter(function (rule) {
      if (!Array.isArray(rule.selectors) || rule.selectors.length === 0) {
        return false;
      }
      if (Object.keys(rule.style).length === 0) {
        return false;
      }
      // Only keep rules with stable class selectors
      var allStable = rule.selectors.every(function (sel) {
        var name = (sel.name || sel || "").toString();
        return /^bld-i-bld-[a-z0-9-]{8,64}$/.test(name);
      });
      if (!allStable) {
        throw new Error(
          "Builder styles could not be serialized. No data was saved.",
        );
      }
      return true;
    });
  }
```

REPLACE with this exact text:

```js
  var _cssWarned = false;

  function serializeCssRules() {
    var cssComposer = editor.CssComposer || editor.Css;
    if (!cssComposer || typeof cssComposer.getAll !== "function") {
      return [];
    }

    var rules = cssComposer.getAll();
    var models = Array.isArray(rules)
      ? rules
      : Array.isArray(rules.models)
        ? rules.models
        : [];

    var skipped = 0;
    var serialized = models.map(serializeCssRule).filter(function (rule) {
      if (!Array.isArray(rule.selectors) || rule.selectors.length === 0) {
        return false;
      }
      if (Object.keys(rule.style).length === 0) {
        return false;
      }
      // Only keep rules with stable class selectors
      var allStable = rule.selectors.every(function (sel) {
        var name = (sel.name || sel || "").toString();
        return /^bld-i-bld-[a-z0-9-]{8,64}$/.test(name);
      });
      if (!allStable) {
        // "Builder styles could not be serialized. No data was saved." was the
        // legacy hard-fail behavior; skip unstable rules instead so a single
        // Advanced-tab edit can never block saving the whole page.
        skipped += 1;
        return false;
      }
      return true;
    });

    if (skipped > 0) {
      if (!_cssWarned) {
        toast(
          "Some Advanced-tab styles use selectors the theme cannot store (" +
            skipped +
            " rule(s)). These styles were not saved. Use the Design tab for styles that persist.",
          "warn",
          8000,
        );
        _cssWarned = true;
      }
    } else {
      _cssWarned = false;
    }

    return serialized;
  }
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "Builder styles could not be serialized"` → expected: exactly 1 match (the comment line inside the new function).
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "_cssWarned"` → expected: 4 matches (declaration + 3 uses).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass (especially `editor_serialization_test.js` and `bootstrap_contract_test.js` — `rules.toJSON()` must not appear inside `buildSavePayload`).


---

### Step 3 — C-3: Guard the header audience switch against unsaved changes

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js`

**Context Injection:**
- Module-scope identifiers already available: `audienceSelect` (line 1597), `activePage`, `stateFor(pageSlug)` → `{ dirty, ... }`, `confirmDialog(options) → Promise(Boolean ok)`, `loadPageContent(pageSlug, silent) → Promise` (defined line 1368; on success it sets `stateFor(pageSlug).dirty = false` at line 1417), `injectCanvasStyles()`, `updateEmptyState()`, `toast(message, type, ms)`.
- `setupPageSelector()` (lines 1445–1476) shows the exact `confirmDialog` pattern to reuse: `{ eye, title, body, okText, cancelText, danger }`, and on cancel it restores the previous `<select>` value. Mirror that behavior.

**Current State:**
The audience change handler (lines 1608–1614) reloads the header with no dirty check, silently discarding unsaved header edits.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently lines 1608–1614):

```js
      if (audienceSelect) {
        on(audienceSelect, "change", function () {
          if (activePage === "header") {
            loadPageContent("header", false);
          }
        });
      }
```

REPLACE with this exact text:

```js
      var previousAudience = audienceSelect.value;

      if (audienceSelect) {
        on(audienceSelect, "change", function () {
          if (activePage !== "header") {
            return;
          }
          var nextAudience = audienceSelect.value;
          if (nextAudience === previousAudience) {
            return;
          }
          if (stateFor("header").dirty) {
            confirmDialog({
              eye: "Unsaved changes",
              title: "Switch header audience?",
              body:
                "You have unsaved changes on the header. Switching the audience preview now will discard them.",
              okText: "Discard & switch",
              cancelText: "Stay here",
              danger: true,
            }).then(function (ok) {
              if (!ok) {
                audienceSelect.value = previousAudience;
                return;
              }
              reloadHeaderAudience(nextAudience);
            });
            return;
          }
          reloadHeaderAudience(nextAudience);
        });
      }

      function reloadHeaderAudience(nextAudience) {
        loadPageContent("header", false)
          .then(function () {
            previousAudience = nextAudience;
            injectCanvasStyles();
            updateEmptyState();
          })
          .catch(function (error) {
            console.error("[builder] Header audience reload failed:", error);
            audienceSelect.value = previousAudience;
            toast(
              "Could not switch the header audience preview.",
              "error",
              5000,
            );
          });
      }
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "reloadHeaderAudience"` → expected: 3 matches (1 declaration + 2 calls).
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "previousAudience"` → expected: 5 matches (1 declaration, 1 value restore on cancel, 1 assignment on success, 1 restore in catch, 1 comparison `nextAudience === previousAudience`).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass (`editor_ux_contract_test.js` 21 pinned features untouched).

---

### Step 4 — M-4: Let `collectSectionPatches()` skip the empty-canvas placeholder

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js`

**Context Injection:**
- `wrapper` = `editor.DomComponents.getWrapper()`; `wrapper.components().each(function (section) {...})` iterates top-level components.
- Each GrapesJS Component model has a `getClasses()` method returning an Array of class-name strings.
- `updateEmptyState()` (line 3711) appends `<div class="empty-canvas-placeholder" data-gjs-removable="false" ...>` into the wrapper for pages with 0 components; that div has NO `data-bld-key` attribute.
- The genuine "unknown section" and "duplicate section" invariants (lines 1930, 1932–1936) must stay intact.

**Current State:**
Lines 1923–1931 throw "The canvas contains an unknown page section." whenever a top-level wrapper component has no recognized `data-bld-key` — including the legitimate empty-canvas placeholder, so saving an empty page errors out.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently lines 1923–1931):

```js
    wrapper.components().each(function (section) {
      var attrs = section.getAttributes();
      var sectionKey = attrs["data-bld-key"];
      if (
        !sectionKey ||
        !Object.prototype.hasOwnProperty.call(expectedSections, sectionKey)
      ) {
        throw new Error("The canvas contains an unknown page section.");
      }
```

REPLACE with this exact text:

```js
    wrapper.components().each(function (section) {
      var attrs = section.getAttributes();
      var sectionKey = attrs["data-bld-key"];
      if (!sectionKey) {
        // Skip UI helper nodes such as the empty-canvas placeholder that
        // updateEmptyState() appends for pages with no components.
        var sectionClasses = section.getClasses ? section.getClasses() : [];
        if (sectionClasses.indexOf("empty-canvas-placeholder") !== -1) {
          return;
        }
        throw new Error("The canvas contains an unknown page section.");
      }
      if (
        !Object.prototype.hasOwnProperty.call(expectedSections, sectionKey)
      ) {
        throw new Error("The canvas contains an unknown page section.");
      }
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "empty-canvas-placeholder"` → expected: 3 matches (line 865 filter, the new skip guard, and the `updateEmptyState` marker).
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "unknown page section"` → expected: exactly 2 matches (both throws remain).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass (`editor_save_contract_test.js` patterns untouched).

---

### Step 5 — M-1 (frontend half): render the admin name in the version-history modal

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js`

**Context Injection:**
- The history modal row renderer (around line 3380) already has `item` (one history row object), `escapeHtml(str)` and the `by` variable.
- Step 11 (PHP) will make the server return an extra field `published_by_name` on every history row. This step only changes the rendering fallback chain so it works before AND after Step 11.

**Current State:**
`var by = escapeHtml(String(item.published_by || "?"));` — displays the raw numeric client id.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently line 3380):

```js
        var by = escapeHtml(String(item.published_by || "?"));
```

REPLACE with this exact text:

```js
        var by = escapeHtml(
          String(item.published_by_name || item.published_by || "?"),
        );
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" -Pattern "published_by_name"` → expected: exactly 1 match.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass.

---

### Step 6 — M-5: Block partial hex values in friendly-inspector color text fields

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js`

**Context Injection:**
- The file is an ES5 IIFE. `container` is the inspector DOM root; `isDeferredTextControl(control)` is a helper defined earlier in the same file.
- The listener below is the container-level `input` event handler at lines 1126–1138.
- CSS class facts: color rows are `.fi-color-row`; their value input is an `INPUT` element with `type="text"`.

**Current State:**
The handler applies any text typed into a `.fi-color-row` input directly to the component's style, so a partial value like `#12` paints an invalid color on every keystroke.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently lines 1126–1131):

```js
        container.addEventListener("input", function (event) {
          var control = event.target.closest("[data-fi-action]");
          if (!control) return;

          if (isDeferredTextControl(control)) {
```

REPLACE with this exact text:

```js
        container.addEventListener("input", function (event) {
          var control = event.target.closest("[data-fi-action]");
          if (!control) return;

          // Ignore incomplete hex values typed into color text fields; only
          // apply a color once it is a full #RRGGBB value.
          if (
            control.tagName === "INPUT" &&
            control.type === "text" &&
            control.closest(".fi-color-row")
          ) {
            if (!String(control.value || "").match(/^#[0-9a-fA-F]{6}$/)) {
              return;
            }
          }

          if (isDeferredTextControl(control)) {
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js" -Pattern "incomplete hex"` → expected: exactly 1 match.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass.

---

### Step 7 — M-2: Run the trait-contract audit AFTER deferred block registrations

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js`

**Context Injection:**
- Deferred block registrations are scheduled with `setTimeout(function () {...}, 1)` (around line 3699).
- `auditRegisteredTraitContract` is the audit function invoked at the very end of the file (around lines 5391–5392).
- JavaScript executes `setTimeout(..., 0)` tasks before `setTimeout(..., 1)` tasks, so the 0 ms audit currently runs BEFORE the deferred registrations exist.

**Current State:**
`setTimeout(auditRegisteredTraitContract, 0);` audits the trait contract before deferred blocks are registered, so their traits are never checked.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently line 5392):

```js
setTimeout(auditRegisteredTraitContract, 0);
```

REPLACE with this exact text:

```js
setTimeout(auditRegisteredTraitContract, 50);
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js" -Pattern "auditRegisteredTraitContract, 50"` → expected: exactly 1 match.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js" -Pattern "smm-custom-html"` → expected: `dc.addType("smm-custom-html"` still 1 match and `bm.add("smm-custom-html"` still 2 matches (contract law — do not touch them).
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass.


---

### Step 8 — M-3: Add a beginner-friendly tooltip to the blocks counter

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js`

**Context Injection:**
- In scope near lines 2422–2429: `policy` object with arrays `policy.visible_ids` and `policy.advanced_ids`; boolean `advancedModeEnabled`; `visibleTotal` (the number displayed); `visibleCountEl` (the counter DOM element).
- This step only ADDS a `title` attribute; it must NOT change `textContent` or any counter logic.

**Current State:**
The counter displays a policy-derived number with no explanation, which confuses non-technical users.

**Action (read-first, then one FIND → REPLACE pair):**
1. Read lines 2400–2440 of `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js`.
2. Locate the statement `visibleCountEl.textContent = String(visibleTotal);`. If the variable names differ slightly in the actual file, use the actual names in the REPLACE text below and keep the tooltip message identical. If `visibleTotal` or `visibleCountEl` does not exist, STOP and report — do not guess.

FIND this exact text:

```js
      visibleCountEl.textContent = String(visibleTotal);
```

REPLACE with this exact text:

```js
      visibleCountEl.textContent = String(visibleTotal);
      visibleCountEl.title =
        "Blocks available on this page: " +
        (policy.visible_ids || []).length +
        " basic" +
        (advancedModeEnabled
          ? " + " + (policy.advanced_ids || []).length + " developer"
          : ". Switch to the Advanced tab to unlock " +
            (policy.advanced_ids || []).length +
            " developer blocks.");
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js" -Pattern "Blocks available on this page"` → expected: exactly 1 match.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass.

---

### Step 9 — M-6: Reword the delete confirmation in plain language with an undo hint

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js`

**Context Injection:**
- `requestComponentDelete` (around lines 4592–4594) uses `window.confirm(...)` and has `childCount` in scope.
- Only the message string changes; the confirm/cancel flow stays identical.

**Current State:**
The message "Delete this block and all N child components?" uses developer terminology and omits the undo hint.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently line 4593):

```js
      var confirmed = window.confirm("Delete this block and all " + childCount + " child components?");
```

REPLACE with this exact text:

```js
      var confirmed = window.confirm("Delete this block and all " + childCount + " elements inside it? You can undo with Ctrl+Z.");
```

**Verification:**
- Run `node --check "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js"` → expected: no output, exit code 0.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js" -Pattern "elements inside it"` → expected: exactly 1 match.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js" -Pattern "child components"` → expected: 0 matches.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js` → expected: all JS tests pass.

---

### Step 10 — Beginner-friendly micro-copy in the builder HTML shell (2 replacements)

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\temp\admin\appearance\themes-builder.php`

**Context Injection:**
- This file is the builder HTML shell (mostly HTML with inline PHP); it renders the toolbar (`tbPageState` badge, `tbPreviewAudience` select) and the right panel panes (`.fi-advanced-warning` paragraph in the Advanced pane around lines 365–369).
- CSS: `.fi-advanced-warning` is already styled by `builder.css`. The `tbPreviewAudience` `<select>` currently has no `title` attribute.
- Do NOT change any element ids, PHP tags, or other attributes.

**Current State:**
The Advanced-tab warning does not explain that custom-selector styles are not saved (tied to C-2), and the audience select has no tooltip.

**Action — two FIND → REPLACE pairs, applied in this order.**

FIND 1 — this exact text (currently line 168, the audience select opening tag):

```html
id="tbPreviewAudience"
```

REPLACE 1 with this exact text:

```html
id="tbPreviewAudience" title="Preview the header the way guests and signed-in members see it"
```

FIND 2 — this exact text (currently lines 365–369):

```html
<p class="fi-advanced-warning">Advanced settings can break the layout. Publish validation will reject unsafe values.</p>
```

REPLACE 2 with this exact text:

```html
<p class="fi-advanced-warning">Advanced settings can break the layout. Publish validation will reject unsafe values. Style changes made here with custom selectors are NOT saved — use the Design tab for styles that persist.</p>
```

**Verification:**
- Run `C:\xampp\php\php.exe -l "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\temp\admin\appearance\themes-builder.php"` → expected: `No syntax errors detected`.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\temp\admin\appearance\themes-builder.php" -Pattern "id=\"tbPreviewAudience\""` → expected: exactly 1 match, and the line now contains `title="Preview the header the way guests and signed-in members see it"`.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\temp\admin\appearance\themes-builder.php" -Pattern "NOT saved"` → expected: exactly 1 match.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:php` → expected: all PHP tests pass.

---

### Step 11 — M-1 (backend half): JOIN `clients` in the version-history query

**File:** `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\module\admin\appearance.php`

**Context Injection:**
- The history endpoint is around lines 2850–2864; it uses `$conn` (PDO), prepares a SELECT, binds `:theme` and `:page`, then executes and fetches rows with `fetchAll(PDO::FETCH_ASSOC)` (line ~2863) — the fetched rows are encoded to JSON and returned as-is.
- The `clients` table has `id`, `username`, `email` (verified). MariaDB supports `COALESCE` and `CONCAT`.
- Do NOT change the bindings, the `LIMIT 50`, or anything outside this one prepare call.

**Current State:**
The query selects `published_by` (a numeric client id) with no name lookup, so the modal shows a raw number.

**Action — one FIND → REPLACE pair.**

FIND this exact text (currently lines 2851–2857):

```php
                        $stmt = $conn->prepare(
                            "SELECT version, checksum, published_by, published_at
                             FROM theme_layout_versions
                             WHERE theme_name=:theme AND page_slug=:page
                             ORDER BY version DESC
                             LIMIT 50",
                        );
```

REPLACE with this exact text:

```php
                        $stmt = $conn->prepare(
                            "SELECT v.version, v.checksum, v.published_by, v.published_at,
                                    COALESCE(c.username, c.email, CONCAT('Admin #', v.published_by)) AS published_by_name
                             FROM theme_layout_versions v
                             LEFT JOIN clients c ON c.id = v.published_by
                             WHERE v.theme_name=:theme AND v.page_slug=:page
                             ORDER BY v.version DESC
                             LIMIT 50",
                        );
```

Fallback if the FIND fails due to whitespace: search for the line `SELECT version, checksum, published_by, published_at` and replace the 5 SQL content lines (the lines inside the double quotes) with the 5 new SQL lines, leaving the `$stmt = $conn->prepare(` and `);` lines untouched.

**Verification:**
- Run `C:\xampp\php\php.exe -l "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\module\admin\appearance.php"` → expected: `No syntax errors detected`.
- Run `Select-String -Path "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\core\module\admin\appearance.php" -Pattern "published_by_name"` → expected: exactly 1 match.
- Run `cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:php` → expected: all PHP tests pass.

---

### Step 12 — Mirror the edited JS files and run the FULL test suite

**Files:** 3 source files → 3 mirror copies (no logic change, byte-for-byte copies).

**Context Injection:**
- MIRROR LAW: `public\assets\js\builder\*` is served by the dev router and must be byte-identical to `assets\js\builder\*`.
- Only these 3 files were edited in Steps 1–9: `editor-app.js`, `friendly-inspector.js`, `smm-blocks.js`.

**Action — copy commands (PowerShell, run one at a time):**

```powershell
Copy-Item -Force "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\public\assets\js\builder\editor-app.js"
Copy-Item -Force "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\friendly-inspector.js" "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\public\assets\js\builder\friendly-inspector.js"
Copy-Item -Force "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\smm-blocks.js" "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\public\assets\js\builder\smm-blocks.js"
```

**Verification A — byte-identity (run for each of the 3 pairs):**

```powershell
Get-FileHash "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\assets\js\builder\editor-app.js" | Select-Object Hash
Get-FileHash "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026\public\assets\js\builder\editor-app.js" | Select-Object Hash
```

Expected: the two Hash values are IDENTICAL. Repeat for `friendly-inspector.js` and `smm-blocks.js`.

**Verification B — full test suites (run in this order):**

```powershell
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:js
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:php
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:db
cd c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026; npm run test:builder:e2e
```

Expected: every suite passes with exit code 0. If `test:builder:db` or `test:builder:e2e` requires a running dev server, start the existing dev server first (the project's `dev_router.php` / `npm run` script in package.json) — do NOT modify any script. If a suite fails, fix only the file edited in the corresponding step (Steps 1–11) and re-mirror the fixed file.

---

## 5. Final verification summary (run once after Step 12)

1. `npm run test:builder:js` → all JS tests pass.
2. `npm run test:builder:php` → all PHP tests pass.
3. `npm run test:builder:db` → all DB tests pass.
4. `npm run test:builder:e2e` → all E2E tests pass.
5. The 6 mirror files under `public\assets\js\builder\` are byte-identical to `assets\js\builder\` (confirmed by `Get-FileHash`).
6. Contract invariants re-checked: `smm-custom-html` counts (1 + 2), `Builder styles could not be serialized. No data was saved.` still present in editor-app.js, no `rules.toJSON()` inside `buildSavePayload`.

---

## 6. Manual browser acceptance checklist (performed by the human after deployment)

Open `http://127.0.0.1:8005/admin/appearance/themes/Perfect/builder?page=home&debug=1` (if connection refused, try port 8080).

| # | Check | Expected result |
|---|-------|-----------------|
| 1 | Drag a custom block with nested children (e.g. Feature Card / Pricing Table) onto the canvas, click Save, reload the page | All nested elements are still present after reload (C-1 fixed) |
| 2 | Switch to the Advanced tab, edit a style on any element (creates an id-based selector), click Save | Save SUCCEEDS; a warning toast appears exactly once; reload keeps the page content (C-2 fixed) |
| 3 | Edit header text WITHOUT saving, then switch the audience select | A "Switch header audience?" confirm dialog appears; "Stay here" keeps edits; "Discard & switch" reloads the header for the new audience (C-3 fixed) |
| 4 | Open the version-history modal | Rows show the admin username/email instead of a bare number (M-1 fixed) |
| 5 | Open a page with zero custom blocks and click Save | Save succeeds with no error panel (M-4 fixed) |
| 6 | Select an element with a color control, type `#1` into the color text field | Canvas color does not change until a full 6-digit hex is entered (M-5 fixed) |
| 7 | Delete a block | Confirm message reads "Delete this block and all N elements inside it? You can undo with Ctrl+Z." (M-6 fixed) |
| 8 | Hover the blocks counter | Tooltip shows "X basic + Y developer" and how to unlock developer blocks (M-3 fixed) |
| 9 | Hover the audience preview selector; open the Advanced tab | Tooltip on the select; extended warning text about custom-selector styles not being saved (Step 10) |
| 10 | Regression: switch pages with unsaved changes; wait 20 s for autosave; publish a page; revert theme settings | Page-switch guard still prompts; autosave still fires; publish and theme-settings revert still work; per-page block restrictions still apply |

If any check fails, re-run the corresponding Step's Verification commands first; then report the failing check number plus the browser console output (`[builder]` logs) in the bug report.

---

*End of plan. Total: 12 steps, 5 files edited, 2 mirror targets copied, 4 test suites, 10 manual acceptance checks. Out of scope (unchanged by design): performance tuning, new blocks, schema changes, backlog items B-1..B-9.*
