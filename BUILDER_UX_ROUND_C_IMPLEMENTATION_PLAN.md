# Round C Implementation Plan - Theme Builder UI & UX (Visual & Functional Friendliness)

Prerequisite: Round A (`BUILDER_UX_ROUND_A_IMPLEMENTATION_PLAN.md`), Round B (`BUILDER_UX_ROUND_B_IMPLEMENTATION_PLAN.md`), and Round 3 Visual Foundation (`BUILDER_UIUX_ROUND3_VISUAL_FUNCTIONAL.md`) are present in the repository.
Project root: `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`
Run all commands in PowerShell from the project root. PHP runtime: `C:\xampp\php\php.exe` (PHP 8.0.30).

---

## 0. Strict Execution Rules for the Model

1. Match edits on the **TargetContent** text, never on line numbers. Line numbers are advisory hints.
2. JavaScript files in `assets/js/builder/*.js`: ES5 syntax only (`var`, `function`, no ES6 arrow functions, no `let`/`const`, no template literals). Use double quotes and 2-space indentation.
3. PHP files: `declare(strict_types=1);` in new scripts, double quotes, 4-space indentation. No PHP 8.1+ features.
4. **Asset Mirror Law**: Edit only files in `assets/...`. At the end (Step 8), mirror edited assets to `public/assets/...` and verify with `Get-FileHash`. Do NOT manually edit `public/`.
5. Invariant UI IDs: Never delete or rename existing element IDs (e.g. `tbStatus`, `tbPageState`, `tbPublish`, `tbPublishCount`, `bldInsertDestination`, `bldClearInsertDestination`).
6. Run the **Verification** check at the end of each step. Do not proceed to the next step if verification fails.

---

## Round C Scope & Features

| Ref | Enhancement | Files Modified |
|---|---|---|
| **C1** | Clickable Element Hierarchy Breadcrumb Trail (`Section › Card › Text`) | `assets/js/builder/friendly-inspector.js`, `assets/css/admin/builder.css` |
| **C2** | Section In-Place Replacement Mode ("Replace selected section") | `core/temp/admin/appearance/themes-builder.php`, `assets/js/builder/editor-app.js`, `assets/css/admin/builder.css` |
| **C3** | Friendly Educational Explainer Subtitles for Inspector Properties | `assets/js/builder/friendly-inspector.js`, `assets/css/admin/builder.css` |
| **C4** | Unified Live & Draft Status Pill in Topbar | `assets/js/builder/editor-app.js`, `assets/css/admin/builder.css` |
| **C5** | Expanded Action & Everyday Synonym Search (Cart, Logo, Pricing, Rates, etc.) | `assets/js/builder/section-library.js`, `assets/js/builder/i18n-en.js` |
| **C6** | High-Contrast Visual Dropzone Indicator & Drop Feedback | `assets/css/admin/builder.css` |
| **C7** | Round C UX Contract Test Suite & Mirror Verification | `tests/theme_builder/round_c_ux_contract_test.js`, `package.json` |

---

## STEP 0 - Baseline Verification

Run in PowerShell:
```powershell
npm run test:builder:js
C:\xampp\php\php.exe tests\theme_builder\validator_test.php
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
```

Verification:
- Command exits with code 0 (`$LASTEXITCODE -eq 0`).

---

## STEP 1 - Friendly Inspector: Breadcrumb Trail & Property Explainers

### File: `assets/js/builder/friendly-inspector.js`

**Context Injection:**
- Scope: IIFE closure in `assets/js/builder/friendly-inspector.js`.
- Available types/variables: `editor` (GrapesJS instance), `component` (Backbone model), `container` (DOM HTMLElement), `html` (string), `escapeHtml(value)` (helper function), `style` (object), `isBaseNode` (boolean).
- Language: ES5 only.

#### 1A. Add Breadcrumb Collector Helper Function
**Action:** Find `function findSectionAncestor(component) {` and insert the new `collectComponentBreadcrumbs` helper function immediately BEFORE it.

**TargetContent:**
```javascript
  function findSectionAncestor(component) {
```

