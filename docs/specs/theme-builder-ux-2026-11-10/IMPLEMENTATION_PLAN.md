# Perfect theme builder: beginner workspace implementation plan

Prepared: 2026-11-10. Target route: `/admin/appearance/themes/Perfect/builder`.
Audience: a Mini Codex model executing small, ordered edits. Deliverable of this document: a specification, exact insertion/replacement blocks, and acceptance checks. The application has **not** been changed while preparing this plan.

## Execution contract

- Workspace root: `C:/Users/karch/Downloads/RoyalPanel_1462026`.
- Application root: `C:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`.
- All `File:` paths below are relative to the application root. Run application commands from that root.
- Implement steps in numeric order. A file section describes edits to that file only. References to another step describe dependencies, not permission to edit extra files.
- Before replacing an anchor, check it occurs exactly once unless the instruction supplies a function boundary. If it occurs zero or multiple times, inspect that named function; do not use a global replacement.
- Preserve unrelated work. This checkout did not report usable Git status during inspection; do not reset, clean, or assume a clean working tree. Copy each file being edited into a new dated backup directory outside the served application before the first edit.
- Edit source `.js` and source CSS. Generate `.min.js` and `public/assets` through the build script. Never manually edit generated code.
- Use the existing local GrapesJS, browser DOM APIs, Font Awesome, PHP, and Playwright. Add no UI framework, package dependency, CDN, or database migration.
- Keep the saved layout schema, component allowlist, base-node permissions, dynamic block renderers, CSRF handling, checksum checks, draft queue, IME ownership, role checks, and publish batch behavior.
- A UI status, checklist, phone viewport, or localStorage flag must never enable a publish button. The existing comparison-load and frozen-manifest checks retain that responsibility.
- Finish the Verification bullet for a step before continuing. Record the command, exit status, and any skipped scenario in an execution report. A skipped authenticated test is not a passed test.
- This iteration applies to **Perfect + Designer v2**. `?designer=classic` retains its existing path. `?workspace=classic` disables the additions while retaining Designer v2. Other themes retain their current appearance.

## What is already present, and what should change

This recommendation is based on the source inspected in this workspace, including the current template, editor, inspector, section library, build script, controller, and browser tests. `artifacts/live-builder-final.png` was inspected as a historical visual reference; it is not evidence of the currently running application.

The product already contains Simple/Pro modes, a Studio Home, a three-step setup guide, page search, a command palette, thumbnail section cards, an insertion destination, before/after placement, a docked inspector, private autosave, brand presets, image uploads, audience previews, phone previews, restore points, team roles, and a comparison-based publish review. Do not rebuild these features under new names.

| Observed source behavior | Beginner difficulty | Recommendation in this implementation |
| --- | --- | --- |
| Add library is the initial active destination; it can expose dozens of choices before the owner chooses a task. | The owner must understand sections before finding the page they want to edit. | Open Pages on normal Studio Home entry and its Edit a page action. Preserve the drawer for explicit `?page=` deep links. Put a shallow **On this page** outline below page navigation. |
| Deep page structure is a Pro tool and can trigger a mode switch. | A beginner cannot find or select a custom section without learning the component tree. | Add a two-level outline in Simple mode. Show keyed theme sections and their immediate custom additions. Keep nested GrapesJS layers in Pro. |
| `updateStudioHome()` recommends adding best-selling services even for an account page, and says everything is live when pending count is zero. | Advice can be unrelated to the current page; initial network loading can sound like a verified live state. | Recommend editing the current page when there are no pending items. Show explicit checking, loading-error, unsaved, saved-private, and no-pending states. |
| `matchStudioGoal()` picks the first substring match; `button` precedes `add`, and `undo` leads to restore history. | “Add button” can open branding; “undo” can open a much broader recovery action. | Use exact word-boundary rules and explicit precedence. Route Undo to the existing undo button; Restore to history. |
| Inspector describes the selected object but its impact is not continuously stated. | The owner cannot tell whether a colour affects one item, one section, or the whole website. | Add a persistent scope badge and a plain-language explanation. Use the inspector's existing selection context as the authority. |
| Global brand changes, shared header/footer changes, page changes, and sample customer data coexist. | An owner can confuse preview sample values with editable customer records. | Show a canvas note about sample data; show site-wide scope at the top of the brand drawer; label shared parts in publish review. |
| Save and publish wording varies between “Go live,” “Publish,” “Yes, go live,” and “Draft saved.” Page drafts and site-style drafts use separate saves. | Owners cannot predict what is saved or made public. | “Save page privately,” “Save site style privately,” “Review & publish,” and “Publish N items.” Show “N items not live” separately from save progress. |
| Home guide, welcome modal, quick guide, canvas tip, checklist, and empty inspector can all offer guidance. | The owner repeatedly sees instructions that compete with the page. | Keep Studio Home setup and Help. Suppress automatic welcome overlay, canvas tip, floating checklist, and duplicate quick guide in the guided workspace. Keep real error and hidden-device banners. |
| The section library already has recommendations, search, previews, and exact insertion behavior. | Users still need to recognize how and where an addition will appear. | Start normal Studio Home entry at Recommended when available. Explicit page deep links retain All and the current drawer. Retain visible destination and Preview/Add buttons. Wrap goal chips rather than clipping them horizontally. |
| Publish batches are sequential transactions with possible partial success. | “These go live together” can imply an all-or-nothing transaction. | List the frozen batch and its scope; say items publish one at a time and report any failure. Do not promise automatic rollback. |

## Design idea and interaction specification

![Concept 1: quieter editor, shallow outline and edit scope](images/01-editor-workspace.png)

![Concept 2: destination-led additions and a scope-aware publish review](images/02-add-and-publish.png)

These images were generated with the built-in imagegen tool. The exact prompts are in [IMAGE_PROMPTS.md](IMAGE_PROMPTS.md). They communicate hierarchy, colour, spacing, and workflow. They are **not** pixel-accurate screenshots or new storefront templates. Use the implementation blocks below as the authority. In particular:

- Keep the existing navigation rail rather than introducing a second tab/navigation system. Use Home, Pages, Add, Site style, and Help. Pro retains Structure.
- Render the actual current theme in the canvas. Do not replace its account/order forms with the illustrative form or fictional delivery statistics in the images.
- The selected outline item must match the actual selected model. The generated first image's outline/heading selection is illustrative; do not reproduce that mismatch.
- Do not show a drag handle on managed theme content. The shallow outline uses selectable section rows and labelled Up/Down buttons on movable custom roots.
- “Managed by your panel” means customer records, ordering, payments, and forms remain connected to the application. It does not make those fields editable from the theme designer.
- No selection checkboxes in publish review: the current batch publishes all frozen pending items. Item-by-item publishing is outside this iteration.
- Do not add new sample-text detection or fake “ready” checks to match the image. Reuse `collectPrePublishIssues()` and the current issue list.

### Visual rules

Use existing editor theme tokens. In light editor mode, use page background `#F7F8FA`, panels `#FFFFFF`, text `#182230`, secondary text `#526176`, border `#D4DBE5`, amber primary `#F5B83D` with text `#182230`, and blue selection/focus `#2563EB`. Dark editor mode retains its existing token values. Never apply editor colours to the iframe theme.

Use a 4/8/12/16/24/32 px spacing scale, 14 px body text, at least 12 px help text, 20 px major panel titles, 8 px input/card corners, and 44 px target height for the new controls. Avoid uppercase paragraphs, all-caps status text, decorative counters, and guidance cards above the page when they repeat the save status.

At editor widths >=1280 px: keep rail, left pane (280 px), canvas (remaining width), and right pane (300 px). At 1025–1279 px: use left pane 248 px and right pane 280 px. At 640–1024 px: retain the existing collapse/drawer controls; this plan must not replace the current tablet panel system. Below 640 px: retain the existing review-only gate. Phone **preview width** and the browser window width are different concepts; do not change the editing gate when the preview device changes.

### Task flows

1. **Change text:** Home → Edit a page → page selection → canvas item or outline row → Content tab → type → Save page privately → Preview → Review & publish. Text editing continues through the owner-bound inspector code.
2. **Add announcement:** Add → Recommended / search “announcement” → read insertion destination → Preview → Add section → edit its words → Save page privately. No dragging is required.
3. **Move a section:** Pages → On this page → select custom root → Up/Down. Use the existing GrapesJS move implementation and undo history; no HTML copying or DOM reordering.
4. **Change brand:** Site style → notice “Across your website” → use existing brand controls → Save site style privately → Review saved changes → review includes a site-style item. The page save remains separate. Block opening review while a site-style candidate is unsaved. If brand image drafts are unavailable, retain the existing warning/legacy behavior; never claim that legacy logo uploads are private.
5. **Review:** Review & publish saves current pending inspector edits through the existing path, freezes the manifest, loads comparison panes, and then enables confirmation. Explain each pending item’s reach. Keep role-based restrictions and partial-failure reporting.
6. **Recover:** Undo acts on the current page's undo stack. Restore opens saved versions. Publish failures keep the existing truthful per-item results; the visual refresh must not roll back successful items.

### Explicit state rules

| Condition, evaluated top to bottom | Save summary | Secondary summary |
| --- | --- | --- |
| `ready === false && bootFailed === true` | Could not open this page | Reload the builder to try again. |
| `ready === false` | Opening your page… | Editing starts when the preview is ready. |
| `saveState === 'error'` | Could not save | Your edits are still on this screen. Retry saving. |
| `saveState === 'saving'` or `saveState === 'publishing'` | Saving… / Publishing… | Keep this page open. |
| `brandDirty === true` | Site style not saved yet | Open Site style and choose Save site style privately. Page Save saves the current page. |
| `dirty === true` | Changes not saved yet | Save privately before leaving. |
| `pendingCount > 0` | Saved privately | N items not live. Customers still see the live version. |
| otherwise | No unpublished changes | New edits stay private until you publish. |

The last state is not proof that a theme has ever been published. Never display “Your website is live” based only on a zero pending count.

## Source and compatibility map

Read these paths as context; the ordered steps state which files change.

| Path under application root | Responsibility | Work in this iteration |
| --- | --- | --- |
| `core/module/admin/appearance.php` | Existing authorized route dispatch | Read-only; retain authorization. |
| `core/module/admin/appearance_builder.php` | Load/save/publish, previews, branding, roles, conflict responses | Read-only; no new endpoint. |
| `core/temp/admin/appearance/themes-builder.php` | Full editor document, chrome, modals, bootstrap and script ordering | Add guided markup and script inclusion. |
| `assets/js/builder/editor-app.js` | GrapesJS lifecycle, page state, insertion, saves, reviews, mode/rail handling | Add a narrow bridge and guarded wording/routing changes. |
| `assets/js/builder/friendly-inspector.js` | Selection context, typed fields, deferred/IME editing | Emit context; use it for scope copy. |
| `assets/js/builder/beginner-workspace.js` | New presentation adapter and pure copy/routing functions | Create. No network or persistence ownership. |
| `assets/js/builder/i18n-en.js` | Existing English dictionary | Read-only in this iteration. New copy is centralized in the new module. |
| `assets/js/builder/section-library.js` and `section-design-*.js` | Existing metadata, cards, preview renderers, ready-made designs | Read-only; use `detailsById()` and existing filters. |
| `assets/js/builder/smm-blocks.js` | Existing block registration, policies, custom-root identity | Read-only; retain all rules. |
| `assets/js/builder/editor-interactions.js` and `base-node-utils.js` | Placement and base capability rules | Read-only; retain their algorithms. |
| `core/lib/theme_builder_*.php`, `core/lib/layout_renderer.php` | Schema, validation, sanitization, dynamic data and rendering | Read-only; run regression checks. |
| `core/temp/client/Perfect/*.twig` | Actual storefront and connected forms | Read-only; do not redesign business forms for this chrome project. |
| `assets/css/admin/builder.css` | Canonical editor styles | Append a scoped guided layer. |
| `build_builder_assets.cjs` | Minification and public deployment copies | Register new module. |
| `tests/theme_builder/` | Node/PHP/Playwright regressions | Add pure-function and guided-workspace cases. |

## Step 1 — Add the presentation model

### File: `assets/js/builder/beginner-workspace.js`

**Imports/context:** no ES imports. Browser globals: `window`, `document`, `requestAnimationFrame`, `cancelAnimationFrame`, `MutationObserver`. Optional `window.ThemeBuilderSectionLibrary` remains owned by the existing editor. This file must run before `editor-app.js`.

