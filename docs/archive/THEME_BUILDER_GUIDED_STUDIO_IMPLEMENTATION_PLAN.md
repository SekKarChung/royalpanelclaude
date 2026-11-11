# Theme Builder "Guided Studio" — UI/UX Recommendations and Implementation Plan (Round E)

Audience: a "Mini" coding model that executes literally. Project root (all paths are relative to it): `C:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`.
Scope: `/admin/appearance/themes/Perfect/builder` and its files. Goal: a panel owner with no programming knowledge can change text, colours and logo, check the phone view and publish, unaided.

> **Read this first — what this plan does not claim.**
> I could not sign in to the admin, so the "Before" pictures below are earlier audit screenshots (`artifacts/audit2/canvas/*`, `artifacts/live-inspector-final.png`). Designer v2 became the default after those were taken, so the top bar may now be slimmer than the pictures show. Step 0 re-captures the real current screens; where a "Current State" line below disagrees with what you see, the **Find text** (exact source) is what counts, not the picture.
> The "After" pictures are design mockups (HTML rendered to PNG, source: `docs/builder-ux-round-e/mockups.html`), not screenshots of working code.

---

# PART A — Recommendations

## A1. Verdict

Rounds A–D plus the v2 shell already gave this builder plain-language labels, Studio Home, a Look kit, a Go-live review, restore points, roles and a service picker (see `THEME_BUILDER_REDESIGN_IMPLEMENTATION_PLAN.md`). Those are good. What still hurts a beginner is not missing features; it is **five places where the screen makes them work harder than the task needs**:

| # | Evidence (file / screenshot) | What the beginner experiences |
| --- | --- | --- |
| 1 | `friendly-inspector.js` `renderInspector()` builds: identity card → long lock paragraph → breadcrumb → "Edit the whole section" card → one-tap fixes → tabs → **then** the text box. See Before image 2 | They select a headline and the box that changes the headline is below the fold |
| 2 | The only guidance is a grey one-line "Tip" strip (`#canvasGuide`) plus a one-time tour. Nothing walks a person through a *task* | "I want to change my logo" has no step-by-step answer inside the tool |
| 3 | Go-live dialog (`#bldGoLiveModal`) stacks 6 boxes (first-time guide, 3-row summary, list, "includes", check result, before/after frames); the confirm button is at the very bottom of a scrolling card. See Before image 4 | They scroll a wall of text to find the button |
| 4 | `toast()` in `editor-app.js` appends every message to a bottom-right stack; in the audit screenshots two toasts and the "Getting started" chip overlap the Edit panel | Messages pile up over the controls they are using |
| 5 | The canvas injects `content: "Section: " attr(data-bld-label)` (`editor-app.js`, canvas CSS) | A developer word ("Section") on the page, always visible at 60 % opacity |

Plus vocabulary drift: top bar says **Publish** (v2) but the dialog says **Go live** / "Yes, go live"; the left rail says **Site style** while the Look kit is "Look".

## A2. The target experience — "Guided Studio"

![Guided Studio overview](docs/builder-ux-round-e/01-guided-studio-overview.png)

Legend (what each number shows, and whether this plan builds it):

| # | Idea | Built in this plan? |
| --- | --- | --- |
| 1 | One slim top bar with a **Page chip** (name + status), device switch, a save-state chip, Undo/Redo, Preview ▾, one gold **Publish (n)** | **No — Round F** (top-bar restructure touches many ids; see Appendix B) |
| 2 | **Edit panel, action first**: tabs → the text box → quick fixes → "More options" → lock chip | **Yes — Step 2** |
| 3 | **"Need a hand?" Guide me** bar replacing the grey Tip strip | **Yes — Step 5** |
| 4 | Friendly canvas label chip ("Big headline") and the floating toolbar, no developer words | **Yes — Step 3** (label only; toolbar already exists) |
| 5 | Add drawer: "For this page" tab first, compact cards, one gold **+ Add** per card | **No — Round F** |
| 6 | One notice at a time, centred above the bottom bar | **Yes — Step 1** |

## A3. Detailed recommendations

### R1 — Edit panel: do the thing first (Step 2)

![Edit panel before and after](docs/builder-ux-round-e/02-edit-panel-before-after.png)

* **Change:** inside the v2 Edit panel the order becomes: identity header → Words/Look/Show-hide tabs → the open group (text box, link, picture) → one-tap fixes → "Edit the whole section" → breadcrumb → lock chip.
* **How (low risk):** CSS only — make `#friendlyInspector` a column flex container and give each child an `order`. No markup is removed, so every existing handler keeps working.
* **Plus:** shorten the lock paragraph to one sentence ("Part of your theme. You can change its words and look, but it can't be removed.") and shrink it to a pill.
* **Plus:** the empty state loses its 3-step list (it said "Save, then go live", which is wrong now that autosave and Publish exist) and asks one thing: "Click something on the page".
* **Success test:** select a heading, **no scrolling** needed to reach the text box at 1280×800.

### R2 — "Guide me": five task walk-throughs (Step 5)

![Guide me task coach](docs/builder-ux-round-e/03-guide-me-task-coach.png)

* A single bar above the page lists five tasks: **Change my logo & colours · Change some text · Add an announcement · Check on a phone · Publish**.
* Starting one shows *one* instruction, one sentence of help, a progress strip and three buttons: **Show me** (glows the real control), **Skip step**, **Stop**.
* The bar **never blocks** the page. It advances when the person really uses the control (click / typing / file chosen / the next panel appears). It reads the page only; it never edits content or publishes for them.
* It can be hidden for good ("Hide") and brought back from the **⋯ menu → Guide me**.
* Replaces the grey Tip strip while visible. Not shown below 641 px (phone widths are review-only in this builder by design).

### R3 — Publish dialog: one list, one verdict, button always visible (Step 4)

![Publish dialog before and after](docs/builder-ux-round-e/04-publish-dialog-before-after.png)

* Title in v2: **"Publish your changes?"** (classic keeps "Go live…"). One page row instead of three explanatory rows. The first-time guide stays but its wording no longer names a button that has a different label.
* The card becomes a column: header (fixed) · scrolling body · **footer with Keep editing / Publish now (fixed)**. The button can never scroll away.
* Confirm labels follow the mode: v2 "Publish now" / "Publish all N", classic keeps "Yes, go live" / "Yes, make it live" / "Yes, go live with all N".
* **Not built here** (needs server work, listed in Appendix B): per-page change counts ("2 text changes · 1 new area"), per-row "Show me / Leave out", 30-day undo-publish.

### R4 — One notice at a time (Step 1)

* Same message is never shown twice at once; at most **two** notices are visible; a notice with an **Undo** button is never evicted by a plain one.
* The lane moves to bottom-centre, above the breadcrumb bar, so it stops covering the Edit panel. Reduced-motion users get no slide animation.

### R5 — Friendly canvas label (Step 3)

* The label chip appears only on hover or selection (not always), is bigger (12 px), is blue like the selection outline, and shows a pencil instead of the word "Section:".

### R6 — One vocabulary (partly Step 4; rest Appendix B)

| Today | Target (Simple mode) | Where fixed |
| --- | --- | --- |
| "Go live" in dialog, "Publish" in top bar | **Publish** everywhere in v2 | Step 4 |
| "Section: Account Dashboard" on canvas | pencil + name | Step 3 |
| Rail "Site style" vs Look kit "Look" | **Look** | Round F (rail label is asserted by existing tests; change tests and label together) |
| "Add content" rail vs "Add" in help text | **Add** | Round F |

### R7 — Look as a left-hand panel in three questions (Round F)

![Look panel](docs/builder-ux-round-e/05-look-panel-future.png)

Today the Look drawer slides over the Edit panel (see Before image 3). Move it into the left drawer (same slot as Add) so the page is visible beside it, keep the three questions already built (style → main colour/background → fonts and buttons), add **Hold to compare** and a logo row that previews header/tab/phone. Backend already exists (`brand_logo_draft`, `bldColorApply`).

### R8 — Page picker with friendly names and status (Round F)

![Page picker](docs/builder-ux-round-e/06-page-picker-future.png)

Replace the 28-item `<select id="tbPageSelect">` interaction with a card picker (the Pages rail panel `#bldPageNavigator` already lists pages): friendly names, one-line purpose, status shown with **shape + word** (● live / ◐ private changes / ○ never published). Keep the `<select>` in the DOM (hidden) because many scripts read it.