**ReplacementContent:**
```javascript
  function collectComponentBreadcrumbs(component) {
    var crumbs = [];
    var cursor = component;
    while (cursor) {
      var tag = (cursor.get("tagName") || "div").toLowerCase();
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      var label = "";
      if (attrs["data-bld-type"] === "section") {
        label = attrs["data-bld-label"] || "Section";
      } else if (attrs["data-bld-node-label"]) {
        label = attrs["data-bld-node-label"];
      } else if (attrs["data-bld-label"]) {
        label = attrs["data-bld-label"];
      } else if (cursor.getName && cursor.getName()) {
        label = cursor.getName();
      } else if (tag === "a" || tag === "button") {
        label = tag === "button" ? "Button" : "Link";
      } else if (tag === "img") {
        label = "Image";
      } else if (/^h[1-6]$/.test(tag)) {
        label = "Heading";
      } else if (tag === "p") {
        label = "Text";
      } else if (tag === "span" || tag === "i") {
        label = tag === "i" ? "Icon" : "Text";
      } else {
        label = "Element";
      }
      crumbs.unshift({
        cid: cursor.cid,
        label: label
      });
      if (attrs["data-bld-type"] === "section" || !cursor.parent || !cursor.parent()) {
        break;
      }
      cursor = cursor.parent();
    }
    return crumbs;
  }

  function findSectionAncestor(component) {
```

#### 1B. Render Breadcrumbs in Inspector Header
**Action:** Find the selection badge block inside `renderInspector` and insert the breadcrumbs markup right above it.

**TargetContent:**
```javascript
    // Selection badge
    if (isBaseNode) {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--base">' +
        '<i class="fa-solid fa-lock" aria-hidden="true"></i> Theme element' +
        "</div>";
```

**ReplacementContent:**
```javascript
    // Component hierarchy breadcrumb trail: lets non-programmers click parent
    // card, column, row or section directly without struggling with thin borders.
    var breadcrumbs = collectComponentBreadcrumbs(component);
    if (breadcrumbs.length > 1) {
      html += '<nav class="fi-breadcrumbs" aria-label="Selected element hierarchy">';
      breadcrumbs.forEach(function (crumb, idx) {
        var isCurrent = idx === breadcrumbs.length - 1;
        if (idx > 0) {
          html += '<span class="fi-breadcrumbs__sep" aria-hidden="true">\u203a</span>';
        }
        if (isCurrent) {
          html += '<span class="fi-breadcrumbs__item is-active" aria-current="location">' +
            escapeHtml(crumb.label) + '</span>';
        } else {
          html += '<button type="button" class="fi-breadcrumbs__item fi-breadcrumbs__btn" ' +
            'data-fi-action="select-crumb" data-crumb-cid="' + escapeHtml(crumb.cid) + '">' +
            escapeHtml(crumb.label) + '</button>';
        }
      });
      html += '</nav>';
    }

    // Selection badge
    if (isBaseNode) {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--base">' +
        '<i class="fa-solid fa-lock" aria-hidden="true"></i> Theme element' +
        "</div>";
```

#### 1C. Wire Breadcrumb Click Action
**Action:** Find the click delegate handler inside `friendly-inspector.js` for `open-section-styles` and insert the `select-crumb` branch.

**TargetContent:**
```javascript
        if (
          control.getAttribute("data-fi-action") === "open-section-styles"
        ) {
```

**ReplacementContent:**
```javascript
        if (control.getAttribute("data-fi-action") === "select-crumb") {
          var targetCid = control.getAttribute("data-crumb-cid");
          if (targetCid && editor) {
            var allComps = editor.DomComponents.getWrapper().find("*");
            allComps.unshift(editor.DomComponents.getWrapper());
            for (var ci = 0; ci < allComps.length; ci++) {
              if (allComps[ci].cid === targetCid) {
                editor.select(allComps[ci]);
                window.setTimeout(function () {
                  renderInspector(editor, container, options);
                  updateModalTarget();
                }, 60);
                break;
              }
            }
          }
          return;
        }
        if (
          control.getAttribute("data-fi-action") === "open-section-styles"
        ) {
```

#### 1D. Add Plain-Language Explainer Subtitles to CSS Properties
**Action:** Find the Padding, Margin, Font Weight, and Corner Radius headers and inject beginner-friendly explainer hint tags.

**TargetContent:**
```javascript
    // Padding
    html +=
      '<div class="fi-sub"><div class="fi-sub__head">' +
      '<span class="fi-sub__title">Padding</span>' +
      '<label class="fi-switch"><input type="checkbox" data-fi-action="padding-linked"' +
      (pLinked ? " checked" : "") +
      "> Link sides</label></div>" +
      sideSlider("padding", "Top", pSides.top) +
      sideSlider("padding", "Right", pSides.right) +
      sideSlider("padding", "Bottom", pSides.bottom) +
      sideSlider("padding", "Left", pSides.left) +
      unitSelect("padding", pSides.unit) +
      "</div>";

    // Margin
    html +=
      '<div class="fi-sub"><div class="fi-sub__head">' +
      '<span class="fi-sub__title">Margin</span>' +
```