**Types:** `Snapshot = {ready:boolean, bootFailed:boolean, busy:boolean, dirty:boolean, brandDirty:boolean, pendingCount:number, saveState:string, page:string, pageLabel:string, outline:Array<OutlineRow>}`. `OutlineRow = {id:string,label:string,note:string,depth:0|1,selectable:boolean,selected:boolean,canUp:boolean,canDown:boolean}`. Model references stay inside the editor bridge. `Context = {mode:string,multiple?:boolean}` uses existing inspector modes `none`, `section`, `custom`, `base-node`, `base-unregistered`. `Bridge = {read:()=>Snapshot,select:(id)=>boolean,move:(id,dir)=>boolean,openPages:()=>void,openStyle:()=>void,onChange:(callback)=>()=>void}`.

**Current state:** file does not exist.

**Action:** create the file with this complete content. These functions are presentation-only; do not add `fetch()`, JSON layout writes, localStorage drafts, or direct iframe mutations.

```javascript
(function () {
  "use strict";

  function saveCopy(state) {
    if (!state.ready && state.bootFailed) {
      return ["Could not open this page", "Reload the builder to try again."];
    }
    if (!state.ready) {
      return ["Opening your page…", "Editing starts when the preview is ready."];
    }
    if (state.saveState === "error") {
      return ["Could not save", "Your edits are still on this screen. Retry saving."];
    }
    if (state.saveState === "publishing") {
      return ["Publishing…", "Keep this page open."];
    }
    if (state.saveState === "saving") {
      return ["Saving…", "Keep this page open."];
    }
    if (state.brandDirty) {
      return ["Site style not saved yet", "Open Site style and choose Save site style privately. Page Save saves the current page."];
    }
    if (state.dirty) {
      return ["Changes not saved yet", "Save privately before leaving."];
    }
    var count = Math.max(0, Math.floor(Number(state.pendingCount) || 0));
    if (count > 0) {
      return ["Saved privately", count + " item" + (count === 1 ? "" : "s") +
        " not live. Customers still see the live version."];
    }
    return ["No unpublished changes", "New edits stay private until you publish."];
  }

  function scopeCopy(page, context) {
    var mode = context && context.mode || "none";
    if (mode === "none") {
      return ["Choose an item", "Select text, a picture, or a section to see its editing scope."];
    }
    if (page === "header" || page === "footer") {
      return ["Shared site part", "This changes the shared " + page +
        " wherever your theme uses it. Preview both visitors and signed-in members."];
    }
    if (mode === "base-unregistered") {
      return ["Managed by your panel", "This content is connected to your panel. Use the section appearance controls or select an editable label."];
    }
    if (mode === "section") {
      return ["This section", "Appearance changes affect this section on the current page."];
    }
    if (context && context.multiple) {
      return ["Matching items on this page", "This theme label has matching items on this page. They change together."];
    }
    return ["This item only", "This edit affects the selected item on this page."];
  }

  // Order is deliberate: an action verb takes precedence over a noun.
  // Undo must never be routed to saved-version restore.
  function matchGoal(input) {
    var text = String(input || "").toLowerCase().replace(/\s+/g, " ").trim();
    if (!text) return null;
    if (/\b(undo|redo)\b/.test(text)) return /\bredo\b/.test(text) ? "redo" : "undo";
    if (/\b(restore|history|earlier version|saved version)\b/.test(text)) return "history";
    if (/\b(logo|favicon)\b/.test(text)) return "look";
    if (/\b(add|insert)\b/.test(text)) return "add";
    if (/\b(publish|go live|launch)\b/.test(text)) return "publish";
    if (/\b(phone|mobile|preview)\b/.test(text)) return "phone";
    if (/\b(ready-made|ready made|template|starter|layout)\b/.test(text)) return "makeover";
    if (/\b(logo|colour|colours|color|colors|brand|font|fonts|favicon)\b/.test(text)) return "look";
    if (/\b(page|pages|edit|text|headline|heading|title|words|button)\b/.test(text)) return "pages";
    if (/\b(announcement|discount|section|service|offer|banner)\b/.test(text)) return "add";
    if (/\b(pro|advanced|html|code)\b/.test(text)) return "pro";
    if (/\b(help|how|support|guide|tutorial)\b/.test(text)) return "help";
    return null;
  }

  function publishScope(item) {
    if (item.kind === "brand") return "Across your website: colours, fonts, buttons and any saved brand images.";
    if (item.slug === "header" || item.slug === "footer") {
      return "Shared " + item.slug + ": wherever your theme uses it.";
    }
    return "Page layout: " + item.label + ".";
  }

  function text(id, value) {
    var node = document.getElementById(id);
    if (node && node.textContent !== value) node.textContent = value;
  }

  function mount(editor, bridge) {
    var shell = document.getElementById("builderShell");
    if (!shell || !shell.classList.contains("bld-guided")) return;
    if (shell.dataset.guidedMounted === "1") return;
    shell.dataset.guidedMounted = "1";
    var outline = document.getElementById("bldSimpleOutline");
    var frame = null;
    var context = { mode: "none" };
    var signature = "";

    function renderOutline(rows, busy) {
      if (!outline) return;
      var next = JSON.stringify([busy, rows]);
      if (next === signature) return;
      signature = next;
      var focused = outline.contains(document.activeElement) ? {
        id: document.activeElement.dataset.outlineId,
        action: document.activeElement.dataset.outlineAction
      } : null;
      outline.replaceChildren();
      if (!rows.length) {
        var empty = document.createElement("p");
        empty.textContent = "Your page outline appears when the preview is ready.";
        outline.appendChild(empty);
        return;
      }
      rows.forEach(function (row) {
        var item = document.createElement("li");
        item.className = "bld-outline-row";
        item.dataset.depth = String(row.depth);
        if (row.selected) item.classList.add("is-selected");
        var select = document.createElement(row.selectable ? "button" : "span");
        select.className = "bld-outline-select";
        if (row.selectable) {
          select.type = "button";
          select.dataset.outlineAction = "select";
          select.dataset.outlineId = row.id;
          select.disabled = busy;
          if (row.selected) select.setAttribute("aria-current", "true");
        }
        var name = document.createElement("strong");
        name.textContent = row.label;
        var note = document.createElement("small");
        note.textContent = row.note;
        select.append(name, note);
        item.appendChild(select);
        if (row.canUp || row.canDown) {
          ["up", "down"].forEach(function (direction) {
            var move = document.createElement("button");
            move.type = "button";
            move.className = "bld-outline-move";
            move.textContent = direction === "up" ? "↑" : "↓";
            move.dataset.outlineAction = direction;
            move.dataset.outlineId = row.id;
            move.setAttribute("aria-label", "Move " + row.label + " " + direction);
            move.disabled = busy || !(direction === "up" ? row.canUp : row.canDown);
            item.appendChild(move);
          });
        }
        outline.appendChild(item);
      });
      if (focused) {
        Array.prototype.some.call(outline.querySelectorAll("button"), function (button) {
          if (button.dataset.outlineId !== focused.id ||
              button.dataset.outlineAction !== focused.action || button.disabled) return false;
          button.focus({ preventScroll: true });
          return true;
        });
      }
    }

    function render() {
      frame = null;
      var state = bridge.read();
      var copy = saveCopy(state);
      text("bldSaveSummary", copy[0]);
      text("bldSaveExplanation", copy[1]);
      var summary = document.getElementById("bldSaveSummary");
      if (summary) summary.dataset.state = state.saveState;
      var scope = scopeCopy(state.page, context);
      text("bldEditScope", scope[0]);
      text("bldEditScopeHelp", scope[1]);
      text("bldOutlinePage", "On this page · " + state.pageLabel);
      renderOutline(state.outline, state.busy || !state.ready);
      var retry = document.getElementById("bldSummaryRetry");
      if (retry) {
        retry.hidden = state.saveState !== "error" || !state.ready;
        retry.disabled = state.busy;
      }
      var openStyle = document.getElementById("bldSummaryStyle");
      if (openStyle) {
        openStyle.hidden = !state.brandDirty;
        openStyle.disabled = state.busy;
      }
      var reviewStyle = document.getElementById("bldReviewSiteStyle");
      var publish = document.getElementById("tbPublish");
      if (reviewStyle) reviewStyle.disabled = state.busy || state.brandDirty || !publish || publish.disabled;
    }

    function schedule() {
      if (frame === null) frame = requestAnimationFrame(render);
    }

    function onContext(next) {
      context = next || { mode: "none" };
      schedule();
    }
    function onPageChanged() {
      context = { mode: "none" };
      schedule();
    }
    function onOutlineClick(event) {
      var button = event.target.closest("button[data-outline-action]");
      if (!button || !outline.contains(button) || button.disabled) return;
      var state = bridge.read();
      if (state.busy || !state.ready) return;
      var action = button.dataset.outlineAction;
      var ok = action === "select"
        ? bridge.select(button.dataset.outlineId)
        : bridge.move(button.dataset.outlineId, action === "up" ? -1 : 1);
      if (ok) text("bldOutlineAnnouncement", action === "select"
        ? "Item selected. Use the edit panel to make changes."
        : "Section moved. Use Undo to return it to its previous position.");
      schedule();
    }
    function onRetry() {
      var target = document.getElementById("bldSaveErrorRetry");
      if (target && !target.disabled) target.click();
    }
    function onOutlineHelp() {
      bridge.openPages();
      if (outline) outline.scrollIntoView({ block: "nearest" });
    }
    function onOpenStyle() { bridge.openStyle(); }
    function onReviewStyle() {
      var button = document.getElementById("tbPublish");
      if (!bridge.read().brandDirty && button && !button.disabled) button.click();
    }

    if (outline) outline.addEventListener("click", onOutlineClick);
    var retry = document.getElementById("bldSummaryRetry");
    var outlineHelp = document.getElementById("bldOpenSimpleOutline");
    if (retry) retry.addEventListener("click", onRetry);
    if (outlineHelp) outlineHelp.addEventListener("click", onOutlineHelp);
    var openStyle = document.getElementById("bldSummaryStyle");
    var reviewStyle = document.getElementById("bldReviewSiteStyle");
    if (openStyle) openStyle.addEventListener("click", onOpenStyle);
    if (reviewStyle) reviewStyle.addEventListener("click", onReviewStyle);
    editor.on("smm:inspector-context", onContext);
    editor.on("smm:page-changed", onPageChanged);
    var events = "smm:page-loaded component:selected component:deselected component:add component:remove component:update undo redo";
    editor.on(events, schedule);
    var unsubscribe = bridge.onChange(schedule);
    render();
    editor.on("destroy", function () {
      if (frame !== null) cancelAnimationFrame(frame);
      editor.off(events, schedule);
      editor.off("smm:inspector-context", onContext);
      editor.off("smm:page-changed", onPageChanged);
      unsubscribe();
      if (outline) outline.removeEventListener("click", onOutlineClick);
      if (retry) retry.removeEventListener("click", onRetry);
      if (outlineHelp) outlineHelp.removeEventListener("click", onOutlineHelp);
      if (openStyle) openStyle.removeEventListener("click", onOpenStyle);
      if (reviewStyle) reviewStyle.removeEventListener("click", onReviewStyle);
      delete shell.dataset.guidedMounted;
    });
  }

  window.ThemeBuilderBeginnerWorkspace = Object.freeze({
    saveCopy: saveCopy,
    scopeCopy: scopeCopy,
    matchGoal: matchGoal,
    publishScope: publishScope,
    mount: mount
  });
})();
```

**Verification:** run `node --check assets/js/builder/beginner-workspace.js`. Confirm there is no network request, model `.set()`, `.setComponents()`, or layout serialization in this file. Node unit cases are supplied in Step 8.

## Step 2 — Add guided markup without changing existing control IDs

### File: `core/temp/admin/appearance/themes-builder.php`

**Imports/context:** existing PHP requires `theme_builder_pages.php`, `theme_builder_blocks.php`, `theme_builder_base_nodes.php`; existing functions `route()`, `site_url()`, `$builderScriptVersion()`. Add no PHP dependency. Existing template variables: `$builderTheme`, `$designerV2`, `$builderThemeEsc`, `$builderPageSlug`.

**Types:** `$builderTheme: string`, `$designerV2: bool`, new `$guidedWorkspace: bool`. Escape any server-generated text with `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')`. New IDs are unique DOM targets; their content is filled with `textContent`.