### R9 — Everything else (Appendix B)

Top-bar single row with Page chip, compact Add cards, phone bottom-sheets, per-page change summary, undo-publish.

## A4. How we will know it worked

Use the 8-task script in `THEME_BUILDER_UX_REDESIGN_RECOMMENDATIONS.md` Appendix C with 5 non-technical owners, before and after. Add three Round-E-specific measures:

| Measure | Target |
| --- | --- |
| Select a headline → text box visible without scrolling at 1280×800 | 100 % of element types that have a text box |
| Owner finishes "Change my logo & colours" using Guide me, unaided | ≥ 4 of 5 owners, ≤ 5 minutes |
| Owner finds the Publish confirm button in the dialog on first look | 5 of 5 |

---

# PART B — Implementation plan (for the Mini model)

## Global rules (read before every step)

1. **Match on the Find text, never on line numbers.** Line numbers are hints only. If a Find text matches 0 or 2+ places, stop and report; do not guess.
2. JS in `assets/js/builder/*.js`: **ES5 only** — `var`, `function`, no arrow functions, no `let`/`const`, no template literals, no spread. Double quotes. 2-space indent. ESLint (`npm run lint:builder`) must stay at 0 warnings.
3. PHP/HTML template edits follow the existing style of `core/temp/admin/appearance/themes-builder.php` (4-space PHP indent, 2-space HTML indent). PHP is `C:\xampp\php\php.exe`.
4. **Never rename or delete an existing element `id`.** Only add ids.
5. **Asset mirror law:** edit only `assets/...`. `public/assets/...` and every `*.min.js` are generated by `node build_builder_assets.cjs` in Step 7. Never hand-edit `public/`.
6. All new CSS goes at the **end** of `assets/css/admin/builder.css`, each block under its own `/* ===== Round E / Step N ... ===== */` comment, in step order.
7. **Never click Publish / "Yes, go live" on the real live site while testing.** Use a copy database or fixture (see `tests/theme_builder/reset_perfect_fixture.php`). Never write admin credentials into any file; pass them through environment variables only.
8. Do not touch `smm-blocks.js` (`tests/theme_builder/block_contract_test.php` counts a registry string in it).
9. After each step run its **Verification** lines. If one fails, fix it before moving on.
10. **Line endings: every existing file this plan edits uses Windows CRLF** (`editor-app.js`, `friendly-inspector.js`, `builder.css`, `themes-builder.php`, `build_builder_assets.cjs`, `package.json`). Keep CRLF. The Find/Replace blocks below are written with plain line breaks; when your edit tool matches multi-line text, it must match it with CRLF line breaks, and what you insert must also use CRLF. Any tool is fine as long as the Find matched **exactly once** and Step 7 shows `LF-only lines = 0` for all six files. A test in this repo (`designer_v2_contract_test.js`, "View as selector…") fails if a template line ending is changed to LF. New files you create (`task-coach.js`, the two tests) may use LF.

## Round E scope table

| Step | Change | Files touched |
| --- | --- | --- |
| 0 | Baseline, backup, before-screenshots | none (read-only + copy) |
| 1 | One notice at a time | `assets/js/builder/editor-app.js`, `assets/css/admin/builder.css` |
| 2 | Edit panel: action first, short lock note, simpler empty state | `assets/js/builder/friendly-inspector.js`, `assets/css/admin/builder.css` |
| 3 | Friendly canvas label | `assets/js/builder/editor-app.js` |
| 4 | Publish dialog | `core/temp/admin/appearance/themes-builder.php`, `assets/js/builder/editor-app.js`, `assets/css/admin/builder.css` |
| 5 | Guide me task coach | new `assets/js/builder/task-coach.js`, `core/temp/admin/appearance/themes-builder.php`, `assets/css/admin/builder.css`, `build_builder_assets.cjs` |
| 6 | Tests | new `tests/theme_builder/task_coach_test.js`, new `tests/theme_builder/guided_studio_contract_test.js`, `package.json` |
| 7 | Build, mirror, full regression | generated files only |
| 8 | Browser acceptance and owner test | `docs/builder-ux-round-e/after/*.png` |

Out of scope (do **not** build): top-bar restructure, rail renames, Look-as-left-panel, page-picker cards, compact Add cards, phone bottom sheets, change-summary endpoint, undo-publish, any database migration.

---

## STEP 0 — Baseline, backup, "before" screenshots

### Action 0.1 — Back up the files this round edits
Run in PowerShell from the project root:
```powershell
New-Item -ItemType Directory -Force backups\round-e-pre | Out-Null
$files = @(
  "assets\js\builder\editor-app.js",
  "assets\js\builder\friendly-inspector.js",
  "assets\css\admin\builder.css",
  "core\temp\admin\appearance\themes-builder.php",
  "build_builder_assets.cjs",
  "package.json"
)
foreach ($f in $files) { Copy-Item $f ("backups\round-e-pre\" + ($f -replace '[\\/]', '__')) -Force }
Get-ChildItem backups\round-e-pre | Select-Object Name, Length
```

### Action 0.2 — Baseline test run
```powershell
npm run test:builder:js
$LASTEXITCODE
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\preview_contract_test.php
```
Write down every test that already fails. A failure that exists **before** you edit is not yours; a new one after a step is.

### Action 0.3 — Confirm anchors exist exactly once
Run each command; the expected count is in the comment.
```powershell
(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'var toastWrap = $("#toastWrap");').Count          # 1
(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'el.className = "bld-toast bld-toast--" + kind;').Count # 1
(Select-String -Path assets\js\builder\friendly-inspector.js -SimpleMatch 'Built into your theme').Count               # 1
(Select-String -Path assets\js\builder\friendly-inspector.js -SimpleMatch 'fi-empty__steps').Count                     # 1
(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'content: "Section: " attr(data-bld-label)').Count   # 1
(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'function renderGoLiveList() {').Count              # 1
(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'Yes, go live').Count                               # 3 lines
(Select-String -Path core\temp\admin\appearance\themes-builder.php -SimpleMatch 'id="canvasGuide"').Count              # 1
(Select-String -Path core\temp\admin\appearance\themes-builder.php -SimpleMatch '<!-- Go live review -->').Count       # 1
```
If any count differs, stop and report which one.

### Action 0.4 — "Before" screenshots (optional, needs the owner)
Ask the owner to supply a **test** admin login for a copy/staging site. Do not store it. Then:
```powershell
$env:ADMIN_USER = "<ask the owner>"; $env:ADMIN_PASS = "<ask the owner>"
node tests\theme_builder\make_storage_state.cjs http://127.0.0.1:<port-of-copy-site> .e2e_builder_storage_state.json
```
Open `/admin/appearance/themes/Perfect/builder` with that storage state at 1440×900 and save: `docs/builder-ux-round-e/before/01-home.png` (nothing selected), `02-heading-selected.png`, `03-publish-dialog.png`. Never commit `.e2e_builder_storage_state.json*`.

**Verification (Step 0):**
* `backups\round-e-pre` lists 6 files.
* Every count in 0.3 matches its comment.
* The list of already-failing tests is written in your report.

---

## STEP 1 — One notice at a time

### File: `assets/js/builder/editor-app.js`
Current State: `toast(msg, kind, ttl, action)` creates a `.bld-toast` element and appends it to `#toastWrap` every time. `$` and `$$` are tiny DOM helpers defined just above it.
Context injection (already in scope in this file): `var toastWrap = $("#toastWrap");`, `var $$ = function (s, r) {...}` (returns an array), `function on(el, ev, fn)`.

**Action 1.1** — Find (exactly):
```js
  var toastWrap = $("#toastWrap");
```
Replace with:
```js
  var toastWrap = $("#toastWrap");
  // Round E: show at most this many notices at once.
  var NOTICE_MAX_VISIBLE = 2;
```

