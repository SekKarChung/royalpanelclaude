# BUILDER UX — ROUND A IMPLEMENTATION PLAN (Rules, Honesty, Wording)

**Audience**: Mini Codex executor. Follow every Step literally, in order. Do not improvise or rename anything not listed.
**Scope**: `/admin/appearance/themes/Perfect/builder` — Round A items 1, 2, 3, 4, 5, 8 from `BUILDER_UIUX_ROUND2_IMPROVEMENTS.md` (the review the user asked to implement).
**Not in scope**: unified server-side "publish everything" (Round B), draft storefront preview link (Round B), top-bar slimming (Round B).

**Hard rules**
- In `assets/js/builder/*.js`: ES5 only (no arrow functions, no `let`/`const`, no template literals), double quotes, 2-space indent.
- PHP template `core/temp/admin/appearance/themes-builder.php`: keep existing style; never add inline `<script>`.
- Visible builder text must be at least 12px (new CSS below uses 12px).
- Asset Mirror Law: never hand-edit `public/`. Step 9 copies `assets/` files into `public/assets/` and hash-verifies.
- Keep every existing element `id` (JS binds to them). Only change visible text, add the elements listed, or add the `hidden` attribute where stated.
- After EACH step run its Verification line before continuing.
- Line numbers below are hints from the repo at plan time; always match on the **Find** text, not the number.

**Workspace root for all commands**: `c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`

---

## 1. Findings this plan fixes

| ID | Item | Defect (evidence) | Fix in step |
|---|---|---|---|
| A-1 | Publish rules | Colours/fonts/buttons have their own 4-button draft→publish flow (`bldColorApply`, `bldColorRevert`, `bldColorPublish`), logo/favicon go live instantly, pages use Go live. Two buttons in the brand drawer are both styled primary. Messages mention "colour draft". | 4, 5, 6, 7 |
| A-2 | Phone preview | `tbPhonePreview` sends `window.location.href` (admin URL) to third-party `api.qrserver.com`; builder blocks screens < 900px so a phone cannot open it. | 3, 6 |
| A-3 | Tour timing | `setTimeout(advance, 5200)` auto-advances; no Back; Esc leaves the builder; replaying the tour stacks duplicate click handlers (uses `on(...)` each time). | 2, 6 |
| A-4 | Honesty | Inspector buttons render `? AI Suggestions` (a stray literal `?`), toast says "AI headline applied!"; checklist makes it a required step. Suggestions are static templates. | 1, 3, 6 |
| A-5 | Counter | No indicator of how much is not live yet. | 3, 6, 8 |
| A-8 | Wording | Visible text still says "area", "block", "My blocks", "Outline", "Export layout". | 3, 6, 7, 10 |
| A-7* | Menu | Brand appears in both the left rail and the ⋯ menu; menu has 14 ungrouped items. (*quick win from review item 7*) | 3, 8 |

---

## STEP 0 — Baseline

Run (all must pass before editing):
```powershell
npm run test:builder:js
npm run test:builder:php
```
**Verification**: both commands exit 0. If either fails, STOP and report; do not continue.

---

## STEP 1 — `assets/js/builder/friendly-inspector.js`

**Context injection**
- Browser ES5. Inspector HTML is built with string concatenation. Two "suggestions" buttons exist with class `fi-ai-btn` (attributes `data-fi-ai-target="content"` and `data-fi-ai-target="button-label"`). Their JS handler (`.fi-ai-btn` click, ~line 2750) must NOT change.
- Goal: remove the stray `?` and the word "AI"; keep class names and `data-` attributes unchanged.

### 1a. Headline suggestions button (≈ lines 1630–1631)

**Current state**: title says "Get AI headline & copy suggestions"; label is `? AI Suggestions`.