**Current state:** this file owns the whole editor document. `$designerV2` defaults to true. The shell has `bld-designer-v2`, and script URLs prefer a minified sibling. The app is not a React/TypeScript application.

**Action A — Find this exact assignment:**

```php
  $designerV2 = ($_GET["designer"] ?? "new") !== "classic";
```

**Replace it with:**

```php
  $designerV2 = ($_GET["designer"] ?? "new") !== "classic";
  $guidedWorkspace = $designerV2
      && $builderTheme === "Perfect"
      && ($_GET["workspace"] ?? "guided") !== "classic";
```

**Action B — Find:**

```php
<div class="builder-shell<?= $designerV2 ? " bld-designer-v2" : "" ?>" id="builderShell">
```

**Replace it with:**

```php
<div class="builder-shell<?= $designerV2 ? " bld-designer-v2" : "" ?><?= $guidedWorkspace ? " bld-guided" : "" ?>" id="builderShell">
```

**Action C — Insert immediately before `<span class="tb-status tb-status-chip" id="tbStatus"`:**

```php
<?php if ($guidedWorkspace): ?>
      <div class="bld-save-summary" id="bldSaveSummaryGroup" role="status" aria-live="polite" aria-atomic="true">
        <strong id="bldSaveSummary">Opening your page…</strong>
        <span id="bldSaveExplanation">Editing starts when the preview is ready.</span>
        <button type="button" id="bldSummaryRetry" class="tb-btn" hidden>Retry saving</button>
        <button type="button" id="bldSummaryStyle" class="tb-btn" hidden>Open Site style</button>
      </div>
<?php endif; ?>
```

Keep `#tbStatus`, `#tbStatusPending`, `#tbTimestamp` and their children in the DOM. The old status is still the existing application's state sink; the new summary is its accessible presentation.

**Action D — Inside `#bldPageNavigator`, insert immediately after this exact nav element:**

```html
        <nav id="bldPageList" class="panel-scroll bld-page-list" aria-label="Choose a website page"></nav>
```

**Insertion:**

```php
<?php if ($guidedWorkspace): ?>
        <section class="bld-simple-outline" aria-labelledby="bldOutlinePage">
          <h3 id="bldOutlinePage">On this page</h3>
          <p>Choose a section to edit. Use the arrow buttons to move your additions.</p>
          <ul id="bldSimpleOutline" aria-label="Sections on the current page"></ul>
          <p class="sr-only" id="bldOutlineAnnouncement" role="status" aria-live="polite"></p>
        </section>
<?php endif; ?>
```

Do not put an extra `role="tree"` on this list. It is a shallow list of native buttons, not a tree widget requiring a new keyboard interaction model.

**Action E — Insert immediately after `<main class="builder-canvas" data-device="desktop">`:**

```php
<?php if ($guidedWorkspace): ?>
      <p class="bld-sample-note" id="bldSampleNote">
        Preview uses sample customer data. Orders, balances and payments stay managed by your panel.
      </p>
<?php endif; ?>
```

**Action F — Inside the right `.builder-panel--right`, insert immediately after the paragraph with `id="inspectorDescription"` and before the closing `.panel-head` div:**

```php
<?php if ($guidedWorkspace): ?>
        <div class="bld-scope-box">
          <strong id="bldEditScope">Choose an item</strong>
          <p id="bldEditScopeHelp">Select text, a picture, or a section to see its editing scope.</p>
          <button type="button" id="bldOpenSimpleOutline" class="tb-btn">Find a section on this page</button>
        </div>
<?php endif; ?>
```

The “Find a section” button remains usable when there is no selected item. Do not focus the inspector automatically on each canvas click; keep the existing `smm:focus-edit-panel` behavior.

**Action G — Inside `.bld-color-drawer__body`, insert before the current `.bld-drawer-note`:**

```php
<?php if ($guidedWorkspace): ?>
      <p class="bld-scope-notice"><strong>Across your website</strong><br>
        Colours, fonts and buttons apply across your theme. Choose Save site style privately here before reviewing.
        The page Save button saves the current page separately.
        Logo and icon upload controls explain whether private image drafts are available.
      </p>
<?php endif; ?>
```

This wording deliberately does not claim every existing image upload is a draft. The existing `brandImageDrafts` feature gate remains authoritative.

Immediately after the existing button element with `id="bldColorPublish"`, insert:

```php
<?php if ($guidedWorkspace): ?>
        <button type="button" id="bldReviewSiteStyle" class="tb-btn tb-btn--primary" disabled>Review saved changes</button>
<?php endif; ?>
```

The original direct colour-publish button stays in the DOM for compatibility, but is hidden and routed to review for the guided variant by later steps.

**Action H — Insert immediately before the existing deferred `editor-app.js` script element near the end of the document:**

```php
<script defer src="<?= $builderScriptVersion("assets/js/builder/beginner-workspace.js") ?>"></script>
```

Keep GrapesJS, the dictionary, section library, base-node utilities, inspector, interactions, and bootstrap guard in their existing relative order. Do not use `async` for these scripts.

**Verification:** run `php -l core/temp/admin/appearance/themes-builder.php`. After Step 6 builds assets, inspect the Perfect route and confirm exactly one of each new ID, the new module loads before `editor-app.js`, `?workspace=classic` has no `bld-guided`, and `?designer=classic` has neither guided nor v2 shell classes.

## Step 3 — Connect the guided presentation to the existing editor

### File: `assets/js/builder/editor-app.js`

**Imports/context:** existing IIFE, `bootstrap`, `editor`, `stateFor`, `activePage`, `BUILDER_PAGES`, `SectionLibrary`, `EditorInteractions`, `statusEl`, `brandState`, `DEFAULT_THEME_COLORS`, `committedThemeColorVars`, `getBuilderColorVars`, `builderReady`, `_isLoading`, `isSaving`, `isPublishing`, `isAudienceSwitching`, `flushInspectorPending`, `moveSelectedComponent`, `hasUnsavedWork`, `countUnpublishedChanges`, `frozenManifest`, and `openBuilderModal` already exist. New global `window.ThemeBuilderBeginnerWorkspace` is loaded by Step 2. No new import syntax.

**Types:** GrapesJS component models expose `cid`, `getAttributes()`, `components()`, `parent()`, `getName()`, and `getEl()`. Collections expose `each()`, `indexOf()` and `length`. `OutlineRow` is defined in Step 1. Internal `ModelRow` adds `model: Component`. Never place `model`, `cid`, scope copy, or UI status into the saved layout.

**Current state:** this large IIFE already owns page lifecycle, safe inspector flushing, insertion, autosave, comparisons, and sequential publish. Add a presentation bridge; do not split or rewrite this file.

### Action A — Guided-mode predicate and initial-state tracking

Find `function isDesignerV2() { ... }`. Insert immediately **after its closing brace**, before `function updateDesignerBanner(pageSlug)`:

```javascript
  function isGuidedWorkspace() {
    var shell = document.getElementById("builderShell");
    return !!(shell && shell.classList.contains("bld-guided"));
  }

  var guidedInitialLoadState = "loading";

  function notifyGuidedWorkspace() {
    var shell = document.getElementById("builderShell");
    if (shell) shell.dispatchEvent(new Event("builder:ui-state"));
  }

  function hasGuidedBrandCandidate() {
    if (!isGuidedWorkspace() || !brandState) return false;
    if (brandState.localDirty) return true;
    var drawer = document.getElementById("bldColorDrawer");
    if (!drawer || !drawer.classList.contains("is-open")) return false;
    var candidate = getBuilderColorVars();
    var committed = Object.assign({}, DEFAULT_THEME_COLORS, committedThemeColorVars);
    var keys = Object.keys(Object.assign({}, committed, candidate));
    return keys.some(function (key) {
      return String(candidate[key] || "").toLowerCase() !== String(committed[key] || "").toLowerCase();
    });
  }
```

Find `function setStatus(state)` and replace that **whole function only** with:

```javascript
  function setStatus(state) {
    if (!STATES[state]) return;
    statusEl.dataset.state = state === "publishing" ? "saving" : state;
    statusLabel.textContent = STATES[state].label;
    notifyGuidedWorkspace();
  }
```

The special `publishing` presentation is derived from `isPublishing` by the bridge. Do not change the existing data-state normalization.

### Action B — Two-level outline model and guarded actions

Insert the following block immediately **before** `function initBuilder() {` (after `flushInspectorPending()`):

```javascript
  function guidedOutlineRows() {
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper || !builderReady) return [];
    var selected = editor.getSelected();
    var rows = [];

    function containsSelection(model) {
      var cursor = selected;
      while (cursor && cursor !== wrapper) {
        if (cursor === model) return true;
        cursor = cursor.parent && cursor.parent();
      }
      return false;
    }

    wrapper.find('[data-bld-type="section"][data-bld-key]').forEach(function (section) {
      var attrs = section.getAttributes();
      var label = String(attrs["data-bld-label"] || attrs["data-bld-key"] || "Page section");
      rows.push({
        id: section.cid, model: section, label: label,
        note: "Section appearance", depth: 0, selectable: true,
        selected: selected === section, canUp: false, canDown: false
      });
      var children = section.components();
      children.each(function (child) {
        var childAttrs = child.getAttributes();
        var custom = childAttrs["data-bld-origin"] === "custom";
        var base = childAttrs["data-bld-origin"] === "base";
        if (!custom && !base) return;
        var details = custom && SectionLibrary.detailsById(childAttrs["data-bld-block-id"] || "");
        var childLabel = base ? "Managed page content" : String(
          childAttrs["data-bld-label"] || (details && details.label) ||
          (child.getName && child.getName()) || "Added section"
        );
        var index = children.indexOf(child);
        rows.push({
          id: child.cid, model: child, label: childLabel,
          note: base ? "Managed by your panel. Select the section above for appearance." : "Your addition",
          depth: 1, selectable: custom, selected: containsSelection(child),
          canUp: custom && index > 0,
          canDown: custom && index < children.length - 1
        });
      });
    });
    return rows;
  }

  function guidedWorkspaceBusy() {
    return _isLoading || isSaving || isPublishing || isAudienceSwitching ||
      document.body.classList.contains("builder-is-busy") || Boolean(versionPreview);
  }

  function selectGuidedOutlineRow(id) {
    if (!builderReady || guidedWorkspaceBusy()) return false;
    var flushed = flushInspectorPending();
    if (flushed && flushed.ok === false) {
      toast("Finish typing before choosing another section.", "info", 3000);
      return false;
    }
    var row = guidedOutlineRows().find(function (entry) { return entry.id === id; });
    if (!row || !row.selectable) return false;
    var wrapper = editor.DomComponents.getWrapper();
    if (!EditorInteractions.isAttachedTo(row.model, wrapper)) return false;
    editor.select(row.model);
    var element = row.model.getEl && row.model.getEl();
    if (element) element.scrollIntoView({ block: "nearest", inline: "nearest" });
    return true;
  }

  function moveGuidedOutlineRow(id, direction) {
    if (direction !== -1 && direction !== 1) return false;
    var row = guidedOutlineRows().find(function (entry) { return entry.id === id; });
    if (!row || !(direction === -1 ? row.canUp : row.canDown)) return false;
    if (!selectGuidedOutlineRow(id)) return false;
    moveSelectedComponent(direction);
    return true;
  }

  function openGuidedPages() {
    closeStudioHome();
    var rail = document.querySelector('#builderRail [data-rail-tab="pages"]');
    if (rail && !rail.disabled) rail.click();
  }

  function initializeGuidedWorkspace() {
    if (!isGuidedWorkspace() || !window.ThemeBuilderBeginnerWorkspace) return;
    var guided = window.ThemeBuilderBeginnerWorkspace;
    var shell = document.getElementById("builderShell");
    // One live region describes saving. Retain the original status DOM for
    // the editor's existing handlers and counters.
    statusEl.setAttribute("aria-live", "off");
    function setButtonLabel(id, value) {
      var button = document.getElementById(id);
      var label = button && button.querySelector("span");
      if (label) label.textContent = value;
    }
    setButtonLabel("tbSave", "Save page privately");
    setButtonLabel("tbPublish", "Review & publish");
    var siteStyle = document.querySelector('#builderRail [data-rail-tab="brand"] span');
    if (siteStyle) siteStyle.textContent = "Site style";
    var publish = document.getElementById("tbPublish");
    if (publish && !publish.disabled) publish.title = "Review saved changes before publishing";
    var libraryTitle = document.querySelector("#bldContentLibrary .panel-title");
    if (libraryTitle && libraryTitle.firstChild) libraryTitle.firstChild.textContent = "Add a section ";
    var homePublish = document.querySelector('#bldWizard [data-goal="publish"]');
    if (homePublish) homePublish.textContent = "Review & publish";
    var styleSave = document.getElementById("bldColorApply");
    if (styleSave) styleSave.textContent = "Save site style privately";
    guided.mount(editor, {
      read: function () {
        return {
          ready: guidedInitialLoadState === "ready" && builderReady,
          bootFailed: guidedInitialLoadState === "error",
          busy: guidedWorkspaceBusy(), dirty: hasUnsavedWork(), brandDirty: hasGuidedBrandCandidate(),
          pendingCount: countUnpublishedChanges(),
          saveState: isPublishing ? "publishing" : statusEl.dataset.state,
          page: activePage, pageLabel: BUILDER_PAGES[activePage] || activePage,
          outline: guidedOutlineRows().map(function (row) {
            return {
              id: row.id, label: row.label, note: row.note, depth: row.depth,
              selectable: row.selectable, selected: row.selected,
              canUp: row.canUp, canDown: row.canDown
            };
          })
        };
      },
      select: selectGuidedOutlineRow,
      move: moveGuidedOutlineRow,
      openPages: openGuidedPages,
      openStyle: function () {
        var drawer = document.getElementById("bldColorDrawer");
        var button = document.getElementById("tbColorScheme");
        if (drawer && !drawer.classList.contains("is-open") && button && !button.disabled) button.click();
      },
      onChange: function (callback) {
        shell.addEventListener("builder:ui-state", callback);
        var observer = new MutationObserver(callback);
        observer.observe(statusEl, { attributes: true, childList: true, subtree: true, characterData: true });
        var pending = document.getElementById("tbPublishCount");
        if (pending) observer.observe(pending, { attributes: true, childList: true, subtree: true, characterData: true });
        observer.observe(document.body, { attributes: true, attributeFilter: ["class"] });
        var publishButton = document.getElementById("tbPublish");
        if (publishButton) observer.observe(publishButton, { attributes: true, attributeFilter: ["disabled"] });
        var drawer = document.getElementById("bldColorDrawer");
        if (drawer) {
          observer.observe(drawer, { attributes: true, subtree: true, attributeFilter: ["class"] });
          drawer.addEventListener("input", callback);
          drawer.addEventListener("change", callback);
          drawer.addEventListener("click", callback);
        }
        return function () {
          shell.removeEventListener("builder:ui-state", callback);
          observer.disconnect();
          if (drawer) {
            drawer.removeEventListener("input", callback);
            drawer.removeEventListener("change", callback);
            drawer.removeEventListener("click", callback);
          }
        };
      }
    });
    // Explicit ?page deep links retain the existing drawer behavior. Normal
    // Studio Home entry opens Pages; Home's Edit a page action does too.
    if (!new URLSearchParams(window.location.search).has("page")) openGuidedPagesBehindHome();
    if (typeof window.refreshFriendlyInspector === "function") window.refreshFriendlyInspector();
    function openGuidedPagesBehindHome() {
      var wasHomeVisible = studioHomeEl && !studioHomeEl.hidden;
      openGuidedPages();
      if (wasHomeVisible) studioHomeEl.hidden = false;
    }
  }
```