**Action 1.2** — Find (exactly, two lines):
```js
    var el = document.createElement("div");
    el.className = "bld-toast bld-toast--" + kind;
```
Replace with:
```js
    // Round E: the same message is never shown twice at the same time.
    var existing = $$(".bld-toast", toastWrap);
    var visible = [];
    for (var n = 0; n < existing.length; n += 1) {
      if (existing[n].classList.contains("is-out")) continue;
      var existingText = existing[n].querySelector("span");
      if (existingText && existingText.textContent === String(msg)) return;
      visible.push(existing[n]);
    }
    // Round E: keep at most NOTICE_MAX_VISIBLE. Evict the oldest notice that
    // has no action button first, so an "Undo" notice is the last to go.
    while (visible.length >= NOTICE_MAX_VISIBLE) {
      var evict = null;
      for (var m = 0; m < visible.length; m += 1) {
        if (!visible[m].querySelector(".bld-toast__action")) {
          evict = visible[m];
          break;
        }
      }
      if (!evict) evict = visible[0];
      visible.splice(visible.indexOf(evict), 1);
      evict.classList.add("is-out");
      (function (node) {
        setTimeout(function () {
          node.parentNode && node.parentNode.removeChild(node);
        }, 240);
      })(evict);
    }
    var el = document.createElement("div");
    el.className = "bld-toast bld-toast--" + kind;
```

### File: `assets/css/admin/builder.css`
Context: existing rules `.bld-toast-wrap` (fixed, bottom-right, `z-index: 99999`) and `.bld-toast` (animation `bld-toast-in`). CSS variables used elsewhere: `--bld-*`.

**Action 1.3** — Append to the **end** of the file:
```css
/* ===== Round E / Step 1: notice lane ===== */
.bld-toast-wrap {
  right: auto;
  left: 50%;
  transform: translateX(-50%);
  bottom: 44px;
  align-items: center;
  max-width: min(520px, calc(100vw - 32px));
}
.bld-toast {
  max-width: 520px;
}
@media (prefers-reduced-motion: reduce) {
  .bld-toast,
  .bld-toast.is-out {
    animation: none;
    opacity: 1;
    transform: none;
  }
  .bld-toast.is-out {
    display: none;
  }
}
```

**Verification (Step 1):**
* `npm run lint:builder` → no output, exit code 0.
* `node --check assets/js/builder/editor-app.js` → no output.
* `(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'NOTICE_MAX_VISIBLE').Count` → `3` (declaration, `while` condition, comment).
* Run `grep`-equivalent: `Select-String -Path tests\theme_builder\*.js -SimpleMatch 'function toast('` → no matches (if matches, update that test to the new body and report).

---

## STEP 2 — Edit panel: action first

### File: `assets/js/builder/friendly-inspector.js`
Current State: `renderInspector()` assembles one HTML string in this order: identity header, base-node lock note, breadcrumbs, notes, "Edit the whole section" link, quick fixes, tabs, groups; it then does `container.innerHTML = html`. `container` is `#friendlyInspector` (see `core/temp/admin/appearance/themes-builder.php`, `<div id="friendlyInspector"></div>`).
Context injection: `escapeHtml(value)` helper, `designerV2Shell()` helper inside `renderInspector`. The empty state is returned early at the top of `renderInspector` when `context.component` is falsy.

**Action 2.1 — shorter lock note.** Find (exactly, three lines):
```js
        "<div><strong>Built into your theme</strong>" +
        "<span>You can change how it looks and, where allowed, its words. " +
        "It cannot be deleted or moved, so the page always keeps working.</span></div>" +
```
Replace with:
```js
        "<div><strong>Part of your theme</strong>" +
        "<span>You can change its words and look, but it can't be removed.</span></div>" +
```

**Action 2.2 — simpler empty state.** Find (exactly, eight lines):
```js
        '<span class="fi-empty__kicker">Nothing selected yet</span>' +
        "<strong>What would you like to change?</strong>" +
        "<span>Click any text, picture, button or section on the page. Its friendly edit tools appear here.</span>" +
        '<ol class="fi-empty__steps">' +
        "<li><span>1</span>Click something on the page</li>" +
        "<li><span>2</span>Change its words or style here</li>" +
        "<li><span>3</span>Save, then go live when ready</li>" +
        "</ol>" +
```
Replace with:
```js
        '<span class="fi-empty__kicker">Nothing selected yet</span>' +
        "<strong>Click something on the page</strong>" +
        "<span>Click a headline, a picture or a button. Its edit tools appear here.</span>" +
```

### File: `assets/css/admin/builder.css`
Context: `.bld-designer-v2` is the class on `#builderShell` (v2 is the default; `?designer=classic` removes it). Existing rules `#friendlyInspector .fi-lock-note` (around line 7778) style the lock note.

**Action 2.3** — Append to the **end** of the file:
```css
/* ===== Round E / Step 2: action-first edit panel ===== */
.bld-designer-v2 #friendlyInspector {
  display: flex;
  flex-direction: column;
}
.bld-designer-v2 #friendlyInspector > * { order: 2; }
.bld-designer-v2 #friendlyInspector > .fi-identity { order: 0; }
.bld-designer-v2 #friendlyInspector > .fi-tabs { order: 1; }
.bld-designer-v2 #friendlyInspector > .fi-group { order: 2; }
.bld-designer-v2 #friendlyInspector > .fi-quickfix-row { order: 3; }
.bld-designer-v2 #friendlyInspector > .fi-section-link { order: 4; }
.bld-designer-v2 #friendlyInspector > .fi-breadcrumbs { order: 5; }
.bld-designer-v2 #friendlyInspector > .fi-note { order: 6; }
.bld-designer-v2 #friendlyInspector > .fi-lock-note { order: 7; }
.bld-designer-v2 #friendlyInspector .fi-lock-note {
  width: fit-content;
  max-width: 100%;
  padding: 6px 12px;
  border-radius: 999px;
  margin-top: 8px;
}
.bld-designer-v2 #friendlyInspector .fi-lock-note > div {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  align-items: baseline;
}
.bld-designer-v2 #friendlyInspector .fi-lock-note span {
  font-size: 12px;
}
```

**Verification (Step 2):**
* `npm run lint:builder` → exit code 0; `node --check assets/js/builder/friendly-inspector.js` → no output.
* `(Select-String -Path assets\js\builder\friendly-inspector.js -SimpleMatch 'fi-empty__steps').Count` → `0`.
* `(Select-String -Path assets\js\builder\friendly-inspector.js -SimpleMatch "can't be removed").Count` → `1`.
* Browser (Step 8): select a heading at 1280×800 → the text box is visible with **no scrolling**; the tabs row is directly under the identity header.

---

## STEP 3 — Friendly canvas label

### File: `assets/js/builder/editor-app.js`
Current State: the canvas stylesheet is built from a JS array of CSS strings. Two entries style the section label: one with `content: "Section: " attr(data-bld-label)` (always visible at `opacity: 0.6`) and one `:hover::before { opacity: 1; }`.
Context injection: strings are single-quoted JS; a CSS escape inside them needs a doubled backslash.

**Action 3.1** — Find (exactly, one line):
```js
        '[data-bld-type="section"]::before { content: "Section: " attr(data-bld-label); position: absolute; top: 0; left: 0; background: rgba(14,165,233,0.85); color: #fff; font-size: 10px; font-weight: 600; padding: 2px 6px; border-radius: 0 0 4px 0; z-index: 99; pointer-events: none; opacity: 0.6; transition: opacity 0.15s ease; }',
```
Replace with (one line):
```js
        '[data-bld-type="section"]::before { content: "\\270E\\00a0 " attr(data-bld-label); position: absolute; top: 0; left: 0; background: #2f6bff; color: #fff; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 0 0 8px 0; z-index: 99; pointer-events: none; opacity: 0; transition: opacity 0.15s ease; }',
```

**Action 3.2** — Find (exactly, one line):
```js
        '[data-bld-type="section"]:hover::before { opacity: 1; }',
```
Replace with:
```js
        '[data-bld-type="section"]:hover::before, [data-bld-type="section"].gjs-selected::before { opacity: 1; }',
```

**Verification (Step 3):**
* `npm run lint:builder` → exit code 0.
* `(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch 'content: "Section: "').Count` → `0`.
* Browser (Step 8): hover a section → blue pencil chip with the area name; move away → no chip; select it → chip stays.

---

## STEP 4 — Publish dialog

### File: `core/temp/admin/appearance/themes-builder.php`
Current State: the dialog sits between the comment lines `<!-- Go live review -->` and `<!-- First successful go-live celebration -->`. Ids used by `editor-app.js` that **must survive**: `bldGoLiveModal`, `bldGoLiveTitle`, `bldGoLiveFirst`, `bldGoLivePage`, `bldGoLiveList`, `bldGoLiveChecks`, `bldGoLiveCompare`, `bldGoLiveCompareGrid`, `bldGoLiveFrameLive`, `bldGoLiveFrameDraft`, `bldGoLiveCompareHint`, `bldGoLiveCancel`, `bldGoLiveConfirm`, and the attribute `data-cmp-device` on the two device buttons.

