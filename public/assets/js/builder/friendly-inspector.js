(function () {
  "use strict";

  // Resolve the copy dictionary lazily. This file may be parsed before
  // i18n-en.js has executed (both are deferred scripts), so capturing
  // window.BuilderI18n here would permanently bind the fallback stub and
  // every dictionary-only copy edit would be ignored.
  var I18N = {
    t: function (key, fallback, vars) {
      var dict = window.BuilderI18n;
      if (dict && typeof dict.t === "function") {
        return dict.t(key, fallback, vars);
      }
      return fallback !== undefined ? fallback : key;
    },
  };

  var SHADOWS = {
    none: "none",
    soft: "0 4px 12px rgba(0,0,0,.12)",
    medium: "0 8px 24px rgba(0,0,0,.18)",
    strong: "0 16px 40px rgba(0,0,0,.28)",
  };

  // Collapsible style groups: open state survives re-renders and is
  // reset every time the floating editor is opened.
  var OPEN_GROUPS = {};

  // Edit panel tabs: Content (what visitors read) / Design (how it looks)
  // / Show hide (on which devices it appears). Max three, per the redesign.
  var ACTIVE_TAB = "content";

  // Round 3 / F2: two-sentence explanations behind the "?" beside each
  // group title. Plain words, no jargon.
  var GROUP_HELP_TEXT = {
    content:
      "Change the words visitors read on this item. Type here and the page updates as you go - your change stays private until you save or go live.",
    size:
      "Set how wide or tall this item is. Leave a field empty to keep the size the theme picked for you.",
    spacing:
      "Add breathing room on this item. Padding adds space inside the box; margin pushes other elements away from it.",
    text:
      "Adjust how the words look: size, weight, alignment and colour. Changes apply to this item only.",
    background:
      "Put a colour or picture behind this item. Keep it clear to let the section behind show through.",
    border:
      "Round the corners or draw an outline around this item so it stands apart from the page.",
    shadow:
      "Add a soft shadow under this item so it looks slightly raised above the page.",
    visibility:
      "Choose which devices show this item. Hidden items stay safe in your draft and never appear to visitors on that device.",
  };

  function groupIsOpen(key) {
    return OPEN_GROUPS[key] === true;
  }

  // Labels are visible next to inspector controls, but many generated fields
  // are not descendants of their label elements. Add explicit accessible
  // names so screen readers announce the same plain-language control name.
  function labelInspectorControls(root) {
    if (!root || !root.querySelectorAll) return;
    root
      .querySelectorAll(
        'input[data-fi-action], select[data-fi-action], textarea[data-fi-action]',
      )
      .forEach(function (control) {
        if (
          control.type === "hidden" ||
          control.type === "file" ||
          control.hasAttribute("aria-label") ||
          control.hasAttribute("aria-labelledby") ||
          (control.labels && control.labels.length)
        ) {
          return;
        }

        var row = control.closest(".fi-row");
        var label = row && row.querySelector(".fi-label");
        var help = control.closest(".fi-slider-row");
        var helpLabel = help && help.querySelector(".fi-help");
        var name = String(
          (label && label.textContent) ||
            (helpLabel && helpLabel.textContent) ||
            "",
        )
          .replace(/\s+/g, " ")
          .trim();
        var action = String(control.getAttribute("data-fi-action") || "");

        if (action === "link-page") name = "Choose a page for this link";
        if (action === "href") {
          var kind = control.getAttribute("data-link-kind");
          if (kind === "website") name = "Website address";
          else if (kind === "phone") name = "Phone number";
          else if (kind === "email") name = "Email address";
        }
        if (!name) {
          name = action
            .replace(/([a-z])([A-Z])/g, "$1 $2")
            .replace(/[-_]+/g, " ")
            .replace(/\s+/g, " ")
            .trim();
          name = name ? name.charAt(0).toUpperCase() + name.slice(1) : "Setting";
        }

        if (control.closest(".fi-color-row")) {
          name += control.type === "color" ? " color picker" : " hex value";
        } else if (control.type === "range") {
          name += " slider";
        } else if (
          control.type === "number" &&
          control.closest(".fi-slider-row")
        ) {
          name += " value";
        }
        control.setAttribute("aria-label", name);
      });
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

  // ── Plain-language element identity ─────────────────────────
  // Non-technical owners think in "heading", "picture", "button", not in
  // tag names. Every inspector surface uses this vocabulary.
  var FRIENDLY_TYPES = {
    heading: {
      label: "Heading",
      icon: "fa-heading",
      hint: "The title visitors notice first.",
    },
    paragraph: {
      label: "Paragraph",
      icon: "fa-align-left",
      hint: "A block of reading text.",
    },
    text: { label: "Text", icon: "fa-font", hint: "A short piece of text." },
    link: {
      label: "Link",
      icon: "fa-link",
      hint: "Takes visitors to another page.",
    },
    button: {
      label: "Button",
      icon: "fa-square-check",
      hint: "The action visitors click.",
    },
    picture: {
      label: "Picture",
      icon: "fa-image",
      hint: "An image shown on the page.",
    },
    list: { label: "List", icon: "fa-list-ul", hint: "A list of short points." },
    quote: {
      label: "Quote",
      icon: "fa-quote-left",
      hint: "A highlighted quotation.",
    },
    divider: {
      label: "Divider",
      icon: "fa-minus",
      hint: "A thin separating line.",
    },
    video: {
      label: "Video",
      icon: "fa-video",
      hint: "A video or embedded media.",
    },
    section: {
      label: "Section",
      icon: "fa-layer-group",
      hint: "A complete band of page content.",
    },
    card: {
      label: "Card",
      icon: "fa-square",
      hint: "A boxed group of content.",
    },
    row: {
      label: "Layout row",
      icon: "fa-table-columns",
      hint: "Places items side by side.",
    },
    column: {
      label: "Column",
      icon: "fa-table-columns",
      hint: "One column inside a layout row.",
    },
    icon: { label: "Icon", icon: "fa-star", hint: "A small symbol." },
    element: {
      label: "Element",
      icon: "fa-cube",
      hint: "A part of the page.",
    },
  };

  function looksLikeButton(tag, style, attrs) {
    if (tag === "button") return true;
    if (tag !== "a") return false;
    var classes = String((attrs && attrs.class) || "").toLowerCase();
    return (
      /btn|button|cta|action/.test(classes) ||
      Boolean(style["background-color"] || style.background) ||
      Boolean(style["border-radius"])
    );
  }

  function looksLikeRow(style) {
    var display = String((style && style.display) || "").toLowerCase();
    return /^(flex|grid)$/.test(display);
  }

  function hasBoxLook(style) {
    if (!style) return false;
    return Boolean(
      style.background ||
        style["background-color"] ||
        style.border ||
        style["border-color"] ||
        style["box-shadow"],
    );
  }

  function friendlyKindFor(component, tag, isBaseNode) {
    var style = (component && component.getStyle ? component.getStyle() : {}) || {};
    var attrs =
      (component && component.getAttributes
        ? component.getAttributes()
        : {}) || {};
    if (tag === "img" || tag === "picture") return "picture";
    if (/^h[1-6]$/.test(tag)) return "heading";
    if (tag === "p") return "paragraph";
    if (tag === "a") return looksLikeButton(tag, style, attrs) ? "button" : "link";
    if (tag === "button") return "button";
    if (tag === "ul" || tag === "ol") return "list";
    if (tag === "li") return "list";
    if (tag === "blockquote") return "quote";
    if (tag === "hr") return "divider";
    if (tag === "video" || tag === "iframe") return "video";
    if (attrs["data-bld-block-id"] === "smm-card") return "card";
    if (attrs["data-bld-type"] === "section" || tag === "section") return "section";
    if (looksLikeRow(style)) return "row";
    if (tag === "i" || tag === "svg") return "icon";
    if (tag === "div" && hasBoxLook(style)) return "card";
    if (tag === "span" && hasBoxLook(style)) return "card";
    if (tag === "span" || tag === "strong" || tag === "em" || tag === "b") {
      return "text";
    }
    if (isBaseNode) return "element";
    return "element";
  }

  function textSnippet(value, maxLength) {
    var text = String(value || "")
      .replace(/<[^>]*>/g, " ")
      .replace(/\s+/g, " ")
      .trim();
    if (!text) return "";
    var limit = maxLength || 46;
    return text.length > limit ? text.slice(0, limit - 1).trim() + "\u2026" : text;
  }

  // Finds the nearest enclosing page section so the header can say where the
  // selected item lives ("in Welcome banner").
  function enclosingSectionLabel(component) {
    var cursor = component && component.parent ? component.parent() : null;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (attrs["data-bld-type"] === "section") {
        return (
          attrs["data-bld-label"] ||
          attrs["data-bld-node-label"] ||
          "this section"
        );
      }
      cursor = cursor.parent && cursor.parent();
    }
    return "";
  }

  function friendlyIdentity(component, context, isBaseNode, tag) {
    var kind = friendlyKindFor(component, tag, isBaseNode);
    var type = FRIENDLY_TYPES[kind] || FRIENDLY_TYPES.element;
    var attrs = component.getAttributes ? component.getAttributes() : {};
    var style = component.getStyle ? component.getStyle() : {};
    var snippet = "";
    if (tag === "img") {
      snippet = attrs.alt ? textSnippet(attrs.alt) : "Picture";
    } else if (tag === "a" || tag === "button") {
      snippet =
        textSnippet(component.get("content")) ||
        textSnippet(attrs["aria-label"]) ||
        "";
    } else if (kind === "section" || kind === "card" || kind === "row") {
      snippet =
        attrs["data-bld-label"] ||
        context.label ||
        "";
    } else {
      snippet = textSnippet(component.get("content"));
    }
    if (
      !snippet &&
      isBaseNode &&
      attrs["data-bld-node-label"]
    ) {
      snippet = attrs["data-bld-node-label"];
    }
    var where = enclosingSectionLabel(component);
    var icon = type.icon;
    var badge = isBaseNode ? "Theme element" : "Your element";
    if (context && context.mode === "base-unregistered") {
      badge = "Theme element";
    }
    if (context && context.multiple) {
      badge = "Repeated theme element";
    }
    return {
      kind: kind,
      label: type.label,
      icon: icon,
      hint: type.hint,
      snippet: snippet,
      where: where,
      badge: badge,
      isBaseNode: Boolean(isBaseNode),
      stylePreview: {
        background:
          style["background-color"] ||
          style.background ||
          "",
        borderRadius: style["border-radius"] || "",
        color: style.color || "",
      },
    };
  }

  function renderFriendlyIdentity(identity) {
    var badgeClass = identity.isBaseNode
      ? "fi-selection-badge fi-selection-badge--base"
      : "fi-selection-badge fi-selection-badge--custom";
    var whereText = identity.where
      ? "Inside " + identity.where
      : identity.isBaseNode
        ? "Part of the page layout"
        : "On this page";
    var previewStyle = "";
    if (identity.stylePreview && identity.stylePreview.background) {
      previewStyle =
        ' style="background:' +
        escapeHtml(identity.stylePreview.background) +
        ";border-radius:" +
        escapeHtml(identity.stylePreview.borderRadius || "8px") +
        '"';
    }
    return (
      '<header class="fi-identity" data-fi-kind="' +
      escapeHtml(identity.kind) +
      '">' +
      '<span class="fi-identity__icon" aria-hidden="true"' +
      previewStyle +
      "><i class=\"fa-solid " +
      identity.icon +
      '"></i></span>' +
      '<div class="fi-identity__text">' +
      '<span class="fi-identity__kicker">You are editing</span>' +
      '<h2 class="fi-identity__title">' +
      escapeHtml(identity.label) +
      "</h2>" +
      (identity.snippet
        ? '<p class="fi-identity__snippet">\u201c' +
          escapeHtml(identity.snippet) +
          "\u201d</p>"
        : "") +
      '<p class="fi-identity__where">' +
      escapeHtml(whereText) +
      "</p>" +
      "</div>" +
      '<button type="button" class="fi-identity__done" data-fi-action="deselect" title="Stop editing this item">Done</button>' +
      '<span class="' +
      badgeClass +
      '">' +
      escapeHtml(identity.badge) +
      "</span>" +
      "</header>"
    );
  }

  function groupSummary(text) {
    if (!text) return "";
    return '<span class="fi-group__summary">' + escapeHtml(text) + "</span>";
  }

  function selectedContext(editor, selectedOverride) {
    var selected = selectedOverride === undefined
      ? editor.getSelected()
      : selectedOverride;
    if (!selected) {
      return { mode: "none", component: null };
    }

    // Check model ownership, not the view's temporary DOM lifecycle. A
    // connected model can retain an old view while GrapesJS replaces the
    // canvas; rejecting it makes the first click select without controls.
    var wrapper = editor.DomComponents && editor.DomComponents.getWrapper();
    var owner = selected;
    while (owner && owner !== wrapper) {
      owner = owner.parent && owner.parent();
    }
    if (wrapper && owner !== wrapper) {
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

    if (
      attrs["data-bld-type"] === "section" &&
      attrs["data-bld-key"]
    ) {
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

  // Removes style keys in one write. removeStyle() is not available on every
  // GrapesJS build, so the style map is cloned, trimmed and set back
  // (setStyle replaces the whole map).
  function removeStyleKeys(component, keys) {
    if (!component) return;
    if (typeof component.removeStyle === "function") {
      component.removeStyle(keys);
      return;
    }
    var style = Object.assign({}, component.getStyle ? component.getStyle() : {});
    keys.forEach(function (key) {
      delete style[key];
    });
    if (typeof component.setStyle === "function") {
      component.setStyle(style);
    }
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

  // True when a base node's definition allows a style property (either the
  // exact name or any of its side variants, e.g. "padding" also matches
  // "padding-top"). Non-base contexts are always allowed.
  function baseAllowsProperty(context, property) {
    if (!context || context.mode !== "base-node") return true;
    var allowed =
      context.definition && Array.isArray(context.definition.allowed_properties)
        ? context.definition.allowed_properties
        : null;
    if (!allowed) return true;
    var prefix = property + "-";
    return allowed.some(function (name) {
      return name === property || String(name).indexOf(prefix) === 0;
    });
  }

  // ── Save-safe input normalization ─────────────────────────────
  // The server accepts only these URL shapes (themeBuilderIsValidUrl):
  // page-relative "/…", anchors "#…", http(s)://, mailto:, tel: and inline
  // image data URLs. Normalizing here keeps ordinary owner input ("services",
  // "www.example.com") from turning into a late 422 at save time.
  function isSaveSafeUrl(value) {
    var url = String(value == null ? "" : value).trim();
    if (!url) return true;
    if (url.charAt(0) === "/" || url.charAt(0) === "#") return true;
    if (/^https?:\/\//i.test(url)) return true;
    if (/^(mailto:|tel:)/i.test(url)) return true;
    if (/^data:image\/(png|jpeg|jpg|gif|webp);base64,/i.test(url)) return true;
    return false;
  }

  function normalizeHrefValue(rawValue, kind) {
    var value = String(rawValue == null ? "" : rawValue).trim();
    if (!value) return { ok: true, value: "" };
    // Protocol-relative links (//host) are ambiguous; make them explicit.
    if (value.indexOf("//") === 0) value = "https:" + value;
    kind = String(kind || "").toLowerCase();

    if (kind === "phone") {
      var phone = value.replace(/^tel:/i, "").replace(/\s+/g, "");
      if (!phone) return { ok: false, message: "Enter a phone number, for example +1 555 123 4567." };
      return { ok: true, value: "tel:" + phone };
    }
    if (kind === "email") {
      var email = value.replace(/^mailto:/i, "").replace(/\s+/g, "");
      if (!email) return { ok: false, message: "Enter an email address, for example name@example.com." };
      return { ok: true, value: "mailto:" + email };
    }
    if (kind === "website") {
      var site = value;
      if (site.indexOf("//") === 0) site = "https:" + site;
      else if (!/^https?:\/\//i.test(site)) site = "https://" + site;
      if (!/^https?:\/\/[^\s]+\.[^\s]+$/i.test(site.replace(/^https?:\/\//i, "https://")))
        return { ok: false, message: "Enter a full web address, for example https://example.com." };
      return { ok: true, value: site };
    }
    if (kind === "page") {
      if (value.charAt(0) === "/" || value.charAt(0) === "#") return { ok: true, value: value };
      if (/^https?:\/\//i.test(value) || /^(mailto:|tel:)/i.test(value)) {
        return isSaveSafeUrl(value) ? { ok: true, value: value } : { ok: false, message: "Enter a page name, for example /services." };
      }
      if (/\s/.test(value)) return { ok: false, message: "Page names cannot contain spaces. Use a page name such as /services." };
      return { ok: true, value: "/" + value.replace(/^\/+/, "") };
    }

    // Unknown kind (for example a theme element's link attribute): infer the
    // most likely intent instead of rejecting everyday input.
    if (isSaveSafeUrl(value)) return { ok: true, value: value };
    if (/^www\./i.test(value) || /^[a-z0-9-]+(\.[a-z0-9-]+)+([/?#].*)?$/i.test(value)) {
      var guessed = "https://" + value;
      return { ok: true, value: guessed };
    }
    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) return { ok: true, value: "mailto:" + value };
    if (/^[\d+().\-\s]{6,}$/.test(value)) return { ok: true, value: "tel:" + value.replace(/[\s().-]/g, "") };
    if (/\s/.test(value)) return { ok: false, message: "That link cannot contain spaces. Use /page-name or https://example.com." };
    return { ok: true, value: "/" + value.replace(/^\/+/, "") };
  }

  function normalizeImageSource(rawValue) {
    var value = String(rawValue == null ? "" : rawValue).trim();
    if (!value) return { ok: true, value: "" };
    if (value.indexOf("//") === 0) value = "https:" + value;
    if (isSaveSafeUrl(value)) return { ok: true, value: value };
    if (/^uploads\//i.test(value)) {
      var relative = "/" + value;
      return { ok: true, value: relative };
    }
    if (/^[^/\\]+\.(png|jpe?g|gif|webp)$/i.test(value)) {
      return { ok: true, value: "/uploads/builder/" + value };
    }
    return {
      ok: false,
      message: "Use a full https:// link, a /uploads/… path or the Upload picture button.",
    };
  }

  // Base-node (theme) text must stay plain: the server rejects HTML tags,
  // Twig delimiters and strings over 2000 characters.
  function normalizeBaseNodeText(rawValue) {
    var text = String(rawValue == null ? "" : rawValue);
    text = text.replace(/[<>]/g, "").replace(/\{\{|\}\}|\{%|%\}/g, "");
    if (text.length > 2000) text = text.slice(0, 2000);
    return text;
  }

  function setFieldMessage(control, message) {
    if (!control || !control.closest) return;
    var row = control.closest(".fi-row");
    if (!row) return;
    var el = row.querySelector("[data-fi-field-msg]");
    if (!message) {
      if (el) {
        el.textContent = "";
        el.hidden = true;
      }
      return;
    }
    if (!el) {
      el = document.createElement("span");
      el.setAttribute("data-fi-field-msg", "");
      row.appendChild(el);
    }
    el.className = "fi-inline-msg is-warn";
    el.hidden = false;
    el.textContent = message;
  }

  function applyControl(editor, control, options) {
    var context = selectedContext(
      editor,
      options && options.editTarget,
    );
    if (!context.component) return;

    // The "Done" button is available on every panel, including read-only
    // locked theme elements, so handle it before the read-only bail-out.
    if (control.getAttribute("data-fi-action") === "deselect") {
      editor.select();
      if (typeof window.refreshFriendlyInspector === "function") {
        window.refreshFriendlyInspector();
      }
      return;
    }

    // Unregistered theme elements are read-only by design: their rendering is
    // owned by the theme, so any style written here could never be serialized
    // into a saveable base-node override (silent data loss). The locked panel
    // only offers navigation shortcuts, which are handled before this point.
    if (context.mode === "base-unregistered") return;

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

      // Spacing writes must respect the base node's allowed_properties. The
      // render step already hides the sliders, but the delegated change
      // handler can still be reached via a stale control or keyboard input.
      if (
        (action === "padding-linked" || action.indexOf("padding") === 0) &&
        !baseAllowsProperty(context, "padding")
      ) {
        return;
      }
      if (
        (action === "margin-linked" || action.indexOf("margin") === 0) &&
        !baseAllowsProperty(context, "margin")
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
      case "deselect":
        editor.select();
        if (typeof window.refreshFriendlyInspector === "function") {
          window.refreshFriendlyInspector();
        }
        break;
      case "content":
      case "button-label":
        if (
          context.mode === "base-node" &&
          options &&
          typeof options.setBaseNodeContent === "function"
        ) {
          var normalizedBaseText = normalizeBaseNodeText(val);
          if (normalizedBaseText !== String(val == null ? "" : val)) {
            control.value = normalizedBaseText;
            setFieldMessage(
              control,
              "Theme text cannot include < > or {{ }} / {% %}. Those characters were removed (2000 character limit).",
            );
          } else {
            setFieldMessage(control, "");
          }
          options.setBaseNodeContent(component, normalizedBaseText);
        } else {
          component.set("content", val);
        }
        break;
      case "href":
        var hrefKind =
          control.getAttribute && control.getAttribute("data-link-kind");
        var normalizedHref = normalizeHrefValue(val, hrefKind);
        if (!normalizedHref.ok) {
          setFieldMessage(control, normalizedHref.message);
          return;
        }
        setFieldMessage(control, "");
        if (normalizedHref.value !== String(val == null ? "" : val)) {
          control.value = normalizedHref.value;
        }
        setAttribute(component, "href", normalizedHref.value);
        break;
      case "image-src":
        var normalizedImage = normalizeImageSource(val);
        if (!normalizedImage.ok) {
          setFieldMessage(control, normalizedImage.message);
          return;
        }
        setFieldMessage(control, "");
        if (normalizedImage.value !== String(val == null ? "" : val)) {
          control.value = normalizedImage.value;
        }
        setAttribute(component, "src", normalizedImage.value);
        break;
      case "image-alt":
        setAttribute(component, "alt", val);
        break;
      case "width-mode":
        // Width presets (Step 16): each preset fully replaces the previous
        // one's styles, so Narrow's max-width never lingers behind Full/Auto.
        if (val === "auto") {
          removeStyleKeys(component, [
            "width",
            "max-width",
            "margin-left",
            "margin-right",
          ]);
        } else if (val === "full") {
          setStyle(component, "width", "100%");
          setStyle(component, "max-width", "none");
          setStyle(component, "margin-left", "0");
          setStyle(component, "margin-right", "0");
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
        var pLinkedEl = document.querySelector(
          '[data-fi-action="padding-linked"]',
        );
        var pUnitEl = document.querySelector('[data-fi-action="padding-unit"]');
        var pTopEl = document.querySelector('[data-fi-action="padding-top"]');
        if (!pLinkedEl || !pUnitEl || !pTopEl) return;
        linked = pLinkedEl.checked;
        unit = pUnitEl.value;
        top = pTopEl.value;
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
        var mLinkedEl = document.querySelector(
          '[data-fi-action="margin-linked"]',
        );
        var mUnitEl = document.querySelector('[data-fi-action="margin-unit"]');
        var mTopEl = document.querySelector('[data-fi-action="margin-top"]');
        if (!mLinkedEl || !mUnitEl || !mTopEl) return;
        linked = mLinkedEl.checked;
        unit = mUnitEl.value;
        top = mTopEl.value;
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
      case "quick-center":
        setStyle(component, "text-align", "center");
        break;
      case "quick-bold":
        setStyle(component, "font-weight", "700");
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
      case "preset-card-style":
        var csVal = control.getAttribute("data-preset-val") || "surface";
        if (csVal === "gradient") {
          setStyle(component, "background", "linear-gradient(135deg, #172554 0%, #312e81 55%, #4338ca 100%)");
          setStyle(component, "background-color", "#1e1b4b");
          setStyle(component, "border-style", "solid");
          setStyle(component, "border-width", "1px");
          setStyle(component, "border-color", "rgba(165, 180, 252, 0.35)");
          setStyle(component, "box-shadow", SHADOWS.medium);
        } else if (csVal === "minimal") {
          setStyle(component, "background", "transparent");
          setStyle(component, "background-color", "transparent");
          setStyle(component, "border-style", "solid");
          setStyle(component, "border-width", "1px");
          setStyle(component, "border-color", "var(--border-color, var(--smm-border, #334155))");
          setStyle(component, "box-shadow", "none");
        } else if (csVal === "accent") {
          setStyle(component, "background", "var(--card-bg, var(--smm-surface, #111827))");
          setStyle(component, "background-color", "#111827");
          setStyle(component, "border-style", "solid");
          setStyle(component, "border-width", "2px");
          setStyle(component, "border-color", "var(--primary-color, var(--smm-primary, #6366f1))");
          setStyle(component, "box-shadow", SHADOWS.soft);
        } else {
          setStyle(component, "background", "var(--card-bg, var(--smm-surface, #111827))");
          setStyle(component, "background-color", "#111827");
          setStyle(component, "border-style", "solid");
          setStyle(component, "border-width", "1px");
          setStyle(component, "border-color", "var(--border-color, var(--smm-border, #334155))");
          setStyle(component, "box-shadow", SHADOWS.soft);
        }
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
        if (
          String(val || "").trim() !== "" &&
          !/^#[0-9a-fA-F]{6}$/.test(String(val).trim())
        ) {
          setFieldMessage(
            control,
            "Use a colour value like #0b1220, or clear the field for no colour.",
          );
          return;
        }
        setFieldMessage(control, "");
        commitSectionPatch(editor, component, options, {
          bgColor: String(val || "").trim().toLowerCase(),
        });
        break;
      case "section-bg-image":
        var rawBgImage = String(val || "").trim();
        if (rawBgImage !== "") {
          if (/^uploads\//i.test(rawBgImage)) {
            rawBgImage = "/" + rawBgImage;
          }
          if (
            /[\s"'()<>\\]/.test(rawBgImage) ||
            !/^(https?:\/\/|\/)/i.test(rawBgImage)
          ) {
            setFieldMessage(
              control,
              "Use a full https:// link or a /uploads/… path, with no spaces.",
            );
            return;
          }
        }
        setFieldMessage(control, "");
        control.value = rawBgImage;
        commitSectionPatch(editor, component, options, {
          bgImage: rawBgImage,
        });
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
        if (
          String(val || "").trim() !== "" &&
          !/^#[0-9a-fA-F]{6}$/.test(String(val).trim())
        ) {
          setFieldMessage(
            control,
            "Use a colour value like #000000, or clear the field for no dark layer.",
          );
          return;
        }
        setFieldMessage(control, "");
        commitSectionPatch(editor, component, options, {
          overlayColor: String(val || "").trim().toLowerCase(),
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
      case "section-preset-spacing":
        var secSpVal = control.getAttribute("data-preset-val");
        var secPad = secSpVal === "compact" ? 24 : secSpVal === "spacious" ? 96 : 56;
        commitSectionPatch(editor, component, options, {
          padTop: secPad,
          padBottom: secPad,
        });
        break;
      case "section-quick-look":
        var lookVal = control.getAttribute("data-preset-val") || "default";
        var surfaceInput = document.getElementById("cssSurface");
        var primaryInput = document.getElementById("cssPrimary");
        var surfaceColor = surfaceInput && /^#[0-9a-fA-F]{6}$/.test(surfaceInput.value)
          ? surfaceInput.value
          : "#111827";
        var primaryColor = primaryInput && /^#[0-9a-fA-F]{6}$/.test(primaryInput.value)
          ? primaryInput.value
          : "#ffd700";
        if (lookVal === "card") {
          commitSectionPatch(editor, component, options, {
            bgType: "color",
            bgColor: surfaceColor,
            bgImage: "",
          });
        } else if (lookVal === "brand") {
          commitSectionPatch(editor, component, options, {
            bgType: "color",
            bgColor: primaryColor,
            bgImage: "",
          });
        } else if (lookVal === "image") {
          commitSectionPatch(editor, component, options, { bgType: "image" });
        } else {
          commitSectionPatch(editor, component, options, {
            bgType: "color",
            bgColor: "",
            bgImage: "",
          });
        }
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
      var helpButton = GROUP_HELP_TEXT[key]
        ? '<button type="button" class="fi-group__help" data-fi-help="' +
          key +
          '" aria-expanded="false" aria-label="What does ' +
          label +
          ' do?" title="What does this do?">?</button>' +
          '<p class="fi-group__help-text" data-fi-help-text="' +
          key +
          '" hidden></p>'
        : "";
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
        "</button>" +
        helpButton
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

    // Open the background controls on first visit so the section editor never
    // looks empty.
    if (!groupIsOpen("sec-background") && !groupIsOpen("sec-layout")) {
      OPEN_GROUPS["sec-background"] = true;
    }

    var html = renderFriendlyIdentity({
      kind: "section",
      label: "Section",
      icon: FRIENDLY_TYPES.section.icon,
      snippet: context.label || "Page section",
      where: "",
      badge: "Your section",
      isBaseNode: false,
      stylePreview: { background: styles.bgColor || "", borderRadius: "" },
    });
    html +=
      '<p class="fi-section-note"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> These choices change this whole section, not just one item.</p>';

    // One-tap section styles for beginners: default, card, brand and picture.
    html +=
      '<div class="fi-section-look">' +
      '<div class="fi-section-look__head"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Quick section styles</span></div>' +
      '<div class="fi-preset-pills fi-preset-pills--look">' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-quick-look" data-preset-val="default">Plain</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-quick-look" data-preset-val="card">Card</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-quick-look" data-preset-val="brand">Brand tint</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-quick-look" data-preset-val="image">Picture</button>' +
      "</div></div>";

    // ── Background group ─────────────────────────────────────
    html +=
      '<div class="' +
      groupOpenClass("sec-background") +
      '" data-fi-group="sec-background"><h3 class="fi-group__title">' +
      groupHead("sec-background", "Section background", "fa-fill-drip") +
      '</h3><div class="fi-group__body">' +
      selectRow("What sits behind", "section-bg-type", styles.bgType, [
        ["color", "A plain colour"],
        ["image", "A picture"],
      ]) +
      colorRow("Background colour", "section-bg-color", styles.bgColor, "#0b1220");

    if (styles.bgType === "image") {
      html +=
        '<div class="fi-row"><label class="fi-label">Picture address</label>' +
        '<input type="text" class="fi-control" data-fi-action="section-bg-image" value="' +
        escapeHtml(styles.bgImage) +
        '" placeholder="https://..."></div>';

      if (styles.bgImage) {
        html +=
          '<div class="fi-row fi-row--stack"><label class="fi-label">Which part shows</label>' +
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
        selectRow("Picture fit", "section-bg-size", styles.bgSize, [
          ["cover", "Fill the area"],
          ["contain", "Fit inside"],
          ["auto", "Original size"],
        ]) +
        switchRow("Repeat the picture", "section-bg-repeat", styles.bgRepeat) +
        switchRow("Slow scrolling effect", "section-parallax", styles.parallax) +
        '<div class="fi-help">The slow scrolling effect is ignored by iPhone, iPad and most phone browsers.</div>' +
        colorRow(
          "Dark layer colour",
          "section-overlay-color",
          styles.overlayColor,
          "#000000",
        ) +
        sliderRow(
          "Dark layer strength",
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
      groupHead("sec-layout", "Section layout and spacing", "fa-table-columns") +
      '</h3><div class="fi-group__body">' +
      '<div class="fi-preset-group" style="margin-bottom:12px;">' +
      '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Space around the content</label>' +
      '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-preset-spacing" data-preset-val="compact" style="flex:1;font-size:11px;padding:4px 8px;">Compact</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-preset-spacing" data-preset-val="regular" style="flex:1;font-size:11px;padding:4px 8px;">Regular</button>' +
      '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="section-preset-spacing" data-preset-val="spacious" style="flex:1;font-size:11px;padding:4px 8px;">Spacious</button>' +
      "</div></div>" +
      switchRow("Use the full page width", "section-fullwidth", styles.fullWidth) +
      switchRow("Fill the whole screen", "section-fullscreen", styles.fullScreen) +
      sliderRow("Space above", "section-pad-top", 0, 200, styles.padTop) +
      sliderRow("Space below", "section-pad-bottom", 0, 200, styles.padBottom) +
      "</div></div>";

    html +=
      '<div class="fi-group">' +
      '<button type="button" class="fi-reset-button" data-fi-action="section-reset">' +
      "Reset this section's style" +
      "</button></div>";

    var scrollHost = container.closest
      ? container.closest(".bld-style-modal__body")
      : null;
    var prevScrollTop = scrollHost ? scrollHost.scrollTop : 0;
    container.innerHTML = html;
    labelInspectorControls(container);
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

  function collectComponentBreadcrumbs(component) {
    var crumbs = [];
    var cursor = component;
    while (cursor) {
      var tag = (cursor.get("tagName") || "div").toLowerCase();
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      var style = cursor.getStyle ? cursor.getStyle() : {};
      var label = "";
      var skip = false;
      if (attrs["data-bld-type"] === "section") {
        label = attrs["data-bld-label"] || "Section";
      } else if (attrs["data-bld-label"]) {
        label = attrs["data-bld-label"];
      } else if (attrs["data-bld-node-label"]) {
        label = attrs["data-bld-node-label"];
      } else if (/^h[1-6]$/.test(tag)) {
        label = "Heading";
      } else if (tag === "p") {
        label = "Paragraph";
      } else if (tag === "a" || tag === "button") {
        label = looksLikeButton(tag, style, attrs) ? "Button" : "Link";
      } else if (tag === "img") {
        label = "Picture";
      } else if (tag === "ul" || tag === "ol") {
        label = "List";
      } else if (tag === "li") {
        label = "List item";
      } else if (tag === "blockquote") {
        label = "Quote";
      } else if (tag === "span" || tag === "strong" || tag === "em" || tag === "b") {
        label = "Text";
      } else if (tag === "i" || tag === "svg") {
        label = "Icon";
      } else if (tag === "section") {
        label = "Section";
      } else if (tag === "div" || tag === "*") {
        // Anonymous layout wrappers are noise for non-technical owners: they
        // are skipped unless they look like a real row or card.
        if (looksLikeRow(style)) {
          label = "Row";
        } else if (hasBoxLook(style) && attrs["data-bld-block-id"]) {
          label = "Card";
        } else if (attrs["data-bld-block-id"]) {
          label = FRIENDLY_TYPES[friendlyKindFor(cursor, tag, false)].label;
        } else {
          skip = true;
        }
      } else {
        skip = true;
      }
      if (!skip) {
        crumbs.unshift({
          cid: cursor.cid,
          label: label,
        });
      }
      if (attrs["data-bld-type"] === "section" || !cursor.parent || !cursor.parent()) {
        break;
      }
      cursor = cursor.parent();
    }
    // Keep the trail readable: section > parent > current item.
    if (crumbs.length > 3) {
      crumbs = [crumbs[0]].concat(crumbs.slice(-2));
    }
    return crumbs;
  }

  function findSectionAncestor(component) {
    var cursor = component && component.parent ? component.parent() : null;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (
        attrs["data-bld-type"] === "section" &&
        attrs["data-bld-key"]
      ) {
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
        '<div class="fi-empty fi-empty--v2">' +
        '<span class="fi-empty__art" aria-hidden="true"><i class="fa-solid fa-arrow-pointer"></i></span>' +
        '<span class="fi-empty__kicker">Nothing selected yet</span>' +
        "<strong>Click something on the page</strong>" +
        "<span>Click a headline, a picture or a button. Its edit tools appear here.</span>" +
        '<div class="bld-start-actions">' +
        '<button type="button" data-builder-shortcut="layout"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Choose a ready-made page<small>A complete layout to make your own</small></span></button>' +
        '<button type="button" data-builder-shortcut="brand"><i class="fa-solid fa-palette" aria-hidden="true"></i><span>Set your site style<small>Colours, fonts and buttons across your site</small></span></button>' +
        "</div>" +
        '<div class="bld-goal-starters">' +
        '<span class="bld-goal-starters__label">Or add a section by goal</span>' +
        '<div class="bld-goal-starters__pills">' +
        '<button type="button" class="tb-btn" data-builder-goal="sell">Sell services</button>' +
        '<button type="button" class="tb-btn" data-builder-goal="trust">Build trust</button>' +
        '<button type="button" class="tb-btn" data-builder-goal="help">Help customers</button>' +
        "</div></div>" +
        "</div>";
      return;
    }

    if (context.mode === "section") {
      renderSectionInspector(editor, container, context, options);
      return;
    }

    var component = context.component;
    var isBaseNode = context.mode === "base-node";
    // Exact values (px, numeric weights) are a Pro-tools affordance; Simple
    // mode keeps the friendly names only.
    var proMode = document.body.classList.contains("bld-mode-pro");
    var capabilities = context.capabilities || {
      content: false,
      attributes: [],
      multiple: false,
    };
    var style = component.getStyle() || {};
    var attrs = component.getAttributes() || {};
    var tag = (component.get("tagName") || "div").toLowerCase();
    var content = component.get("content") || "";
    // Only element children count: a lone textnode child IS the node's leaf
    // text (for example a saved title override), so text editing and quick
    // fixes must stay available for it.
    var hasChildren = false;
    component.components().each(function (child) {
      if (child.get("type") !== "textnode") hasChildren = true;
    });
    var binding = attrs["data-bld-bind"] || "";
    var identity = friendlyIdentity(component, context, isBaseNode, tag);

    var html = "";

    // Plain-language identity header: what the owner selected, where it lives,
    // and one way out ("Done").
    html += renderFriendlyIdentity(identity);

    if (isBaseNode) {
      html +=
        '<div class="fi-lock-note" role="note">' +
        '<i class="fa-solid fa-lock" aria-hidden="true"></i>' +
        "<div><strong>Part of your theme</strong>" +
        "<span>You can change its words and look, but it can't be removed.</span></div>" +
        "</div>";
    }

    function groupHead(key, label, icon, summary) {
      var helpButton = GROUP_HELP_TEXT[key]
        ? '<button type="button" class="fi-group__help" data-fi-help="' +
          key +
          '" aria-expanded="false" aria-label="What does ' +
          label +
          ' do?" title="What does this do?">?</button>' +
          '<p class="fi-group__help-text" data-fi-help-text="' +
          key +
          '" hidden></p>'
        : "";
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
        groupSummary(summary) +
        '<svg class="fi-group__chevron" viewBox="0 0 24 24" width="10" height="10" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8.59 16.59 13.17 12 8.59 7.41 10 6l6 6-6 6-1.41-1.41Z"/></svg>' +
        "</button>" +
        helpButton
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

    // Designer v2 (Phase 3.3) renames the tabs to Words / Look / Show or hide.
    function designerV2Shell() {
      var shell = document.getElementById("builderShell");
      return !!(shell && shell.classList.contains("bld-designer-v2"));
    }

    function tabButton(name, label, icon, ariaLabel) {
      return (
        '<button type="button" class="fi-tab' +
        (name === TAB ? " is-active" : "") +
        '" data-fi-tab-btn="' +
        name +
        '" role="tab" aria-selected="' +
        (name === TAB ? "true" : "false") +
        '"' +
        (ariaLabel ? ' aria-label="' + escapeHtml(ariaLabel) + '"' : "") +
        ">" +
        '<i class="fa-solid ' +
        (icon || "fa-circle") +
        '" aria-hidden="true"></i>' +
        '<span>' +
        label +
        "</span>" +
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

    // Component hierarchy breadcrumb trail: lets non-programmers click parent
    // card, column, row or section directly without struggling with thin borders.
    var breadcrumbs = collectComponentBreadcrumbs(component);
    if (breadcrumbs.length > 1) {
      html +=
        '<nav class="fi-breadcrumbs" aria-label="Selected element hierarchy">' +
        '<span class="fi-breadcrumbs__label">Inside</span>';
      breadcrumbs.forEach(function (crumb, idx) {
        var isCurrent = idx === breadcrumbs.length - 1;
        if (idx > 0) {
          html += '<span class="fi-breadcrumbs__sep" aria-hidden="true">\u203a</span>';
        }
        if (isCurrent) {
          html += '<span class="fi-breadcrumbs__item is-active" aria-current="location">' +
            escapeHtml(crumb.label) + '</span>';
        } else {
          html += '<button type="button" class="fi-breadcrumbs__item fi-breadcrumbs__btn" ' +
            'data-fi-action="select-crumb" data-crumb-cid="' + escapeHtml(crumb.cid) + '">' +
            escapeHtml(crumb.label) + '</button>';
        }
      });
      html += '</nav>';
    }

    if (context.multiple) {
      html +=
        '<div class="fi-note"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> This change applies to every matching item on this page.</div>';
    }
    if (attrs["data-bld-block-id"] === "smm-custom-html") {
      html +=
        '<div class="fi-note fi-note--info">' +
        '<i class="fa-solid fa-code" style="margin-right:4px;font-size:11px;"></i>' +
        "Advanced block: paste trusted embed codes or HTML snippets here. Standard scripts and dangerous tags are stripped for your site's safety." +
        "</div>";
    }

    // Shortcut: this element lives inside a section, offer its editor so the
    // background/layout controls are always reachable from inner elements.
    // The section wrapper itself already edits that section, so skip it there.
    var sectionAncestor = findSectionAncestor(component);
    var isCustomSectionRoot =
      attrs["data-bld-origin"] === "custom" && attrs["data-bld-type"] === "section";
    if (sectionAncestor && !isCustomSectionRoot) {
      var sectionLabel =
        sectionAncestor.getAttributes()["data-bld-label"] || "Page section";
      html +=
        '<button type="button" class="fi-section-link" data-fi-action="open-section-styles">' +
        '<i class="fa-solid fa-image" aria-hidden="true"></i>' +
        "<span>Edit the whole section" +
        '<small>Background, spacing and width for \u201c' +
        escapeHtml(sectionLabel) +
        "\u201d</small></span>" +
        '<i class="fa-solid fa-chevron-right fi-section-link__arrow" aria-hidden="true"></i>' +
        "</button>";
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
      labelInspectorControls(container);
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
      if (
        !isBaseNode ||
        (quickAllowedProperties &&
          quickAllowedProperties.indexOf("text-align") !== -1)
      ) {
        quickFixHtml +=
          '<button type="button" class="fi-quickfix" data-fi-action="quick-center">' +
          '<i class="fa-solid fa-align-center" aria-hidden="true"></i>' +
          "<span>Centre the text</span></button>";
      }
      if (
        !isBaseNode ||
        (quickAllowedProperties &&
          quickAllowedProperties.indexOf("font-weight") !== -1)
      ) {
        quickFixHtml +=
          '<button type="button" class="fi-quickfix" data-fi-action="quick-bold">' +
          '<i class="fa-solid fa-bold" aria-hidden="true"></i>' +
          "<span>Make the text bold</span></button>";
      }
    }
    if (quickFixHtml) {
      html +=
        '<div class="fi-quickfix-row"><span class="fi-quickfix-row__label">One-tap fixes<small>Try these first</small></span>' +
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
    if (contentTabExists) {
      tabButtons += tabButton(
        "content",
        identity.kind === "picture" ? "Picture" : "Words",
        "fa-pen-nib",
      );
    }
    tabButtons += tabButton(
      "design",
      designerV2Shell() ? "Look" : "Style",
      "fa-palette",
    );
    if (!isBaseNode) {
      tabButtons += tabButton(
        "showhide",
        designerV2Shell() ? "Show or hide" : "Devices",
        "fa-eye",
        "Show or hide on devices",
      );
    }
    var tabCount = (tabButtons.match(/data-fi-tab-btn/g) || []).length;
    if (tabCount > 1) {
      html += '<div class="fi-tabs" role="tablist">' + tabButtons + "</div>";
    }

    if (contentTabExists) {
      html +=
        '<div class="' +
        groupOpenClass("content") +
        '" data-fi-group="content"><h3 class="fi-group__title">' +
        groupHead(
          "content",
          identity.kind === "picture" ? "Picture" : "Words",
          "fa-pen",
          identity.snippet,
        ) +
        '</h3><div class="fi-group__body">' +
        '<p class="fi-group__intro">' +
        (identity.kind === "picture"
          ? "Choose the picture and describe it for visitors who cannot see it."
          : "Change what visitors read. Keep it short and helpful.") +
        "</p>";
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
            '<textarea class="fi-control" data-fi-action="content"' +
            (isBaseNode ? ' maxlength="2000"' : "") +
            ">" +
            escapeHtml(editableText) +
            "</textarea>" +
            (isBaseNode
              ? '<p class="fi-inline-tip"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Theme text is plain: symbols like &lt; and &gt; and HTML tags are not allowed. Up to 2000 characters.</p>'
              : '<p class="fi-inline-tip"><i class="fa-solid fa-lightbulb" aria-hidden="true"></i> Tip: you can also double-click this text on the page.</p>') +
            "</div>";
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
            var imageSrc = String(attrs.src || "");
            if (imageSrc) {
              html +=
                '<div class="fi-image-preview">' +
                '<img src="' +
                escapeHtml(imageSrc) +
                '" alt="' +
                escapeHtml(attrs.alt || "Current picture") +
                '">' +
                '<span class="fi-image-preview__label">Current picture</span>' +
                "</div>";
            }
            html +=
              '<div class="fi-row"><label class="fi-label">Or paste a picture address</label>' +
              '<input type="text" class="fi-control" data-fi-action="image-src" value="' +
              escapeHtml(attrs.src || "") +
              '" placeholder="https://...">' +
              '<div class="fi-help">Use this only if your picture is already online.</div>' +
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
          groupHead(
            "size",
            "Size and width",
            "fa-maximize",
            wMode === "full"
              ? "Full width"
              : wMode === "narrow"
                ? "Narrow column"
                : wMode === "custom"
                  ? "Custom size"
                  : "Auto",
          ) +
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

    // Group 3: Spacing (Padding and Margin). Gated by the base-node
    // capability whitelist so a locked theme element never shows sliders that
    // would write styles beyond its allowed_properties.
    var _showPadding = _allows("padding");
    var _showMargin = _allows("margin");
    if (_showPadding || _showMargin) {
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
        groupHead(
          "spacing",
          "Spacing",
          "fa-arrows-up-down-left-right",
          pSides.top || pSides.unit !== "px"
            ? pSides.top + " " + pSides.unit + " inside"
            : "Default gap",
        ) +
        '</h3><div class="fi-group__body">';

      if (_showPadding && _showMargin) {
        html +=
          '<div class="fi-preset-group" style="margin-bottom:12px;">' +
          '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Spacing presets</label>' +
          '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
          '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-spacing" data-preset-val="compact" style="flex:1;font-size:11px;padding:4px 8px;">Compact</button>' +
          '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-spacing" data-preset-val="comfortable" style="flex:1;font-size:11px;padding:4px 8px;">Comfortable</button>' +
          '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-spacing" data-preset-val="spacious" style="flex:1;font-size:11px;padding:4px 8px;">Spacious</button>' +
          "</div></div>";
      }

      if (_showPadding) {
        // Padding
        html +=
          '<div class="fi-sub"><div class="fi-sub__head">' +
          '<span class="fi-sub__title">Space inside <span class="fi-sub__hint">(padding - inside breathing room)</span></span>' +
          '<label class="fi-switch-row"><span class="fi-help">Link sides</span>' +
          '<input type="checkbox" class="fi-switch" data-fi-action="padding-linked"' +
          (pLinked ? " checked" : "") +
          "></label></div>" +
          sideSlider("padding", "Top", pSides.top) +
          sideSlider("padding", "Right", pSides.right) +
          sideSlider("padding", "Bottom", pSides.bottom) +
          sideSlider("padding", "Left", pSides.left) +
          unitSelect("padding", pSides.unit) +
          "</div>";
      }

      if (_showMargin) {
        // Margin
        html +=
          '<div class="fi-sub"><div class="fi-sub__head">' +
          '<span class="fi-sub__title">Space outside <span class="fi-sub__hint">(margin - outside spacing)</span></span>' +
          '<label class="fi-switch-row"><span class="fi-help">Link sides</span>' +
          '<input type="checkbox" class="fi-switch" data-fi-action="margin-linked"' +
          (mLinked ? " checked" : "") +
          "></label></div>" +
          sideSlider("margin", "Top", mSides.top) +
          sideSlider("margin", "Right", mSides.right) +
          sideSlider("margin", "Bottom", mSides.bottom) +
          sideSlider("margin", "Left", mSides.left) +
          unitSelect("margin", mSides.unit) +
          "</div>";
      }

      var _spacingResetProps = [
        _showPadding ? "padding" : "",
        _showMargin ? "margin" : "",
      ]
        .filter(Boolean)
        .join(",");
      if (_showPadding && _showMargin) {
        html += groupResetButton("spacing", "padding,margin") + "</div></div>";
      } else {
        html +=
          groupResetButton("spacing", _spacingResetProps) + "</div></div>";
      }
    }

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
        groupHead(
          "text",
          "Text style",
          "fa-font",
          (textSizeVal === "small"
            ? "Small"
            : textSizeVal === "xl"
              ? "Extra large"
              : textSizeVal === "large"
                ? "Large"
                : "Normal") +
            " \u00b7 " +
            (tAlign === "center"
              ? "Centred"
              : tAlign === "right"
                ? "Right aligned"
                : "Left aligned"),
        ) +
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
        '<div class="fi-row fi-pro-only"><label class="fi-label">Exact font size (px)</label>' +
        '<div class="fi-slider-row fi-slider-row--no-label">' +
        '<input type="range" min="10" max="72" step="1" class="fi-control fi-range" data-fi-action="font-size" value="' +
        fSize +
        '">' +
        '<input type="number" min="8" max="200" step="1" class="fi-control fi-number" data-fi-action="font-size" value="' +
        fSize +
        '">' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label">Text weight <span class="fi-label__hint">(text thickness)</span></label>' +
        '<select class="fi-control" data-fi-action="font-weight">' +
        '<option value="400"' +
        (fWeight == "400" ? " selected" : "") +
        ">Regular" +
        (proMode ? " 400" : "") +
        "</option>" +
        '<option value="500"' +
        (fWeight == "500" ? " selected" : "") +
        ">Medium" +
        (proMode ? " 500" : "") +
        "</option>" +
        '<option value="600"' +
        (fWeight == "600" ? " selected" : "") +
        ">Semibold" +
        (proMode ? " 600" : "") +
        "</option>" +
        '<option value="700"' +
        (fWeight == "700" ? " selected" : "") +
        ">Bold" +
        (proMode ? " 700" : "") +
        "</option>" +
        "</select></div>" +
        '<div class="fi-row"><label class="fi-label">Align text</label>' +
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
        '<div class="fi-row"><label class="fi-label">Text colour</label>' +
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
        '<div class="fi-row fi-pro-only"><label class="fi-label">Line spacing</label>' +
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
        groupHead(
          "background",
          "Background",
          "fa-fill-drip",
          isTrans ? "Transparent" : bgColor,
        ) +
        '</h3><div class="fi-group__body">' +
        (!isBaseNode
          ? '<div class="fi-preset-group" style="margin-bottom:12px;">' +
            '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Quick background styles</label>' +
            '<div class="fi-preset-pills" style="display:grid;grid-template-columns:repeat(2,1fr);gap:6px;margin-bottom:8px;">' +
            '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-card-style" data-preset-val="surface" aria-label="Apply the normal card surface" style="font-size:11px;padding:5px 8px;">Normal card</button>' +
            '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-card-style" data-preset-val="gradient" aria-label="Apply a deep gradient" style="font-size:11px;padding:5px 8px;">Gradient</button>' +
            '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-card-style" data-preset-val="minimal" aria-label="Apply a plain outline" style="font-size:11px;padding:5px 8px;">Outline only</button>' +
            '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-card-style" data-preset-val="accent" aria-label="Apply a brand accent edge" style="font-size:11px;padding:5px 8px;">Brand edge</button>' +
            "</div></div>"
          : "") +
        '<div class="fi-row"><label class="fi-label">Background colour</label>' +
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
        groupHead(
          "border",
          "Corners and outline",
          "fa-border-all",
          bRadius > 0 ? bRadius + "px rounded" : "Square corners",
        ) +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-preset-group" style="margin-bottom:12px;">' +
        '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Corner roundness</label>' +
        '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-corners" data-preset-val="square" style="flex:1;font-size:11px;padding:4px 8px;">Square</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-corners" data-preset-val="soft" style="flex:1;font-size:11px;padding:4px 8px;">Soft</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-corners" data-preset-val="round" style="flex:1;font-size:11px;padding:4px 8px;">Round</button>' +
        '</div></div>' +
        '<div class="fi-row"><label class="fi-label">Outline style</label>' +
        '<select class="fi-control" data-fi-action="border-style">' +
        '<option value="None"' +
        (bStyle === "None" ? " selected" : "") +
        ">No outline</option>" +
        '<option value="Solid"' +
        (bStyle === "Solid" ? " selected" : "") +
        ">Solid line</option>" +
        '<option value="Dashed"' +
        (bStyle === "Dashed" ? " selected" : "") +
        ">Dashed line</option>" +
        "</select></div>" +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Outline thickness</label>' +
        '<div class="fi-slider-row fi-slider-row--no-label">' +
        '<input type="range" min="0" max="10" step="1" class="fi-control fi-range" data-fi-action="border-width" value="' +
        bWidth +
        '">' +
        '<input type="number" min="0" max="60" step="1" class="fi-control fi-number" data-fi-action="border-width" value="' +
        bWidth +
        '">' +
        "</div></div>" +
        '<div class="fi-row"><label class="fi-label">Outline colour</label>' +
        '<div class="fi-color-row">' +
        '<input type="text" class="fi-control" data-fi-action="border-color" value="' +
        escapeHtml(bColor) +
        '" placeholder="#334155">' +
        '<input type="color" data-fi-action="border-color" value="' +
        (bColor.match(/^#[0-9a-fA-F]{6}$/) ? bColor : "#334155") +
        '">' +
        "</div></div>" +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Fine-tune roundness</label>' +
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
        groupHead(
          "shadow",
          "Shadow and depth",
          "fa-clone",
          currentShadow === "none" ? "Flat" : currentShadow,
        ) +
        '</h3><div class="fi-group__body">' +
        '<div class="fi-preset-group" style="margin-bottom:12px;">' +
        '<label class="fi-label" style="display:block;margin-bottom:6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:0.5px;">Shadow strength</label>' +
        '<div class="fi-preset-pills" style="display:flex;gap:6px;margin-bottom:8px;">' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-depth" data-preset-val="flat" style="flex:1;font-size:11px;padding:4px 8px;">Flat</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-depth" data-preset-val="soft" style="flex:1;font-size:11px;padding:4px 8px;">Soft</button>' +
        '<button type="button" class="fi-preset-pill tb-btn" data-fi-action="preset-depth" data-preset-val="raised" style="flex:1;font-size:11px;padding:4px 8px;">Raised</button>' +
        '</div></div>' +
        '<div class="fi-row fi-pro-only"><label class="fi-label">Shadow</label>' +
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
        groupHead(
          "visibility",
          "Show on devices",
          "fa-eye",
          hideDesktop || hideTablet || hideMobile
            ? "Hidden somewhere"
            : "All devices",
        ) +
        '</h3><div class="fi-group__body">' +
        '<p class="fi-group__intro">Choose where this item appears. Hidden versions stay safe in your draft.</p>' +
        '<div class="fi-device-grid">' +
        '<label class="fi-device-card">' +
        '<input type="checkbox" data-fi-action="visible-desktop"' +
        (!hideDesktop ? " checked" : "") +
        ">" +
        '<i class="fa-solid fa-display" aria-hidden="true"></i>' +
        "<span>Desktop<small>Laptops and large screens</small></span>" +
        "</label>" +
        '<label class="fi-device-card">' +
        '<input type="checkbox" data-fi-action="visible-tablet"' +
        (!hideTablet ? " checked" : "") +
        ">" +
        '<i class="fa-solid fa-tablet-screen-button" aria-hidden="true"></i>' +
        "<span>Tablet<small>Medium screens</small></span>" +
        "</label>" +
        '<label class="fi-device-card">' +
        '<input type="checkbox" data-fi-action="visible-mobile"' +
        (!hideMobile ? " checked" : "") +
        ">" +
        '<i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i>' +
        "<span>Phone<small>Small screens</small></span>" +
        "</label>" +
        "</div>" +
        '<div class="fi-help">Hidden items keep a dashed outline while you edit that device, so you can bring them back easily.</div>' +
        "</div></div>";
    }

    // Reset button & More style options toggle (Simple mode)
    if (!proMode) {
      var moreExpanded = container.classList.contains("fi-show-more");
      html +=
        '<div class="fi-group">' +
        '<button type="button" class="fi-more-options-btn" data-fi-action="toggle-more-options" aria-expanded="' +
        (moreExpanded ? "true" : "false") +
        '">' +
        '<i class="fa-solid fa-sliders" aria-hidden="true"></i> ' +
        "<span>" +
        (moreExpanded ? "Hide extra sliders" : "More style options (exact sliders)") +
        "</span></button></div>";
    }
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
    labelInspectorControls(container);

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
    // Plain Set on purpose: the collection is scanned during every flush
    // (WeakSet is not iterable, so Array.from() would always be empty).
    // Entries are removed on compositionend and whenever a control is
    // detached from the container.
    var composingControls = new Set();
    var TEXT_COMMIT_DELAY_MS = 120;

    var textControlOwners = new WeakMap();
    var pendingTextControls = new Set();

    function currentOwnerGeneration() {
      return typeof options.getCurrentPageGeneration === "function"
        ? options.getCurrentPageGeneration()
        : null;
    }

    function captureOwner() {
      return {
        model: selectedContext(editor).component,
        generation: currentOwnerGeneration(),
      };
    }

    function rememberTextOwner(control) {
      if (!textControlOwners.has(control)) {
        textControlOwners.set(control, captureOwner());
      }
      pendingTextControls.add(control);
    }

    function componentStillAttached(component) {
      var wrapper = editor.DomComponents.getWrapper();
      var cursor = component;

      while (cursor) {
        if (cursor === wrapper) return true;
        cursor = cursor.parent && cursor.parent();
      }

      return false;
    }

    function ownerIsStale(owner) {
      if (!owner || !owner.model) return true;
      if (!componentStillAttached(owner.model)) return true;
      if (owner.generation === null || owner.generation === undefined) {
        return false;
      }
      return owner.generation !== currentOwnerGeneration();
    }

    function ownerCanReceive(owner) {
      if (!owner || !owner.model) return false;
      if (!componentStillAttached(owner.model)) return false;
      if (owner.generation === null || owner.generation === undefined) {
        return true;
      }
      return owner.generation === currentOwnerGeneration();
    }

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

      if (composingControls.has(control)) return;

      // A delayed commit always writes to the captured owner, never to
      // whatever happens to be selected now.
      var owner = textControlOwners.get(control) || captureOwner();

      pendingTextControls.delete(control);
      textControlOwners.delete(control);

      if (ownerIsStale(owner)) return;

      var value = String(control.value || "");
      if (lastCommittedValues.get(control) === value) return;

      applyControl(
        editor,
        control,
        Object.assign({}, options, { editTarget: owner.model }),
      );

      lastCommittedValues.set(control, value);
    }

    function scheduleTextCommit(control) {
      rememberTextOwner(control);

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

    // After canvas undo/redo (Step 17): cancel pending delayed commits and
    // drop committed-value caches so a stale control can never write back
    // the value that undo just removed. Values re-render from the model.
    function resetCommittedCache() {
      Array.from(pendingTextControls).forEach(function (control) {
        var timer = textCommitTimers.get(control);
        if (timer) clearTimeout(timer);
        textCommitTimers.delete(control);
        pendingTextControls.delete(control);
        textControlOwners.delete(control);
        lastCommittedValues.delete(control);
        var fresh = container.querySelector(
          '[data-fi-action="' +
            control.getAttribute("data-fi-action") +
            '"]',
        );
        if (fresh) {
          fresh.value = control.value;
          lastCommittedValues.delete(fresh);
        }
      });
      if (typeof render === "function") {
        render();
      }
    }

    function markControlComposing(control) {
      composingControls.add(control);
      var pending = textCommitTimers.get(control);
      if (pending) {
        clearTimeout(pending);
        textCommitTimers.delete(control);
      }
    }

    function clearControlComposing(control) {
      composingControls.delete(control);
      // Synchronously commit the final composed value to its captured owner.
      commitTextControl(control);
      pendingTextControls.delete(control);
    }

    function hasAttachedComposingControl() {
      return Array.from(composingControls).some(function (control) {
        return container.contains(control);
      });
    }

    function controlIsComposing(control) {
      return composingControls.has(control);
    }

    // flushPending (Step 16): inspectors, save flows and page switches use
    // this to finish pending writes. Never throws; the caller decides.
    function flushPending() {
      // A composing control that was detached from the DOM (its inspector
      // was re-rendered mid-composition) can no longer receive composition
      // events. Treat its composition as finished so the captured owner
      // still receives the final value (audit Step 27 IME ownership).
      Array.from(composingControls).forEach(function (control) {
        if (!container.contains(control)) {
          composingControls.delete(control);
        }
      });
      if (hasAttachedComposingControl()) {
        return { ok: false, reason: "composing" };
      }
      Array.from(pendingTextControls).forEach(function (control) {
        commitTextControl(control);
      });
      return { ok: true };
    }

    function flushTextControls(requireCompositionFinished) {
      if (requireCompositionFinished) {
        var result = flushPending();
        if (!result.ok) {
          throw new Error(
            "Finish typing before saving or changing pages.",
          );
        }
        return;
      }

      Array.from(pendingTextControls).forEach(function (control) {
        commitTextControl(control);
      });
    }

    // Expose the same flush for editor-app flows (Step 12 page switching).
    if (options.exposeControls) {
      options.exposeControls({
        flushPending: flushPending,
      });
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
        rememberTextOwner(control);
        markControlComposing(control);
      }
    });

    container.addEventListener("compositionend", function (event) {
      var control = event.target.closest("[data-fi-action]");
      if (control && isDeferredTextControl(control)) {
        clearControlComposing(control);
        scheduleDockRefresh();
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
        if (!controlIsComposing(control)) {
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

        // Capture the target and page generation BEFORE awaiting the
        // upload: the completion must write to that element only, never to
        // whatever happens to be selected when the request resolves.
        var uploadOwner = captureOwner();
        var uploadAction = String(
          uploadInput.getAttribute("data-fi-upload") || "image-src",
        );

        window.builderUploadImage(chosenFile)
          .then(function (url) {
            if (!ownerCanReceive(uploadOwner)) {
              if (uploadMsg) {
                uploadMsg.className = "fi-inline-msg";
                uploadMsg.textContent = I18N.t(
                  "upload.libraryOnly",
                  "Picture uploaded. Select an element to use it.",
                );
              }
              return;
            }

            var ownerModel = uploadOwner.model;
            if (uploadAction === "section-bg-image") {
              var escapedUrl = String(url).replace(/["'()\\\s]/g, function (ch) {
                return "\\" + ch;
              });
              if (typeof ownerModel.addStyle === "function") {
                ownerModel.addStyle({
                  "background-image": "url('" + escapedUrl + "')",
                });
              }
            } else if (typeof ownerModel.addAttributes === "function") {
              ownerModel.addAttributes({ src: url });
            }

            // Write the fresh URL back into the visible field. editor-app
            // never passes options.editTarget, so gating on it left the
            // "Picture link" input showing the stale value even though the
            // canvas had updated.
            if (lastInspectorComponent === ownerModel) {
              setImageSourceValue(container, url);
            }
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

    container.addEventListener("keydown", function (event) {
      // The "Upload picture" control is a <label> wrapping a hidden file
      // input. A native click opens the picker, but Enter/Space on a
      // focusable label does nothing - keyboard users could never upload
      // (WCAG 2.1.1). Forward those keys to the file input.
      if (event.key !== "Enter" && event.key !== " " && event.key !== "Spacebar") {
        return;
      }
      var uploadLabel =
        event.target && event.target.closest
          ? event.target.closest("label.fi-upload-btn")
          : null;
      if (!uploadLabel) return;
      var fileInput = uploadLabel.querySelector("[data-fi-upload]");
      if (!fileInput) return;
      event.preventDefault();
      fileInput.click();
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
        if (ACTIVE_TAB === "content") {
          OPEN_GROUPS.content = true;
        } else if (ACTIVE_TAB === "showhide") {
          OPEN_GROUPS.visibility = true;
        } else {
          // The Style tab lands on the two everyday choices: spacing first,
          // then how the words look. Sections land on their background.
          var styleSelection = editor.getSelected ? editor.getSelected() : null;
          var styleAttrs =
            styleSelection && styleSelection.getAttributes
              ? styleSelection.getAttributes()
              : {};
          OPEN_GROUPS.spacing = true;
          if (styleAttrs["data-bld-type"] === "section") {
            OPEN_GROUPS.background = true;
          } else {
            OPEN_GROUPS.text = true;
          }
        }
        renderInspector(editor, container, options);
        openFirstVisibleGroup();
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
            // Do not commit an empty value here: it would re-render the
            // inspector and snap the link kind back before the owner types.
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
        if (control.getAttribute("data-fi-action") === "toggle-more-options") {
          var nowMore = container.classList.toggle("fi-show-more");
          control.setAttribute("aria-expanded", nowMore ? "true" : "false");
          var span = control.querySelector("span");
          if (span) {
            span.textContent = nowMore
              ? "Hide extra sliders"
              : "More style options (exact sliders)";
          }
          return;
        }
        if (control.getAttribute("data-fi-action") === "preset-card-style") {
          _cardStylePreviewSnapshot = null;
        }
        if (control.getAttribute("data-fi-action") === "select-crumb") {
          var targetCid = control.getAttribute("data-crumb-cid");
          if (targetCid && editor) {
            var allComps = editor.DomComponents.getWrapper().find("*");
            allComps.unshift(editor.DomComponents.getWrapper());
            for (var ci = 0; ci < allComps.length; ci++) {
              if (allComps[ci].cid === targetCid) {
                editor.select(allComps[ci]);
                window.setTimeout(function () {
                  renderInspector(editor, container, options);
                  updateModalTarget();
                }, 60);
                break;
              }
            }
          }
          return;
        }
        if (
          control.getAttribute("data-fi-action") === "open-section-styles"
        ) {
          var section = findSectionAncestor(editor.getSelected());
          if (section) {
            editor.select(section);
            window.setTimeout(function () {
              renderInspector(editor, container, options);
              updateModalTarget();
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
            }, 80);
          }
          return;
        }
        applyControl(editor, control, options);
        renderInspector(editor, container, options);
        return;
      }
      var helpToggle = event.target.closest("[data-fi-help]");
      if (helpToggle) {
        var helpKey = helpToggle.getAttribute("data-fi-help");
        var helpText = container.querySelector(
          '[data-fi-help-text="' + helpKey + '"]',
        );
        if (helpText) {
          var willShow = helpText.hidden;
          helpText.hidden = !willShow;
          if (willShow) {
            helpText.textContent = GROUP_HELP_TEXT[helpKey] || "";
          }
          helpToggle.classList.toggle("is-open", willShow);
          helpToggle.setAttribute(
            "aria-expanded",
            willShow ? "true" : "false",
          );
        }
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

    var _cardStylePreviewSnapshot = null;

    container.addEventListener("mouseover", function (event) {
      var pill =
        event.target && event.target.closest
          ? event.target.closest('button[data-fi-action="preset-card-style"]')
          : null;
      if (!pill) return;
      var ctx = selectedContext(editor);
      if (!ctx.component || ctx.mode === "base-node") return;
      if (!_cardStylePreviewSnapshot || _cardStylePreviewSnapshot.component !== ctx.component) {
        _cardStylePreviewSnapshot = {
          component: ctx.component,
          style: Object.assign({}, ctx.component.getStyle() || {}),
        };
      }
      var csVal = pill.getAttribute("data-preset-val") || "surface";
      var next = Object.assign({}, _cardStylePreviewSnapshot.style);
      if (csVal === "gradient") {
        next.background = "linear-gradient(135deg, #172554 0%, #312e81 55%, #4338ca 100%)";
        next["background-color"] = "#1e1b4b";
        next["border-style"] = "solid";
        next["border-width"] = "1px";
        next["border-color"] = "rgba(165, 180, 252, 0.35)";
        next["box-shadow"] = SHADOWS.medium;
      } else if (csVal === "minimal") {
        next.background = "transparent";
        next["background-color"] = "transparent";
        next["border-style"] = "solid";
        next["border-width"] = "1px";
        next["border-color"] = "var(--border-color, var(--smm-border, #334155))";
        next["box-shadow"] = "none";
      } else if (csVal === "accent") {
        next.background = "var(--card-bg, var(--smm-surface, #111827))";
        next["background-color"] = "#111827";
        next["border-style"] = "solid";
        next["border-width"] = "2px";
        next["border-color"] = "var(--primary-color, var(--smm-primary, #6366f1))";
        next["box-shadow"] = SHADOWS.soft;
      } else {
        next.background = "var(--card-bg, var(--smm-surface, #111827))";
        next["background-color"] = "#111827";
        next["border-style"] = "solid";
        next["border-width"] = "1px";
        next["border-color"] = "var(--border-color, var(--smm-border, #334155))";
        next["box-shadow"] = SHADOWS.soft;
      }
      ctx.component.setStyle(next);
    });

    container.addEventListener("mouseout", function (event) {
      var pill =
        event.target && event.target.closest
          ? event.target.closest('button[data-fi-action="preset-card-style"]')
          : null;
      if (!pill || !_cardStylePreviewSnapshot) return;
      var related = event.relatedTarget;
      if (related && pill.contains(related)) return;
      var snap = _cardStylePreviewSnapshot;
      _cardStylePreviewSnapshot = null;
      if (snap.component && typeof snap.component.setStyle === "function") {
        snap.component.setStyle(Object.assign({}, snap.style));
      }
    });

    var lastInspectorComponent = null;
    var dockRefreshFrame = null;

    function updateModalTarget() {
      var context = selectedContext(editor);
      editor.trigger("smm:inspector-context", {
        mode: context.mode,
        multiple: context.multiple === true
      });
      var title = document.getElementById("inspectorTitle");
      var target = document.getElementById("inspectorTarget");
      var help = document.getElementById("selectionHelp");
      var description = document.getElementById("inspectorDescription");
      var selected = context.component;

      if (title) {
        if (!selected) {
          title.textContent = "Edit your page";
        } else if (context.mode === "section") {
          title.textContent = "Edit section";
        } else {
          var selectedTag = (selected.get("tagName") || "div").toLowerCase();
          var selectedIsBase =
            context.mode === "base-node" ||
            context.mode === "base-unregistered";
          var selectedKind = friendlyKindFor(
            selected,
            selectedTag,
            selectedIsBase,
          );
          var selectedType =
            FRIENDLY_TYPES[selectedKind] || FRIENDLY_TYPES.element;
          title.textContent = "Edit " + selectedType.label.toLowerCase();
        }
      }

      if (target) {
        target.textContent = selected ? "Selected" : "Nothing selected";
      }

      if (description) {
        var guidedShell = document.getElementById("builderShell");
        var guidedMode = guidedShell && guidedShell.classList.contains("bld-guided");
        description.textContent = guidedMode
          ? (selected ? "Edit here and check the result in the page preview." :
              "Choose an item in the preview or find a section below.")
          : (selected
              ? "Changes appear on the page as you type. Nothing is public until you save and go live."
              : "Pick something on the page and its friendly edit tools appear here.");
      }

      if (help) help.hidden = Boolean(selected);
    }

    function openFirstVisibleGroup() {
      var groups = Array.from(
        container.querySelectorAll(".fi-group[data-fi-group]"),
      ).filter(function (group) {
        return !group.classList.contains("is-tab-hidden");
      });

      if (groups.some(function (group) {
        return group.classList.contains("is-open");
      })) {
        return;
      }

      // Land on the most useful group for the active tab instead of whichever
      // technical group happens to be first in the DOM. Use the rendered
      // active tab: renderInspector may have switched away from ACTIVE_TAB
      // when the current element has no content controls.
      var activeTabButton = container.querySelector(".fi-tab.is-active");
      var effectiveTab = activeTabButton
        ? activeTabButton.getAttribute("data-fi-tab-btn") || ACTIVE_TAB
        : ACTIVE_TAB;
      var selectedNow = editor.getSelected ? editor.getSelected() : null;
      var selectedAttrs =
        selectedNow && selectedNow.getAttributes
          ? selectedNow.getAttributes()
          : {};
      var sectionSelected = selectedAttrs["data-bld-type"] === "section";
      var preference =
        effectiveTab === "content"
          ? ["content", "spacing", "text"]
          : effectiveTab === "showhide"
            ? ["visibility"]
            : sectionSelected
              ? ["background", "spacing", "text"]
              : ["spacing", "text", "size"];
      var target = null;
      preference.some(function (key) {
        for (var i = 0; i < groups.length; i += 1) {
          if (groups[i].getAttribute("data-fi-group") === key) {
            target = groups[i];
            return true;
          }
        }
        return false;
      });
      if (!target) target = groups[0];
      if (!target) return;

      var key = target.getAttribute("data-fi-group");
      OPEN_GROUPS[key] = true;
      target.classList.add("is-open");

      var toggle = target.querySelector("[data-fi-group-toggle]");
      if (toggle) toggle.setAttribute("aria-expanded", "true");
    }

    function syncDockedInspector(forceRender) {
      flushTextControls(false);

      var context = selectedContext(editor);
      var changed = context.component !== lastInspectorComponent;

      if (changed) {
        ACTIVE_TAB = "content";
        OPEN_GROUPS = {};
        lastInspectorComponent = context.component;
      }

      updateModalTarget();

      if (forceRender || changed) {
        renderInspector(editor, container, options);
        openFirstVisibleGroup();
      } else {
        render();
      }
    }

    function scheduleDockRefresh() {
      if (dockRefreshFrame !== null) return;

      dockRefreshFrame = requestAnimationFrame(function () {
        dockRefreshFrame = null;
        syncDockedInspector(false);
      });
    }

    editor.on("component:selected", function () {
      syncDockedInspector(true);
    });

    editor.on("component:deselected component:remove", function () {
      scheduleDockRefresh();
    });

    editor.on("component:update style:update undo redo", function () {
      scheduleDockRefresh();
    });

    editor.on("smm:commit-inspector", function () {
      flushTextControls(true);
    });

    editor.on("smm:canvas-history", function () {
      resetCommittedCache();
    });

    editor.on("smm:page-changed", function () {
      flushTextControls(false);
      lastInspectorComponent = null;
    });

    editor.on("smm:page-loaded", function () {
      lastInspectorComponent = null;
      syncDockedInspector(true);
    });

    editor.on("smm:focus-edit-panel", function () {
      syncDockedInspector(true);
      var firstControl = container.querySelector(
        ".fi-group.is-open:not(.is-tab-hidden) " +
        "input:not([type='hidden']), " +
        ".fi-group.is-open:not(.is-tab-hidden) textarea, " +
        ".fi-group.is-open:not(.is-tab-hidden) select",
      );
      if (firstControl) firstControl.focus();
    });

    syncDockedInspector(true);

    window.refreshFriendlyInspector = function () {
      syncDockedInspector(false);
    };

    editor.on("destroy", function () {
      if (dockRefreshFrame !== null) {
        cancelAnimationFrame(dockRefreshFrame);
      }
      pendingTextControls.forEach(function (control) {
        var timer = textCommitTimers.get(control);
        if (timer) clearTimeout(timer);
      });
      pendingTextControls.clear();
    });
  };
})();