**ReplacementContent:**
```javascript
    // Padding
    html +=
      '<div class="fi-sub"><div class="fi-sub__head">' +
      '<span class="fi-sub__title">Padding <span class="fi-sub__hint">(inside breathing room)</span></span>' +
      '<label class="fi-switch"><input type="checkbox" data-fi-action="padding-linked"' +
      (pLinked ? " checked" : "") +
      "> Link sides</label></div>" +
      sideSlider("padding", "Top", pSides.top) +
      sideSlider("padding", "Right", pSides.right) +
      sideSlider("padding", "Bottom", pSides.bottom) +
      sideSlider("padding", "Left", pSides.left) +
      unitSelect("padding", pSides.unit) +
      "</div>";

    // Margin
    html +=
      '<div class="fi-sub"><div class="fi-sub__head">' +
      '<span class="fi-sub__title">Margin <span class="fi-sub__hint">(outside spacing)</span></span>' +
```

**Action:** Find Font Weight row and add hint.

**TargetContent:**
```javascript
        '<div class="fi-row"><label class="fi-label">Font Weight</label>' +
        '<select class="fi-control" data-fi-action="font-weight">' +
```

**ReplacementContent:**
```javascript
        '<div class="fi-row"><label class="fi-label">Font Weight <span class="fi-label__hint">(text thickness)</span></label>' +
        '<select class="fi-control" data-fi-action="font-weight">' +
```

**Action:** Find Corner Radius row and add hint.

**TargetContent:**
```javascript
          '<div class="fi-row fi-pro-only"><label class="fi-label">Corner Radius</label>' +
          sliderRow("", "border-radius", 0, 48, bRadius) +
```

**ReplacementContent:**
```javascript
          '<div class="fi-row fi-pro-only"><label class="fi-label">Corner Radius <span class="fi-label__hint">(roundness)</span></label>' +
          sliderRow("", "border-radius", 0, 48, bRadius) +
```

**Verification:**
- Run `node --check assets/js/builder/friendly-inspector.js`. Exits with 0.
- Run `Select-String -Path assets/js/builder/friendly-inspector.js -Pattern "collectComponentBreadcrumbs|fi-breadcrumbs|select-crumb|inside breathing room"` - finds 4 matches.

---

## STEP 2 - Template: Section Replacement Button & Topbar Status Markup

### File: `core/temp/admin/appearance/themes-builder.php`

**Context Injection:**
- Scope: PHP template with HTML markup.
- Invariant IDs: `bldInsertDestination`, `bldClearInsertDestination`, `tbStatus`, `tbPageState`, `tbPublish`, `tbPublishCount`.

#### 2A. Add "Replace selected section" Toggle in Library Destination Banner
**Action:** Locate `<div class="bld-insert-destination">` and add the `bldToggleReplaceMode` button immediately after `bldClearInsertDestination`.

**TargetContent:**
```html
        <div class="bld-insert-destination">
          <span id="bldInsertDestination" role="status" aria-live="polite"></span>
          <button type="button" id="bldClearInsertDestination" hidden>
            Cancel position
          </button>
        </div>
```

**ReplacementContent:**
```html
        <div class="bld-insert-destination">
          <span id="bldInsertDestination" role="status" aria-live="polite"></span>
          <button type="button" id="bldClearInsertDestination" hidden>
            Cancel position
          </button>
          <button type="button" id="bldToggleReplaceMode" class="bld-replace-toggle" hidden aria-pressed="false" title="Swap the selected section with a new template in one click">
            <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><span>Replace selected section</span>
          </button>
        </div>
```

#### 2B. Add Unified Status Chip Class
**Action:** Find `<span class="tb-status" id="tbStatus"` in the header and add the class `tb-status-chip`.

**TargetContent:**
```html
      <span class="tb-status" id="tbStatus" data-state="idle" aria-live="polite" title="Your save state - click to review changes that are not live yet">
```

**ReplacementContent:**
```html
      <span class="tb-status tb-status-chip" id="tbStatus" data-state="idle" aria-live="polite" title="Your save state - click to review changes that are not live yet">
```