**Action 4.1 — replace the whole block by marker.** Save this fragment as `tools\_golive_fragment.html` (temporary file):
```html
<div class="bld-modal" id="bldGoLiveModal" role="dialog" aria-modal="true" aria-labelledby="bldGoLiveTitle" aria-hidden="true">
  <div class="bld-modal__card bld-golive-card bld-golive-card--v2">
    <div class="bld-golive-head">
      <span class="bld-golive-pill"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Private changes</span>
      <h2 class="bld-modal__title" id="bldGoLiveTitle">Go live with your changes?</h2>
      <p class="bld-golive-intro">Customers will see them right away. You can go back later from Restore points.</p>
    </div>
    <div class="bld-golive-scroll">
      <div class="bld-golive-firsttime" id="bldGoLiveFirst" hidden>
        <p class="bld-golive-firsttime__title"><i class="fa-solid fa-seedling" aria-hidden="true"></i> Your first time</p>
        <ol class="bld-golive-firsttime__steps">
          <li><strong>Look at the preview</strong><span>Left is the live page; right is your version.</span></li>
          <li><strong>Check the phone view</strong><span>Press "Phone" above the previews to see the small-screen version.</span></li>
          <li><strong>Press the gold button</strong><span>You can go back later - every publish is saved as a restore point.</span></li>
        </ol>
      </div>
      <div class="bld-golive-summary">
        <div class="bld-golive-row">
          <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
          <div><strong>Page: <span id="bldGoLivePage">this page</span></strong><span>Your saved draft replaces the live version.</span></div>
        </div>
      </div>
      <div class="bld-golive-list" id="bldGoLiveList" hidden></div>
      <div class="bld-golive-checks" id="bldGoLiveChecks" aria-live="polite" hidden></div>
      <div class="bld-golive-compare" id="bldGoLiveCompare" hidden>
        <div class="bld-golive-compare__head">
          <span class="bld-golive-compare__title"><i class="fa-regular fa-images" aria-hidden="true"></i> Before / after preview</span>
          <div class="bld-golive-compare__devices" role="group" aria-label="Preview device">
            <button type="button" class="is-active" data-cmp-device="desktop" aria-pressed="true">Desktop</button>
            <button type="button" data-cmp-device="phone" aria-pressed="false">Phone</button>
          </div>
        </div>
        <div class="bld-golive-compare__grid" id="bldGoLiveCompareGrid">
          <figure>
            <figcaption><span class="dot dot--live"></span> Live now</figcaption>
            <div class="bld-golive-frame"><iframe id="bldGoLiveFrameLive" title="How this page looks live right now" tabindex="-1"></iframe></div>
          </figure>
          <figure>
            <figcaption><span class="dot dot--draft"></span> After you publish</figcaption>
            <div class="bld-golive-frame"><iframe id="bldGoLiveFrameDraft" title="How this page will look after publishing" tabindex="-1"></iframe></div>
          </figure>
        </div>
        <p class="bld-golive-compare__hint" id="bldGoLiveCompareHint">Loading the before / after preview&hellip;</p>
      </div>
    </div>
    <div class="bld-modal__actions bld-golive-actions">
      <button type="button" class="tb-btn" id="bldGoLiveCancel">Keep editing</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldGoLiveConfirm">Yes, go live</button>
    </div>
  </div>
</div>

```
Then save this script as `tools\_apply_golive.cjs` and run it with `node tools\_apply_golive.cjs`:
```js
const fs = require("fs");
const target = "core/temp/admin/appearance/themes-builder.php";
const start = "<!-- Go live review -->";
const end = "<!-- First successful go-live celebration -->";
// The template uses CRLF line endings; keep them.
const fragment = fs.readFileSync("tools/_golive_fragment.html", "utf8").replace(/\r?\n/g, "\r\n");
let text = fs.readFileSync(target, "utf8");
const a = text.indexOf(start);
const b = text.indexOf(end);
if (a < 0 || b < 0 || b < a || text.indexOf(start, a + 1) >= 0) {
  console.error("MARKERS_NOT_UNIQUE_OR_MISSING");
  process.exit(1);
}
text = text.slice(0, a + start.length) + "\r\n" + fragment + text.slice(b);
fs.writeFileSync(target, text);
console.log("GOLIVE_BLOCK_REPLACED");
```
Expected output: `GOLIVE_BLOCK_REPLACED`. Then delete both temp files:
```powershell
Remove-Item tools\_golive_fragment.html, tools\_apply_golive.cjs
```

### File: `assets/js/builder/editor-app.js`
Context injection: `isDesignerV2()` is a function declaration near the top of the file (it reads `#builderShell` for `bld-designer-v2`). `confirmBtn` / `goLiveConfirm` are the `#bldGoLiveConfirm` element.

**Action 4.2 — helper.** Find (exactly):
```js
  function renderGoLiveList() {
```
Replace with:
```js
  // Round E: one verb per mode. v2 says "Publish"; the classic builder keeps
  // its original "go live" wording.
  function publishConfirmLabel(count, singleBrand) {
    if (isDesignerV2()) {
      return count > 1 ? "Publish all " + count : "Publish now";
    }
    if (count > 1) return "Yes, go live with all " + count;
    return singleBrand ? "Yes, make it live" : "Yes, go live";
  }

  function renderGoLiveList() {
```

**Action 4.3.** Find (exactly, four lines):
```js
          goLiveConfirm.textContent =
            frozenManifest && !frozenManifest.items.length
              ? "Already live"
              : "Yes, go live";
```
Replace with:
```js
          goLiveConfirm.textContent =
            frozenManifest && !frozenManifest.items.length
              ? "Already live"
              : publishConfirmLabel(1, false);
```

**Action 4.4.** Find (exactly):
```js
      if (confirmBtn && items.length) confirmBtn.textContent = "Yes, go live";
```
Replace with:
```js
      if (confirmBtn && items.length) {
        confirmBtn.textContent = publishConfirmLabel(1, false);
      }
```

**Action 4.5.** Find (exactly, four lines):
```js
      confirmBtn.textContent =
        items.length === 1
          ? "Yes, make it live"
          : "Yes, go live with all " + items.length;
```
Replace with:
```js
      confirmBtn.textContent = publishConfirmLabel(
        items.length,
        items.length === 1,
      );
```

**Action 4.6 — mode-aware title.** Find (exactly, three lines):
```js
          var pageMap = BUILDER_PAGES || {};
          goLivePage.textContent = pageMap[publishPage] || publishPage;
        }
```
Replace with:
```js
          var pageMap = BUILDER_PAGES || {};
          goLivePage.textContent = pageMap[publishPage] || publishPage;
        }
        var goLiveTitle = document.getElementById("bldGoLiveTitle");
        if (goLiveTitle) {
          goLiveTitle.textContent = isDesignerV2()
            ? "Publish your changes?"
            : "Go live with your changes?";
        }
```

### File: `assets/css/admin/builder.css`
Context: existing `.bld-golive-card { width: min(880px, 95vw) !important; max-height: 92vh; overflow-y: auto; }` and `.bld-modal__card` (padding `24px 24px 20px`).

**Action 4.7** — Append to the **end** of the file:
```css
/* ===== Round E / Step 4: publish dialog ===== */
.bld-golive-card.bld-golive-card--v2 {
  width: min(680px, 95vw) !important;
  max-width: 680px !important;
  max-height: min(90vh, 860px);
  padding: 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.bld-golive-card--v2 .bld-golive-head {
  flex: 0 0 auto;
  padding: 20px 24px 4px;
}
.bld-golive-card--v2 .bld-modal__title {
  font-style: normal;
  font-size: 22px;
  margin: 8px 0 4px;
}
.bld-golive-card--v2 .bld-golive-intro {
  margin: 0 0 8px;
}
.bld-golive-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 26px;
  padding: 0 10px;
  border-radius: 999px;
  background: #fff3d9;
  color: #8a5600;
  font: 700 12px/1 system-ui, sans-serif;
}
.bld-golive-card--v2 .bld-golive-scroll {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  padding: 4px 24px 16px;
}
.bld-golive-card--v2 .bld-golive-summary {
  margin-bottom: 12px;
}
.bld-golive-card--v2 .bld-golive-actions {
  flex: 0 0 auto;
  margin: 0;
  padding: 14px 24px;
  border-top: 1px solid var(--bld-line, #e2e5ee);
  background: var(--bld-panel, #fff);
}
.bld-golive-card--v2 .bld-golive-actions .tb-btn {
  min-height: 44px;
}
```