Outline rules are deliberately shallow: keyed theme section → immediate managed-content row/custom-root rows. Do not walk nested form fields into this list. Allow custom roots to move before or after the base-content sibling using the existing `moveSelectedComponent()` formula. Never make the base row draggable, duplicable, removable, or editable merely to support navigation.

### Action C — Mount once and report initial-load results

Inside `initBuilder()`, find these adjacent lines:

```javascript
    setupRedesignFeatures(editor);
    loadPageStatusDots();
```

Replace with:

```javascript
    setupRedesignFeatures(editor);
    initializeGuidedWorkspace();
    loadPageStatusDots();
```

Inside the **initial load promise's success handler in `initBuilder()`**, find:

```javascript
        _isLoading = false;
        setStatus("idle");
        stateFor(initialLoadPage).dirty = false;
```

Replace with:

```javascript
        _isLoading = false;
        guidedInitialLoadState = "ready";
        setStatus("idle");
        stateFor(initialLoadPage).dirty = false;
        notifyGuidedWorkspace();
```

Inside the **initial load catch handler in `initBuilder()`**, insert immediately after `.catch(function (err) {`:

```javascript
        guidedInitialLoadState = "error";
        notifyGuidedWorkspace();
```

Do not change the rest of either handler. A module mounting is not proof of a successful initial load.

### Action D — Change Home search and task destinations

At the start of `matchStudioGoal(text)`, insert:

```javascript
    if (isGuidedWorkspace() && window.ThemeBuilderBeginnerWorkspace) {
      return window.ThemeBuilderBeginnerWorkspace.matchGoal(text);
    }
```

In `handleStudioGoal(goal)`, add these properties to its local `controls` object immediately after `history: "tbHistory",`:

```javascript
      undo: "tbUndo",
      redo: "tbRedo",
```

Replace the complete `if (goal === "pages") { ... }` branch in `handleStudioGoal()` with:

```javascript
    if (goal === "pages") {
      if (isGuidedWorkspace()) {
        openGuidedPages();
      } else {
        closeStudioHome();
        var pageSelect = document.getElementById("tbPageSelect");
        if (pageSelect) pageSelect.focus();
      }
      return;
    }
```

Replace its complete `if (goal === "add") { ... }` branch with:

```javascript
    if (goal === "add") {
      closeStudioHome();
      if (isGuidedWorkspace()) {
        var addRail = document.querySelector('#builderRail [data-rail-tab="add"]');
        if (addRail && (!addRail.classList.contains("is-active") ||
            document.body.classList.contains("left-panel-collapsed"))) addRail.click();
      } else {
        var toggle = document.getElementById("tbToggleBlocks");
        if (toggle && toggle.getAttribute("aria-pressed") !== "true") toggle.click();
      }
      return;
    }
```

At the start of `updateStudioHome()`, immediately after `if (!studioHomeEl) return;`, insert:

```javascript
    if (isGuidedWorkspace() && window.ThemeBuilderBeginnerWorkspace) {
      var guidedHomeCopy = window.ThemeBuilderBeginnerWorkspace.saveCopy({
        ready: guidedInitialLoadState === "ready" && builderReady,
        bootFailed: guidedInitialLoadState === "error",
        dirty: hasUnsavedWork(), brandDirty: hasGuidedBrandCandidate(), pendingCount: countUnpublishedChanges(),
        saveState: isPublishing ? "publishing" : statusEl.dataset.state
      });
      var guidedStatus = document.getElementById("bldHomeStatusText");
      var guidedNext = document.getElementById("bldHomeNextText");
      var guidedButton = document.getElementById("bldHomeNextBtn");
      var guidedPending = countUnpublishedChanges();
      if (guidedStatus) guidedStatus.textContent = guidedHomeCopy.join(". ");
      if (guidedNext) guidedNext.textContent = guidedPending > 0
        ? "Review the items that are not live yet."
        : "Choose a page, then click its text or sections to make changes.";
      if (guidedButton) {
        guidedButton.setAttribute("data-goal", guidedPending > 0 ? "publish" : "pages");
        guidedButton.textContent = guidedPending > 0 ? "Review changes" : "Choose a page";
        guidedButton.disabled = guidedInitialLoadState !== "ready";
      }
      return;
    }
```

Add `updateStudioHome();` at the end of `setStatus()` after `notifyGuidedWorkspace();`, **guarded as follows**:

```javascript
    if (studioHomeEl && isGuidedWorkspace()) updateStudioHome();
```

`studioHomeEl` is a hoisted `var`; early calls see `undefined` and skip the update. `updateStudioHome()` must not call `setStatus()` or dispatch a model change.

### Action E — One onboarding surface in the guided workspace

At the start of `showWelcomeGuide()`, insert:

```javascript
    if (isGuidedWorkspace()) return;
```

This suppresses the older automatic modal only for the new workspace. The Studio Home guide, Help drawer, and user-invoked tour remain available. Do not write the old welcome-completed storage flag as a side effect of visiting the new workspace.

### Action F — Recommended library default

Inside `setupBlockSearch()`, find exactly:

```javascript
    var activeGoal = "all";
```

Replace with:

```javascript
    var activeGoal = isGuidedWorkspace() &&
      !new URLSearchParams(window.location.search).has("page") ? "recommended" : "all";
    if (isGuidedWorkspace() && chips) {
      $$("[data-goal]", chips).forEach(function (button) {
        var active = button.getAttribute("data-goal") === activeGoal;
        button.classList.toggle("is-active", active);
        button.setAttribute("aria-pressed", active ? "true" : "false");
      });
    }
```

The inspected function declares `chips` before `activeGoal`, so this exact replacement has that context available. Keep `applyFilter()`'s existing `recommendedAvailable` fallback to All, and keep all page-policy filtering. Do not hide incompatible cards with a separate new policy.

### Action G — Render scope-aware publish lists from the frozen manifest

Insert this new function immediately before `function renderGoLiveList() {`:

```javascript
  function renderGuidedPublishList() {
    var host = document.getElementById("bldGoLiveList");
    var confirm = document.getElementById("bldGoLiveConfirm");
    if (!host || !window.ThemeBuilderBeginnerWorkspace) return;
    var items = frozenManifest ? frozenManifest.items : [];
    host.replaceChildren();
    var heading = document.createElement("strong");
    heading.textContent = items.length ? "Items included in this publish" : "No unpublished items";
    host.appendChild(heading);
    if (items.length) {
      var list = document.createElement("ul");
      items.forEach(function (item) {
        var row = document.createElement("li");
        var content = document.createElement("div");
        var name = document.createElement("strong");
        name.textContent = item.kind === "brand" ? "Site style" : item.label;
        var scope = document.createElement("small");
        scope.textContent = window.ThemeBuilderBeginnerWorkspace.publishScope(item);
        content.append(name, scope);
        row.appendChild(content);
        list.appendChild(row);
      });
      host.appendChild(list);
    }
    var explanation = document.createElement("p");
    explanation.textContent = items.length
      ? "Items publish one at a time. If an item fails, the result will tell you which items are live and which still need attention."
      : "Keep editing to create a new private change.";
    host.appendChild(explanation);
    host.hidden = false;
    if (confirm) confirm.textContent = items.length
      ? "Publish " + items.length + " item" + (items.length === 1 ? "" : "s")
      : "No changes to publish";
    // Deliberately do not set confirm.disabled here.
  }
```

At the very start of `renderGoLiveList()`, insert:

```javascript
    if (isGuidedWorkspace()) {
      renderGuidedPublishList();
      return;
    }
```

Inside `openGoLiveReview()`, after `renderGoLiveList();`, insert:

```javascript
        if (isGuidedWorkspace()) {
          var guidedReviewTitle = document.getElementById("bldGoLiveTitle");
          var guidedReviewIntro = document.querySelector("#bldGoLiveModal .bld-golive-intro");
          if (guidedReviewTitle) guidedReviewTitle.textContent = "Review your changes";
          if (guidedReviewIntro) guidedReviewIntro.textContent =
            "Customers see each item after it publishes. Check the saved preview and the scope of every item below.";
        }
```

Do not change `buildPendingManifest()`, `invalidateReviewManifest()`, `loadGoLiveCompare()`, `publishEverything()`, or `runPublishBatch()`. All changes invalidate review exactly as before. Do not derive a batch from DOM list items or checkbox state.

At the start of `openGoLiveReview()`, before `var publishPage = ...`, insert:

```javascript
    if (hasGuidedBrandCandidate()) {
      toast("Save your site style privately in Site style, then review your changes.", "info", 5000);
      return Promise.resolve(false);
    }
```

This guard prevents the existing `loadThemeColorSettings()` review refresh from replacing an unsaved preview candidate.

Inside the existing `on(publishColorsBtn, "click", function () {` handler, insert these lines before `var candidate = getBuilderColorVars();`:

```javascript
        if (isGuidedWorkspace()) {
          openGoLiveReview();
          return;
        }
```

The old control therefore cannot bypass review in the new workspace, including when invoked by existing code. Its classic behavior remains below the guard. Keep the existing site-style save handler, endpoint, checksum logic, and owner restrictions.

### Action H — Avoid calling an unmodified page proof of a live website

