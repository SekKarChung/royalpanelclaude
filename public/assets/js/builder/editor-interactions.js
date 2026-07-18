(function (root) {
  "use strict";

  var EDITABLE_SELECTOR = [
    "input",
    "textarea",
    "select",
    '[contenteditable=""]',
    '[contenteditable="true"]',
    '[role="textbox"]',
    ".gjs-rte-action",
    ".gjs-rte-toolbar",
  ].join(",");

  function isEditableTarget(target) {
    return Boolean(
      target &&
        target.nodeType === 1 &&
        typeof target.closest === "function" &&
        target.closest(EDITABLE_SELECTOR),
    );
  }

  function shouldDeleteSelectedComponent(event) {
    if (!event || event.defaultPrevented || event.isComposing) return false;
    if (event.key !== "Delete") return false;
    if (event.ctrlKey || event.metaKey || event.altKey) return false;
    return !isEditableTarget(event.target);
  }

  root.ThemeBuilderEditorInteractions = Object.freeze({
    isEditableTarget: isEditableTarget,
    shouldDeleteSelectedComponent: shouldDeleteSelectedComponent,
  });
})(window);
