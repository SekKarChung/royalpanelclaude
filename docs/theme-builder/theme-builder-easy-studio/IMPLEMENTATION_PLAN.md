# Perfect theme builder: Easy Studio UI/UX recommendation and implementation plan

Route: `/admin/appearance/themes/Perfect/builder`
Application root (all paths below are relative to it): `C:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`
Executor: Mini Codex. Follow Part 2 in order. Part 1 explains why and does not require any edits.

---

# Part 1: Design recommendation

## 1.1 Who this is for

The person using this screen owns or runs an SMM panel. They know their business. They do not know HTML, CSS, or what "viewport" means. They want to change a logo, a headline, colours, or add a promotion, and they are afraid of breaking the live site.

Every design decision below serves three questions the user must be able to answer at any moment:

1. What am I editing right now?
2. Is it saved, and can customers see it?
3. What do I press next?

## 1.2 Findings in the current builder

The guided workspace from 2026-11-10 already fixed a lot: competing tips are hidden, the page outline exists, and the save status is plain language. The problems below remain.

| # | Problem | Evidence | Effect on a non-technical user |
|---|---|---|---|
| 1 | The top bar is two rows and holds 15 controls plus two status labels | `core/temp/admin/appearance/themes-builder.php` lines 331-492 | Save, publish and device controls compete. About 120 px of canvas height is lost. |
| 2 | Page selection is a native list of 30+ options, while a better Pages panel already exists | `themes-builder.php:425`, `assets/js/builder/editor-app.js:11712` | Two ways to do one job. The native list has no search and marks drafts with a bare `*`. |
| 3 | Home stacks 11 blocks in a single column | `themes-builder.php:244-327` | The user must scroll to reach "What would you like to do?", the most important part of the screen. |
| 4 | Add panel header takes about 300 px, so only 2 section cards are visible | `themes-builder.php:524-559`, chips forced to 44 px and wrapped at `assets/css/admin/builder.css:8751-8760`, card media 118 px at `builder.css:7310` | Browsing ready-made sections is slow. |
| 5 | Edit panel repeats itself: eyebrow, title, description, scope box, action row, and then the floating toolbar has the same actions | `themes-builder.php:699-722` | The actual fields start far down the panel. Duplicate buttons look like different features. |
| 6 | The floating canvas toolbar is icon-only and has no way to swap a section's design | `themes-builder.php:672-680` | Users guess what icons do. "Replace" exists only in the panel's small icon row. |
| 7 | Site style drawer is 260 px wide, puts logo last, and shows up to 5 footer actions | `builder.css:1463`, `themes-builder.php:841-849` | The most common task (logo) is at the bottom of a narrow scroll. |
| 8 | Wrong instructions are displayed after saving site style | `editor-app.js:14121` says to press "Make colours live", but that button is hidden at `builder.css:8631` | The user looks for a button that does not exist. |
| 9 | "Go live", "Publish", "Make colours live" are used for the same action; "Brand", "Look", "Site style" for another | Help text at `themes-builder.php:1214-1234`, messages at `editor-app.js:2462`, `2561`, `9246`, `9822` | Help tells people to open a "Brand" tab that is not on the screen. |
| 10 | Page makeover shows all 4 questions at once and its description is wrong | `themes-builder.php:1039` says only colours change; step 4 of the same dialog can replace the page | A false safety promise right before a destructive option. |
| 11 | Publish review rules never apply | `.bld-guided #bldGoLiveModal ...` at `builder.css:8634-8770` targets a modal that sits outside `.bld-guided` (`themes-builder.php:869` closes the shell before line 954) | The redundant summary still shows and the previews stay 250 px high. |
| 12 | Picture editing leads with "Picture link (URL)" | `assets/js/builder/friendly-inspector.js:2694` | Non-technical users do not have image URLs. They have files. |
| 13 | "View as new customer" is built but can never be seen | `#bldViewAs` at `themes-builder.php:458` is hidden by `.tb-audience-select { display: none }` at `builder.css:6106`, and only the audience control is ever shown | A finished, useful preview feature is unreachable. |
| 14 | Canvas footer uses developer words in monospace uppercase: "VIEWPORT", "THEME", "ZOOM" | `themes-builder.php:691-693`, `builder.css:1067` | Noise with no action attached. |

## 1.3 Design principles

1. **One task, one place.** Each job has one primary control. Secondary paths are removed from view or moved to the ⋯ menu.
2. **Show the result, hide the machinery.** Say "Copy", "Swap design", "Site style". Never "component", "viewport", "CSS".
3. **Always answer "is it safe?"** One status line says whether work is saved and whether customers can see it.
4. **Common first.** Logo before colours. Upload before URL. Ready-made before custom.
5. **Canvas gets the space.** Every pixel of chrome must earn its place.
6. **Reversible by default.** Undo stays one click away. Restore points are promised and easy to find.

## 1.4 Vocabulary (use these words only)

| Concept | Use | Do not use |
|---|---|---|
| Put changes on the live site | Publish, Review & publish | Go live, Make colours live, Push |
| Colours, fonts, buttons, logo for the entire site | Site style | Brand, Look, Brand & colours, Theme |
| Saved but not visible to customers | Saved privately | Draft saved, Pending |
| A large part of a page | Section | Block, Component, Element |
| Earlier published copy | Restore point | Version History, Revision |
| Left-hand panel for new content | Add | Add content, Build your page, Blocks |
| Leave the builder | Exit | Back to themes |

## 1.5 New design, screen by screen

Red numbers on the images match the numbered notes. All mockups are in `docs/theme-builder-easy-studio/images/`. The source is `docs/theme-builder-easy-studio/mockups.html`.

### Editor workspace

![Easy Studio editor workspace](images/01-editor-workspace.png)

1. **Page button.** A single button shows the current page and a status dot. It opens the Pages panel, which already has search and grouped lists. The native list stays in the DOM, visually hidden, for existing logic.
2. **One-row top bar.** Panel toggles and device preview move into the same row as save and publish. The canvas gains about 56 px of height.
3. **One status line.** "Saved privately" in plain words. The longer explanation is a tooltip and is still read by screen readers.
4. **Four task destinations.** Home, Pages, Add, Site style. Simple mode and Help move to the bottom of the rail, away from everyday tasks.
5. **Compact Add panel.** Smaller filter chips, shorter thumbnails, one-line descriptions. Three full cards fit instead of two.
6. **Labelled canvas toolbar.** Copy, Swap design, Hide, Delete, Edit all have words. The Edit panel's duplicate icon row is removed.
7. **Direct Edit panel.** The name and a scope chip ("This section") come first, then the fields. Eyebrow and repeated description text are removed.
8. **Useful footer.** Breadcrumb, a short sample-data note, and "View as", which exists today but is permanently hidden. Viewport and Theme labels are removed.

### Home launchpad

![Easy Studio home launchpad](images/02-home-launchpad.png)

The status and the next recommended action are at the top. Six task cards with one-sentence descriptions are immediately visible at 1440×900. Setup progress, starting looks and recent publishes move to a side column. Help and Pro tools become slim rows, so beginners are not drawn to them.

### Site style

![Easy Studio site style panel](images/03-site-style.png)

1. **Logo first**, because it is the most common task.
2. **Ready-made looks** before custom colours.
3. **Font and button style** after colours, with the readability check in between.
4. **Two clear actions**: Cancel and Save site style privately. Discard is a quiet text link. The panel widens from 260 px to 400 px, so colour swatches are no longer squeezed.

### Ready-made page questions

![Easy Studio ready-made stepper](images/04-ready-made-stepper.png)

One question per screen, with named steps and Back/Next. The description no longer promises that only colours change.

### Review and publish

![Easy Studio review and publish](images/05-review-and-publish.png)

A wide two-column dialog. The left column lists what changes and the automatic checks. The right column shows larger before and after previews. The publish button stays pinned at the bottom.

## 1.6 Explicitly out of scope

- No change to save, publish, draft, permission, sanitiser, or database logic.
- No new server endpoint or migration.
- No change to the storefront output of the Perfect theme.
- Other themes and `?designer=classic` keep their current interface.
- Removing dead legacy guidance markup (Quick start, checklist). Tests still depend on those IDs.

## 1.7 How to measure success

After release, run this script with 5 people who have never used the builder. Success is 4 of 5 completing each task without help.

| Task | Target time |
|---|---|
| Change the logo and save it | Under 60 seconds |
| Open the New order page and change its headline | Under 45 seconds |
| Add a pricing section | Under 45 seconds |
| Say whether customers can see the change yet | Under 5 seconds |
| Publish after checking the phone preview | Under 90 seconds |

---

# Part 2: Implementation plan for Mini Codex

## Execution contract

Read this section completely before Step 0.

1. Execute steps in numeric order. Do not skip, merge, or reorder steps.
2. After each step, run its **Verification**. If a check fails, stop and report the failing step and output. Do not improvise a different fix.
3. Do not edit any file or line not named in this plan.
4. Do not edit `*.min.js` files or anything under `public/assets/`. Step 14 generates those.
5. Do not commit, push, or run any database command.
6. Do not rename, remove, or change any existing HTML `id`. Tests and `editor-app.js` depend on them.

### How to read an edit

| Fence label | Meaning |
|---|---|
| `find` | Exact text located on one line. It is a substring of that line, so it may start mid-line. It must occur **exactly once** in the file. If the count is not 1, stop. |
| `find-all` | Same as `find`, but replace every occurrence. The action states the expected count. If the count differs, stop. |
| `replace` | Replaces only the text matched by the `find` or `find-all` immediately above it. Everything else on that line stays as it was. |
| `create` | Create this new file with exactly this content. Stop if the file already exists. |
| `append` | Add this text at the very end of the file, after a line break. |