Inside `updatePageStateBadge(pageSlug)`, find:

```javascript
    var labels = { unsaved: "Unsaved", draft: "Draft", live: "Live" };
```

Replace with:

```javascript
    var labels = isGuidedWorkspace()
      ? { unsaved: "Not saved", draft: "Saved privately", live: "No private edits" }
      : { unsaved: "Unsaved", draft: "Draft", live: "Live" };
```

Keep the existing `value`, `data-state`, and dirty/pending calculation. This changes wording only; it does not turn a loaded default page into a published record.

**Verification:** run `node --check assets/js/builder/editor-app.js` and `npm run lint:builder`. After Step 6, open Perfect, choose Pages, and select/move a custom addition using the outline. Confirm the managed row has no move/select control, IME composition cannot be flushed into a different item, and Undo restores moved order. Compare the same route with `?workspace=classic` to confirm the old task search/wording still runs. Run the save, serialization, state-race, audience, and publish-review checks listed in Step 15 before calling this iteration complete.

## Step 4 — Expose inspector scope without changing editing ownership

### File: `assets/js/builder/friendly-inspector.js`

**Imports/context:** existing IIFE and `window.initFriendlyInspector(editor, options)`. Existing `selectedContext(editor)` returns the true capability context. Existing functions `updateModalTarget()`, `syncDockedInspector()`, `flushPending()`, and composition-owner code remain in this file. No imports added.

**Types:** `context.mode` is one of `none|section|custom|base-node|base-unregistered`; `context.multiple` is a boolean for linked theme nodes. The emitted event carries only `{mode, multiple}`; never send form content or customer values.

**Current state:** `updateModalTarget()` derives title and explanatory copy from `selectedContext()`, but external chrome does not receive that context.

**Action A — In `updateModalTarget()`, find:**

```javascript
      var context = selectedContext(editor);
      var title = document.getElementById("inspectorTitle");
```

**Replace with:**

```javascript
      var context = selectedContext(editor);
      editor.trigger("smm:inspector-context", {
        mode: context.mode,
        multiple: context.multiple === true
      });
      var title = document.getElementById("inspectorTitle");
```

The function is called as selection changes and refreshes. The new event must not call `markDirty()`. Do not modify `selectedContext()`, `bldBaseDefinition`, or capability derivation.

**Action B — In the same function, replace only this assignment:**

```javascript
        description.textContent = selected
          ? "Changes appear on the page as you type. Nothing is public until you save and go live."
          : "Pick something on the page and its friendly edit tools appear here.";
```

**Replacement:**

```javascript
        var guidedShell = document.getElementById("builderShell");
        var guidedMode = guidedShell && guidedShell.classList.contains("bld-guided");
        description.textContent = guidedMode
          ? (selected ? "Edit here and check the result in the page preview." :
              "Choose an item in the preview or find a section below.")
          : (selected
              ? "Changes appear on the page as you type. Nothing is public until you save and go live."
              : "Pick something on the page and its friendly edit tools appear here.");
```

Keep the three existing Content/Design/Show-hide tabs and their form-control labels. Keep current selected-owner generation, debounce, image-URL validation, group reset, and IME flushing. Do not move the inspector into a new modal or recreate it when the scope badge updates.

**Verification:** run `node --check assets/js/builder/friendly-inspector.js`. Select custom text, a keyed section, an editable base-node label, and shared Header/Footer. Confirm scope labels change without marking the page dirty. Run `builder-state-races.spec.js` and `builder-usability.spec.js` with the isolated fixture in Step 15.

## Step 5 — Add a scoped visual layer

### File: `assets/css/admin/builder.css`

**Imports/context:** CSS only; no imports. Existing editor tokens `--bld-bg`, `--bld-panel`, `--bld-panel-2`, `--bld-line`, `--bld-fg`, `--bld-fg-soft`, `--bld-blue`, `--bld-amber`, `--bld-font-ui`. Light editor marker is `body.bld-chrome-light`; mode marker is `body.bld-mode-simple`; collapse markers are on `body`. `.bld-guided` is inside the body on `#builderShell`.

**Types:** dimensions are CSS lengths in px/rem. All new rules must have `.bld-guided` as an ancestor or compound selector. CSS must never target iframe document content.

**Current state:** this file already has multiple historical layers and responsive rules. Replacing the full stylesheet would risk the existing drawer positioning, device scaling, and touch controls.

**Action:** append the exact block below to EOF, after the existing `bld-block-settings` rules. Do not move or delete old rules. `!important` is restricted to suppressing duplicate guidance/status surfaces, restoring v2's currently hidden Save/Preview/theme controls, and overriding the current explicit chip overflow rules.

```css
/* Perfect guided workspace, 2026-11-10. Presentation only. */
body.bld-chrome-light .bld-guided {
  --bld-bg: #f7f8fa;
  --bld-bg-deep: #f1f4f8;
  --bld-panel: #ffffff;
  --bld-panel-2: #f7f8fa;
  --bld-panel-3: #eef2f7;
  --bld-line: #d4dbe5;
  --bld-line-soft: #e7ebf1;
  --bld-fg: #182230;
  --bld-fg-soft: #526176;
  --bld-fg-mute: #526176;
  --bld-blue: #2563eb;
  --bld-amber: #f5b83d;
}
.bld-guided .panel-title {
  font-family: var(--bld-font-ui);
  font-size: 20px;
  font-style: normal;
  font-weight: 650;
  letter-spacing: normal;
}
.bld-guided.bld-designer-v2 #tbSave,
.bld-guided.bld-designer-v2 #tbPreviewMode,
.bld-guided.bld-designer-v2 #tbThemeToggle {
  display: inline-flex !important;
}
.bld-guided #tbStatus,
.bld-guided #tbTimestamp,
.bld-guided #bldDesignerBanner,
.bld-guided #canvasGuide,
.bld-guided #bldQuickGuide,
.bld-guided #bldChecklist,
.bld-guided #bldRailProgress {
  display: none !important;
}
.bld-guided #bldColorPublish { display: none !important; }
/* The existing first-time summary repeats the frozen item list and uses
   old confirm wording. Keep the actual checks and comparison panes. */
.bld-guided #bldGoLiveFirst,
.bld-guided #bldGoLiveModal .bld-golive-summary {
  display: none !important;
}
.bld-guided .bld-save-summary {
  display: grid;
  gap: 2px;
  max-width: 240px;
  min-width: 150px;
  font-size: 12px;
  line-height: 1.4;
  color: var(--bld-fg-soft);
}
.bld-guided .bld-save-summary strong {
  color: var(--bld-fg);
  font-size: 13px;
  font-weight: 600;
}
.bld-guided .bld-save-summary [data-state="error"] {
  color: var(--bld-red);
}
.bld-guided .bld-save-summary button[hidden] { display: none; }
.bld-guided .bld-sample-note {
  margin: 0 0 12px;
  padding: 8px 12px;
  border: 1px solid var(--bld-line);
  border-radius: 8px;
  background: var(--bld-panel);
  color: var(--bld-fg-soft);
  font-size: 12px;
  line-height: 1.5;
  flex: 0 0 auto;
}
.bld-guided .bld-scope-box,
.bld-guided .bld-scope-notice {
  padding: 12px;
  border: 1px solid var(--bld-line);
  border-radius: 8px;
  background: var(--bld-panel-2);
  color: var(--bld-fg);
  font-size: 13px;
  line-height: 1.5;
}
.bld-guided .bld-scope-box > strong {
  display: inline-block;
  color: var(--bld-blue);
  font-size: 12px;
}
.bld-guided .bld-scope-box > p { margin: 8px 0; }
.bld-guided .bld-scope-box .tb-btn { width: 100%; white-space: normal; }
.bld-guided #bldPageNavigator { overflow-y: auto; }
.bld-guided #bldPageList {
  flex: 0 0 auto;
  max-height: 280px;
  overflow-y: auto;
  padding-bottom: 12px;
}
.bld-guided .bld-simple-outline {
  border-top: 1px solid var(--bld-line);
  padding: 16px 12px;
  flex: 0 0 auto;
}
.bld-guided .bld-simple-outline h3 { margin: 0 0 8px; font-size: 14px; }
.bld-guided .bld-simple-outline > p {
  margin: 0 0 12px;
  font-size: 12px;
  line-height: 1.5;
  color: var(--bld-fg-soft);
}
.bld-guided #bldSimpleOutline { list-style: none; padding: 0; margin: 0; }
.bld-guided .bld-outline-row {
  display: flex;
  align-items: stretch;
  min-width: 0;
  gap: 4px;
  margin: 0 0 8px;
  border: 1px solid var(--bld-line);
  border-radius: 8px;
  background: var(--bld-panel);
}
.bld-guided .bld-outline-row[data-depth="1"] { margin-left: 12px; }
.bld-guided .bld-outline-row.is-selected { border-color: var(--bld-blue); }
.bld-guided .bld-outline-select {
  display: flex;
  flex-direction: column;
  justify-content: center;
  flex: 1 1 auto;
  gap: 4px;
  min-height: 44px;
  min-width: 0;
  padding: 8px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: var(--bld-fg);
  text-align: left;
  overflow-wrap: anywhere;
  font-size: 13px;
}
.bld-guided .bld-outline-select small {
  color: var(--bld-fg-soft);
  font-size: 12px;
  line-height: 1.4;
}
.bld-guided .bld-outline-move {
  width: 44px;
  flex: 0 0 44px;
  min-height: 44px;
  border: 0;
  border-left: 1px solid var(--bld-line);
  border-radius: 0;
  background: transparent;
  color: var(--bld-fg);
  font-size: 18px;
}
.bld-guided .bld-outline-row button:not(:disabled) { cursor: pointer; }
.bld-guided .bld-outline-row button:disabled { opacity: .5; cursor: default; }
.bld-guided .builder-panel--left .bld-goal-chips {
  display: flex;
  flex-wrap: wrap;
  overflow: visible !important;
  max-width: 100%;
  gap: 8px;
}
.bld-guided .builder-panel--left .bld-chip-scroller { overflow: visible; }
.bld-guided .builder-panel--left .bld-chip-fade { display: none; }
.bld-guided .bld-goal-chip { min-height: 44px; white-space: normal; }
.bld-guided .bld-golive-list li > div { display: grid; gap: 4px; }
.bld-guided .bld-golive-list li small,
.bld-guided .bld-golive-list > p { font-size: 13px; line-height: 1.5; color: var(--bld-fg-soft); }
.bld-guided #bldGoLiveModal .bld-modal__actions {
  position: sticky;
  bottom: 0;
  background: var(--bld-panel);
  padding-top: 16px;
  border-top: 1px solid var(--bld-line);
}
.bld-guided .tb-btn,
.bld-guided .tb-iconbtn,
.bld-guided .bld-page-item { min-height: 44px; }
.bld-guided .tb-iconbtn { min-width: 44px; }
body.bld-chrome-light .bld-guided .tb-btn--primary {
  background: #f5b83d;
  color: #182230;
  border-color: #c48a15;
}
.bld-guided button:focus-visible,
.bld-guided a:focus-visible,
.bld-guided input:focus-visible,
.bld-guided textarea:focus-visible,
.bld-guided select:focus-visible {
  outline: 2px solid var(--bld-blue);
  outline-offset: 2px;
}
@media (min-width: 1280px) {
  body:not(.left-panel-collapsed) .bld-guided .builder-panel--left { width: 280px; flex-basis: 280px; }
  body:not(.right-panel-collapsed) .bld-guided .builder-panel--right { width: 300px; flex-basis: 300px; }
}
@media (min-width: 1025px) and (max-width: 1279px) {
  body:not(.left-panel-collapsed) .bld-guided .builder-panel--left { width: 248px; flex-basis: 248px; }
  body:not(.right-panel-collapsed) .bld-guided .builder-panel--right { width: 280px; flex-basis: 280px; }
}
@media (min-width: 640px) and (max-width: 1100px) {
  .bld-guided.builder-shell .builder-topbar {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: "identity" "actions" "workspace";
  }
  .bld-guided .builder-topbar > .tb-left,
  .bld-guided .builder-topbar > .tb-right { min-height: 44px; }
  .bld-guided .builder-topbar > .tb-right { justify-content: flex-start; }
  .bld-guided .bld-save-summary { max-width: 200px; }
}
@media (prefers-reduced-motion: reduce) {
  .bld-guided .bld-outline-row { transition: none; }
}
```

