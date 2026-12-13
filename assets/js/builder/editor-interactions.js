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

  function attributes(component) {
    return component && component.getAttributes
      ? component.getAttributes()
      : {};
  }

  function isRegisteredSection(component) {
    var attrs = attributes(component);
    return attrs["data-bld-type"] === "section" &&
      Boolean(attrs["data-bld-key"]);
  }

  function isAttachedTo(component, wrapper) {
    var cursor = component;
    while (cursor) {
      if (cursor === wrapper) return true;
      cursor = cursor.parent && cursor.parent();
    }
    return false;
  }

  function registeredSectionFor(component, wrapper) {
    if (!isAttachedTo(component, wrapper)) return null;

    var cursor = component;
    while (cursor && cursor !== wrapper) {
      if (isRegisteredSection(cursor)) return cursor;
      cursor = cursor.parent && cursor.parent();
    }
    return null;
  }

  function registeredSections(wrapper) {
    var found = [];

    function visit(component) {
      if (!component) return;
      if (isRegisteredSection(component)) found.push(component);
      if (!component.components) return;

      component.components().each(function (child) {
        visit(child);
      });
    }

    visit(wrapper);
    return found;
  }

  function resolveInsertionPlacement(wrapper, selected, pending) {
    if (!wrapper) return null;

    if (
      pending &&
      isRegisteredSection(pending.section) &&
      isAttachedTo(pending.section, wrapper)
    ) {
      return {
        section: pending.section,
        at: pending.side === "before"
          ? 0
          : pending.section.components().length,
        source: pending.side === "before" ? "before" : "after"
      };
    }

    var section = registeredSectionFor(selected, wrapper);

    if (section) {
      var directChild = selected;

      while (
        directChild &&
        directChild !== section &&
        directChild.parent() !== section
      ) {
        directChild = directChild.parent();
      }

      if (
        directChild &&
        directChild !== section &&
        attributes(directChild)["data-bld-origin"] === "custom"
      ) {
        return {
          section: section,
          at: section.components().indexOf(directChild) + 1,
          source: "selection"
        };
      }

      return {
        section: section,
        at: section.components().length,
        source: "end"
      };
    }

    var sections = registeredSections(wrapper);
    var lastSection = sections[sections.length - 1];

    return lastSection
      ? {
          section: lastSection,
          at: lastSection.components().length,
          source: "end"
        }
      : null;
  }

  function placeToolbar(selection, bounds, size) {
    var gap = 8;

    if (
      !selection || !bounds || !size ||
      bounds.right <= bounds.left ||
      bounds.bottom <= bounds.top ||
      selection.bottom <= bounds.top ||
      selection.top >= bounds.bottom ||
      selection.right <= bounds.left ||
      selection.left >= bounds.right ||
      size.width > bounds.right - bounds.left - gap * 2 ||
      size.height > bounds.bottom - bounds.top - gap * 2
    ) {
      return null;
    }

    function clamp(value, minimum, maximum) {
      return Math.min(Math.max(value, minimum), maximum);
    }

    var left = clamp(
      selection.left + (selection.right - selection.left) / 2 -
        size.width / 2,
      bounds.left + gap,
      bounds.right - size.width - gap
    );

    var above = selection.top - size.height - gap;
    var below = selection.bottom + gap;
    var top;

    if (above >= bounds.top + gap) {
      top = above;
    } else if (below + size.height <= bounds.bottom - gap) {
      top = below;
    } else {
      top = clamp(
        selection.top,
        bounds.top + gap,
        bounds.bottom - size.height - gap
      );
    }

    return {
      left: Math.round(left),
      top: Math.round(top)
    };
  }

  // Device preview geometry (Step 9): device names must match the editor's
  // existing case-sensitive device IDs ("Mobile", "Tablet"). The returned
  // scale never exceeds the fit scale for the available host area, so the
  // preview never overflows the canvas. Rotation only applies to phones and
  // tablets.
  function builderViewportGeometry(input) {
    input = input || {};
    var phone = input.device === "Mobile";
    var tablet = input.device === "Tablet";
    var desktop = input.device === "Desktop";
    var width = phone ? 375 : tablet ? 768 : desktop ? 1280 : Math.max(1, input.availableWidth);
    var height = phone ? 667 : tablet ? 1024 : desktop ? 900 : Math.max(1, input.availableHeight);
    if ((phone || tablet) && input.landscape) {
      var swap = width; width = height; height = swap;
    }
    var requestedScale = Math.max(0.25, Math.min(2, input.zoom / 100));
    var availableHeight = Math.max(1, input.availableHeight);
    var fitScale = Math.min(1,
      Math.max(1, input.availableWidth) / width,
      input.fitWidth ? 1 : availableHeight / height);
    var scale = Math.min(requestedScale, fitScale);
    // On short phone screens, scroll inside the preview at a readable scale.
    // Keep the selected breakpoint width and vary only the visible height.
    if (input.fitWidth) height = Math.max(1, Math.floor(availableHeight / scale));
    return { width: width, height: height, scale: scale,
      displayWidth: width * scale, displayHeight: height * scale };
  }

  // Recursive block-policy collector (Step 9): collects block identifiers
  // from a serialized component tree. The caller-supplied isKnown(id)
  // decides which identifiers are valid block IDs (the caller maps
  // "section" to "bld-section" before lookup); unknown JSON component
  // types are ignored here and still go through the normal serializer and
  // server validation. A missing callback throws a TypeError rather than
  // granting permission.
  function collectBlockIds(node, resultSet, isKnown) {
    if (typeof isKnown !== "function") {
      throw new TypeError("collectBlockIds requires an isKnown callback");
    }
    if (resultSet === undefined || resultSet === null) {
      resultSet = new Set();
    }
    if (Array.isArray(node)) {
      node.forEach(function (child) {
        collectBlockIds(child, resultSet, isKnown);
      });
      return resultSet;
    }
    if (!node || typeof node !== "object") {
      return resultSet;
    }

    var attrs = node.attributes && typeof node.attributes === "object"
      ? node.attributes
      : {};
    [
      node.type,
      attrs["data-gjs-type"],
      attrs["data-bld-block-id"]
    ].forEach(function (candidate) {
      var id = typeof candidate === "string" ? candidate : "";
      if (id && isKnown(id)) {
        resultSet.add(id);
      }
    });

    if (Array.isArray(node.components)) {
      node.components.forEach(function (child) {
        collectBlockIds(child, resultSet, isKnown);
      });
    }
    return resultSet;
  }

  // Unregistered icon children inside editable base text belong to the text control.
  function editableBaseOwner(component) {
    var attrs = attributes(component);
    if (attrs["data-bld-node"] || attrs["data-bld-origin"] === "custom") return component;
    var cursor = component && component.parent && component.parent();
    while (cursor) {
      var parentAttrs = attributes(cursor);
      if (parentAttrs["data-bld-node"] && String(parentAttrs["data-bld-can-content"]) === "1") return cursor;
      cursor = cursor.parent && cursor.parent();
    }
    return component;
  }

  root.ThemeBuilderEditorInteractions = Object.freeze({
    editableBaseOwner: editableBaseOwner,
    isEditableTarget: isEditableTarget,
    shouldDeleteSelectedComponent: shouldDeleteSelectedComponent,
    isRegisteredSection: isRegisteredSection,
    isAttachedTo: isAttachedTo,
    registeredSectionFor: registeredSectionFor,
    resolveInsertionPlacement: resolveInsertionPlacement,
    placeToolbar: placeToolbar,
    builderViewportGeometry: builderViewportGeometry,
    collectBlockIds: collectBlockIds
  });
})(window);