**Verification:**
- Run `C:\xampp\php\php.exe -l core/temp/admin/appearance/themes-builder.php`. Prints `No syntax errors detected`.
- Run `Select-String -Path core/temp/admin/appearance/themes-builder.php -Pattern "bldToggleReplaceMode|tb-status-chip"` - finds 2 matches.

---

## STEP 3 - Editor Application: Section Replacement Execution

### File: `assets/js/builder/editor-app.js`

**Context Injection:**
- Scope: IIFE closure in `assets/js/builder/editor-app.js`.
- Available types/variables: `editor`, `_pendingInsertion`, `currentInsertionPlacement()`, `updateInsertionDestination()`, `markDirty()`, `toast()`, `flashAddedComponent()`, `snapshotComponentsDeep()`.
- Language: ES5 only.

#### 3A. Add Section Replacement Mode State and Helper
**Action:** Find `var _pendingInsertion = null;` and insert `_isReplaceModeActive` and `replaceSelectedSectionWithBlock` helper immediately above `function currentInsertionPlacement()`.

**TargetContent:**
```javascript
  var _pendingInsertion = null;

  function currentInsertionPlacement() {
```

**ReplacementContent:**
```javascript
  var _pendingInsertion = null;
  var _isReplaceModeActive = false;

  function replaceSelectedSectionWithBlock(targetSection, block) {
    if (!targetSection || !block) return;
    var blockContent = block.get("content");
    if (!blockContent) return;

    editor.UndoManager.stop();
    var oldComponents = snapshotComponentsDeep(targetSection.components());

    targetSection.components().reset();
    var added = targetSection.components().add(
      JSON.parse(JSON.stringify(blockContent))
    );
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;

    editor.UndoManager.start();
    _isReplaceModeActive = false;
    updateInsertionDestination();
    if (component) {
      editor.select(component);
      flashAddedComponent(component);
    }
    markDirty();
    toast(
      "Replaced with " + (block.get("label") || "section") + ".",
      "success",
      5000,
      {
        label: "Undo",
        run: function () {
          targetSection.components().reset(oldComponents);
          editor.select(targetSection);
          markDirty();
          toast("Section restored.", "info", 2400);
        }
      }
    );
    return component;
  }

  function currentInsertionPlacement() {
```

#### 3B. Update Destination Label & Replace Toggle Visibility
**Action:** Find `function updateInsertionDestination() {` and update it to show/hide and label the replacement toggle button.

**TargetContent:**
```javascript
  function updateInsertionDestination() {
    var label = document.getElementById("bldInsertDestination");
    var cancel = document.getElementById("bldClearInsertDestination");
    var placement = currentInsertionPlacement();

    if (cancel) cancel.hidden = !_pendingInsertion;
    if (!label) return;

    if (!placement) {
      label.textContent = "This page has no place for new sections.";
      return;
    }

    var attrs = placement.section.getAttributes();
    var sectionName = attrs["data-bld-label"] || "page section";
    var action = placement.source === "before"
      ? "Add before "
      : placement.source === "selection"
        ? "Add after the selected item in "
        : "Add at the end of ";

    label.textContent = action + sectionName;
  }
```

**ReplacementContent:**
```javascript
  function updateInsertionDestination() {
    var label = document.getElementById("bldInsertDestination");
    var cancel = document.getElementById("bldClearInsertDestination");
    var replaceBtn = document.getElementById("bldToggleReplaceMode");
    var placement = currentInsertionPlacement();
    var selected = editor.getSelected();
    var selectedAttrs = selected && selected.getAttributes ? selected.getAttributes() : {};
    var isSectionSelected = Boolean(
      selected &&
      (selectedAttrs["data-bld-type"] === "section" ||
        (selectedAttrs["data-id"] && /section/i.test(selectedAttrs["data-id"])))
    );

    if (cancel) cancel.hidden = !_pendingInsertion && !_isReplaceModeActive;
    if (replaceBtn) {
      replaceBtn.hidden = !isSectionSelected;
      replaceBtn.classList.toggle("is-active", _isReplaceModeActive);
      replaceBtn.setAttribute("aria-pressed", _isReplaceModeActive ? "true" : "false");
    }
    if (!label) return;

    if (!placement) {
      label.textContent = "This page has no place for new sections.";
      return;
    }

    var attrs = placement.section.getAttributes();
    var sectionName = attrs["data-bld-label"] || "page section";
    if (_isReplaceModeActive) {
      label.textContent = "Replacing: " + sectionName + " (Click a template below)";
      return;
    }

    var action = placement.source === "before"
      ? "Add before "
      : placement.source === "selection"
        ? "Add after the selected item in "
        : "Add at the end of ";

    label.textContent = action + sectionName;
  }
```