**Verification (Step 4):**
* `node --check assets/js/builder/editor-app.js` → no output; `npm run lint:builder` → exit code 0.
* `(Select-String -Path assets\js\builder\editor-app.js -SimpleMatch '"Yes, go live').Count` → `2` (both inside `publishConfirmLabel`).
* Every id in the Step 4 context list is still present exactly once:
  ```powershell
  "bldGoLiveModal","bldGoLiveTitle","bldGoLiveFirst","bldGoLivePage","bldGoLiveList","bldGoLiveChecks","bldGoLiveCompare","bldGoLiveCompareGrid","bldGoLiveFrameLive","bldGoLiveFrameDraft","bldGoLiveCompareHint","bldGoLiveCancel","bldGoLiveConfirm" | ForEach-Object { "{0} {1}" -f $_, (Select-String -Path core\temp\admin\appearance\themes-builder.php -SimpleMatch ('id="' + $_ + '"')).Count }
  ```
  Every line must end in `1`.
* `C:\xampp\php\php.exe -l core\temp\admin\appearance\themes-builder.php` → `No syntax errors detected`.
* `C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php` → same result as the Step 0 baseline.

---

## STEP 5 — "Guide me" task coach

### File: `assets/js/builder/task-coach.js` (create)
Current State: does not exist.
Context injection: plain browser script loaded with `defer`; no imports. Reads only the page (ids from `themes-builder.php`); never calls the server. `window.localStorage` use is a per-viewer convenience wrapped in try/catch. The file must also load in Node (the test requires it), so the first lines export the task list and return before touching `document`.

**Action 5.1** — create the file with exactly this content:
```js
/**
 * RoyalPanel Theme Builder - "Guide me" task coach (Round E).
 *
 * A slim bar above the page that walks an owner through one task at a time.
 * It highlights the real control and moves on when that control is used. It
 * never edits content, never publishes for the owner and never blocks the
 * page. Designer v2 only (needs #bldCoach and .bld-designer-v2).
 */
/* global module */
(function () {
  "use strict";

  var HIDE_KEY = "royalpanel.builder.coach.hidden.v1";

  // advance: "click" | "input" | "change" | "exists"
  // target:  CSS selector of the control to glow and to wait for (or null)
  var TASKS = [
    {
      id: "look",
      label: "Change my logo & colours",
      doneText: "Done. Your colours are saved as a private change.",
      steps: [
        { text: "Open Look.", hint: "Colours and your logo live here. Click the glowing button on the left.", target: '[data-rail-tab="brand"]', advance: "click" },
        { text: "Pick a colour style you like.", hint: "Click one of the colour styles. The page changes behind it.", target: "#bldColorPresets", advance: "click" },
        { text: "Add your logo (you can skip this).", hint: "Choose a picture file from your computer.", target: "#bldLogoInput", advance: "change" },
        { text: "Save your colours.", hint: "This keeps them as a private change.", target: "#bldColorApply", advance: "click" },
        { text: "Publish when you are ready.", hint: "Customers see your changes only after you publish.", target: "#tbPublish", advance: "click" }
      ]
    },
    {
      id: "text",
      label: "Change some text",
      doneText: "Done. Your words are saved as a private change.",
      steps: [
        { text: "Click the words you want to change.", hint: "Click a headline or a paragraph inside the page preview.", target: null, advance: "exists", exists: "#friendlyInspector .fi-identity" },
        { text: "Type your new words.", hint: "Use the box on the right. The page updates as you type.", target: '#friendlyInspector textarea[data-fi-action="content"]', advance: "input" },
        { text: "Press Done.", hint: "Your change is saved by itself.", target: "#friendlyInspector .fi-identity__done", advance: "click" },
        { text: "Publish when you are ready.", hint: "Customers see your changes only after you publish.", target: "#tbPublish", advance: "click" }
      ]
    },
    {
      id: "announcement",
      label: "Add an announcement",
      doneText: "Done. The new part is on your page. Click its words to change them.",
      steps: [
        { text: "Open Add content.", hint: "Click the glowing button on the left.", target: '[data-rail-tab="add"]', advance: "click" },
        { text: "Type announcement in the search box.", hint: "Ready-made announcements appear below.", target: "#blockSearch", advance: "input" },
        { text: "Press the gold button on the one you like.", hint: "It is added to your page.", target: ".bld-card-add", advance: "click" }
      ]
    },
    {
      id: "phone",
      label: "Check on a phone",
      doneText: "Done. You have checked the phone view.",
      steps: [
        { text: "Press Phone.", hint: "The page shows as it looks on a phone.", target: '[data-device="Mobile"]', advance: "click" },
        { text: "Look around, then press Desktop.", hint: "Scroll the page to see it all.", target: '[data-device="Desktop"]', advance: "click" }
      ]
    },
    {
      id: "publish",
      label: "Publish",
      doneText: "Finished. Look for the green message to see that it worked.",
      steps: [
        { text: "Press Publish.", hint: "A review opens. Nothing is public yet.", target: "#tbPublish", advance: "click" },
        { text: "Check the list, then press the gold button.", hint: "Customers see your changes right away.", target: "#bldGoLiveConfirm", advance: "click" }
      ]
    }
  ];

  var api = { TASKS: TASKS };
  if (typeof module !== "undefined" && module.exports) module.exports = api;
  if (typeof document === "undefined" || typeof window === "undefined") return;

  var host = null;
  var run = { task: null, index: 0, pulse: null, observer: null };

  function qs(selector) {
    if (!selector) return null;
    try {
      return document.querySelector(selector);
    } catch (error) {
      return null;
    }
  }

  function isShown(node) {
    return !!(
      node &&
      (node.offsetWidth || node.offsetHeight || node.getClientRects().length)
    );
  }

  function readHidden() {
    try {
      return window.localStorage.getItem(HIDE_KEY) === "1";
    } catch (error) {
      return false;
    }
  }

  function writeHidden(value) {
    try {
      if (value) window.localStorage.setItem(HIDE_KEY, "1");
      else window.localStorage.removeItem(HIDE_KEY);
    } catch (error) {
      // Per-viewer convenience only; the bar simply shows again next time.
    }
  }

  function make(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  }

  function makeButton(label, attribute, className) {
    var node = make("button", className || "bld-coach__btn", label);
    node.type = "button";
    node.setAttribute(attribute, "1");
    return node;
  }

  function clearPulse() {
    if (run.pulse) {
      run.pulse.classList.remove("bld-coach-pulse");
      run.pulse = null;
    }
  }

  function stopWatching() {
    if (run.observer) {
      run.observer.disconnect();
      run.observer = null;
    }
  }

  function pulse(selector) {
    clearPulse();
    var node = qs(selector);
    var hops = 0;
    while (node && !isShown(node) && hops < 3) {
      node = node.parentElement;
      hops += 1;
    }
    if (!node || !isShown(node)) return;
    node.classList.add("bld-coach-pulse");
    run.pulse = node;
    try {
      node.scrollIntoView({ block: "nearest", inline: "nearest" });
    } catch (error) {
      // Highlight only; scrolling is a bonus.
    }
  }

  function currentStep() {
    return run.task ? run.task.steps[run.index] || null : null;
  }

  function renderIdle() {
    clearPulse();
    stopWatching();
    run.task = null;
    run.index = 0;
    host.className = "bld-coach";
    host.textContent = "";
    host.appendChild(make("strong", "bld-coach__title", "Need a hand?"));
    TASKS.forEach(function (task) {
      var chip = make("button", "bld-coach__chip", task.label);
      chip.type = "button";
      chip.setAttribute("data-coach-start", task.id);
      host.appendChild(chip);
    });
    host.appendChild(makeButton("Hide", "data-coach-hide", "bld-coach__link"));
  }

  function renderDone() {
    clearPulse();
    stopWatching();
    host.className = "bld-coach bld-coach--done";
    host.textContent = "";
    host.appendChild(
      make("strong", "bld-coach__title", run.task ? run.task.doneText : "Done."),
    );
    host.appendChild(makeButton("Do another task", "data-coach-more"));
    host.appendChild(makeButton("Close", "data-coach-hide", "bld-coach__link"));
  }

  function next() {
    run.index += 1;
    if (!run.task || run.index >= run.task.steps.length) renderDone();
    else renderStep();
  }

  function watchFor(selector) {
    function check() {
      if (!qs(selector)) return false;
      stopWatching();
      next();
      return true;
    }
    if (check()) return;
    if (typeof window.MutationObserver !== "function") return;
    run.observer = new window.MutationObserver(function () {
      check();
    });
    run.observer.observe(document.body, { childList: true, subtree: true });
  }

  function renderStep() {
    var step = currentStep();
    if (!step) {
      renderDone();
      return;
    }
    stopWatching();
    host.className = "bld-coach bld-coach--running";
    host.textContent = "";
    host.appendChild(make("span", "bld-coach__num", String(run.index + 1)));
    var copy = make("div", "bld-coach__copy");
    copy.appendChild(make("strong", "bld-coach__step", step.text));
    copy.appendChild(make("span", "bld-coach__hint", step.hint));
    host.appendChild(copy);
    var dots = make("span", "bld-coach__dots");
    dots.setAttribute("aria-hidden", "true");
    run.task.steps.forEach(function (unused, position) {
      var state = "";
      if (position < run.index) state = "is-done";
      else if (position === run.index) state = "is-current";
      dots.appendChild(make("i", state));
    });
    host.appendChild(dots);
    host.appendChild(makeButton("Show me", "data-coach-show"));
    host.appendChild(makeButton("Skip step", "data-coach-next"));
    host.appendChild(makeButton("Stop", "data-coach-stop"));
    pulse(step.target);
    if (step.advance === "exists") watchFor(step.exists);
  }

  function start(id) {
    if (!host) return false;
    var found = null;
    TASKS.forEach(function (task) {
      if (task.id === id) found = task;
    });
    if (!found) return false;
    run.task = found;
    run.index = 0;
    host.hidden = false;
    renderStep();
    return true;
  }

  function stop() {
    if (host) renderIdle();
  }

  function show() {
    if (!host) return;
    writeHidden(false);
    host.hidden = false;
    renderIdle();
  }

  function hide() {
    if (!host) return;
    clearPulse();
    stopWatching();
    writeHidden(true);
    host.hidden = true;
  }

  function onHostClick(event) {
    var target = event.target;
    var button =
      target && target.closest ? target.closest("button") : null;
    if (!button || !host.contains(button)) return;
    if (button.hasAttribute("data-coach-start")) {
      start(button.getAttribute("data-coach-start"));
    } else if (button.hasAttribute("data-coach-show")) {
      var step = currentStep();
      if (step) pulse(step.target);
    } else if (button.hasAttribute("data-coach-next")) {
      next();
    } else if (
      button.hasAttribute("data-coach-stop") ||
      button.hasAttribute("data-coach-more")
    ) {
      stop();
    } else if (button.hasAttribute("data-coach-hide")) {
      hide();
    }
  }

  function onPageEvent(event) {
    var step = currentStep();
    if (!step || !run.task || host.hidden) return;
    if (step.advance !== event.type || !step.target) return;
    var node = event.target;
    if (!node || !node.closest) return;
    var hit = false;
    try {
      hit = !!node.closest(step.target);
    } catch (error) {
      hit = false;
    }
    if (!hit) return;
    var at = run.index;
    var task = run.task;
    window.setTimeout(function () {
      // Let the editor react first; ignore if the owner already moved on.
      if (run.task === task && run.index === at) next();
    }, 150);
  }

  function init() {
    host = document.getElementById("bldCoach");
    var shell = document.getElementById("builderShell");
    if (!host || !shell || !shell.classList.contains("bld-designer-v2")) {
      host = null;
      return;
    }
    host.setAttribute("aria-live", "polite");
    host.addEventListener("click", onHostClick, false);
    document.addEventListener("click", onPageEvent, true);
    document.addEventListener("input", onPageEvent, true);
    document.addEventListener("change", onPageEvent, true);
    var menuItem = document.getElementById("tbGuideMe");
    if (menuItem) menuItem.addEventListener("click", show, false);
    if (readHidden()) {
      host.hidden = true;
    } else {
      host.hidden = false;
      renderIdle();
    }
  }

  api.start = start;
  api.stop = stop;
  api.show = show;
  api.hide = hide;
  window.BuilderTaskCoach = api;

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init, false);
  } else {
    init();
  }
})();
```