### Line endings

| File | Line ending |
|---|---|
| `core/temp/admin/appearance/themes-builder.php` | CRLF |
| `assets/css/admin/builder.css` | CRLF |
| `assets/js/builder/editor-app.js` | CRLF |
| `assets/js/builder/friendly-inspector.js` | CRLF |
| `build_builder_assets.cjs` | CRLF |
| `tests/theme_builder/builder-beginner-workspace.spec.js` | CRLF |
| `tests/theme_builder/builder-library-viewport.spec.js` | CRLF |
| `tests/theme_builder/builder-zzz-first-owner.spec.js` | CRLF |
| `package.json` | LF |
| All new files in this plan | LF |

When a `replace` block spans several lines and the file is CRLF, write CRLF between those lines.

### Commands

Run all commands from the application root, using PowerShell. The `php` command on PATH must be version 8.2 or newer.

---

## Step 0: Record the starting point

### File: none (commands only)

**Current State:** The builder works with the guided workspace.

**Context:** No code changes in this step.

**Action:** Run these commands, in this order. Keep the output.

```powershell
New-Item -ItemType Directory -Force backups/easy-studio-pre | Out-Null
Copy-Item core/temp/admin/appearance/themes-builder.php, assets/css/admin/builder.css, assets/js/builder/editor-app.js, assets/js/builder/friendly-inspector.js, build_builder_assets.cjs, package.json backups/easy-studio-pre/
npm run test:builder:js
npm run test:builder:php
```

**Verification:**
- `backups/easy-studio-pre/` contains 6 files.
- Both npm commands exit with code 0. If either fails before any edit, stop and report it, because the failure is not caused by this plan.

---

## Step 1: Add the Easy Studio switch and load the module

### File: `core/temp/admin/appearance/themes-builder.php`

**Current State:** The PHP block at the top computes builder data. `<body>` has only the class `builder-active`. `$designerV2` and `$guidedWorkspace` are computed after `<body>`, so they cannot set a body class. Modals such as `#bldGoLiveModal` are outside `#builderShell`, so the new scope must be on `<body>`.

**Context:**
- PHP variables in scope: `$builderTheme` (string), `$_GET`.
- Helper in scope: `$builderScriptVersion(string $relativePath): string`.
- New variable: `$builderEasyStudio` (bool). URL opt-out: `?studio=guided`.
- `tests/theme_builder/designer_v2_contract_test.js` pins the `builder-shell` class line, so do not edit that line.

**Action 1:** Find the comment and put the new calculation above it.

```find
// Query draft pages for visual indicator
```

```replace
// Easy Studio is the default for the Perfect theme. It needs the same gates as
// the guided workspace, computed here because <body> carries the class.
$builderEasyStudio = ($_GET["designer"] ?? "new") !== "classic"
    && $builderTheme === "Perfect"
    && ($_GET["workspace"] ?? "guided") !== "classic"
    && ($_GET["studio"] ?? "easy") !== "guided";

// Query draft pages for visual indicator
```

**Action 2:** Add the class to `<body>`.

```find
<body class="builder-active">
```

```replace
<body class="builder-active<?= $builderEasyStudio ? " bld-easy" : "" ?>">
```

**Action 3:** Load the module after the guided module and before `editor-app.js`.

```find
<script defer src="<?= $builderScriptVersion("assets/js/builder/beginner-workspace.js") ?>"></script>
```

```replace
<script defer src="<?= $builderScriptVersion("assets/js/builder/beginner-workspace.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/easy-studio.js") ?>"></script>
```

**Verification:**
- Run `php -l core/temp/admin/appearance/themes-builder.php`. Output contains `No syntax errors`.
- Run `Select-String -Path core/temp/admin/appearance/themes-builder.php -Pattern "builderEasyStudio" | Measure-Object`. `Count` is `2`.

---

## Step 2: Create the presentation module

### File: `assets/js/builder/easy-studio.js`

**Current State:** The file does not exist.

**Context:**
- Runs as a plain browser script (IIFE). No imports and no bundler. Exposes `window.ThemeBuilderEasyStudio`.
- Pattern to follow: `assets/js/builder/beginner-workspace.js`.
- `editor`: the GrapesJS instance. Methods used: `on(events, fn)`, `off(events, fn)`.
- `bridge` shape, supplied in Step 5: `{ read(): { pageLabel: string }, openPages(): void, subscribe(fn): () => void }`.
- Existing IDs used, none of which change: `bldGoalChips`, `bldColorRevert`, `tbPageSelect`, `tbPageState`, `bldSaveSummaryGroup`, `bldSaveExplanation`, `bldSampleNote`, `bldViewAs`, `tbPreviewAudience`, `builderRail`, `tbModeToggle`, `tbThemeToggle`, `tbBack`, `bldMakeoverModal`, `bldMakeoverApply`.
- New IDs, added in Step 6: `bldEasyPageButton`, `bldEasyPageName`, `bldEasyPageDot`, `bldEasyChromeToggle`.
- The module never saves, never publishes, and never changes the editor's data.

**Action:** Create the file.

```create
(function () {
  "use strict";

  var STEP_LABELS = ["Business", "Colours", "Feel", "Layout"];
  var PAGE_STATE_COPY = {
    unsaved: "Not saved yet",
    draft: "Saved privately",
    live: "No private edits"
  };

  function noop() {}

  function clampStep(index, total) {
    var count = Math.max(1, Math.floor(Number(total) || 1));
    var value = Math.floor(Number(index) || 0);
    return Math.min(count - 1, Math.max(0, value));
  }

  function stepState(index, total) {
    var count = Math.max(1, Math.floor(Number(total) || 1));
    var current = clampStep(index, count);
    return { current: current, isFirst: current === 0, isLast: current === count - 1 };
  }

  function pageStateCopy(value) {
    return Object.prototype.hasOwnProperty.call(PAGE_STATE_COPY, value)
      ? PAGE_STATE_COPY[value]
      : PAGE_STATE_COPY.live;
  }

  function pageButtonLabel(pageLabel, value) {
    return "Change page. Now editing " + pageLabel + ". " + pageStateCopy(value) + ".";
  }

  function byId(id) {
    return document.getElementById(id);
  }

  function moveInto(node, parent, before) {
    if (node && parent) parent.insertBefore(node, before || null);
  }

  // Controls keep their ids and listeners; only their position changes.
  function relocateControls() {
    var footer = document.querySelector(".canvas-footer");
    var spacer = footer ? footer.querySelector(".spacer") : null;
    var afterSpacer = spacer ? spacer.nextSibling : null;
    var sample = byId("bldSampleNote");
    if (sample) {
      sample.title = sample.textContent.replace(/\s+/g, " ").trim();
      sample.textContent = "Preview uses sample customer data";
    }
    moveInto(sample, footer, afterSpacer);
    moveInto(byId("bldViewAs"), footer, afterSpacer);
    moveInto(byId("tbPreviewAudience"), footer, afterSpacer);
    var rail = byId("builderRail");
    var help = rail ? rail.querySelector('[data-rail-tab="help"]') : null;
    moveInto(byId("tbModeToggle"), rail, help);
    var back = document.querySelector("#tbBack span");
    if (back) back.textContent = "Exit";
    var discard = byId("bldColorRevert");
    if (discard) discard.textContent = "Discard changes";
    var chipLabels = { attention: "Attention", sell: "Sell", trust: "Trust", help: "Help", basics: "Basics" };
    Object.keys(chipLabels).forEach(function (goal) {
      var chip = document.querySelector('#bldGoalChips [data-goal="' + goal + '"]');
      if (chip) chip.textContent = chipLabels[goal];
    });
  }

  function mountPageButton(editor, bridge) {
    var button = byId("bldEasyPageButton");
    var name = byId("bldEasyPageName");
    var dot = byId("bldEasyPageDot");
    var select = byId("tbPageSelect");
    var badge = byId("tbPageState");
    var explanation = byId("bldSaveExplanation");
    var summary = byId("bldSaveSummaryGroup");
    if (!button || !name || !dot || !select || !badge) return noop;
    var frame = null;
    select.tabIndex = -1;

    function render() {
      frame = null;
      var label = String(bridge.read().pageLabel || "");
      var value = badge.dataset.state || "live";
      if (name.textContent !== label) name.textContent = label;
      dot.dataset.state = value;
      button.disabled = select.disabled;
      button.title = pageStateCopy(value);
      button.setAttribute("aria-label", pageButtonLabel(label, value));
      if (summary && explanation) summary.title = explanation.textContent;
    }

    function schedule() {
      if (frame === null) frame = requestAnimationFrame(render);
    }

    function onClick() {
      bridge.openPages();
    }

    var events = "smm:page-loaded smm:page-changed";
    var observer = new MutationObserver(schedule);
    observer.observe(badge, { attributes: true, attributeFilter: ["data-state"] });
    observer.observe(select, { attributes: true, attributeFilter: ["disabled"] });
    if (explanation) observer.observe(explanation, { childList: true, characterData: true, subtree: true });
    var unsubscribe = bridge.subscribe(schedule);
    button.addEventListener("click", onClick);
    editor.on(events, schedule);
    render();

    return function () {
      if (frame !== null) cancelAnimationFrame(frame);
      observer.disconnect();
      unsubscribe();
      button.removeEventListener("click", onClick);
      editor.off(events, schedule);
    };
  }

  function makeButton(className, text) {
    var button = document.createElement("button");
    button.type = "button";
    button.className = className;
    button.textContent = text;
    return button;
  }

  function mountMakeoverStepper() {
    var modal = byId("bldMakeoverModal");
    var apply = byId("bldMakeoverApply");
    var card = modal ? modal.querySelector(".bld-makeover-card") : null;
    var actions = card ? card.querySelector(".bld-modal__actions") : null;
    var steps = card ? Array.prototype.slice.call(card.querySelectorAll(".bld-makeover-step")) : [];
    if (!modal || !apply || !actions || steps.length !== STEP_LABELS.length) return noop;

    var current = 0;
    var nav = document.createElement("div");
    nav.className = "bld-easy-steps";
    nav.setAttribute("role", "group");
    nav.setAttribute("aria-label", "Questions");
    var back = makeButton("tb-btn", "Back");
    var next = makeButton("tb-btn tb-btn--primary", "Next");

    var buttons = STEP_LABELS.map(function (label, index) {
      var button = makeButton("bld-easy-step", String(index + 1) + " · " + label);
      button.dataset.easyStepGoto = String(index + 1);
      button.addEventListener("click", function () {
        show(index);
        focusCurrent();
      });
      nav.appendChild(button);
      return button;
    });

    function show(index) {
      var view = stepState(index, steps.length);
      current = view.current;
      steps.forEach(function (step, position) {
        step.hidden = position !== current;
      });
      buttons.forEach(function (button, position) {
        button.classList.toggle("is-done", position < current);
        if (position === current) button.setAttribute("aria-current", "step");
        else button.removeAttribute("aria-current");
      });
      back.disabled = view.isFirst;
      next.hidden = view.isLast;
      apply.hidden = !view.isLast;
    }

    function focusCurrent() {
      var target = steps[current].querySelector("input:checked, select, input");
      if (target) target.focus({ preventScroll: true });
    }

    function onBack() {
      show(current - 1);
      focusCurrent();
    }

    function onNext() {
      show(current + 1);
      focusCurrent();
    }

    steps[0].parentNode.insertBefore(nav, steps[0]);
    actions.insertBefore(back, apply);
    actions.insertBefore(next, apply);
    back.addEventListener("click", onBack);
    next.addEventListener("click", onNext);
    show(0);

    var observer = new MutationObserver(function () {
      if (modal.getAttribute("aria-hidden") !== "false") return;
      show(0);
      requestAnimationFrame(focusCurrent);
    });
    observer.observe(modal, { attributes: true, attributeFilter: ["aria-hidden"] });

    return function () {
      observer.disconnect();
      back.removeEventListener("click", onBack);
      next.removeEventListener("click", onNext);
    };
  }

  function mountChromeToggle() {
    var item = byId("bldEasyChromeToggle");
    var toggle = byId("tbThemeToggle");
    if (!item || !toggle) return noop;
    function onClick() {
      toggle.click();
    }
    item.addEventListener("click", onClick);
    return function () {
      item.removeEventListener("click", onClick);
    };
  }

  function mount(editor, bridge) {
    var shell = byId("builderShell");
    if (!shell || !document.body.classList.contains("bld-easy")) return;
    if (shell.dataset.easyMounted === "1") return;
    shell.dataset.easyMounted = "1";
    relocateControls();
    var disposers = [
      mountPageButton(editor, bridge),
      mountMakeoverStepper(),
      mountChromeToggle()
    ];
    editor.on("destroy", function () {
      disposers.forEach(function (dispose) {
        dispose();
      });
      delete shell.dataset.easyMounted;
    });
  }

  window.ThemeBuilderEasyStudio = Object.freeze({
    clampStep: clampStep,
    stepState: stepState,
    pageStateCopy: pageStateCopy,
    pageButtonLabel: pageButtonLabel,
    mount: mount
  });
})();
```