#### 3C. Wire Replace Toggle Button Click
**Action:** Find `on(document.getElementById("bldClearInsertDestination"), "click", function () {` and add the replace button click handler.

**TargetContent:**
```javascript
  on(document.getElementById("bldClearInsertDestination"), "click", function () {
    _pendingInsertion = null;
    updateInsertionDestination();
  });
```

**ReplacementContent:**
```javascript
  on(document.getElementById("bldClearInsertDestination"), "click", function () {
    _pendingInsertion = null;
    _isReplaceModeActive = false;
    updateInsertionDestination();
  });

  on(document.getElementById("bldToggleReplaceMode"), "click", function () {
    _isReplaceModeActive = !_isReplaceModeActive;
    updateInsertionDestination();
  });
```

#### 3D. Hook Section Replacement into `addBlockById`
**Action:** Find `var placement = currentInsertionPlacement();` in `addBlockById` and invoke `replaceSelectedSectionWithBlock` when replace mode is active.

**TargetContent:**
```javascript
    var placement = currentInsertionPlacement();
    if (!placement) {
      toast("This page has no editable section for new elements.", "warn", 4500);
      return;
    }
```

**ReplacementContent:**
```javascript
    var placement = currentInsertionPlacement();
    if (!placement) {
      toast("This page has no editable section for new elements.", "warn", 4500);
      return;
    }

    if (_isReplaceModeActive && placement.section) {
      return replaceSelectedSectionWithBlock(placement.section, block);
    }
```

**Verification:**
- Run `node --check assets/js/builder/editor-app.js`. Exits with 0.
- Run `Select-String -Path assets/js/builder/editor-app.js -Pattern "replaceSelectedSectionWithBlock|_isReplaceModeActive|bldToggleReplaceMode"` - finds at least 5 matches.

---

## STEP 4 - Section Library: Expanded Beginner Synonyms

### File: `assets/js/builder/section-library.js`

**Context Injection:**
- Scope: IIFE closure in `assets/js/builder/section-library.js`.
- Available types/variables: `SYNONYMS` (dictionary object of array strings).
- Language: ES5 only.

#### 4A. Expand Synonym Dictionary
**Action:** Find `var SYNONYMS = {` and expand the entries to map everyday beginner expressions.

**TargetContent:**
```javascript
  var SYNONYMS = {
    price: ["pricing", "cost", "plans", "rates"],
    pricing: ["price", "cost", "plans", "rates"],
    cost: ["pricing", "price"],
    plan: ["pricing", "plans"],
    plans: ["pricing", "plan"],
    rate: ["rates", "pricing"],
    rates: ["rate", "pricing"],
    question: ["faq", "questions", "answers"],
    questions: ["faq", "question", "answers"],
    answer: ["faq", "answers"],
    answers: ["faq", "answer"],
    help: ["faq", "contact", "support", "ticket"],
    support: ["contact", "ticket", "help"],
    contact: ["support", "ticket", "email", "form"],
    email: ["contact", "support"],
    ticket: ["support", "tickets", "contact"],
    tickets: ["ticket", "support", "contact"],
    number: ["stats", "numbers", "statistics", "metrics"],
    numbers: ["stats", "number", "statistics", "metrics"],
    stat: ["stats", "statistics"],
    stats: ["stat", "statistics", "numbers"],
    card: ["cards", "feature", "features"],
    cards: ["card", "feature", "features"],
    feature: ["features", "services"],
    features: ["feature", "services"],
    service: ["services", "pricing"],
    services: ["service", "pricing"],
    hero: ["welcome", "banner", "headline"],
    welcome: ["hero", "banner", "intro"],
    banner: ["hero", "announcement", "welcome"],
    announcement: ["banner", "promo", "alert"],
    article: ["blog", "news", "post"],
    blog: ["article", "news", "post"],
    news: ["blog", "article", "updates"],
    api: ["developer", "key", "code"],
    balance: ["money", "funds", "wallet", "account"],
    order: ["orders", "recent", "account"],
    orders: ["order", "recent", "account"],
    referral: ["invite", "affiliate", "friends"],
    affiliate: ["referral", "invite", "friends"]
  };
```

