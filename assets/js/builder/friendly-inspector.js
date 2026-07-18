(function () {
  "use strict";

  var SHADOWS = {
    none: "none",
    soft: "0 4px 12px rgba(0,0,0,.12)",
    medium: "0 8px 24px rgba(0,0,0,.18)",
    strong: "0 16px 40px rgba(0,0,0,.28)",
  };

  function escapeHtml(value) {
    if (value === null || value === undefined) return "";
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function selectedContext(editor) {
    var selected = editor.getSelected();
    if (!selected) {
      return { mode: "none", component: null };
    }

    var attrs = selected.getAttributes ? selected.getAttributes() : {};

    if (attrs["data-bld-origin"] === "base" && attrs["data-bld-node"]) {
      var definition = selected.get("bldBaseDefinition") || null;
      var capabilities =
        window.ThemeBuilderBaseNodeUtils.definitionCapabilities(definition);

      return {
        mode: "base-node",
        component: selected,
        label: attrs["data-bld-node-label"] || "Theme element",
        multiple: attrs["data-bld-node-multiple"] === "1",
        definition: definition,
        capabilities: capabilities,
      };
    }

    var cursor = selected;
    var hasBaseAncestor = false;
    while (cursor) {
      var cursorAttrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (
        cursorAttrs["data-bld-origin"] === "base" &&
        !cursorAttrs["data-bld-node"]
      ) {
        hasBaseAncestor = true;
      }
      cursor = cursor.parent && cursor.parent();
    }

    if (attrs["data-bld-type"] === "section") {
      return { mode: "none", component: null };
    }

    if (hasBaseAncestor) {
      return {
        mode: "base-unregistered",
        component: selected,
        label: "Locked theme element",
        multiple: false,
      };
    }

    if (attrs["data-bld-origin"] === "base" && !attrs["data-bld-node"]) {
      return {
        mode: "base-unregistered",
        component: selected,
        label: selected.getName
          ? selected.getName()
          : selected.get("tagName") || "Element",
        multiple: false,
      };
    }

    return {
      mode: "custom",
      component: selected,
      label: selected.getName ? selected.getName() : "Custom block",
      multiple: false,
    };
  }

  function parseLength(value, fallbackNumber, fallbackUnit) {
    if (!value) return { number: fallbackNumber, unit: fallbackUnit };
    var match = String(value).match(/^(-?\d+(?:\.\d+)?)(px|%|rem)?$/);
    if (match) {
      return {
        number: parseFloat(match[1]),
        unit: match[2] || fallbackUnit,
      };
    }
    return { number: fallbackNumber, unit: fallbackUnit };
  }

  function parseFourSides(value) {
    if (!value) {
      return { top: 0, right: 0, bottom: 0, left: 0, unit: "px" };
    }
    var tokens = String(value).trim().split(/\s+/);
    var sides = [];
    tokens.forEach(function (t) {
      sides.push(parseLength(t, 0, "px"));
    });

    var top,
      right,
      bottom,
      left,
      unit = "px";
    if (sides.length === 1) {
      top = right = bottom = left = sides[0].number;
      unit = sides[0].unit;
    } else if (sides.length === 2) {
      top = bottom = sides[0].number;
      right = left = sides[1].number;
      unit = sides[0].unit;
    } else if (sides.length === 3) {
      top = sides[0].number;
      right = left = sides[1].number;
      bottom = sides[2].number;
      unit = sides[0].unit;
    } else if (sides.length >= 4) {
      top = sides[0].number;
      right = sides[1].number;
      bottom = sides[2].number;
      left = sides[3].number;
      unit = sides[0].unit;
    } else {
      top = right = bottom = left = 0;
    }
    return { top: top, right: right, bottom: bottom, left: left, unit: unit };
  }

  function fourSideValue(top, right, bottom, left, unit) {
    return [
      Number(top) + unit,
      Number(right) + unit,
      Number(bottom) + unit,
      Number(left) + unit,
    ].join(" ");
  }

  function setStyle(component, property, value) {
    var next = {};
    next[property] = value;
    component.addStyle(next);
  }

  function setAttribute(component, name, value) {
    var attrs = {};
    attrs[name] = value;
    component.addAttributes(attrs);
  }

  function toggleClass(component, className, visible) {
    if (visible) {
      component.removeClass(className);
    } else {
      component.addClass(className);
    }
  }

  function applyControl(editor, control, options) {
    var context = selectedContext(editor);
    if (!context.component) return;

    // Auto-register unregistered base elements on first edit
    if (
      context.mode === "base-unregistered" &&
      options &&
      typeof options.onAutoRegister === "function"
    ) {
      options.onAutoRegister(context.component);
      // Re-read context after registration
      context = selectedContext(editor);
    }

    var component = context.component;
    var action = control.getAttribute("data-fi-action");
    var val = control.value;

    // Reject forbidden actions for base-node mode
    if (context.mode === "base-node") {
      var capabilities = context.capabilities || {
        content: false,
        attributes: [],
      };
      var attributeActionMap = {
        href: "href",
        "image-src": "src",
        "image-alt": "alt",
      };

      if (
        (action === "content" || action === "button-label") &&
        !capabilities.content
      ) {
        return;
      }

      if (
        attributeActionMap[action] &&
        capabilities.attributes.indexOf(attributeActionMap[action]) === -1
      ) {
        return;
      }
    }

    if (action === "reset-design") {
      if (context.mode === "base-node") {
        var updateGroup = options && options.updateBaseNodeGroup;
        var resetTarget = function (target) {
          var initial = target.get("bldBaseInitialState") || {
            styles: {},
            content: "",
            attributes: {},
          };
          target.setStyle(Object.assign({}, initial.styles || {}));
          if (
            context.capabilities.content &&
            options &&
            typeof options.setBaseNodeContent === "function"
          ) {
            options.setBaseNodeContent(target, String(initial.content || ""));
          }
          target.addAttributes(Object.assign({}, initial.attributes || {}));
        };

        if (updateGroup) {
          updateGroup(component, resetTarget);
        } else {
          resetTarget(component);
        }
      } else {
        component.setStyle({});
      }
      if (options && typeof options.onChange === "function") {
        options.onChange();
      }
      return;
    }

    var num, unit, linked, top, right, bottom, left;
    switch (action) {
      case "content":
      case "button-label":
        if (
          context.mode === "base-node" &&
          options &&
          typeof options.setBaseNodeContent === "function"
        ) {
          options.setBaseNodeContent(component, val);
        } else {
          component.set("content", val);
        }
        break;
      case "href":
        setAttribute(component, "href", val);
        break;
      case "image-src":
        setAttribute(component, "src", val);
        break;
      case "image-alt":
        setAttribute(component, "alt", val);
        break;
      case "width-mode":
        if (val === "auto") {
          setStyle(component, "width", "");
        } else if (val === "full") {
          setStyle(component, "width", "100%");
        } else {
          var wVal = document.querySelector('[data-fi-action="width-value"]');
          var wUnit = document.querySelector('[data-fi-action="width-unit"]');
          num = wVal ? wVal.value : "100";
          unit = wUnit ? wUnit.value : "px";
          setStyle(component, "width", num + unit);
        }
        break;
      case "width-value":
      case "width-unit":
        var wMode = document.querySelector('[data-fi-action="width-mode"]');
        if (wMode && wMode.value === "custom") {
          num = document.querySelector('[data-fi-action="width-value"]').value;
          unit = document.querySelector('[data-fi-action="width-unit"]').value;
          setStyle(component, "width", num + unit);
        }
        break;
      case "max-width-value":
      case "max-width-unit":
        num = document.querySelector(
          '[data-fi-action="max-width-value"]',
        ).value;
        unit = document.querySelector(
          '[data-fi-action="max-width-unit"]',
        ).value;
        setStyle(component, "max-width", num ? num + unit : "");
        break;
      case "height-mode":
        if (val === "auto") {
          setStyle(component, "height", "");
        } else {
          var hVal = document.querySelector('[data-fi-action="height-value"]');
          var hUnit = document.querySelector('[data-fi-action="height-unit"]');
          num = hVal ? hVal.value : "100";
          unit = hUnit ? hUnit.value : "px";
          setStyle(component, "height", num + unit);
        }
        break;
      case "height-value":
      case "height-unit":
        var hMode = document.querySelector('[data-fi-action="height-mode"]');
        if (hMode && hMode.value === "custom") {
          num = document.querySelector('[data-fi-action="height-value"]').value;
          unit = document.querySelector('[data-fi-action="height-unit"]').value;
          setStyle(component, "height", num + unit);
        }
        break;
      case "padding-linked":
      case "padding-top":
      case "padding-right":
      case "padding-bottom":
      case "padding-left":
      case "padding-unit":
        linked = document.querySelector(
          '[data-fi-action="padding-linked"]',
        ).checked;
        unit = document.querySelector('[data-fi-action="padding-unit"]').value;
        top = document.querySelector('[data-fi-action="padding-top"]').value;
        right = linked
          ? top
          : document.querySelector('[data-fi-action="padding-right"]').value;
        bottom = linked
          ? top
          : document.querySelector('[data-fi-action="padding-bottom"]').value;
        left = linked
          ? top
          : document.querySelector('[data-fi-action="padding-left"]').value;
        setStyle(
          component,
          "padding",
          fourSideValue(top, right, bottom, left, unit),
        );
        break;
      case "margin-linked":
      case "margin-top":
      case "margin-right":
      case "margin-bottom":
      case "margin-left":
      case "margin-unit":
        linked = document.querySelector(
          '[data-fi-action="margin-linked"]',
        ).checked;
        unit = document.querySelector('[data-fi-action="margin-unit"]').value;
        top = document.querySelector('[data-fi-action="margin-top"]').value;
        right = linked
          ? top
          : document.querySelector('[data-fi-action="margin-right"]').value;
        bottom = linked
          ? top
          : document.querySelector('[data-fi-action="margin-bottom"]').value;
        left = linked
          ? top
          : document.querySelector('[data-fi-action="margin-left"]').value;
        setStyle(
          component,
          "margin",
          fourSideValue(top, right, bottom, left, unit),
        );
        break;
      case "font-size":
        setStyle(component, "font-size", val + "px");
        break;
      case "font-weight":
        setStyle(component, "font-weight", val);
        break;
      case "text-align":
        setStyle(component, "text-align", val);
        break;
      case "text-color":
        setStyle(component, "color", val);
        break;
      case "line-height":
        setStyle(component, "line-height", val);
        break;
      case "background-color":
        setStyle(component, "background-color", val);
        var bgTrans = document.querySelector(
          '[data-fi-action="background-transparent"]',
        );
        if (bgTrans) bgTrans.checked = false;
        break;
      case "background-transparent":
        if (control.checked) {
          setStyle(component, "background-color", "transparent");
        } else {
          var bgColor = document.querySelector(
            '[data-fi-action="background-color"]',
          );
          setStyle(
            component,
            "background-color",
            bgColor ? bgColor.value : "#ffffff",
          );
        }
        break;
      case "border-style":
        if (val === "None") {
          setStyle(component, "border-style", "none");
        } else {
          setStyle(component, "border-style", val.toLowerCase());
        }
        break;
      case "border-width":
        setStyle(component, "border-width", val + "px");
        break;
      case "border-color":
        setStyle(component, "border-color", val);
        break;
      case "border-radius":
        setStyle(component, "border-radius", val + "px");
        break;
      case "box-shadow":
        setStyle(component, "box-shadow", SHADOWS[val] || "none");
        break;
      case "visible-desktop":
        toggleClass(component, "bld-hide-desktop", control.checked);
        break;
      case "visible-tablet":
        toggleClass(component, "bld-hide-tablet", control.checked);
        break;
      case "visible-mobile":
        toggleClass(component, "bld-hide-mobile", control.checked);
        break;
    }

    if (options && typeof options.onChange === "function") {
      options.onChange();
    }
  }

  function renderInspector(editor, container, options) {
    var context = selectedContext(editor);
    if (!context.component) {
      container.innerHTML =
        '<div class="fi-empty">Select a custom block to edit it.</div>';
      return;
    }

    var component = context.component;
    var isBaseNode = context.mode === "base-node";
    var capabilities = context.capabilities || {
      content: false,
      attributes: [],
      multiple: false,
    };
    var style = component.getStyle() || {};
    var attrs = component.getAttributes() || {};
    var tag = (component.get("tagName") || "div").toLowerCase();
    var content = component.get("content") || "";
    var hasChildren = component.components().length > 0;
    var binding = attrs["data-bld-bind"] || "";

    var html = "";

    // Selection badge
    if (isBaseNode) {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--base">' +
        "Theme element" +
        "</div>";
      if (context.multiple) {
        html +=
          '<div class="fi-note">This change applies to all matching elements on this page.</div>';
      }
    } else {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--custom">' +
        "Custom block" +
        "</div>";
    }

    // Group 1: Content (custom and base when capabilities allow)
    if (
      !isBaseNode ||
      capabilities.content ||
      capabilities.attributes.length > 0
    ) {
      var showContentTextarea =
        !hasChildren && !binding && ["a", "button", "img"].indexOf(tag) === -1;
      var showLinkUrl = tag === "a";
      var showButtonLabel = tag === "a" || tag === "button";
      var showImageFields = tag === "img";

      // For base nodes, only show controls that capabilities permit
      if (isBaseNode) {
        var attrWhitelist = capabilities.attributes || [];
        showLinkUrl = showLinkUrl && attrWhitelist.indexOf("href") !== -1;
        showButtonLabel = showButtonLabel && capabilities.content;
        showImageFields =
          showImageFields &&
          (attrWhitelist.indexOf("src") !== -1 ||
            attrWhitelist.indexOf("alt") !== -1);
        showContentTextarea = showContentTextarea && capabilities.content;
      }

      if (
        showContentTextarea ||
        showLinkUrl ||
        showButtonLabel ||
        showImageFields
      ) {
        html +=
          '<div class="fi-group"><h3 class="fi-group__title">Content</h3>';
        if (showContentTextarea) {
          var editableText =
            isBaseNode &&
            options &&
            typeof options.getBaseNodeContent === "function"
              ? options.getBaseNodeContent(component)
              : content;
          html +=
            '<div class="fi-row"><label class="fi-label">Text</label>' +
            '<textarea class="fi-control" data-fi-action="content">' +
            escapeHtml(editableText) +
            "</textarea></div>";
        }
        if (showLinkUrl) {
          html +=
            '<div class="fi-row"><label class="fi-label">Link URL</label>' +
            '<input type="text" class="fi-control" data-fi-action="href" value="' +
            escapeHtml(attrs.href || "") +
            '"></div>';
        }
        if (showButtonLabel) {
          var labelText =
            isBaseNode &&
            options &&
            typeof options.getBaseNodeContent === "function"
              ? options.getBaseNodeContent(component)
              : content;
          html +=
            '<div class="fi-row"><label class="fi-label">Label</label>' +
            '<input type="text" class="fi-control" data-fi-action="button-label" value="' +
            escapeHtml(labelText) +
            '"></div>';
        }
        if (showImageFields) {
          if (attrWhitelist.indexOf("src") !== -1) {
            html +=
              '<div class="fi-row"><label class="fi-label">Image URL</label>' +
              '<input type="text" class="fi-control" data-fi-action="image-src" value="' +
              escapeHtml(attrs.src || "") +
              '"></div>';
          }
          if (attrWhitelist.indexOf("alt") !== -1) {
            html +=
              '<div class="fi-row"><label class="fi-label">Alt Text</label>' +
              '<input type="text" class="fi-control" data-fi-action="image-alt" value="' +
              escapeHtml(attrs.alt || "") +
              '"></div>';
          }
        }
        html += "</div>";
      }
    }

    // Show explanation for locked base nodes
    if (isBaseNode && !capabilities.content && !context.multiple) {
      html +=
        '<div class="fi-note fi-note--info">' +
        '<i class="fa-solid fa-lock" style="margin-right:4px;font-size:11px;"></i>' +
        "This element's text is managed by the theme template. " +
        "Use the block library to add custom text blocks, or edit the template file directly." +
        "</div>";
    }

    if (context.multiple) {
      html +=
        '<div class="fi-note">This is a repeated data element. Design changes apply to every matching item; text and links are locked.</div>';
    }

    // Group 2: Size (hide for base nodes when properties are not allowed)
    if (
      !isBaseNode ||
      (context.definition &&
        Array.isArray(context.definition.allowed_properties))
    ) {
      var allowedProperties =
        context.definition &&
        Array.isArray(context.definition.allowed_properties)
          ? context.definition.allowed_properties
          : null;

      function allows(property) {
        return (
          !isBaseNode ||
          (allowedProperties && allowedProperties.indexOf(property) !== -1)
        );
      }

      var showSize =
        allows("width") ||
        allows("height") ||
        allows("max-width") ||
        allows("min-height");

      if (showSize) {
        var wParsed = parseLength(style.width, "", "px");
        var wMode = "custom";
        if (!style.width) wMode = "auto";
        else if (style.width === "100%") wMode = "full";

        var maxWParsed = parseLength(style["max-width"], "", "px");

        var hParsed = parseLength(style.height, "", "px");
        var hMode = style.height ? "custom" : "auto";

        html +=
          '<div class="fi-group"><h3 class="fi-group__title">Size</h3>' +
          '<div class="fi-row"><label class="fi-label">Width</label>' +
          '<select class="fi-control" data-fi-action="width-mode">' +
          '<option value="auto"' +
          (wMode === "auto" ? " selected" : "") +
          ">Auto</option>" +
          '<option value="full"' +
          (wMode === "full" ? " selected" : "") +
          ">Full width</option>" +
          '<option value="custom"' +
          (wMode === "custom" ? " selected" : "") +
          ">Custom</option>" +
          "</select></div>";

        if (wMode === "custom") {
          html +=
            '<div class="fi-row"><label class="fi-label">Custom Width</label>' +
            '<div style="display:flex;gap:4px">' +
            '<input type="number" class="fi-control" data-fi-action="width-value" value="' +
            (wParsed.number || 100) +
            '">' +
            '<select class="fi-control" style="width:70px" data-fi-action="width-unit">' +
            '<option value="px"' +
            (wParsed.unit === "px" ? " selected" : "") +
            ">px</option>" +
            '<option value="%"' +
            (wParsed.unit === "%" ? " selected" : "") +
            ">%</option>" +
            '<option value="rem"' +
            (wParsed.unit === "rem" ? " selected" : "") +
            ">rem</option>" +
            "</select></div></div>";
        }

        html +=
          '<div class="fi-row"><label class="fi-label">Max Width</label>' +
          '<div style="display:flex;gap:4px">' +
          '<input type="number" class="fi-control" data-fi-action="max-width-value" value="' +
          (maxWParsed.number || "") +
          '" placeholder="None">' +
          '<select class="fi-control" style="width:70px" data-fi-action="max-width-unit">' +
          '<option value="px"' +
          (maxWParsed.unit === "px" ? " selected" : "") +
          ">px</option>" +
          '<option value="%"' +
          (maxWParsed.unit === "%" ? " selected" : "") +
          ">%</option>" +
          '<option value="rem"' +
          (maxWParsed.unit === "rem" ? " selected" : "") +
          ">rem</option>" +
          "</select></div></div>";

        html +=
          '<div class="fi-row"><label class="fi-label">Height</label>' +
          '<select class="fi-control" data-fi-action="height-mode">' +
          '<option value="auto"' +
          (hMode === "auto" ? " selected" : "") +
          ">Auto</option>" +
          '<option value="custom"' +
          (hMode === "custom" ? " selected" : "") +
          ">Custom</option>" +
          "</select></div>";

        if (hMode === "custom") {
          html +=
            '<div class="fi-row"><label class="fi-label">Custom Height</label>' +
            '<div style="display:flex;gap:4px">' +
            '<input type="number" class="fi-control" data-fi-action="height-value" value="' +
            (hParsed.number || 100) +
            '">' +
            '<select class="fi-control" style="width:70px" data-fi-action="height-unit">' +
            '<option value="px"' +
            (hParsed.unit === "px" ? " selected" : "") +
            ">px</option>" +
            '<option value="%"' +
            (hParsed.unit === "%" ? " selected" : "") +
            ">%</option>" +
            '<option value="rem"' +
            (hParsed.unit === "rem" ? " selected" : "") +
            ">rem</option>" +
            "</select></div></div>";
        }
        html += "</div>";
      }
    }

    // Derive allowedProperties for conditional render of remaining groups
    var _allowedProperties =
      isBaseNode &&
      context.definition &&
      Array.isArray(context.definition.allowed_properties)
        ? context.definition.allowed_properties
        : null;

    function _allows(property) {
      return (
        !isBaseNode ||
        (_allowedProperties && _allowedProperties.indexOf(property) !== -1)
      );
    }

    var _showTypography =
      _allows("font-size") ||
      _allows("font-weight") ||
      _allows("text-align") ||
      _allows("color") ||
      _allows("line-height");
    var _showBackground = _allows("background-color");
    var _showBorder =
      _allows("border-style") ||
      _allows("border-width") ||
      _allows("border-color") ||
      _allows("border-radius") ||
      _allows("box-shadow");

    // Group 3: Spacing (Padding and Margin)
    var pSides = parseFourSides(style.padding);
    var mSides = parseFourSides(style.margin);
    var pLinked =
      pSides.top === pSides.right &&
      pSides.top === pSides.bottom &&
      pSides.top === pSides.left;
    var mLinked =
      mSides.top === mSides.right &&
      mSides.top === mSides.bottom &&
      mSides.top === mSides.left;

    html += '<div class="fi-group"><h3 class="fi-group__title">Spacing</h3>';

    // Padding
    html +=
      '<div class="fi-row" style="margin-bottom:4px"><label class="fi-label">Padding</label>' +
      '<label class="fi-label" style="display:flex;align-items:center;gap:4px;font-size:11px">' +
      '<input type="checkbox" data-fi-action="padding-linked"' +
      (pLinked ? " checked" : "") +
      "> Linked" +
      "</label></div>" +
      '<div class="fi-spacing-grid">' +
      '<div><span class="fi-help">Top</span><input type="number" class="fi-control" data-fi-action="padding-top" value="' +
      pSides.top +
      '"></div>' +
      '<div><span class="fi-help">Right</span><input type="number" class="fi-control" data-fi-action="padding-right" value="' +
      pSides.right +
      '"></div>' +
      '<div><span class="fi-help">Bottom</span><input type="number" class="fi-control" data-fi-action="padding-bottom" value="' +
      pSides.bottom +
      '"></div>' +
      '<div><span class="fi-help">Left</span><input type="number" class="fi-control" data-fi-action="padding-left" value="' +
      pSides.left +
      '"></div>' +
      "</div>" +
      '<div class="fi-row" style="margin-top:8px"><label class="fi-label">Padding Unit</label>' +
      '<select class="fi-control" data-fi-action="padding-unit">' +
      '<option value="px"' +
      (pSides.unit === "px" ? " selected" : "") +
      ">px</option>" +
      '<option value="rem"' +
      (pSides.unit === "rem" ? " selected" : "") +
      ">rem</option>" +
      "</select></div>";

    // Margin
    html +=
      '<div class="fi-row" style="margin-top:12px;margin-bottom:4px"><label class="fi-label">Margin</label>' +
      '<label class="fi-label" style="display:flex;align-items:center;gap:4px;font-size:11px">' +
      '<input type="checkbox" data-fi-action="margin-linked"' +
      (mLinked ? " checked" : "") +
      "> Linked" +
      "</label></div>" +
      '<div class="fi-spacing-grid">' +
      '<div><span class="fi-help">Top</span><input type="number" class="fi-control" data-fi-action="margin-top" value="' +
      mSides.top +
      '"></div>' +
      '<div><span class="fi-help">Right</span><input type="number" class="fi-control" data-fi-action="margin-right" value="' +
      mSides.right +
      '"></div>' +
      '<div><span class="fi-help">Bottom</span><input type="number" class="fi-control" data-fi-action="margin-bottom" value="' +
      mSides.bottom +
      '"></div>' +
      '<div><span class="fi-help">Left</span><input type="number" class="fi-control" data-fi-action="margin-left" value="' +
      mSides.left +
      '"></div>' +
      "</div>" +
      '<div class="fi-row" style="margin-top:8px"><label class="fi-label">Margin Unit</label>' +
      '<select class="fi-control" data-fi-action="margin-unit">' +
      '<option value="px"' +
      (mSides.unit === "px" ? " selected" : "") +
      ">px</option>" +
      '<option value="rem"' +
      (mSides.unit === "rem" ? " selected" : "") +
      ">rem</option>" +
      "</select></div>";

    html += "</div>";

    // Group 4: Text
    if (_showTypography) {
      var fSize = parseLength(style["font-size"], 16, "px").number;
      var fWeight = style["font-weight"] || "400";
      var tAlign = style["text-align"] || "left";
      var tColor = style.color || "#e2e8f0";
      var lHeight = parseFloat(style["line-height"]) || 1.4;

      html +=
        '<div class="fi-group"><h3 class="fi-group__title">Text</h3>' +
        '<div class="fi-row"><label class="fi-label">Font Size (px)</label>' +
        '<div style="display:flex;align-items:center;gap:8px">' +
        '<input type="range" min="10" max="72" step="1" class="fi-control" style="padding:0" data-fi-action="font-size" value="' +
        fSize +
        '">' +
        '<span style="font-size:12px;width:30px;text-align:right">' +
        fSize +
        "</span></div></div>" +
        '<div class="fi-row"><label class="fi-label">Font Weight</label>' +
        '<select class="fi-control" data-fi-action="font-weight">' +
        '<option value="400"' +
        (fWeight == "400" ? " selected" : "") +
        ">Regular 400</option>" +
        '<option value="500"' +
        (fWeight == "500" ? " selected" : "") +
        ">Medium 500</option>" +
        '<option value="600"' +
        (fWeight == "600" ? " selected" : "") +
        ">Semibold 600</option>" +
        '<option value="700"' +
        (fWeight == "700" ? " selected" : "") +
        ">Bold 700</option>" +
        "</select></div>" +
        '<div class="fi-row"><label class="fi-label">Alignment</label>' +
        '<div class="fi-segmented">' +
        '<button type="button" data-fi-action="text-align" value="left" class="' +
        (tAlign === "left" ? "is-active" : "") +
        '">Left</button>' +
        '<button type="button" data-fi-action="text-align" value="center" class="' +
        (tAlign === "center" ? "is-active" : "") +
        '">Center</button>' +
        '<button type="button" data-fi-action="text-align" value="right" class="' +
        (tAlign === "right" ? "is-active" : "") +
        '">Right</button>' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label">Color</label>' +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="text-color" value="' +
        escapeHtml(tColor) +
        '" placeholder="#e2e8f0">' +
        '<input type="color" data-fi-action="text-color" value="' +
        (tColor.match(/^#[0-9a-fA-F]{6}$/) ? tColor : "#e2e8f0") +
        '">' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label">Line Height</label>' +
        '<div style="display:flex;align-items:center;gap:8px">' +
        '<input type="range" min="1.0" max="2.0" step="0.1" class="fi-control" style="padding:0" data-fi-action="line-height" value="' +
        lHeight +
        '">' +
        '<span style="font-size:12px;width:30px;text-align:right">' +
        lHeight.toFixed(1) +
        "</span></div></div>";

      html += "</div>";
    }

    // Group 5: Background
    if (_showBackground) {
      var bgColor = style["background-color"] || "transparent";
      var isTrans = bgColor === "transparent";

      html +=
        '<div class="fi-group"><h3 class="fi-group__title">Background</h3>' +
        '<div class="fi-row"><label class="fi-label">Color</label>' +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="background-color" value="' +
        escapeHtml(isTrans ? "" : bgColor) +
        '" placeholder="transparent">' +
        '<input type="color" data-fi-action="background-color" value="' +
        (bgColor.match(/^#[0-9a-fA-F]{6}$/) ? bgColor : "#ffffff") +
        '">' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="background-transparent"' +
        (isTrans ? " checked" : "") +
        "> Transparent" +
        "</label></div>";

      html += "</div>";
    }

    // Group 6: Border and Corners
    if (_showBorder) {
      var bStyle = style["border-style"] || "none";
      bStyle = bStyle.charAt(0).toUpperCase() + bStyle.slice(1);
      if (bStyle === "None") bStyle = "None";

      var bWidth = parseLength(style["border-width"], 0, "px").number;
      var bColor = style["border-color"] || "#334155";
      var bRadius = parseLength(style["border-radius"], 0, "px").number;

      html +=
        '<div class="fi-group"><h3 class="fi-group__title">Border and Corners</h3>' +
        '<div class="fi-row"><label class="fi-label">Border Style</label>' +
        '<select class="fi-control" data-fi-action="border-style">' +
        '<option value="None"' +
        (bStyle === "None" ? " selected" : "") +
        ">None</option>" +
        '<option value="Solid"' +
        (bStyle === "Solid" ? " selected" : "") +
        ">Solid</option>" +
        '<option value="Dashed"' +
        (bStyle === "Dashed" ? " selected" : "") +
        ">Dashed</option>" +
        "</select></div>" +
        '<div class="fi-row"><label class="fi-label">Border Width</label>' +
        '<div style="display:flex;align-items:center;gap:8px">' +
        '<input type="range" min="0" max="10" step="1" class="fi-control" style="padding:0" data-fi-action="border-width" value="' +
        bWidth +
        '">' +
        '<span style="font-size:12px;width:30px;text-align:right">' +
        bWidth +
        "px</span></div></div>" +
        '<div class="fi-row"><label class="fi-label">Border Color</label>' +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="border-color" value="' +
        escapeHtml(bColor) +
        '" placeholder="#334155">' +
        '<input type="color" data-fi-action="border-color" value="' +
        (bColor.match(/^#[0-9a-fA-F]{6}$/) ? bColor : "#334155") +
        '">' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label">Corner Radius</label>' +
        '<div style="display:flex;align-items:center;gap:8px">' +
        '<input type="range" min="0" max="100" step="1" class="fi-control" style="padding:0" data-fi-action="border-radius" value="' +
        bRadius +
        '">' +
        '<span style="font-size:12px;width:40px;text-align:right">' +
        bRadius +
        "px</span></div></div>";

      html += "</div>";
    }

    // Group 7: Shadow
    if (_showBorder) {
      var currentShadow = "none";
      var styleShadow = style["box-shadow"] || "none";
      Object.keys(SHADOWS).forEach(function (k) {
        if (SHADOWS[k] === styleShadow) {
          currentShadow = k;
        }
      });

      html +=
        '<div class="fi-group"><h3 class="fi-group__title">Shadow</h3>' +
        '<div class="fi-row"><label class="fi-label">Box Shadow</label>' +
        '<select class="fi-control" data-fi-action="box-shadow">' +
        '<option value="none"' +
        (currentShadow === "none" ? " selected" : "") +
        ">None</option>" +
        '<option value="soft"' +
        (currentShadow === "soft" ? " selected" : "") +
        ">Soft</option>" +
        '<option value="medium"' +
        (currentShadow === "medium" ? " selected" : "") +
        ">Medium</option>" +
        '<option value="strong"' +
        (currentShadow === "strong" ? " selected" : "") +
        ">Strong</option>" +
        "</select></div></div>";
    }

    // Group 8: Visibility (custom only)
    if (!isBaseNode) {
      var classes = component.getClasses() || [];
      var hideDesktop = classes.indexOf("bld-hide-desktop") !== -1;
      var hideTablet = classes.indexOf("bld-hide-tablet") !== -1;
      var hideMobile = classes.indexOf("bld-hide-mobile") !== -1;

      html +=
        '<div class="fi-group"><h3 class="fi-group__title">Visibility</h3>' +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="visible-desktop"' +
        (!hideDesktop ? " checked" : "") +
        "> Show on Desktop" +
        "</label></div>" +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="visible-tablet"' +
        (!hideTablet ? " checked" : "") +
        "> Show on Tablet" +
        "</label></div>" +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="visible-mobile"' +
        (!hideMobile ? " checked" : "") +
        "> Show on Mobile" +
        "</label></div></div>";
    }

    // Reset button
    html +=
      '<div class="fi-group">' +
      '<button type="button" class="fi-reset-button" data-fi-action="reset-design">' +
      (isBaseNode ? "Reset this design" : "Reset design") +
      "</button></div>";

    container.innerHTML = html;

    // Hook up color input helper links
    container.querySelectorAll(".fi-color-row").forEach(function (row) {
      var textInp = row.querySelector('input[type="text"]');
      var colorInp = row.querySelector('input[type="color"]');
      if (textInp && colorInp) {
        textInp.addEventListener("input", function () {
          var val = textInp.value;
          if (val.match(/^#[0-9a-fA-F]{6}$/)) {
            colorInp.value = val;
            var changeEvent = new Event("change", { bubbles: true });
            colorInp.dispatchEvent(changeEvent);
          }
        });
        colorInp.addEventListener("input", function () {
          textInp.value = colorInp.value;
        });
      }
    });
  }

  window.initFriendlyInspector = function (editor, options) {
    options = options || {};
    var container = options.container;
    if (!container) return;

    var textCommitTimers = new WeakMap();
    var lastCommittedValues = new WeakMap();
    var composingControls = new WeakSet();
    var TEXT_COMMIT_DELAY_MS = 120;

    function isDeferredTextControl(control) {
      var action = control && control.getAttribute("data-fi-action");
      return action === "content" || action === "button-label";
    }

    function commitTextControl(control) {
      if (!control) return;
      var pending = textCommitTimers.get(control);
      if (pending) {
        clearTimeout(pending);
        textCommitTimers.delete(control);
      }

      var value = String(control.value || "");
      if (lastCommittedValues.get(control) === value) return;
      lastCommittedValues.set(control, value);
      applyControl(editor, control, options);
    }

    function scheduleTextCommit(control) {
      var pending = textCommitTimers.get(control);
      if (pending) clearTimeout(pending);
      textCommitTimers.set(
        control,
        setTimeout(function () {
          if (!composingControls.has(control)) {
            commitTextControl(control);
          }
        }, TEXT_COMMIT_DELAY_MS),
      );
    }

    var render = function () {
      if (container.contains(document.activeElement)) return;
      // Do not re-render inspector while user is editing text in GrapesJS RTE to prevent lag
      if (editor.RichTextEditor && typeof editor.RichTextEditor.isActive === "function" && editor.RichTextEditor.isActive()) {
        return;
      }
      renderInspector(editor, container, options);
    };

    // Re-render once when GrapesJS RTE is disabled
    editor.on("rte:disable", function () {
      renderInspector(editor, container, options);
    });

    container.addEventListener("compositionstart", function (event) {
      var control = event.target.closest("[data-fi-action]");
      if (control && isDeferredTextControl(control)) {
        composingControls.add(control);
      }
    });

    container.addEventListener("compositionend", function (event) {
      var control = event.target.closest("[data-fi-action]");
      if (control && isDeferredTextControl(control)) {
        composingControls.delete(control);
        commitTextControl(control);
      }
    });

    container.addEventListener("input", function (event) {
      var control = event.target.closest("[data-fi-action]");
      if (!control) return;

      if (isDeferredTextControl(control)) {
        if (!composingControls.has(control)) {
          scheduleTextCommit(control);
        }
        return;
      }

      applyControl(editor, control, options);
    });

    container.addEventListener("change", function (event) {
      var control = event.target.closest("[data-fi-action]");
      if (!control) return;

      if (isDeferredTextControl(control)) {
        commitTextControl(control);
      } else {
        applyControl(editor, control, options);
      }
      renderInspector(editor, container, options);
    });

    container.addEventListener("click", function (event) {
      var control = event.target.closest("button[data-fi-action]");
      if (control) {
        applyControl(editor, control, options);
        renderInspector(editor, container, options);
      }
    });

    editor.on("component:selected component:deselected", function () {
      renderInspector(editor, container, options);
    });
    editor.on("component:update style:update", render);
    renderInspector(editor, container, options);
  };
})();