**Verification:**
- Run `node --check assets/js/builder/easy-studio.js`. Exit code 0.

---

## Step 3: Register the module in the asset build

### File: `build_builder_assets.cjs`

**Current State:** The `FILES` array lists each builder source file. A file not listed never gets a `.min.js` or a `public/` copy.

**Context:** CommonJS Node script. Order in `FILES` does not affect runtime load order. The template controls that.

**Action:** Add the new source after the guided module.

```find
  "assets/js/builder/beginner-workspace.js",
```

```replace
  "assets/js/builder/beginner-workspace.js",
  "assets/js/builder/easy-studio.js",
```

**Verification:**
- Run `node --check build_builder_assets.cjs`. Exit code 0.
- Run `Select-String -Path build_builder_assets.cjs -Pattern "easy-studio" | Measure-Object`. `Count` is `1`.

---

## Step 4: Add pure-function tests

### File: `tests/theme_builder/easy_studio_test.cjs`

**Current State:** The file does not exist.

**Context:** Node built-ins only: `node:assert/strict`, `node:fs`, `node:path`, `node:vm`. The test loads the browser script into a sandbox containing `window: {}`. Pattern: `tests/theme_builder/beginner_workspace_test.cjs`.

**Action:** Create the file.

```create
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.resolve(__dirname, "../..");
const sandbox = { window: {} };
vm.runInNewContext(
  fs.readFileSync(path.join(root, "assets/js/builder/easy-studio.js"), "utf8"),
  sandbox,
);
const api = sandbox.window.ThemeBuilderEasyStudio;
assert.ok(api && Object.isFrozen(api));

assert.equal(api.clampStep(-1, 4), 0);
assert.equal(api.clampStep(0, 4), 0);
assert.equal(api.clampStep(3, 4), 3);
assert.equal(api.clampStep(9, 4), 3);
assert.equal(api.clampStep("2", 4), 2);
assert.equal(api.clampStep(Number.NaN, 4), 0);
assert.equal(api.clampStep(1, 0), 0);

assert.deepEqual({ ...api.stepState(0, 4) }, { current: 0, isFirst: true, isLast: false });
assert.deepEqual({ ...api.stepState(2, 4) }, { current: 2, isFirst: false, isLast: false });
assert.deepEqual({ ...api.stepState(3, 4) }, { current: 3, isFirst: false, isLast: true });
assert.deepEqual({ ...api.stepState(0, 1) }, { current: 0, isFirst: true, isLast: true });

assert.equal(api.pageStateCopy("unsaved"), "Not saved yet");
assert.equal(api.pageStateCopy("draft"), "Saved privately");
assert.equal(api.pageStateCopy("live"), "No private edits");
assert.equal(api.pageStateCopy("toString"), "No private edits");
assert.equal(api.pageStateCopy(undefined), "No private edits");

assert.equal(
  api.pageButtonLabel("New order", "draft"),
  "Change page. Now editing New order. Saved privately.",
);

console.log("Easy Studio: step and page status cases passed");
```

### File: `package.json`

**Current State:** The `test:builder:guided` script runs one Node test and is included in `test:builder:js`.

**Context:** JSON file with LF line endings. Keep valid JSON.

**Action:** Add the new test and contract test to the same script. The contract test is created in Step 13. Do not run `test:builder:guided` before Step 13.

```find
"test:builder:guided": "node tests/theme_builder/beginner_workspace_test.cjs",
```

```replace
"test:builder:guided": "node tests/theme_builder/beginner_workspace_test.cjs && node --check assets/js/builder/easy-studio.js && node tests/theme_builder/easy_studio_test.cjs && node tests/theme_builder/easy_studio_contract_test.js",
```

**Verification:**
- Run `node tests/theme_builder/easy_studio_test.cjs`. Output is `Easy Studio: step and page status cases passed`.
- Run `node -e "JSON.parse(require('fs').readFileSync('package.json','utf8'))"`. Exit code 0.

---

## Step 5: Connect the editor

### File: `assets/js/builder/editor-app.js`

**Current State:** `initializeGuidedWorkspace()` mounts the guided module and sets button labels. `positionFloatingToolbar()` sets each toolbar button's disabled state. Replacing a section is wired only to `#selectionReplace`.

**Context:**
- All edits are inside the existing IIFE, so these names are in scope: `editor`, `activePage`, `BUILDER_PAGES`, `openGuidedPages()`, `on(el, event, fn)`, `busy`, `customRoot`.
- Inside `initializeGuidedWorkspace`, `shell` is `document.getElementById("builderShell")`.
- `#selectionReplace` is the existing button whose click handler opens the replace dialog and checks the selection.
- `ftSwap` is added to the template in Step 6.

**Action 1:** Shorten the Save label in Easy Studio only.

```find
    setButtonLabel("tbSave", "Save page privately");
```

```replace
    setButtonLabel("tbSave", document.body.classList.contains("bld-easy") ? "Save" : "Save page privately");
```

**Action 2:** Mount Easy Studio after the guided module. The comment below comes directly after the guided mount call.

```find
    // Explicit ?page deep links retain the existing drawer behavior. Normal
```

```replace
    if (window.ThemeBuilderEasyStudio) {
      window.ThemeBuilderEasyStudio.mount(editor, {
        read: function () {
          return { pageLabel: BUILDER_PAGES[activePage] || activePage };
        },
        openPages: openGuidedPages,
        subscribe: function (callback) {
          shell.addEventListener("builder:ui-state", callback);
          return function () {
            shell.removeEventListener("builder:ui-state", callback);
          };
        }
      });
    }
    // Explicit ?page deep links retain the existing drawer behavior. Normal
```

**Action 3:** Show Swap design only for a section the user can replace.

```find
      if (ftDuplicate) ftDuplicate.disabled = busy || !customRoot;
```