### File: `core/temp/admin/appearance/themes-builder.php`
Current State: `<main class="builder-canvas" data-device="desktop">` starts with the grey tip strip `<div class="canvas-guide" id="canvasGuide" role="status">`. The ⋯ menu has a `tbHelp` item. Scripts are loaded with `<script defer src="<?= $builderScriptVersion("assets/js/builder/...") ?>"></script>`; `editor-app.js` is the last one.

**Action 5.2 — coach host.** Find (exactly, one line):
```php
      <div class="canvas-guide" id="canvasGuide" role="status">
```
Replace with:
```php
      <div class="bld-coach" id="bldCoach" role="region" aria-label="Guide me" hidden></div>
      <div class="canvas-guide" id="canvasGuide" role="status">
```

**Action 5.3 — ⋯ menu item.** Find (exactly, the start of the line):
```php
          <button type="button" id="tbHelp" role="menuitem">
```
Replace with:
```php
          <button type="button" id="tbGuideMe" role="menuitem"><i class="fa-solid fa-compass" aria-hidden="true"></i><span><strong>Guide me</strong><small>Step-by-step help for common tasks</small></span></button>
          <button type="button" id="tbHelp" role="menuitem">
```

**Action 5.4 — script tag.** Find (exactly, one line):
```php
<script defer src="<?= $builderScriptVersion("assets/js/builder/editor-app.js") ?>"></script>
```
Replace with:
```php
<script defer src="<?= $builderScriptVersion("assets/js/builder/task-coach.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/editor-app.js") ?>"></script>
```

### File: `build_builder_assets.cjs`
Current State: a `FILES` array lists every builder script that gets minified and mirrored to `public/`.

**Action 5.5.** Find (exactly):
```js
  "assets/js/builder/telemetry.js",
```
Replace with:
```js
  "assets/js/builder/telemetry.js",
  "assets/js/builder/task-coach.js",
```

### File: `assets/css/admin/builder.css`
Context: `.canvas-guide` is the existing tip strip; tokens `--bld-panel-2`, `--bld-line`, `--bld-fg`, `--bld-amber` exist (fallbacks are given anyway).

**Action 5.6** — Append to the **end** of the file:
```css
/* ===== Round E / Step 5: Guide me ===== */
.bld-coach { display: none; }
.bld-designer-v2 .bld-coach:not([hidden]) {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0 0 10px;
  padding: 9px 12px;
  background: var(--bld-panel-2, #fff);
  border: 1px solid var(--bld-line, #e2e5ee);
  border-radius: 12px;
  color: var(--bld-fg, #1c2333);
  font: 600 13px/1.4 system-ui, sans-serif;
}
.bld-designer-v2 .bld-coach--running { border-color: var(--bld-amber, #f5a524); }
.bld-designer-v2 .bld-coach--done { border-color: #1b9a62; }
.bld-designer-v2 #bldCoach:not([hidden]) + .canvas-guide { display: none; }
.builder-shell:not(.bld-designer-v2) #tbGuideMe { display: none; }
.bld-coach__title { font-size: 13px; }
.bld-coach__chip,
.bld-coach__btn {
  min-height: 36px;
  padding: 0 12px;
  border-radius: 999px;
  border: 1px solid var(--bld-line, #e2e5ee);
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 12.5px;
  cursor: pointer;
}
.bld-coach__chip:hover,
.bld-coach__btn:hover { border-color: var(--bld-amber, #f5a524); }
.bld-coach__link {
  margin-left: auto;
  min-height: 36px;
  padding: 0 8px;
  border: 0;
  background: transparent;
  color: inherit;
  opacity: 0.7;
  font: inherit;
  font-size: 12px;
  text-decoration: underline;
  cursor: pointer;
}
.bld-coach__num {
  flex: 0 0 auto;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  background: var(--bld-amber, #f5a524);
  color: #2d1c00;
  font-weight: 800;
  font-size: 12px;
}
.bld-coach__copy { display: grid; gap: 1px; flex: 1 1 260px; min-width: 0; }
.bld-coach__step { font-size: 14px; }
.bld-coach__hint { font-weight: 500; font-size: 12.5px; opacity: 0.75; }
.bld-coach__dots { display: inline-flex; gap: 4px; }
.bld-coach__dots i { width: 22px; height: 6px; border-radius: 3px; background: var(--bld-line, #e2e5ee); }
.bld-coach__dots i.is-done { background: #1b9a62; }
.bld-coach__dots i.is-current { background: var(--bld-amber, #f5a524); }
.bld-coach-pulse {
  outline: 3px solid var(--bld-amber, #f5a524) !important;
  outline-offset: 3px;
  border-radius: 12px;
  box-shadow: 0 0 0 7px rgba(245, 165, 36, 0.25) !important;
  animation: bld-coach-glow 1.6s ease-in-out infinite;
}
@keyframes bld-coach-glow {
  50% { box-shadow: 0 0 0 11px rgba(245, 165, 36, 0.08); }
}
@media (prefers-reduced-motion: reduce) {
  .bld-coach-pulse { animation: none; }
}
@media (max-width: 640px) {
  .bld-coach { display: none !important; }
}
```