**Verification:** use the browser matrix in Step 15 at 1600×1000, 1440×900, 1280×800, 1024×768, 720×900, and 390×844. Confirm the last size retains the existing review-only gate; tablet panes remain closable; a phone canvas at a 1440 px browser width still permits editing. Check that Save, Preview, and Review & publish have visible bounds inside the toolbar, that errors remain visible, and that switching light/dark editor changes no iframe theme CSS.

## Step 6 — Register the new source in the asset pipeline

### File: `build_builder_assets.cjs`

**Imports/context:** existing CommonJS `node:fs`, `node:path`, `terser.minify`; `FILES` and `COPY_ASSETS` arrays; existing `--check` mode. Node engine is >=22 in the application package manifest.

**Types:** `FILES: string[]`, each path relative to `__dirname`. The script creates canonical `.min.js`, public plain JS, and public minified JS from each source.

**Current state:** `FILES` ends with `bootstrap-guard.js` and `editor-app.js`.

**Action — Find:**

```javascript
  "assets/js/builder/bootstrap-guard.js",
  "assets/js/builder/editor-app.js",
```

**Replace with:**

```javascript
  "assets/js/builder/bootstrap-guard.js",
  "assets/js/builder/beginner-workspace.js",
  "assets/js/builder/editor-app.js",
```

Do not add a second copy/minification pipeline. The stylesheet is already in `COPY_ASSETS`.

**Verification:** run `npm run build:builder`, then `node build_builder_assets.cjs --check`. Confirm new `assets/js/builder/beginner-workspace.min.js`, `public/assets/js/builder/beginner-workspace.js`, and `public/assets/js/builder/beginner-workspace.min.js` exist. Do not edit these generated files manually.

## Step 7 — Register the new pure-function check

### File: `package.json`

**Imports/context:** JSON manifest only. Existing `scripts["test:builder:js"]` runs syntax, lint, and contract tests. Existing lint glob includes all plain `.js` files under `assets/js/builder`.

**Types:** `scripts: Record<string,string>`. Keep all current dependencies and commands.

**Current state:** no guided-workspace test command exists.

**Action A — Add this script property adjacent to `test:builder:js`:**

```json
"test:builder:guided": "node tests/theme_builder/beginner_workspace_test.cjs"
```

**Action B — In the value of `scripts["test:builder:js"]`, find its final command:**

```text
node tests/theme_builder/designer_v2_contract_test.js
```

**Replace that terminal command with:**

```text
node tests/theme_builder/designer_v2_contract_test.js && npm run test:builder:guided
```

Preserve all commands before it. Do not change `test:builder:e2e`; the Playwright filename in Step 9 already matches its configured regex.

**Verification:** run `node -e "JSON.parse(require('node:fs').readFileSync('package.json','utf8')); console.log('package JSON valid')"`. After Step 8, `npm run test:builder:guided` must pass. No lockfile changes are needed because there is no dependency change.

## Step 8 — Check routing, status truthfulness, and scope rules

### File: `tests/theme_builder/beginner_workspace_test.cjs`

**Imports/context:** Node CommonJS `node:assert/strict`, `node:fs`, `node:path`, `node:vm`. This test executes the new browser IIFE with an empty `window`; it does not mount the DOM adapter or require a database.

**Types:** test state objects use Step 1's `Snapshot` fields. Scope contexts use actual inspector modes. Compare plain arrays through `Array.from()` because the VM has its own array prototype.

**Current state:** file does not exist.

**Action:** create the complete file below. These cases verify user-facing decisions rather than source-text matching.

```javascript
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const root = path.resolve(__dirname, "../..");
const sandbox = { window: {} };
vm.runInNewContext(fs.readFileSync(path.join(root,
  "assets/js/builder/beginner-workspace.js"), "utf8"), sandbox);
const api = sandbox.window.ThemeBuilderBeginnerWorkspace;
assert.ok(api && Object.isFrozen(api));

const base = { ready: true, bootFailed: false, dirty: false, brandDirty: false,
  pendingCount: 0, saveState: "idle" };
function status(changes) { return Array.from(api.saveCopy({ ...base, ...changes })); }

assert.equal(status({ ready: false })[0], "Opening your page…");
assert.equal(status({ ready: false, bootFailed: true })[0], "Could not open this page");
assert.equal(status({ saveState: "error", dirty: true })[0], "Could not save");
assert.equal(status({ saveState: "saving", dirty: true })[0], "Saving…");
assert.equal(status({ saveState: "publishing" })[0], "Publishing…");
assert.equal(status({ dirty: true, pendingCount: 2 })[0], "Changes not saved yet");
assert.equal(status({ brandDirty: true, dirty: true })[0], "Site style not saved yet");
assert.equal(status({ pendingCount: 1 })[0], "Saved privately");
assert.match(status({ pendingCount: 1 })[1], /^1 item not live/);
assert.match(status({ pendingCount: 3 })[1], /^3 items not live/);
assert.equal(status({})[0], "No unpublished changes");
assert.equal(status({ pendingCount: -5 })[0], "No unpublished changes");
assert.ok(!status({}).join(" ").includes("already live"));

for (const [query, goal] of [
  ["add button", "add"], ["add a logo", "look"], ["change my logo", "look"],
  ["Undo", "undo"], ["redo", "redo"], ["restore saved version", "history"],
  ["preview on phone", "phone"], ["go live", "publish"],
  ["edit page text", "pages"], ["template", "makeover"],
  ["html", "pro"], ["help", "help"], ["", null],
  ["rediscover", null], ["undone", null], ["promotion", null]
]) assert.equal(api.matchGoal(query), goal, query);

assert.equal(api.scopeCopy("dashboard", { mode: "none" })[0], "Choose an item");
assert.equal(api.scopeCopy("dashboard", { mode: "custom" })[0], "This item only");
assert.equal(api.scopeCopy("dashboard", { mode: "section" })[0], "This section");
assert.equal(api.scopeCopy("dashboard", { mode: "base-unregistered" })[0], "Managed by your panel");
assert.equal(api.scopeCopy("dashboard", { mode: "base-node", multiple: true })[0], "Matching items on this page");
assert.equal(api.scopeCopy("header", { mode: "custom" })[0], "Shared site part");
assert.match(api.scopeCopy("footer", { mode: "section" })[1], /shared footer/);
assert.match(api.publishScope({ kind: "brand" }), /Across your website/);
assert.match(api.publishScope({ kind: "page", slug: "header", label: "Header" }), /Shared header/);
assert.equal(api.publishScope({ kind: "page", slug: "orders", label: "Orders" }), "Page layout: Orders.");
console.log("Guided workspace: status, task routing and scope cases passed");
```

Logo/favicon are explicit branding exceptions to the add/insert verb rule, so “add a logo” opens Site style while “add button” opens Add. This is deterministic keyword routing, not an AI assistant; do not send searches to an LLM. If product copy later calls this a natural-language assistant, change that copy rather than implying unsupported interpretation.

**Verification:** run `npm run test:builder:guided`, then `npm run test:builder:js`. All existing JS checks must still pass. Do not remove old assertions merely because their wording is inconvenient; the guarded classic branches retain the old behavior.

## Step 9 — Add browser checks for the new workspace

### File: `tests/theme_builder/builder-beginner-workspace.spec.js`

**Imports/context:** `test`, `expect` from `@playwright/test`. Existing config loads authenticated storage from `THEME_BUILDER_STORAGE_STATE`. `window._builder` is the existing debug GrapesJS instance when `debug=1` is present. Use its API only for observation in these tests; the tested insertion, selection and save actions use visible controls.

**Types:** mocked save response `{success:true,checksum:string,page:string}`. `requests` is an array of submitted save payloads. Each test gets a new browser context. Save requests are intercepted; these new tests do not write a draft to the database.

**Current state:** no guided-workspace suite exists. Existing Playwright `testMatch` already accepts this file name.

**Action:** create this complete file:

```javascript
import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the isolated fixture state");
const URL = "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";
const HOME = "/admin/appearance/themes/Perfect/builder?debug=1";

async function mockSaves(page, failFirst = false) {
  const requests = [];
  await page.route(/\/builder\/save\?page=/, async (route) => {
    requests.push(route.request().postDataJSON());
    if (failFirst && requests.length === 1) {
      await route.fulfill({ status: 500, contentType: "application/json",
        body: JSON.stringify({ success: false, message: "Fixture save failed" }) });
      return;
    }
    const slug = new globalThis.URL(route.request().url()).searchParams.get("page");
    await route.fulfill({ status: 200, contentType: "application/json",
      body: JSON.stringify({ success: true, page: slug, checksum: "guided-test-" + requests.length }) });
  });
  return requests;
}

async function open(page, url = URL) {
  await page.goto(url);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#builderShell")).toHaveClass(/bld-guided/);
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

async function addHero(page) {
  await page.locator('#builderRail [data-rail-tab="add"]').click();
  // The active Add rail can collapse its drawer; reveal through its toggle.
  if (!(await page.locator("#blockSearch").isVisible())) {
    await page.locator("#tbToggleBlocks").click();
  }
  await page.locator('#bldGoalChips [data-goal="all"]').click();
  await page.locator("#blockSearch").fill("spotlight");
  const card = page.locator('#blocksContainer .gjs-block[data-id="hero-section"]');
  await expect(card).toBeVisible();
  await card.click();
  const hero = page.frameLocator("iframe.gjs-frame")
    .locator('[data-bld-origin="custom"][data-bld-block-id="hero-section"]').last();
  await expect(hero).toBeVisible();
  return hero;
}

test.describe("Perfect guided workspace", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("shows private save and review actions without competing guidance", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await expect(page.locator("#tbSave")).toBeVisible();
    await expect(page.locator("#tbSave")).toContainText("Save page privately");
    await expect(page.locator("#tbPublish")).toContainText("Review & publish");
    await expect(page.locator("#tbPreviewMode")).toBeVisible();
    await expect(page.locator("#canvasGuide")).toBeHidden();
    await expect(page.locator("#bldChecklist")).toBeHidden();
    await expect(page.locator("#bldQuickGuide")).toBeHidden();
    await expect(page.locator("#bldWelcomeModal")).toHaveAttribute("aria-hidden", "true");
    await expect(page.locator("#bldSampleNote")).toContainText("sample customer data");
  });

  test("Home Edit a page opens Pages and the shallow outline", async ({ page }) => {
    await mockSaves(page);
    await open(page, HOME);
    await expect(page.locator("#bldStudioHome")).toBeVisible();
    await page.locator('#bldStudioHome .bld-home__card[data-goal="pages"]').click();
    await expect(page.locator("#bldStudioHome")).toBeHidden();
    await expect(page.locator("#bldPageNavigator")).toBeVisible();
    await expect(page.locator("#bldSimpleOutline .bld-outline-row").first()).toBeVisible();
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
  });

  test("managed rows cannot be moved or selected through the outline", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator('#builderRail [data-rail-tab="pages"]').click();
    const managed = page.locator("#bldSimpleOutline .bld-outline-row")
      .filter({ hasText: "Managed page content" }).first();
    await expect(managed).toBeVisible();
    await expect(managed.locator("button")).toHaveCount(0);
  });

  test("selects an addition, moves it using a labelled button and undoes the move", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await addHero(page);
    await page.locator('#builderRail [data-rail-tab="pages"]').click();
    const row = page.locator("#bldSimpleOutline .bld-outline-row")
      .filter({ hasText: "Spotlight hero" }).last();
    await row.locator('[data-outline-action="select"]').click();
    await expect(row).toHaveClass(/is-selected/);
    await expect(page.locator("#bldEditScope")).toHaveText("This item only");
    const order = () => page.evaluate(() => {
      const section = window._builder.getSelected().parent();
      return section.components().map((model) => model.cid).join(",");
    });
    const before = await order();
    const up = row.locator('[data-outline-action="up"]');
    if (await up.isEnabled()) await up.click();
    else await row.locator('[data-outline-action="down"]').click();
    await expect.poll(order).not.toBe(before);
    await page.locator("#tbUndo").click();
    await expect.poll(order).toBe(before);
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
  });

  test("failed save keeps the edit and retry saves privately", async ({ page }) => {
    const requests = await mockSaves(page, true);
    await open(page);
    const hero = await addHero(page);
    const title = hero.locator("h1").first();
    await title.click();
    const input = page.locator('#friendlyInspector textarea[data-fi-action="content"]');
    await input.fill("A private announcement");
    await input.blur();
    await page.locator("#tbSave").click();
    await expect(page.locator("#bldSaveSummary")).toHaveText("Could not save");
    await expect(title).toContainText("A private announcement");
    await page.locator("#bldSummaryRetry").click();
    await expect(page.locator("#bldSaveSummary")).toHaveText("Saved privately");
    await expect(page.locator("#bldSaveExplanation")).toContainText("not live");
    expect(requests.length).toBeGreaterThanOrEqual(2);
    expect(JSON.stringify(requests.at(-1))).toContain("A private announcement");
  });

  test("shared Header selection exposes shared scope without switching to Pro", async ({ page }) => {
    await mockSaves(page);
    await open(page, URL.replace("page=dashboard", "page=header"));
    await page.locator('#builderRail [data-rail-tab="pages"]').click();
    await page.locator('#bldSimpleOutline [data-outline-action="select"]').first().click();
    await expect(page.locator("#bldEditScope")).toHaveText("Shared site part");
    await expect(page.locator("#bldEditScopeHelp")).toContainText("shared header");
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
  });

  test("Home add button search opens Add instead of Site style", async ({ page }) => {
    await mockSaves(page);
    await open(page, HOME);
    await page.locator("#bldHomeSearch").fill("add button");
    await page.locator("#bldHomeSearch").press("Enter");
    await expect(page.locator("#bldContentLibrary")).toBeVisible();
    await expect(page.locator("#bldColorDrawer")).not.toHaveClass(/is-open/);
  });

  test("unsaved site style is distinct from page saving and must be saved before review", async ({ page }) => {
    const pageSaves = await mockSaves(page);
    let styleSaves = 0;
    let compareRequests = 0;
    await page.route("**/builder/theme-settings-load", (route) => route.fulfill({
      status: 200, contentType: "application/json",
      body: JSON.stringify({ success: true, color_vars: {}, checksum: null,
        status: null, has_unpublished_changes: false })
    }));
    await page.route("**/builder/theme-settings-save", (route) => {
      styleSaves += 1;
      return route.fulfill({ status: 200, contentType: "application/json",
        body: JSON.stringify({ success: true, checksum: "style-test-1", draft_checksum: "style-test-1" }) });
    });
    page.on("request", (request) => {
      if (request.url().includes("/builder/compare-pages")) compareRequests += 1;
    });
    await open(page);
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await page.locator('#bldColorPresets [data-preset="ocean"]').click();
    await expect(page.locator("#bldSaveSummary")).toHaveText("Site style not saved yet");
    await expect(page.locator("#bldReviewSiteStyle")).toBeDisabled();
    await page.locator("#tbPublish").click();
    await expect(page.locator("#bldGoLiveModal")).toHaveAttribute("aria-hidden", "true");
    expect(compareRequests).toBe(0);
    await page.locator("#bldColorApply").click();
    await expect.poll(() => styleSaves).toBe(1);
    await expect(page.locator("#bldSaveSummary")).toHaveText("Saved privately");
    expect(pageSaves).toHaveLength(0);
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldReviewSiteStyle")).toBeEnabled();
    await expect(page.locator("#bldColorPublish")).toBeHidden();
  });

  test("startup failure never announces saved or enables publishing", async ({ page }) => {
    await mockSaves(page);
    await page.route(/\/builder\/load\?page=/, (route) => route.fulfill({
      status: 500, contentType: "application/json",
      body: JSON.stringify({ success: false, message: "Fixture initial load failure" })
    }));
    await page.goto(URL);
    await expect(page.locator("#bldSaveSummary")).toHaveText("Could not open this page");
    await expect(page.locator("#tbSave")).toBeDisabled();
    await expect(page.locator("#tbPublish")).toBeDisabled();
  });

  test("workspace classic opt-out omits guided additions", async ({ page }) => {
    await mockSaves(page);
    await page.goto(URL + "&workspace=classic");
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#builderShell")).not.toHaveClass(/bld-guided/);
    await expect(page.locator("#bldSimpleOutline")).toHaveCount(0);
    await expect(page.locator("#bldSaveSummary")).toHaveCount(0);
  });
});
```