```replace
      if (ftDuplicate) ftDuplicate.disabled = busy || !customRoot;
      var ftSwapButton = document.getElementById("ftSwap");
      if (ftSwapButton) {
        ftSwapButton.hidden = !document.body.classList.contains("bld-easy") || busy || !customRoot;
      }
```

**Action 4:** Wire Swap design to the existing replace control.

```find
    if (ftDuplicate) on(ftDuplicate, "click", function () { duplicateSelectedComponent(); });
```

```replace
    if (ftDuplicate) on(ftDuplicate, "click", function () { duplicateSelectedComponent(); });
    on(document.getElementById("ftSwap"), "click", function () {
      var replaceButton = document.getElementById("selectionReplace");
      if (replaceButton) replaceButton.click();
    });
```

**Verification:**
- Run `node --check assets/js/builder/editor-app.js`. Exit code 0.
- Run `Select-String -Path assets/js/builder/editor-app.js -Pattern "ThemeBuilderEasyStudio" | Measure-Object`. `Count` is `2`.

---

## Step 6: Add the new controls to the template

### File: `core/temp/admin/appearance/themes-builder.php`

**Current State:** The workspace bar starts with a label and native page list. The ⋯ menu has an Editor settings group. The floating toolbar's Copy, Hide and Delete buttons contain only icons.

**Context:**
- PHP variable: `$builderEasyStudio` from Step 1.
- CSS classes `.bld-easy-page`, `.ft-easy-label` are defined in Step 8.
- Icons come from the local Font Awesome stylesheet that the template already loads.
- `[hidden]` is forced to `display: none` by `body.builder-active [hidden]` in `builder.css`.

**Action 1:** Add the page button in front of the existing label.

```find
      <label class="bld-workspace-label" for="tbPageSelect">Editing page</label>
```

```replace
<?php if ($builderEasyStudio): ?>
      <button type="button" class="bld-easy-page" id="bldEasyPageButton" aria-haspopup="true">
        <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
        <span class="bld-easy-page__text"><small id="bldEasyPageCaption">Editing page</small><strong id="bldEasyPageName">Page</strong></span>
        <span class="bld-easy-page__dot" id="bldEasyPageDot" data-state="live" aria-hidden="true"></span>
        <i class="fa-solid fa-chevron-down bld-easy-page__chevron" aria-hidden="true"></i>
      </button>
<?php endif; ?>
      <label class="bld-workspace-label" for="tbPageSelect">Editing page</label>
```

**Action 2:** Add the light and dark editor option to the ⋯ menu.

```find
          <button type="button" id="tbBiggerText" role="menuitem"
```

```replace
<?php if ($builderEasyStudio): ?>
          <button type="button" id="bldEasyChromeToggle" role="menuitem"><i class="fa-regular fa-sun" aria-hidden="true"></i><span><strong>Light or dark editor</strong><small>Your customers are not affected</small></span></button>
<?php endif; ?>
          <button type="button" id="tbBiggerText" role="menuitem"
```

**Action 3:** Add a label to Copy and add the Swap design button after it.

```find
aria-label="Duplicate"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
```

```replace
aria-label="Duplicate"><i class="fa-regular fa-copy" aria-hidden="true"></i><span class="ft-easy-label">Copy</span></button>
        <button type="button" id="ftSwap" title="Replace this section with another design" aria-label="Swap design" hidden><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><span class="ft-easy-label">Swap design</span></button>
```

**Action 4:** Add a label to Hide.

```find
aria-label="Hide on this device"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i></button>
```

```replace
aria-label="Hide on this device"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i><span class="ft-easy-label">Hide</span></button>
```

**Action 5:** Add a label to Delete.

```find
aria-label="Delete"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
```

```replace
aria-label="Delete"><i class="fa-regular fa-trash-can" aria-hidden="true"></i><span class="ft-easy-label">Delete</span></button>
```

**Verification:**
- Run `php -l core/temp/admin/appearance/themes-builder.php`. Output contains `No syntax errors`.
- Run `Select-String -Path core/temp/admin/appearance/themes-builder.php -Pattern 'id="ftSwap"' | Measure-Object`. `Count` is `1`.
- Run `Select-String -Path core/temp/admin/appearance/themes-builder.php -Pattern 'ft-easy-label' | Measure-Object`. `Count` is `4`.

---

## Step 7: Add Home descriptions and Site style headings

### File: `core/temp/admin/appearance/themes-builder.php`

**Current State:** Home task cards have a title only. The Site style drawer has no heading above the presets or colour questions, and its title says "Brand & colours".

**Context:**
- `data-i18n` keeps replacing only the `<strong>` text, so a `<small>` placed after it is unaffected.
- `.bld-home__lead`, `.bld-home__card small`, `.bld-easy-heading`, `.bld-easy-subtitle` stay hidden outside Easy Studio (Step 8).
- Do not edit the `<strong>` text itself.

**Action 1:** Add a one-sentence lead under the Home title.

```find
data-i18n="designer.home.title">Website designer</h1>
```

```replace
data-i18n="designer.home.title">Website designer</h1>
      <p class="bld-home__lead">Pick one task. Nothing goes live until you publish.</p>
```

**Action 2:**

```find
data-i18n="designer.card.look">Change my colours and logo</strong>
```

```replace
data-i18n="designer.card.look">Change my colours and logo</strong><small>One change updates the whole site</small>
```

**Action 3:**

```find
data-i18n="designer.card.pages">Edit a page</strong>
```

```replace
data-i18n="designer.card.pages">Edit a page</strong><small>Change words, pictures and sections</small>
```

**Action 4:**

```find
data-i18n="designer.card.add">Add an announcement or section</strong>
```

```replace
data-i18n="designer.card.add">Add an announcement or section</strong><small>Banners, pricing, FAQ and more</small>
```

**Action 5:**

```find
data-i18n="designer.card.phone">See it on my phone</strong>
```

```replace
data-i18n="designer.card.phone">See it on my phone</strong><small>Scan a code with your camera</small>
```

**Action 6:**

```find
data-i18n="designer.card.makeover">Start from a ready-made page</strong>
```

```replace
data-i18n="designer.card.makeover">Start from a ready-made page</strong><small>Answer 4 quick questions</small>
```

**Action 7:**

```find
data-i18n="designer.card.history">Go back to an earlier version</strong>
```

```replace
data-i18n="designer.card.history">Go back to an earlier version</strong><small>Restore a version you published</small>
```

**Action 8:** Rename the drawer and add its one-line scope.

```find
<span class="bld-color-drawer__title">Brand &amp; colours</span>
```

```replace
<span class="bld-color-drawer__title">Site style<small class="bld-easy-subtitle">Applies across your whole website</small></span>
```

**Action 9:** Add the heading above the three colour questions.

```find
      <div class="bld-look-simple" aria-label="Look in three questions">
```

```replace
      <div class="bld-easy-heading bld-easy-heading--tune">Fine-tune the colours</div>
      <div class="bld-look-simple" aria-label="Look in three questions">
```

**Action 10:** Add the heading above the ready-made looks.

```find
      <div class="bld-color-presets" id="bldColorPresets" role="group" aria-label="Colour presets"></div>
```

```replace
      <div class="bld-easy-heading bld-easy-heading--presets">Pick a ready-made look</div>
      <div class="bld-color-presets" id="bldColorPresets" role="group" aria-label="Colour presets"></div>
```

**Verification:**
- Run `php -l core/temp/admin/appearance/themes-builder.php`. Output contains `No syntax errors`.
- Run `Select-String -Path core/temp/admin/appearance/themes-builder.php -Pattern 'bld-easy-heading--' | Measure-Object`. `Count` is `2`.

---

## Step 8: Append the Easy Studio visual layer

### File: `assets/css/admin/builder.css`

**Current State:** 8,915 lines. The file ends with the Guide me rules.

**Context:**
- No imports. Every Easy Studio rule starts with `body.bld-easy`, so other themes and classic routes are unaffected.
- Tokens in use, already defined: `--bld-panel`, `--bld-panel-2`, `--bld-line`, `--bld-fg`, `--bld-fg-soft`, `--bld-amber`, `--bld-blue`, `--bld-green`, `--bld-red`, `--bld-font-ui`.
- `.bld-guided` is on `#builderShell`. Modals are outside the shell, so modal rules use `body.bld-easy` directly.
- `:has()` is used for the Site style order and picture field order.
- The first rule group must remain outside `body.bld-easy`. It hides additions on non-Easy pages.

**Action:** Append this block to the end of the file.