**Verification (Step 5):**
* `node --check assets/js/builder/task-coach.js` → no output. `npm run lint:builder` → exit code 0 (0 warnings; `module` is declared by the `/* global module */` comment).
* `node -e "const c=require('./assets/js/builder/task-coach.js'); console.log(c.TASKS.length, c.TASKS.map(t=>t.id).join(','))"` → `5 look,text,announcement,phone,publish`.
* `C:\xampp\php\php.exe -l core\temp\admin\appearance\themes-builder.php` → `No syntax errors detected`.
* `(Select-String -Path core\temp\admin\appearance\themes-builder.php -SimpleMatch 'id="bldCoach"').Count` → `1`; same command with `id="tbGuideMe"` → `1`; with `task-coach.js` → `1`.

---

## STEP 6 — Tests

### File: `tests/theme_builder/task_coach_test.js` (create)
Context injection: Node, CommonJS, no dependencies. Mirrors the style of `designer_v2_contract_test.js` (a list of `[name, boolean]` assertions).

**Action 6.1** — create with exactly:
```js
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const coach = require("../../assets/js/builder/task-coach.js");
const template = read("core/temp/admin/appearance/themes-builder.php");
const editor = read("assets/js/builder/editor-app.js");
const tasks = coach.TASKS;
const ADVANCE = ["click", "input", "change", "exists"];
const BANNED = /\b(section|component|node|selector|css|html|checksum|slug|json|token|dom)\b/i;

function everyStep(test) {
  return tasks.every(function (task) {
    return task.steps.every(function (step) {
      return test(step, task);
    });
  });
}

// "#someId ..." or '[data-rail-tab="x"]' targets must exist in the template.
function targetKnown(selector) {
  if (!selector) return true;
  const idMatch = /^#([A-Za-z0-9_-]+)/.exec(selector);
  if (idMatch) {
    return template.includes('id="' + idMatch[1] + '"') || editor.includes('"' + idMatch[1] + '"');
  }
  const rail = /^\[data-rail-tab="([a-z]+)"\]$/.exec(selector);
  if (rail) return template.includes('data-rail-tab="' + rail[1] + '"');
  const device = /^\[data-device="([A-Za-z]+)"\]$/.exec(selector);
  if (device) return template.includes('data-device="' + device[1] + '"');
  return selector === ".bld-card-add" ? editor.includes('"bld-card-add"') : false;
}

const assertions = [
  ["five tasks in the agreed order", tasks.map(function (t) { return t.id; }).join(",") === "look,text,announcement,phone,publish"],
  ["every task has 2 to 5 steps", tasks.every(function (t) { return t.steps.length >= 2 && t.steps.length <= 5; })],
  ["every step has short text and hint", everyStep(function (s) { return s.text.length > 0 && s.text.length <= 90 && s.hint.length > 0 && s.hint.length <= 120; })],
  ["every step uses a known advance type", everyStep(function (s) { return ADVANCE.indexOf(s.advance) !== -1; })],
  ["exists steps name the selector to wait for", everyStep(function (s) { return s.advance !== "exists" || typeof s.exists === "string"; })],
  ["non-exists steps have a target", everyStep(function (s) { return s.advance === "exists" || typeof s.target === "string"; })],
  ["every target exists in the template or editor", everyStep(function (s) { return targetKnown(s.target) && (s.advance !== "exists" || targetKnown(s.exists) || /^#friendlyInspector/.test(s.exists)); })],
  ["no developer words in labels, text, hints or done text", tasks.every(function (t) { return !BANNED.test(t.label) && !BANNED.test(t.doneText) && t.steps.every(function (s) { return !BANNED.test(s.text) && !BANNED.test(s.hint); }); })],
  ["task labels are unique", new Set(tasks.map(function (t) { return t.label; })).size === tasks.length],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) console.log("PASS " + item[0]);
  else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("task_coach_test: " + failed + " failed");
  process.exit(1);
}
console.log("task_coach_test: all " + assertions.length + " checks passed");
```

### File: `tests/theme_builder/guided_studio_contract_test.js` (create)
**Action 6.2** — create with exactly:
```js
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const inspector = read("assets/js/builder/friendly-inspector.js");
const template = read("core/temp/admin/appearance/themes-builder.php");
const css = read("assets/css/admin/builder.css");
const build = read("build_builder_assets.cjs");
const pkg = read("package.json");

const GO_LIVE_IDS = [
  "bldGoLiveModal", "bldGoLiveTitle", "bldGoLiveFirst", "bldGoLivePage",
  "bldGoLiveList", "bldGoLiveChecks", "bldGoLiveCompare", "bldGoLiveCompareGrid",
  "bldGoLiveFrameLive", "bldGoLiveFrameDraft", "bldGoLiveCompareHint",
  "bldGoLiveCancel", "bldGoLiveConfirm",
];

function count(text, needle) {
  return text.split(needle).length - 1;
}

const assertions = [
  ["Step 1: duplicate and overflow notices are limited", editor.includes("var NOTICE_MAX_VISIBLE = 2;") && editor.includes("existingText.textContent === String(msg)")],
  ["Step 1: notice lane CSS is centred and honours reduced motion", css.includes("Round E / Step 1: notice lane") && css.includes("bottom: 44px;")],
  ["Step 2: edit panel reorder CSS exists", css.includes("Round E / Step 2: action-first edit panel") && css.includes("#friendlyInspector > .fi-tabs { order: 1; }")],
  ["Step 2: lock note is one short sentence", inspector.includes("You can change its words and look, but it can't be removed.") && !inspector.includes("It cannot be deleted or moved")],
  ["Step 2: empty state no longer lists steps", inspector.includes("<strong>Click something on the page</strong>") && !inspector.includes("fi-empty__steps")],
  ["Step 3: canvas label has no developer word", !editor.includes('content: "Section: "') && editor.includes('content: "\\\\270E')],
  ["Step 3: label shows on hover and selection only", editor.includes(".gjs-selected::before { opacity: 1; }")],
  ["Step 4: dialog uses the v2 card and keeps every id exactly once", template.includes("bld-golive-card--v2") && GO_LIVE_IDS.every(function (id) { return count(template, 'id="' + id + '"') === 1; })],
  ["Step 4: confirm label comes from one helper", editor.includes("function publishConfirmLabel(count, singleBrand)") && count(editor, '"Yes, go live') === 2],
  ["Step 4: title follows the mode", editor.includes('"Publish your changes?"') && editor.includes('"Go live with your changes?"')],
  ["Step 4: footer stays visible", css.includes("Round E / Step 4: publish dialog") && css.includes(".bld-golive-card--v2 .bld-golive-actions")],
  ["Step 5: coach host, menu item and script are in the template", template.includes('id="bldCoach"') && template.includes('id="tbGuideMe"') && template.includes("assets/js/builder/task-coach.js")],
  ["Step 5: coach is built and minified with the other scripts", build.includes('"assets/js/builder/task-coach.js"')],
  ["Step 5: glow animation respects reduced motion", css.includes(".bld-coach-pulse") && css.includes("@media (prefers-reduced-motion: reduce)")],
  ["Step 6: both new tests run in test:builder:js", pkg.includes("node tests/theme_builder/task_coach_test.js") && pkg.includes("node tests/theme_builder/guided_studio_contract_test.js")],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) console.log("PASS " + item[0]);
  else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("guided_studio_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("guided_studio_contract_test: all " + assertions.length + " checks passed");
```

