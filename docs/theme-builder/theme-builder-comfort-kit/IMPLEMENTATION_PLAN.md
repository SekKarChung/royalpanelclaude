# Perfect theme builder: Comfort Kit (Round G) UI/UX recommendation and implementation plan

Prepared: 2026-11-11
Route: `/admin/appearance/themes/Perfect/builder`
Application root (every path below is relative to it): `C:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`
Executor: Mini Codex. Part 1 explains the design and needs no edits. Part 2 is the work: follow its steps in order.

---

# Part 1: Recommendation

## 1.1 What was checked, and what was not

- Read in full or in the relevant parts: `core/temp/admin/appearance/themes-builder.php`, `assets/js/builder/editor-app.js`, `friendly-inspector.js`, `easy-studio.js`, `beginner-workspace.js`, `assets/css/admin/builder.css`, `build_builder_assets.cjs`, `package.json`, the Easy Studio plan and its execution report, and the browser specs in `tests/theme_builder/`.
- **Not checked: the running builder.** `http://127.0.0.1:8080/admin/...` shows the administrator sign-in, and no valid admin session was available. Every finding below comes from source code, not from a screen. Step 11 is the visual check a person must do.
- The code in Part 2 was written first in a scratch folder and checked there: `node --check`, the project ESLint rules, the unit test in Step 6, and a browser run against a stub page (fake editor, real DOM, scaled preview frame). The search-and-replace steps were applied to a scratch copy of the six real files and the contract test in Step 7 passed on that copy. Nothing in the application was changed.
- The pictures are mockups drawn in HTML (`docs/theme-builder-comfort-kit/mockups.html`), not screenshots.

## 1.2 Where the builder stands

Rounds A to E, the guided workspace and Easy Studio already gave the builder: a one-row top bar, a page button, Home with task cards, a Pages panel with an outline, a compact Add panel with previews, a labelled on-page toolbar, a direct Edit panel with Words / Look / Show or hide, Site style with logo first, a stepper for ready-made pages, plain save wording, undo after delete, restore points, a search palette, a shortcut list and a two-column publish review. The last full browser run recorded in `docs/theme-builder-easy-studio/EXECUTION_REPORT.md` is 116 passed, 0 failed.

So the screens are in good order. What is still missing is smaller and more basic: **the builder does not answer the gestures a non-technical person tries first**, the ones they know from Word, Canva and their phone.

## 1.3 Findings (all verified in source)

| # | What a beginner tries | What happens today | Evidence |
|---|---|---|---|
| 1 | Right-click a headline or section, expecting a menu | The browser's own menu appears (Back, Reload, Inspect), which has nothing to do with the page being designed. | No `contextmenu` handler in any file under `assets/js/builder/` |
| 2 | Rest the mouse on an icon to learn what it does | A small grey browser label after about a second. It cannot show a second line or the shortcut, and it does not appear for keyboard users. | Controls use `title="..."` only (`themes-builder.php:382-401`, `:692-699`); no tooltip code exists |
| 3 | Double-click theme text to type over it | The text is selected, and nothing else happens. The words box is in the Edit panel on the other side of the screen. Only text the owner added can be typed on the page. | `friendly-inspector.js:2579-2581` shows the "double-click" tip only when `isBaseNode` is false |
| 4 | Drag a picture file from the desktop onto the builder | Nothing in the builder accepts it. A page that does not handle a dropped file leaves it to the browser, which normally opens the file in the tab in place of the page. | Picture and logo inputs are click-only (`friendly-inspector.js:2698-2702`, `themes-builder.php:846-853`); no file in `assets/js/builder/` reads `dataTransfer.files` or `clipboardData` |
| 5 | Copy a picture and press Ctrl V | Nothing. | No `paste` handler for files |
| 6 | Type a long headline | No feedback until they open the phone preview and see it wrap to four lines. | The words box (`friendly-inspector.js:2574`) has no length guidance |

None of these is a missing feature. Each one is a moment where the person does the natural thing and the screen stays silent, which teaches them that the tool is hard.

## 1.4 Design principle for this round

**Familiar gestures do the expected thing, and they all lead to controls that already exist.** No new action, no new save path, no new permission rule. The right-click menu presses the same buttons as the on-page toolbar; a dropped file goes into the same upload input as the Upload button. If the toolbar would refuse an action, the menu shows it greyed out.

## 1.5 The design

### Right-click menu and explain bubbles

![Right-click menu and explain bubble](images/01-right-click-and-explain.png)

