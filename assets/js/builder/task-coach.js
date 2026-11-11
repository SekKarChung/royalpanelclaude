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