The insertion test intentionally chooses All before looking for the same existing hero used by the other builder suites. Do not replace the real block plugin with test-only editor code. If a page has an existing custom hero, `.last()` refers to the new insertion; the outline row and heading must refer to that same model.

**Verification:** run `npx playwright test -c tests/theme_builder/playwright.config.js builder-beginner-workspace.spec.js --list` and confirm ten cases. Execute them against the isolated authenticated fixture. A skip due to absent storage state does not complete this step.

## Step 10 — Adapt the first-owner journey to the new starting experience

### File: `tests/theme_builder/builder-zzz-first-owner.spec.js`

**Imports/context:** existing `test`, `expect`, `execFileSync`, fixture environment guards, teardown reset script, `frame`, `content`, `heroCard`. Keep the dedicated mutation-fixture requirement.

**Types:** browser locators and real fixture save/publish responses. This file intentionally tests actual persistence on the disposable fixture.

**Current state:** the journey waits for and acknowledges the older welcome modal, then assumes Add is visible. It already covers editing, branding, device preview, real save, real publish, and teardown.

**Action A — Find this complete block:**

```javascript
  const welcome = page.locator("#bldWelcomeModal");
  await expect(welcome).toHaveAttribute("aria-hidden", "false");
  await page.locator("#bldWelcomeStart").click();
  await expect(welcome).toHaveAttribute("aria-hidden", "true");
```

**Replace with:**

```javascript
  await expect(page.locator("#builderShell")).toHaveClass(/bld-guided/);
  await expect(page.locator("#bldWelcomeModal")).toHaveAttribute("aria-hidden", "true");
  await expect(page.locator("#tbSave")).toContainText("Save page privately");
  await expect(page.locator("#tbPublish")).toContainText("Review & publish");
```

**Action B — Immediately before its `const heroCard = page.locator(` declaration, insert:**

```javascript
  const addRail = page.locator('#builderRail [data-rail-tab="add"]');
  if (!(await page.locator("#blockSearch").isVisible())) await addRail.click();
  await page.locator('#bldGoalChips [data-goal="all"]').click();
```

Keep the real save and publish request assertions later in this test. Do not append `workspace=classic` to this journey; it is the acceptance path for the new default experience.

**Verification:** run this spec against the isolated fixture with mutation tests enabled; verify the actual save, publish and reset assertions still execute. The guide must not reopen after reload, but absence of that older guide must not write a welcome-completed flag.

## Step 11 — Update review assertions and preserve race/failure coverage

### File: `tests/theme_builder/builder-publish-review.spec.js`

**Imports/context:** existing `test`, `expect`, `installFixtures()`, `openBuilder()`, `openReview()`, and simulated server state `{pages, publishes, settingsPublishes}`. Existing route mocks verify checksum consistency and partial results.

**Types:** existing mock publish items and before/after responses. New assertions read DOM text only; do not change the server mock state machine.

**Current state:** the suite checks “Already live,” a hidden empty list, “Brand colours,” and a visible repeated first-publish guide. New guided copy intentionally replaces those presentations.

**Action A — In the test named `an idle page offers no pending item and sends no publish`, find:**

```javascript
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("Already live");
    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled();
    await expect(page.locator("#bldGoLiveList")).toBeHidden();
```

**Replace with:**

```javascript
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("No changes to publish");
    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled();
    await expect(page.locator("#bldGoLiveList")).toBeVisible();
    await expect(page.locator("#bldGoLiveList")).toContainText("No unpublished items");
    await expect(page.locator("#bldGoLiveList li")).toHaveCount(0);
```

Retain the forced activation and zero-publish assertions immediately following it.

**Action B — Find this exact brand-list assertion:**

```javascript
    await expect(page.locator("#bldGoLiveList")).toContainText(
      "Brand colours",
    );
```

**Replace with:**

```javascript
    await expect(page.locator("#bldGoLiveList")).toContainText("Site style");
    await expect(page.locator("#bldGoLiveList")).toContainText("Across your website");
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("Publish 1 item");
```

**Action C — In the test named `first ever publish guides the steps and celebrates afterwards`, find:**

```javascript
    // Three-step first-time guide shows above the review.
    await expect(page.locator("#bldGoLiveFirst")).toBeVisible();
    await expect(page.locator("#bldGoLiveFirst")).toContainText(
      "Your first time going live",
    );
```

**Replace with:**

```javascript
    // Guided mode uses the frozen item list and comparison as its guide.
    await expect(page.locator("#bldGoLiveFirst")).toBeHidden();
    await expect(page.locator("#bldGoLiveTitle")).toHaveText("Review your changes");
    await expect(page.locator("#bldGoLiveList")).toContainText("Items included in this publish");
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("Publish 1 item");
```

Retain its celebration, verified success and subsequent-review assertions. The plan does not introduce a new celebration mechanism.

**Action D — Add this test immediately before the final `});` of the existing describe block:**

```javascript
  test("review labels shared and site-wide scope from frozen pending items", async ({ page }) => {
    await installFixtures(page, {
      pages: {
        header: { publishedChecksum: "header-old" },
        dashboard: { publishedChecksum: "dashboard-old" }
      }
    });
    await openBuilder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveList")).toContainText("Shared header");
    await expect(page.locator("#bldGoLiveList")).toContainText("Page layout:");
    await expect(page.locator("#bldGoLiveList input[type='checkbox']")).toHaveCount(0);
    await expect(page.locator("#bldGoLiveList")).toContainText("Items publish one at a time");
    await page.locator("#bldGoLiveCancel").click();
  });
```

Do not change tests that verify editing after review, compare-pane load failure, rapid double click, status verification failure, delayed batch locks, and partial publish failure. Those tests protect the publishing boundary that a visual refresh must preserve.

**Verification:** execute the entire `builder-publish-review.spec.js` suite. Confirm the idle case sends zero publishes, the stale-manifest case sends zero publishes, the double-click case sends one request per item, and the partial-failure case retains its exact pending item. Then run the real first-owner journey in Step 10.

## Step 12 — Keep explicit coverage of the older modal tour

### File: `tests/theme_builder/builder-redesign.spec.js`

**Imports/context:** existing `test`, `expect`, `BUILDER_URL`. `?designer=classic` is the existing pre-v2 experience, including the older welcome guide and floating checklist. The other suites continue exercising the new default guided workspace.

**Types:** URL strings and Playwright locators only. No fixture data mutation changes.

**Current state:** the first three cases explicitly assert the old modal welcome/tour and floating checklist behavior. That behavior remains on the existing classic designer route.

**Action A — Add after the current `BUILDER_URL` declaration:**

```javascript
const LEGACY_GUIDE_URL = BUILDER_URL + "&designer=classic";
```

**Action B — In these three named tests only, replace the first `await page.goto(BUILDER_URL);` with `await page.goto(LEGACY_GUIDE_URL);`:**

1. `first-run guide returns until the user chooses how to start`
2. `choosing the guided tour remembers the first-run choice`
3. `plain-language chrome: rail, mode pill, checklist, help drawer`

Use the exact replacement line:

```javascript
    await page.goto(LEGACY_GUIDE_URL);
```

Keep all their assertions. Leave every other test URL and every other spec on the default route. The new default's absence of duplicate onboarding is checked explicitly in Step 9, so this is compatibility coverage rather than removal of coverage.

**Verification:** list this spec's cases, then run it on the isolated fixture. Confirm those three cases load `designer=classic` and the remaining cases still load Perfect's default workspace.

## Step 13 — Extend the existing shell-class contract for the guarded variant

### File: `tests/theme_builder/designer_v2_contract_test.js`

**Imports/context:** existing CommonJS `fs`, `path`, `template`, `editor`, `css`, and assertions array. Do not change the test runner or remove classic-designer checks.

**Types:** each assertion is `[description:string, condition:boolean]`.

**Current state:** one assertion matches the complete old class attribute including its closing quote, which intentionally changes in Step 2.

**Action — Find this assertion entry:**

```javascript
  [
    "shell gets the v2 class only when the flag is on",
    template.includes('class="builder-shell<?= $designerV2 ? " bld-designer-v2" : "" ?>"'),
  ],
```

**Replace with:**

```javascript
  [
    "shell preserves the v2 flag and gates the guided class to Perfect with an opt-out",
    template.includes('class="builder-shell<?= $designerV2 ? " bld-designer-v2" : "" ?><?= $guidedWorkspace ? " bld-guided" : "" ?>"') &&
      template.includes('$guidedWorkspace = $designerV2') &&
      template.includes('$builderTheme === "Perfect"') &&
      template.includes('($_GET["workspace"] ?? "guided") !== "classic"'),
  ],
```