```append
/* ===== Easy Studio, Perfect theme. Presentation only. ===== */
.ft-easy-label,
.bld-home__card small,
.bld-home__lead,
.bld-easy-heading,
.bld-easy-subtitle {
  display: none;
}

/* One-row top bar */
body.bld-easy .bld-guided.builder-shell .builder-topbar {
  grid-template-columns: auto auto minmax(0, 1fr) auto;
  grid-template-areas: "identity page device actions";
  align-items: center;
  gap: 0 12px;
  padding: 0 12px;
}
body.bld-easy .bld-guided .builder-topbar > .tb-left,
body.bld-easy .bld-guided .builder-topbar > .tb-right {
  min-height: 64px;
  gap: 8px;
  padding: 0;
}
body.bld-easy .bld-guided .builder-topbar > .tb-right {
  flex-wrap: nowrap;
  min-width: 0;
}
body.bld-easy .bld-workspace-bar { display: contents; }
body.bld-easy .bld-workspace-page { grid-area: page; flex-wrap: nowrap; }
body.bld-easy .bld-workspace-preview { grid-area: device; justify-self: center; gap: 8px; }
body.bld-easy .tb-left .tb-divider,
body.bld-easy .tb-left .tb-project,
body.bld-easy .bld-workspace-label,
body.bld-easy .bld-workspace-page #tbPageState,
body.bld-easy .bld-guided.bld-designer-v2 #tbThemeToggle {
  display: none !important;
}
body.bld-easy .bld-workspace-page #tbPageSelect {
  position: absolute;
  width: 1px;
  min-width: 1px;
  height: 1px;
  padding: 0;
  border: 0;
  opacity: 0;
  overflow: hidden;
  clip-path: inset(50%);
}
body.bld-easy .bld-easy-page {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  min-height: 46px;
  max-width: 240px;
  padding: 0 12px;
  border: 1px solid var(--bld-line);
  border-radius: 10px;
  background: var(--bld-panel);
  color: var(--bld-fg);
  font-family: var(--bld-font-ui);
  cursor: pointer;
}
body.bld-easy .bld-easy-page:hover:not(:disabled) { border-color: var(--bld-blue); }
body.bld-easy .bld-easy-page:disabled { opacity: .6; cursor: default; }
body.bld-easy .bld-easy-page:focus-visible { outline: 2px solid var(--bld-blue); outline-offset: 2px; }
body.bld-easy .bld-easy-page__text { display: grid; min-width: 0; text-align: left; line-height: 1.2; }
body.bld-easy .bld-easy-page__text small { color: var(--bld-fg-soft); font-size: 12px; }
body.bld-easy .bld-easy-page__text strong {
  overflow: hidden;
  font-size: 14px;
  font-weight: 650;
  text-overflow: ellipsis;
  white-space: nowrap;
}
body.bld-easy .bld-easy-page__dot {
  flex: 0 0 9px;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--bld-green);
}
body.bld-easy .bld-easy-page__dot[data-state="draft"],
body.bld-easy .bld-easy-page__dot[data-state="unsaved"] { background: var(--bld-amber); }
body.bld-easy .bld-easy-page__chevron { color: var(--bld-fg-soft); font-size: 11px; }
body.bld-easy .bld-save-summary {
  position: relative;
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  max-width: 250px;
}
body.bld-easy #bldSaveSummary {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
body.bld-easy #bldSaveExplanation {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
@media (max-width: 1400px) {
  body.bld-easy .tb-device span,
  body.bld-easy #tbPreviewMode span,
  body.bld-easy #bldEasyPageCaption { display: none; }
}
@media (max-width: 1180px) {
  body.bld-easy .bld-guided.builder-shell .builder-topbar {
    grid-template-columns: auto minmax(0, 1fr) auto;
    grid-template-areas: "identity page device" "actions actions actions";
  }
  body.bld-easy .bld-guided .builder-topbar > .tb-left { min-height: 56px; }
  body.bld-easy .bld-guided .builder-topbar > .tb-right {
    min-height: 52px;
    justify-content: flex-end;
    flex-wrap: wrap;
    padding-bottom: 8px;
  }
  body.bld-easy .bld-save-summary { max-width: 200px; }
}

/* Rail */
@media (min-width: 1025px) {
  body.bld-easy .builder-rail #tbModeToggle {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    width: 100%;
    min-height: 56px;
    padding: 4px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: var(--bld-fg-soft);
    font-size: 12px;
    line-height: 1.2;
    white-space: normal;
  }
  body.bld-easy .builder-rail #tbModeToggle:hover { background: var(--bld-panel-2); }
}

/* Home */
body.bld-easy .bld-home__lead {
  display: block;
  margin: -10px 0 0;
  color: var(--bld-fg-soft);
  font-size: 15px;
}
body.bld-easy .bld-home__card small {
  display: block;
  color: var(--bld-fg-soft);
  font-size: 13px;
  line-height: 1.4;
}
body.bld-easy .bld-home__card { min-height: 132px; text-align: left; }
body.bld-easy .bld-home__card[data-goal="help"],
body.bld-easy .bld-home__card[data-goal="pro"] {
  flex-direction: row;
  align-items: center;
  min-height: 52px;
  padding: 10px 16px;
}
body.bld-easy .bld-home__grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
body.bld-easy .bld-home__setup,
body.bld-easy .bld-home__kits,
body.bld-easy .bld-home__activity,
body.bld-easy .bld-home__team {
  padding: 14px 16px;
  border: 1px solid var(--bld-line);
  border-radius: 14px;
  background: var(--bld-panel);
}
@media (min-width: 1100px) {
  body.bld-easy .bld-home__inner {
    grid-template-columns: minmax(0, 1fr) 340px;
    gap: 0 20px;
    max-width: 1180px;
    align-items: start;
  }
  /* Rows are explicit, and hidden blocks leave empty rows. Spacing is on the
     items so that an empty row costs no height. */
  body.bld-easy .bld-home__inner > * { margin-bottom: 16px; }
  body.bld-easy .bld-home__title { grid-column: 1 / -1; grid-row: 1; margin-bottom: 0; }
  body.bld-easy .bld-home__lead { grid-column: 1 / -1; grid-row: 2; margin: 0 0 12px; }
  body.bld-easy .bld-wizard { grid-column: 1 / -1; grid-row: 3; }
  body.bld-easy .bld-home__search { grid-column: 1 / -1; grid-row: 4; }
  body.bld-easy .bld-home__role-note { grid-column: 1 / -1; grid-row: 5; }
  body.bld-easy .bld-home__status { grid-column: 1; grid-row: 6; height: calc(100% - 16px); }
  body.bld-easy .bld-home__next { grid-column: 2; grid-row: 6; }
  body.bld-easy .bld-home__next .bld-home__next-label { display: none; }
  body.bld-easy .bld-home__subtitle { grid-column: 1; grid-row: 7; margin-top: 0; }
  body.bld-easy .bld-home__grid { grid-column: 1; grid-row: 8 / span 4; }
  body.bld-easy .bld-home__setup { grid-column: 2; grid-row: 7 / span 2; }
  body.bld-easy .bld-home__kits { grid-column: 2; grid-row: 9; }
  body.bld-easy .bld-home__activity { grid-column: 2; grid-row: 10; }
  body.bld-easy .bld-home__team { grid-column: 2; grid-row: 11; }
  body.bld-easy .bld-home__kits .bld-home__kit-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  body.bld-easy .bld-home__kits small { display: none; }
}
@media (max-width: 899px) {
  body.bld-easy .bld-home__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

/* Add panel */
@media (min-width: 1400px) {
  body.bld-easy:not(.left-panel-collapsed) .bld-guided .builder-panel--left { width: 312px; flex-basis: 312px; }
  body.bld-easy:not(.right-panel-collapsed) .bld-guided .builder-panel--right { width: 330px; flex-basis: 330px; }
}
body.bld-easy .bld-makeover-promo { min-height: 44px; padding: 6px 10px; }
body.bld-easy .bld-makeover-promo small { display: none; }
body.bld-easy .builder-panel--left .bld-goal-chips { gap: 6px; }
body.bld-easy .bld-goal-chip { min-height: 32px; padding: 0 11px; font-size: 13px; }
body.bld-easy #blocksContainer .bld-library-item .gjs-block__media { height: 84px; }
body.bld-easy #blocksContainer .bld-card-purpose {
  min-height: 0;
  -webkit-line-clamp: 1;
  line-clamp: 1;
}
body.bld-easy #blocksContainer .bld-card-actions {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr);
}
body.bld-easy #blocksContainer .bld-card-actions .bld-card-preview,
body.bld-easy #blocksContainer .bld-card-actions .bld-card-add {
  min-height: 38px;
  font-size: 13px;
}
@media (pointer: coarse) {
  body.bld-easy .bld-goal-chip,
  body.bld-easy #blocksContainer .bld-card-actions .bld-card-preview,
  body.bld-easy #blocksContainer .bld-card-actions .bld-card-add { min-height: 44px; }
}

/* Canvas toolbar and footer */
body.bld-easy .ft-easy-label { display: inline; }
body.bld-easy .bld-floating-toolbar button {
  height: 32px;
  padding: 0 8px;
  font-family: var(--bld-font-ui);
  font-size: 13px;
  font-weight: 600;
}
body.bld-easy .builder-canvas > .bld-sample-note { display: none; }
body.bld-easy .canvas-footer {
  flex: 0 0 40px;
  min-width: 0;
  overflow: hidden;
  font-family: var(--bld-font-ui);
  font-size: 13px;
  letter-spacing: 0;
  text-transform: none;
}
body.bld-easy .canvas-footer > .crumb { display: none; }
body.bld-easy .canvas-footer .bld-breadcrumb-path { min-width: 0; overflow: hidden; }
body.bld-easy .canvas-footer .bld-sample-note {
  flex: 0 1 auto;
  min-width: 0;
  margin: 0;
  padding: 0;
  overflow: hidden;
  border: 0;
  background: transparent;
  font-size: 13px;
  text-overflow: ellipsis;
  white-space: nowrap;
}
body.bld-easy .canvas-footer #bldViewAs { display: inline-block; }
body.bld-easy .canvas-footer .tb-audience-select {
  flex: 0 1 auto;
  min-width: 90px;
  max-width: 210px;
  height: 30px;
  font-size: 13px;
}
@media (max-width: 1180px) {
  body.bld-easy .ft-easy-label,
  body.bld-easy .canvas-footer #bldViewAs,
  body.bld-easy .canvas-footer .bld-sample-note { display: none; }
}

/* Edit panel */
body.bld-easy #inspectorDescription,
body.bld-easy .builder-panel--right .panel-eyebrow > span,
body.bld-easy #bldOpenSimpleOutline,
body.bld-easy #selectionActions {
  display: none !important;
}
body.bld-easy .builder-panel--right .panel-eyebrow { justify-content: flex-end; }
body.bld-easy .bld-scope-box {
  display: grid;
  gap: 4px;
  padding: 0;
  border: 0;
  background: transparent;
}
body.bld-easy .bld-scope-box > strong {
  justify-self: start;
  padding: 3px 10px;
  border-radius: 999px;
  background: rgba(37, 99, 235, .12);
}
body.bld-easy .bld-scope-box > p {
  margin: 0;
  color: var(--bld-fg-soft);
  font-size: 13px;
}
body.bld-easy .fi-row:has(> .fi-upload-row) { display: flex; flex-direction: column; }
body.bld-easy .fi-row:has(> .fi-upload-row) > .fi-upload-row { order: -3; }
body.bld-easy .fi-row:has(> .fi-upload-row) > [data-fi-upload-msg] { order: -2; }
body.bld-easy .fi-row:has(> .fi-upload-row) > [data-fi-uploads] { order: -1; }

/* Site style */
body.bld-easy .bld-color-drawer {
  right: calc(-1 * min(424px, 100vw));
  width: min(400px, 100vw);
}
body.bld-easy .bld-color-drawer.is-open {
  right: 0;
  box-shadow: -12px 0 30px rgba(15, 22, 36, .18);
}
body.bld-easy .bld-color-drawer__title {
  color: var(--bld-fg);
  font-family: var(--bld-font-ui);
  font-size: 18px;
  font-weight: 650;
  letter-spacing: 0;
  text-transform: none;
}
body.bld-easy .bld-easy-subtitle {
  display: block;
  color: var(--bld-fg-soft);
  font-size: 13px;
  font-weight: 400;
}
body.bld-easy .bld-easy-heading,
body.bld-easy .bld-color-drawer__body .bld-brand-section__title {
  display: block;
  color: var(--bld-fg);
  font-size: 14px;
  font-weight: 650;
  letter-spacing: 0;
  text-transform: none;
}
body.bld-easy .bld-color-drawer__body > .bld-brand-section { padding: 0; }
body.bld-easy .bld-brand-uploads { flex-direction: row; flex-wrap: wrap; }
body.bld-easy .bld-scope-notice,
body.bld-easy .bld-color-drawer__body > .bld-drawer-note,
body.bld-easy #bldColorHint {
  display: none;
}
body.bld-easy .bld-color-drawer__body > .bld-brand-section:has(#bldLogoInput) { order: 1; }
body.bld-easy .bld-easy-heading--presets { order: 2; }
body.bld-easy #bldColorPresets { order: 3; }
body.bld-easy .bld-easy-heading--tune { order: 4; }
body.bld-easy .bld-look-simple { order: 5; }
body.bld-easy .bld-look-advanced { order: 6; }
body.bld-easy #bldColorReadability { order: 7; }
body.bld-easy .bld-color-drawer__body > .bld-brand-section:has(#bldFontPairing) { order: 8; }
body.bld-easy .bld-color-drawer__body > .bld-brand-section:has(#bldButtonStyle) { order: 9; }
body.bld-easy .bld-color-drawer__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
body.bld-easy #bldColorRevert {
  order: 1;
  margin-right: auto;
  padding-left: 0;
  border-color: transparent;
  background: transparent;
  color: var(--bld-fg-soft);
}
body.bld-easy .bld-color-drawer__actions .tb-btn { padding: 0 10px; }
body.bld-easy #bldColorCancel { order: 2; }
body.bld-easy #bldColorApply {
  order: 3;
  border-color: #c48a15;
  background: #f5b83d;
  color: #182230;
}
body.bld-easy #bldReviewSiteStyle { order: 4; }
body.bld-easy #bldReviewSiteStyle:disabled { display: none; }

/* Dialogs */
body.bld-easy .bld-modal__title {
  font-family: var(--bld-font-ui);
  font-size: 22px;
  font-style: normal;
  font-weight: 650;
}

/* Ready-made page questions */
body.bld-easy .bld-makeover-card { max-width: 780px !important; }
body.bld-easy .bld-makeover-step { padding: 8px 0 16px; border-top: 0; }
body.bld-easy .bld-makeover-step__num { display: none; }
body.bld-easy .bld-easy-steps {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 6px;
  margin: 0 0 12px;
}
body.bld-easy .bld-easy-step {
  min-height: 40px;
  padding: 0 6px;
  border: 1px solid var(--bld-line);
  border-radius: 9px;
  background: var(--bld-panel-2);
  color: var(--bld-fg-soft);
  font-family: var(--bld-font-ui);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}
body.bld-easy .bld-easy-step.is-done { color: var(--bld-green); }
body.bld-easy .bld-easy-step[aria-current="step"] {
  border-color: #c48a15;
  background: rgba(245, 184, 61, .16);
  color: var(--bld-fg);
}
body.bld-easy .bld-easy-step:focus-visible { outline: 2px solid var(--bld-blue); outline-offset: 2px; }

/* Review and publish */
body.bld-easy #bldGoLiveFirst,
body.bld-easy #bldGoLiveModal .bld-golive-summary { display: none !important; }
body.bld-easy #bldGoLiveModal .bld-modal__actions {
  position: sticky;
  bottom: 0;
  padding-top: 16px;
  border-top: 1px solid var(--bld-line);
  background: var(--bld-panel);
}
@media (min-width: 1101px) {
  body.bld-easy .bld-golive-card.bld-golive-card--v2 {
    width: min(1240px, 95vw) !important;
    max-width: 1240px !important;
    max-height: min(90vh, 820px);
  }
  body.bld-easy .bld-golive-scroll {
    display: grid;
    grid-template-columns: 330px minmax(0, 1fr);
    gap: 12px 18px;
    align-items: start;
  }
  body.bld-easy #bldGoLiveList { grid-column: 1; grid-row: 1; }
  body.bld-easy #bldGoLiveChecks { grid-column: 1; grid-row: 2; }
  body.bld-easy #bldGoLiveCompare { grid-column: 2; grid-row: 1 / span 3; }
  body.bld-easy .bld-golive-frame { height: 420px; }
  body.bld-easy .bld-golive-frame iframe {
    height: 1312px;
    transform: scale(.32);
  }
  body.bld-easy .bld-golive-compare__grid.is-phone .bld-golive-frame iframe {
    height: 860px;
    transform: none;
  }
}
```