**Find**:
```js
        '<button type="button" class="fi-ai-btn" data-fi-ai-target="content" title="Get AI headline & copy suggestions">' +
          '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> ? AI Suggestions' +
```
(If the file's indentation differs, match the two lines by their text; do not change anything else.)

**Replacement code**:
```js
        '<button type="button" class="fi-ai-btn" data-fi-ai-target="content" title="Pick a ready-made headline idea">' +
          '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Headline ideas' +
```

### 1b. Button-text suggestions button (≈ lines 1724–1725)

**Find**:
```js
        '<button type="button" class="fi-ai-btn" data-fi-ai-target="button-label" title="Get AI call-to-action suggestions">' +
          '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> ? AI Suggestions' +
```

**Replacement code**:
```js
        '<button type="button" class="fi-ai-btn" data-fi-ai-target="button-label" title="Pick a ready-made button text idea">' +
          '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Button text ideas' +
```

**Verification**:
```powershell
node --check assets/js/builder/friendly-inspector.js
Select-String -Path assets\js\builder\friendly-inspector.js -Pattern 'AI Suggestions|\? AI'
```
Expected: `node --check` exits 0; `Select-String` prints nothing.

---

## STEP 2 — `core/temp/admin/appearance/themes-builder.php` (tour markup)

**Context injection**: Spotlight tour markup lives near lines 546–557. JS ids used: `bldSpotlight`, `bldSpotlightHole`, `bldSpotlightTip`, `bldSpotlightTitle`, `bldSpotlightText`, `bldSpotlightSkip`, `bldSpotlightNext`. Step 6A adds a Back button with id `bldSpotlightBack`.

**Find**:
```html
      <button type="button" class="tb-btn" id="bldSpotlightSkip">Skip</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldSpotlightNext">Next</button>
```

**Replacement code**:
```html
      <button type="button" class="tb-btn" id="bldSpotlightSkip">Skip tour</button>
      <button type="button" class="tb-btn" id="bldSpotlightBack" hidden>Back</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldSpotlightNext">Next</button>
```

**Verification**:
```powershell
C:\xampp\php\php.exe -l core\temp\admin\appearance\themes-builder.php
Select-String -Path core\temp\admin\appearance\themes-builder.php -Pattern 'bldSpotlightBack'
```
Expected: "No syntax errors detected"; one match.

---

## STEP 3 — `core/temp/admin/appearance/themes-builder.php` (menu, checklist, brand drawer, wording, counter)

**Context injection**
- Same file as Step 2. Variables available: none needed. Do not touch PHP blocks.
- JS binds by id: `tbHistory, tbPreviewTab, tbPhonePreview, tbColorScheme, tbRevert, tbHelp, tbGridOverlay, tbDarkCanvas, tbBiggerText, tbLightChrome, tbSaveMyBlock, tbExport, tbImportHtml, tbPublish`. Keep all of them.
- `.tb-pro-only` class hides an item in Simple mode — keep it on `tbImportHtml`.

### 3A. Go live button counter badge (≈ lines 227–229)

**Find**:
```html
      <button type="button" class="tb-btn tb-btn--primary" id="tbPublish" title="Put your changes on the live website">
        <i class="fa-solid fa-cloud-arrow-up"></i><span>Go live</span>
      </button>
```

**Replacement code**:
```html
      <button type="button" class="tb-btn tb-btn--primary" id="tbPublish" title="Put your changes on the live website">
        <i class="fa-solid fa-cloud-arrow-up"></i><span>Go live</span><span class="tb-count" id="tbPublishCount" hidden aria-live="polite"></span>
      </button>
```

### 3B. Grouped ⋯ menu (replace lines ≈ 235–248, i.e. from the `tbHistory` button through the `tbImportHtml` button)

**Find** (the whole block, exactly as in the file, from this first line…):
```html
          <button type="button" id="tbHistory" role="menuitem"><i class="fa-solid fa-timeline" aria-hidden="true"></i><span><strong>Restore points</strong><small>Go back to a version you saved before</small></span></button>
```
…through (and including) this last line:
```html
          <button type="button" id="tbImportHtml" role="menuitem" class="tb-pro-only"><i class="fa-solid fa-file-code" aria-hidden="true"></i><span><strong>Import HTML</strong><small>Paste HTML code (Pro tool)</small></span><em class="tb-menu-tag">Pro</em></button>
```
(All lines between them — including the `tb-more-menu__divider` div — are replaced. Use a single replace over that contiguous range.)

**Replacement code**:
```html
          <div class="tb-more-menu__label" role="presentation">Preview</div>
          <button type="button" id="tbPreviewTab" role="menuitem"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span><strong>Preview in a new tab</strong><small>See this page with your latest changes</small></span></button>
          <button type="button" id="tbPhonePreview" role="menuitem" hidden><i class="fa-solid fa-qrcode" aria-hidden="true"></i><span><strong>Preview on your phone</strong><small>Coming soon</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Versions</div>
          <button type="button" id="tbHistory" role="menuitem"><i class="fa-solid fa-timeline" aria-hidden="true"></i><span><strong>Restore points</strong><small>Go back to a version you saved before</small></span></button>
          <button type="button" id="tbRevert" role="menuitem" class="is-danger"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><strong>Go back to the live version</strong><small>Discard your unsaved draft changes</small></span></button>
          <button type="button" id="tbColorScheme" role="menuitem" hidden><i class="fa-solid fa-palette" aria-hidden="true"></i><span><strong>Brand &amp; colours</strong><small>Open Brand from the left bar</small></span></button>
          <div class="tb-more-menu__label" role="presentation">View</div>
          <button type="button" id="tbGridOverlay" role="menuitem" title="Show a 12-column grid over the page"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span><strong>Grid overlay</strong><small>Line up your sections to a 12-column grid</small></span></button>
          <button type="button" id="tbDarkCanvas" role="menuitem" title="Preview the page on a dark background"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i><span><strong>Dark canvas</strong><small>Preview with a dark page background</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Editor settings</div>
          <button type="button" id="tbBiggerText" role="menuitem" aria-pressed="false" title="Make the editor text bigger"><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i><span><strong>Bigger editor text</strong><small>Increase the text size of this editor</small></span></button>
          <button type="button" id="tbLightChrome" role="menuitem" aria-pressed="false" title="Switch the editor to a light look"><i class="fa-regular fa-sun" aria-hidden="true"></i><span><strong>Light editor theme</strong><small>Switch the dark editor to light</small></span></button>
          <button type="button" id="tbHelp" role="menuitem"><i class="fa-regular fa-circle-question" aria-hidden="true"></i><span><strong>Help &amp; guide</strong><small>Answers, tips and keyboard shortcuts</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Saved sections &amp; backup</div>
          <button type="button" id="tbSaveMyBlock" role="menuitem" title="Save the selected section so you can reuse it on any page"><i class="fa-regular fa-bookmark" aria-hidden="true"></i><span><strong>Save as a reusable section</strong><small>Reuse the selected section later</small></span></button>
          <button type="button" id="tbExport" role="menuitem"><i class="fa-solid fa-download" aria-hidden="true"></i><span><strong>Download backup</strong><small>Save a copy of this page to your computer</small></span></button>
          <button type="button" id="tbImportHtml" role="menuitem" class="tb-pro-only"><i class="fa-solid fa-file-code" aria-hidden="true"></i><span><strong>Import HTML</strong><small>Paste HTML code (Pro tool)</small></span><em class="tb-menu-tag">Pro</em></button>
```
Notes: `tbPhonePreview` and `tbColorScheme` keep their ids (JS binds to them) but carry `hidden`. The Brand panel stays reachable from the left rail (`data-rail-tab="brand"`) and the command palette.

### 3C. Left-rail and panel wording

**Find** (rail Outline label, ≈ line 269):
```html
<span>Outline</span><em class="rail-pro-tag">Pro</em>
```
**Replacement code**:
```html
<span>Structure</span><em class="rail-pro-tag">Pro</em>
```

**Find** (rail title, ≈ line 268): `title="Page outline: see every part of the page (Pro tool)"`
**Replacement code**: `title="Page structure: see every part of the page (Pro tool)"`

**Find** (right panel tab, ≈ line 410): `role="tab" aria-selected="false">Page outline</button>`
**Replacement code**: `role="tab" aria-selected="false">Page structure</button>`

**Find** (left panel aria, ≈ line 278): `aria-label="Block library"`
**Replacement code**: `aria-label="Add sections and elements"`

**Find** (saved sections header, ≈ line 320): `<span>My blocks</span><small>Saved by you</small>`
**Replacement code**: `<span>Saved sections</span><small>Saved by you</small>`

**Find** (≈ line 764): `<div class="bld-modal__eye">My blocks</div>`
**Replacement code**: `<div class="bld-modal__eye">Saved sections</div>`

**Find** (≈ line 765): `Save this area for reuse`
**Replacement code**: `Save this section for reuse`

**Find** (≈ line 770): `id="bldMyBlockSave">Save block</button>`
**Replacement code**: `id="bldMyBlockSave">Save section</button>`

**Find** (≈ line 453): `<small>The area behind everything</small>`
**Replacement code**: `<small>The space behind everything</small>`

**Find** (shortcuts table, ≈ line 925): `Duplicate block</td>`
**Replacement code**: `Duplicate selected section or element</td>`

**Find** (≈ line 932): `Delete selected custom block</td>`
**Replacement code**: `Delete selected section or element</td>`

### 3D. Checklist (≈ lines 952–956)

**Find**:
```html
          <label class="bld-checklist__item"><input type="checkbox" id="chkStep3" disabled> Try a writing suggestion</label>
          <label class="bld-checklist__item"><input type="checkbox" id="chkStep4" disabled> Preview on a phone</label>
```
(If the labels sit on lines with different leading spaces, match by text.)

**Replacement code** (step 3 removed; step 4 renamed):
```html
          <label class="bld-checklist__item"><input type="checkbox" id="chkStep4" disabled> Check the phone view</label>
```

### 3E. Brand drawer wording and button hierarchy (≈ lines 492–502)

**Find**:
```html
        Changes are previewed on this page first. Save a color draft, then publish the colors when you are ready.
```
**Replacement code**:
```html
        Colours, fonts and button styles are private until you press &ldquo;Make colours live&rdquo;. Logo and favicon change your live site right away.
```

**Find**:
```html
        <button type="button" id="bldColorApply" class="tb-btn tb-btn--primary">Save Color Draft</button>
        <button type="button" id="bldColorRevert" class="tb-btn">Revert Draft</button>
        <button type="button" id="bldColorPublish" class="tb-btn tb-btn--primary">Publish Colors</button>
```
**Replacement code**:
```html
        <button type="button" id="bldColorApply" class="tb-btn">Save colours (private)</button>
        <button type="button" id="bldColorRevert" class="tb-btn">Discard colour changes</button>
        <button type="button" id="bldColorPublish" class="tb-btn tb-btn--primary">Make colours live</button>
```

**Find** (≈ line 476):
```html
These apply to your live site immediately - they are not part of the draft.
```
**Replacement code**:
```html
These change your live site immediately. You will be asked to confirm.
```

### 3F. Export wording elsewhere in the file
Run `Select-String -Path core\temp\admin\appearance\themes-builder.php -Pattern 'Export layout'`. Expected: no matches after 3B. If any remain, replace the visible text `Export layout` with `Download backup`.

**Verification**:
```powershell
C:\xampp\php\php.exe -l core\temp\admin\appearance\themes-builder.php
Select-String -Path core\temp\admin\appearance\themes-builder.php -Pattern 'chkStep3|Save Color Draft|Publish Colors|Revert Draft|Export layout|My blocks|Page outline'
```
Expected: syntax OK; second command prints nothing (the id `bldMyBlocks`/`bldMyBlockSave` etc. are not matched because the pattern is the visible text `My blocks` with a space; if a hit appears only inside an `id=`/`data-` attribute or an HTML comment, leave it).

---

## STEP 4 — `assets/js/builder/i18n-en.js`

**Context injection**: `window.BuilderI18n.t(key, fallback, vars)`; keys live in the `STRINGS` object. Only change the values listed; keep keys.

**Find**:
```js
    "brand.fontApplied":
      "Font pairing applied - save the colour draft and go live to publish it.",
```
**Replacement code**:
```js
    "brand.fontApplied":
      "Font pairing applied. It stays private until you press Make colours live.",
```

**Find**:
```js
    "brand.buttonApplied":
      "Button style applied - save the colour draft and go live to publish it.",
```
**Replacement code**:
```js
    "brand.buttonApplied":
      "Button style applied. It stays private until you press Make colours live.",
```

**Find**:
```js
    "brand.logoUpdated": "Logo updated on your live site.",
    "brand.faviconUpdated": "Favicon updated on your live site.",
```
**Replacement code**:
```js
    "brand.logoUpdated": "Your live site now shows the new logo.",
    "brand.faviconUpdated": "Your live site now shows the new favicon.",
```

**Find**:
```js
    "myblocks.saved":
      "Saved to My blocks. Find it in the Add panel on any page.",
    "myblocks.inserted": "Added from My blocks.",
    "myblocks.needSelection":
      "Select one of your own areas on the page first (built-in theme parts cannot be saved).",
```
**Replacement code**:
```js
    "myblocks.saved":
      "Section saved. Find it under Saved sections in the Add panel on any page.",
    "myblocks.inserted": "Added from Saved sections.",
    "myblocks.needSelection":
      "Select one of your own sections on the page first (built-in theme parts cannot be saved).",
```

**Find**:
```js
    "nudge.emptyPage":
      "This page still looks empty - open the Add panel and drop in your first ready-made area.",
    "nudge.services":
      "Your Services page uses the default layout. Add a pricing area from the Add panel to make it your own.",
```
**Replacement code**:
```js
    "nudge.emptyPage":
      "This page still looks empty - open the Add panel and drop in your first ready-made section.",
    "nudge.services":
      "Your Services page uses the default layout. Add a pricing section from the Add panel to make it your own.",
```

**Find**:
```js
    "outline.customOnly": "Only your own blocks can be renamed here.",
```
**Replacement code**:
```js
    "outline.customOnly": "Only your own sections and elements can be renamed here.",
```

**Verification**:
```powershell
node --check assets/js/builder/i18n-en.js
Select-String -Path assets\js\builder\i18n-en.js -Pattern 'colour draft|My blocks|area'
```
Expected: exit 0; no matches.

---

## STEP 5 — `assets/css/admin/builder.css`

**Context injection**: plain CSS; the file already defines CSS variables `--bld-fg-mute`. Append only; do not edit existing rules.

**Action**: Append this block to the END of the file with PowerShell:
```powershell
Add-Content -Path assets\css\admin\builder.css -Encoding UTF8 -Value @'

/* ---- Round A: Go live counter and menu group labels ---- */
.tb-count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  margin-left: 8px;
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.28);
  color: inherit;
  font-size: 12px;
  font-weight: 700;
  line-height: 1;
}
.tb-count[hidden] {
  display: none;
}
.tb-more-menu__label {
  padding: 10px 14px 4px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--bld-fg-mute);
}
.tb-more-menu__label:first-child {
  padding-top: 6px;
}
'@
```

**Verification**:
```powershell
Select-String -Path assets\css\admin\builder.css -Pattern '\.tb-count \{|\.tb-more-menu__label \{'
```
Expected: two matches.

---

## STEP 6 — `assets/js/builder/editor-app.js`

**Context injection**
- Browser ES5 inside one IIFE. Helpers already defined and usable: `on(el, ev, fn)`, `toast(msg, kind, ttl)`, `confirmDialog(opts) -> Promise<boolean>`, `closeBuilderModal`, `openBuilderModal`, `normalizePageSlug`, `stateFor`, `pageStates`, `activePage`, `currentPage()`, `I18N.t(key, fallback)`.
- `pageStates[slug]` has `dirty` (boolean) and `loadedStatus` (`"draft"`/`"published"`/null).
- New module-level variables added below: `_serverDraftPages`, `_brandDraftPending`.

### 6A. Spotlight tour: user-controlled, no timer, Back/Next, Esc closes (≈ lines 806–901)

**Current state**: `_spotlightTimer` auto-advances every 5200 ms; `on(nextBtn...)` handlers are added on every start (duplicates after replay).

**Find** (this exact contiguous block; from `function stopSpotlight() {` through the end of `startSpotlightTour`):
```js
  function stopSpotlight() {
    clearTimeout(_spotlightTimer);
    var overlay = document.getElementById("bldSpotlight");
    if (overlay) overlay.hidden = true;
  }
```
**Replacement code**:
```js
  function stopSpotlight() {
    clearTimeout(_spotlightTimer);
    var overlay = document.getElementById("bldSpotlight");
    if (overlay) {
      overlay.hidden = true;
      overlay.setAttribute("aria-hidden", "true");
    }
  }

  function isSpotlightOpen() {
    var overlay = document.getElementById("bldSpotlight");
    return Boolean(overlay && !overlay.hidden);
  }
```

**Find** (inside `startSpotlightTour`):
```js
    var nextBtn = document.getElementById("bldSpotlightNext");
    var skipBtn = document.getElementById("bldSpotlightSkip");
    if (!overlay || !hole || !tip) return;
```
**Replacement code**:
```js
    var nextBtn = document.getElementById("bldSpotlightNext");
    var skipBtn = document.getElementById("bldSpotlightSkip");
    var backBtn = document.getElementById("bldSpotlightBack");
    if (!overlay || !hole || !tip) return;
```

**Find**:
```js
    var index = 0;
    overlay.hidden = false;

    function positionStep() {
      var step = steps[index];
      var target = step.target();
      if (titleEl) titleEl.textContent = step.title;
      if (textEl) textEl.textContent = step.text;
      if (!target) return;
```
**Replacement code**:
```js
    var index = 0;
    overlay.hidden = false;
    overlay.setAttribute("aria-hidden", "false");

    function positionStep() {
      var step = steps[index];
      var target = step.target();
      if (titleEl) titleEl.textContent = step.title;
      if (textEl) textEl.textContent = step.text;
      if (backBtn) backBtn.hidden = index === 0;
      if (nextBtn) {
        nextBtn.textContent = index === steps.length - 1 ? "Done" : "Next";
      }
      if (!target) return;
```

**Find** (the rest of the function, from `function advance() {` to the closing of `startSpotlightTour`):
```js
    function advance() {
      index += 1;
      if (index >= steps.length) {
        stopSpotlight();
        toast("You are ready to go. Have fun building!", "success", 3000);
        return;
      }
      positionStep();
      _spotlightTimer = setTimeout(advance, 5200);
    }

    on(nextBtn, "click", function () {
      clearTimeout(_spotlightTimer);
      advance();
    });
    on(skipBtn, "click", stopSpotlight);

    positionStep();
    _spotlightTimer = setTimeout(advance, 5200);
  }
```
**Replacement code**:
```js
    function advance() {
      index += 1;
      if (index >= steps.length) {
        stopSpotlight();
        toast("You are ready to go. Have fun building!", "success", 3000);
        return;
      }
      positionStep();
    }

    function goBack() {
      if (index === 0) return;
      index -= 1;
      positionStep();
    }

    // Assign (not add) handlers so replaying the tour never stacks duplicates.
    if (nextBtn) nextBtn.onclick = advance;
    if (backBtn) backBtn.onclick = goBack;
    if (skipBtn) skipBtn.onclick = stopSpotlight;

    positionStep();
    if (nextBtn && typeof nextBtn.focus === "function") nextBtn.focus();
  }
```

### 6B. Escape closes the tour instead of leaving the builder

**Find** (start of the global keydown handler):
```js
  function handleGlobalKeydown(e) {
    var colorDrawer = document.getElementById("bldColorDrawer");
```
**Replacement code**:
```js
  function handleGlobalKeydown(e) {
    if (e.key === "Escape" && isSpotlightOpen()) {
      e.preventDefault();
      stopSpotlight();
      return;
    }
    var colorDrawer = document.getElementById("bldColorDrawer");
```

### 6C. Go live counter (add variables and functions, hook into page state)

**Find**:
```js
  function updatePageStateBadge(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug || activePage);
    if (pageSlug !== activePage) return;
```
**Replacement code**:
```js
  // -- "Not live yet" counter on the Go live button -----
  var _serverDraftPages = {};
  var _brandDraftPending = false;

  function countUnpublishedChanges() {
    var counted = {};
    var total = 0;
    Object.keys(pageStates).forEach(function (slug) {
      var st = pageStates[slug];
      if (st.dirty || st.loadedStatus === "draft") {
        counted[slug] = true;
        total += 1;
      }
    });
    Object.keys(_serverDraftPages).forEach(function (slug) {
      if (counted[slug] || !_serverDraftPages[slug]) return;
      var st = pageStates[slug];
      // A page just published in this session is live even if the server
      // status list has not refreshed yet.
      if (st && st.loadedStatus === "published" && !st.dirty) return;
      counted[slug] = true;
      total += 1;
    });
    if (_brandDraftPending) total += 1;
    return total;
  }

  function updateGoLiveCounter() {
    var badge = document.getElementById("tbPublishCount");
    var button = document.getElementById("tbPublish");
    if (!badge || !button) return;
    var total = countUnpublishedChanges();
    badge.hidden = total === 0;
    badge.textContent = String(total);
    badge.setAttribute("aria-label", total + " not live yet");
    button.title =
      total === 0
        ? "Put your changes on the live website"
        : "Put your changes on the live website (" + total + " not live yet)";
  }

  function setBrandDraftPending(value) {
    _brandDraftPending = value === true;
    updateGoLiveCounter();
  }

  function updatePageStateBadge(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug || activePage);
    updateGoLiveCounter();
    if (pageSlug !== activePage) return;
```

**Find** (in `applyPageStatusDots`):
```js
    pages = pages || {};
    Array.prototype.forEach.call(select.options, function (option) {
```
**Replacement code**:
```js
    pages = pages || {};
    _serverDraftPages = {};
    Object.keys(pages).forEach(function (slug) {
      _serverDraftPages[slug] = Boolean(pages[slug] && pages[slug].draft);
    });
    updateGoLiveCounter();
    Array.prototype.forEach.call(select.options, function (option) {
```

### 6D. Interim note when colours are waiting (before the Go live review opens)

**Find** (inside the `#tbPublish` click handler):
```js
      renderGoLiveChecks();
      loadGoLiveCompare(publishPage);
      openBuilderModal(goLiveModal, goLiveConfirm);
      return;
```
**Replacement code**:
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

### 6E. Honest wording for suggestions + checklist (≈ line 7643, 7342–7350)

**Find**:
```js
          toast("AI headline applied!", "success", 2000);
```
**Replacement code**:
```js
          toast("Idea applied. You can edit the text any time.", "success", 2200);
```

**Find** (checklist counter — count only the checklist rows that exist):
```js
      var total = 5;
      var checked = 0;
      for (var i = 1; i <= total; i++) {
        var chk = document.getElementById("chkStep" + i);
        if (chk && chk.checked) checked++;
      }
```
**Replacement code**:
```js
      var total = 0;
      var checked = 0;
      for (var i = 1; i <= 5; i++) {
        var chk = document.getElementById("chkStep" + i);
        if (!chk) continue;
        total++;
        if (chk.checked) checked++;
      }
```
(`checkChecklistStep(3)` calls become harmless because `chkStep3` no longer exists.)

### 6F. Phone preview: stop contacting a third party (≈ lines 4783–4793)

**Find**:
```js
        if (phoneQr) {
          phoneQr.hidden = false;
          if (phoneFallback) phoneFallback.hidden = true;
          phoneQr.onerror = function () {
            phoneQr.hidden = true;
            if (phoneFallback) phoneFallback.hidden = false;
          };
          phoneQr.src =
            "https://api.qrserver.com/v1/create-qr-code/?size=168x168&margin=8&data=" +
            encodeURIComponent(url);
        }
```
**Replacement code**:
```js
        // Round A: no external QR service. The menu item is hidden until the
        // signed draft-preview link ships (Round B). Never send the admin
        // address to a third party.
        if (phoneQr) {
          phoneQr.hidden = true;
          if (phoneFallback) phoneFallback.hidden = false;
        }
```

### 6G. Brand: confirm before logo/favicon go live (≈ line 8378)

**Find**:
```js
    function uploadBranding(field) {
      var input = document.getElementById(
        field === "logo" ? "bldLogoInput" : "bldFaviconInput",
      );
      var file = input && input.files && input.files[0];
      if (!file) return;
```
**Replacement code**:
```js
    function uploadBranding(field) {
      var pickInput = document.getElementById(
        field === "logo" ? "bldLogoInput" : "bldFaviconInput",
      );
      var pickedFile = pickInput && pickInput.files && pickInput.files[0];
      if (!pickedFile) return;
      confirmDialog({
        eye: "Brand",
        title: "Change your live " + (field === "logo" ? "logo" : "favicon") + "?",
        body:
          "This updates your public website right away. It does not wait for Go live.",
        okText: "Yes, update the live site",
        cancelText: "Cancel",
      }).then(function (ok) {
        if (!ok) {
          pickInput.value = "";
          return;
        }
        performBrandingUpload(field);
      });
    }

    function performBrandingUpload(field) {
      var input = document.getElementById(
        field === "logo" ? "bldLogoInput" : "bldFaviconInput",
      );
      var file = input && input.files && input.files[0];
      if (!file) return;
```

### 6H. Brand: private/live messages and the pending flag (≈ lines 8501–8589)

**Find**:
```js
          toast("Color draft saved. Press \u2018Publish Colors\u2019 to apply to the live site.", "info", 5000);
```
**Replacement code**:
```js
          setBrandDraftPending(true);
          toast("Colours saved privately. Press \u2018Make colours live\u2019 when you are ready.", "info", 5000);
```

**Find**:
```js
            toast("Global colors published to the live site.", "success", 4500);
```
**Replacement code**:
```js
            setBrandDraftPending(false);
            toast("Your colours are now live.", "success", 4500);
```

**Find**:
```js
            toast(
              "Color draft discarded. Published colors restored.",
              "success",
              4500,
            );
```
**Replacement code**:
```js
            setBrandDraftPending(false);
            toast(
              "Colour changes discarded. Your live colours are back.",
              "success",
              4500,
            );
```

**Find**:
```js
          toast("Failed to save global colors.", "error");
```
**Replacement code**:
```js
          toast("Your colours could not be saved. Please try again.", "error");
```

**Find**:
```js
              (err && err.message ? err.message : "Failed to publish colors.") +
                " Save draft first then retry.",
```
**Replacement code**:
```js
              (err && err.message ? err.message : "Your colours could not go live.") +
                " Press Save colours first, then try again.",
```

### 6I. Saved sections wording (≈ lines 4580, 4650, 4669)

**Find**: `toast(I18N.t("myblocks.inserted", "Added from My blocks."), "success", 2400);`
**Replacement code**: `toast(I18N.t("myblocks.inserted", "Added from Saved sections."), "success", 2400);`

**Find**: `"Saved to My blocks. Find it in the Add panel on any page.",`
**Replacement code**: `"Section saved. Find it under Saved sections in the Add panel on any page.",`

**Find**: `toast("Removed from My blocks.", "info", 2000);`
**Replacement code**: `toast("Removed from Saved sections.", "info", 2000);`

### 6J. Makeover toast wording (≈ line 7561)

**Find**:
```js
        toast("Makeover applied! Colours updated - save a colour draft to keep them.", "success", 3200);
```
**Replacement code**:
```js
        toast("Makeover applied. Open Brand and press Save colours to keep the new colours.", "success", 3600);
```

**Verification (whole Step 6)**:
```powershell
node --check assets/js/builder/editor-app.js
Select-String -Path assets\js\builder\editor-app.js -Pattern 'setTimeout\(advance|qrserver|AI headline applied|Publish Colors|My blocks|Color draft'
```
Expected: `node --check` exits 0; second command prints nothing. (If `My blocks` appears only inside a `//` comment, leave it.)

---

## STEP 7 — Remaining "area / block / layers" wording sweep

**Context injection**: Vocabulary law for visible text in Simple mode: **Section** = a large strip of the page; **Element** = anything inside a section; **Saved sections** = reusable saved sections; **Page structure** = the Pro outline. Banned in visible Simple-mode text: `area`, `areas`, `block`, `blocks`, `layer`, `layers`, `outline`.

**Action 7.1** — List remaining visible hits:
```powershell
Select-String -Path assets\js\builder\editor-app.js,assets\js\builder\friendly-inspector.js -Pattern '(toast|title|label|placeholder|textContent|innerHTML|body:)[^\n]*\b([Aa]reas?|[Bb]locks?|[Ll]ayers?|[Oo]utline)\b' | ForEach-Object { "$($_.Path | Split-Path -Leaf):$($_.LineNumber): $($_.Line.Trim())" }
```
**Action 7.2** — For every hit that is a user-visible string (shown in a toast, tooltip, label, or message), replace only the word using this table. Do NOT touch: `data-*` attributes, element ids, CSS class names, JS identifiers, GrapesJS API names (`BlockManager`, `getBlocks`, `blocks` property names), `//` comments, or Pro-only text that explicitly says "Pro".

| Visible word | Replace with |
|---|---|
| "area" / "areas" (a page strip) | "section" / "sections" |
| "block" / "blocks" (a page part) | "element" / "elements" (or "section" if it is a whole strip) |
| "layers" | "page structure" |
| "outline" (the panel) | "page structure" |
| "My blocks" | "Saved sections" |

**Action 7.3** — Re-run 7.1. Expected: only non-visible/identifier/comment hits remain.

**Verification**:
```powershell
node --check assets/js/builder/editor-app.js
node --check assets/js/builder/friendly-inspector.js
```
Expected: both exit 0.

---

## STEP 8 — New contract test `tests/theme_builder/round_a_ux_contract_test.js`

**Context injection**: Node CommonJS (same style as `tests/theme_builder/editor_ux_contract_test.js`). It reads source files and asserts strings. Runs from the repo root via `node tests/theme_builder/round_a_ux_contract_test.js`.

**Action**: Create the file with exactly this content:
```js
const fs = require("fs");
const path = require("path");

const root = path.resolve(__dirname, "..", "..");
function read() {
  return fs.readFileSync(path.join.apply(path, [root].concat([].slice.call(arguments))), "utf8");
}

const template = read("core", "temp", "admin", "appearance", "themes-builder.php");
const editor = read("assets", "js", "builder", "editor-app.js");
const inspector = read("assets", "js", "builder", "friendly-inspector.js");
const i18n = read("assets", "js", "builder", "i18n-en.js");
const css = read("assets", "css", "admin", "builder.css");

// Visible text of the template: drop PHP, scripts, styles, comments and tags.
const visibleText = template
  .replace(/<\?php[\s\S]*?\?>/g, " ")
  .replace(/<\?=[\s\S]*?\?>/g, " ")
  .replace(/<script[\s\S]*?<\/script>/gi, " ")
  .replace(/<style[\s\S]*?<\/style>/gi, " ")
  .replace(/<!--[\s\S]*?-->/g, " ")
  .replace(/<[^>]*>/g, " ");
const bannedWords = /\b(areas?|blocks?|layers?|outline)\b/i;
const bannedHits = visibleText
  .split(/\r?\n/)
  .map(function (line) { return line.trim(); })
  .filter(function (line) { return line && bannedWords.test(line) && !/\bPro\b/.test(line); });

const assertions = [
  ["tour has no auto-advance timer", editor.indexOf("setTimeout(advance") === -1],
  ["tour has Back button wired", template.includes('id="bldSpotlightBack"') && editor.includes("backBtn.onclick = goBack")],
  ["Escape closes the tour first", editor.includes('e.key === "Escape" && isSpotlightOpen()')],
  ["no third-party QR service", editor.indexOf("qrserver") === -1],
  ["phone preview menu item is hidden", /id="tbPhonePreview"[^>]*\shidden/.test(template)],
  ["Brand menu duplicate is hidden but bound", /id="tbColorScheme"[^>]*\shidden/.test(template) && editor.includes('getElementById("tbColorScheme")')],
  ["menu is grouped with labels", (template.match(/class="tb-more-menu__label"/g) || []).length >= 5 && css.includes(".tb-more-menu__label")],
  ["Go live counter exists", template.includes('id="tbPublishCount"') && editor.includes("function updateGoLiveCounter") && css.includes(".tb-count")],
  ["counter refreshes from page state and server list", editor.includes("updateGoLiveCounter();\n    if (pageSlug !== activePage) return;") && editor.includes("_serverDraftPages[slug]")],
  ["brand pending flag set and cleared", editor.includes("setBrandDraftPending(true)") && editor.includes("setBrandDraftPending(false)")],
  ["logo/favicon require confirmation", editor.includes("function performBrandingUpload") && editor.includes("Yes, update the live site")],
  ["brand drawer uses plain button names", template.includes("Make colours live") && template.includes("Save colours (private)") && template.includes("Discard colour changes")],
  ["only one primary button in brand drawer", !/id="bldColorApply" class="tb-btn tb-btn--primary"/.test(template)],
  ["writing suggestions are not called AI", inspector.indexOf("AI Suggestions") === -1 && inspector.indexOf("? AI") === -1 && editor.indexOf("AI headline applied") === -1],
  ["suggestions step removed from checklist", template.indexOf('id="chkStep3"') === -1 && editor.includes("if (!chk) continue;")],
  ["i18n has no 'colour draft' wording", i18n.indexOf("colour draft") === -1 && i18n.indexOf("My blocks") === -1],
  ["template visible text avoids banned words (area/block/layer/outline)", bannedHits.length === 0],
];

const failures = assertions.filter(function (a) { return !a[1]; });
assertions.forEach(function (a) { console.log((a[1] ? "PASS" : "FAIL") + ": " + a[0]); });
if (bannedHits.length) {
  console.log("Banned-word lines in template text:\n  " + bannedHits.join("\n  "));
}
if (failures.length) {
  process.exitCode = 1;
} else {
  console.log("round_a_ux_contract_test: PASS");
}
```

**Action 8b** — Register the test in `package.json`. In the `"test:builder:js"` script value, find the exact text `node tests/theme_builder/v6_integrity_contract_test.js` and replace it with:
`node tests/theme_builder/v6_integrity_contract_test.js && node tests/theme_builder/round_a_ux_contract_test.js`

**Verification**:
```powershell
node tests/theme_builder/round_a_ux_contract_test.js
```
Expected: all lines `PASS`, final `round_a_ux_contract_test: PASS`. If the last assertion fails, the script prints the offending template lines; fix each by replacing the visible word per the Step 7 table (only visible text, never ids/classes/attributes), then re-run.

**Existing tests that may need a matching edit** (run `npm run test:builder:js` and fix only the assertion text that references a string you intentionally changed):
- `tests/theme_builder/editor_ux_contract_test.js` — if an assertion checks a removed/renamed string (for example "Page outline", "My blocks", `chkStep3`, or "Export layout"), update that assertion to the new string from this plan. Do not delete assertions; change the expected text.

---

## STEP 9 — Mirror assets and run everything

```powershell
$files = @(
  "js\builder\editor-app.js",
  "js\builder\friendly-inspector.js",
  "js\builder\i18n-en.js",
  "css\admin\builder.css"
)
foreach ($f in $files) {
  $dst = "public\assets\$f"
  New-Item -ItemType Directory -Force -Path (Split-Path $dst) | Out-Null
  Copy-Item "assets\$f" $dst -Force
  $a = (Get-FileHash "assets\$f").Hash
  $b = (Get-FileHash $dst).Hash
  if ($a -eq $b) { Write-Host "MIRROR OK: $f" -ForegroundColor Green } else { Write-Host "MIRROR MISMATCH: $f" -ForegroundColor Red; exit 1 }
}

npm run test:builder:js
npm run test:builder:php
```
**Verification**: every line prints `MIRROR OK`; both npm commands exit 0.

---

## STEP 10 — Manual acceptance (5 minutes, in the browser, DevTools Network tab open, cache disabled)

| # | Do this | Expected |
|---|---|---|
| 1 | Open the builder. Click ⋯. | Menu shows five group labels; no "Brand & colours" or "Preview on your phone" item. |
| 2 | Click **Brand** on the left rail. | Drawer opens; buttons read Save colours (private) · Discard colour changes · Make colours live; only the last is gold. |
| 3 | Change a colour → Save colours (private). | Toast "Colours saved privately…"; Go live shows a badge with `1` or higher. |
| 4 | Press Make colours live. | Toast "Your colours are now live."; badge decreases by one. |
| 5 | Upload a logo. | Confirm dialog "Change your live logo?"; Cancel does nothing; confirm uploads. |
| 6 | Edit a headline. | Badge increases; Save draft → still counted; Go live → badge drops (may take about a second). |
| 7 | Help → Replay the 30-second tour. | Tour waits for Next; Back works; Esc closes the tour and stays in the builder; replaying twice advances one step per click. |
| 8 | Select a text element. | Buttons read "Headline ideas" / "Button text ideas" (no `?`, no "AI"). |
| 9 | Network tab, filter `qrserver`. | Zero requests while using the builder. |
| 10 | Checklist card. | Shows `x/4`; no "writing suggestion" step; phone step reads "Check the phone view" and ticks when Tablet/Mobile is clicked. |

**Known limits (do not "fix" in this round)**: the counter's brand part is session-only (it resets on reload until Round B reads draft state from the server); the Go live review does not yet list colours (interim toast is shown instead); the phone modal markup remains but is unreachable.

---

## Rollback
```powershell
git checkout -- assets/js/builder/editor-app.js assets/js/builder/friendly-inspector.js assets/js/builder/i18n-en.js assets/css/admin/builder.css core/temp/admin/appearance/themes-builder.php package.json
Remove-Item tests\theme_builder\round_a_ux_contract_test.js
```
Then re-run Step 9's mirror loop.