1. **Right-click menu.** Right-clicking anything on the page selects it (with the builder's existing click rules) and opens a menu at the pointer: Edit words and look, Make a copy, Swap design, Move up, Move down, Hide or show on this device, Delete, Undo last change. The first line names what was clicked. Items the toolbar has disabled are shown greyed out with one line of explanation; items the toolbar hides are left out. Arrow keys, Enter and Escape work. Shift+F10 opens it from the keyboard. Escape closes only the menu and keeps the selection.
2. **Explain bubble.** Resting the mouse for 0.45 s on any button in the top bar, the left rail, the on-page toolbar or the footer shows a dark bubble: a name, one plain sentence, and the shortcut when there is one. Keyboard focus shows it at once. Pressing the button hides it. The browser's grey label is suppressed only while the bubble is open.

### Double-click to type, and a length guide

![Double-click to type and the length guide](images/02-double-click-and-length-guide.png)

1. **Double-click words on the page.**
2. The Edit panel opens on Words, the cursor is in the Text box and the current words are selected, so typing replaces them. The box flashes amber once so the eye finds it. Text the owner added keeps today's behaviour (typing on the page).
3. **Length guide.** A small bar and one sentence sit under the Text box: "11 characters. Good length for a button." or "71 characters. Long for a headline: it may take 3 lines on a phone." It is advice only. It never blocks typing or saving.

### Drop or paste a picture

![Drop or paste a picture](images/03-drop-a-picture.png)

1. **Drop on the Edit panel.** While a file is dragged over the window, the picture box in the Edit panel shows a dashed blue outline. Dropping the file there, or on the preview while a picture is selected, uploads it through the existing upload control. Copy and Ctrl V does the same when a picture is selected.
2. **Drop on the logo or favicon button** in Site style.
3. **A file dropped anywhere else is refused politely.** The builder stays open and a notice says where to drop it. A file that is not PNG, JPG, GIF or WebP gets its own notice.

## 1.6 Exact rules

| Rule | Value |
|---|---|
| Bubble delay | 450 ms after the pointer enters; 0 ms on keyboard focus |
| Bubble position | Centred under the control, 10 px gap; above it when there is no room below; never closer than 8 px to a window edge |
| Menu position | Top-left corner at the pointer; flips above the pointer when `y + height + 8 > window height`; never closer than 8 px to a window edge |
| Pointer position inside the scaled preview | `x_builder = frame.left + x_preview * (frame.width / frame.clientWidth)`, the same for y |
| Headline (`h1` to `h6`) | Good up to 60 characters |
| Button (`a`, `button`, or a class containing `btn` or `button`) | Good up to 25 characters |
| Any other text | Good up to 300 characters |
| Length bar fill | `round(length / limit * 100)` percent, at most 100 |
| Accepted picture types | `image/png`, `image/jpeg`, `image/gif`, `image/webp` (the same list as the existing upload inputs) |
| When the gestures are off | Preview mode (`body.is-preview-mode`), while the builder is busy (`body.builder-is-busy`), and while text is being typed on the page |
| Where the round applies | Only when `<body>` has the class `bld-easy` (Perfect theme, Easy Studio). Other themes, `?designer=classic`, `?workspace=classic` and `?studio=guided` are unchanged |

## 1.7 Out of scope for this plan

- No change to save, publish, draft, permission, sanitiser, upload or database code. No new endpoint.
- No change to `friendly-inspector.js`, `easy-studio.js`, `beginner-workspace.js`, `task-coach.js` or any PHP library file.
- No change to the storefront.
- Touch-only tablets get no bubbles (no hover) and no right-click menu. The on-page toolbar remains their way to act.

## 1.8 Recommended next, not built here

These are suggestions for later rounds. They were not designed in detail and their cost was not measured.

| Idea | Why it helps a non-technical owner | Why it is not in this plan |
|---|---|---|
| "Fill in the page" view: every word and picture on the page as one form, top to bottom | A form is the most familiar screen there is. No hunting on the page | It must write through the inspector's owner-bound text code. That needs its own design and tests |
| Small page pictures in the Pages panel | People recognise a page by its look faster than by its name | Needs a server-rendered thumbnail per page |
| Publish one page and keep the others private | Today the review publishes everything that is waiting | Needs changes to the publish batch on the server |
| Crop and resize a picture after upload | Owners upload phone photos that are the wrong shape | New image handling on the server |
| A recorded test with 5 owners who have never used the builder | It is the only way to know which of these matter | Needs people, not code |

---

# Part 2: Implementation plan

## Rules for the executor

1. Work from the application root. Do the steps in order. Do not start a step until the Verification of the step before it has passed.
2. A section headed `File:` changes that one file and no other.
3. "Find" text is one line. Match it exactly, including leading spaces. It must occur exactly once in the file. If it occurs zero times or more than once, stop and report; do not guess and do not use a pattern.
4. `themes-builder.php`, `editor-app.js` and `builder.css` may use Windows line endings (CRLF). Keep the line endings the file already has. Never reformat a file.
5. Do not edit any `*.min.js` file or anything under `public/`. Step 10 generates them.
6. Do not add a package, a CDN link, a database migration or a server endpoint.
7. Use only these libraries, which are already in the project: browser DOM APIs, GrapesJS through the `editor` object that already exists, Font Awesome class names, Node `assert`, `@playwright/test`.
8. If a Verification fails, undo that step's edit from the Step 0 backup, then report the command, its output and the step number. Do not continue.
9. Write the result of every Verification into `docs/theme-builder-comfort-kit/EXECUTION_REPORT.md` (format at the end of this plan). A test that was skipped is recorded as SKIPPED, never as PASS.

## File map

| Step | File | Action |
|---|---|---|
| 1 | `assets/js/builder/comfort-kit.js` | Create |
| 2 | `build_builder_assets.cjs` | 1 replacement |
| 3 | `core/temp/admin/appearance/themes-builder.php` | 3 replacements |
| 4 | `assets/js/builder/editor-app.js` | 1 replacement |
| 5 | `assets/css/admin/builder.css` | Append a block at the end |
| 6 | `tests/theme_builder/comfort_kit_test.cjs` | Create |
| 7 | `tests/theme_builder/comfort_kit_contract_test.js` | Create |
| 8 | `package.json` | 1 replacement |
| 9 | `tests/theme_builder/builder-comfort-kit.spec.js` | Create |
| 10 | (none) | Build and run automated checks |
| 11 | (none) | Visual check by a person |

---

## Step 0: Baseline and backups

**Action:** run these commands from the application root.

```bash
mkdir -p backups/comfort-kit-pre
cp core/temp/admin/appearance/themes-builder.php backups/comfort-kit-pre/themes-builder.php
cp assets/js/builder/editor-app.js backups/comfort-kit-pre/editor-app.js
cp assets/css/admin/builder.css backups/comfort-kit-pre/builder.css
cp build_builder_assets.cjs backups/comfort-kit-pre/build_builder_assets.cjs
cp package.json backups/comfort-kit-pre/package.json
npm run test:builder:js
npm run test:builder:php
```

**Verification:**
- `backups/comfort-kit-pre/` holds 5 files.
- Both `npm run` commands exit with code 0. If either fails before any edit, stop and report: the baseline is not clean and this plan must not be applied on top of it.
- `grep -c "bld-ck-" assets/css/admin/builder.css` prints `0`, and `assets/js/builder/comfort-kit.js` does not exist. If either is false, this plan was already applied: stop.

---

## Step 1: Create the module

### File: `assets/js/builder/comfort-kit.js`

**Context the executor needs:**
- Imports: none. This is a plain script (no `import`, no `require`). It runs in the browser before `editor-app.js`.
- Globals it reads: `window`, `document`, `navigator`, `requestAnimationFrame`, `cancelAnimationFrame`, `setTimeout`, `clearTimeout`, `MutationObserver`, `MouseEvent`, `Event`, `DataTransfer`.
- Global it creates: `window.ThemeBuilderComfortKit` (frozen object).
- Types:
  - `Bridge = { notify: (message: string, kind: "info" | "warn") => void }`
  - `Meter = { state: "empty" | "good" | "long", percent: number, message: string }`
  - `Tip = { title: string, body: string, keys: string } | null`
  - `SourceState = { present: boolean, hidden: boolean, disabled: boolean }`
  - `MenuEntry = { separator: true } | { key, source, label, icon, keys: string, danger: boolean, disabled: boolean }`
- Existing element ids it reads (all are in `themes-builder.php` today): `builderShell`, `friendlyInspector`, `ftEdit`, `ftDuplicate`, `ftSwap`, `ftMoveUp`, `ftMoveDown`, `ftHideDevice`, `ftDelete`, `tbUndo`, `crumbComponentItem`, `crumbComponentName`, `crumbSectionItem`, `crumbSectionName`.
- Existing selectors it reads: `textarea[data-fi-action="content"]`, `[data-fi-tab-btn="content"]`, `input[data-fi-upload]`, `.fi-upload-row`, `.fi-row`, `.bld-brand-upload`, `.builder-panel--right`, `.builder-topbar`, `.builder-rail`, `.bld-floating-toolbar`, `.canvas-footer`.
- Editor API it uses: `editor.on`, `editor.off`, `editor.getSelected()`, `editor.Canvas.getDocument()`, `editor.Canvas.getFrameEl()`, and on the selected component `getEl()`, `get("tagName")`, `getClasses()`.

**Current State:** the file does not exist.

**Action:** create the file with exactly this content. Do not shorten it, reorder it or rename anything.

**Code:**

```javascript
(function () {
  "use strict";

  // Comfort Kit: gestures people already know from other apps.
  // Presentation only. It never saves, publishes, or edits the layout itself:
  // every action is forwarded to a control that already exists on the page.

  var ACCEPTED_TYPES = ["image/png", "image/jpeg", "image/gif", "image/webp"];
  var LIMITS = { headline: 60, button: 25, text: 300 };
  var GOOD_COPY = {
    headline: "Good length for a headline.",
    button: "Good length for a button.",
    text: "Good length for a paragraph."
  };
  var LONG_COPY = {
    headline: "Long for a headline: it may take 3 lines on a phone.",
    button: "Long for a button: it may be cut off on a phone.",
    text: "Long paragraph: consider splitting it in two."
  };
  var TIP_DELAY_MS = 450;
  var TIP_SCOPE = ".builder-topbar, .builder-rail, .bld-floating-toolbar, .canvas-footer";
  var TIP_TARGET = "button, a, [role='button']";
  var MOD = typeof navigator !== "undefined" && /Mac|iPhone|iPad/.test(String(navigator.platform || ""))
    ? "Cmd"
    : "Ctrl";

  // key -> [title, explanation, shortcut]. "Mod" becomes Ctrl or Cmd.
  var TIPS = {
    tbBack: ["Exit", "Leaves the designer and returns to your themes.", ""],
    bldEasyPageButton: ["Change page", "Opens the list of pages so you can pick another page to edit.", ""],
    tbUndo: ["Undo", "Takes back your last change on this page.", "Mod Z"],
    tbRedo: ["Redo", "Puts back the change you just undid.", "Mod Shift Z"],
    tbSave: ["Save", "Keeps your changes private. Customers do not see them until you publish.", "Mod S"],
    tbPublish: ["Review & publish", "Shows what will change, then puts it on your live website when you confirm.", "Mod Shift S"],
    tbMoreToggle: ["More tools", "Restore points, editor colours and other tools you rarely need.", ""],
    ftMoveUp: ["Move up", "Moves the selected part one place higher on the page.", "Alt Up"],
    ftMoveDown: ["Move down", "Moves the selected part one place lower on the page.", "Alt Down"],
    ftDuplicate: ["Make a copy", "Adds an identical copy of the selected part.", "Mod D"],
    ftSwap: ["Swap design", "Replaces this section with a different ready-made design. Undo brings the old one back.", ""],
    ftHideDevice: ["Hide on this device", "Hides the selected part on the device size you are previewing. Click again to show it.", ""],
    ftDelete: ["Delete", "Removes the selected part from this page. You can undo it.", "Delete"],
    ftEdit: ["Edit", "Opens the Edit panel to change words, pictures and colours.", ""],
    "device:Desktop": ["Desktop preview", "Shows the page as it looks on a computer.", ""],
    "device:Tablet": ["Tablet preview", "Shows the page as it looks on a tablet.", ""],
    "device:Mobile": ["Phone preview", "Shows the page as it looks on a phone. Most customers visit on a phone.", ""],
    "rail:pages": ["Pages", "Choose which page to edit.", ""],
    "rail:add": ["Add", "Add ready-made sections such as banners, pricing and FAQ.", ""],
    "rail:brand": ["Site style", "Logo, colours, fonts and buttons for your whole website.", ""],
    "rail:help": ["Help", "Answers, short guides and keyboard shortcuts.", ""]
  };

  // Each item forwards to an existing control. That control's own hidden and
  // disabled state decides whether the item is offered.
  var MENU_ITEMS = [
    { key: "edit", source: "ftEdit", label: "Edit words and look", icon: "fa-solid fa-pen", keys: "" },
    { key: "copy", source: "ftDuplicate", label: "Make a copy", icon: "fa-regular fa-copy", keys: "Mod D" },
    { key: "swap", source: "ftSwap", label: "Swap design", icon: "fa-solid fa-arrows-rotate", keys: "" },
    { key: "up", source: "ftMoveUp", label: "Move up", icon: "fa-solid fa-arrow-up", keys: "" },
    { key: "down", source: "ftMoveDown", label: "Move down", icon: "fa-solid fa-arrow-down", keys: "" },
    { key: "hide", source: "ftHideDevice", label: "Hide or show on this device", icon: "fa-regular fa-eye-slash", keys: "" },
    { separator: true },
    { key: "delete", source: "ftDelete", label: "Delete", icon: "fa-regular fa-trash-can", keys: "Delete", danger: true },
    { separator: true },
    { key: "undo", source: "tbUndo", label: "Undo last change", icon: "fa-solid fa-rotate-left", keys: "Mod Z" }
  ];

  function noop() {}

  function clean(value) {
    return String(value == null ? "" : value).replace(/\s+/g, " ").trim();
  }

  function clamp(value, min, max) {
    return Math.max(min, Math.min(max, value));
  }

  function keysText(keys) {
    return clean(keys).replace(/\bMod\b/g, MOD);
  }

  // ---- Pure helpers (unit tested) -------------------------------------

  function kindFor(tagName, classNames) {
    var tag = String(tagName || "").toLowerCase();
    if (/^h[1-6]$/.test(tag)) return "headline";
    if (tag === "button" || tag === "a") return "button";
    if (/(^|[\s_-])(btn|button)([\s_-]|$)/i.test(String(classNames || ""))) return "button";
    return "text";
  }

  function textMeter(length, kind) {
    var key = Object.prototype.hasOwnProperty.call(LIMITS, kind) ? kind : "text";
    var limit = LIMITS[key];
    var count = Math.max(0, Math.floor(Number(length) || 0));
    if (count === 0) {
      return { state: "empty", percent: 0, message: "No words yet. Type here to fill this in." };
    }
    var counted = count + " character" + (count === 1 ? "" : "s") + ". ";
    if (count <= limit) {
      return { state: "good", percent: Math.round((count / limit) * 100), message: counted + GOOD_COPY[key] };
    }
    return { state: "long", percent: 100, message: counted + LONG_COPY[key] };
  }

  function tipFor(key, label, title) {
    if (Object.prototype.hasOwnProperty.call(TIPS, key)) {
      var known = TIPS[key];
      return { title: known[0], body: known[1], keys: keysText(known[2]) };
    }
    var heading = clean(label);
    var body = clean(title);
    if (!heading && !body) return null;
    if (!heading) {
      heading = body;
      body = "";
    }
    if (body === heading) body = "";
    return { title: heading, body: body, keys: "" };
  }

  // read(id) -> { present, hidden, disabled } for an existing control.
  function menuModel(read) {
    var out = [];
    MENU_ITEMS.forEach(function (item) {
      if (item.separator) {
        if (out.length && !out[out.length - 1].separator) out.push({ separator: true });
        return;
      }
      var state = read(item.source) || {};
      if (!state.present || state.hidden) return;
      out.push({
        key: item.key,
        source: item.source,
        label: item.label,
        icon: item.icon,
        keys: keysText(item.keys),
        danger: item.danger === true,
        disabled: state.disabled === true
      });
    });
    while (out.length && out[out.length - 1].separator) out.pop();
    return out;
  }

  // Keeps a box of width x height inside the window, 8 px from every edge.
  function placeMenu(x, y, width, height, viewportWidth, viewportHeight) {
    var left = clamp(x, 8, Math.max(8, viewportWidth - width - 8));
    var top = y + height + 8 > viewportHeight ? y - height : y;
    return {
      left: Math.round(left),
      top: Math.round(clamp(top, 8, Math.max(8, viewportHeight - height - 8)))
    };
  }

  // Converts a point inside the (possibly scaled) preview frame to a point
  // in the builder window.
  function framePoint(frameRect, frameClientWidth, frameClientHeight, x, y) {
    var scaleX = frameRect.width / (frameClientWidth || 1);
    var scaleY = frameRect.height / (frameClientHeight || 1);
    return { x: frameRect.left + x * scaleX, y: frameRect.top + y * scaleY };
  }

  function isPictureFile(file) {
    return !!file && ACCEPTED_TYPES.indexOf(String(file.type || "").toLowerCase()) !== -1;
  }

  // ---- DOM helpers ----------------------------------------------------

  function byId(id) {
    return document.getElementById(id);
  }

  function blocked() {
    var classes = document.body.classList;
    return classes.contains("is-preview-mode") || classes.contains("builder-is-busy");
  }

  function isShown(node) {
    return !!node && node.offsetParent !== null;
  }

  // Runs bind(doc) once for every preview document the editor creates.
  function onCanvasDocument(editor, flag, bind) {
    var events = "load canvas:frame:load smm:page-loaded";
    function attach() {
      var doc = editor.Canvas && editor.Canvas.getDocument ? editor.Canvas.getDocument() : null;
      if (!doc || !doc.documentElement) return;
      if (doc.documentElement.getAttribute(flag) === "1") return;
      doc.documentElement.setAttribute(flag, "1");
      bind(doc);
    }
    editor.on(events, attach);
    attach();
    return function () {
      editor.off(events, attach);
    };
  }

  // ---- 1. Explain bubbles ---------------------------------------------

  function mountTips() {
    var tip = document.createElement("div");
    tip.id = "bldCkTip";
    tip.className = "bld-ck-tip";
    tip.setAttribute("role", "tooltip");
    tip.hidden = true;
    var title = document.createElement("strong");
    title.className = "bld-ck-tip__title";
    var body = document.createElement("span");
    body.className = "bld-ck-tip__body";
    var keys = document.createElement("kbd");
    keys.className = "bld-ck-tip__keys";
    tip.appendChild(title);
    tip.appendChild(body);
    tip.appendChild(keys);
    document.body.appendChild(tip);

    var timer = null;
    var waiting = null; // element whose bubble is scheduled
    var owner = null; // element whose bubble is showing
    var pressed = null; // element the pointer pressed; no bubble until it leaves
    var canHover = !(window.matchMedia && window.matchMedia("(hover: none)").matches);

    function targetOf(node) {
      if (!node || !node.closest) return null;
      var found = node.closest(TIP_TARGET);
      if (!found || !found.closest(TIP_SCOPE) || found.closest(".bld-color-preset")) return null;
      return found;
    }

    function keyOf(node) {
      if (node.id) return node.id;
      if (node.hasAttribute("data-device")) return "device:" + node.getAttribute("data-device");
      if (node.hasAttribute("data-rail-tab")) return "rail:" + node.getAttribute("data-rail-tab");
      return "";
    }

    function hide() {
      if (timer !== null) {
        clearTimeout(timer);
        timer = null;
      }
      waiting = null;
      if (owner) {
        var kept = owner.getAttribute("data-bld-ck-title");
        if (kept !== null) {
          if (!owner.hasAttribute("title")) owner.setAttribute("title", kept);
          owner.removeAttribute("data-bld-ck-title");
        }
        if (owner.getAttribute("aria-describedby") === "bldCkTip") owner.removeAttribute("aria-describedby");
        owner = null;
      }
      tip.hidden = true;
    }

    function show(node) {
      var copy = tipFor(keyOf(node), node.getAttribute("aria-label") || node.textContent, node.getAttribute("title"));
      hide();
      if (!copy || !node.isConnected) return;
      owner = node;
      // The browser's own title bubble would repeat this one. The title is
      // put back as soon as the bubble closes.
      if (node.hasAttribute("title")) {
        node.setAttribute("data-bld-ck-title", node.getAttribute("title"));
        node.removeAttribute("title");
      }
      if (!node.hasAttribute("aria-describedby")) node.setAttribute("aria-describedby", "bldCkTip");
      title.textContent = copy.title;
      body.textContent = copy.body;
      body.hidden = !copy.body;
      keys.textContent = copy.keys;
      keys.hidden = !copy.keys;
      tip.hidden = false;
      var rect = node.getBoundingClientRect();
      var box = tip.getBoundingClientRect();
      var centre = rect.left + rect.width / 2;
      var left = clamp(centre - box.width / 2, 8, Math.max(8, window.innerWidth - box.width - 8));
      var below = rect.bottom + 10;
      var above = below + box.height + 8 > window.innerHeight;
      tip.setAttribute("data-side", above ? "above" : "below");
      tip.style.left = Math.round(left) + "px";
      tip.style.top = Math.round(above ? rect.top - box.height - 10 : below) + "px";
      tip.style.setProperty("--bld-ck-arrow", Math.round(clamp(centre - left, 14, box.width - 14)) + "px");
    }

    function onOver(event) {
      var node = targetOf(event.target);
      if (node && (node === owner || node === waiting)) return;
      hide();
      if (node !== pressed) pressed = null;
      if (!node || node === pressed || !canHover) return;
      waiting = node;
      timer = setTimeout(function () {
        timer = null;
        waiting = null;
        show(node);
      }, TIP_DELAY_MS);
    }

    function onOut(event) {
      if (!event.relatedTarget) hide();
    }

    function onDown(event) {
      pressed = targetOf(event.target);
      hide();
    }

    function onFocusIn(event) {
      var node = targetOf(event.target);
      if (!node) return;
      var viaKeyboard = false;
      try {
        viaKeyboard = node.matches(":focus-visible");
      } catch (e) {}
      if (viaKeyboard) show(node);
    }

    function onKey(event) {
      if (event.key === "Escape" && !tip.hidden) hide();
    }

    document.addEventListener("mouseover", onOver);
    document.addEventListener("mouseout", onOut);
    document.addEventListener("mousedown", onDown, true);
    document.addEventListener("focusin", onFocusIn);
    document.addEventListener("focusout", hide);
    document.addEventListener("scroll", hide, true);
    window.addEventListener("resize", hide);
    window.addEventListener("keydown", onKey, true);

    return function () {
      hide();
      document.removeEventListener("mouseover", onOver);
      document.removeEventListener("mouseout", onOut);
      document.removeEventListener("mousedown", onDown, true);
      document.removeEventListener("focusin", onFocusIn);
      document.removeEventListener("focusout", hide);
      document.removeEventListener("scroll", hide, true);
      window.removeEventListener("resize", hide);
      window.removeEventListener("keydown", onKey, true);
      if (tip.parentNode) tip.parentNode.removeChild(tip);
    };
  }

  // ---- 2. Right-click menu --------------------------------------------

  function mountMenu(editor, live) {
    var menu = document.createElement("div");
    menu.id = "bldCkMenu";
    menu.className = "bld-ck-menu";
    menu.setAttribute("role", "menu");
    menu.setAttribute("aria-label", "Actions for the selected part");
    menu.hidden = true;
    document.body.appendChild(menu);
    var openTimer = null;

    function close() {
      if (openTimer !== null) {
        clearTimeout(openTimer);
        openTimer = null;
      }
      if (menu.hidden) return;
      menu.hidden = true;
      menu.textContent = "";
    }

    function readSource(id) {
      var node = byId(id);
      return { present: !!node, hidden: !!node && node.hidden, disabled: !!node && node.disabled };
    }

    function selectedName() {
      var pairs = [["crumbComponentItem", "crumbComponentName"], ["crumbSectionItem", "crumbSectionName"]];
      for (var i = 0; i < pairs.length; i += 1) {
        var item = byId(pairs[i][0]);
        var name = byId(pairs[i][1]);
        if (item && !item.hidden && name && clean(name.textContent)) return clean(name.textContent);
      }
      return "Selected part";
    }

    function render() {
      menu.textContent = "";
      var heading = document.createElement("div");
      heading.className = "bld-ck-menu__title";
      heading.textContent = selectedName();
      menu.appendChild(heading);
      var anyDisabled = false;
      menuModel(readSource).forEach(function (item) {
        if (item.separator) {
          var line = document.createElement("div");
          line.className = "bld-ck-menu__sep";
          line.setAttribute("role", "separator");
          menu.appendChild(line);
          return;
        }
        var button = document.createElement("button");
        button.type = "button";
        button.className = "bld-ck-menu__item" + (item.danger ? " is-danger" : "");
        button.setAttribute("role", "menuitem");
        button.setAttribute("data-ck-source", item.source);
        button.disabled = item.disabled;
        if (item.disabled) anyDisabled = true;
        var icon = document.createElement("i");
        icon.className = item.icon;
        icon.setAttribute("aria-hidden", "true");
        var label = document.createElement("span");
        label.textContent = item.label;
        button.appendChild(icon);
        button.appendChild(label);
        if (item.keys) {
          var hint = document.createElement("small");
          hint.textContent = item.keys;
          button.appendChild(hint);
        }
        menu.appendChild(button);
      });
      if (anyDisabled) {
        var note = document.createElement("p");
        note.className = "bld-ck-menu__note";
        note.textContent = "Greyed-out actions are not available for this part.";
        menu.appendChild(note);
      }
    }

    function enabledItems() {
      return Array.prototype.slice.call(menu.querySelectorAll(".bld-ck-menu__item:not(:disabled)"));
    }

    function openAt(x, y) {
      close();
      if (blocked() || !editor.getSelected()) return;
      render();
      menu.hidden = false;
      var box = menu.getBoundingClientRect();
      var spot = placeMenu(x, y, box.width, box.height, window.innerWidth, window.innerHeight);
      menu.style.left = spot.left + "px";
      menu.style.top = spot.top + "px";
      var first = enabledItems()[0];
      if (first) first.focus({ preventScroll: true });
    }

    function toBuilderPoint(x, y) {
      var frame = editor.Canvas.getFrameEl();
      if (!frame) return null;
      return framePoint(frame.getBoundingClientRect(), frame.clientWidth, frame.clientHeight, x, y);
    }

    function onMenuClick(event) {
      var button = event.target && event.target.closest ? event.target.closest(".bld-ck-menu__item") : null;
      if (!button || button.disabled) return;
      var source = byId(button.getAttribute("data-ck-source"));
      close();
      if (source && !source.disabled) source.click();
    }

    function onOutsideDown(event) {
      if (!menu.hidden && !menu.contains(event.target)) close();
    }

    function onKey(event) {
      if (menu.hidden) return;
      var items = enabledItems();
      var index = items.indexOf(document.activeElement);
      if (event.key === "Escape") {
        // Stop here so Escape closes only the menu and keeps the selection.
        event.preventDefault();
        event.stopImmediatePropagation();
        close();
      } else if (event.key === "Tab") {
        close();
      } else if (event.key === "ArrowDown" && items.length) {
        event.preventDefault();
        items[(index + 1) % items.length].focus();
      } else if (event.key === "ArrowUp" && items.length) {
        event.preventDefault();
        items[(index - 1 + items.length) % items.length].focus();
      } else if (event.key === "Home" && items.length) {
        event.preventDefault();
        items[0].focus();
      } else if (event.key === "End" && items.length) {
        event.preventDefault();
        items[items.length - 1].focus();
      }
    }

    var unbind = onCanvasDocument(editor, "data-bld-ck-menu", function (doc) {
      doc.addEventListener("contextmenu", function (event) {
        // While typing on the page, or in Preview, keep the browser's own menu.
        if (blocked() || live.rte) return;
        var target = event.target;
        if (!target || !target.closest || target.closest(".bld-insert-line,.bld-hover-chip")) return;
        event.preventDefault();
        close();
        var selected = editor.getSelected();
        var selectedEl = selected && selected.getEl ? selected.getEl() : null;
        if (!selectedEl || !selectedEl.contains(target)) {
          // Select what is under the pointer with the builder's own click rules.
          target.dispatchEvent(new MouseEvent("click", {
            bubbles: true,
            cancelable: true,
            view: doc.defaultView,
            clientX: event.clientX,
            clientY: event.clientY
          }));
        }
        var point = toBuilderPoint(event.clientX, event.clientY);
        if (!point) return;
        openTimer = setTimeout(function () {
          openTimer = null;
          openAt(point.x, point.y);
        }, 60);
      }, true);
      doc.addEventListener("mousedown", close, true);
      doc.addEventListener("keydown", function (event) {
        var wantsMenu = event.key === "ContextMenu" || (event.shiftKey && event.key === "F10");
        if (!wantsMenu || blocked() || live.rte) return;
        var selected = editor.getSelected();
        var el = selected && selected.getEl ? selected.getEl() : null;
        if (!el) return;
        event.preventDefault();
        var rect = el.getBoundingClientRect();
        var point = toBuilderPoint(Math.max(rect.left, 0) + 12, Math.max(rect.top, 0) + 12);
        if (point) openAt(point.x, point.y);
      }, true);
      if (doc.defaultView) doc.defaultView.addEventListener("scroll", close, { passive: true });
    });

    var closeEvents = "smm:page-loaded smm:page-changed";
    menu.addEventListener("click", onMenuClick);
    document.addEventListener("mousedown", onOutsideDown, true);
    window.addEventListener("keydown", onKey, true);
    window.addEventListener("blur", close);
    window.addEventListener("resize", close);
    editor.on(closeEvents, close);

    return function () {
      close();
      unbind();
      document.removeEventListener("mousedown", onOutsideDown, true);
      window.removeEventListener("keydown", onKey, true);
      window.removeEventListener("blur", close);
      window.removeEventListener("resize", close);
      editor.off(closeEvents, close);
      if (menu.parentNode) menu.parentNode.removeChild(menu);
    };
  }

  // ---- 3. Double-click words to type -----------------------------------

  function mountDoubleClick(editor, live) {
    function focusWords(attempt) {
      var host = byId("friendlyInspector");
      if (!host) return;
      var field = host.querySelector('textarea[data-fi-action="content"]');
      if (isShown(field)) {
        field.focus();
        field.select();
        field.classList.add("bld-ck-pulse");
        setTimeout(function () {
          field.classList.remove("bld-ck-pulse");
        }, 1200);
        return;
      }
      if (attempt >= 3) return;
      if (attempt === 0) {
        var tab = host.querySelector('[data-fi-tab-btn="content"]');
        if (tab) tab.click();
      }
      requestAnimationFrame(function () {
        focusWords(attempt + 1);
      });
    }

    return onCanvasDocument(editor, "data-bld-ck-dblclick", function (doc) {
      doc.addEventListener("dblclick", function () {
        if (blocked()) return;
        setTimeout(function () {
          // Words you add yourself can be typed on the page; leave that alone.
          if (live.rte || blocked() || !editor.getSelected()) return;
          var edit = byId("ftEdit");
          if (!edit || edit.disabled) return;
          edit.click();
          focusWords(0);
        }, 80);
      });
    });
  }

  // ---- 4. Text length guide --------------------------------------------

  function mountMeter(editor) {
    var host = byId("friendlyInspector");
    if (!host) return noop;
    var frame = null;

    function selectedKind() {
      var selected = editor.getSelected();
      if (!selected || typeof selected.get !== "function") return "text";
      var classes = typeof selected.getClasses === "function" ? selected.getClasses().join(" ") : "";
      return kindFor(selected.get("tagName"), classes);
    }

    function buildMeter() {
      var meter = document.createElement("p");
      meter.className = "bld-ck-meter";
      var bar = document.createElement("span");
      bar.className = "bld-ck-meter__bar";
      bar.setAttribute("aria-hidden", "true");
      bar.appendChild(document.createElement("i"));
      var text = document.createElement("span");
      text.className = "bld-ck-meter__text";
      meter.appendChild(bar);
      meter.appendChild(text);
      return meter;
    }

    // Idempotent: writes only when a value differs, so the observer settles.
    function ensure() {
      frame = null;
      var kind = selectedKind();
      var fields = host.querySelectorAll('textarea[data-fi-action="content"]');
      Array.prototype.forEach.call(fields, function (field) {
        var next = field.nextElementSibling;
        var meter = next && next.classList.contains("bld-ck-meter") ? next : null;
        if (!meter) {
          meter = buildMeter();
          field.parentNode.insertBefore(meter, field.nextSibling);
        }
        var view = textMeter(String(field.value).trim().length, kind);
        if (meter.getAttribute("data-state") !== view.state) meter.setAttribute("data-state", view.state);
        var fill = meter.querySelector("i");
        var width = view.percent + "%";
        if (fill.style.width !== width) fill.style.width = width;
        var text = meter.querySelector(".bld-ck-meter__text");
        if (text.textContent !== view.message) text.textContent = view.message;
      });
    }

    function schedule() {
      if (frame === null) frame = requestAnimationFrame(ensure);
    }

    var observer = new MutationObserver(schedule);
    observer.observe(host, { childList: true, subtree: true });
    host.addEventListener("input", schedule);
    host.addEventListener("focusin", schedule);
    editor.on("component:selected", schedule);
    schedule();

    return function () {
      if (frame !== null) cancelAnimationFrame(frame);
      observer.disconnect();
      host.removeEventListener("input", schedule);
      host.removeEventListener("focusin", schedule);
      editor.off("component:selected", schedule);
    };
  }

  // ---- 5. Drop or paste a picture --------------------------------------

  function mountPictureDrop(editor, notify) {
    var marked = null;
    var NOT_PICTURE = "That file is not a picture. Use a PNG, JPG, GIF or WebP file.";
    var NO_PLACE = "Select a picture on the page first, then drop your file on the Edit panel. For your logo, open Site style.";
    var NO_SUPPORT = "This browser cannot take a dropped picture here. Use the Upload button instead.";

    function hasFiles(event) {
      var types = event.dataTransfer ? event.dataTransfer.types : null;
      return !!types && Array.prototype.indexOf.call(types, "Files") !== -1;
    }

    function inspectorZone() {
      var host = byId("friendlyInspector");
      var input = host ? host.querySelector("input[data-fi-upload]") : null;
      if (!input) return null;
      return { box: input.closest(".fi-row") || input.parentNode, input: input };
    }

    function zoneFor(target) {
      if (!target || !target.closest) return null;
      var brand = target.closest(".bld-brand-upload");
      if (brand) {
        var brandInput = brand.querySelector('input[type="file"]');
        return brandInput ? { box: brand, input: brandInput } : null;
      }
      return target.closest(".builder-panel--right") ? inspectorZone() : null;
    }

    function mark(box) {
      if (marked === box) return;
      if (marked) marked.classList.remove("is-ck-over");
      marked = box || null;
      if (marked) marked.classList.add("is-ck-over");
    }

    function stop() {
      mark(null);
      document.body.classList.remove("bld-ck-dragging");
    }

    // Hands the file to the existing upload control, which owns the upload.
    function feed(input, file) {
      if (!isPictureFile(file)) {
        notify(NOT_PICTURE, "warn");
        return;
      }
      try {
        var transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
      } catch (e) {
        notify(NO_SUPPORT, "warn");
        return;
      }
      input.dispatchEvent(new Event("change", { bubbles: true }));
    }

    function overWith(zoneOf) {
      return function (event) {
        if (!hasFiles(event)) return;
        // Without this the browser opens the file and the builder is lost.
        event.preventDefault();
        event.stopImmediatePropagation();
        var zone = blocked() ? null : zoneOf(event);
        event.dataTransfer.dropEffect = zone ? "copy" : "none";
        document.body.classList.add("bld-ck-dragging");
        mark(zone ? zone.box : null);
      };
    }

    function dropWith(zoneOf) {
      return function (event) {
        if (!hasFiles(event)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        var zone = blocked() ? null : zoneOf(event);
        var file = event.dataTransfer.files && event.dataTransfer.files[0];
        stop();
        if (!file) return;
        if (!zone) {
          notify(NO_PLACE, "info");
          return;
        }
        feed(zone.input, file);
      };
    }

    function builderZone(event) {
      return zoneFor(event.target);
    }

    var onOver = overWith(builderZone);
    var onDrop = dropWith(builderZone);

    function onLeave(event) {
      if (!event.relatedTarget) stop();
    }

    function onPaste(event) {
      var zone = inspectorZone();
      var files = event.clipboardData ? event.clipboardData.files : null;
      if (!zone || blocked() || !files || !files.length || !isPictureFile(files[0])) return;
      event.preventDefault();
      feed(zone.input, files[0]);
    }

    // One line under the Upload button says that dropping and pasting work.
    var host = byId("friendlyInspector");
    var hintFrame = null;

    function ensureHint() {
      hintFrame = null;
      var zone = inspectorZone();
      var row = zone ? zone.input.closest(".fi-upload-row") : null;
      if (!row) return;
      var next = row.nextElementSibling;
      if (next && next.classList.contains("bld-ck-drop-hint")) return;
      var hint = document.createElement("p");
      hint.className = "bld-ck-drop-hint";
      hint.textContent = "You can also drop a picture file here, or copy a picture and press " + MOD + " V.";
      row.parentNode.insertBefore(hint, row.nextSibling);
    }

    function scheduleHint() {
      if (hintFrame === null) hintFrame = requestAnimationFrame(ensureHint);
    }

    var hintObserver = host ? new MutationObserver(scheduleHint) : null;
    if (hintObserver) {
      hintObserver.observe(host, { childList: true, subtree: true });
      scheduleHint();
    }

    // A file dropped on the preview goes to the picture that is selected.
    var unbind = onCanvasDocument(editor, "data-bld-ck-drop", function (doc) {
      var over = overWith(inspectorZone);
      doc.addEventListener("dragenter", over, true);
      doc.addEventListener("dragover", over, true);
      doc.addEventListener("drop", dropWith(inspectorZone), true);
    });

    document.addEventListener("dragenter", onOver, true);
    document.addEventListener("dragover", onOver, true);
    document.addEventListener("dragleave", onLeave, true);
    document.addEventListener("drop", onDrop, true);
    document.addEventListener("dragend", stop, true);
    document.addEventListener("paste", onPaste);

    return function () {
      stop();
      unbind();
      if (hintFrame !== null) cancelAnimationFrame(hintFrame);
      if (hintObserver) hintObserver.disconnect();
      document.removeEventListener("dragenter", onOver, true);
      document.removeEventListener("dragover", onOver, true);
      document.removeEventListener("dragleave", onLeave, true);
      document.removeEventListener("drop", onDrop, true);
      document.removeEventListener("dragend", stop, true);
      document.removeEventListener("paste", onPaste);
    };
  }

  // ---- Mount -----------------------------------------------------------

  function mount(editor, bridge) {
    var shell = byId("builderShell");
    if (!shell || !document.body.classList.contains("bld-easy")) return;
    if (shell.getAttribute("data-comfort-mounted") === "1") return;
    shell.setAttribute("data-comfort-mounted", "1");
    var notify = bridge && typeof bridge.notify === "function" ? bridge.notify : noop;
    var live = { rte: false };
    function rteOn() {
      live.rte = true;
    }
    function rteOff() {
      live.rte = false;
    }
    editor.on("rte:enable", rteOn);
    editor.on("rte:disable", rteOff);
    var disposers = [
      mountTips(),
      mountMenu(editor, live),
      mountDoubleClick(editor, live),
      mountMeter(editor),
      mountPictureDrop(editor, notify)
    ];
    editor.on("destroy", function () {
      editor.off("rte:enable", rteOn);
      editor.off("rte:disable", rteOff);
      disposers.forEach(function (dispose) {
        dispose();
      });
      shell.removeAttribute("data-comfort-mounted");
    });
  }

  window.ThemeBuilderComfortKit = Object.freeze({
    kindFor: kindFor,
    textMeter: textMeter,
    tipFor: tipFor,
    menuModel: menuModel,
    placeMenu: placeMenu,
    framePoint: framePoint,
    isPictureFile: isPictureFile,
    mount: mount
  });
})();
```

**Verification:**
- `node --check assets/js/builder/comfort-kit.js` exits 0.
- `npx eslint assets/js/builder/comfort-kit.js --no-warn-ignored --max-warnings=0` exits 0.
- `grep -c "fetch(\|XMLHttpRequest\|localStorage" assets/js/builder/comfort-kit.js` prints `0`.

---

## Step 2: Add the module to the build list

### File: `build_builder_assets.cjs`

**Context the executor needs:** `FILES` is an array of script paths. Each one is minified and copied to `public/`. Order in the array has no effect on the page; it is kept the same as the page's load order for readability.

**Current State:** the array has an `easy-studio.js` line followed by the `editor-app.js` line.

**Action:** find this line (it occurs once):

```
  "assets/js/builder/easy-studio.js",
```

**Replacement Code:**

```
  "assets/js/builder/easy-studio.js",
  "assets/js/builder/comfort-kit.js",
```

**Verification:**
- `grep -c '"assets/js/builder/comfort-kit.js"' build_builder_assets.cjs` prints `1`.
- `node --check build_builder_assets.cjs` exits 0.

---

## Step 3: Template

### File: `core/temp/admin/appearance/themes-builder.php`

**Context the executor needs:**
- PHP variables already defined near the top of this file: `$builderScriptVersion` (a function that returns a cache-busted script URL) and `$builderEasyStudio` (boolean, true only for Perfect in Easy Studio).
- Scripts load in document order with `defer`. `editor-app.js` must stay last.
- Do not change any other line of this file.

**Current State:** `easy-studio.js` is loaded just before `task-coach.js`. The Site style drawer has a status paragraph `#bldBrandingStatus` under the logo and favicon buttons. The keyboard shortcut table has a row "This help".

**Action 3a:** load the module. Find this line (it occurs once):

```
<script defer src="<?= $builderScriptVersion("assets/js/builder/easy-studio.js") ?>"></script>
```

**Replacement Code 3a:**

```
<script defer src="<?= $builderScriptVersion("assets/js/builder/easy-studio.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/comfort-kit.js") ?>"></script>
```

**Action 3b:** say in Site style that a file can be dropped. Find this line (it occurs once; it starts with 8 spaces):

```
        <p id="bldBrandingStatus" class="bld-note bld-note--status" aria-live="polite"></p>
```

**Replacement Code 3b:**

```
<?php if ($builderEasyStudio): ?>
        <p class="bld-ck-drop-hint">You can also drop a picture file onto either upload button.</p>
<?php endif; ?>
        <p id="bldBrandingStatus" class="bld-note bld-note--status" aria-live="polite"></p>
```

**Action 3c:** list the two gestures with the shortcuts. Find this line (it occurs once; it starts with 8 spaces):

```
        <tr><td>This help</td><td><kbd>?</kbd></td></tr>
```

**Replacement Code 3c:**

```
        <tr><td>This help</td><td><kbd>?</kbd></td></tr>
<?php if ($builderEasyStudio): ?>
        <tr><td>Open the actions menu for the selected part</td><td>Right-click, or <kbd>Shift + F10</kbd></td></tr>
        <tr><td>Type new words for text on the page</td><td>Double-click the text</td></tr>
<?php endif; ?>
```

**Verification:**
- `php -l core/temp/admin/appearance/themes-builder.php` prints `No syntax errors detected`.
- `grep -c "comfort-kit.js" core/temp/admin/appearance/themes-builder.php` prints `1`.
- `grep -c 'class="bld-ck-drop-hint"' core/temp/admin/appearance/themes-builder.php` prints `1`.
- `grep -c "Open the actions menu for the selected part" core/temp/admin/appearance/themes-builder.php` prints `1`.
- `grep -c 'if ($builderEasyStudio): ?>' core/temp/admin/appearance/themes-builder.php` prints `5` (it printed `3` before this step).

---

## Step 4: Connect the module to the editor

### File: `assets/js/builder/editor-app.js`

**Context the executor needs:**
- This file is one large function scope. At the place edited here, these names are already in scope: `editor` (the GrapesJS editor), `toast(message, kind, ttl, action)` (shows a notice; `kind` is `"info"`, `"warn"`, `"success"` or `"error"`; `ttl` is milliseconds).
- The edit is inside `initializeGuidedWorkspace()`, directly after the block that mounts `window.ThemeBuilderEasyStudio`. That function returns early unless the guided workspace is active, so the new block only runs there.
- Add nothing else to this file. Do not move or rename existing code.

**Current State:** after the Easy Studio mount block there is a two-line comment that begins `// Explicit ?page deep links retain the existing drawer behavior. Normal`.

**Action:** find this line (it occurs once; it starts with 4 spaces):

```
    // Explicit ?page deep links retain the existing drawer behavior. Normal
```

**Replacement Code:**

```
    if (window.ThemeBuilderComfortKit) {
      window.ThemeBuilderComfortKit.mount(editor, {
        notify: function (message, kind) {
          toast(message, kind || "info", 4200);
        }
      });
    }
    // Explicit ?page deep links retain the existing drawer behavior. Normal
```

**Verification:**
- `node --check assets/js/builder/editor-app.js` exits 0.
- `grep -c "window.ThemeBuilderComfortKit.mount(editor, {" assets/js/builder/editor-app.js` prints `1`.
- `grep -c "window.ThemeBuilderEasyStudio.mount(editor, {" assets/js/builder/editor-app.js` still prints `1`.

---

## Step 5: Styles

### File: `assets/css/admin/builder.css`

**Context the executor needs:**
- CSS variables that already exist in this file and are used below: `--bld-line`, `--bld-panel`, `--bld-fg`, `--bld-fg-soft`, `--bld-font-ui`.
- The bubble (`#bldCkTip`) and the menu (`#bldCkMenu`) are appended to `<body>` by the module, so every rule starts with `body.bld-easy`.
- The highest existing `z-index` on a clickable part of the builder is 100000. The menu uses 100001 and the bubble 100002.
- The file currently ends with the rule `body.bld-easy .bld-toast a { pointer-events: auto; }`.

**Current State:** no rule contains `bld-ck-`.

**Action:** append this block after the last line of the file. Change nothing above it.

**Code:**

```css
/* ==========================================================================
   Comfort Kit (Round G): explain bubbles, right-click menu, length guide,
   picture drop. Every rule is scoped to body.bld-easy.
   ========================================================================== */
body.bld-easy .bld-ck-tip[hidden],
body.bld-easy .bld-ck-menu[hidden],
body.bld-easy .bld-ck-tip [hidden] { display: none; }

/* Explain bubble */
body.bld-easy .bld-ck-tip {
  position: fixed;
  z-index: 100002;
  box-sizing: border-box;
  max-width: 264px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #182230;
  color: #ffffff;
  box-shadow: 0 12px 30px rgba(16, 24, 40, 0.3);
  font-family: var(--bld-font-ui, system-ui, sans-serif);
  pointer-events: none;
}
body.bld-easy .bld-ck-tip::before {
  position: absolute;
  top: -5px;
  left: var(--bld-ck-arrow, 24px);
  width: 10px;
  height: 10px;
  margin-left: -5px;
  background: #182230;
  transform: rotate(45deg);
  content: "";
}
body.bld-easy .bld-ck-tip[data-side="above"]::before { top: auto; bottom: -5px; }
body.bld-easy .bld-ck-tip__title { display: block; font-size: 14px; font-weight: 700; line-height: 1.3; }
body.bld-easy .bld-ck-tip__body { display: block; margin-top: 2px; color: #cfd6e4; font-size: 13px; line-height: 1.45; }
body.bld-easy .bld-ck-tip__keys {
  display: inline-block;
  margin-top: 6px;
  padding: 1px 6px;
  border: 0;
  border-radius: 5px;
  background: #33415a;
  color: #ffffff;
  font-family: inherit;
  font-size: 12px;
  box-shadow: none;
}

/* Right-click menu */
body.bld-easy .bld-ck-menu {
  position: fixed;
  z-index: 100001;
  box-sizing: border-box;
  width: 272px;
  max-width: calc(100vw - 16px);
  max-height: calc(100vh - 16px);
  overflow-y: auto;
  padding: 6px;
  border: 1px solid var(--bld-line);
  border-radius: 12px;
  background: var(--bld-panel);
  color: var(--bld-fg);
  box-shadow: 0 18px 44px rgba(16, 24, 40, 0.28);
  font-family: var(--bld-font-ui, system-ui, sans-serif);
}
body.bld-easy .bld-ck-menu__title {
  overflow: hidden;
  padding: 8px 10px 6px;
  color: var(--bld-fg-soft);
  font-size: 12px;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}
body.bld-easy .bld-ck-menu__item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 40px;
  padding: 0 10px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 14px;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
}
body.bld-easy .bld-ck-menu__item i { flex: 0 0 18px; text-align: center; }
body.bld-easy .bld-ck-menu__item small { margin-left: auto; color: var(--bld-fg-soft); font-size: 12px; font-weight: 500; }
body.bld-easy .bld-ck-menu__item:hover:not(:disabled),
body.bld-easy .bld-ck-menu__item:focus-visible { background: rgba(37, 99, 235, 0.12); outline: none; }
body.bld-easy .bld-ck-menu__item:focus-visible { box-shadow: inset 0 0 0 2px #2563eb; }
body.bld-easy .bld-ck-menu__item.is-danger { color: #c2261d; }
body.bld-easy .bld-ck-menu__item:disabled { opacity: 0.45; cursor: not-allowed; }
body.bld-easy .bld-ck-menu__sep { height: 1px; margin: 6px 4px; background: var(--bld-line); }
body.bld-easy .bld-ck-menu__note { margin: 0; padding: 6px 10px 8px; color: var(--bld-fg-soft); font-size: 12px; line-height: 1.4; }

/* Text length guide */
body.bld-easy .bld-ck-meter {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 6px 0 0;
  color: var(--bld-fg-soft);
  font-size: 13px;
  line-height: 1.4;
}
body.bld-easy .bld-ck-meter__bar { flex: 0 0 72px; height: 6px; overflow: hidden; border-radius: 3px; background: var(--bld-line); }
body.bld-easy .bld-ck-meter__bar i { display: block; width: 0; height: 100%; background: #16a34a; }
body.bld-easy .bld-ck-meter[data-state="long"] .bld-ck-meter__bar i { background: #f59e0b; }
body.bld-easy .bld-ck-meter[data-state="long"] .bld-ck-meter__text { color: var(--bld-fg); font-weight: 600; }

/* Field that received the cursor after a double-click on the page */
body.bld-easy #friendlyInspector textarea.bld-ck-pulse { box-shadow: 0 0 0 3px rgba(245, 184, 61, 0.55); }

/* Picture drop targets, shown only while a file is dragged over the window */
body.bld-easy.bld-ck-dragging .bld-brand-upload,
body.bld-easy.bld-ck-dragging #friendlyInspector .fi-row:has(input[data-fi-upload]) {
  border-radius: 10px;
  outline: 2px dashed #2563eb;
  outline-offset: 4px;
}
body.bld-easy.bld-ck-dragging .is-ck-over { background: rgba(37, 99, 235, 0.12); }
body.bld-easy .bld-ck-drop-hint { margin: 8px 0 0; color: var(--bld-fg-soft); font-size: 13px; line-height: 1.4; }

@media (prefers-reduced-motion: no-preference) {
  @keyframes bldCkIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
  body.bld-easy .bld-ck-tip:not([hidden]),
  body.bld-easy .bld-ck-menu:not([hidden]) { animation: bldCkIn 0.12s ease-out; }
  body.bld-easy #friendlyInspector textarea.bld-ck-pulse { transition: box-shadow 0.2s ease-out; }
}
```

**Verification:**
- `grep -c "bld-ck-" assets/css/admin/builder.css` prints `35`.
- Count `{` and `}` in the file: `node -e "const s=require('fs').readFileSync('assets/css/admin/builder.css','utf8');console.log((s.match(/{/g)||[]).length-(s.match(/}/g)||[]).length)"` prints `0`.
- `node tests/theme_builder/designer_v2_contract_test.js` exits 0.

---

## Step 6: Unit test for the pure functions

### File: `tests/theme_builder/comfort_kit_test.cjs`

**Context the executor needs:**
- Imports: `node:assert/strict`, `node:fs`, `node:path`, `node:vm` (all built into Node 22).
- It loads `assets/js/builder/comfort-kit.js` inside a sandbox that has only `window`, so it proves the module does nothing at load time that needs a page.
- Values returned from the sandbox belong to another JavaScript realm. That is why the test copies them with `{ ...value }` or `Array.from(value)` before comparing.

**Current State:** the file does not exist.

**Action:** create the file with exactly this content.

**Code:**

```javascript
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.resolve(__dirname, "../..");
const sandbox = { window: {} };
vm.runInNewContext(
  fs.readFileSync(path.join(root, "assets/js/builder/comfort-kit.js"), "utf8"),
  sandbox,
);
const api = sandbox.window.ThemeBuilderComfortKit;
assert.ok(api && Object.isFrozen(api));

// kindFor
assert.equal(api.kindFor("H1", ""), "headline");
assert.equal(api.kindFor("h6", ""), "headline");
assert.equal(api.kindFor("a", ""), "button");
assert.equal(api.kindFor("BUTTON", ""), "button");
assert.equal(api.kindFor("span", "smm-btn smm-btn-primary"), "button");
assert.equal(api.kindFor("div", "hero-button"), "button");
assert.equal(api.kindFor("p", "subtitle"), "text");
assert.equal(api.kindFor(undefined, undefined), "text");

// textMeter
assert.deepEqual({ ...api.textMeter(0, "headline") }, {
  state: "empty", percent: 0, message: "No words yet. Type here to fill this in.",
});
assert.deepEqual({ ...api.textMeter(1, "headline") }, {
  state: "good", percent: 2, message: "1 character. Good length for a headline.",
});
assert.deepEqual({ ...api.textMeter(60, "headline") }, {
  state: "good", percent: 100, message: "60 characters. Good length for a headline.",
});
assert.deepEqual({ ...api.textMeter(61, "headline") }, {
  state: "long", percent: 100, message: "61 characters. Long for a headline: it may take 3 lines on a phone.",
});
assert.equal(api.textMeter(11, "button").message, "11 characters. Good length for a button.");
assert.equal(api.textMeter(26, "button").state, "long");
assert.equal(api.textMeter(300, "text").state, "good");
assert.equal(api.textMeter(301, "text").message, "301 characters. Long paragraph: consider splitting it in two.");
assert.equal(api.textMeter(10, "toString").message, "10 characters. Good length for a paragraph.");
assert.equal(api.textMeter(-5, "text").state, "empty");
assert.equal(api.textMeter("abc", "text").state, "empty");

// tipFor
assert.deepEqual({ ...api.tipFor("tbSave", "ignored", "ignored") }, {
  title: "Save",
  body: "Keeps your changes private. Customers do not see them until you publish.",
  keys: "Ctrl S",
});
assert.equal(api.tipFor("rail:pages", "", "").body, "Choose which page to edit.");
assert.deepEqual({ ...api.tipFor("unknown", "  Close   panel ", "Close the Edit panel") }, {
  title: "Close panel", body: "Close the Edit panel", keys: "",
});
assert.deepEqual({ ...api.tipFor("", "", "Only a title") }, { title: "Only a title", body: "", keys: "" });
assert.deepEqual({ ...api.tipFor("", "Same", "Same") }, { title: "Same", body: "", keys: "" });
assert.equal(api.tipFor("", "", ""), null);
assert.equal(api.tipFor("toString", "", ""), null);

// menuModel
function keysOf(list) {
  return Array.from(list, (item) => (item.separator ? "-" : item.key));
}
function reader(states) {
  return function (id) {
    return states[id];
  };
}
const on = { present: true, hidden: false, disabled: false };
const off = { present: true, hidden: false, disabled: true };
const gone = { present: true, hidden: true, disabled: false };
const full = api.menuModel(reader({
  ftEdit: on, ftDuplicate: on, ftSwap: on, ftMoveUp: off, ftMoveDown: on,
  ftHideDevice: on, ftDelete: on, tbUndo: on,
}));
assert.deepEqual(
  keysOf(full),
  ["edit", "copy", "swap", "up", "down", "hide", "-", "delete", "-", "undo"],
);
assert.equal(full[3].disabled, true);
assert.equal(full[7].danger, true);
assert.equal(full[1].keys, "Ctrl D");
const themePart = api.menuModel(reader({
  ftEdit: on, ftDuplicate: off, ftSwap: gone, ftMoveUp: off, ftMoveDown: off,
  ftHideDevice: off, ftDelete: off, tbUndo: off,
}));
assert.deepEqual(
  keysOf(themePart),
  ["edit", "copy", "up", "down", "hide", "-", "delete", "-", "undo"],
);
assert.deepEqual(keysOf(api.menuModel(reader({ ftEdit: on }))), ["edit"]);
assert.deepEqual(keysOf(api.menuModel(reader({ tbUndo: on }))), ["undo"]);
assert.equal(api.menuModel(reader({})).length, 0);

// placeMenu
assert.deepEqual({ ...api.placeMenu(100, 100, 272, 300, 1440, 900) }, { left: 100, top: 100 });
assert.deepEqual({ ...api.placeMenu(1400, 100, 272, 300, 1440, 900) }, { left: 1160, top: 100 });
assert.deepEqual({ ...api.placeMenu(100, 800, 272, 300, 1440, 900) }, { left: 100, top: 500 });
assert.deepEqual({ ...api.placeMenu(-50, -50, 272, 300, 1440, 900) }, { left: 8, top: 8 });
assert.deepEqual({ ...api.placeMenu(10, 200, 272, 300, 200, 250) }, { left: 8, top: 8 });

// framePoint
assert.deepEqual(
  { ...api.framePoint({ left: 400, top: 80, width: 640, height: 400 }, 1280, 800, 100, 50) },
  { x: 450, y: 105 },
);
assert.deepEqual(
  { ...api.framePoint({ left: 10, top: 20, width: 300, height: 300 }, 0, 0, 1, 1) },
  { x: 310, y: 320 },
);

// isPictureFile
assert.equal(api.isPictureFile({ type: "image/png" }), true);
assert.equal(api.isPictureFile({ type: "IMAGE/JPEG" }), true);
assert.equal(api.isPictureFile({ type: "image/svg+xml" }), false);
assert.equal(api.isPictureFile({ type: "application/pdf" }), false);
assert.equal(api.isPictureFile({}), false);
assert.equal(api.isPictureFile(null), false);

console.log("Comfort Kit: pure helper cases passed");
```

**Verification:** `node tests/theme_builder/comfort_kit_test.cjs` prints `Comfort Kit: pure helper cases passed` and exits 0.

---

## Step 7: Contract test

### File: `tests/theme_builder/comfort_kit_contract_test.js`

**Context the executor needs:**
- Imports: `fs`, `path` (built into Node).
- It reads six files as text and checks that Steps 1 to 5 and Step 8 were applied as written. It follows the pattern of `tests/theme_builder/easy_studio_contract_test.js`.
- It will report one failure, "guided test script runs the new tests", until Step 8 is done. That is expected at this point.

**Current State:** the file does not exist.

**Action:** create the file with exactly this content.

**Code:**

```javascript
const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const template = read("core/temp/admin/appearance/themes-builder.php");
const editor = read("assets/js/builder/editor-app.js");
const css = read("assets/css/admin/builder.css");
const build = read("build_builder_assets.cjs");
const pkg = read("package.json");
const moduleSource = read("assets/js/builder/comfort-kit.js");

function count(text, needle) {
  return text.split(needle).length - 1;
}

const sources = ["ftEdit", "ftDuplicate", "ftSwap", "ftMoveUp", "ftMoveDown", "ftHideDevice", "ftDelete", "tbUndo"];
const classRuleLines = css.split(/\r?\n/).filter(function (line) {
  return line.indexOf(".bld-ck-") !== -1;
});

const checks = [
  ["module tag exists once", count(template, 'assets/js/builder/comfort-kit.js") ?>"></script>') === 1],
  ["module loads after Easy Studio", template.indexOf("assets/js/builder/easy-studio.js") < template.indexOf("assets/js/builder/comfort-kit.js")],
  ["module loads before the editor", template.indexOf("assets/js/builder/comfort-kit.js") < template.indexOf('assets/js/builder/editor-app.js")')],
  ["module is in the build list once", count(build, '"assets/js/builder/comfort-kit.js"') === 1],
  ["build list keeps the editor last", build.indexOf('"assets/js/builder/comfort-kit.js"') < build.indexOf('"assets/js/builder/editor-app.js"')],
  ["editor mounts the module once", count(editor, "window.ThemeBuilderComfortKit.mount(editor, {") === 1],
  ["editor passes notices to the existing toast", editor.includes('toast(message, kind || "info", 4200);')],
  ["module only runs in Easy Studio", moduleSource.includes('document.body.classList.contains("bld-easy")')],
  ["module does not touch the network", !/fetch\(|XMLHttpRequest|sendBeacon/.test(moduleSource)],
  ["module does not store anything", !/localStorage|sessionStorage|document\.cookie/.test(moduleSource)],
  ["module does not change saved content", !/setComponents|getHtml|\.addClass\(|\.remove\(\)|\.append\(/.test(moduleSource)],
  ["every menu action forwards to a control in the template", sources.every(function (id) {
    return count(template, 'id="' + id + '"') === 1 && moduleSource.includes('source: "' + id + '"');
  })],
  ["upload controls the drop feeds still exist", template.includes('id="bldLogoInput"') && template.includes('id="bldFaviconInput"')],
  ["site style has the drop hint once", count(template, 'class="bld-ck-drop-hint"') === 1],
  ["shortcut list names the two gestures", template.includes("Open the actions menu for the selected part") && template.includes("Type new words for text on the page")],
  ["new template text is limited to Easy Studio", count(template, "<?php if ($builderEasyStudio): ?>") >= 5],
  ["there are Comfort Kit style rules", classRuleLines.length >= 20],
  ["every Comfort Kit style rule is scoped", classRuleLines.every(function (line) {
    return line.trim().indexOf("body.bld-easy") === 0;
  })],
  ["hidden bubble and menu stay hidden", css.includes("body.bld-easy .bld-ck-tip[hidden],") && css.includes("body.bld-easy .bld-ck-menu[hidden],")],
  ["guided test script runs the new tests", pkg.includes("node --check assets/js/builder/comfort-kit.js && node tests/theme_builder/comfort_kit_test.cjs && node tests/theme_builder/comfort_kit_contract_test.js")],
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
  console.error(failed + " Comfort Kit contract check(s) failed");
  process.exit(1);
}
console.log("Comfort Kit contract: " + checks.length + " of " + checks.length + " checks passed");
```

**Verification:** `node tests/theme_builder/comfort_kit_contract_test.js` prints 19 lines that start with `PASS`, exactly one line `FAIL guided test script runs the new tests`, and exits 1. Any other `FAIL` line means an earlier step was not applied as written: stop and report it.

---

## Step 8: Run the new tests with the existing ones

### File: `package.json`

**Context the executor needs:** the script `test:builder:guided` is a chain of commands joined by `&&`. `test:builder:js` already calls it, and `lint:builder` already covers every `assets/js/builder/*.js` file, so no other script changes.

**Current State:** `test:builder:guided` ends with `node tests/theme_builder/easy_studio_contract_test.js",`.

**Action:** find this text (it occurs once, at the end of the `test:builder:guided` line):

```
node tests/theme_builder/easy_studio_contract_test.js",
```

**Replacement Code:**

```
node tests/theme_builder/easy_studio_contract_test.js && node --check assets/js/builder/comfort-kit.js && node tests/theme_builder/comfort_kit_test.cjs && node tests/theme_builder/comfort_kit_contract_test.js",
```

**Verification:**
- `node -e "JSON.parse(require('fs').readFileSync('package.json','utf8'))"` exits 0.
- `node tests/theme_builder/comfort_kit_contract_test.js` prints `Comfort Kit contract: 20 of 20 checks passed` and exits 0.
- `npm run test:builder:guided` exits 0.

---

## Step 9: Browser tests

### File: `tests/theme_builder/builder-comfort-kit.spec.js`

**Context the executor needs:**
- Imports: `test`, `expect` from `@playwright/test`.
- The file name matches the pattern in `tests/theme_builder/playwright.config.js` (`builder-[a-z.-]+\.spec\.js`), so it is picked up without a config change.
- The tests need the signed-in fixture described in `../tools/run-builder-e2e.ps1`. Without `THEME_BUILDER_STORAGE_STATE` every test is skipped.
- `[data-bld-node="dashboard.profile-title"]` is a theme text on the Dashboard page that `builder-usability.spec.js` already clicks to show the words box.
- These five tests were written from source and have **not** been run against the real builder. If one fails, report its name and error. Do not weaken the assertion to make it pass.

**Current State:** the file does not exist.

**Action:** create the file with exactly this content.

**Code:**

```javascript
import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the isolated fixture state");

const PAGE_URL = "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";
const PROFILE_NODE = '[data-bld-node="dashboard.profile-title"]';

async function mockSaves(page) {
  await page.route(/\/builder\/save\?page=/, async (route) => {
    const slug = new globalThis.URL(route.request().url()).searchParams.get("page");
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, page: slug, checksum: "comfort-test" }),
    });
  });
}

async function open(page) {
  await page.goto(PAGE_URL);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

test.describe("Perfect Comfort Kit", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("resting on a rail button shows an explain bubble and keeps its title", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const pages = page.locator('#builderRail [data-rail-tab="pages"]');
    await pages.hover();
    const tip = page.locator("#bldCkTip");
    await expect(tip).toBeVisible();
    await expect(tip.locator(".bld-ck-tip__title")).toHaveText("Pages");
    await expect(tip.locator(".bld-ck-tip__body")).toHaveText("Choose which page to edit.");
    await page.mouse.move(720, 500);
    await expect(tip).toBeHidden();
    await expect(pages).toHaveAttribute("title", /.+/);
    await expect(pages).not.toHaveAttribute("data-bld-ck-title", /.*/);
  });

  test("right-click opens the actions menu and Escape closes only the menu", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click({ button: "right" });
    const menu = page.locator("#bldCkMenu");
    await expect(menu).toBeVisible();
    await expect(menu.locator(".bld-ck-menu__title")).not.toHaveText("");
    await expect(menu.getByRole("menuitem", { name: "Edit words and look" })).toBeEnabled();
    const selectedBefore = await page.evaluate(() => !!window._builder.getSelected());
    expect(selectedBefore).toBe(true);
    await page.keyboard.press("Escape");
    await expect(menu).toBeHidden();
    const selectedAfter = await page.evaluate(() => !!window._builder.getSelected());
    expect(selectedAfter).toBe(true);
    await expect(page).toHaveURL(/\/builder/);
  });

  test("the menu forwards Edit to the existing Edit control", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click({ button: "right" });
    await page.locator("#bldCkMenu").getByRole("menuitem", { name: "Edit words and look" }).click();
    await expect(page.locator("#bldCkMenu")).toBeHidden();
    await expect(page.locator("#friendlyInspector textarea[data-fi-action='content']")).toBeVisible();
  });

  test("the words box shows one length guide", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();
    const field = page.locator("#friendlyInspector textarea[data-fi-action='content']");
    await expect(field).toBeVisible();
    const meter = page.locator("#friendlyInspector .bld-ck-meter");
    await expect(meter).toHaveCount(1);
    await expect(meter.locator(".bld-ck-meter__text")).toContainText("character");
  });

  test("a file dropped outside a picture box does not replace the builder", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const prevented = await page.evaluate(() => {
      const transfer = new DataTransfer();
      transfer.items.add(new File(["x"], "photo.png", { type: "image/png" }));
      const bar = document.querySelector(".builder-topbar");
      const over = new DragEvent("dragover", { bubbles: true, cancelable: true, dataTransfer: transfer });
      bar.dispatchEvent(over);
      const drop = new DragEvent("drop", { bubbles: true, cancelable: true, dataTransfer: transfer });
      bar.dispatchEvent(drop);
      return over.defaultPrevented && drop.defaultPrevented;
    });
    expect(prevented).toBe(true);
    await expect(page.locator("#toastWrap")).toContainText("Select a picture on the page first");
    await expect(page.locator("body")).not.toHaveClass(/bld-ck-dragging/);
    await expect(page).toHaveURL(/\/builder/);
  });
});
```

**Verification:** `npx playwright test -c tests/theme_builder/playwright.config.js --list` lists 5 tests under "Perfect Comfort Kit".

---

## Step 10: Build and automated checks

**Action:** run from the application root, in this order.

```bash
npm run build:builder
node build_builder_assets.cjs --check
npm run test:builder:js
npm run test:builder:php
```

Then, only if the isolated fixture is available (see `../tools/run-builder-e2e.ps1`):

```bash
pwsh -File ../tools/run-builder-e2e.ps1
```

**Verification:**
- The first four commands exit 0. The second prints `Builder deployment assets are current`.
- These files now exist: `assets/js/builder/comfort-kit.min.js`, `public/assets/js/builder/comfort-kit.js`, `public/assets/js/builder/comfort-kit.min.js`.
- `grep -c "bld-ck-" public/assets/css/admin/builder.css` prints the same number as for `assets/css/admin/builder.css`.
- Browser suite: 0 failed and 0 did not run. The last recorded run had 116 tests, so expect 121 passed (116 plus the 5 new ones). If the fixture is not available, record the browser suite as SKIPPED.

---

## Step 11: Visual check by a person

This step needs someone signed in as an administrator at `/admin/appearance/themes/Perfect/builder?page=dashboard`, in Chrome or Edge at 1440 x 900. The executor cannot do it; record it as NOT RUN unless a person did it.

| # | Do this | Expected |
|---|---|---|
| 1 | Rest the mouse on Save in the top bar | A dark bubble under the button within half a second: "Save", one sentence, the shortcut. No grey browser label at the same time |
| 2 | Click Save | No bubble stays on screen |
| 3 | Press Tab until a top-bar button has the focus ring | Its bubble shows at once |
| 4 | Right-click a headline on the page | The headline is selected and a menu opens at the pointer with its name on the first line |
| 5 | In the menu press Arrow Down, then Escape | The highlight moves; Escape closes the menu; the headline is still selected; the builder is still open |
| 6 | Right-click a section you added, choose Make a copy | A copy appears, the same as the toolbar's Copy button |
| 7 | Right-click a part of the theme that cannot be deleted | Delete is greyed out and the note about greyed-out actions shows |
| 8 | Switch to Phone preview, right-click near the bottom right of the page | The whole menu is inside the window |
| 9 | Double-click a theme headline | Edit panel opens on Words, the Text box has the cursor, its words are selected, the box flashes amber once |
| 10 | Type a headline longer than 60 characters | The line under the box turns amber and says it is long for a headline |
| 11 | Double-click text inside a section you added | Typing happens on the page as before; the Edit panel does not take the cursor |
| 12 | Select a picture, drag a PNG from the desktop over the window | The picture box in the Edit panel gets a dashed blue outline; dropping there replaces the picture |
| 13 | With nothing selected, drop a PNG on the top bar | The builder stays open; a notice says to select a picture first |
| 14 | Open Site style, drop a PNG on Upload logo | The same thing happens as when a file is chosen with the button |
| 15 | Select a picture, copy an image in another app, press Ctrl V | The picture is uploaded and used |
| 16 | Press Preview, then right-click the page | The browser's own menu, not the builder's |
| 17 | Open `?designer=classic` | No bubble, no menu, no length guide |
| 18 | Switch the editor to dark from the More menu, repeat checks 1 and 4 | Bubble and menu are readable |

---

## Rollback

```bash
cp backups/comfort-kit-pre/themes-builder.php core/temp/admin/appearance/themes-builder.php
cp backups/comfort-kit-pre/editor-app.js assets/js/builder/editor-app.js
cp backups/comfort-kit-pre/builder.css assets/css/admin/builder.css
cp backups/comfort-kit-pre/build_builder_assets.cjs build_builder_assets.cjs
cp backups/comfort-kit-pre/package.json package.json
rm assets/js/builder/comfort-kit.js assets/js/builder/comfort-kit.min.js
rm public/assets/js/builder/comfort-kit.js public/assets/js/builder/comfort-kit.min.js
rm tests/theme_builder/comfort_kit_test.cjs tests/theme_builder/comfort_kit_contract_test.js tests/theme_builder/builder-comfort-kit.spec.js
npm run build:builder
npm run test:builder:js
```

Rollback is complete when `npm run test:builder:js` exits 0 and `grep -c "bld-ck-" assets/css/admin/builder.css` prints `0`.

## Execution report format

Create `docs/theme-builder-comfort-kit/EXECUTION_REPORT.md` with one row per step.

```markdown
# Comfort Kit execution report

Date:

| Step | Result (PASS / FAIL / SKIPPED / NOT RUN) | Command and what it printed |
| --- | --- | --- |
| 0 Baseline | | |
| 1 Module | | |
| 2 Build list | | |
| 3 Template | | |
| 4 Editor connection | | |
| 5 Styles | | |
| 6 Unit test | | |
| 7 Contract test | | |
| 8 package.json | | |
| 9 Browser test file | | |
| 10 Build and automated checks | | |
| 11 Visual check | | |

## Mismatches and failures

(Find text that occurred zero or several times, failed commands with their output, anything done differently from the plan.)
```

## Known limits to state in the report

- Dropping a file uses `DataTransfer` to fill the existing file input. A browser that does not allow this shows the notice "This browser cannot take a dropped picture here. Use the Upload button instead." and nothing else happens.
- The length guide counts characters. It does not measure the real width of the text on a phone.
- The bubble text for controls that are not in the module's `TIPS` table is the control's existing `aria-label` and `title`.