**Verification:**
- Run `node tests/theme_builder/designer_v2_contract_test.js`. Exit code 0.
- Run this brace balance check. Output must be `0`.

```powershell
node -e "const s=require('fs').readFileSync('assets/css/admin/builder.css','utf8');console.log((s.match(/{/g)||[]).length-(s.match(/}/g)||[]).length)"
```

---

## Step 9: Correct wording in the template

### File: `core/temp/admin/appearance/themes-builder.php`

**Current State:** Help, notes and the makeover dialog use outdated names (Go live, Brand, Version History, Edit › Visibility) and one false statement about what makeover changes.

**Context:**
- Do not edit `<span>Go live</span>` on `#tbPublish`. `editor_ux_contract_test.js` pins it, and `applyDesignerV2Wording()` changes the visible label at runtime.
- Do not edit the words `Make colours live`, `Save colours (private)` or `Discard colour changes` in the template. `round_a_ux_contract_test.js` pins them. `easy-studio.js` changes the visible Discard label at runtime, and `initializeGuidedWorkspace()` already changes the Save label.

**Action 1:**

```find
Edits stay private until you choose <strong>Go live</strong>.
```

```replace
Edits stay private until you publish.
```

**Action 2:**

```find
the live site only changes when you press <strong>Go live</strong>.
```

```replace
the live site only changes when you publish.
```

**Action 3:**

```find
Answer a few quick questions and we will set up a matching colour palette. Your page content stays where it is - only the colours change, and nothing goes live until you publish.
```

```replace
Four quick questions. Nothing goes live until you publish.
```

**Action 4:**

```find
nothing becomes public until you press Go live.
```

```replace
nothing becomes public until you publish.
```

**Action 5:**

```find
Open the <b>Add</b> tab on the left and click a ready-made section.
```

```replace
Choose <b>Add</b> on the left bar and click a ready-made section.
```

**Action 6:**

```find
Select the picture, open the Edit panel and paste a new image address.
```

```replace
Click the picture, then press <b>Upload picture</b> in the panel on the right.
```

**Action 7:**

```find
Open <b>Brand</b> on the left rail. Pick a preset or set your own colours, then press Save and Go live when you are happy.
```

```replace
Choose <b>Site style</b> on the left bar. Pick a ready-made look or set your own colours, press <b>Save site style privately</b>, then <b>Review &amp; publish</b> when you are happy.
```

**Action 8:**

```find
<strong>What happens when I press Go live?</strong>
```

```replace
<strong>What happens when I publish?</strong>
```

**Action 9:**

```find
switch it back on in Edit › Visibility.
```

```replace
switch it back on in the <b>Show or hide</b> tab.
```

**Action 10:**

```find
Your visitors keep seeing the current live page until you press Go live
```

```replace
Your visitors keep seeing the current live page until you publish
```

**Action 11:**

```find
<tr><td>Go live</td>
```

```replace
<tr><td>Review &amp; publish</td>
```

**Action 12:**

```find
Published versions are also available from Version History.
```

