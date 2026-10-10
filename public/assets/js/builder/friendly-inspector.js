(function () {
  "use strict";

  var I18N = window.BuilderI18n || {
    t: function (key, fallback) {
      return fallback !== undefined ? fallback : key;
    },
  };

  var SHADOWS = {
    none: "none",
    soft: "0 4px 12px rgba(0,0,0,.12)",
    medium: "0 8px 24px rgba(0,0,0,.18)",
    strong: "0 16px 40px rgba(0,0,0,.28)",
  };

  // Water-drop icon shown on the selected element in the canvas.
  var DRIP_ICON_SVG =
    '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">' +
    '<path fill="currentColor" d="M12 2.4C12 2.4 5.2 10.6 5.2 15.2a6.8 6.8 0 0 0 13.6 0C18.8 10.6 12 2.4 12 2.4Z"/>' +
    "</svg>";

  // Collapsible style groups: open state survives re-renders and is
  // reset every time the floating editor is opened.
  var OPEN_GROUPS = {};

  // Edit panel tabs: Content (what visitors read) / Design (how it looks)
  // / Show hide (on which devices it appears). Max three, per the redesign.
  var ACTIVE_TAB = "content";

  function groupIsOpen(key) {
    return OPEN_GROUPS[key] === true;
  }

  function hexLuminance(hex) {
    var value = String(hex || "")
      .replace("#", "")
      .toLowerCase();
    if (value.length !== 6 || !/^[0-9a-f]{6}$/.test(value)) return null;
    var components = [0, 2, 4].map(function (offset) {
      var channel = parseInt(value.slice(offset, offset + 2), 16) / 255;
      return channel <= 0.03928
        ? channel / 12.92
        : Math.pow((channel + 0.055) / 1.055, 2.4);
    });
    return (
      0.2126 * components[0] +
      0.7152 * components[1] +
      0.0722 * components[2]
    );
  }

  function contrastRatio(foreground, background) {
    var l1 = hexLuminance(foreground);
    var l2 = hexLuminance(background);
    if (l1 === null || l2 === null) return null;
    var hi = Math.max(l1, l2);
    var lo = Math.min(l1, l2);
    return (hi + 0.05) / (lo + 0.05);
  }

  // Walk up the tree for the nearest solid background colour so the
  // readability hint reflects what the visitor will actually see.
  function effectiveBackground(component) {
    var cursor = component;
    while (cursor) {
      var style =
        cursor.getStyle && typeof cursor.getStyle === "function"
          ? cursor.getStyle() || {}
          : {};
      var bg = style["background-color"];
      if (bg && /^#[0-9a-fA-F]{6}$/.test(bg)) return bg;
      cursor = cursor.parent && cursor.parent();
    }
    return "#020204";
  }

  function contrastHint(textColor, background) {
    var ratio = contrastRatio(textColor, background);
    if (ratio === null) return null;
    if (ratio >= 4.5) {
      return {
        good: true,
        message: "Easy to read on this background. ✓",
      };
    }
    if (ratio >= 3) {
      return {
        good: false,
        message:
          "This text may be hard to read on this background. A lighter or darker shade would help.",
      };
    }
    return {
      good: false,
      message:
        "This text will be hard to read on this background. Pick a much lighter or darker colour.",
    };
  }

  function pagePickerOptions() {
    var select = document.getElementById("tbPageSelect");
    var options = [];
    if (!select) return options;
    Array.prototype.forEach.call(select.options, function (option) {
      options.push({
        slug: option.value,
        label: String(option.textContent || option.value).replace(/\s*\*\s*$/, ""),
      });
    });
    return options;
  }

  function pageHref(slug) {
    var base = String(document.baseURI || "/").replace(/\/+$/, "");
    if (!slug || slug === "dashboard") return base + "/";
    return base + "/" + slug;
  }

  // Safe numeric bounds for live-typed fields (mirrors the slider ranges).
  var VALUE_LIMITS = {
    "font-size": [8, 200],
    "line-height": [0.5, 4],
    "border-width": [0, 60],
    "border-radius": [0, 500],
    "padding-top": [0, 160],
    "padding-right": [0, 160],
    "padding-bottom": [0, 160],
    "padding-left": [0, 160],
    "margin-top": [-60, 160],
    "margin-right": [-60, 160],
    "margin-bottom": [-60, 160],
    "margin-left": [-60, 160],
    "section-overlay-opacity": [0, 100],
    "section-pad-top": [0, 200],
    "section-pad-bottom": [0, 200],
  };

  function clampNumericValue(action, value) {
    var limits = VALUE_LIMITS[action];
    if (!limits || value === "" || value === undefined) return value;
    var numeric = Number(value);
    if (isNaN(numeric)) return value;
    return String(Math.min(limits[1], Math.max(limits[0], numeric)));
  }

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

    // A page switch can leave a detached component as "selected"; treat it
    // as no selection so stale UI state can never be rendered again.
    var selectedView = selected.view;
    if (
      selectedView &&
      selectedView.el &&
      selectedView.el.isConnected === false
    ) {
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
      return {
        mode: "section",
        component: selected,
        label: attrs["data-bld-label"] || "Page section",
        multiple: false,
      };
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
      label: selected.getName ? selected.getName() : "Custom element",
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

  // Recently used colours, remembered across the whole builder so a colour
  // typed once can be reused with a single click on any element.
  var RECENT_COLORS_KEY = "royalpanel.builder.recent-colors.v1";

  function readRecentColors() {
    try {
      var raw = window.localStorage.getItem(RECENT_COLORS_KEY);
      var list = raw ? JSON.parse(raw) : [];
      if (!Array.isArray(list)) return [];
      return list
        .filter(function (value) {
          return /^#[0-9a-fA-F]{6}$/.test(String(value));
        })
        .slice(0, 8);
    } catch (error) {
      return [];
    }
  }

  function recentSwatchesInner(targetAction, currentValue) {
    var swatches = "";
    readRecentColors().forEach(function (value) {
      var isActive =
        String(currentValue || "").toLowerCase() === value.toLowerCase();
      swatches +=
        '<button type="button" class="fi-swatch fi-swatch--recent' +
        (isActive ? " is-active" : "") +
        '" data-fi-action="swatch-color" data-swatch-target="' +
        targetAction +
        '" data-swatch-value="' +
        value +
        '" title="Recently used: ' +
        value +
        '" aria-label="Use recent colour ' +
        value +
        '" style="background:' +
        value +
        ';"></button>';
    });
    return '<span class="fi-swatch-row__label">Recent</span>' + swatches;
  }

  function recentColorRow(targetAction, currentValue) {
    var hasRecent = readRecentColors().length > 0;
    return (
      '<div class="fi-swatch-row fi-swatch-row--recent" data-fi-recent-colors data-fi-recent-target="' +
      targetAction +
      '" data-fi-recent-current="' +
      currentValue +
      '" role="group" aria-label="Recently used colours"' +
      (hasRecent ? "" : " hidden") +
      ">" +
      recentSwatchesInner(targetAction, currentValue) +
      "</div>"
    );
  }

  function rememberRecentColor(value) {
    value = String(value || "");
    if (!/^#[0-9a-fA-F]{6}$/.test(value)) return;
    try {
      var list = readRecentColors().filter(function (item) {
        return item.toLowerCase() !== value.toLowerCase();
      });
      list.unshift(value);
      window.localStorage.setItem(
        RECENT_COLORS_KEY,
        JSON.stringify(list.slice(0, 8)),
      );
    } catch (error) {
      // Storage is optional; the swatches just will not persist.
    }
    // Refresh every visible recent row so the colour appears immediately,
    // even on the first use when the row was still hidden.
    document
      .querySelectorAll("[data-fi-recent-colors]")
      .forEach(function (host) {
        var target =
          host.getAttribute("data-fi-recent-target") || "text-color";
        var current = host.getAttribute("data-fi-recent-current") || "";
        host.innerHTML = recentSwatchesInner(target, current);
        host.hidden = readRecentColors().length === 0;
      });
  }

  function applyControl(editor, control, options) {
    var context = selectedContext(editor);
    if (!context.component) return;

    // Unregistered theme elements render a locked panel, never controls;
    // bail out defensively so nothing can be written that cannot be saved.
    if (context.mode === "base-unregistered") return;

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
    var val = clampNumericValue(action, control.value);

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
        var hrefKind =
          control.getAttribute && control.getAttribute("data-link-kind");
        if (hrefKind === "phone" && val && !/^tel:/i.test(val)) {
          val = "tel:" + val.replace(/\s+/g, "");
        } else if (hrefKind === "email" && val && !/^mailto:/i.test(val)) {
          val = "mailto:" + val;
        }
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
        } else if (val === "narrow") {
          setStyle(component, "width", "100%");
          setStyle(component, "max-width", "720px");
          setStyle(component, "margin-left", "auto");
          setStyle(component, "margin-right", "auto");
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
          var wValEl = document.querySelector('[data-fi-action="width-value"]');
          var wUnitEl = document.querySelector('[data-fi-action="width-unit"]');
          num = wValEl ? wValEl.value : "100";
          unit = wUnitEl ? wUnitEl.value : "px";
          setStyle(component, "width", num + unit);
        }
        break;
      case "max-width-value":
      case "max-width-unit":
        var mwValEl = document.querySelector(
          '[data-fi-action="max-width-value"]',
        );
        var mwUnitEl = document.querySelector(
          '[data-fi-action="max-width-unit"]',
        );
        num = mwValEl ? mwValEl.value : "";
        unit = mwUnitEl ? mwUnitEl.value : "px";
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
          var hValEl = document.querySelector('[data-fi-action="height-value"]');
          var hUnitEl = document.querySelector('[data-fi-action="height-unit"]');
          num = hValEl ? hValEl.value : "100";
          unit = hUnitEl ? hUnitEl.value : "px";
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
        if (linked && /^padding-(top|right|bottom|left)$/.test(action)) {
          top = val;
        }
        right = linked
          ? top
          : document.querySelector('[data-fi-action="padding-right"]').value;
        bottom = linked
          ? top
          : document.querySelector('[data-fi-action="padding-bottom"]').value;
        left = linked
          ? top
          : document.querySelector('[data-fi-action="padding-left"]').value;
        top = clampNumericValue("padding-top", top);
        right = clampNumericValue("padding-right", right);
        bottom = clampNumericValue("padding-bottom", bottom);
        left = clampNumericValue("padding-left", left);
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
        if (linked && /^margin-(top|right|bottom|left)$/.test(action)) {
          top = val;
        }
        right = linked
          ? top
          : document.querySelector('[data-fi-action="margin-right"]').value;
        bottom = linked
          ? top
          : document.querySelector('[data-fi-action="margin-bottom"]').value;
        left = linked
          ? top
          : document.querySelector('[data-fi-action="margin-left"]').value;
        top = clampNumericValue("margin-top", top);
        right = clampNumericValue("margin-right", right);
        bottom = clampNumericValue("margin-bottom", bottom);
        left = clampNumericValue("margin-left", left);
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
        rememberRecentColor(val);
        break;
      case "line-height":
        setStyle(component, "line-height", val);
        break;
      case "background-color":
        setStyle(component, "background-color", val);
        rememberRecentColor(val);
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
      case "preset-text-size":
        var tsVal = control.getAttribute("data-preset-val");
        var tsPx =
          tsVal === "small"
            ? "14px"
            : tsVal === "large"
              ? "20px"
              : tsVal === "xl"
                ? "26px"
                : "16px";
        setStyle(component, "font-size", tsPx);
        break;
      case "quick-stack":
        var quickDisplay = String(
          (component.getStyle() || {}).display || "",
        ).toLowerCase();
        if (!quickDisplay && component.getEl) {
          try {
            var quickEl = component.getEl();
            var quickWin = quickEl && quickEl.ownerDocument
              ? quickEl.ownerDocument.defaultView
              : null;
            if (quickWin) {
              quickDisplay = String(
                quickWin.getComputedStyle(quickEl).display || "",
              ).toLowerCase();
            }
          } catch (error) {
            // Fall back to the flex branch below.
          }
        }
        if (quickDisplay.indexOf("grid") === 0) {
          setStyle(component, "grid-template-columns", "1fr");
        } else {
          setStyle(component, "flex-direction", "column");
        }
        setStyle(component, "align-items", "stretch");
        break;
      case "quick-text-larger":
        var quickSizeRaw = (component.getStyle() || {})["font-size"];
        if (!quickSizeRaw && component.getEl) {
          try {
            var quickEl2 = component.getEl();
            var quickWin2 = quickEl2 && quickEl2.ownerDocument
              ? quickEl2.ownerDocument.defaultView
              : null;
            if (quickWin2) {
              quickSizeRaw = quickWin2.getComputedStyle(quickEl2).fontSize;
            }
          } catch (error) {
            // Fall back to the 16px default below.
          }
        }
        var quickSize = parseLength(quickSizeRaw, "", "px");
        var quickBase = Number(quickSize.number) || 16;
        var quickNext = Math.min(72, Math.round(quickBase * 1.15));
        setStyle(component, "font-size", quickNext + "px");
        break;
      case "reset-group":
        var resetProps = String(control.getAttribute("data-reset-props") || "")
          .split(",")
          .map(function (prop) {
            return prop.trim();
          })
          .filter(Boolean);
        if (!resetProps.length) break;
        var resetNode = function (target) {
          var initialStyles = {};
          if (context.mode === "base-node") {
            initialStyles =
              (target.get("bldBaseInitialState") || {}).styles || {};
          }
          var next = Object.assign({}, target.getStyle() || {});
          resetProps.forEach(function (prop) {
            var initialValue = initialStyles[prop];
            if (
              initialValue !== undefined &&
              initialValue !== null &&
              initialValue !== ""
            ) {
              next[prop] = initialValue;
            } else {
              delete next[prop];
            }
          });
          target.setStyle(next);
        };
        if (
          context.mode === "base-node" &&
          options &&
          typeof options.updateBaseNodeGroup === "function"
        ) {
          options.updateBaseNodeGroup(component, resetNode);
        } else {
          resetNode(component);
        }
        break;
      case "swatch-color":
        var swatchTarget =
          control.getAttribute("data-swatch-target") || "text-color";
        var swatchValue = control.getAttribute("data-swatch-value") || "";
        if (!/^#[0-9a-fA-F]{6}$/.test(swatchValue)) break;
        rememberRecentColor(swatchValue);
        if (swatchTarget === "background-color") {
          setStyle(component, "background-color", swatchValue);
          var swatchTrans = document.querySelector(
            '[data-fi-action="background-transparent"]',
          );
          if (swatchTrans) swatchTrans.checked = false;
        } else {
          setStyle(component, "color", swatchValue);
        }
        break;
      case "preset-spacing":
        var spVal = control.getAttribute("data-preset-val");
        var padPx = spVal === "compact" ? "12px" : spVal === "spacious" ? "48px" : "24px";
        setStyle(component, "padding", padPx);
        break;
      case "preset-corners":
        var crVal = control.getAttribute("data-preset-val");
        var radPx = crVal === "square" ? "0px" : crVal === "round" ? "20px" : "8px";
        setStyle(component, "border-radius", radPx);
        break;
      case "preset-depth":
        var dpVal = control.getAttribute("data-preset-val");
        var shVal = dpVal === "flat" ? "none" : dpVal === "raised" ? SHADOWS.medium : SHADOWS.soft;
        setStyle(component, "box-shadow", shVal);
        break;
      case "visible-desktop":
        if (control.checked) {
          component.removeClass("bld-hide-desktop");
        } else {
          component.addClass("bld-hide-desktop");
        }
        break;
      case "visible-tablet":
        if (control.checked) {
          component.removeClass("bld-hide-tablet");
        } else {
          component.addClass("bld-hide-tablet");
        }
        break;
      case "visible-mobile":
        if (control.checked) {
          component.removeClass("bld-hide-mobile");
        } else {
          component.addClass("bld-hide-mobile");
        }
        break;
      case "section-bg-type":
        commitSectionPatch(editor, component, options, {
          bgType: val === "image" ? "image" : "color",
        });
        break;
      case "section-bg-color":
        commitSectionPatch(editor, component, options, { bgColor: val });
        break;
      case "section-bg-image":
        commitSectionPatch(editor, component, options, { bgImage: val });
        break;
      case "section-bg-size":
        commitSectionPatch(editor, component, options, { bgSize: val });
        break;
      case "section-bg-repeat":
        commitSectionPatch(editor, component, options, {
          bgRepeat: control.checked,
        });
        break;
      case "section-overlay-color":
        commitSectionPatch(editor, component, options, {
          overlayColor: val,
        });
        break;
      case "section-overlay-opacity":
        commitSectionPatch(editor, component, options, {
          overlayOpacity: val,
        });
        break;
      case "section-parallax":
        commitSectionPatch(editor, component, options, {
          parallax: control.checked,
        });
        break;
      case "section-fullwidth":
        commitSectionPatch(editor, component, options, {
          fullWidth: control.checked,
        });
        break;
      case "section-fullscreen":
        commitSectionPatch(editor, component, options, {
          fullScreen: control.checked,
        });
        break;
      case "section-pad-top":
        commitSectionPatch(editor, component, options, { padTop: val });
        break;
      case "section-pad-bottom":
        commitSectionPatch(editor, component, options, { padBottom: val });
        break;
      case "section-reset":
        component.set("bldSectionStyles", {});
        if (
          options &&
          options.sectionStyles &&
          typeof options.sectionStyles.apply === "function"
        ) {
          options.sectionStyles.apply(component);
        }
        break;
    }

    if (options && typeof options.onChange === "function") {
      options.onChange();
    }
  }

  function wireColorRowHelpers(container) {
    // Hook up color input helper links (text <-> native color picker).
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

  // Persist one section style patch onto the component model and apply it
  // to the canvas immediately. Sanitization is shared with the save path.
  function commitSectionPatch(editor, component, options, patch) {
    var utils = options && options.sectionStyles;
    var current = component.get("bldSectionStyles") || {};
    var merged = Object.assign({}, current, patch);
    var sanitized =
      utils && typeof utils.sanitize === "function"
        ? utils.sanitize(merged)
        : merged;
    component.set("bldSectionStyles", sanitized);
    if (utils && typeof utils.apply === "function") {
      utils.apply(component);
    }
    if (options && typeof options.onChange === "function") {
      options.onChange();
    }
  }

  // Dedicated inspector for page sections: Background + Layout controls.
  function renderSectionInspector(editor, container, context, options) {
    var component = context.component;
    var utils = options && options.sectionStyles;
    var rawStyles = component.get("bldSectionStyles") || {};
    var styles =
      utils && typeof utils.merge === "function"
        ? utils.merge(rawStyles)
        : Object.assign({}, rawStyles);
    styles = Object.assign(
      {
        bgType: "color",
        bgColor: "",
        bgImage: "",
        bgSize: "cover",
        bgRepeat: false,
        bgFocusX: 50,
        bgFocusY: 50,
        overlayColor: "#000000",
        overlayOpacity: 0,
        parallax: false,
        fullWidth: false,
        fullScreen: false,
        padTop: 0,
        padBottom: 0,
      },
      styles,
    );

    function groupHead(key, label, icon) {
      return (
        '<button type="button" class="fi-group__toggle" data-fi-group-toggle="' +
        key +
        '" aria-expanded="' +
        (groupIsOpen(key) ? "true" : "false") +
        '">' +
        '<i class="fa-solid ' +
        icon +
        '" aria-hidden="true"></i>' +
        "<span>" +
        label +
        "</span>" +
        '<svg class="fi-group__chevron" viewBox="0 0 24 24" width="10" height="10" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8.59 16.59 13.17 12 8.59 7.41 10 6l6 6-6 6-1.41-1.41Z"/></svg>' +
        "</button>"
      );
    }

    function groupOpenClass(key) {
      return "fi-group" + (groupIsOpen(key) ? " is-open" : "");
    }

    function selectRow(label, action, current, entries) {
      var opts = entries
        .map(function (entry) {
          return (
            '<option value="' +
            entry[0] +
            '"' +
            (entry[0] === current ? " selected" : "") +
            ">" +
            entry[1] +
            "</option>"
          );
        })
        .join("");
      return (
        '<div class="fi-row"><label class="fi-label">' +
        label +
        "</label>" +
        '<select class="fi-control" data-fi-action="' +
        action +
        '">' +
        opts +
        "</select></div>"
      );
    }

    function colorRow(label, action, value, fallback) {
      var current = /^#[0-9a-fA-F]{6}$/.test(value || "") ? value : fallback;
      return (
        '<div class="fi-row"><label class="fi-label">' +
        label +
        "</label>" +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="' +
        action +
        '" value="' +
        escapeHtml(value || "") +
        '" placeholder="' +
        fallback +
        '">' +
        '<input type="color" data-fi-action="' +
        action +
        '" value="' +
        current +
        '">' +
        "</div></div>"
      );
    }

    function sliderRow(label, action, min, max, value) {
      var clamped = Math.min(max, Math.max(min, Number(value) || 0));
      return (
        '<div class="fi-slider-row">' +
        '<span class="fi-help">' +
        label +
        "</span>" +
        '<input type="range" class="fi-control fi-range" min="' +
        min +
        '" max="' +
        max +
        '" step="1" data-fi-action="' +
        action +
        '" value="' +
        clamped +
        '">' +
        '<input type="number" class="fi-control fi-number" min="' +
        min +
        '" max="' +
        max +
        '" step="1" data-fi-action="' +
        action +
        '" value="' +
        clamped +
        '">' +
        "</div>"
      );
    }

    function switchRow(label, action, checked) {
      return (
        '<label class="fi-switch-row"><span class="fi-help">' +
        label +
        "</span>" +
        '<input type="checkbox" class="fi-switch" data-fi-action="' +
        action +
        '"' +
        (checked ? " checked" : "") +
        "></label>"
      );
    }

    var html = "";
    html +=
      '<div class="fi-selection-badge fi-selection-badge--section">' +
      escapeHtml(context.label || "Page section") +
      "</div>";

    // ── Background group ─────────────────────────────────────
    html +=
      '<div class="' +
      groupOpenClass("sec-background") +
      '" data-fi-group="sec-background"><h3 class="fi-group__title">' +
      groupHead("sec-background", "Background", "fa-fill-drip") +
      '</h3><div class="fi-group__body">' +
      selectRow("Background", "section-bg-type", styles.bgType, [
        ["color", "Background color"],
        ["image", "Background image"],
      ]) +
      colorRow("Color", "section-bg-color", styles.bgColor, "#0b1220");

    if (styles.bgType === "image") {
      html +=
        '<div class="fi-row"><label class="fi-label">Image URL</label>' +
        '<input type="text" class="fi-control" data-fi-action="section-bg-image" value="' +
        escapeHtml(styles.bgImage) +
        '" placeholder="https://..."></div>';

      if (styles.bgImage) {
        html +=
          '<div class="fi-row fi-row--stack"><label class="fi-label">Image focus</label>' +
          '<div class="fi-focus-pad" data-fi-focus-pad style="background-image:url(&quot;' +
          escapeHtml(styles.bgImage) +
          '&quot;)"><span class="fi-focus-pad__dot" style="left:' +
          styles.bgFocusX +
          "%;top:" +
          styles.bgFocusY +
          '%"></span></div>' +
          '<div class="fi-help">Click or drag on the preview to choose which area of the image is shown.</div></div>';
      }

      html +=
        selectRow("Image size", "section-bg-size", styles.bgSize, [
          ["cover", "Fill (cover)"],
          ["contain", "Fit (contain)"],
          ["auto", "Original size"],
        ]) +
        switchRow("Tile image", "section-bg-repeat", styles.bgRepeat) +
        switchRow("Parallax effect", "section-parallax", styles.parallax) +
        '<div class="fi-help">Parallax is ignored by iOS and most mobile browsers.</div>' +
        colorRow(
          "Overlay color",
          "section-overlay-color",
          styles.overlayColor,
          "#000000",
        ) +
        sliderRow(
          "Overlay",
          "section-overlay-opacity",
          0,
          100,
          styles.overlayOpacity,
        );
    }
    html += "</div></div>";

    // ── Layout group ─────────────────────────────────────────
    html +=
      '<div class="' +
      groupOpenClass("sec-layout") +
      '" data-fi-group="sec-layout"><h3 class="fi-group__title">' +
      groupHead("sec-layout", "Layout", "fa-table-columns") +
      '</h3><div class="fi-group__body">' +
      switchRow("Stretch content to full width", "section-fullwidth", styles.fullWidth) +
      switchRow("Stretch section to full screen", "section-fullscreen", styles.fullScreen) +
      sliderRow("Pad top", "section-pad-top", 0, 200, styles.padTop) +
      sliderRow("Pad bottom", "section-pad-bottom", 0, 200, styles.padBottom) +
      "</div></div>";

    html +=
      '<div class="fi-group">' +
      '<button type="button" class="fi-reset-button" data-fi-action="section-reset">' +
      "Reset section styles" +
      "</button></div>";

    var scrollHost = container.closest
      ? container.closest(".bld-style-modal__body")
      : null;
    var prevScrollTop = scrollHost ? scrollHost.scrollTop : 0;
    container.innerHTML = html;
    if (scrollHost) scrollHost.scrollTop = prevScrollTop;

    wireColorRowHelpers(container);

    // Focus pad: click or drag to set the background focal point.
    container
      .querySelectorAll("[data-fi-focus-pad]")
      .forEach(function (pad) {
        var dot = pad.querySelector(".fi-focus-pad__dot");
        function setFocus(ev) {
          var rect = pad.getBoundingClientRect();
          // Ignore clicks while the group is collapsed (zero-size pad).
          if (!rect.width || !rect.height) return;
          var x = Math.round(
            Math.max(0, Math.min(100, ((ev.clientX - rect.left) / rect.width) * 100)),
          );
          var y = Math.round(
            Math.max(0, Math.min(100, ((ev.clientY - rect.top) / rect.height) * 100)),
          );
          if (dot) {
            dot.style.left = x + "%";
            dot.style.top = y + "%";
          }
          commitSectionPatch(editor, component, options, {
            bgFocusX: x,
            bgFocusY: y,
          });
        }
        pad.addEventListener("pointerdown", function (ev) {
          ev.preventDefault();
          setFocus(ev);
          var move = function (mv) {
            setFocus(mv);
          };
          var up = function () {
            document.removeEventListener("pointermove", move);
          };
          document.addEventListener("pointermove", move);
          document.addEventListener("pointerup", up, { once: true });
        });
      });
  }

  function findSectionAncestor(component) {
    var cursor = component && component.parent ? component.parent() : null;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (attrs["data-bld-type"] === "section") {
        return cursor;
      }
      cursor = cursor.parent && cursor.parent();
    }
    return null;
  }

  function findRegisteredBaseAncestor(component) {
    var cursor = component && component.parent ? component.parent() : null;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (attrs["data-bld-origin"] === "base" && attrs["data-bld-node"]) {
        return cursor;
      }
      cursor = cursor.parent && cursor.parent();
    }
    return null;
  }

  function renderInspector(editor, container, options) {
    var context = selectedContext(editor);
    if (!context.component) {
      container.innerHTML =
        '<div class="fi-empty">Select a custom block to edit it.</div>';
      return;
    }

    if (context.mode === "section") {
      renderSectionInspector(editor, container, context, options);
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

    function groupHead(key, label, icon) {
      return (
        '<button type="button" class="fi-group__toggle" data-fi-group-toggle="' +
        key +
        '" aria-expanded="' +
        (groupIsOpen(key) ? "true" : "false") +
        '">' +
        '<i class="fa-solid ' +
        icon +
        '" aria-hidden="true"></i>' +
        "<span>" +
        label +
        "</span>" +
        '<svg class="fi-group__chevron" viewBox="0 0 24 24" width="10" height="10" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8.59 16.59 13.17 12 8.59 7.41 10 6l6 6-6 6-1.41-1.41Z"/></svg>' +
        "</button>"
      );
    }

    // Tab-aware group classes: every group belongs to Content / Design /
    // Show hide, so the style modal shows at most three tabs (redesign §6.2).
    var TAB = ACTIVE_TAB;
    var contentTabExists = true;
    var GROUP_TABS = {
      content: "content",
      size: "design",
      spacing: "design",
      text: "design",
      background: "design",
      border: "design",
      shadow: "design",
      visibility: "showhide",
    };

    function tabButton(name, label) {
      return (
        '<button type="button" class="fi-tab' +
        (name === TAB ? " is-active" : "") +
        '" data-fi-tab-btn="' +
        name +
        '" role="tab" aria-selected="' +
        (name === TAB ? "true" : "false") +
        '">' +
        label +
        "</button>"
      );
    }

    function groupOpenClass(key) {
      var groupTab = GROUP_TABS[key] || "design";
      var hidden = groupTab !== TAB;
      return (
        "fi-group" +
        (groupIsOpen(key) ? " is-open" : "") +
        (hidden ? " is-tab-hidden" : "")
      );
    }

    function groupResetButton(label, props) {
      return (
        '<button type="button" class="fi-group-reset" data-fi-action="reset-group" data-reset-props="' +
        props +
        '">Reset ' +
        label +
        "</button>"
      );
    }

    // Quick swatches from the Brand & colours palette, shown above colour
    // inputs so beginners can reuse brand colours without typing hex codes.
    function brandSwatchRow(targetAction, currentValue) {
      var brandKeys = [
        "--smm-primary",
        "--smm-accent",
        "--smm-text",
        "--smm-surface",
        "--smm-bg",
        "--smm-border",
      ];
      var swatches = "";
      brandKeys.forEach(function (key) {
        var input = document.querySelector('[data-color-var="' + key + '"]');
        var value = input ? String(input.value || "") : "";
        if (!/^#[0-9a-fA-F]{6}$/.test(value)) return;
        var isActive =
          String(currentValue || "").toLowerCase() === value.toLowerCase();
        swatches +=
          '<button type="button" class="fi-swatch' +
          (isActive ? " is-active" : "") +
          '" data-fi-action="swatch-color" data-swatch-target="' +
          targetAction +
          '" data-swatch-value="' +
          value +
          '" title="' +
          value +
          '" aria-label="Use ' +
          value +
          '" style="background:' +
          value +
          ';"></button>';
      });
      if (!swatches) return "";
      return (
        '<div class="fi-swatch-row" role="group" aria-label="Brand colours">' +
        swatches +
        "</div>"
      );
    }

    function sideSlider(prefix, side, value) {
      var min = prefix === "margin" ? -60 : 0;
      var max = 160;
      var clamped = Math.min(max, Math.max(min, Number(value) || 0));
      var action = prefix + "-" + side.toLowerCase();
      return (
        '<div class="fi-slider-row fi-pro-only">' +
        '<span class="fi-help">' +
        side +
        "</span>" +
        '<input type="range" class="fi-control fi-range" min="' +
        min +
        '" max="' +
        max +
        '" step="1" data-fi-action="' +
        action +
        '" value="' +
        clamped +
        '">' +
        '<input type="number" class="fi-control fi-number" min="' +
        min +
        '" max="' +
        max +
        '" step="1" data-fi-action="' +
        action +
        '" value="' +
        clamped +
        '">' +
        "</div>"
      );
    }

    function unitSelect(prefix, unit) {
      return (
        '<div class="fi-row fi-row--unit fi-pro-only"><label class="fi-label">Units</label>' +
        '<select class="fi-control" data-fi-action="' +
        prefix +
        '-unit">' +
        '<option value="px"' +
        (unit === "px" ? " selected" : "") +
        ">px</option>" +
        '<option value="rem"' +
        (unit === "rem" ? " selected" : "") +
        ">rem</option>" +
        "</select></div>"
      );
    }

    // Selection badge
    if (isBaseNode) {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--base">' +
        '<i class="fa-solid fa-lock" aria-hidden="true"></i> Theme element' +
        "</div>";
      if (context.multiple) {
        html +=
          '<div class="fi-note">This change applies to all matching elements on this page.</div>';
      }
    } else if (context.mode === "base-unregistered") {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--base">' +
        '<i class="fa-solid fa-lock" aria-hidden="true"></i> Theme element' +
        "</div>";
    } else {
      html +=
        '<div class="fi-selection-badge fi-selection-badge--custom">' +
        "Custom element" +
        "</div>";
    }

    // Shortcut: this element lives inside a section, offer its editor so the
    // background/layout controls are always reachable from inner elements.
    var sectionAncestor = findSectionAncestor(component);
    if (sectionAncestor) {
      var sectionLabel =
        sectionAncestor.getAttributes()["data-bld-label"] || "Page section";
      html +=
        '<button type="button" class="fi-section-link" data-fi-action="open-section-styles">' +
        '<i class="fa-solid fa-image" aria-hidden="true"></i>' +
        "<span>Edit section background</span>" +
        '<i class="fa-solid fa-chevron-right fi-section-link__arrow" aria-hidden="true"></i>' +
        "</button>" +
        '<div class="fi-note">Part of section: ' +
        escapeHtml(sectionLabel) +
        "</div>";
    }

    // Unregistered theme elements cannot be stored (the server only accepts
    // registered base nodes), so show a clear explanation plus a shortcut to
    // the nearest editable part instead of controls that would silently
    // block saving later.
    if (context.mode === "base-unregistered") {
      var registeredAncestor = findRegisteredBaseAncestor(component);
      html +=
        '<div class="fi-note fi-note--info">' +
        '<i class="fa-solid fa-lock" style="margin-right:4px;font-size:11px;"></i>' +
        "This part comes from your theme and cannot be changed from here. " +
        "You can still add your own text, pictures or sections around it with the Add panel." +
        "</div>";
      if (registeredAncestor) {
        var registeredLabel =
          registeredAncestor.getAttributes()["data-bld-node-label"] ||
          "the editable part above";
        html +=
          '<button type="button" class="fi-section-link" data-fi-action="open-registered-ancestor">' +
          '<i class="fa-solid fa-pen" aria-hidden="true"></i>' +
          "<span>Edit: " +
          escapeHtml(registeredLabel) +
          "</span>" +
          '<i class="fa-solid fa-chevron-right fi-section-link__arrow" aria-hidden="true"></i>' +
          "</button>";
      }
      var lockedScrollHost = container.closest
        ? container.closest(".bld-style-modal__body")
        : null;
      var lockedPrevScroll = lockedScrollHost ? lockedScrollHost.scrollTop : 0;
      container.innerHTML = html;
      if (lockedScrollHost) lockedScrollHost.scrollTop = lockedPrevScroll;
      return;
    }

    // Quick fixes: one-tap answers to the most common beginner problems.
    var quickFixHtml = "";
    var quickDisplayStyle = String(style.display || "").toLowerCase();
    if (!quickDisplayStyle && component.getEl) {
      try {
        var quickProbe = component.getEl();
        var quickProbeWin =
          quickProbe && quickProbe.ownerDocument
            ? quickProbe.ownerDocument.defaultView
            : null;
        if (quickProbeWin) {
          quickDisplayStyle = String(
            quickProbeWin.getComputedStyle(quickProbe).display || "",
          ).toLowerCase();
        }
      } catch (error) {
        // Detection stays empty; the button simply will not show.
      }
    }
    if (
      !isBaseNode &&
      (quickDisplayStyle.indexOf("flex") === 0 ||
        quickDisplayStyle.indexOf("grid") === 0)
    ) {
      quickFixHtml +=
        '<button type="button" class="fi-quickfix" data-fi-action="quick-stack">' +
        '<i class="fa-solid fa-bars-staggered" aria-hidden="true"></i>' +
        "<span>Stack the columns on top of each other</span></button>";
    }
    var quickTextTags = [
      "img",
      "picture",
      "svg",
      "i",
      "video",
      "iframe",
      "input",
      "select",
      "textarea",
      "hr",
    ];
    var quickAllowedProperties =
      context.definition &&
      Array.isArray(context.definition.allowed_properties)
        ? context.definition.allowed_properties
        : null;
    if (
      !hasChildren &&
      quickTextTags.indexOf(tag) === -1 &&
      (!isBaseNode ||
        (quickAllowedProperties &&
          quickAllowedProperties.indexOf("font-size") !== -1))
    ) {
      quickFixHtml +=
        '<button type="button" class="fi-quickfix" data-fi-action="quick-text-larger">' +
        '<i class="fa-solid fa-text-height" aria-hidden="true"></i>' +
        "<span>Make the text larger</span></button>";
    }
    if (quickFixHtml) {
      html +=
        '<div class="fi-quickfix-row"><span class="fi-quickfix-row__label">Quick fixes</span>' +
        quickFixHtml +
        "</div>";
    }

    // Group 1: Content (custom and base when capabilities allow)
    var showContentTextarea =
      !hasChildren && !binding && ["a", "button", "img"].indexOf(tag) === -1;
    var showLinkUrl = tag === "a";
    var showButtonLabel = tag === "a" || tag === "button";
    var showImageFields = tag === "img";

    // attrWhitelist must exist for BOTH modes: base nodes use their
    // capability whitelist, custom blocks allow every content control.
    var attrWhitelist = capabilities.attributes || [];

    // For base nodes, only show controls that capabilities permit
    if (isBaseNode) {
      showLinkUrl = showLinkUrl && attrWhitelist.indexOf("href") !== -1;
      showButtonLabel = showButtonLabel && capabilities.content;
      showImageFields =
        showImageFields &&
        (attrWhitelist.indexOf("src") !== -1 ||
          attrWhitelist.indexOf("alt") !== -1);
      showContentTextarea = showContentTextarea && capabilities.content;
    }

    contentTabExists = Boolean(
      showContentTextarea || showLinkUrl || showButtonLabel || showImageFields,
    );
    if (TAB === "content" && !contentTabExists) TAB = "design";
    if (TAB === "showhide" && isBaseNode) TAB = "design";

    // Tab strip - at most three plain-language sections, per the redesign.
    var tabButtons = "";
    if (contentTabExists) tabButtons += tabButton("content", "Content");
    tabButtons += tabButton("design", "Design");
    if (!isBaseNode) tabButtons += tabButton("showhide", "Show hide");
    var tabCount = (tabButtons.match(/data-fi-tab-btn/g) || []).length;
    if (tabCount > 1) {
      html += '<div class="fi-tabs" role="tablist">' + tabButtons + "</div>";
    }

    if (contentTabExists) {
      html +=
        '<div class="' +
        groupOpenClass("content") +
        '" data-fi-group="content"><h3 class="fi-group__title">' +
        groupHead("content", "Content", "fa-pen") +
        '</h3><div class="fi-group__body">';
        if (showContentTextarea) {
          var editableText =
            isBaseNode &&
            options &&
            typeof options.getBaseNodeContent === "function"
              ? options.getBaseNodeContent(component)
              : content;
          html +=
            '<div class="fi-row">' +
            '<div class="fi-row-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">' +
            '<label class="fi-label" style="margin:0;">Text</label>' +
            '<button type="button" class="fi-ai-btn" data-fi-ai-target="content" title="Pick a ready-made headline idea">' +
            '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Headline ideas' +
            '</button>' +
            '</div>' +
            '<textarea class="fi-control" data-fi-action="content">' +
            escapeHtml(editableText) +
            "</textarea></div>";
        }
        if (showLinkUrl) {
          if (isBaseNode) {
            html +=
              '<div class="fi-row"><label class="fi-label">Link URL</label>' +
              '<input type="text" class="fi-control" data-fi-action="href" value="' +
              escapeHtml(attrs.href || "") +
              '"></div>';
          } else {
            var hrefValue = String(attrs.href || "");
            var linkKind = "page";
            if (/^tel:/i.test(hrefValue)) linkKind = "phone";
            else if (/^mailto:/i.test(hrefValue)) linkKind = "email";
            else if (/^https?:\/\//i.test(hrefValue)) linkKind = "website";
            var hrefDisplay = hrefValue;
            if (linkKind === "phone")
              hrefDisplay = hrefValue.replace(/^tel:/i, "");
            if (linkKind === "email")
              hrefDisplay = hrefValue.replace(/^mailto:/i, "");
            var hrefPlaceholders = {
              website: "https://example.com",
              phone: "+1 555 123 4567",
              email: "name@example.com",
            };
            var pageOptionsHtml = "";
            pagePickerOptions().forEach(function (entry) {
              var isCurrent =
                linkKind === "page" &&
                hrefValue !== "" &&
                pageHref(entry.slug) === hrefValue;
              pageOptionsHtml +=
                '<option value="' +
                escapeHtml(entry.slug) +
                '"' +
                (isCurrent || (!hrefValue && entry.slug === "dashboard")
                  ? " selected"
                  : "") +
                ">" +
                escapeHtml(entry.label) +
                "</option>";
            });
            html +=
              '<div class="fi-row fi-row--stack"><label class="fi-label">Where should this link go?</label>' +
              '<div class="fi-link-kind" role="group" aria-label="Link type">' +
              '<button type="button" data-fi-action="link-kind" data-kind="page" class="' +
              (linkKind === "page" ? "is-active" : "") +
              '">My page</button>' +
              '<button type="button" data-fi-action="link-kind" data-kind="website" class="' +
              (linkKind === "website" ? "is-active" : "") +
              '">Website</button>' +
              '<button type="button" data-fi-action="link-kind" data-kind="phone" class="' +
              (linkKind === "phone" ? "is-active" : "") +
              '">Phone</button>' +
              '<button type="button" data-fi-action="link-kind" data-kind="email" class="' +
              (linkKind === "email" ? "is-active" : "") +
              '">Email</button>' +
              "</div>" +
              '<select class="fi-control" data-fi-action="link-page"' +
              (linkKind === "page" ? "" : " hidden") +
              ">" +
              pageOptionsHtml +
              "</select>" +
              '<input type="text" class="fi-control" data-fi-action="href" data-link-kind="' +
              linkKind +
              '" value="' +
              escapeHtml(hrefDisplay) +
              '" placeholder="' +
              escapeHtml(hrefPlaceholders[linkKind] || "") +
              '"' +
              (linkKind === "page" ? ' style="display:none"' : "") +
              ">" +
              '<span class="fi-inline-msg" data-fi-link-msg hidden></span>' +
              '<div class="fi-help">Page links follow the page even if its web address changes. Phone links open the dial pad, email links open the mail app.</div>' +
              "</div>";
          }
        }
        if (showButtonLabel) {
          var labelText =
            isBaseNode &&
            options &&
            typeof options.getBaseNodeContent === "function"
              ? options.getBaseNodeContent(component)
              : content;
          html +=
            '<div class="fi-row">' +
            '<div class="fi-row-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">' +
            '<label class="fi-label" style="margin:0;">Label</label>' +
            '<button type="button" class="fi-ai-btn" data-fi-ai-target="button-label" title="Pick a ready-made button text idea">' +
            '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Button text ideas' +
            '</button>' +
            '</div>' +
            '<input type="text" class="fi-control" data-fi-action="button-label" value="' +
            escapeHtml(labelText) +
            '"></div>';
        }
        if (showImageFields) {
          if (!isBaseNode || attrWhitelist.indexOf("src") !== -1) {
            html +=
              '<div class="fi-row"><label class="fi-label">Picture link (URL)</label>' +
              '<input type="text" class="fi-control" data-fi-action="image-src" value="' +
              escapeHtml(attrs.src || "") +
              '" placeholder="https://...">' +
              '<div class="fi-help">Paste the web address of the picture, or keep the current one.</div>' +
              '<div class="fi-upload-row">' +
              '<label class="fi-upload-btn" role="button" tabindex="0">' +
              '<i class="fa-solid fa-upload" aria-hidden="true"></i> Upload picture' +
              '<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-fi-upload hidden>' +
              "</label>" +
              '<button type="button" class="fi-upload-btn" data-fi-action="open-uploads">My uploads</button>' +
              "</div>" +
              '<span class="fi-inline-msg" data-fi-upload-msg hidden></span>' +
              '<div class="fi-uploads-grid" data-fi-uploads hidden></div></div>';
          }
          if (!isBaseNode || attrWhitelist.indexOf("alt") !== -1) {
            html +=
              '<div class="fi-row"><label class="fi-label">Picture description</label>' +
              '<input type="text" class="fi-control" data-fi-action="image-alt" value="' +
              escapeHtml(attrs.alt || "") +
              '" placeholder="e.g. Person holding a smartphone">' +
              '<div class="fi-help">Describe this picture for visitors who can&#39;t see it. Search engines use it too.</div>' +
              '<span class="fi-inline-msg" data-fi-alt-msg hidden></span></div>';
          }
        }
      html += "</div></div>";
    }

    // Show explanation for locked base nodes
    if (isBaseNode && !capabilities.content && !context.multiple) {
      html +=
        '<div class="fi-note fi-note--info">' +
        '<i class="fa-solid fa-lock" style="margin-right:4px;font-size:11px;"></i>' +
        "This part is built into your theme, so its text comes from your panel data. " +
        "You can still change its colours and spacing, or hide it on some devices." +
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
        else if (
          style.width === "100%" &&
          parseLength(style["max-width"], "", "px").number
        )
          wMode = "narrow";
        else if (style.width === "100%") wMode = "full";

        var maxWParsed = parseLength(style["max-width"], "", "px");

        var hParsed = parseLength(style.height, "", "px");
        var hMode = style.height ? "custom" : "auto";

        html +=
          '<div class="' +
          groupOpenClass("size") +
          '" data-fi-group="size"><h3 class="fi-group__title">' +
          groupHead("size", "Size", "fa-maximize") +
          '</h3><div class="fi-group__body">' +
          '<div class="fi-row"><label class="fi-label">Width</label>' +
          '<select class="fi-control" data-fi-action="width-mode">' +
          '<option value="auto"' +
          (wMode === "auto" ? " selected" : "") +
          ">Auto</option>" +
          '<option value="full"' +
          (wMode === "full" ? " selected" : "") +
          ">Full width</option>" +
          '<option value="narrow"' +
          (wMode === "narrow" ? " selected" : "") +
          ">Narrow</option>" +
          '<option value="custom"' +
          (wMode === "custom" ? " selected" : "") +
          ">Custom</option>" +
          "</select></div>";

        if (wMode === "custom") {
          html +=
            '<div class="fi-row fi-pro-only"><label class="fi-label">Custom Width</label>' +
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
            '<div class="fi-row fi-pro-only"><label class="fi-label">Custom Height</label>' +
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
        html += "</div></div>";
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

    html +=
      '<div class="' +
      groupOpenClass("spacing") +
      '" data-fi-group="spacing"><h3 class="fi-group__title">' +
      groupHead("spacing", "Spacing", "fa-arrows-up-down-left-right") +
      '</h3><div class="fi-group__body">' +
      '<div class="fi-preset-group" style="margin-bottom:12px;">' +
      '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Quick Presets</label>' +
      '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-spacing" data-preset-val="compact" style="flex:1;font-size:11px;padding:4px 8px;">Compact</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-spacing" data-preset-val="comfortable" style="flex:1;font-size:11px;padding:4px 8px;">Comfortable</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-spacing" data-preset-val="spacious" style="flex:1;font-size:11px;padding:4px 8px;">Spacious</button>' +
      '</div></div>';

    // Padding
    html +=
      '<div class="fi-sub"><div class="fi-sub__head">' +
      '<span class="fi-sub__title">Padding</span>' +
      '<label class="fi-switch"><input type="checkbox" data-fi-action="padding-linked"' +
      (pLinked ? " checked" : "") +
      "> Link sides</label></div>" +
      sideSlider("padding", "Top", pSides.top) +
      sideSlider("padding", "Right", pSides.right) +
      sideSlider("padding", "Bottom", pSides.bottom) +
      sideSlider("padding", "Left", pSides.left) +
      unitSelect("padding", pSides.unit) +
      "</div>";

    // Margin
    html +=
      '<div class="fi-sub"><div class="fi-sub__head">' +
      '<span class="fi-sub__title">Margin</span>' +
      '<label class="fi-switch"><input type="checkbox" data-fi-action="margin-linked"' +
      (mLinked ? " checked" : "") +
      "> Link sides</label></div>" +
      sideSlider("margin", "Top", mSides.top) +
      sideSlider("margin", "Right", mSides.right) +
      sideSlider("margin", "Bottom", mSides.bottom) +
      sideSlider("margin", "Left", mSides.left) +
      unitSelect("margin", mSides.unit) +
      "</div>" +
      groupResetButton("spacing", "padding,margin") +
      "</div></div>";

    // Group 4: Text
    if (_showTypography) {
      var fSize = parseLength(style["font-size"], 16, "px").number;
      var fWeight = style["font-weight"] || "400";
      var tAlign = style["text-align"] || "left";
      var tColor = style.color || "#e2e8f0";
      var lHeight = parseFloat(style["line-height"]) || 1.4;
      var contrast = contrastHint(
        /^#[0-9a-fA-F]{6}$/.test(tColor) ? tColor : "#e2e8f0",
        effectiveBackground(component),
      );
      var textSizeVal =
        fSize <= 15
          ? "small"
          : fSize >= 24
            ? "xl"
            : fSize >= 19
              ? "large"
              : "normal";

      html +=
        '<div class="' +
        groupOpenClass("text") +
        '" data-fi-group="text"><h3 class="fi-group__title">' +
        groupHead("text", "Text", "fa-font") +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-preset-group">' +
        '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Text size</label>' +
        '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
        '<button type="button" class="fi-preset-pill tb-btn' +
        (textSizeVal === "small" ? " is-active" : "") +
        '" data-fi-action="preset-text-size" data-preset-val="small" style="flex:1;font-size:11px;padding:4px 8px;">Small</button>' +
        '<button type="button" class="fi-preset-pill tb-btn' +
        (textSizeVal === "normal" ? " is-active" : "") +
        '" data-fi-action="preset-text-size" data-preset-val="normal" style="flex:1;font-size:11px;padding:4px 8px;">Normal</button>' +
        '<button type="button" class="fi-preset-pill tb-btn' +
        (textSizeVal === "large" ? " is-active" : "") +
        '" data-fi-action="preset-text-size" data-preset-val="large" style="flex:1;font-size:11px;padding:4px 8px;">Large</button>' +
        '<button type="button" class="fi-preset-pill tb-btn' +
        (textSizeVal === "xl" ? " is-active" : "") +
        '" data-fi-action="preset-text-size" data-preset-val="xl" style="flex:1;font-size:11px;padding:4px 8px;">Extra large</button>' +
        '</div></div>' +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Font Size (px)</label>' +
        '<div class="fi-slider-row fi-slider-row--no-label">' +
        '<input type="range" min="10" max="72" step="1" class="fi-control fi-range" data-fi-action="font-size" value="' +
        fSize +
        '">' +
        '<input type="number" min="8" max="200" step="1" class="fi-control fi-number" data-fi-action="font-size" value="' +
        fSize +
        '">' +
        "</div></div>" +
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
        "</div>" +
        brandSwatchRow("text-color", tColor) +
        recentColorRow("text-color", tColor) +
        (contrast
          ? '<span class="fi-contrast-warning' +
            (contrast.good ? " is-good" : "") +
            '" data-fi-contrast>' +
            escapeHtml(contrast.message) +
            "</span>"
          : "") +
        "</div>" +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Line Height</label>' +
        '<div class="fi-slider-row fi-slider-row--no-label">' +
        '<input type="range" min="1.0" max="2.0" step="0.1" class="fi-control fi-range" data-fi-action="line-height" value="' +
        lHeight +
        '">' +
        '<input type="number" min="0.5" max="4" step="0.1" class="fi-control fi-number" data-fi-action="line-height" value="' +
        lHeight +
        '">' +
        "</div></div>";

      html +=
        groupResetButton("text", "font-size,font-weight,text-align,color,line-height") +
        "</div></div>";
    }

    // Group 5: Background
    if (_showBackground) {
      var bgColor = style["background-color"] || "transparent";
      var isTrans = bgColor === "transparent";

      html +=
        '<div class="' +
        groupOpenClass("background") +
        '" data-fi-group="background"><h3 class="fi-group__title">' +
        groupHead("background", "Background", "fa-fill-drip") +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-row"><label class="fi-label">Color</label>' +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="background-color" value="' +
        escapeHtml(isTrans ? "" : bgColor) +
        '" placeholder="transparent">' +
        '<input type="color" data-fi-action="background-color" value="' +
        (bgColor.match(/^#[0-9a-fA-F]{6}$/) ? bgColor : "#ffffff") +
        '">' +
        "</div>" +
        brandSwatchRow("background-color", isTrans ? "" : bgColor) +
        recentColorRow("background-color", isTrans ? "" : bgColor) +
        "</div>" +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="background-transparent"' +
        (isTrans ? " checked" : "") +
        "> Transparent" +
        "</label></div>";

      html +=
        groupResetButton("background", "background-color") + "</div></div>";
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
        '<div class="' +
        groupOpenClass("border") +
        '" data-fi-group="border"><h3 class="fi-group__title">' +
        groupHead("border", "Border and Corners", "fa-border-all") +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-preset-group" style="margin-bottom:12px;">' +
        '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Corner Presets</label>' +
        '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-corners" data-preset-val="square" style="flex:1;font-size:11px;padding:4px 8px;">Square</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-corners" data-preset-val="soft" style="flex:1;font-size:11px;padding:4px 8px;">Soft</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-corners" data-preset-val="round" style="flex:1;font-size:11px;padding:4px 8px;">Round</button>' +
        '</div></div>' +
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
        '<div class="fi-row fi-pro-only"><label class="fi-label">Border Width</label>' +
        '<div class="fi-slider-row fi-slider-row--no-label">' +
        '<input type="range" min="0" max="10" step="1" class="fi-control fi-range" data-fi-action="border-width" value="' +
        bWidth +
        '">' +
        '<input type="number" min="0" max="60" step="1" class="fi-control fi-number" data-fi-action="border-width" value="' +
        bWidth +
        '">' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label">Border Color</label>' +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="border-color" value="' +
        escapeHtml(bColor) +
        '" placeholder="#334155">' +
        '<input type="color" data-fi-action="border-color" value="' +
        (bColor.match(/^#[0-9a-fA-F]{6}$/) ? bColor : "#334155") +
        '">' +
        "</div></div>" +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Corner Radius</label>' +
        '<div class="fi-slider-row fi-slider-row--no-label">' +
        '<input type="range" min="0" max="100" step="1" class="fi-control fi-range" data-fi-action="border-radius" value="' +
        bRadius +
        '">' +
        '<input type="number" min="0" max="500" step="1" class="fi-control fi-number" data-fi-action="border-radius" value="' +
        bRadius +
        '">' +
        "</div></div>";

      html +=
        groupResetButton(
          "corners",
          "border-style,border-width,border-color,border-radius",
        ) + "</div></div>";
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
        '<div class="' +
        groupOpenClass("shadow") +
        '" data-fi-group="shadow"><h3 class="fi-group__title">' +
        groupHead("shadow", "Shadow", "fa-clone") +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-preset-group" style="margin-bottom:12px;">' +
        '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Depth Presets</label>' +
        '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-depth" data-preset-val="flat" style="flex:1;font-size:11px;padding:4px 8px;">Flat</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-depth" data-preset-val="soft" style="flex:1;font-size:11px;padding:4px 8px;">Soft</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-depth" data-preset-val="raised" style="flex:1;font-size:11px;padding:4px 8px;">Raised</button>' +
        '</div></div>' +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Box Shadow</label>' +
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
        "</select></div>" +
        groupResetButton("shadow", "box-shadow") +
        "</div></div>";
    }

    // Group 8: Visibility (custom only)
    if (!isBaseNode) {
      var classes = component.getClasses() || [];
      var hideDesktop = classes.indexOf("bld-hide-desktop") !== -1;
      var hideTablet = classes.indexOf("bld-hide-tablet") !== -1;
      var hideMobile = classes.indexOf("bld-hide-mobile") !== -1;

      html +=
        '<div class="' +
        groupOpenClass("visibility") +
        '" data-fi-group="visibility"><h3 class="fi-group__title">' +
        groupHead("visibility", "Show on", "fa-eye") +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="visible-desktop"' +
        (!hideDesktop ? " checked" : "") +
        "> Show on desktop" +
        "</label></div>" +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="visible-tablet"' +
        (!hideTablet ? " checked" : "") +
        "> Show on tablet" +
        "</label></div>" +
        '<div class="fi-row"><label class="fi-label"></label>' +
        '<label class="fi-label" style="display:flex;align-items:center;gap:4px">' +
        '<input type="checkbox" data-fi-action="visible-mobile"' +
        (!hideMobile ? " checked" : "") +
        "> Show on phone" +
        "</label></div>" +
        '<div class="fi-help">Items switched off keep a dashed ghost outline while you edit that device, so you can bring them back easily.</div>' +
        "</div></div>";
    }

    // Reset button
    html +=
      '<div class="fi-group">' +
      '<button type="button" class="fi-reset-button" data-fi-action="reset-design">' +
      (isBaseNode ? "Reset this design" : "Reset design") +
      "</button></div>";

    var scrollHost = container.closest
      ? container.closest(".bld-style-modal__body")
      : null;
    var prevScrollTop = scrollHost ? scrollHost.scrollTop : 0;

    container.innerHTML = html;

    if (scrollHost) scrollHost.scrollTop = prevScrollTop;

    // Hook up color input helper links
    wireColorRowHelpers(container);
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
      return (
        action === "content" ||
        action === "button-label" ||
        action === "image-src" ||
        action === "image-alt" ||
        action === "link-url" ||
        action === "link-label" ||
        action === "href"
      );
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

    function syncPairedControl(control) {
      var action = control.getAttribute("data-fi-action");
      if (!action) return;
      var row = control.closest(".fi-slider-row");
      if (!row) return;
      row.querySelectorAll('[data-fi-action="' + action + '"]').forEach(
        function (peer) {
          if (peer !== control) {
            peer.value = control.value;
          }
        },
      );
    }

    function syncLinkedSideSliders(control) {
      var action = control.getAttribute("data-fi-action") || "";
      var match = action.match(/^(padding|margin)-(top|right|bottom|left)$/);
      if (!match) return;
      var linkedEl = document.querySelector(
        '[data-fi-action="' + match[1] + '-linked"]',
      );
      if (!linkedEl || !linkedEl.checked) return;
      ["top", "right", "bottom", "left"].forEach(function (side) {
        var el = document.querySelector(
          '[data-fi-action="' + match[1] + "-" + side + '"]',
        );
        if (el && el !== control) {
          el.value = control.value;
          syncPairedControl(el);
        }
      });
    }

    function validateHelperMessage(control) {
      var action = control.getAttribute("data-fi-action");
      var row = control.closest(".fi-row");
      if (!row) return;

      if (action === "href") {
        var msg = row.querySelector("[data-fi-link-msg]");
        if (!msg) return;
        var kind = control.getAttribute("data-link-kind") || "website";
        var value = String(control.value || "").trim();
        if (!value || kind === "page") {
          msg.hidden = true;
          return;
        }
        var good = false;
        var hint = "";
        if (kind === "website") {
          good = /^https?:\/\//i.test(value);
          hint = good
            ? "Link looks good. ✓"
            : "Start with https:// so the link works everywhere.";
        } else if (kind === "phone") {
          good = /^\+?[\d\s()-]{6,}$/.test(value);
          hint = good
            ? "Phone link looks good. ✓"
            : "Use a phone number like +1 555 123 4567.";
        } else if (kind === "email") {
          good = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
          hint = good
            ? "Email link looks good. ✓"
            : "Use an address like name@example.com.";
        } else {
          msg.hidden = true;
          return;
        }
        msg.hidden = false;
        msg.className = "fi-inline-msg " + (good ? "is-good" : "is-warn");
        msg.textContent = hint;
        return;
      }

      if (action === "image-alt") {
        var altMsg = row.querySelector("[data-fi-alt-msg]");
        if (!altMsg) return;
        var altValue = String(control.value || "").trim();
        altMsg.hidden = false;
        if (!altValue) {
          altMsg.className = "fi-inline-msg is-warn";
          altMsg.textContent =
            "Add a short description so everyone understands this picture.";
        } else {
          altMsg.className = "fi-inline-msg is-good";
          altMsg.textContent =
            "Nice - this helps visitors and search engines. ✓";
        }
      }
    }

    function setImageSourceValue(root, url) {
      var input = root.querySelector('[data-fi-action="image-src"]');
      if (!input || !url) return;
      input.value = url;
      input.dispatchEvent(new Event("change", { bubbles: true }));
    }

    function refreshContrastHint(root) {
      var hintEl = root.querySelector("[data-fi-contrast]");
      var colorInput = root.querySelector('[data-fi-action="text-color"]');
      if (!hintEl || !colorInput) return;
      var ctx = selectedContext(editor);
      if (!ctx.component) return;
      var value = String(colorInput.value || "");
      if (!/^#[0-9a-fA-F]{6}$/.test(value)) return;
      var hint = contrastHint(value, effectiveBackground(ctx.component));
      if (!hint) return;
      hintEl.className = "fi-contrast-warning" + (hint.good ? " is-good" : "");
      hintEl.textContent = hint.message;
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

      // Ignore incomplete hex values typed into color text fields; only
      // apply a color once it is a full #RRGGBB value.
      if (
        control.tagName === "INPUT" &&
        control.type === "text" &&
        control.closest(".fi-color-row")
      ) {
        if (!String(control.value || "").match(/^#[0-9a-fA-F]{6}$/)) {
          return;
        }
      }

      // Section background URLs commit on change (blur/Enter) so a
      // half-typed URL never clears the current image mid-edit.
      if (control.getAttribute("data-fi-action") === "section-bg-image") {
        return;
      }

      if (isDeferredTextControl(control)) {
        if (!composingControls.has(control)) {
          scheduleTextCommit(control);
        }
        return;
      }

      applyControl(editor, control, options);
      syncPairedControl(control);
      syncLinkedSideSliders(control);
      if (control.getAttribute("data-fi-action") === "text-color") {
        refreshContrastHint(container);
      }
    });

    // Friendly validation on blur: link targets and picture descriptions.
    container.addEventListener(
      "blur",
      function (event) {
        var control =
          event.target && event.target.closest
            ? event.target.closest(
                '[data-fi-action="href"], [data-fi-action="image-alt"]',
              )
            : null;
        if (control) validateHelperMessage(control);
      },
      true,
    );

    container.addEventListener("change", function (event) {
      var uploadInput =
        event.target && event.target.closest
          ? event.target.closest("[data-fi-upload]")
          : null;
      if (uploadInput) {
        var chosenFile = uploadInput.files && uploadInput.files[0];
        uploadInput.value = "";
        if (!chosenFile || typeof window.builderUploadImage !== "function") {
          return;
        }
        var uploadMsg = container.querySelector("[data-fi-upload-msg]");
        if (uploadMsg) {
          uploadMsg.hidden = false;
          uploadMsg.className = "fi-inline-msg";
          uploadMsg.textContent = "Uploading...";
        }
        window.builderUploadImage(chosenFile)
          .then(function (url) {
            setImageSourceValue(container, url);
            if (uploadMsg) {
              uploadMsg.className = "fi-inline-msg is-good";
              uploadMsg.textContent = I18N.t(
                "upload.pickedPicture",
                "Picture uploaded and added. Add a description below so everyone understands it.",
              );
            }
          })
          .catch(function (error) {
            if (uploadMsg) {
              uploadMsg.className = "fi-inline-msg is-warn";
              uploadMsg.textContent =
                (error && error.message) ||
                I18N.t(
                  "upload.failed",
                  "The picture could not be uploaded. Try again in a moment.",
                );
            }
          });
        return;
      }

      var control = event.target.closest("[data-fi-action]");
      if (!control) return;

      if (control.getAttribute("data-fi-action") === "link-page") {
        var linkCtx = selectedContext(editor);
        if (linkCtx.component && control.value) {
          setAttribute(linkCtx.component, "href", pageHref(control.value));
        }
        renderInspector(editor, container, options);
        return;
      }

      if (isDeferredTextControl(control)) {
        commitTextControl(control);
      } else {
        applyControl(editor, control, options);
      }
      // Sliders and number fields already applied their value on "input";
      // re-rendering here is redundant and would swallow clicks that happen
      // while the field is blurring (e.g. clicking a group header right
      // after typing a number).
      if (control.type === "number") {
        var typedAction = control.getAttribute("data-fi-action");
        var clamped = clampNumericValue(typedAction, control.value);
        if (clamped !== control.value) {
          control.value = clamped;
          syncPairedControl(control);
        }
      } else if (control.type !== "range") {
        renderInspector(editor, container, options);
      }
    });

    container.addEventListener("click", function (event) {
      var uploadsBtn = event.target.closest
        ? event.target.closest('[data-fi-action="open-uploads"]')
        : null;
      if (uploadsBtn) {
        if (typeof window.builderListUploads !== "function") return;
        var uploadsGrid = container.querySelector("[data-fi-uploads]");
        if (!uploadsGrid) return;
        if (!uploadsGrid.hidden) {
          uploadsGrid.hidden = true;
          return;
        }
        uploadsGrid.hidden = false;
        uploadsGrid.innerHTML =
          '<span class="fi-inline-msg">Loading your uploads...</span>';
        window
          .builderListUploads()
          .then(function (items) {
            if (!items.length) {
              uploadsGrid.innerHTML =
                '<span class="fi-inline-msg">' +
                escapeHtml(
                  I18N.t(
                    "uploads.empty",
                    "No uploads yet - the first picture you upload will appear here.",
                  ),
                ) +
                "</span>";
              return;
            }
            uploadsGrid.innerHTML = items
              .map(function (item) {
                return (
                  '<button type="button" class="fi-upload-pick" data-fi-pick-url="' +
                  escapeHtml(item.url) +
                  '" title="' +
                  escapeHtml(item.uploaded_at || "") +
                  '"><img src="' +
                  escapeHtml(item.url) +
                  '" alt="" loading="lazy"></button>'
                );
              })
              .join("");
          })
          .catch(function () {
            uploadsGrid.innerHTML =
              '<span class="fi-inline-msg is-warn">' +
              escapeHtml(
                I18N.t(
                  "uploads.loadFailed",
                  "Your uploaded pictures could not be loaded.",
                ),
              ) +
              "</span>";
          });
        return;
      }
      var uploadPick = event.target.closest
        ? event.target.closest("[data-fi-pick-url]")
        : null;
      if (uploadPick) {
        setImageSourceValue(
          container,
          uploadPick.getAttribute("data-fi-pick-url"),
        );
        var pickGrid = container.querySelector("[data-fi-uploads]");
        if (pickGrid) pickGrid.hidden = true;
        return;
      }
      var tabBtn = event.target.closest("[data-fi-tab-btn]");
      if (tabBtn) {
        ACTIVE_TAB = tabBtn.getAttribute("data-fi-tab-btn") || "content";
        OPEN_GROUPS = {};
        OPEN_GROUPS[
          ACTIVE_TAB === "content"
            ? "content"
            : ACTIVE_TAB === "showhide"
              ? "visibility"
              : "spacing"
        ] = true;
        renderInspector(editor, container, options);
        return;
      }
      var linkKindBtn = event.target.closest('[data-fi-action="link-kind"]');
      if (linkKindBtn) {
        var kind = linkKindBtn.getAttribute("data-kind") || "website";
        var wrap = linkKindBtn.parentElement;
        if (wrap) {
          wrap.querySelectorAll("button").forEach(function (b) {
            b.classList.toggle("is-active", b === linkKindBtn);
          });
        }
        var row = linkKindBtn.closest(".fi-row");
        var pageSelect = row
          ? row.querySelector('[data-fi-action="link-page"]')
          : null;
        var hrefInput = row
          ? row.querySelector('[data-fi-action="href"]')
          : null;
        if (pageSelect) pageSelect.hidden = kind !== "page";
        if (hrefInput) {
          hrefInput.setAttribute("data-link-kind", kind);
          if (kind === "page") {
            hrefInput.style.display = "none";
          } else {
            hrefInput.style.display = "";
            hrefInput.value = "";
            hrefInput.placeholder =
              kind === "phone"
                ? "+1 555 123 4567"
                : kind === "email"
                  ? "name@example.com"
                  : "https://example.com";
            hrefInput.dispatchEvent(new Event("change", { bubbles: true }));
          }
        }
        if (kind === "page" && pageSelect) {
          pageSelect.dispatchEvent(new Event("change", { bubbles: true }));
        }
        return;
      }
      var aiBtn = event.target.closest(".fi-ai-btn");
      if (aiBtn) {
        var targetAction = aiBtn.getAttribute("data-fi-ai-target");
        var targetInput = container.querySelector('[data-fi-action="' + targetAction + '"]');
        if (targetInput && typeof window.openAiHeadlineHelper === "function") {
          window.openAiHeadlineHelper(targetInput, editor.getSelected());
        }
        return;
      }
      var control = event.target.closest("button[data-fi-action]");
      if (control) {
        if (
          control.getAttribute("data-fi-action") === "open-section-styles"
        ) {
          var section = findSectionAncestor(editor.getSelected());
          if (section) {
            editor.select(section);
            window.setTimeout(function () {
              renderInspector(editor, container, options);
              updateModalTarget();
              if (styleEditorOpen()) {
                positionModalNearDrip();
              }
            }, 80);
          }
          return;
        }
        if (
          control.getAttribute("data-fi-action") ===
          "open-registered-ancestor"
        ) {
          var registeredTarget = findRegisteredBaseAncestor(
            editor.getSelected(),
          );
          if (registeredTarget) {
            editor.select(registeredTarget);
            window.setTimeout(function () {
              renderInspector(editor, container, options);
              updateModalTarget();
              if (styleEditorOpen()) {
                positionModalNearDrip();
              }
            }, 80);
          }
          return;
        }
        applyControl(editor, control, options);
        renderInspector(editor, container, options);
        return;
      }
      var groupToggle = event.target.closest("[data-fi-group-toggle]");
      if (groupToggle) {
        var groupKey = groupToggle.getAttribute("data-fi-group-toggle");
        var willOpen = !groupIsOpen(groupKey);
        // Exclusive accordion: keep only one group open for a cleaner panel.
        OPEN_GROUPS = {};
        if (willOpen) {
          OPEN_GROUPS[groupKey] = true;
        }
        container
          .querySelectorAll(".fi-group[data-fi-group]")
          .forEach(function (el) {
            var key = el.getAttribute("data-fi-group");
            var open = groupIsOpen(key);
            el.classList.toggle("is-open", open);
            var toggle = el.querySelector("[data-fi-group-toggle]");
            if (toggle) {
              toggle.setAttribute("aria-expanded", open ? "true" : "false");
            }
          });
      }
    });

    // ── Water-drop style editor (floating modal) ──────────────
    var modal = document.getElementById("styleEditorModal");
    var modalTarget = document.getElementById("styleEditorTarget");
    var openButton = document.getElementById("openStyleEditorButton");
    var closeButton = document.getElementById("styleEditorClose");
    var dripBadge = null;
    var dripOwner = null;
    var modalUserMoved = false;
    var dragState = null;
    var suppressDrip = false;

    function styleEditorOpen() {
      return Boolean(modal && !modal.hidden);
    }

    function updateOpenButtonState() {
      if (!openButton) return;
      var ctx = selectedContext(editor);
      openButton.disabled = !ctx.component;
    }

    function updateModalTarget() {
      if (!modalTarget) return;
      var ctx = selectedContext(editor);
      modalTarget.textContent = ctx.component
        ? ctx.label || "Selected element"
        : "No element selected";
    }

    function openStyleEditor() {
      if (!modal) return;
      var ctx = selectedContext(editor);
      if (!ctx.component) return;
      modal.hidden = false;
      modal.classList.add("is-open");
      OPEN_GROUPS = {};
      modalUserMoved = false;
      updateModalTarget();
      renderInspector(editor, container, options);
      positionModalNearDrip();
    }

    function closeStyleEditor() {
      if (!modal) return;
      modal.hidden = true;
      modal.classList.remove("is-open");
    }

    function clampToViewport(value, min, max) {
      return Math.min(Math.max(value, min), Math.max(min, max));
    }

    function positionModalNearDrip() {
      if (!modal || modal.hidden) return;
      if (!dripBadge || !dripBadge.isConnected) return;
      var dripRect = dripBadge.getBoundingClientRect();
      if (dripBadge.ownerDocument !== document) {
        var frameEl = document.querySelector("iframe.gjs-frame");
        if (frameEl) {
          var frameRect = frameEl.getBoundingClientRect();
          var scaleX = frameRect.width / (frameEl.clientWidth || 1);
          var scaleY = frameRect.height / (frameEl.clientHeight || 1);
          dripRect = {
            left: frameRect.left + dripRect.left * scaleX,
            top: frameRect.top + dripRect.top * scaleY,
            right: frameRect.left + dripRect.right * scaleX,
            bottom: frameRect.top + dripRect.bottom * scaleY,
          };
        }
      }
      var modalRect = modal.getBoundingClientRect();
      var width = modalRect.width || 360;
      var left = clampToViewport(
        dripRect.left,
        8,
        window.innerWidth - width - 8,
      );
      var top = dripRect.bottom + 8;
      if (top + 120 > window.innerHeight) {
        top = Math.max(8, dripRect.top - modalRect.height - 8);
      }
      modal.style.left = Math.round(left) + "px";
      modal.style.top = Math.round(top) + "px";
      modal.style.right = "auto";
    }

    function setupModalDrag() {
      if (!modal) return;
      var head = modal.querySelector(".bld-style-modal__head");
      if (!head || head.getAttribute("data-drag-ready") === "1") return;
      head.setAttribute("data-drag-ready", "1");
      head.addEventListener("pointerdown", function (event) {
        if (event.target.closest("button")) return;
        var rect = modal.getBoundingClientRect();
        dragState = {
          id: event.pointerId,
          dx: event.clientX - rect.left,
          dy: event.clientY - rect.top,
        };
        modalUserMoved = true;
        modal.classList.add("is-dragging");
        if (head.setPointerCapture) {
          head.setPointerCapture(event.pointerId);
        }
        event.preventDefault();
      });
      head.addEventListener("pointermove", function (event) {
        if (!dragState || event.pointerId !== dragState.id) return;
        var width = modal.getBoundingClientRect().width;
        var left = clampToViewport(
          event.clientX - dragState.dx,
          8,
          window.innerWidth - width - 8,
        );
        var top = clampToViewport(
          event.clientY - dragState.dy,
          8,
          window.innerHeight - 48,
        );
        modal.style.left = Math.round(left) + "px";
        modal.style.top = Math.round(top) + "px";
        modal.style.right = "auto";
      });
      function endDrag(event) {
        if (!dragState || (event && event.pointerId !== dragState.id)) {
          return;
        }
        dragState = null;
        modal.classList.remove("is-dragging");
      }
      head.addEventListener("pointerup", endDrag);
      head.addEventListener("pointercancel", endDrag);
    }

    function removeDripBadge() {
      if (dripBadge && dripBadge.parentNode) {
        dripBadge.parentNode.removeChild(dripBadge);
      }
      dripBadge = null;
      dripOwner = null;
    }

    function dripHostElement(component) {
      var view = component && component.view;
      if (!view || !view.el) return null;
      var el = view.el;
      var voidTags = ["IMG", "INPUT", "BR", "HR", "SOURCE", "IFRAME"];
      if (voidTags.indexOf(el.tagName) !== -1) {
        return el.parentElement || null;
      }
      return el;
    }

    function toolbarItemsHost() {
      var candidates = document.querySelectorAll(".gjs-toolbar-items");
      for (var i = 0; i < candidates.length; i++) {
        var toolbar = candidates[i].closest(".gjs-toolbar");
        if (toolbar && toolbar.getBoundingClientRect().width > 0) {
          return candidates[i];
        }
      }
      return null;
    }

    function placeDripBadge(component) {
      // Primary placement: first item of the GrapesJS selection toolbar,
      // directly left of the move-up arrow.
      var items = toolbarItemsHost();
      if (items) {
        var item = document.createElement("div");
        item.className = "gjs-toolbar-item bld-style-drip";
        item.setAttribute("role", "button");
        item.setAttribute("tabindex", "0");
        item.title = "Edit styles";
        item.setAttribute("aria-label", "Edit styles");
        item.innerHTML = DRIP_ICON_SVG;
        item.style.color = "#7dd3fc";
        item.addEventListener("pointerdown", function (event) {
          event.stopPropagation();
        });
        item.addEventListener("click", function (event) {
          event.stopPropagation();
          event.preventDefault();
          openStyleEditor();
        });
        item.addEventListener("keydown", function (event) {
          if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            openStyleEditor();
          }
        });
        items.insertBefore(item, items.firstChild);
        dripBadge = item;
        return;
      }
      // Fallback: overlay button on the element itself.
      var host = dripHostElement(component);
      if (!host) return;
      host.style.position = host.style.position || "relative";
      var btn = document.createElement("button");
      btn.type = "button";
      btn.className = "bld-style-drip";
      btn.title = "Edit styles";
      btn.setAttribute("aria-label", "Edit styles");
      btn.innerHTML = DRIP_ICON_SVG;
      btn.style.cssText = [
        "position:absolute",
        "bottom:4px",
        "right:4px",
        "width:28px",
        "height:28px",
        "display:flex",
        "align-items:center",
        "justify-content:center",
        "border:none",
        "border-radius:999px",
        "background:#0284c7",
        "color:#ffffff",
        "cursor:pointer",
        "z-index:12",
        "padding:0",
        "line-height:1",
        "box-shadow:0 4px 12px rgba(2,132,199,0.45)",
        "transition:transform 0.15s ease, background 0.15s ease",
      ].join(";");
      btn.addEventListener("pointerdown", function (event) {
        event.stopPropagation();
      });
      btn.addEventListener("click", function (event) {
        event.stopPropagation();
        event.preventDefault();
        openStyleEditor();
      });
      host.appendChild(btn);
      dripBadge = btn;
    }

    function ensureDripPlacement(selected, attempt) {
      if (suppressDrip) {
        removeDripBadge();
        return;
      }
      if (editor.getSelected() !== selected) return;
      var items = toolbarItemsHost();
      if (items) {
        var current = items.querySelector(".bld-style-drip");
        if (!current || current !== dripBadge) {
          removeDripBadge();
          dripOwner = selected;
          placeDripBadge(selected);
        }
        if (styleEditorOpen() && !modalUserMoved) {
          positionModalNearDrip();
        }
        return;
      }
      // GrapesJS builds its selection toolbar asynchronously; keep trying
      // until it appears, then fall back to the on-element overlay.
      if (attempt < 10) {
        setTimeout(function () {
          ensureDripPlacement(selected, attempt + 1);
        }, 90);
        return;
      }
      removeDripBadge();
      dripOwner = selected;
      placeDripBadge(selected);
    }

    function syncDripBadge() {
      if (suppressDrip) {
        removeDripBadge();
        return;
      }
      var selected = editor.getSelected();
      if (!selected) {
        removeDripBadge();
        return;
      }
      var ctx = selectedContext(editor);
      if (!ctx.component) {
        removeDripBadge();
        return;
      }
      if (dripOwner === selected && dripBadge && dripBadge.isConnected) {
        return;
      }
      removeDripBadge();
      dripOwner = selected;
      ensureDripPlacement(selected, 0);
    }

    editor.on("component:selected", function () {
      syncDripBadge();
      updateOpenButtonState();
      updateModalTarget();
      if (styleEditorOpen()) {
        var ctxForModal = selectedContext(editor);
        if (!ctxForModal.component) {
          closeStyleEditor();
        } else if (!modalUserMoved) {
          setTimeout(positionModalNearDrip, 30);
        }
      }
      renderInspector(editor, container, options);
    });

    editor.on("component:deselected", function () {
      removeDripBadge();
      updateOpenButtonState();
      updateModalTarget();
      renderInspector(editor, container, options);
      // GrapesJS fires deselect before selecting the next element; only close
      // the floating editor when nothing is selected afterwards.
      setTimeout(function () {
        if (!editor.getSelected() && styleEditorOpen()) {
          closeStyleEditor();
        }
      }, 0);
    });

    editor.on("component:remove", function () {
      syncDripBadge();
    });

    editor.on("component:update style:update", function () {
      syncDripBadge();
      render();
    });

    if (closeButton) {
      closeButton.addEventListener("click", closeStyleEditor);
    }
    if (openButton) {
      openButton.addEventListener("click", openStyleEditor);
    }
    setupModalDrag();

    // Self-healing guard: GrapesJS rebuilds its selection toolbar on
    // operations such as moving the element, which removes the injected
    // button. Re-add it whenever it disappears while an element is selected.
    setInterval(function () {
      var selected = editor.getSelected();
      if (!selected) return;
      var ctx = selectedContext(editor);
      if (!ctx.component) return;
      if (dripOwner !== selected || !dripBadge || !dripBadge.isConnected) {
        syncDripBadge();
        return;
      }
      var items = toolbarItemsHost();
      if (items && items.querySelector(".bld-style-drip") !== dripBadge) {
        ensureDripPlacement(selected, 0);
      }
    }, 350);

    // Page switches rebuild the canvas without firing component:deselected.
    // Suppress drip placement until the new page has finished loading, then
    // clear everything derived from the old selection.
    editor.on("smm:page-changed", function () {
      suppressDrip = true;
      removeDripBadge();
      closeStyleEditor();
      // Failsafe: never let a failed load suppress the drip permanently.
      setTimeout(function () {
        suppressDrip = false;
      }, 15000);
    });

    editor.on("smm:page-loaded", function () {
      suppressDrip = false;
      removeDripBadge();
      updateOpenButtonState();
      updateModalTarget();
      renderInspector(editor, container, options);
      // GrapesJS can clear the old selection slightly after the load
      // completes; refresh the derived state once more to be safe.
      setTimeout(function () {
        removeDripBadge();
        updateOpenButtonState();
        updateModalTarget();
        renderInspector(editor, container, options);
      }, 400);
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && styleEditorOpen()) {
        closeStyleEditor();
      }
    });

    updateOpenButtonState();
    updateModalTarget();
    syncDripBadge();
    renderInspector(editor, container, options);
    window.refreshFriendlyInspector = render;
  };
})();