### File: `package.json`
Current State: the `test:builder:js` script ends with `... && node tests/theme_builder/designer_v2_contract_test.js",`.

**Action 6.3.** Find (exactly):
```
node tests/theme_builder/designer_v2_contract_test.js",
```
Replace with:
```
node tests/theme_builder/designer_v2_contract_test.js && node --check assets/js/builder/task-coach.js && node tests/theme_builder/task_coach_test.js && node tests/theme_builder/guided_studio_contract_test.js",
```

**Verification (Step 6):**
* `node tests/theme_builder/task_coach_test.js` → ends with `task_coach_test: all 9 checks passed`.
* `node tests/theme_builder/guided_studio_contract_test.js` → ends with `guided_studio_contract_test: all 15 checks passed`.
* If a check fails, the **code** is wrong (re-do the step named in the check); do not weaken the test.

---

## STEP 7 — Build, mirror, full regression

**Action 7.1**
```powershell
npm run build:builder
node build_builder_assets.cjs --check
```
**Action 7.2 — mirror proof** (public copies equal the source):
```powershell
foreach ($f in "editor-app","friendly-inspector","task-coach") {
  $a = (Get-FileHash "assets\js\builder\$f.js").Hash
  $b = (Get-FileHash "public\assets\js\builder\$f.js").Hash
  "{0}: {1}" -f $f, ($a -eq $b)
}
(Get-FileHash assets\css\admin\builder.css).Hash -eq (Get-FileHash public\assets\css\admin\builder.css).Hash
Test-Path assets\js\builder\task-coach.min.js, public\assets\js\builder\task-coach.min.js
```
**Action 7.2b — line-ending proof** (rule 10):
```powershell
foreach ($f in "assets\js\builder\editor-app.js","assets\js\builder\friendly-inspector.js","assets\css\admin\builder.css","core\temp\admin\appearance\themes-builder.php","build_builder_assets.cjs","package.json") {
  $t = [IO.File]::ReadAllText((Resolve-Path $f))
  "{0}: LF-only lines = {1}" -f $f, ([regex]::Matches($t, "(?<!\r)\n")).Count
}
```
**Action 7.3 — full regression**
```powershell
npm run test:builder:js
$LASTEXITCODE
C:\xampp\php\php.exe tests\theme_builder\validator_test.php
C:\xampp\php\php.exe tests\theme_builder\template_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\endpoint_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\block_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\preview_contract_test.php
C:\xampp\php\php.exe tests\theme_builder\preview_link_contract_test.php
```

**Verification (Step 7):**
* `node build_builder_assets.cjs --check` exits 0.
* All mirror lines print `True`.
* All six lines from Action 7.2b end in `LF-only lines = 0`.
* `npm run test:builder:js` exits 0 and its output now includes `task_coach_test: all 9 checks passed` and `guided_studio_contract_test: all 15 checks passed`.
* The PHP suites give the same pass/fail result as the Step 0 baseline (no new failures).

---

## STEP 8 — Browser acceptance (on a copy/staging site, never the live data)

Setup: start the copy site, create the storage state as in Action 0.4 (environment variables only), open `/admin/appearance/themes/Perfect/builder` at **1280×800**.

| # | Do this | Expected |
| --- | --- | --- |
| 8.1 | Click a heading on the page | Edit panel shows header, tabs, **the text box without scrolling**, then quick fixes. Lock chip is one line. |
| 8.2 | Click empty space so nothing is selected | Panel says "Click something on the page" with no numbered list |
| 8.3 | Hover a section, then select it | Blue pencil chip with the area name only on hover/selected; no word "Section:" |
| 8.4 | Trigger two saves/notices quickly (e.g. edit text twice) | At most two notices, centred above the bottom bar, same text never twice |
| 8.5 | Press the top-bar Publish | Dialog title "Publish your changes?", one page row, buttons "Keep editing" and "Publish now" visible without scrolling. **Press Keep editing** (do not publish on live). |
| 8.6 | Open the same dialog in `?designer=classic` | Title "Go live with your changes?", button "Yes, go live" |
| 8.7 | Look above the page | "Need a hand?" bar with 5 task chips; the grey Tip strip is hidden |
| 8.8 | Start **Change some text** | Step 1 waits; click a heading → step 2 shows and the text box glows; type → step 3; **Done** glows |
| 8.9 | Start **Check on a phone**, press Phone, then Desktop | Each step ticks by itself; finish message appears |
| 8.10 | Press **Hide**, reload, then ⋯ → **Guide me** | Bar stays hidden after reload; the menu item brings it back |
| 8.11 | Open at 768 px and 1024 px | Bar fits; nothing overlaps the bottom tab bar |
| 8.12 | OS "reduce motion" on | No glow animation, no toast slide |

Save screenshots to `docs/builder-ux-round-e/after/` (`01-heading-selected.png`, `02-publish-dialog.png`, `03-guide-me-running.png`) and compare with the mockups.

**Owner test (5 non-technical owners, same script as before):** "Change your logo and colours", "Change the big headline", "Add an announcement", "See it on a phone", "Make it live" (on a copy). Record success, time, hesitation points. Targets: see A4.

---

## Rollback
```powershell
Copy-Item backups\round-e-pre\assets__js__builder__editor-app.js assets\js\builder\editor-app.js -Force
Copy-Item backups\round-e-pre\assets__js__builder__friendly-inspector.js assets\js\builder\friendly-inspector.js -Force
Copy-Item backups\round-e-pre\assets__css__admin__builder.css assets\css\admin\builder.css -Force
Copy-Item backups\round-e-pre\core__temp__admin__appearance__themes-builder.php core\temp\admin\appearance\themes-builder.php -Force
Copy-Item backups\round-e-pre\build_builder_assets.cjs build_builder_assets.cjs -Force
Copy-Item backups\round-e-pre\package.json package.json -Force
Remove-Item assets\js\builder\task-coach*.js, public\assets\js\builder\task-coach*.js, tests\theme_builder\task_coach_test.js, tests\theme_builder\guided_studio_contract_test.js
npm run build:builder
```

---

# Appendix A — Files touched, at a glance

| File | Steps |
| --- | --- |
| `assets/js/builder/editor-app.js` | 1, 3, 4 |
| `assets/js/builder/friendly-inspector.js` | 2 |
| `assets/js/builder/task-coach.js` (new) | 5 |
| `assets/css/admin/builder.css` | 1, 2, 4, 5 |
| `core/temp/admin/appearance/themes-builder.php` | 4, 5 |
| `build_builder_assets.cjs` | 5 |
| `package.json` | 6 |
| `tests/theme_builder/task_coach_test.js`, `guided_studio_contract_test.js` (new) | 6 |
| generated: `*.min.js`, `public/assets/**` | 7 |

No database migration, no PHP endpoint change, no change to saved page data.

# Appendix B — Later rounds (designed, not planned in detail here)

| Round | Idea | Picture | Why it waits | First files to read |
| --- | --- | --- | --- | --- |
| F1 | Single-row top bar with Page chip; Settings (⚙) menu takes mode pill, theme toggle, search, more | image 1 (1) | Many scripts and tests read `tbPageSelect`, `tbModeToggle`, `tbMore*`; keep ids, move DOM | `themes-builder.php` header, `builder.css` `.builder-topbar` |
| F2 | Look as left drawer, "Hold to compare" | image 5 | Moves `#bldColorDrawer` markup; brand tests assert ids | `themes-builder.php` ~line 725, `editor-app.js` brand drawer |
| F3 | Page picker cards | image 6 | `#tbPageSelect` stays as hidden source of truth | `#bldPageNavigator`, `#bldPageList` |
| F4 | Compact Add cards with "For this page" first | image 1 (5) | `section-library.js` card renderer (`bld-card-add`) and 4 spec files assert card text | `editor-app.js` ~line 7025 |
| F5 | Per-page change summary + "Show me / Leave out" in Publish; undo-publish | image 4 (right) | Needs server summary endpoint in `appearance_builder.php` | `pages-status`, `loadGoLiveCompare` |
| F6 | Rail renames (Site style → Look, Add content → Add) | R6 | Update label **and** the tests that assert it together | `themes-builder.php` rail, `round_*_ux_contract_test.js` |
| F7 | Phone bottom-sheet editing | — | Phone is review-only by design; needs a product decision | `.bld-too-small`, media queries |