```replace
Published versions are also available from Restore points.
```

**Verification:**
- Run `php -l core/temp/admin/appearance/themes-builder.php`. Output contains `No syntax errors`.
- Run `Select-String -Path core/temp/admin/appearance/themes-builder.php -Pattern 'Version History|Edit › Visibility' | Measure-Object`. `Count` is `0`.

---

## Step 10: Correct wording in editor messages

### File: `assets/js/builder/editor-app.js`

**Current State:** Messages name the removed "Make colours live" button and use "Go live" for publishing.

**Context:**
- `isGuidedWorkspace()` is a function in scope at the toast location and returns a boolean.
- Each `find` is part of a JavaScript string. Keep surrounding quotes and commas unchanged.

**Action 1:**

```find
toast("Colours saved privately. Press \u2018Make colours live\u2019 when you are ready.", "info", 5000);
```

```replace
toast(isGuidedWorkspace() ? "Site style saved privately. Choose Review & publish when you are ready." : "Colours saved privately. Press \u2018Make colours live\u2019 when you are ready.", "info", 5000);
```

**Action 2:**

```find
restored to your draft. Press Go live to make it public.
```

```replace
restored to your draft. Publish it to make it public.
```

**Action 3:**

```find
The live site only changes when you press Go live.
```

```replace
The live site only changes when you publish.
```

**Action 4:**

```find
Open the item, save it, and press Go live again.
```

```replace
Open the item, save it, and publish again.
```

**Action 5:**

```find
Fix it in the Edit panel, then press Go live again.
```

```replace
Fix it in the Edit panel, then publish again.
```

**Action 6:**

```find
"Font pairing applied - save the colour draft and go live to publish it.",
```

```replace
"Font pairing applied. Save your site style to keep it.",
```

**Action 7:**

```find
"Button style applied - save the colour draft and go live to publish it.",
```

```replace
"Button style applied. Save your site style to keep it.",
```

**Action 8:**

```find
Every time you press Go live, a restore point appears here
```

```replace
Every time you publish, a restore point appears here
```

**Verification:**
- Run `node --check assets/js/builder/editor-app.js`. Exit code 0.
- Run `Select-String -Path assets/js/builder/editor-app.js -Pattern 'press Go live' | Measure-Object`. `Count` is `0`.

---

## Step 11: Make picture editing upload-first

### File: `assets/js/builder/friendly-inspector.js`

**Current State:** The picture field label is "Picture link (URL)". The Step 8 CSS already moves Upload above the address field in Easy Studio.

**Context:** The edit is inside a JavaScript string concatenation that builds HTML. Keep quotes and the trailing `+`.

**Action 1:**

```find
<label class="fi-label">Picture link (URL)</label>
```

```replace
<label class="fi-label">Or paste a picture address</label>
```

**Action 2:**

```find
<div class="fi-help">Paste the web address of the picture, or upload one below.</div>
```

```replace
<div class="fi-help">Use this only if your picture is already online.</div>
```

**Verification:**
- Run `node --check assets/js/builder/friendly-inspector.js`. Exit code 0.
- Run `node tests/theme_builder/inspector_image_contract_test.js`. Exit code 0.

---

## Step 12: Update existing browser tests

### File: `tests/theme_builder/builder-beginner-workspace.spec.js`

**Current State:** Line 69 expects the long Save label.

**Context:** Playwright (`@playwright/test`). Easy Studio shows "Save" on the Perfect theme.

**Action:**

```find
await expect(page.locator("#tbSave")).toContainText("Save page privately");
```

```replace
await expect(page.locator("#tbSave")).toHaveText("Save");
```

**Verification:** Run `Select-String -Path tests/theme_builder/builder-beginner-workspace.spec.js -Pattern 'Save page privately' | Measure-Object`. `Count` is `0`.

### File: `tests/theme_builder/builder-zzz-first-owner.spec.js`

**Current State:** Line 45 expects the long Save label.

**Context:** Playwright. Same label change as above.

**Action:**

```find
await expect(page.locator("#tbSave")).toContainText("Save page privately");
```

```replace
await expect(page.locator("#tbSave")).toHaveText("Save");
```

**Verification:** Run `Select-String -Path tests/theme_builder/builder-zzz-first-owner.spec.js -Pattern 'Save page privately' | Measure-Object`. `Count` is `0`.

### File: `tests/theme_builder/builder-library-viewport.spec.js`

**Current State:** The tests click `#bldMakeoverApply` directly and interact with fields from every makeover question at once.

**Context:** Playwright. In Easy Studio only the current question is displayed, and Apply is displayed on question 4. `[data-easy-step-goto="N"]` opens question N.

**Action 1:** Replace all occurrences. Expected count: `3`.

```find-all
    await page.locator("#bldMakeoverApply").click();
```

```replace
    await page.locator('[data-easy-step-goto="4"]').click();
    await page.locator("#bldMakeoverApply").click();
```

**Action 2:**

```find
    await page.selectOption("#bldMakeoverTemplate", "template-dashboard-hero");
```

```replace
    await page.locator('[data-easy-step-goto="4"]').click();
    await page.selectOption("#bldMakeoverTemplate", "template-dashboard-hero");
```

**Action 3:**

```find
    await page.locator('.bld-palette-card:has(input[value="cyan"])').click();
```

```replace
    await page.locator('[data-easy-step-goto="2"]').click();
    await page.locator('.bld-palette-card:has(input[value="cyan"])').click();
```

**Verification:**
- Run `Select-String -Path tests/theme_builder/builder-library-viewport.spec.js -Pattern 'data-easy-step-goto' | Measure-Object`. `Count` is `5`.

---

## Step 13: Add Easy Studio contract and browser tests

### File: `tests/theme_builder/easy_studio_contract_test.js`

**Current State:** The file does not exist.

**Context:** CommonJS Node script using `fs` and `path`. It reads source files and does not need a server. Pattern: `tests/theme_builder/guided_studio_contract_test.js`.

**Action:** Create the file.

```create
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const template = read("core/temp/admin/appearance/themes-builder.php");
const editor = read("assets/js/builder/editor-app.js");
const css = read("assets/css/admin/builder.css");
const build = read("build_builder_assets.cjs");
const moduleSource = read("assets/js/builder/easy-studio.js");

function count(text, needle) {
  return text.split(needle).length - 1;
}

const checks = [
  ["body carries the Easy Studio class", template.includes('<body class="builder-active<?= $builderEasyStudio ? " bld-easy" : "" ?>">')],
  ["Easy Studio is limited to Perfect", template.includes('&& $builderTheme === "Perfect"') && template.includes('($_GET["studio"] ?? "easy") !== "guided"')],
  ["module loads before the editor", template.indexOf("assets/js/builder/easy-studio.js") < template.indexOf('assets/js/builder/editor-app.js")')],
  ["module is in the build list", build.includes('"assets/js/builder/easy-studio.js"')],
  ["page button exists once", count(template, 'id="bldEasyPageButton"') === 1],
  ["Swap design starts hidden", template.includes('aria-label="Swap design" hidden')],
  ["existing page list is kept", count(template, 'id="tbPageSelect"') === 1],
  ["existing shell class line is unchanged", template.includes('<?= $guidedWorkspace ? " bld-guided" : "" ?>"')],
  ["editor mounts the module once", count(editor, "window.ThemeBuilderEasyStudio.mount(editor, {") === 1],
  ["swap uses the existing replace control", editor.includes('document.getElementById("selectionReplace")')],
  ["module does not touch the network", !/fetch\(|XMLHttpRequest|sendBeacon/.test(moduleSource)],
  ["module does not change saved content", !/setComponents|getHtml|\.addClass\(|\.remove\(\)/.test(moduleSource)],
  ["every new layout rule is scoped", css.includes("body.bld-easy .bld-guided.builder-shell .builder-topbar")],
  ["publish rules use the body scope", css.includes("body.bld-easy #bldGoLiveModal .bld-golive-summary")],
  ["stale site style message is guided-aware", editor.includes('isGuidedWorkspace() ? "Site style saved privately.')],
];

let failed = 0;
checks.forEach(function (check) {
  if (check[1]) {
    console.log("PASS " + check[0]);
  } else {
    failed += 1;
    console.error("FAIL " + check[0]);
  }
});
if (failed) {
  console.error("easy_studio_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("easy_studio_contract_test: all " + checks.length + " checks passed");
```

**Verification:**
- Run `node tests/theme_builder/easy_studio_contract_test.js`. Last line is `easy_studio_contract_test: all 15 checks passed`.

### File: `tests/theme_builder/builder-easy-studio.spec.js`

**Current State:** The file does not exist.

**Context:** Playwright ES module. The file name matches the `builder-[a-z.-]+\.spec\.js` pattern in `playwright.config.js`. The test requires `THEME_BUILDER_STORAGE_STATE`. Saves are mocked using `page.route`, as in `builder-beginner-workspace.spec.js`.

**Action:** Create the file.

