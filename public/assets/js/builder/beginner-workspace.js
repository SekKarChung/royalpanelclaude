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
    if (/\b(view|visit|see|open) (my |the |our )?(live )?(web ?site|site)\b/.test(text)) return "view";
    if (/\bsave\b/.test(text) && /\b(draft|page|privately)\b/.test(text)) return "save";
    if (/\b(logo|favicon)\b/.test(text)) return "look";
    if (/\b(add|insert)\b/.test(text)) return "add";
    if (/\b(publish|go live|launch)\b/.test(text)) return "publish";
    if (/\b(phone|mobile|preview)\b/.test(text)) return "phone";
    if (/\b(ready-made|ready made|template|starter|layout)\b/.test(text)) return "makeover";
    if (/\b(logo|colou?rs?|brand|branding|fonts?|favicon)\b/.test(text)) return "look";
    if (/\b(pages?|edit|text|headline|heading|title|words|button|pictures?|photos?|images?|header|footer|dashboard)\b/.test(text)) return "pages";
    if (/\b(announcements?|discounts?|sections?|services?|offers?|banners?|faq|pricing)\b/.test(text)) return "add";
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
    var additions = document.getElementById("bldOnlyAdditions");
    var frame = null;
    var context = { mode: "none" };
    var signature = "";

    function renderOutline(rows, busy, ready) {
      if (!outline) return;
      var filtered = additions && additions.checked;
      if (filtered) rows = rows.filter(function (row) { return row.addition; });
      var next = JSON.stringify([busy, ready, filtered, rows]);
      if (next === signature) return;
      signature = next;
      text("bldOutlineHelpText", filtered ?
        "Choose an addition to edit. Clear the filter to see its position and move it." :
        "Choose a section to edit. Use the arrow buttons to move your additions.");
      var focused = outline.contains(document.activeElement) ? {
        id: document.activeElement.dataset.outlineId,
        action: document.activeElement.dataset.outlineAction
      } : null;
      outline.replaceChildren();
      if (!rows.length) {
        var empty = document.createElement("li");
        empty.textContent = !ready ? "Your page outline appears when the preview is ready." :
          filtered ? "No added sections on this page. Open Add to choose one." :
          "This page has no sections to show.";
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
        if (!filtered && (row.canUp || row.canDown)) {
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
      renderOutline(state.outline, state.busy || !state.ready, state.ready);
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
      if (additions) additions.checked = false;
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
    if (additions) additions.addEventListener("change", schedule);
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
      if (additions) additions.removeEventListener("change", schedule);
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