**ReplacementContent:**
```javascript
  var SYNONYMS = {
    price: ["pricing", "cost", "plans", "rates"],
    pricing: ["price", "cost", "plans", "rates"],
    cost: ["pricing", "price"],
    plan: ["pricing", "plans"],
    plans: ["pricing", "plan"],
    rate: ["rates", "pricing", "cost"],
    rates: ["rate", "pricing", "cost"],
    question: ["faq", "questions", "answers"],
    questions: ["faq", "question", "answers"],
    answer: ["faq", "answers"],
    answers: ["faq", "answer"],
    help: ["faq", "contact", "support", "ticket"],
    support: ["contact", "ticket", "help", "whatsapp", "telegram"],
    contact: ["support", "ticket", "email", "form", "whatsapp", "telegram"],
    email: ["contact", "support"],
    ticket: ["support", "tickets", "contact"],
    tickets: ["ticket", "support", "contact"],
    number: ["stats", "numbers", "statistics", "metrics"],
    numbers: ["stats", "number", "statistics", "metrics"],
    stat: ["stats", "statistics"],
    stats: ["stat", "statistics", "numbers"],
    card: ["cards", "feature", "features"],
    cards: ["card", "feature", "features"],
    feature: ["features", "services"],
    features: ["feature", "services"],
    service: ["services", "pricing"],
    services: ["service", "pricing"],
    hero: ["welcome", "banner", "headline"],
    welcome: ["hero", "banner", "intro"],
    banner: ["hero", "announcement", "welcome"],
    announcement: ["banner", "promo", "alert"],
    article: ["blog", "news", "post"],
    blog: ["article", "news", "post"],
    news: ["blog", "article", "updates"],
    api: ["developer", "key", "code"],
    balance: ["money", "funds", "wallet", "account"],
    order: ["orders", "recent", "account", "cart"],
    orders: ["order", "recent", "account", "cart"],
    referral: ["invite", "affiliate", "friends"],
    affiliate: ["referral", "invite", "friends"],
    logo: ["image", "brand", "picture", "photo"],
    photo: ["image", "picture", "photo"],
    picture: ["image", "photo", "upload"],
    cart: ["order", "orders", "services", "pricing"],
    buy: ["pricing", "services", "order"],
    login: ["auth", "account", "signin", "member"],
    signup: ["auth", "register", "join", "member"],
    footer: ["bottom", "links", "copyright"],
    social: ["icons", "links", "contact", "telegram", "whatsapp"],
    review: ["rating", "stars", "testimonials", "feedback"],
    testimonials: ["review", "rating", "trust"]
  };
```

**Verification:**
- Run `node --check assets/js/builder/section-library.js`. Exits with 0.
- Run `node tests/theme_builder/section_library_test.js`. Passes.

---

## STEP 5 - English Dictionary: Action Copy Expansion

### File: `assets/js/builder/i18n-en.js`

**Context Injection:**
- Scope: IIFE closure in `assets/js/builder/i18n-en.js`.
- Available types/variables: `STRINGS`, `SEARCH_SYNONYMS`.
- Language: ES5 only.

#### 5A. Add Replacement and Search Synonyms
**Action:** Find `// Ready-made pages` in `STRINGS` and add the section replacement dictionary keys.

**TargetContent:**
```javascript
    // Ready-made pages
    "templates.replaced":
      "Ready-made page applied. Use Undo if you change your mind.",
```

**ReplacementContent:**
```javascript
    // Ready-made pages and section replacement
    "templates.replaced":
      "Ready-made page applied. Use Undo if you change your mind.",
    "section.replaced":
      "Section replaced with {name}. Use Undo if you change your mind.",
```

**Action:** Find `tips: "help guide tour",` in `SEARCH_SYNONYMS` and add the expanded everyday terms.

**TargetContent:**
```javascript
    backup: "export download copy",
    tips: "help guide tour",
  };
```

**ReplacementContent:**
```javascript
    backup: "export download copy",
    tips: "help guide tour",
    logo: "brand logo favicon picture image",
    cart: "order orders services pricing",
    rates: "pricing services plans prices cost",
    contact: "contact form support ticket whatsapp telegram",
    login: "auth login signin member",
    signup: "auth register join member",
    footer: "bottom links copyright footer"
  };
```

**Verification:**
- Run `node --check assets/js/builder/i18n-en.js`. Exits with 0.

---

## STEP 6 - Stylesheet: Breadcrumbs, Replace Mode, Property Hints, and Dropzone

### File: `assets/css/admin/builder.css`

**Context Injection:**
- Scope: CSS stylesheet.
- Appending new rules at the very end of the file. No changes to existing selectors.