This updates the brittle class string while retaining the original v2 condition and checking the new Perfect-only/opt-out guard. Behavioral fallback coverage is supplied in Step 9; do not replace it with this source assertion.

**Verification:** run `node tests/theme_builder/designer_v2_contract_test.js` and confirm all existing assertions plus this updated assertion pass.

## Step 14 — Check the new colour pairs against the actual stylesheet

### File: `tests/theme_builder/contrast_check.js`

**Imports/context:** existing CommonJS `fs` and `path`; existing `parseBlock()`, `check()`, `ratio()`, `luminance()`, and `failures`. This script is already included in `test:builder:js`.

**Types:** token dictionaries are `Record<string, '#RRGGBB'>`; ratios are floating-point numbers. Use the existing sRGB linearization and contrast calculation: `(max(L1,L2)+0.05)/(min(L1,L2)+0.05)`.

**Current state:** checks the base dark tokens and base light tokens, but does not parse the new `.bld-guided` light override.

**Action — Insert immediately before `if (failures.length) {`:**

```javascript
const guided = parseBlock("body.bld-chrome-light .bld-guided {");
console.log("-- guided light editor --");
for (const surface of ["bld-bg", "bld-panel", "bld-panel-2", "bld-panel-3"]) {
  check("guided fg on " + surface, "bld-fg", surface, guided, 4.5);
  check("guided help on " + surface, "bld-fg-soft", surface, guided, 4.5);
}
check("guided primary text", "bld-fg", "bld-amber", guided, 4.5);
check("guided scope label", "bld-blue", "bld-panel-2", guided, 4.5);
check("guided focus on panel", "bld-blue", "bld-panel", guided, 3);
```

Do not change the old thresholds or remove failures. If the scoped colour rule is missing, the check must throw rather than silently testing a hardcoded replacement palette.

**Verification:** run `node tests/theme_builder/contrast_check.js` and `npm run test:builder:js`. Inspect keyboard focus visually as well; contrast ratios do not prove that focus is visible or unclipped.

## Step 15 — Record release evidence and complete the acceptance matrix

### File: `docs/theme-builder-guided-execution-report.md`

**Imports/context:** Markdown artifact only. No runtime imports. Read the application commands and test configuration established by earlier steps. Place this report under the application root's `docs` directory; it is an execution artifact distinct from this planning document in the outer workspace.

**Types:** each check result is `PASS|FAIL|SKIPPED|NOT RUN`; record exact exit codes. Screenshots must be real browser screenshots captured after implementation, not the generated design concepts.

**Current state:** file does not exist. This step does not authorize deployment or database changes to a live panel. The isolated fixture runner already creates its own disposable database and server.

**Action A — Create this report skeleton and fill every placeholder with observed results:**

```markdown
# Perfect guided workspace execution report

Implemented on: YYYY-MM-DD
Application root: ...
Changed source files: ...
Generated deployment files: ...

## Commands

| Command | Result | Exit code | Evidence path |
| --- | --- | --- | --- |
| php -l core/temp/admin/appearance/themes-builder.php | NOT RUN | — | — |
| npm run test:builder:js | NOT RUN | — | — |
| npm run test:builder:php | NOT RUN | — | — |
| npm run build:builder | NOT RUN | — | — |
| node build_builder_assets.cjs --check | NOT RUN | — | — |
| npm run test:builder:release:isolated | NOT RUN | — | — |

## Browser matrix

| Browser size | Editor theme | Mode | Page | Result | Screenshot |
| --- | --- | --- | --- | --- | --- |
| 1600x1000 | light | Simple | dashboard | NOT RUN | — |
| 1440x900 | dark | Simple | neworder | NOT RUN | — |
| 1280x800 | light | Simple | header | NOT RUN | — |
| 1024x768 | light | Simple | services | NOT RUN | — |
| 720x900 | dark | Simple | dashboard | NOT RUN | — |
| 390x844 | light | review gate | dashboard | NOT RUN | — |
| 1440x900 | light | Pro | dashboard | NOT RUN | — |
| 1440x900 | light | workspace=classic | dashboard | NOT RUN | — |
| 1440x900 | light | designer=classic | dashboard | NOT RUN | — |

## Behavioral acceptance

Record each acceptance row from the plan with PASS/FAIL and evidence.

## Known limitations

List only observed limitations; include any skipped checks and their cause.
```

**Action B — Run these commands from the application root in this order; record each output and stop at the first failure:**

```powershell
php -l core/temp/admin/appearance/themes-builder.php
npm run test:builder:js
npm run test:builder:php
npm run build:builder
node build_builder_assets.cjs --check
```

**Action C — Run the existing disposable fixture release command:**

The wrapper requires `DB_HOST`, `DB_USER`, and `DB_PASS` to be explicitly present in its environment. Reuse the developer's existing fixture connection settings. Do not read secrets into the report and do not point `THEME_BUILDER_TEST_DSN` at a live database. The wrapper sets its own generated database name, server port, authentication state and mutation-test flag.

```powershell
npm run test:builder:release:isolated
```

If any of the three required connection variables is absent, record `SKIPPED: isolated fixture credentials not configured`, finish all checks that do not need them, and report that release validation remains incomplete. Do not invent credentials, seed a live database, or describe skipped integration checks as passing.

For diagnosis after a failed full run, the existing wrapper accepts:

```powershell
python tests/theme_builder/run_release_fixture.py --grep 'Perfect guided workspace|Go-live review|first-time owner'
```

This filtered run is diagnostic only; the full release run must pass before completion. Keep its existing cleanup/teardown behavior.

**Action D — Complete this behavioral matrix. Use existing regression suites for preserved behavior and the new suite for additions. Do not write duplicate tests when an existing case already verifies the requirement.**

| Requirement | Exact expected outcome | Evidence |
| --- | --- | --- |
| Initial readiness | Loading summary until actual initial load resolves; failed load has error summary and disabled Save/Publish. | New startup and toolbar cases. |
| Normal entry | No-page URL opens Studio Home; Edit a page exposes Pages and the shallow outline. | New Home case. |
| Deep links | Explicit `?page=dashboard` retains Add/All and loads the requested page. | Existing suites plus new default case. |
| Basic selection | Selecting custom text exposes the current inspector and “This item only.” | New outline case; existing usability suite. |
| Shallow outline | Managed row has no controls. Custom additions have select and bounded move actions. | New managed/move cases. |
| Undo | One move can be undone without changing forms or losing text. | New move case; existing editor interactions. |
| Pending edits | New or unsaved edits never display “Saved privately.” After mocked/real save success, display Saved privately with pending count. | New retry case and first-owner real save. |
| Save errors | Text stays on screen; retry uses existing save queue and CSRF/checksum path. | New retry case; existing request and state-race suites. |
| Input ownership | Typing, IME composition, switching selection, and page changes cannot apply deferred text to the wrong item. | `builder-state-races.spec.js`, `builder-usability.spec.js`. |
| Safe brand scope | Drawer says Across your website; site style has its own private save; unsaved style blocks review without refreshing away the candidate; the old direct colour-publish action routes through review. Unavailable image drafts retain current legacy warning. | New site-style case, brand-image contract and manual drawer inspection. |
| Shared parts | Header/Footer have a shared scope badge; audience switching retains its existing dirty-state guard. | New Header case; `builder-shared-audience.spec.js`. |
| Real order forms | New order/services/tickets/payment form behavior remains connected to the existing panel. No form field is made editable by outline rendering. | PHP renderer/template contracts and existing dynamic-block tests. |
| Layout payload | UI-only scope/status/outline data does not enter the save payload. | Existing serialization/save contracts; inspect request payload. |
| Publish freeze | Editing after opening review invalidates it; no stale batch publishes. | Existing publish-review race case. |
| Compare failure | Failed comparison never enables confirm. | Existing publish-review failure case. |
| Batch semantics | List includes every frozen item once; site style and shared parts state their reach. No item-selection checkboxes. | New review-scope case. |
| Partial success | Successful items stay live; failed items remain pending and are named in the result. | Existing publish-review partial-failure case. |
| Designer role | Existing designer-role restrictions remain; no presentation function enables publish. | Existing role integration tests; inspect disabled action. |
| Keyboard | Native outline buttons tab in DOM order; labels identify move direction; focus survives list refresh when the control still exists. | Keyboard traversal and new outline assertions. |
| Editor themes | Light and dark chrome remain readable; changing chrome does not change storefront colours. | Contrast script and before/after canvas observation. |
| Responsive width | Toolbar controls stay on screen; drawers can close; no clipped primary action. | Real screenshots from all matrix sizes. |
| Phone preview | At desktop browser width, switching canvas to Mobile keeps editing available. At 390 px browser width, editing gate remains. | Existing viewport suite and manual matrix. |
| Fallbacks | workspace=classic omits new controls; designer=classic retains older guide. | New opt-out case and updated legacy guide cases. |
| Asset parity | Source CSS and plain/minified JS match served public copies. No stale minified module loads. | Build `--check` success; network paths. |

For manual screenshots, use the existing project's Playwright tooling or the computer-use skill if operating a live browser. Do not treat the concept images as implementation evidence. Save screenshots under the existing application `artifacts` directory with descriptive names such as `guided-1440-light-dashboard.png` and reference their actual paths in the report.

**Verification:** every command and applicable acceptance row has an observed result. All required checks pass; every SKIPPED/NOT RUN row remains explicitly listed as incomplete validation. No application deployment has occurred. Provide the execution report and screenshots with the completed change.

## Scope boundary and further recommendations

The ordered steps above are the executable iteration. The following ideas are **deferred** and must not be implemented by the Mini model as extra scope:

| Later improvement | Why it is deferred | Entry condition for a separate plan |
| --- | --- | --- |
| A searchable media manager with crop/focal-point tools | Existing uploads and saved image picking already exist. Cropping adds asset lifecycle, sizing, and accessibility requirements. | Confirm image storage limits and required output sizes. |
| A complete page-template gallery with categories and thumbnails | The current makeover wizard already chooses compatible starter layouts. A separate catalogue should use those policies rather than fork them. | Agree exact starter pages and preview data. |
| “Preview on my phone” sharing improvements | Existing QR/snapshot tools already exist, with availability gates. Expiry and privacy rules need their own feature work. | Document snapshot expiry and target audience. |
| Touch editing below 640 px | Current product intentionally offers review only at that width. A new mobile editor needs different selection and panel mechanics. | Request explicit full mobile authoring support. |
| Multi-language builder copy | Existing dictionary and `data-i18n` cover much of v2, while older code still has inline English. | Confirm target languages and translation ownership. New module copy is centralized for that later move. |
| Per-item publish selection | Current frozen batches and comparisons assume all pending items. Adding checkboxes without server behavior would be misleading. | Define checksum, comparison, dependency and partial-selection semantics. |
| Account-wide onboarding completion | Current guides are per-browser convenience flags. A durable account preference needs a server-owned preference store. | Confirm per-admin versus per-panel persistence requirements. |
| Section renaming in Simple mode | Persistent component properties and base-node naming are constrained by the current schema. | Define a saved label field and migration/validation compatibility. |

## Planning-time verification record

During preparation of this document, the existing application was inspected and these read-only baseline checks were run on 2026-11-10:

- `npm run test:builder:js` — PASS, exit code 0, including lint and all existing JS contract checks.
- `npm run test:builder:php` — PASS, exit code 0, including validator, migrator, renderer, templates, endpoints, blocks, sanitizer, previews and preview-link checks.

The proposed snippets were also checked in temporary files outside the application:

- Complete new module, pure test file, and ten-case browser spec — Node syntax checks PASS.
- Proposed status, task-routing and scope pure-function cases — PASS.
- Editor and inspector replacements assembled against the inspected source, plus the new module — ESLint PASS with the application's existing configuration.
- Template insertions assembled against the inspected source — PHP syntax PASS.
- Assembled source passed the existing selection, serialization, save, UX, pending-status, updated designer-shell, and extended contrast checks. These were read through temporary source overrides; application files were not replaced.
- All fifteen step headings, fenced blocks, and local image references were checked for structural consistency.

The baseline results describe the current application; snippet results cover only syntax, lint, pure functions and the listed source-contract checks. Neither establishes runtime browser acceptance of the future implementation. The two generated PNGs and this plan are the requested deliverables; application source changes are left for the executing model.