```create
import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the isolated fixture state");

const BASE = "/admin/appearance/themes/Perfect/builder";
const PAGE_URL = BASE + "?page=dashboard&debug=1";

async function mockSaves(page) {
  await page.route(/\/builder\/save\?page=/, async (route) => {
    const slug = new globalThis.URL(route.request().url()).searchParams.get("page");
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, page: slug, checksum: "easy-test" }),
    });
  });
}

async function open(page, url = PAGE_URL) {
  await page.goto(url);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

test.describe("Perfect Easy Studio", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("uses a single top row and moves secondary controls", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await expect(page.locator("body")).toHaveClass(/bld-easy/);
    const height = await page.locator(".builder-topbar")
      .evaluate((node) => node.getBoundingClientRect().height);
    expect(height).toBeLessThanOrEqual(72);
    await expect(page.locator("#builderRail #tbModeToggle")).toBeVisible();
    await expect(page.locator(".canvas-footer #bldSampleNote")).toContainText("sample customer data");
    await expect(page.locator("#tbBack span")).toHaveText("Exit");
    await expect(page.locator("#tbThemeToggle")).toBeHidden();
  });

  test("page button shows the page and opens Pages", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const button = page.locator("#bldEasyPageButton");
    await expect(button).toBeVisible();
    await expect(page.locator("#bldEasyPageName")).not.toHaveText("Page");
    await button.click();
    await expect(page.locator("#bldPageNavigator")).toBeVisible();
    await expect(page.locator("#bldPageSearch")).toBeVisible();
  });

  test("ready-made questions appear one at a time", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator('#builderRail [data-rail-tab="add"]').click();
    if (!(await page.locator("#tbMakeoverMenu").isVisible())) {
      await page.locator("#tbToggleBlocks").click();
    }
    await page.locator("#tbMakeoverMenu").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute("aria-hidden", "false");
    const steps = page.locator("#bldMakeoverModal .bld-makeover-step");
    await expect(steps.nth(0)).toBeVisible();
    await expect(steps.nth(1)).toBeHidden();
    await expect(page.locator("#bldMakeoverApply")).toBeHidden();
    await page.locator("#bldMakeoverModal .tb-btn--primary", { hasText: "Next" }).click();
    await expect(steps.nth(1)).toBeVisible();
    await page.locator('[data-easy-step-goto="4"]').click();
    await expect(page.locator("#bldMakeoverApply")).toBeVisible();
    await page.locator("#bldMakeoverCancel").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute("aria-hidden", "true");
  });

  test("site style shows logo first and removes the old live button", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
    const order = await page.evaluate(() => ({
      logo: document.querySelector("#bldLogoInput").closest(".bld-brand-section").getBoundingClientRect().top,
      presets: document.querySelector("#bldColorPresets").getBoundingClientRect().top,
    }));
    expect(order.logo).toBeLessThan(order.presets);
    await expect(page.locator("#bldColorPublish")).toBeHidden();
    await expect(page.locator("#bldColorApply")).toHaveText("Save site style privately");
    await page.locator("#bldColorCancel").click();
  });

  test("the toolbar never overflows at supported widths", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    for (const width of [640, 720, 900, 1024, 1180, 1280, 1440, 1600]) {
      await page.setViewportSize({ width, height: 820 });
      await expect(page.locator("#tbPublish")).toBeVisible();
      const metrics = await page.evaluate(() => {
        const bar = document.querySelector(".builder-topbar");
        const foot = document.querySelector(".canvas-footer");
        return {
          bar: bar.scrollWidth - bar.clientWidth,
          foot: foot.scrollWidth - foot.clientWidth,
          doc: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        };
      });
      expect(metrics.bar, "top bar at " + width).toBeLessThanOrEqual(1);
      expect(metrics.foot, "footer at " + width).toBeLessThanOrEqual(1);
      expect(metrics.doc, "document at " + width).toBeLessThanOrEqual(1);
    }
  });

  test("the opt-out keeps the previous guided workspace", async ({ page }) => {
    await mockSaves(page);
    await open(page, PAGE_URL + "&studio=guided");
    await expect(page.locator("body")).not.toHaveClass(/bld-easy/);
    await expect(page.locator("#builderShell")).toHaveClass(/bld-guided/);
    await expect(page.locator("#bldEasyPageButton")).toHaveCount(0);
    await expect(page.locator("#tbSave")).toContainText("Save page privately");
  });
});
```

**Verification:**
- Run `npx playwright test --list -c tests/theme_builder/playwright.config.js builder-easy-studio`. Output lists `6 tests`.

---

## Step 14: Build and run automated checks

### File: none (commands only)

**Current State:** Source files are edited. `*.min.js` and `public/assets/` copies are stale. The template prefers `.min.js` files, so the browser would still run the old code.

**Context:** `npm run build:builder` uses terser and writes all minified and public copies.

**Action:** Run these commands in order.

```powershell
npm run build:builder
node build_builder_assets.cjs --check
npm run test:builder:js
npm run test:builder:php
```

**Verification:**
- All four commands exit with code 0.
- Run `Test-Path assets/js/builder/easy-studio.min.js, public/assets/js/builder/easy-studio.js, public/assets/js/builder/easy-studio.min.js`. Output is `True` three times.

---

## Step 15: Run browser tests

### File: none (commands only)

**Current State:** Browser tests have not run against the new interface.

**Context:** `tests/theme_builder/run_release_fixture.py` creates a disposable database and local server. It requires `DB_HOST`, `DB_USER`, `DB_PASS`. It does not use the live admin login. Skip this step and report "browser tests not run" if those variables are not provided by the user. Do not guess a password.

**Action:** Run from the application root.

```powershell
python tests/theme_builder/run_release_fixture.py
```

**Verification:**
- Exit code 0.
- The newest `artifacts/builder-release-*` folder has a `results.txt` or `browser.log` reporting no failed tests.
- If tests fail, write the failing test names to the Step 17 report and stop. Do not change tests to make them pass.

---

## Step 16: Visual checks

### File: none (manual checks in a browser)

**Current State:** Automated tests do not judge appearance.

**Context:** Open `/admin/appearance/themes/Perfect/builder?page=dashboard`. Use a browser window sized to each width below. Compare against `docs/theme-builder-easy-studio/images/`.

**Action:** Confirm each row. Do not press Review & publish's final confirm button on a live site.

| Check | Expected |
|---|---|
| Top bar at 1440 px | One row. Nothing clipped. |
| Top bar at 1280 px | One row. Device buttons show icons only. |
| Top bar at 1024 px and 720 px | Two rows. Save and Review & publish visible. |
| Click page button | Pages panel opens with search focused. |
| Click a section you added | Floating toolbar shows Copy, Swap design, Hide, Delete, Edit. |
| Click Swap design | Replace dialog opens. |
| Click a panel-managed section | Swap design is absent. |
| Open Site style | 400 px wide. Logo first. Cancel and Save site style privately at the bottom. |
| Change a colour, then save | Message says "Site style saved privately". Top status says "Saved privately". |
| Change "View as" to new customer in the footer | Preview reloads with new-customer sample data. Nothing is marked unsaved. |
| Open the ⋯ menu, choose Light or dark editor | Editor colours switch. The page preview does not. |
| Start from a ready-made page | One question at a time. Apply makeover only on question 4. |
| Open Review & publish at 1440 px | Two columns with larger previews. |
| Open Home (URL without `?page=`) at 1440×900 | Six main task cards visible without scrolling. |
| Add `&studio=guided` to the URL | Previous two-row guided workspace appears. |
| Add `&workspace=classic` to the URL | Previous workspace appears with no Easy Studio controls. |

**Verification:** Every row matches. Record any mismatch in the Step 17 report.

---

## Step 17: Report

### File: `docs/theme-builder-easy-studio/EXECUTION_REPORT.md`

**Current State:** The file does not exist.

**Context:** Plain Markdown. Report facts only. A check that was not run must be marked `NOT RUN`.

**Action:** Create the file using this template and fill in every value in square brackets.

```create
# Easy Studio execution report

Date: [YYYY-MM-DD]

| Step | Result | Notes |
| --- | --- | --- |
| 0 Baseline | [PASS, FAIL or NOT RUN] | [notes] |
| 1 Switch and module load | [PASS, FAIL or NOT RUN] | [notes] |
| 2 Module | [PASS, FAIL or NOT RUN] | [notes] |
| 3 Build list | [PASS, FAIL or NOT RUN] | [notes] |
| 4 Unit tests | [PASS, FAIL or NOT RUN] | [notes] |
| 5 Editor connection | [PASS, FAIL or NOT RUN] | [notes] |
| 6 Template controls | [PASS, FAIL or NOT RUN] | [notes] |
| 7 Home and Site style markup | [PASS, FAIL or NOT RUN] | [notes] |
| 8 CSS | [PASS, FAIL or NOT RUN] | [notes] |
| 9 Template wording | [PASS, FAIL or NOT RUN] | [notes] |
| 10 Editor wording | [PASS, FAIL or NOT RUN] | [notes] |
| 11 Picture field | [PASS, FAIL or NOT RUN] | [notes] |
| 12 Existing tests updated | [PASS, FAIL or NOT RUN] | [notes] |
| 13 New tests | [PASS, FAIL or NOT RUN] | [notes] |
| 14 Build and automated checks | [PASS, FAIL or NOT RUN] | [notes] |
| 15 Browser tests | [PASS, FAIL or NOT RUN] | [notes] |
| 16 Visual checks | [PASS, FAIL or NOT RUN] | [notes] |

## Mismatches and failures

[List each one, or write None.]
```

**Verification:** Every `[...]` placeholder is replaced.

---

## Rollback

- **Temporary, per user:** add `&studio=guided` to the builder URL.
- **For everyone, no code removal:** in `themes-builder.php`, change `($_GET["studio"] ?? "easy")` to `($_GET["studio"] ?? "guided")`, then run nothing else. The body class stops being added and all Easy Studio CSS and JS become inactive.
- **Full:** copy the 6 files in `backups/easy-studio-pre/` back to their original paths, delete `assets/js/builder/easy-studio.js`, then run `npm run build:builder`.