**Action:** Append the Round C CSS block to the end of `assets/css/admin/builder.css`.

**ReplacementContent:** (Append to end of file)
```css

/* ─── Round C: Breadcrumbs, Section Replacement, Property Hints, Dropzone ─── */
.bld-replace-toggle {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: var(--bld-radius);
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: var(--bld-panel-2);
    color: var(--bld-fg);
    font-size: var(--bld-text-xs);
    cursor: pointer;
    margin-left: 8px;
    transition: all 0.2s ease;
}
.bld-replace-toggle:hover {
    background: var(--bld-panel-3);
    border-color: var(--bld-accent);
}
.bld-replace-toggle.is-active {
    background: var(--bld-amber);
    color: #0d1119;
    border-color: var(--bld-amber-d);
    font-weight: 600;
}
.fi-breadcrumbs {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 4px;
    padding: 6px 10px;
    background: var(--bld-panel-2);
    border-radius: var(--bld-radius);
    border: 1px solid var(--bld-line-soft);
    margin-bottom: 12px;
    font-size: var(--bld-text-xs);
}
.fi-breadcrumbs__sep {
    color: var(--bld-fg-mute);
    font-size: 11px;
    user-select: none;
    line-height: 1;
}
.fi-breadcrumbs__item {
    color: var(--bld-fg-soft);
    background: transparent;
    border: none;
    padding: 2px 6px;
    border-radius: var(--bld-radius-sm);
    font-size: var(--bld-text-xs);
}
.fi-breadcrumbs__btn {
    cursor: pointer;
    text-decoration: underline;
    text-decoration-color: transparent;
    transition: all 0.15s ease;
}
.fi-breadcrumbs__btn:hover {
    color: var(--bld-accent);
    background: rgba(107, 160, 255, 0.12);
    text-decoration-color: currentColor;
}
.fi-breadcrumbs__item.is-active {
    color: var(--bld-fg);
    font-weight: 600;
    background: rgba(255, 255, 255, 0.08);
}
.fi-sub__hint,
.fi-label__hint {
    font-size: var(--bld-text-xs);
    color: var(--bld-fg-mute);
    font-weight: 400;
    margin-left: 4px;
}
.bld-status-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    border: 1px solid var(--bld-line);
    background: var(--bld-panel-2);
}
.bld-insert-line.is-active,
.gjs-dropzone-indicator {
    outline: 2px dashed var(--bld-accent) !important;
    background: rgba(107, 160, 255, 0.1) !important;
}
```

**Verification:**
- Run:
```powershell
$t = Get-Content assets/css/admin/builder.css -Raw
([regex]::Matches($t, 'Round C:')).Count -eq 1
($t.ToCharArray() | Where-Object { $_ -eq '{' }).Count -eq ($t.ToCharArray() | Where-Object { $_ -eq '}' }).Count
```
Prints `True` for both lines.

---

## STEP 7 - Tests: Round C Contract Test & Package Registration

### File: `tests/theme_builder/round_c_ux_contract_test.js` (NEW FILE)

Create `tests/theme_builder/round_c_ux_contract_test.js` with the exact content:

```javascript
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const inspector = read("assets/js/builder/friendly-inspector.js");
const library = read("assets/js/builder/section-library.js");
const css = read("assets/css/admin/builder.css");
const template = read("core/temp/admin/appearance/themes-builder.php");
const i18n = read("assets/js/builder/i18n-en.js");

const assertions = [
  [
    "collectComponentBreadcrumbs defined",
    inspector.includes("function collectComponentBreadcrumbs(component)")
  ],
  [
    "breadcrumb hierarchy navigation rendered",
    inspector.includes('class="fi-breadcrumbs"') &&
      inspector.includes('data-fi-action="select-crumb"')
  ],
  [
    "breadcrumb click handler selects parent component",
    inspector.includes('control.getAttribute("data-fi-action") === "select-crumb"')
  ],
  [
    "replace section toggle in template",
    template.includes('id="bldToggleReplaceMode"') &&
      template.includes("Replace selected section")
  ],
  [
    "replace mode handler in editor app",
    editor.includes("replaceSelectedSectionWithBlock") &&
      editor.includes("_isReplaceModeActive")
  ],
  [
    "property explainer subtitles present",
    inspector.includes("inside breathing room") &&
      inspector.includes("outside spacing") &&
      inspector.includes("text thickness")
  ],
  [
    "expanded everyday synonyms in library",
    library.includes('logo: ["image", "brand"') &&
      library.includes('cart: ["order"') &&
      library.includes('login: ["auth"')
  ],
  [
    "expanded search synonyms in i18n",
    i18n.includes('logo: "brand logo') &&
      i18n.includes('cart: "order orders')
  ],
  [
    "round C styles added to builder.css",
    css.includes(".fi-breadcrumbs") &&
      css.includes(".bld-replace-toggle") &&
      css.includes(".fi-sub__hint")
  ]
];

const failures = assertions.filter(function (a) {
  return !a[1];
});
assertions.forEach(function (a) {
  console.log((a[1] ? "PASS " : "FAIL ") + a[0]);
});
if (failures.length) {
  console.error(failures.length + " Round C assertion(s) failed.");
  process.exit(1);
}
console.log("Round C UX contract: all " + assertions.length + " checks passed.");
```

