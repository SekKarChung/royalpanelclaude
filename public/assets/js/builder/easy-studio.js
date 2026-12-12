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
    var backLink = byId("tbBack");
    if (backLink) backLink.title = "Exit to your themes";
    var discard = byId("bldColorRevert");
    if (discard) discard.textContent = "Discard saved draft";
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