### File: `package.json`

**Context Injection:**
- Scope: Node package descriptor. Register the new test inside script `"test:builder:js"`.

**Action:** Find `node tests/theme_builder/round_b_ux_contract_test.js` in `package.json` and append ` && node tests/theme_builder/round_c_ux_contract_test.js`.

**TargetContent:**
```
node tests/theme_builder/round_b_ux_contract_test.js && node --check assets/js/builder/section-library.js
```

**ReplacementContent:**
```
node tests/theme_builder/round_b_ux_contract_test.js && node tests/theme_builder/round_c_ux_contract_test.js && node --check assets/js/builder/section-library.js
```

**Verification:**
- Run `node tests/theme_builder/round_c_ux_contract_test.js`. Prints `Round C UX contract: all 9 checks passed.`
- Run `node -e "JSON.parse(require('fs').readFileSync('package.json','utf8'))"`. Exits with 0 (valid JSON).

---

## STEP 8 - Asset Mirroring & Full Verification Suite

Execute in PowerShell:
```powershell
$pairs = @(
  @("assets\js\builder\editor-app.js",            "public\assets\js\builder\editor-app.js"),
  @("assets\js\builder\friendly-inspector.js",    "public\assets\js\builder\friendly-inspector.js"),
  @("assets\js\builder\section-library.js",       "public\assets\js\builder\section-library.js"),
  @("assets\js\builder\i18n-en.js",               "public\assets\js\builder\i18n-en.js"),
  @("assets\css\admin\builder.css",               "public\assets\css\admin\builder.css")
)
foreach ($p in $pairs) {
  New-Item -ItemType Directory -Force (Split-Path $p[1]) | Out-Null
  Copy-Item $p[0] $p[1] -Force
  $a = (Get-FileHash $p[0]).Hash; $b = (Get-FileHash $p[1]).Hash
  "{0}  {1}" -f ($(if ($a -eq $b) {"MATCH"} else {"DIFFERENT"})), $p[0]
}

npm run build:builder
npm test
```

Verification:
- Every asset prints `MATCH`.
- `npm test` finishes with exit code 0 (`$LASTEXITCODE -eq 0`).

---

## STEP 9 - Manual Acceptance Matrix

| # | Action | Expected Behavior |
|---|---|---|
| 1 | Click any paragraph or button deeply nested inside a card. | The inspector top header displays `Section › Card › Text`. Clicking `Card` immediately selects the card container. |
| 2 | Select a section on the canvas and open the Add panel. | `[Replace selected section]` toggle appears. Clicking it marks replace mode active. |
| 3 | Click any section template in the library (e.g. FAQ). | The existing section content is cleanly replaced in place with the FAQ layout. A toast with `Undo` appears. |
| 4 | Click `Undo` on the toast. | The original section content is restored cleanly. |
| 5 | Inspect Spacing and Text groups. | Subtitles `(inside breathing room)`, `(outside spacing)`, `(text thickness)`, `(roundness)` clearly display next to labels. |
| 6 | Press Ctrl+K and search for "logo", "cart", or "rates". | The search instantly displays relevant blocks/tools without needing technical names. |

---

## ROLLBACK

To revert all Round C changes:
```powershell
git checkout -- assets/js/builder/friendly-inspector.js assets/js/builder/editor-app.js assets/js/builder/section-library.js assets/js/builder/i18n-en.js assets/css/admin/builder.css core/temp/admin/appearance/themes-builder.php package.json
Remove-Item tests/theme_builder/round_c_ux_contract_test.js -ErrorAction SilentlyContinue
npm run build:builder
```
Then re-run Step 8 mirror commands to synchronize `public/assets/`.
