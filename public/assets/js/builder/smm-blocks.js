/**
 * SMM-Specific GrapesJS Block Library
 * Registers all SMM panel dashboard components as GrapesJS blocks.
 * Usage: window.smmBlocksPlugin(editor, opts)
 */
window.smmBlocksPlugin = function (editor, opts) {
  opts = Object.assign({}, opts);

  var withPreviewMutation =
    typeof opts.withPreviewMutation === "function"
      ? opts.withPreviewMutation
      : function (callback) {
          callback();
        };

  var bm = editor.BlockManager;
  var dc = editor.DomComponents;

  var DISABLED_TRANSACTION_BLOCKS = Object.freeze({
    "quick-order-form": true,
    "mass-order-textarea": true,
    "template-neworder-form": true,
    "template-login-page": true,
    "template-signup-page": true,
    "template-orders-page": true,
    "template-api-page": true,
    "template-addfunds-page": true,
    "template-tickets-page": true,
    "template-affiliates-page": true,
    "template-child-panels-page": true,
  });

  function normalizeBlockStyles(component) {
    if (Array.isArray(component)) {
      var arrayChanged = false;
      var children = component.map(function (child) {
        var normalized = normalizeBlockStyles(child);
        if (normalized !== child) arrayChanged = true;
        return normalized;
      });
      return arrayChanged ? children : component;
    }
    if (!component || typeof component !== "object") return component;
    var result = component;
    if (typeof component.style === "string") {
      // GrapesJS component JSON expects a style map. Use the browser's CSS
      // parser so gradients, URLs and semicolons inside values stay intact.
      var declaration = document.createElement("span").style;
      declaration.cssText = component.style;
      var style = {};
      for (var i = 0; i < declaration.length; i++) {
        var property = declaration.item(i);
        style[property] = declaration.getPropertyValue(property) +
          (declaration.getPropertyPriority(property) ? " !important" : "");
      }
      result = Object.assign({}, component, { style: style });
    }
    if (component.components) {
      var normalizedChildren = normalizeBlockStyles(component.components);
      if (normalizedChildren !== component.components) {
        if (result === component) result = Object.assign({}, component);
        result.components = normalizedChildren;
      }
    }
    if (result.style && typeof result.style === "object") {
      var columns = result.style["grid-template-columns"];
      if (/^repeat\([34],\s*1fr\)$/.test(columns || "")) {
        result = Object.assign({}, result, { style: Object.assign({}, result.style, {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 200px), 1fr))"
        }) });
      }
    }
    return result;
  }

  function addBuilderBlock(blockId, definition) {
    if (DISABLED_TRANSACTION_BLOCKS[blockId]) {
      return null;
    }
    definition = definition || {};
    var existingAttrs = definition.attributes || {};
    definition.attributes = Object.assign({}, existingAttrs, {
      "data-id": blockId,
    });
    definition.content = normalizeBlockStyles(definition.content);
    return bm.add(blockId, definition);
  }

  // Stamp every registered block with a data-id attribute before the
  // BlockManager renders its DOM. GrapesJS copies a block's "attributes"
  // property onto the rendered .gjs-block element, which lets the page
  // policy (applyPageBlockRestrictions) and click-to-add resolve a DOM
  // block element back to its block model.
  function stampBlockDataIds() {
    bm.getAll().each(function (block) {
      var content = block.get("content");
      var normalized = normalizeBlockStyles(content);
      if (normalized && typeof normalized === "object" && !Array.isArray(normalized)) {
        normalized = Object.assign({}, normalized, { attributes: Object.assign({}, normalized.attributes || {}, {
          "data-bld-block-id": block.get("id")
        }) });
      }
      if (normalized !== content) block.set("content", normalized);
      var blockAttributes = block.get("attributes") || {};
      if (blockAttributes["data-id"]) return;
      block.set(
        "attributes",
        Object.assign({}, blockAttributes, { "data-id": block.get("id") }),
      );
    });

    if (window.ThemeBuilderSectionLibrary) {
      window.ThemeBuilderSectionLibrary.decorate(editor);
    }
  }

  /* =========================================================
     BLD-SECTION: A droppable container that represents an
     editable section of the page. When the builder loads a
     page preview, the top-level elements are automatically
     wrapped in bld-section components. This allows blocks to
     be dropped into specific sections rather than the root.
  ========================================================= */
  dc.addType("bld-section", {
    isComponent: function (el) {
      if (
        el &&
        el.getAttribute &&
        el.getAttribute("data-bld-type") === "section"
      ) {
        return { type: "bld-section" };
      }
      return false;
    },
    model: {
      defaults: {
        tagName: "div",
        droppable: true,
        draggable: false,
        copyable: false,
        removable: false,
        layerable: true,
        highlightable: true,
        selectable: true,
        hoverable: true,
        traits: [
          { type: "text", name: "data-bld-label", label: "Section Label" },
        ],
        attributes: { "data-bld-type": "section" },
      },
      init: function () {
        this.on("change:attributes:data-bld-label", this.onLabelChange);
        var label = this.getAttributes()["data-bld-label"] || "Section";
        this.set("custom-name", label);
      },
      onLabelChange: function () {
        var label = this.getAttributes()["data-bld-label"] || "Section";
        this.set("custom-name", label);
        var view = this.view;
        if (view && view.el) {
          view.el.setAttribute("data-bld-label", label);
        }
      },
      toHTML: function () {
        this.addAttributes({ "data-bld-type": "section" });
        return this.constructor.__super__.toHTML.apply(this, arguments);
      },
    },
    view: {
      onRender: function () {
        var label = this.model.getAttributes()["data-bld-label"] || "Section";
        this.el.setAttribute("data-bld-label", label);
        this.el.style.position = "relative";
        this.el.style.minHeight = "40px";
      },
    },
  });

  bm.add("bld-section", {
    label: "Section",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0f9ff"/><rect x="2" y="4" width="20" height="16" rx="2" fill="none" stroke="#0ea5e9" stroke-width="1.5" stroke-dasharray="3 2"/><line x1="2" y1="10" x2="22" y2="10" stroke="#0ea5e9" stroke-width="1" stroke-dasharray="3 2"/></svg>',
    content: {
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-gjs-type": "bld-section",
      },
      droppable: true,
      style: {
        width: "100%",
        "min-height": "120px",
        padding: "clamp(24px, 4vw, 40px)",
        "box-sizing": "border-box",
        border: "1px solid var(--border-color, var(--smm-border, #334155))",
        "border-radius": "20px",
        background: "var(--card-bg, var(--smm-surface, #111827))",
        display: "flex",
        "flex-direction": "column",
        gap: "12px",
      },
      components: [
        {
          tagName: "h3",
          style:
            "font-size:20px;font-weight:700;color:var(--text-primary, var(--smm-text, #f1f5f9));margin:0;line-height:1.3",
          content: "New section container",
        },
        {
          tagName: "p",
          style:
            "font-size:15px;color:#94a3b8;margin:0;line-height:1.65;max-width:68ch",
          content:
            "Click to edit this heading and text, or drag more elements into this section.",
        },
      ],
    },
  });

  /* =========================================================
     HERO SECTION — Full-width banner with heading, subtext, CTA
  ========================================================= */
  dc.addType("hero-section", {
    model: {
      defaults: {
        tagName: "section",
        droppable: true,
        traits: [
          {
            type: "text",
            name: "heading",
            label: "Heading",
            default: "Welcome to Our SMM Panel",
            changeProp: 1,
          },
          {
            type: "text",
            name: "subtext",
            label: "Subtext",
            default: "Boost your social media presence with real engagement.",
            changeProp: 1,
          },
          {
            type: "text",
            name: "cta_text",
            label: "CTA Text",
            default: "Get Started",
            changeProp: 1,
          },
          {
            type: "text",
            name: "cta_url",
            label: "CTA URL",
            default: "#",
            changeProp: 1,
          },
        ],
      },
    },
  });

  bm.add("hero-section", {
    label: "Hero Section",
    category: "Marketing",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ede9fe"/><rect x="2" y="4" width="20" height="16" rx="3" fill="#4f46e5"/><rect x="5" y="7" width="14" height="3" rx="1" fill="#fff" opacity=".8"/><rect x="7" y="12" width="10" height="2" rx="1" fill="#fff" opacity=".5"/></svg>',
    content: {
      type: "hero-section",
      attributes: { "data-gjs-type": "hero-section" },
      style:
        "background:linear-gradient(135deg,#4f46e5,#7c3aed);padding:60px 40px;text-align:center;border-radius:0",
      components: [
        {
          tagName: "h1",
          style: "font-size:36px;font-weight:700;color:#fff;margin:0 0 12px",
          content: "Welcome to Our SMM Panel",
        },
        {
          tagName: "p",
          style:
            "font-size:16px;color:rgba(255,255,255,.85);margin:0 0 24px;max-width:500px;margin-left:auto;margin-right:auto",
          content: "Boost your social media presence with real engagement.",
        },
        {
          tagName: "a",
          attributes: { href: "#" },
          style:
            "display:inline-block;background:#0a0a0a;color:#818cf8;padding:12px 28px;border-radius:8px;font-weight:600;font-size:15px;text-decoration:none",
          content: "Get Started",
        },
      ],
    },
  });

  /* =========================================================
     FEATURE CARDS ROW — 3 cards with icon, title, description
  ========================================================= */
  dc.addType("feature-cards-row", {
    model: {
      defaults: {
        tagName: "div",
        droppable: true,
        traits: [
          {
            type: "text",
            name: "title_1",
            label: "Card 1 Title",
            default: "Fast Delivery",
          },
          {
            type: "text",
            name: "desc_1",
            label: "Card 1 Desc",
            default: "Orders start within minutes.",
          },
          {
            type: "text",
            name: "title_2",
            label: "Card 2 Title",
            default: "Secure Payments",
          },
          {
            type: "text",
            name: "desc_2",
            label: "Card 2 Desc",
            default: "Your data is always protected.",
          },
          {
            type: "text",
            name: "title_3",
            label: "Card 3 Title",
            default: "24/7 Support",
          },
          {
            type: "text",
            name: "desc_3",
            label: "Card 3 Desc",
            default: "We're here to help anytime.",
          },
        ],
      },
    },
  });

  bm.add("feature-cards-row", {
    label: "Feature Cards",
    category: "Marketing",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#dbeafe"/><rect x="2" y="3" width="6" height="18" rx="2" fill="#3b82f6" opacity=".5"/><rect x="9" y="3" width="6" height="18" rx="2" fill="#3b82f6" opacity=".5"/><rect x="16" y="3" width="6" height="18" rx="2" fill="#3b82f6" opacity=".5"/></svg>',
    content: {
      type: "feature-cards-row",
      attributes: { "data-gjs-type": "feature-cards-row" },
      style:
        "display:grid;grid-template-columns:repeat(3,1fr);gap:20px;padding:0",
      components: [
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:24px;text-align:center",
          components: [
            {
              tagName: "div",
              style: "font-size:32px;margin-bottom:12px",
              content: "⚡",
            },
            {
              tagName: "h4",
              style:
                "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 8px",
              content: "Fast Delivery",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0",
              content: "Orders start within minutes.",
            },
          ],
        },
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:24px;text-align:center",
          components: [
            {
              tagName: "div",
              style: "font-size:32px;margin-bottom:12px",
              content: "🔒",
            },
            {
              tagName: "h4",
              style:
                "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 8px",
              content: "Secure Payments",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0",
              content: "Your data is always protected.",
            },
          ],
        },
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:24px;text-align:center",
          components: [
            {
              tagName: "div",
              style: "font-size:32px;margin-bottom:12px",
              content: "💬",
            },
            {
              tagName: "h4",
              style:
                "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 8px",
              content: "24/7 Support",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0",
              content: "We're here to help anytime.",
            },
          ],
        },
      ],
    },
  });

  /* =========================================================
     PRE-BUILT PAGE TEMPLATES — drop a complete section for
     any common SMM panel page. Each template includes the
     typical blocks and arrangement for that page.
  ========================================================= */

  // Template: Dashboard Hero Section (stats row + welcome)
  bm.add("template-dashboard-hero", {
    label: "Dashboard Hero",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#e0e7ff"/><rect x="3" y="3" width="7" height="7" rx="2" fill="#4f46e5" opacity=".6"/><rect x="12" y="3" width="7" height="7" rx="2" fill="#4f46e5" opacity=".4"/><rect x="3" y="12" width="7" height="7" rx="2" fill="#4f46e5" opacity=".4"/><rect x="12" y="12" width="7" height="7" rx="2" fill="#4f46e5" opacity=".3"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Dashboard Hero",
      },
      components: [
        {
          tagName: "div",
          style:
            "display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:16px;margin-bottom:20px",
          components: [
            {
              type: "balance-widget",
              attributes: { "data-gjs-type": "balance-widget" },
              style:
                "background:var(--card-bg, var(--smm-surface, #111827));border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:16px;box-shadow:0 8px 24px rgba(0,0,0,.16);padding:22px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px",
                  content: "YOUR BALANCE",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:30px;font-weight:750;color:#818cf8;margin:0;line-height:1.15",
                  content: "$0.00",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#94a3b8;margin:8px 0 0",
                  content: "Available funds",
                },
              ],
            },
            {
              type: "total-spent-card",
              attributes: { "data-gjs-type": "total-spent-card" },
              style:
                "background:var(--card-bg, var(--smm-surface, #111827));border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:16px;box-shadow:0 8px 24px rgba(0,0,0,.16);padding:22px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px",
                  content: "TOTAL SPENT",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:30px;font-weight:750;color:#f472b6;margin:0;line-height:1.15",
                  content: "$0.00",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#94a3b8;margin:8px 0 0",
                  content: "All time",
                },
              ],
            },
            {
              type: "active-orders-card",
              attributes: { "data-gjs-type": "active-orders-card" },
              style:
                "background:var(--card-bg, var(--smm-surface, #111827));border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:16px;box-shadow:0 8px 24px rgba(0,0,0,.16);padding:22px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px",
                  content: "ACTIVE ORDERS",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:30px;font-weight:750;color:#34d399;margin:0;line-height:1.15",
                  content: "0",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#94a3b8;margin:8px 0 0",
                  content: "In progress",
                },
              ],
            },
            {
              type: "total-orders-card",
              attributes: { "data-gjs-type": "total-orders-card" },
              style:
                "background:var(--card-bg, var(--smm-surface, #111827));border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:16px;box-shadow:0 8px 24px rgba(0,0,0,.16);padding:22px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px",
                  content: "TOTAL ORDERS",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:30px;font-weight:750;color:#38bdf8;margin:0;line-height:1.15",
                  content: "0",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#94a3b8;margin:8px 0 0",
                  content: "Lifetime",
                },
              ],
            },
          ],
        },
        {
          type: "announcement-banner",
          attributes: { "data-gjs-type": "announcement-banner" },
          style:
            "background:linear-gradient(135deg,#312e81 0%,#4f46e5 55%,#7c3aed 100%);border:1px solid rgba(165,180,252,0.3);border-radius:18px;padding:28px 32px;color:#fff;margin-bottom:20px",
          components: [
            {
              tagName: "h3",
              style: "font-size:22px;font-weight:750;margin:0 0 8px;color:#fff",
              content: "Welcome back to your dashboard",
            },
            {
              tagName: "p",
              style:
                "font-size:15px;color:rgba(255,255,255,.88);margin:0 0 18px;line-height:1.6",
              content:
                "Check your live balance, track active deliveries, or start a new order in seconds.",
            },
            {
              tagName: "a",
              attributes: { href: "/services" },
              style:
                "display:inline-block;background:#ffffff;color:#1e1b4b;padding:11px 24px;border-radius:10px;font-weight:700;font-size:14px;text-decoration:none",
              content: "Explore services",
            },
          ],
        },
      ],
    },
  });

  // Template: New Order Form Section
  addBuilderBlock("template-neworder-form", {
    label: "New Order Form",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ede9fe"/><rect x="3" y="4" width="18" height="3" rx="1.5" fill="#7c3aed"/><rect x="3" y="9" width="13" height="3" rx="1.5" fill="#7c3aed" opacity=".5"/><rect x="3" y="14" width="18" height="3" rx="1.5" fill="#7c3aed" opacity=".5"/><rect x="3" y="19" width="8" height="3" rx="1.5" fill="#7c3aed" opacity=".3"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "New Order Form",
      },
      style: "max-width:600px;margin:0 auto",
      components: [
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:28px",
          components: [
            {
              tagName: "h2",
              style:
                "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 4px",
              content: "Place New Order",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0 0 20px",
              content: "Fill in the details below to submit your order.",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Service",
            },
            {
              tagName: "select",
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;background:#0a0a0a;margin-bottom:16px;box-sizing:border-box",
              components: [
                { tagName: "option", content: "Select a service..." },
              ],
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Link",
            },
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "https://..." },
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Quantity",
            },
            {
              tagName: "input",
              attributes: { type: "number", min: "1", value: "1000" },
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:20px;box-sizing:border-box",
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:12px;background:#4f46e5;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer",
              content: "Submit Order",
            },
          ],
        },
      ],
    },
  });

  // Template: Services Grid Section
  bm.add("template-services-grid", {
    label: "Services Grid",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#d1fae5"/><rect x="3" y="3" width="8" height="8" rx="2" fill="#10b981" opacity=".5"/><rect x="13" y="3" width="8" height="8" rx="2" fill="#10b981" opacity=".4"/><rect x="3" y="13" width="8" height="8" rx="2" fill="#10b981" opacity=".4"/><rect x="13" y="13" width="8" height="8" rx="2" fill="#10b981" opacity=".3"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Services Grid",
      },
      components: [
        {
          tagName: "h2",
          style: "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 16px",
          content: "Our Services",
        },
        {
          tagName: "div",
          style: "display:grid;grid-template-columns:repeat(3,1fr);gap:16px",
          components: [
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;text-align:center",
              components: [
                {
                  tagName: "div",
                  style: "font-size:28px;margin-bottom:8px",
                  content: "📱",
                },
                {
                  tagName: "h4",
                  style:
                    "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
                  content: "Instagram Likes",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#64748b;margin:0",
                  content: "From $1.50 / 1k",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;text-align:center",
              components: [
                {
                  tagName: "div",
                  style: "font-size:28px;margin-bottom:8px",
                  content: "🎵",
                },
                {
                  tagName: "h4",
                  style:
                    "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
                  content: "TikTok Followers",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#64748b;margin:0",
                  content: "From $2.00 / 1k",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;text-align:center",
              components: [
                {
                  tagName: "div",
                  style: "font-size:28px;margin-bottom:8px",
                  content: "▶️",
                },
                {
                  tagName: "h4",
                  style:
                    "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
                  content: "YouTube Views",
                },
                {
                  tagName: "p",
                  style: "font-size:13px;color:#64748b;margin:0",
                  content: "From $1.00 / 1k",
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: FAQ Accordion Section
  bm.add("template-faq-section", {
    label: "FAQ Section",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef9c3"/><rect x="3" y="4" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".5"/><rect x="3" y="9" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".4"/><rect x="3" y="14" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".3"/><rect x="3" y="19" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".2"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "FAQ Section",
      },
      style: "max-width:700px;margin:0 auto",
      components: [
        {
          tagName: "h2",
          style:
            "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 16px;text-align:center",
          content: "Frequently Asked Questions",
        },
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.06);padding:16px 20px;margin-bottom:10px;border-left:4px solid #4f46e5",
          components: [
            {
              tagName: "h4",
              style:
                "font-size:15px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
              content: "How long does delivery take?",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0",
              content:
                "Most orders start within minutes of payment confirmation.",
            },
          ],
        },
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.06);padding:16px 20px;margin-bottom:10px;border-left:4px solid #4f46e5",
          components: [
            {
              tagName: "h4",
              style:
                "font-size:15px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
              content: "Are services safe to use?",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0",
              content: "Yes, all our methods are tested and account-safe.",
            },
          ],
        },
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.06);padding:16px 20px;margin-bottom:10px;border-left:4px solid #4f46e5",
          components: [
            {
              tagName: "h4",
              style:
                "font-size:15px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
              content: "What if my order fails?",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0",
              content: "Request a refill or refund from your orders page.",
            },
          ],
        },
      ],
    },
  });

  // Template: Pricing Table Section
  bm.add("template-pricing-table", {
    label: "Pricing Table",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fce7f3"/><rect x="2" y="4" width="9" height="16" rx="3" fill="#ec4899" opacity=".4"/><rect x="13" y="6" width="9" height="16" rx="3" fill="#ec4899" opacity=".3"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Pricing Table",
      },
      components: [
        {
          tagName: "h2",
          style:
            "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 6px;text-align:center",
          content: "Choose Your Plan",
        },
        {
          tagName: "p",
          style:
            "font-size:13px;color:#64748b;margin:0 0 24px;text-align:center",
          content: "Select the package that fits your needs",
        },
        {
          tagName: "div",
          style: "display:grid;grid-template-columns:repeat(3,1fr);gap:20px",
          components: [
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:28px 24px;text-align:center;border:2px solid #1e293b",
              components: [
                {
                  tagName: "h4",
                  style:
                    "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
                  content: "Starter",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:28px;font-weight:700;color:#818cf8;margin:0 0 12px",
                  content: "$9.99",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:0 0 16px",
                  content: "per month",
                },
                {
                  tagName: "ul",
                  style:
                    "list-style:none;padding:0;margin:0 0 20px;text-align:left",
                  components: [
                    {
                      tagName: "li",
                      style:
                        "font-size:13px;color:#cbd5e1;padding:6px 0;border-bottom:1px solid #f3f4f6",
                      content: "✓ 1,000 likes/month",
                    },
                    {
                      tagName: "li",
                      style:
                        "font-size:13px;color:#cbd5e1;padding:6px 0;border-bottom:1px solid #f3f4f6",
                      content: "✓ Basic support",
                    },
                    {
                      tagName: "li",
                      style: "font-size:13px;color:#cbd5e1;padding:6px 0",
                      content: "✓ Email reports",
                    },
                  ],
                },
                {
                  tagName: "button",
                  style:
                    "width:100%;padding:10px;background:#4f46e5;color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600",
                  content: "Get Started",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border-radius:12px;box-shadow:0 4px 20px rgba(79,70,229,.15);padding:28px 24px;text-align:center;border:2px solid #4f46e5;transform:scale(1.02)",
              components: [
                {
                  tagName: "div",
                  style:
                    "display:inline-block;background:#4f46e5;color:#fff;font-size:11px;font-weight:600;padding:4px 12px;border-radius:20px;margin-bottom:12px",
                  content: "MOST POPULAR",
                },
                {
                  tagName: "h4",
                  style:
                    "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
                  content: "Professional",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:28px;font-weight:700;color:#818cf8;margin:0 0 12px",
                  content: "$29.99",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:0 0 16px",
                  content: "per month",
                },
                {
                  tagName: "ul",
                  style:
                    "list-style:none;padding:0;margin:0 0 20px;text-align:left",
                  components: [
                    {
                      tagName: "li",
                      style:
                        "font-size:13px;color:#cbd5e1;padding:6px 0;border-bottom:1px solid #f3f4f6",
                      content: "✓ 10,000 likes/month",
                    },
                    {
                      tagName: "li",
                      style:
                        "font-size:13px;color:#cbd5e1;padding:6px 0;border-bottom:1px solid #f3f4f6",
                      content: "✓ Priority support",
                    },
                    {
                      tagName: "li",
                      style: "font-size:13px;color:#cbd5e1;padding:6px 0",
                      content: "✓ API access",
                    },
                  ],
                },
                {
                  tagName: "button",
                  style:
                    "width:100%;padding:10px;background:#4f46e5;color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600",
                  content: "Get Started",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:28px 24px;text-align:center;border:2px solid #1e293b",
              components: [
                {
                  tagName: "h4",
                  style:
                    "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 4px",
                  content: "Enterprise",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:28px;font-weight:700;color:#818cf8;margin:0 0 12px",
                  content: "$99.99",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:0 0 16px",
                  content: "per month",
                },
                {
                  tagName: "ul",
                  style:
                    "list-style:none;padding:0;margin:0 0 20px;text-align:left",
                  components: [
                    {
                      tagName: "li",
                      style:
                        "font-size:13px;color:#cbd5e1;padding:6px 0;border-bottom:1px solid #f3f4f6",
                      content: "✓ Unlimited orders",
                    },
                    {
                      tagName: "li",
                      style:
                        "font-size:13px;color:#cbd5e1;padding:6px 0;border-bottom:1px solid #f3f4f6",
                      content: "✓ 24/7 dedicated support",
                    },
                    {
                      tagName: "li",
                      style: "font-size:13px;color:#cbd5e1;padding:6px 0",
                      content: "✓ Custom integrations",
                    },
                  ],
                },
                {
                  tagName: "button",
                  style:
                    "width:100%;padding:10px;background:#4f46e5;color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600",
                  content: "Contact Us",
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: Contact / Support Section
  bm.add("template-contact-section", {
    label: "Contact Form",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#dbeafe"/><rect x="4" y="5" width="16" height="10" rx="2" stroke="#3b82f6" stroke-width="1.5" fill="none"/><polyline points="4,7 12,12 20,7" stroke="#3b82f6" stroke-width="1.5" fill="none"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Contact Form",
      },
      style: "max-width:560px;margin:16px auto",
      components: [
        {
          tagName: "div",
          style:
            "background:var(--card-bg, var(--smm-surface, #111827));border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:20px;box-shadow:0 12px 32px rgba(0,0,0,.22);padding:32px",
          components: [
            {
              tagName: "span",
              style:
                "display:inline-block;padding:4px 10px;border-radius:99px;background:rgba(99,102,241,0.14);border:1px solid rgba(129,140,248,0.32);color:#a5b4fc;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;margin:0 0 12px",
              content: "Support & Enquiries",
            },
            {
              tagName: "h2",
              style:
                "font-size:24px;font-weight:750;color:var(--text-primary, var(--smm-text, #f1f5f9));margin:0 0 6px",
              content: "Contact Us",
            },
            {
              tagName: "p",
              style: "font-size:14px;color:#94a3b8;margin:0 0 22px;line-height:1.6",
              content: "Have a question about services or partnerships? We typically respond within 24 hours.",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Name",
            },
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "Your name" },
              style:
                "width:100%;padding:11px 14px;background:rgba(15,23,42,0.75);color:#f1f5f9;border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:10px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Email",
            },
            {
              tagName: "input",
              attributes: { type: "email", placeholder: "you@example.com" },
              style:
                "width:100%;padding:11px 14px;background:rgba(15,23,42,0.75);color:#f1f5f9;border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:10px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Message",
            },
            {
              tagName: "textarea",
              attributes: { rows: "4", placeholder: "How can we help?" },
              style:
                "width:100%;padding:11px 14px;background:rgba(15,23,42,0.75);color:#f1f5f9;border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:10px;font-size:14px;margin-bottom:20px;box-sizing:border-box;resize:vertical",
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:13px 20px;background:linear-gradient(135deg,#4f46e5,#6366f1);color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer",
              content: "Send Message",
            },
          ],
        },
      ],
    },
  });

  // Template: Stats Banner (count-up numbers)
  bm.add("template-stats-banner", {
    label: "Stats Banner",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#d1fae5"/><rect x="2" y="8" width="5" height="12" rx="1" fill="#10b981" opacity=".7"/><rect x="9" y="5" width="5" height="15" rx="1" fill="#10b981" opacity=".7"/><rect x="16" y="3" width="5" height="17" rx="1" fill="#10b981" opacity=".7"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Stats Banner",
      },
      components: [
        {
          tagName: "div",
          style:
            "display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:18px;background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:20px;padding:28px",
          components: [
            {
              tagName: "div",
              style:
                "text-align:center;padding:20px 16px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.16);border-radius:14px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:34px;font-weight:800;color:#34d399;margin:0;letter-spacing:-0.03em",
                  content: "50K+",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;font-weight:600;color:#cbd5e1;margin:6px 0 0",
                  content: "Orders Completed",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "text-align:center;padding:20px 16px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.16);border-radius:14px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:34px;font-weight:800;color:#60a5fa;margin:0;letter-spacing:-0.03em",
                  content: "12K+",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;font-weight:600;color:#cbd5e1;margin:6px 0 0",
                  content: "Active Clients",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "text-align:center;padding:20px 16px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.16);border-radius:14px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:34px;font-weight:800;color:#fbbf24;margin:0;letter-spacing:-0.03em",
                  content: "99.9%",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;font-weight:600;color:#cbd5e1;margin:6px 0 0",
                  content: "Platform Uptime",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "text-align:center;padding:20px 16px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.16);border-radius:14px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:34px;font-weight:800;color:#f472b6;margin:0;letter-spacing:-0.03em",
                  content: "24/7",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;font-weight:600;color:#cbd5e1;margin:6px 0 0",
                  content: "Dedicated Support",
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: Login Page (Auth Section)
  addBuilderBlock("template-login-page", {
    label: "Login Page",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#1e293b"/><rect x="4" y="5" width="16" height="3" rx="1.5" fill="#818cf8"/><rect x="4" y="10" width="16" height="3" rx="1.5" fill="#818cf8" opacity=".6"/><rect x="7" y="16" width="10" height="3" rx="1.5" fill="#4f46e5"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Login Page",
      },
      style: "max-width:420px;margin:60px auto;padding:0 20px",
      components: [
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:32px 28px",
          components: [
            {
              tagName: "h2",
              style:
                "font-size:24px;font-weight:700;color:#e2e8f0;margin:0 0 4px;text-align:center",
              content: "Welcome Back",
            },
            {
              tagName: "p",
              style:
                "font-size:13px;color:#64748b;margin:0 0 24px;text-align:center",
              content: "Sign in to your account to continue.",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Username",
            },
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "Enter your username" },
              style:
                "width:100%;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Password",
            },
            {
              tagName: "input",
              attributes: {
                type: "password",
                placeholder: "Enter your password",
              },
              style:
                "width:100%;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0;margin-bottom:20px;box-sizing:border-box",
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:12px;background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer;margin-bottom:16px",
              content: "Sign In",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;text-align:center;margin:0",
              content: "Don't have an account? ",
            },
            {
              tagName: "a",
              attributes: { href: "#" },
              style: "color:#818cf8;text-decoration:none;font-weight:500",
              content: "Sign Up",
            },
          ],
        },
      ],
    },
  });

  // Template: Signup Page (Registration)
  addBuilderBlock("template-signup-page", {
    label: "Signup Page",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#1e293b"/><rect x="4" y="3" width="16" height="3" rx="1.5" fill="#10b981"/><rect x="4" y="8" width="16" height="3" rx="1.5" fill="#10b981" opacity=".6"/><rect x="4" y="13" width="16" height="3" rx="1.5" fill="#10b981" opacity=".4"/><rect x="7" y="18" width="10" height="3" rx="1.5" fill="#10b981"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Signup Page",
      },
      style: "max-width:460px;margin:40px auto;padding:0 20px",
      components: [
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:32px 28px",
          components: [
            {
              tagName: "h2",
              style:
                "font-size:24px;font-weight:700;color:#e2e8f0;margin:0 0 4px;text-align:center",
              content: "Create Account",
            },
            {
              tagName: "p",
              style:
                "font-size:13px;color:#64748b;margin:0 0 24px;text-align:center",
              content: "Get started with your free account.",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Full Name",
            },
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "Your full name" },
              style:
                "width:100%;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0;margin-bottom:14px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Email",
            },
            {
              tagName: "input",
              attributes: { type: "email", placeholder: "you@example.com" },
              style:
                "width:100%;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0;margin-bottom:14px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Password",
            },
            {
              tagName: "input",
              attributes: {
                type: "password",
                placeholder: "Min. 8 characters",
              },
              style:
                "width:100%;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0;margin-bottom:20px;box-sizing:border-box",
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:12px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer;margin-bottom:16px",
              content: "Create Account",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;text-align:center;margin:0",
              content: "Already have an account? ",
            },
            {
              tagName: "a",
              attributes: { href: "#" },
              style: "color:#34d399;text-decoration:none;font-weight:500",
              content: "Sign In",
            },
          ],
        },
      ],
    },
  });

  // Template: Orders Table Page
  addBuilderBlock("template-orders-page", {
    label: "Orders Table",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#1e293b"/><rect x="2" y="3" width="20" height="3" rx="1" fill="#3b82f6" opacity=".7"/><rect x="2" y="7" width="20" height="2" rx="1" fill="#3b82f6" opacity=".3"/><rect x="2" y="10" width="20" height="2" rx="1" fill="#3b82f6" opacity=".3"/><rect x="2" y="13" width="20" height="2" rx="1" fill="#3b82f6" opacity=".2"/><rect x="2" y="16" width="20" height="2" rx="1" fill="#3b82f6" opacity=".2"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Orders Table",
      },
      components: [
        {
          tagName: "h2",
          style: "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 16px",
          content: "Order History",
        },
        {
          tagName: "div",
          style: "display:flex;gap:12px;margin-bottom:16px;flex-wrap:wrap",
          components: [
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "Search orders..." },
              style:
                "flex:2;min-width:200px;padding:10px 12px;background:#0a0a0a;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0",
            },
            {
              tagName: "select",
              style:
                "flex:1;min-width:130px;padding:10px 12px;background:#0a0a0a;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0",
              components: [
                { tagName: "option", content: "All Status" },
                { tagName: "option", content: "Pending" },
                { tagName: "option", content: "Processing" },
                { tagName: "option", content: "Completed" },
                { tagName: "option", content: "Cancelled" },
              ],
            },
          ],
        },
        {
          tagName: "div",
          style:
            "overflow-x:auto;background:#0a0a0a;border-radius:10px;padding:4px",
          components: [
            {
              tagName: "table",
              style: "width:100%;border-collapse:collapse",
              components: [
                {
                  tagName: "thead",
                  components: [
                    {
                      tagName: "tr",
                      style: "border-bottom:1px solid #1e293b",
                      components: [
                        {
                          tagName: "th",
                          style:
                            "padding:12px 14px;font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;text-align:left",
                          content: "Order ID",
                        },
                        {
                          tagName: "th",
                          style:
                            "padding:12px 14px;font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;text-align:left",
                          content: "Service",
                        },
                        {
                          tagName: "th",
                          style:
                            "padding:12px 14px;font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;text-align:left",
                          content: "Quantity",
                        },
                        {
                          tagName: "th",
                          style:
                            "padding:12px 14px;font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;text-align:left",
                          content: "Status",
                        },
                        {
                          tagName: "th",
                          style:
                            "padding:12px 14px;font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;text-align:left",
                          content: "Date",
                        },
                      ],
                    },
                  ],
                },
                {
                  tagName: "tbody",
                  components: [
                    {
                      tagName: "tr",
                      style: "border-bottom:1px solid #1e293b",
                      components: [
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#cbd5e1",
                          content: "#1001",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#e2e8f0",
                          content: "Instagram Likes",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#64748b",
                          content: "500",
                        },
                        {
                          tagName: "td",
                          style: "padding:10px 14px",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600;background:rgba(16,185,129,.15);color:#10b981",
                              content: "Completed",
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:12px;color:#475569",
                          content: "2026-05-28",
                        },
                      ],
                    },
                    {
                      tagName: "tr",
                      style: "border-bottom:1px solid #1e293b",
                      components: [
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#cbd5e1",
                          content: "#1002",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#e2e8f0",
                          content: "TikTok Views",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#64748b",
                          content: "2000",
                        },
                        {
                          tagName: "td",
                          style: "padding:10px 14px",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600;background:rgba(245,158,11,.15);color:#f59e0b",
                              content: "Pending",
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:12px;color:#475569",
                          content: "2026-05-29",
                        },
                      ],
                    },
                    {
                      tagName: "tr",
                      components: [
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#cbd5e1",
                          content: "#1003",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#e2e8f0",
                          content: "YouTube Subscribers",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:13px;color:#64748b",
                          content: "100",
                        },
                        {
                          tagName: "td",
                          style: "padding:10px 14px",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600;background:rgba(59,130,246,.15);color:#3b82f6",
                              content: "Processing",
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 14px;font-size:12px;color:#475569",
                          content: "2026-05-30",
                        },
                      ],
                    },
                  ],
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: API Documentation Page
  addBuilderBlock("template-api-page", {
    label: "API Integration",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ecfdf5"/><path d="M8 16L4 12L8 8" stroke="#10b981" stroke-width="2" fill="none"/><path d="M16 8L20 12L16 16" stroke="#10b981" stroke-width="2" fill="none"/><line x1="14" y1="6" x2="10" y2="18" stroke="#10b981" stroke-width="2"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: { "data-bld-type": "section", "data-bld-label": "API Docs" },
      components: [
        {
          tagName: "h2",
          style: "font-size:24px;font-weight:700;color:#e2e8f0;margin:0 0 8px",
          content: "API Documentation",
        },
        {
          tagName: "p",
          style: "font-size:14px;color:#64748b;margin:0 0 24px",
          content:
            "Integrate our high-speed SMM services into your own platform using our simple HTTP REST API.",
        },
        {
          type: "api-key-card",
          attributes: { "data-gjs-type": "api-key-card" },
          style:
            "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:24px;margin-bottom:24px",
          components: [
            {
              tagName: "h4",
              style:
                "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 6px",
              content: "Your API Credentials",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0 0 16px",
              content:
                "Keep your API Key private. Never share it in public repositories.",
            },
            {
              tagName: "div",
              style: "display:flex;gap:12px",
              components: [
                {
                  tagName: "input",
                  attributes: {
                    type: "text",
                    value: "8a2f7c0b9e8d7c6b5a4f3e2d1c0b9a8f",
                    readonly: "true",
                  },
                  style:
                    "flex:1;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0;font-family:monospace",
                },
                {
                  tagName: "button",
                  style:
                    "padding:10px 20px;background:#4f46e5;color:#fff;border-radius:8px;font-weight:600;font-size:14px",
                  content: "Generate New Key",
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: Add Funds Page Form
  addBuilderBlock("template-addfunds-page", {
    label: "Add Funds Page",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef2f2"/><rect x="3" y="6" width="18" height="12" rx="2" fill="none" stroke="#ef4444" stroke-width="2"/><circle cx="12" cy="12" r="3" fill="#ef4444" opacity=".4"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Add Funds Form",
      },
      style: "max-width:600px;margin:0 auto",
      components: [
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:28px",
          components: [
            {
              tagName: "h2",
              style:
                "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 4px",
              content: "Add Funds",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0 0 20px",
              content: "Top up your balance using secure payment gateways.",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Payment Method",
            },
            {
              tagName: "select",
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;background:#0a0a0a;margin-bottom:16px;box-sizing:border-box",
              components: [
                { tagName: "option", content: "Credit / Debit Card (Stripe)" },
                { tagName: "option", content: "Cryptocurrency (Coinbase)" },
              ],
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Amount (USD)",
            },
            {
              tagName: "input",
              attributes: { type: "number", placeholder: "10.00", min: "5" },
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:12px;background:#10b981;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer",
              content: "Pay Now",
            },
          ],
        },
      ],
    },
  });

  // Template: Support Tickets List & Form
  addBuilderBlock("template-tickets-page", {
    label: "Support Tickets",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#eff6ff"/><path d="M4 18V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z" fill="none" stroke="#2563eb" stroke-width="2"/><line x1="8" y1="9" x2="16" y2="9" stroke="#2563eb" stroke-width="2"/><line x1="8" y1="13" x2="13" y2="13" stroke="#2563eb" stroke-width="2"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Support Tickets",
      },
      components: [
        {
          tagName: "div",
          style: "display:grid;grid-template-columns:1fr 2fr;gap:20px",
          components: [
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:24px",
              components: [
                {
                  tagName: "h3",
                  style:
                    "font-size:18px;font-weight:700;color:#e2e8f0;margin:0 0 16px",
                  content: "Create New Ticket",
                },
                {
                  tagName: "label",
                  style:
                    "display:block;font-size:12px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
                  content: "Subject",
                },
                {
                  tagName: "select",
                  style:
                    "width:100%;padding:10px;background:#020204;border:1px solid #334155;border-radius:8px;color:#e2e8f0;margin-bottom:12px",
                  components: [
                    { tagName: "option", content: "Order Issue" },
                    { tagName: "option", content: "Payment Inquiry" },
                    { tagName: "option", content: "Refill Request" },
                    { tagName: "option", content: "Other" },
                  ],
                },
                {
                  tagName: "label",
                  style:
                    "display:block;font-size:12px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
                  content: "Message",
                },
                {
                  tagName: "textarea",
                  attributes: {
                    rows: "4",
                    placeholder: "Explain your issue in detail...",
                  },
                  style:
                    "width:100%;padding:10px;background:#020204;border:1px solid #334155;border-radius:8px;color:#e2e8f0;margin-bottom:16px;resize:vertical",
                },
                {
                  tagName: "button",
                  style:
                    "width:100%;padding:10px;background:#4f46e5;color:#fff;border-radius:8px;font-weight:600",
                  content: "Submit Ticket",
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:24px",
              components: [
                {
                  tagName: "h3",
                  style:
                    "font-size:18px;font-weight:700;color:#e2e8f0;margin:0 0 16px",
                  content: "Your Tickets",
                },
                {
                  tagName: "table",
                  style: "width:100%;border-collapse:collapse",
                  components: [
                    {
                      tagName: "thead",
                      components: [
                        {
                          tagName: "tr",
                          style: "border-bottom:1px solid #1e293b",
                          components: [
                            {
                              tagName: "th",
                              style:
                                "padding:10px;text-align:left;color:#64748b;font-size:12px",
                              content: "ID",
                            },
                            {
                              tagName: "th",
                              style:
                                "padding:10px;text-align:left;color:#64748b;font-size:12px",
                              content: "Subject",
                            },
                            {
                              tagName: "th",
                              style:
                                "padding:10px;text-align:left;color:#64748b;font-size:12px",
                              content: "Status",
                            },
                            {
                              tagName: "th",
                              style:
                                "padding:10px;text-align:left;color:#64748b;font-size:12px",
                              content: "Last Update",
                            },
                          ],
                        },
                      ],
                    },
                    {
                      tagName: "tbody",
                      components: [
                        {
                          tagName: "tr",
                          style: "border-bottom:1px solid #1e293b",
                          components: [
                            {
                              tagName: "td",
                              style:
                                "padding:12px 10px;color:#cbd5e1;font-size:13px",
                              content: "#5028",
                            },
                            {
                              tagName: "td",
                              style:
                                "padding:12px 10px;color:#cbd5e1;font-size:13px",
                              content: "Order #1002 Refill Request",
                            },
                            {
                              tagName: "td",
                              style: "padding:12px 10px",
                              components: [
                                {
                                  tagName: "span",
                                  style:
                                    "padding:2px 8px;border-radius:12px;font-size:11px;background:rgba(16,185,129,.15);color:#10b981",
                                  content: "Answered",
                                },
                              ],
                            },
                            {
                              tagName: "td",
                              style:
                                "padding:12px 10px;color:#475569;font-size:12px",
                              content: "2 hours ago",
                            },
                          ],
                        },
                        {
                          tagName: "tr",
                          components: [
                            {
                              tagName: "td",
                              style:
                                "padding:12px 10px;color:#cbd5e1;font-size:13px",
                              content: "#5012",
                            },
                            {
                              tagName: "td",
                              style:
                                "padding:12px 10px;color:#cbd5e1;font-size:13px",
                              content: "Stripe Deposit Failed",
                            },
                            {
                              tagName: "td",
                              style: "padding:12px 10px",
                              components: [
                                {
                                  tagName: "span",
                                  style:
                                    "padding:2px 8px;border-radius:12px;font-size:11px;background:rgba(245,158,11,.15);color:#f59e0b",
                                  content: "Pending",
                                },
                              ],
                            },
                            {
                              tagName: "td",
                              style:
                                "padding:12px 10px;color:#475569;font-size:12px",
                              content: "1 day ago",
                            },
                          ],
                        },
                      ],
                    },
                  ],
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: Blog Grid listing
  bm.add("template-blog-page", {
    label: "Blog Grid",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#faf5ff"/><rect x="3" y="4" width="7" height="7" rx="1.5" fill="#a855f7" opacity=".6"/><rect x="12" y="5" width="9" height="2" rx="1" fill="#a855f7" opacity=".4"/><rect x="12" y="9" width="6" height="2" rx="1" fill="#a855f7" opacity=".3"/><rect x="3" y="13" width="7" height="7" rx="1.5" fill="#a855f7" opacity=".5"/><rect x="12" y="14" width="9" height="2" rx="1" fill="#a855f7" opacity=".4"/><rect x="12" y="18" width="6" height="2" rx="1" fill="#a855f7" opacity=".3"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Blog Listing",
      },
      components: [
        {
          tagName: "h2",
          style: "font-size:24px;font-weight:700;color:#e2e8f0;margin:0 0 20px",
          content: "Latest Articles",
        },
        {
          tagName: "div",
          style: "display:grid;grid-template-columns:repeat(3,1fr);gap:20px",
          components: [
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;overflow:hidden",
              components: [
                {
                  tagName: "div",
                  style: "height:160px;background:#1e293b;position:relative",
                  components: [
                    {
                      tagName: "span",
                      style:
                        "position:absolute;top:10px;left:10px;background:#4f46e5;color:#fff;font-size:11px;font-weight:600;padding:4px 8px;border-radius:4px",
                      content: "Marketing",
                    },
                  ],
                },
                {
                  tagName: "div",
                  style: "padding:20px",
                  components: [
                    {
                      tagName: "h4",
                      style:
                        "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 8px",
                      content: "SMM Strategies for 2026",
                    },
                    {
                      tagName: "p",
                      style:
                        "font-size:13px;color:#64748b;margin:0 0 16px;line-height:1.5",
                      content:
                        "Discover how to grow your business using social media panel automations...",
                    },
                    {
                      tagName: "a",
                      attributes: { href: "#" },
                      style:
                        "font-size:13px;color:#818cf8;font-weight:600;text-decoration:none",
                      content: "Read More →",
                    },
                  ],
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;overflow:hidden",
              components: [
                {
                  tagName: "div",
                  style: "height:160px;background:#1e293b;position:relative",
                  components: [
                    {
                      tagName: "span",
                      style:
                        "position:absolute;top:10px;left:10px;background:#4f46e5;color:#fff;font-size:11px;font-weight:600;padding:4px 8px;border-radius:4px",
                      content: "Updates",
                    },
                  ],
                },
                {
                  tagName: "div",
                  style: "padding:20px",
                  components: [
                    {
                      tagName: "h4",
                      style:
                        "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 8px",
                      content: "API v2 Integration Release",
                    },
                    {
                      tagName: "p",
                      style:
                        "font-size:13px;color:#64748b;margin:0 0 16px;line-height:1.5",
                      content:
                        "Learn about the new endpoints added to our developer integration API documentation...",
                    },
                    {
                      tagName: "a",
                      attributes: { href: "#" },
                      style:
                        "font-size:13px;color:#818cf8;font-weight:600;text-decoration:none",
                      content: "Read More →",
                    },
                  ],
                },
              ],
            },
            {
              tagName: "div",
              style:
                "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;overflow:hidden",
              components: [
                {
                  tagName: "div",
                  style: "height:160px;background:#1e293b;position:relative",
                  components: [
                    {
                      tagName: "span",
                      style:
                        "position:absolute;top:10px;left:10px;background:#4f46e5;color:#fff;font-size:11px;font-weight:600;padding:4px 8px;border-radius:4px",
                      content: "Guides",
                    },
                  ],
                },
                {
                  tagName: "div",
                  style: "padding:20px",
                  components: [
                    {
                      tagName: "h4",
                      style:
                        "font-size:16px;font-weight:600;color:#e2e8f0;margin:0 0 8px",
                      content: "TikTok Organic Growth Tips",
                    },
                    {
                      tagName: "p",
                      style:
                        "font-size:13px;color:#64748b;margin:0 0 16px;line-height:1.5",
                      content:
                        "Everything you need to know to beat the algorithm this month using high retention views...",
                    },
                    {
                      tagName: "a",
                      attributes: { href: "#" },
                      style:
                        "font-size:13px;color:#818cf8;font-weight:600;text-decoration:none",
                      content: "Read More →",
                    },
                  ],
                },
              ],
            },
          ],
        },
      ],
    },
  });

  // Template: Affiliates Page Hub
  addBuilderBlock("template-affiliates-page", {
    label: "Affiliates Hub",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0fdf4"/><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" stroke="#16a34a" stroke-width="2" fill="none"/><circle cx="9" cy="7" r="4" fill="none" stroke="#16a34a" stroke-width="2"/><path d="M23 21v-2a4 4 0 0 0-3-3.87" stroke="#16a34a" stroke-width="2" fill="none"/><path d="M16 3.13a4 4 0 0 1 0 7.75" stroke="#16a34a" stroke-width="2" fill="none"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Affiliates Dashboard",
      },
      components: [
        {
          tagName: "h2",
          style: "font-size:24px;font-weight:700;color:#e2e8f0;margin:0 0 6px",
          content: "Affiliate Program",
        },
        {
          tagName: "p",
          style: "font-size:13px;color:#64748b;margin:0 0 24px",
          content:
            "Invite users using your unique referral link and earn a 5% commission on their deposits!",
        },
        {
          tagName: "div",
          style:
            "display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px",
          components: [
            {
              type: "total-spent-card",
              attributes: { "data-gjs-type": "total-spent-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;border:1px solid #1e293b",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 4px",
                  content: "REFERRALS",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:24px;font-weight:700;color:#e2e8f0;margin:0",
                  content: "42",
                },
              ],
            },
            {
              type: "total-spent-card",
              attributes: { "data-gjs-type": "total-spent-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;border:1px solid #1e293b",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 4px",
                  content: "TOTAL CLICKS",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:24px;font-weight:700;color:#e2e8f0;margin:0",
                  content: "1,208",
                },
              ],
            },
            {
              type: "total-spent-card",
              attributes: { "data-gjs-type": "total-spent-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;border:1px solid #1e293b",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 4px",
                  content: "TOTAL COMMISSION",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:24px;font-weight:700;color:#10b981;margin:0",
                  content: "$124.50",
                },
              ],
            },
            {
              type: "total-spent-card",
              attributes: { "data-gjs-type": "total-spent-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px;border:1px solid #1e293b",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 4px",
                  content: "UNPAID BALANCE",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:24px;font-weight:700;color:#818cf8;margin:0",
                  content: "$12.00",
                },
              ],
            },
          ],
        },
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:24px;display:flex;align-items:center;justify-content:space-between",
          components: [
            {
              tagName: "div",
              style: "flex:1;margin-right:20px",
              components: [
                {
                  tagName: "h4",
                  style:
                    "font-size:15px;font-weight:600;color:#e2e8f0;margin:0 0 6px",
                  content: "Your Referral Link",
                },
                {
                  tagName: "input",
                  attributes: {
                    type: "text",
                    value: "https://royalpanel.com/signup?ref=john123",
                    readonly: "true",
                  },
                  style:
                    "width:100%;padding:10px 12px;background:#020204;border:1px solid #334155;border-radius:8px;font-size:14px;color:#e2e8f0",
                },
              ],
            },
            {
              tagName: "button",
              style:
                "padding:12px 24px;background:#16a34a;color:#fff;border-radius:8px;font-weight:600;margin-top:20px",
              content: "Request Payout ($12.00)",
            },
          ],
        },
      ],
    },
  });

  // Template: Child Panels Order Page
  addBuilderBlock("template-child-panels-page", {
    label: "Child Panels Form",
    category: "Page Templates",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0f9ff"/><rect x="4" y="4" width="16" height="16" rx="2" fill="none" stroke="#0284c7" stroke-width="2"/><line x1="8" y1="8" x2="16" y2="8" stroke="#0284c7" stroke-width="2"/><line x1="8" y1="12" x2="16" y2="12" stroke="#0284c7" stroke-width="2"/><line x1="8" y1="16" x2="12" y2="16" stroke="#0284c7" stroke-width="2"/></svg>',
    content: {
      tagName: "div",
      type: "bld-section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": "Child Panels Order",
      },
      style: "max-width:600px;margin:0 auto",
      components: [
        {
          tagName: "div",
          style:
            "background:#0a0a0a;border:1px solid #1e293b;border-radius:12px;padding:28px",
          components: [
            {
              tagName: "h2",
              style:
                "font-size:22px;font-weight:700;color:#e2e8f0;margin:0 0 4px",
              content: "Order Child Panel",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0 0 20px",
              content:
                "Get your own fully functional SMM panel connected to our API.",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Your Domain Name",
            },
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "example.com" },
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Currency",
            },
            {
              tagName: "select",
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;background:#0a0a0a;margin-bottom:16px;box-sizing:border-box",
              components: [
                { tagName: "option", content: "USD - United States Dollar" },
                { tagName: "option", content: "EUR - Euro" },
                { tagName: "option", content: "INR - Indian Rupee" },
              ],
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Admin Username",
            },
            {
              tagName: "input",
              attributes: { type: "text", placeholder: "admin" },
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
            },
            {
              tagName: "label",
              style:
                "display:block;font-size:13px;font-weight:600;color:#cbd5e1;margin:0 0 6px",
              content: "Admin Password",
            },
            {
              tagName: "input",
              attributes: { type: "password", placeholder: "••••••••" },
              style:
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:20px;box-sizing:border-box",
            },
            {
              tagName: "div",
              style:
                "display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;padding:12px;background:#020204;border-radius:8px",
              components: [
                {
                  tagName: "span",
                  style: "font-size:14px;color:#cbd5e1",
                  content: "Monthly Price:",
                },
                {
                  tagName: "span",
                  style: "font-size:18px;font-weight:700;color:#818cf8",
                  content: "$15.00",
                },
              ],
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:12px;background:#4f46e5;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer",
              content: "Order Panel",
            },
          ],
        },
      ],
    },
  });

  /* =========================================================
     PAGE-AWARE BLOCK RESTRICTION SYSTEM
     Reads the current page slug from the #tbPageSelect dropdown.
     Called after all blocks are registered (in editor.on('load')).
  ========================================================= */
  var PAGE_ALIASES = {
    "new-order": "neworder",
    new_order: "neworder",
    "mass-order": "massorder",
    mass_order: "massorder",
    child_panels: "child-panels",
    childpanels: "child-panels",
    "add-funds": "addfunds",
    add_funds: "addfunds",
    "reset-password": "resetpassword",
    reset_password: "resetpassword",
    "transfer-funds": "transferfunds",
    transfer_funds: "transferfunds",
    "view-ticket": "viewticket",
    view_ticket: "viewticket",
    "blog-post": "blogpost",
    blog_post: "blogpost",
  };

  function normalizePageSlug(pageSlug) {
    var slug = String(pageSlug || "dashboard")
      .toLowerCase()
      .replace(/[^a-z0-9_-]/g, "");
    return PAGE_ALIASES[slug] || slug || "dashboard";
  }

  var advancedModeEnabled = false;

  function applyPageBlockRestrictions(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug);
    var policies = opts.blockPolicies || {};
    var policy = policies[pageSlug] || {
      visible_ids: [],
      advanced_ids: [],
      disabled: {},
    };

    bm.getAll().each(function (block) {
      var blockId = block.get("id") || "";
      var visible =
        policy.visible_ids.indexOf(blockId) !== -1 ||
        (advancedModeEnabled && policy.advanced_ids.indexOf(blockId) !== -1);
      block.set("hidden", !visible);
    });

    // Toggle visibility on existing DOM elements instead of full re-render
    // to preserve scroll position and prevent flicker.
    var blocksContainer = document.getElementById("blocksContainer");
    if (blocksContainer) {
      var blockEls = blocksContainer.querySelectorAll(".gjs-block");
      // If container has no block children at all, do initial render
      if (blockEls.length === 0 && bm && typeof bm.render === "function") {
        blocksContainer.innerHTML = "";
        blocksContainer.appendChild(bm.render());
      }

      // GrapesJS does not react to the 'hidden' model flag on rendered
      // blocks, so apply it to the DOM here. The data-policy-hidden marker
      // lets the block search keep respecting the policy.
      blocksContainer
        .querySelectorAll(".gjs-block")
        .forEach(function (blockEl) {
          var blockId = blockEl.getAttribute("data-id") || "";
          var blockModel = blockId ? bm.get(blockId) : null;
          var isHidden = !blockModel || Boolean(blockModel.get("hidden"));
          blockEl.style.display = isHidden ? "none" : "";
          blockEl.setAttribute("data-policy-hidden", isHidden ? "1" : "0");
        });

      // Hide category headers whose blocks are all hidden
      blocksContainer
        .querySelectorAll(".gjs-block-category")
        .forEach(function (categoryEl) {
          var anyVisible = Array.prototype.some.call(
            categoryEl.querySelectorAll(".gjs-block"),
            function (blockEl) {
              return blockEl.style.display !== "none";
            },
          );
          categoryEl.style.display = anyVisible ? "" : "none";
        });
    }

    // Keep the header counter in sync with the blocks available on this page
    var visibleCountEl = document.getElementById("blocksCount");
    if (visibleCountEl) {
      var visibleTotal =
        (policy.visible_ids || []).length +
        (advancedModeEnabled ? (policy.advanced_ids || []).length : 0);
      visibleCountEl.textContent = String(visibleTotal);
      visibleCountEl.title =
        "Blocks available on this page: " +
        (policy.visible_ids || []).length +
        " basic" +
        (advancedModeEnabled
          ? " + " + (policy.advanced_ids || []).length + " developer"
          : ". Switch to the Advanced tab to unlock " +
            (policy.advanced_ids || []).length +
            " developer blocks.");
    }

    // Zero-code empty state
    if (policy.visible_ids.length === 0) {
      var container = document.getElementById("blocksContainer");
      if (container && !container.querySelector(".builder-empty-blocks")) {
        var msg = document.createElement("div");
        msg.className = "builder-empty-blocks";
        msg.style.cssText =
          "padding:16px;text-align:center;color:#888;font-size:13px;";
        msg.textContent =
          "No compatible blocks are available for this page. You can still select highlighted theme elements and change their design.";
        container.appendChild(msg);
      }
    } else {
      var emptyEl = document.querySelector(".builder-empty-blocks");
      if (emptyEl) emptyEl.remove();
    }

    editor.trigger("smm:library-policy-applied", pageSlug);
  }

  // Expose the restriction function so themes-builder.php can call it on page change
  editor.on("smm:page-changed", function (pageSlug) {
    applyPageBlockRestrictions(pageSlug);
  });
  // Also apply restrictions after the editor finishes loading
  editor.on("load", function () {
    var el = document.getElementById("tbPageSelect");
    var initialPage = el && el.value ? el.value : "dashboard";
    applyPageBlockRestrictions(initialPage);
  });

  /* =========================================================
     HELPER: shared card wrapper style
  ========================================================= */
  var surfaceVar = "var(--card-bg, var(--smm-surface, #111827))";
  var borderVar = "var(--border-color, var(--smm-border, #334155))";
  var textPrimaryVar = "var(--text-primary, var(--smm-text, #f1f5f9))";

  var cardStyle = [
    "background:" + surfaceVar,
    "border:1px solid " + borderVar,
    "border-radius:16px",
    "box-shadow:0 8px 24px rgba(0,0,0,.16)",
    "padding:22px 24px",
    "font-family:inherit",
  ].join(";");

  var headerBarStyle =
    "padding:16px 20px;border-bottom:1px solid " +
    borderVar +
    ";display:flex;justify-content:space-between;align-items:center";
  var h3CardTitleStyle =
    "font-size:15px;font-weight:700;color:" + textPrimaryVar + ";margin:0";
  var inputSurfaceStyle =
    "flex:1;padding:9px 12px;border:1px solid " +
    borderVar +
    ";border-radius:8px;font-size:12px;color:" +
    textPrimaryVar +
    ";background:rgba(15,23,42,0.55);box-sizing:border-box";
  var gridAuto200 =
    "display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:16px;width:100%;box-sizing:border-box";
  var gridAuto260 =
    "display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px;width:100%;box-sizing:border-box";

  var labelStyle =
    "font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px";
  var valueStyle =
    "font-size:32px;font-weight:750;color:" +
    textPrimaryVar +
    ";line-height:1.15;margin:0";
  var subStyle = "font-size:13px;color:#94a3b8;margin:8px 0 0";

  /* =========================================================
     SVG ICONS (media thumbnails for the Block Manager UI)
  ========================================================= */
  var icons = {
    balance:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#e0e7ff"/><text x="12" y="16" text-anchor="middle" font-size="12" fill="#4f46e5" font-weight="bold">$</text></svg>',
    totalSpent:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fce7f3"/><polyline points="4,16 9,10 14,13 20,6" stroke="#ec4899" stroke-width="2" fill="none"/></svg>',
    activeOrders:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#d1fae5"/><circle cx="12" cy="12" r="5" fill="none" stroke="#10b981" stroke-width="2"/><line x1="12" y1="9" x2="12" y2="12" stroke="#10b981" stroke-width="2"/><line x1="12" y1="12" x2="14" y2="14" stroke="#10b981" stroke-width="2"/></svg>',
    totalOrders:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#dbeafe"/><rect x="5" y="8" width="14" height="10" rx="2" fill="none" stroke="#3b82f6" stroke-width="2"/><line x1="8" y1="6" x2="8" y2="10" stroke="#3b82f6" stroke-width="2"/><line x1="16" y1="6" x2="16" y2="10" stroke="#3b82f6" stroke-width="2"/></svg>',
    quickOrder:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ede9fe"/><rect x="4" y="5" width="16" height="4" rx="1" fill="#7c3aed" opacity=".5"/><rect x="4" y="11" width="16" height="4" rx="1" fill="#7c3aed" opacity=".5"/><rect x="4" y="17" width="8" height="3" rx="1" fill="#7c3aed"/></svg>',
    massOrder:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef3c7"/><rect x="4" y="5" width="16" height="12" rx="2" fill="none" stroke="#d97706" stroke-width="2"/><line x1="7" y1="9" x2="17" y2="9" stroke="#d97706" stroke-width="1.5"/><line x1="7" y1="12" x2="14" y2="12" stroke="#d97706" stroke-width="1.5"/></svg>',
    ordersTable:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0fdf4"/><rect x="3" y="5" width="18" height="3" rx="1" fill="#16a34a" opacity=".7"/><rect x="3" y="10" width="18" height="2" rx="1" fill="#16a34a" opacity=".4"/><rect x="3" y="14" width="18" height="2" rx="1" fill="#16a34a" opacity=".4"/><rect x="3" y="18" width="18" height="2" rx="1" fill="#16a34a" opacity=".4"/></svg>',
    servicesList:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0f9ff"/><circle cx="6" cy="8" r="2" fill="#0ea5e9"/><line x1="10" y1="8" x2="20" y2="8" stroke="#0ea5e9" stroke-width="2"/><circle cx="6" cy="14" r="2" fill="#0ea5e9"/><line x1="10" y1="14" x2="20" y2="14" stroke="#0ea5e9" stroke-width="2"/><circle cx="6" cy="20" r="2" fill="#0ea5e9"/><line x1="10" y1="20" x2="20" y2="20" stroke="#0ea5e9" stroke-width="2"/></svg>',
    banner:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ede9fe"/><rect x="2" y="6" width="20" height="12" rx="3" fill="#4f46e5"/><rect x="5" y="9" width="8" height="2" rx="1" fill="#fff" opacity=".8"/><rect x="5" y="13" width="5" height="1.5" rx=".75" fill="#fff" opacity=".5"/></svg>',
    faq: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef9c3"/><rect x="3" y="6" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".5"/><rect x="3" y="11" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".5"/><rect x="3" y="16" width="18" height="3" rx="1.5" fill="#ca8a04" opacity=".5"/></svg>',
    newsSlider:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fce7f3"/><rect x="3" y="6" width="18" height="12" rx="2" fill="none" stroke="#db2777" stroke-width="2"/><polyline points="8,12 12,8 16,12" fill="none" stroke="#db2777" stroke-width="1.5"/></svg>',
    row: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f3f4f6"/><rect x="2" y="7" width="9" height="10" rx="2" fill="#6b7280" opacity=".5"/><rect x="13" y="7" width="9" height="10" rx="2" fill="#6b7280" opacity=".5"/></svg>',
    column:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f3f4f6"/><rect x="4" y="3" width="16" height="18" rx="2" fill="none" stroke="#6b7280" stroke-width="2"/></svg>',
    spacer:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f9fafb"/><line x1="4" y1="8" x2="20" y2="8" stroke="#d1d5db" stroke-width="1.5" stroke-dasharray="3,2"/><line x1="4" y1="16" x2="20" y2="16" stroke="#d1d5db" stroke-width="1.5" stroke-dasharray="3,2"/><line x1="12" y1="8" x2="12" y2="16" stroke="#9ca3af" stroke-width="1.5"/><polyline points="10,10 12,8 14,10" fill="none" stroke="#9ca3af" stroke-width="1.5"/><polyline points="10,14 12,16 14,14" fill="none" stroke="#9ca3af" stroke-width="1.5"/></svg>',
    divider:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f9fafb"/><line x1="2" y1="12" x2="22" y2="12" stroke="#6b7280" stroke-width="2"/></svg>',
  };

  /* =========================================================
     1. BALANCE WIDGET
  ========================================================= */
  dc.addType("balance-widget", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "label_text",
            label: "Label",
            default: "Your Balance",
            changeProp: 1,
          },
          {
            type: "checkbox",
            name: "show_decimals",
            label: "Show Decimals",
            default: true,
          },
          {
            type: "select",
            name: "currency_position",
            label: "Currency Position",
            options: [
              { id: "before", name: "Before" },
              { id: "after", name: "After" },
            ],
            default: "before",
          },
        ],
      },
      init: function () {
        this.on("change:label_text", function () {
          updateTextContentBySelector(
            this,
            ".smm-block-label",
            this.get("label_text") || "Label",
          );
        });
      },
    },
  });

  bm.add("balance-widget", {
    label: "Balance Widget",
    category: "Stats Cards",
    media: icons.balance,
    content: {
      type: "balance-widget",
      attributes: { "data-gjs-type": "balance-widget" },
      style: cardStyle,
      components: [
        {
          tagName: "p",
          classes: ["smm-block-label"],
          style: labelStyle,
          content: "YOUR BALANCE",
        },
        {
          tagName: "div",
          style: "display:flex;align-items:baseline;gap:4px",
          components: [
            {
              tagName: "span",
              attributes: { "data-bld-bind": "user.currency" },
              style: "font-size:22px;font-weight:700;color:#818cf8",
              content: "$",
            },
            {
              tagName: "p",
              attributes: { "data-bld-bind": "user.balance" },
              style: valueStyle,
              content: "0.00",
            },
          ],
        },
        { tagName: "p", style: subStyle, content: "Available funds" },
      ],
    },
  });

  /* =========================================================
     2. TOTAL SPENT CARD
  ========================================================= */
  dc.addType("total-spent-card", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "label_text",
            label: "Label",
            default: "Total Spent",
            changeProp: 1,
          },
          {
            type: "select",
            name: "time_period",
            label: "Time Period",
            options: [
              { id: "all", name: "All Time" },
              { id: "month", name: "This Month" },
              { id: "week", name: "This Week" },
            ],
            default: "all",
          },
        ],
      },
      init: function () {
        this.on("change:label_text", function () {
          updateTextContentBySelector(
            this,
            ".smm-block-label",
            this.get("label_text") || "Label",
          );
        });
      },
    },
  });

  bm.add("total-spent-card", {
    label: "Total Spent",
    category: "Stats Cards",
    media: icons.totalSpent,
    content: {
      type: "total-spent-card",
      attributes: { "data-gjs-type": "total-spent-card" },
      style: cardStyle,
      components: [
        {
          tagName: "p",
          classes: ["smm-block-label"],
          style: labelStyle,
          content: "TOTAL SPENT",
        },
        {
          tagName: "p",
          attributes: { "data-bld-bind": "user.total_spent" },
          style: valueStyle + ";color:#ec4899",
          content: "$0.00",
        },
        { tagName: "p", style: subStyle, content: "All time" },
      ],
    },
  });

  /* =========================================================
     3. ACTIVE ORDERS CARD
  ========================================================= */
  dc.addType("active-orders-card", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "label_text",
            label: "Label",
            default: "Active Orders",
            changeProp: 1,
          },
          {
            type: "checkbox",
            name: "show_icon",
            label: "Show Icon",
            default: true,
          },
        ],
      },
      init: function () {
        this.on("change:label_text", function () {
          updateTextContentBySelector(
            this,
            ".smm-block-label",
            this.get("label_text") || "Label",
          );
        });
      },
    },
  });

  bm.add("active-orders-card", {
    label: "Active Orders",
    category: "Stats Cards",
    media: icons.activeOrders,
    content: {
      type: "active-orders-card",
      attributes: { "data-gjs-type": "active-orders-card" },
      style: cardStyle,
      components: [
        {
          tagName: "div",
          style:
            "display:flex;align-items:center;justify-content:space-between",
          components: [
            {
              tagName: "div",
              components: [
                {
                  tagName: "p",
                  classes: ["smm-block-label"],
                  style: labelStyle,
                  content: "ACTIVE ORDERS",
                },
                {
                  tagName: "p",
                  attributes: { "data-bld-bind": "user.active_orders" },
                  style: valueStyle + ";color:#10b981",
                  content: "0",
                },
                { tagName: "p", style: subStyle, content: "In progress" },
              ],
            },
            {
              tagName: "div",
              style:
                "width:48px;height:48px;border-radius:14px;background:rgba(16,185,129,0.14);border:1px solid rgba(16,185,129,0.35);color:#34d399;display:flex;align-items:center;justify-content:center",
              components: [
                {
                  tagName: "span",
                  style: "font-size:20px;font-weight:700",
                  content: "&#9203;",
                },
              ],
            },
          ],
        },
      ],
    },
  });

  /* =========================================================
     4. TOTAL ORDERS CARD
  ========================================================= */
  dc.addType("total-orders-card", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "label_text",
            label: "Label",
            default: "Total Orders",
            changeProp: 1,
          },
          {
            type: "select",
            name: "count_type",
            label: "Count Type",
            options: [
              { id: "all", name: "All" },
              { id: "completed", name: "Completed" },
              { id: "pending", name: "Pending" },
            ],
            default: "all",
          },
        ],
      },
      init: function () {
        this.on("change:label_text", function () {
          updateTextContentBySelector(
            this,
            ".smm-block-label",
            this.get("label_text") || "Label",
          );
        });
      },
    },
  });

  bm.add("total-orders-card", {
    label: "Total Orders",
    category: "Stats Cards",
    media: icons.totalOrders,
    content: {
      type: "total-orders-card",
      attributes: { "data-gjs-type": "total-orders-card" },
      style: cardStyle,
      components: [
        {
          tagName: "p",
          classes: ["smm-block-label"],
          style: labelStyle,
          content: "TOTAL ORDERS",
        },
        {
          tagName: "p",
          attributes: { "data-bld-bind": "user.total_orders" },
          style: valueStyle + ";color:#3b82f6",
          content: "0",
        },
        { tagName: "p", style: subStyle, content: "All orders" },
      ],
    },
  });

  /* =========================================================
     5. QUICK ORDER FORM
  ========================================================= */
  dc.addType("quick-order-form", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "checkbox",
            name: "show_category",
            label: "Show Category",
            default: true,
            changeProp: 1,
          },
          {
            type: "checkbox",
            name: "show_quantity_slider",
            label: "Show Qty Slider",
            default: false,
          },
          {
            type: "text",
            name: "button_text",
            label: "Button Text",
            default: "Submit Order",
            changeProp: 1,
          },
        ],
      },
    },
  });

  var qofFieldStyle =
    "width:100%;padding:10px 12px;border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:10px;font-size:14px;color:#cbd5e1;background:rgba(15,23,42,0.75);box-sizing:border-box;margin-bottom:12px;outline:none";
  var qofLabelStyle =
    "display:block;font-size:12px;font-weight:600;color:#cbd5e1;margin-bottom:4px";
  var qofBtnStyle =
    "width:100%;padding:11px;background:linear-gradient(135deg,#4f46e5,#6366f1);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer";

  // bm.add('quick-order-form') deferred to setTimeout below

  /* =========================================================
     6. MASS ORDER TEXTAREA
  ========================================================= */
  dc.addType("mass-order-textarea", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "placeholder_text",
            label: "Placeholder",
            default: "service_id|link|quantity",
          },
          {
            type: "number",
            name: "max_lines",
            label: "Max Lines",
            default: 100,
          },
          {
            type: "text",
            name: "button_text",
            label: "Button Text",
            default: "Submit Orders",
            changeProp: 1,
          },
        ],
      },
    },
  });

  // bm.add('mass-order-textarea') deferred to setTimeout below

  /* =========================================================
     7. RECENT ORDERS TABLE
  ========================================================= */
  dc.addType("recent-orders-table", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "number",
            name: "max_items",
            label: "Max Items",
            default: 10,
            changeProp: 1,
          },
          {
            type: "checkbox",
            name: "show_status_badge",
            label: "Status Badges",
            default: true,
          },
          {
            type: "select",
            name: "data_source",
            label: "Data Source",
            options: [
              { id: "all", name: "All Orders" },
              { id: "active", name: "Active Only" },
              { id: "completed", name: "Completed Only" },
            ],
            default: "all",
            changeProp: 1,
          },
        ],
      },
    },
  });

  var badgeBase =
    "display:inline-block;padding:3px 10px;border-radius:99px;font-size:11px;font-weight:700;letter-spacing:.02em";
  var statusColors = {
    Pending: "rgba(245,158,11,0.16);color:#fbbf24;border:1px solid rgba(245,158,11,0.35)",
    Active: "rgba(16,185,129,0.16);color:#34d399;border:1px solid rgba(16,185,129,0.35)",
    Completed: "rgba(59,130,246,0.16);color:#60a5fa;border:1px solid rgba(59,130,246,0.35)",
    Partial: "rgba(139,92,246,0.16);color:#c4b5fd;border:1px solid rgba(139,92,246,0.35)",
    Cancelled: "rgba(239,68,68,0.16);color:#f87171;border:1px solid rgba(239,68,68,0.35)",
  };
  var rowCellBorder = "border-bottom:1px solid rgba(148,163,184,0.14)";

  function sampleRow(id, service, status) {
    var bg =
      statusColors[status] ||
      "rgba(148,163,184,0.16);color:#cbd5e1;border:1px solid rgba(148,163,184,0.3)";
    return {
      tagName: "tr",
      components: [
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:13px;font-weight:600;color:#e2e8f0;" +
            rowCellBorder,
          content: "#" + id,
        },
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:13px;color:#cbd5e1;" + rowCellBorder,
          content: service,
        },
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:13px;color:#94a3b8;" + rowCellBorder,
          content: "https://instagram.com/user",
        },
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:13px;color:#cbd5e1;text-align:center;" +
            rowCellBorder,
          content: "1,000",
        },
        {
          tagName: "td",
          style: "padding:12px 16px;" + rowCellBorder,
          components: [
            {
              tagName: "span",
              style: badgeBase + ";background:" + bg,
              content: status,
            },
          ],
        },
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:12px;color:#94a3b8;" + rowCellBorder,
          content: "Today",
        },
      ],
    };
  }

  var thStyle =
    "padding:12px 16px;font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.06em;background:rgba(15,23,42,0.55);border-bottom:1px solid var(--border-color, var(--smm-border, #334155));white-space:nowrap;text-align:left";

  // bm.add('recent-orders-table') deferred to setTimeout below

  /* =========================================================
     8. SERVICES PREVIEW
  ========================================================= */
  dc.addType("services-preview", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "number",
            name: "max_items",
            label: "Max Items",
            default: 8,
            changeProp: 1,
          },
          {
            type: "select",
            name: "display_style",
            label: "Layout",
            options: [
              { id: "cards", name: "Cards" },
              { id: "table", name: "Table" },
            ],
            default: "cards",
            changeProp: 1,
          },
          {
            type: "select",
            name: "price_style",
            label: "Price wording",
            options: [
              { id: "per-1000", name: "$ per 1k" },
              { id: "starting-from", name: "Starting from $ per 1k" },
              { id: "plain", name: "$ only" },
            ],
            default: "per-1000",
            changeProp: 1,
          },
          {
            type: "bld-services",
            name: "service_ids",
            label: "Only these services (empty = all)",
            default: "",
            changeProp: 1,
          },
          {
            type: "checkbox",
            name: "show_price",
            label: "Show Price",
            default: true,
            changeProp: 1,
          },
        ],
      },
    },
  });

  function serviceRow(name, category, price, minq, maxq) {
    return {
      tagName: "tr",
      components: [
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:13px;font-weight:600;color:#e2e8f0;" +
            rowCellBorder,
          content: name,
        },
        {
          tagName: "td",
          style: "padding:12px 16px;" + rowCellBorder,
          components: [
            {
              tagName: "span",
              style:
                badgeBase +
                ";background:rgba(99,102,241,0.16);color:#a5b4fc;border:1px solid rgba(129,140,248,0.35)",
              content: category,
            },
          ],
        },
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:13px;font-weight:700;color:#818cf8;" +
            rowCellBorder,
          content: "$" + price + "/1k",
        },
        {
          tagName: "td",
          style:
            "padding:12px 16px;font-size:12px;color:#94a3b8;" + rowCellBorder,
          content: minq + " \u2013 " + maxq,
        },
      ],
    };
  }

  // bm.add('services-preview') deferred to setTimeout below

  /* =========================================================
     9. ANNOUNCEMENT BANNER
  ========================================================= */
  dc.addType("announcement-banner", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "heading",
            label: "Heading",
            default: "🎉 Welcome to Our SMM Panel!",
          },
          {
            type: "text",
            name: "subheading",
            label: "Description",
            default: "Get the best social media services at the lowest prices.",
          },
          {
            type: "text",
            name: "cta_text",
            label: "Button Text",
            default: "Get Started",
            changeProp: 1,
          },
          {
            type: "text",
            name: "cta_url",
            label: "Button URL",
            default: "#",
            changeProp: 1,
          },
          {
            type: "bld-date",
            name: "show_from",
            label: "Show from (optional)",
            default: "",
            changeProp: 1,
          },
          {
            type: "bld-date",
            name: "show_until",
            label: "Show until (optional)",
            default: "",
            changeProp: 1,
          },
          {
            type: "color",
            name: "bg_color",
            label: "Background",
            default: "#4f46e5",
            changeProp: 1,
          },
        ],
      },
      init: function () {
        var self = this;
        function refreshHeading() {
          updateTextContentBySelector(
            self,
            ".announce-heading",
            self.get("heading") || "",
          );
        }
        function refreshDesc() {
          updateTextContentBySelector(
            self,
            ".announce-desc",
            self.get("subheading") || "",
          );
        }
        function refreshCta() {
          updateTextContentBySelector(
            self,
            ".announce-cta",
            self.get("cta_text") || "Get Started",
          );
        }
        this.on("change:heading", refreshHeading);
        this.on("change:subheading", refreshDesc);
        this.on("change:cta_text", refreshCta);
        this.on("change:cta_url", function () {
          var view = self.view;
          if (view && view.el) {
            var btn = view.el.querySelector(".announce-cta");
            if (btn) {
              btn.setAttribute("href", self.get("cta_url") || "#");
            }
          }
        });
      },
    },
  });

  // bm.add('announcement-banner') deferred to setTimeout below

  /* =========================================================
     10. FAQ ACCORDION
  ========================================================= */
  dc.addType("faq-accordion", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "number",
            name: "items_count",
            label: "Number of Items",
            default: 3,
          },
        ],
      },
      init: function () {
        this.on("change:attributes", this.syncFaqItems, this);
      },
      syncFaqItems: function () {
        var attrs = this.getAttributes();
        var count = parseInt(attrs["items_count"], 10) || 3;
        // Find the FAQ list container (second child of this component)
        var children = this.components();
        if (!children || children.length < 2) return;
        var listContainer = children.at(1); // div wrapping faq items
        if (!listContainer) return;
        var items = listContainer.components();
        // Add items if needed
        while (items.length < count) {
          var n = items.length + 1;
          listContainer.components().add({
            tagName: "div",
            style:
              "border:1px solid var(--border-color, var(--smm-border, #334155));background:rgba(15,23,42,0.45);border-radius:12px;margin-bottom:10px;overflow:hidden",
            components: [
              {
                tagName: "div",
                style:
                  "padding:14px 18px;font-size:14px;font-weight:650;color:var(--text-primary, var(--smm-text, #f1f5f9));cursor:pointer;display:flex;justify-content:space-between;align-items:center;user-select:none",
                content: "Question " + n + " <span>&#9660;</span>",
              },
              {
                tagName: "div",
                style:
                  "padding:0 18px 16px;font-size:14px;color:#94a3b8;line-height:1.65",
                content: "Answer " + n,
              },
            ],
          });
          items = listContainer.components(); // refresh reference
        }
        // Remove excess items
        while (items.length > count) {
          items.last().remove();
          items = listContainer.components();
        }
      },
    },
  });

  var faqData = [
    {
      q: "How long does it take to deliver orders?",
      a: "Most orders start within a few minutes and complete within 24\u201372 hours depending on the service.",
    },
    {
      q: "What happens if my order doesn't complete?",
      a: "If an order is incomplete, you can request a refill or refund from the orders page.",
    },
    {
      q: "Are the services safe for my accounts?",
      a: "Yes, all our services use safe and natural-looking methods to protect your accounts.",
    },
  ];

  var faqItemStyle =
    "border:1px solid var(--border-color, var(--smm-border, #334155));background:rgba(15,23,42,0.45);border-radius:12px;margin-bottom:10px;overflow:hidden";
  var faqQStyle =
    "padding:14px 18px;font-size:14px;font-weight:650;color:var(--text-primary, var(--smm-text, #f1f5f9));cursor:pointer;display:flex;justify-content:space-between;align-items:center;user-select:none";
  var faqAStyle =
    "padding:0 18px 16px;font-size:14px;color:#94a3b8;line-height:1.65";

  // bm.add('faq-accordion') deferred to setTimeout below

  /* =========================================================
     11. NEWS SLIDER
  ========================================================= */
  dc.addType("news-slider", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "number",
            name: "max_items",
            label: "Max Items",
            default: 5,
            changeProp: 1,
          },
        ],
      },
    },
  });

  var slideStyle = "min-width:100%;padding:24px;box-sizing:border-box";

  // bm.add('news-slider') deferred to setTimeout below

  /* =========================================================
     12. ROW CONTAINER
  ========================================================= */
  dc.addType("row-container", {
    model: {
      defaults: {
        tagName: "div",
        droppable: true,
        traits: [
          {
            type: "number",
            name: "columns",
            label: "Columns",
            default: 2,
            changeProp: 1,
          },
          {
            type: "text",
            name: "gap",
            label: "Gap (CSS)",
            default: "16px",
            changeProp: 1,
          },
          {
            type: "text",
            name: "padding",
            label: "Padding (CSS)",
            default: "8px",
            changeProp: 1,
          },
        ],
      },
      init: function () {
        this.on("change:columns", function () {
          var cols = Math.max(
            1,
            Math.min(12, parseInt(this.get("columns"), 10) || 2),
          );
          this.addStyle({
            "grid-template-columns": "repeat(" + cols + ", minmax(0, 1fr))",
          });
        });
        this.on("change:gap", function () {
          this.addStyle({ gap: this.get("gap") });
        });
        this.on("change:padding", function () {
          this.addStyle({ padding: this.get("padding") });
        });
      },
    },
  });

  bm.add("row-container", {
    label: "Row",
    category: "Layout",
    media: icons.row,
    content: {
      type: "row-container",
      attributes: { "data-gjs-type": "row-container" },
      droppable: true,
      style: {
        display: "grid",
        "grid-template-columns": "repeat(12, 1fr)",
        gap: "20px",
        width: "100%",
        "box-sizing": "border-box",
        "min-height": "80px",
        padding: "20px",
        background: "var(--card-bg, var(--smm-surface, #111827))",
        border: "1px solid var(--border-color, var(--smm-border, #334155))",
        "border-radius": "18px",
      },
      components: [
        {
          tagName: "div",
          type: "column-block",
          attributes: { "data-gjs-type": "column-block" },
          droppable: true,
          style: {
            "grid-column": "span 6",
            "min-height": "96px",
            padding: "20px",
            background: "rgba(15, 23, 42, 0.45)",
            border: "1px solid var(--border-color, var(--smm-border, #334155))",
            "border-radius": "14px",
            display: "flex",
            "flex-direction": "column",
            gap: "8px",
            "box-sizing": "border-box",
          },
          components: [
            {
              tagName: "h4",
              style:
                "font-size:17px;font-weight:700;color:var(--text-primary, var(--smm-text, #f1f5f9));margin:0;line-height:1.35",
              content: "Left column",
            },
            {
              tagName: "p",
              style: "font-size:14px;color:#94a3b8;margin:0;line-height:1.6",
              content:
                "Edit this text or drag any element into this column.",
            },
          ],
        },
        {
          tagName: "div",
          type: "column-block",
          attributes: { "data-gjs-type": "column-block" },
          droppable: true,
          style: {
            "grid-column": "span 6",
            "min-height": "96px",
            padding: "20px",
            background: "rgba(15, 23, 42, 0.45)",
            border: "1px solid var(--border-color, var(--smm-border, #334155))",
            "border-radius": "14px",
            display: "flex",
            "flex-direction": "column",
            gap: "8px",
            "box-sizing": "border-box",
          },
          components: [
            {
              tagName: "h4",
              style:
                "font-size:17px;font-weight:700;color:var(--text-primary, var(--smm-text, #f1f5f9));margin:0;line-height:1.35",
              content: "Right column",
            },
            {
              tagName: "p",
              style: "font-size:14px;color:#94a3b8;margin:0;line-height:1.6",
              content:
                "Place a second card, image, or button side-by-side here.",
            },
          ],
        },
      ],
    },
  });

  /* =========================================================
     13. COLUMN BLOCK
  ========================================================= */
  dc.addType("column-block", {
    model: {
      defaults: {
        tagName: "div",
        droppable: true,
        traits: [
          {
            type: "select",
            name: "col_width",
            label: "Column Width",
            options: [
              { id: "1", name: "1/12 (8%)" },
              { id: "2", name: "2/12 (17%)" },
              { id: "3", name: "3/12 (25%)" },
              { id: "4", name: "4/12 (33%)" },
              { id: "5", name: "5/12 (42%)" },
              { id: "6", name: "6/12 (50%)" },
              { id: "7", name: "7/12 (58%)" },
              { id: "8", name: "8/12 (67%)" },
              { id: "9", name: "9/12 (75%)" },
              { id: "10", name: "10/12 (83%)" },
              { id: "11", name: "11/12 (92%)" },
              { id: "12", name: "12/12 (100%)" },
            ],
            default: "6",
            changeProp: 1,
          },
          {
            type: "text",
            name: "padding",
            label: "Padding (CSS)",
            default: "20px",
            changeProp: 1,
          },
        ],
      },
      init: function () {
        this.on("change:col_width", this.updateColumnWidth, this);
        this.on("change:padding", function () {
          this.addStyle({ padding: this.get("padding") });
        });
      },
      updateColumnWidth: function () {
        var width = String(this.get("col_width") || "6");
        this.addStyle({ "grid-column": "span " + width });
      },
    },
  });

  bm.add("column-block", {
    label: "Column",
    category: "Layout",
    media: icons.column,
    content: {
      type: "column-block",
      attributes: { "data-gjs-type": "column-block" },
      droppable: true,
      style:
        "grid-column:span 6;min-height:100px;background:var(--card-bg, var(--smm-surface, #111827));border:1px solid var(--border-color, var(--smm-border, #334155));border-radius:14px;box-sizing:border-box;padding:20px;display:flex;flex-direction:column;gap:8px",
      components: [
        {
          tagName: "h4",
          style:
            "font-size:17px;font-weight:700;color:var(--text-primary, var(--smm-text, #f1f5f9));margin:0;line-height:1.35",
          content: "Column container",
        },
        {
          tagName: "p",
          style: "font-size:14px;color:#94a3b8;margin:0;line-height:1.6",
          content: "Drag elements into this column or click to edit this text.",
        },
      ],
    },
  });

  /* =========================================================
     14. SPACER
  ========================================================= */
  dc.addType("spacer", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "height",
            label: "Height",
            default: "30px",
            changeProp: 1,
          },
        ],
      },
      init: function () {
        this.on("change:height", function () {
          this.addStyle({ height: this.get("height") });
        });
      },
    },
  });

  // bm.add('spacer') deferred to setTimeout below

  /* =========================================================
     15. DIVIDER
  ========================================================= */
  dc.addType("divider", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "color",
            name: "color",
            label: "Color",
            default: "#e5e7eb",
            changeProp: 1,
          },
          {
            type: "text",
            name: "thickness",
            label: "Thickness",
            default: "1px",
            changeProp: 1,
          },
          { type: "text", name: "margin", label: "Margin", default: "20px 0" },
        ],
      },
      init: function () {
        this.on("change:color", function () {
          this.addStyle({ "border-top-color": this.get("color") });
        });
        this.on("change:thickness", function () {
          this.addStyle({ "border-top-width": this.get("thickness") });
        });
        this.on("change:margin", function () {
          this.addStyle({ margin: this.get("margin") });
        });
      },
    },
  });

  // bm.add('divider') deferred to setTimeout below

  /* =========================================================
     BASIC HTML BLOCKS (replace grapesjs-preset-webpage)
     These go in 'Layout' category so they appear on ALL pages
     including header, footer, login, signup, terms, blog.
  ========================================================= */

  // Custom HTML Block (opaque)
  dc.addType("smm-custom-html", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        editable: false,
        selectable: true,
        bldSourceHtml: "<p>Your custom HTML here...</p>",
        components: [],
        traits: [
          {
            type: "textarea",
            name: "bldSourceHtml",
            label: "HTML source",
            changeProp: 1,
          },
        ],
      },
      init: function () {
        this.listenTo(this, "change:bldSourceHtml", this.renderOpaqueSource);
        this.renderOpaqueSource();
      },
      renderOpaqueSource: function () {
        var source = String(this.get("bldSourceHtml") || "");
        this.set("content", source, { silent: true });
        this.components([]);
      },
      toHTML: function () {
        return String(this.get("bldSourceHtml") || "");
      },
    },
  });
  bm.add("smm-custom-html", {
    label: "Custom HTML",
    category: "Advanced",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f3f4f6"/><text x="3" y="18" font-size="11" fill="#374151" font-weight="bold">&lt;/&gt;</text></svg>',
    content: {
      type: "smm-custom-html",
      bldSourceHtml: "<p>Your custom HTML here...</p>",
      attributes: {
        "data-gjs-type": "smm-custom-html",
        "data-bld-block-id": "smm-custom-html",
      },
    },
  });

  // Regenerate identity during all duplicate operations
  function regenerateTreeIdentity(component) {
    if (!component) return;
    if (typeof opts.ensureStableInstance === "function") {
      opts.ensureStableInstance(component, true);
    }
    if (typeof component.components === "function") {
      component.components().forEach(regenerateTreeIdentity);
    }
  }

  // Text Block
  dc.addType("smm-text", {
    model: {
      defaults: {
        tagName: "div",
        droppable: false,
        traits: [
          {
            type: "text",
            name: "placeholder",
            label: "Placeholder",
            default: "Edit this text...",
          },
        ],
      },
    },
  });
  bm.add("smm-text", {
    label: "Text",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f3f4f6"/><text x="4" y="16" font-size="12" fill="#374151" font-weight="bold">T</text></svg>',
    content: {
      type: "smm-text",
      tagName: "p",
      style:
        "font-size:16px;line-height:1.6;color:#cbd5e1;margin:0;padding:8px 0",
      content:
        "Click to edit this text block. You can change the font, size, color, and alignment from the Styles panel on the right.",
    },
  });

  // Heading Block
  bm.add("smm-heading", {
    label: "Heading",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f3f4f6"/><text x="3" y="17" font-size="14" fill="#111827" font-weight="900">H1</text></svg>',
    content: {
      tagName: "h2",
      style:
        "font-size:28px;font-weight:700;color:#e2e8f0;margin:0 0 16px;line-height:1.2",
      content: "Section Heading",
    },
  });

  // Image Block
  bm.add("smm-image", {
    label: "Image",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0f9ff"/><rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="#0ea5e9" stroke-width="2"/><circle cx="8" cy="10" r="2" fill="#0ea5e9"/><polyline points="3,19 9,13 13,16 17,11 21,15" fill="none" stroke="#0ea5e9" stroke-width="1.5"/></svg>',
    content: {
      tagName: "img",
      style: "max-width:100%;height:auto;display:block;border-radius:8px",
      attributes: {
        src: 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAZAAAADICAIAAABJdyC1AAAACXBIWXMAAA7EAAAOxAGVKw4bAAAEN0lEQVR4nO3aMU7jQABA0bDau1FTcUYqas4Fot4CKcrajjNOgpIP74liiZ3x4JU/9oSH94/PHUDBn1tPAGCUYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARmCBWQIFpAhWECGYAEZggVkCBaQIVhAhmABGYIFZAgWkCFYQIZgARl/bz2BpJfXt8Nvn58e55sOX5xsXdy0cqDx/X+MX/uDs84d1mb7a+nra/d/v+7kGnt5fZtU9TdPgx/DHdY289/8z0+P49fkneTs/jlRLBKsKxi8ulaeFleeMSf7nDzW4VCLbznjfnBe5MWn4MPXT05j5HCTo+x/Nxz+49gkF2eyf+/i1gvPxmRuiz/C4gwZ9/D+8XnrOZSMXHsr+6wUZHIJLV4Dly9+LQ6+dahjg6zvucnKUIvn5Ng5XHx9cPJnn42R8S3Sncca1o0tPmOuF+1ax5ovwA2aLN5dPuDl5idtfefdN5yNyfi74ydq64TZ80jICV/3KSMfjN7Q2XPY+saTZ4NvJVhXcLgm8h32F8mtLoz5Hd/hZG5+ua6sZ837cuxuaNz62eBbeSTcZv7gcOH9xeKA68u6W+0HnAwyvmpz7LiDkz+56boW1/sP/wzly6bJb9pn7rxjMWfR/RyDz0frz03jn3Cdt1I7MpOrf0o4H3Pr4QY/g1tcdN/vf2zT1slvmuHu1H+QB8nLCRY/2RU/uOQeCBY/3PodFi2CBWRYdAcyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgAzBAjIEC8gQLCBDsIAMwQIyBAvIECwgQ7CADMECMgQLyBAsIEOwgIx/+PvCFgtAZz4AAAAASUVORK5CYII=',
        alt: "Image",
      },
    },
  });

  // Button Block
  bm.add("smm-button", {
    label: "Button",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ede9fe"/><rect x="3" y="8" width="18" height="8" rx="4" fill="#7c3aed"/><text x="12" y="14" text-anchor="middle" font-size="7" fill="#fff" font-weight="bold">Button</text></svg>',
    content: {
      tagName: "a",
      style:
        "display:inline-block;padding:10px 24px;background:#4f46e5;color:#fff;border-radius:6px;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer",
      attributes: { href: "#" },
      content: "Click me",
    },
  });

  // Link Block
  bm.add("smm-link", {
    label: "Link",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0fdf4"/><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" fill="none" stroke="#16a34a" stroke-width="2"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" fill="none" stroke="#16a34a" stroke-width="2"/></svg>',
    content: {
      tagName: "a",
      style: "color:#818cf8;font-size:14px;text-decoration:underline",
      attributes: { href: "#" },
      content: "Link text",
    },
  });

  // Custom HTML Block (Layout)
  bm.add("smm-custom-html", {
    label: "Custom HTML",
    category: "Layout",
    media:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef3c7"/><polyline points="8,9 4,12 8,15" fill="none" stroke="#d97706" stroke-width="2"/><polyline points="16,9 20,12 16,15" fill="none" stroke="#d97706" stroke-width="2"/><line x1="11" y1="7" x2="13" y2="17" stroke="#d97706" stroke-width="2"/></svg>',
    content: {
      type: "smm-custom-html",
      bldSourceHtml: "<p>Your custom HTML here...</p>",
      attributes: {
        "data-gjs-type": "smm-custom-html",
        "data-bld-block-id": "smm-custom-html",
      },
    },
  });

  // Curated editable layouts: native components, no scripts or duplicate forms.
  // Styles travel with each component, including in saved reusable sections.
  var design = {
    ink: "var(--text-primary, var(--smm-text, #f1f5f9))",
    muted: "var(--text-secondary, var(--smm-muted, #94a3b8))",
    surface: "var(--card-bg, var(--smm-surface, #111827))",
    subSurface: "rgba(15, 23, 42, 0.55)",
    border: "var(--border-color, var(--smm-border, #334155))",
    accent: "var(--primary-color, var(--smm-primary, #6366f1))"
  };
  function copyStyle(base, extra) { return Object.assign({}, base, extra || {}); }
  function textNode(tag, content, extra) {
    return { tagName: tag, content: content, style: copyStyle({
      margin: "0", color: design.ink, "line-height": "1.65",
      "overflow-wrap": "anywhere", "font-family": "inherit"
    }, extra) };
  }
  function titleNode(content) {
    return textNode("h2", content, { "font-size": "clamp(24px, 4vw, 36px)",
      "font-weight": "750", "letter-spacing": "-0.03em", "line-height": "1.2" });
  }
  function actionNode(label, href) {
    return { tagName: "a", content: label, attributes: { href: href }, style: {
      display: "inline-flex", "align-items": "center", "justify-content": "center",
      padding: "12px 22px", "min-height": "44px", "box-sizing": "border-box",
      "max-width": "100%", "white-space": "normal", "text-align": "center",
      background: "linear-gradient(135deg, #4f46e5, #6366f1)", color: "#ffffff",
      "border-radius": "12px", "box-shadow": "0 6px 18px rgba(79, 70, 229, 0.28)",
      "font-size": "14px", "font-weight": "700", "text-decoration": "none",
      "line-height": "1.4", "overflow-wrap": "anywhere"
    } };
  }
  function cardNode(title, description, number) {
    var badgeLabel = number || "HIGHLIGHT";
    return { tagName: "div", style: { padding: "24px", background: design.subSurface,
      border: "1px solid " + design.border, "border-radius": "18px", "min-width": "0",
      "box-shadow": "0 8px 24px rgba(0, 0, 0, 0.14)",
      display: "flex", "flex-direction": "column", gap: "12px", "box-sizing": "border-box" },
      components: [
        textNode("span", badgeLabel, {
          display: "inline-flex", "align-items": "center", "justify-content": "center",
          "align-self": "flex-start", padding: "4px 10px", "border-radius": "99px",
          background: "rgba(99, 102, 241, 0.15)", border: "1px solid rgba(129, 140, 248, 0.35)",
          color: "#a5b4fc", "font-size": "11px", "font-weight": "700", "letter-spacing": "0.08em",
          "text-transform": "uppercase", "line-height": "1.3"
        }),
        textNode("h3", title, { "font-size": "19px", "font-weight": "700", "line-height": "1.3" }),
        textNode("p", description, { "font-size": "15px", color: design.muted })
      ] };
  }
  function gridNode(cards) {
    return { tagName: "div", style: { display: "grid", gap: "18px",
      "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 220px), 1fr))",
      "min-width": "0" }, components: cards };
  }
  function sectionNode(label, eyebrow, title, description, children) {
    return { type: "bld-section", tagName: "section", attributes: {
      "data-bld-type": "section", "data-bld-label": label }, style: {
      padding: "clamp(24px, 5vw, 52px)", margin: "16px 0", width: "100%",
      "box-sizing": "border-box", "border-radius": "24px",
      border: "1px solid " + design.border, background: design.surface,
      "box-shadow": "0 12px 32px rgba(0, 0, 0, 0.18)",
      display: "flex", "flex-direction": "column", gap: "24px", "min-width": "0"
    }, components: [{ tagName: "div", style: { display: "flex", "flex-direction": "column",
      gap: "12px", "max-width": "720px" }, components: [
      textNode("p", eyebrow, {
        display: "inline-flex", "align-self": "flex-start", padding: "5px 12px",
        "border-radius": "99px", background: "rgba(99, 102, 241, 0.14)",
        border: "1px solid rgba(129, 140, 248, 0.32)", color: "#a5b4fc",
        "font-size": "11px", "font-weight": "700", "letter-spacing": "0.1em",
        "text-transform": "uppercase", "line-height": "1.3"
      }),
      titleNode(title),
      textNode("p", description, { "font-size": "16px", color: design.muted })
    ] }].concat(children) };
  }
  function stepsSection(label, title, description, items) {
    return sectionNode(label, "Step-by-step guide", title, description,
      [gridNode(items.map(function (item, index) {
        return cardNode(item[0], item[1], "STEP 0" + (index + 1));
      }))]);
  }
  var curatedSections = [
    ["section-getting-started", "Getting started", stepsSection("Getting started", "Your next steps, made simple",
      "Everything you need to begin is right here.", [["Explore services", "Compare available services and read their descriptions before choosing."],
      ["Add your balance", "Choose an available payment method on the Add funds page."],
      ["Place your first order", "Enter the required link and quantity, then review the details before submitting."]])],
    ["section-order-guide", "Order checklist", stepsSection("Order checklist", "A quick check before you order",
      "A few small details can help your order go smoothly.", [["Read the description", "Check the service requirements, minimum quantity and delivery information."],
      ["Use the correct link", "Paste the exact public profile or post link requested by the service."],
      ["Review your details", "Confirm the selected service, link and quantity in the order form."]])],
    ["section-order-status-guide", "Order status guide", stepsSection("Order status guide", "Understand your order progress",
      "Use the order list to follow each order and find its latest status.", [["Pending or processing", "Your order is waiting to start or is being prepared."],
      ["In progress", "Delivery has started. Check your order details for updates."],
      ["Need a hand?", "If something looks wrong, include the order ID when you contact support."]])],
    ["section-funds-guide", "Payment guidance", stepsSection("Payment guidance", "Add funds with confidence",
      "Use the payment options provided in the form below.", [["Choose a method", "Read the instructions for the payment method you select."],
      ["Check the amount", "Confirm the currency, amount and any displayed fees before paying."],
      ["Keep your reference", "Save the transaction reference in case you need help with your payment."]])],
    ["section-support-guide", "Better support requests", stepsSection("Better support requests", "Help us help you",
      "A clear support request makes it easier to understand what happened.", [["Choose a clear subject", "Briefly describe the issue, such as an order question or a payment query."],
      ["Include useful details", "Add the order ID or payment reference and explain what you expected."],
      ["Follow the conversation", "Check your ticket for replies. Keep passwords and private payment details out of messages."]])],
    ["section-account-help", "Account help", sectionNode("Account help", "Your account", "Welcome back. Pick up where you left off.",
      "Sign in using the form on this page to manage your orders and account.",
      [gridNode([cardNode("New here?", "Create an account to start exploring the panel.", "NEW ACCOUNT"),
        cardNode("Forgot your password?", "Use the password reset option to recover access safely.", "RECOVERY")])])],
    ["section-signup-intro", "Signup introduction", sectionNode("Signup introduction", "Get started", "One account. A simpler way to manage your orders.",
      "Create your account using the signup form, then explore the services available to you.",
      [gridNode([cardNode("Browse before ordering", "Read service descriptions and compare options.", "CATALOGUE"),
        cardNode("Stay organised", "Follow your orders and manage your balance in one place.", "DASHBOARD"),
        cardNode("Ask for help", "Use support tickets when you need assistance.", "SUPPORT")])])],
    ["section-account-security", "Account security tips", sectionNode("Account security tips", "Account security", "Keep access to your account safe",
      "A little care helps protect your account and personal information.",
      [gridNode([cardNode("Use a unique password", "Choose a password you do not use on other websites.", "PASSWORD"),
        cardNode("Keep credentials private", "Never share your password or verification code in a support ticket.", "PRIVACY"),
        cardNode("Verify account alerts", "Check your account email regularly for sign-in or password notices.", "ALERTS")])])],
    ["section-api-guide", "API getting started", stepsSection("API getting started", "Connect your workflow",
      "Use the API documentation on this page for the supported endpoints and request formats.",
      [["Read the documentation", "Check the authentication format and the available API actions."],
       ["Protect your API key", "Store your key securely and keep it out of public code or screenshots."],
       ["Start with a small request", "Review the response and error handling before scaling your integration."]])],
    ["section-referral-guide", "Referral steps", stepsSection("Referral steps", "Share your invitation",
      "Read the referral terms on this page before sharing your personal link.",
      [["Find your link", "Copy your personal referral link from the referral tools."],
       ["Share thoughtfully", "Send your link to people who may find the panel useful."],
       ["Follow your activity", "Check the referral information shown in your account for updates."]])],
    ["section-service-benefits", "Service discovery", sectionNode("Service discovery", "Explore the catalogue", "Find the right service for your next project",
      "Compare options carefully and choose a service that matches your needs.",
      [gridNode([cardNode("Clear descriptions", "Understand requirements and delivery details before ordering.", "CLARITY"),
        cardNode("Flexible quantities", "Check each service's minimum and maximum order quantities.", "FLEXIBLE"),
        cardNode("Easy tracking", "Return to your orders page to follow delivery progress.", "LIVE STATUS")])])],
    ["section-help-intro", "Help centre introduction", sectionNode("Help centre introduction", "Help centre", "Answers for your next step",
      "Start with the questions below. If you still need help, contact support with a clear description of your issue.",
      [gridNode([cardNode("Ordering", "Learn how to choose a service and prepare your order details.", "ORDERS"),
        cardNode("Payments", "Find information about balances and available payment methods.", "BALANCE"),
        cardNode("Your account", "Get help with signing in and managing access.", "ACCESS")])])],
    ["section-terms-intro", "Terms introduction", sectionNode("Terms introduction", "Before you begin", "Know what to expect",
      "Read the terms below before using the panel. Contact support if any part is unclear.",
      [gridNode([cardNode("Service requirements", "Review service descriptions and the terms that apply to your orders.", "GUIDELINES"),
        cardNode("Account responsibility", "Keep your account details accurate and your login credentials secure.", "SAFETY")])])],
    ["section-news-intro", "News introduction", sectionNode("News introduction", "From the panel", "Updates, guides and useful ideas",
      "Explore the latest published articles, service releases, and practical campaign tips below.",
      [gridNode([cardNode("Service updates", "New catalog additions, speed improvements, and category announcements.", "RELEASES"),
        cardNode("Growth guides", "Practical tips for planning campaigns and choosing the right delivery speed.", "GUIDES"),
        cardNode("Platform notices", "Important maintenance windows, billing updates, and account tips.", "NOTICES")])])],
    ["section-article-callout", "Article callout", sectionNode("Article callout", "A useful reminder", "Put what you learned into practice",
      "Explore the service catalogue and read the descriptions before planning your next order.", [actionNode("Explore services", "/services")])],
    ["section-subscription-guide", "Scheduled orders guide", stepsSection("Scheduled orders guide", "Plan your recurring delivery",
      "Review the available options in the form or list on this page.", [["Check the settings", "Read the quantity, interval and scheduling requirements."],
      ["Review your schedule", "Confirm the timing and limits before starting."],
      ["Monitor activity", "Check your recurring orders for progress and changes."]])],
    ["section-reseller-guide", "Reseller introduction", stepsSection("Reseller introduction", "Plan your own panel",
      "Review the child panel details and requirements on this page before proceeding.", [["Review the offer", "Understand what is included, the price and the panel requirements."],
      ["Prepare your details", "Have your domain and the requested configuration ready."],
      ["Follow the instructions", "Use the existing form and contact support if you need clarification."]])],
    ["section-footer-help", "Footer support strip", sectionNode("Footer support strip", "Need a hand?", "We're here to help you find your next step",
      "Browse common questions or open a support ticket from your account.", [actionNode("Read common questions", "/faq")])],
    ["section-platform-showcase", "Social platforms showcase", sectionNode("Social platforms showcase", "Supported networks", "Campaigns across every major social platform",
      "Browse dedicated categories for creators, brands, and agencies with clear delivery speeds on every service.",
      [gridNode([
        cardNode("Instagram", "Reels views, profile followers, story engagement, and post reach.", "IG"),
        cardNode("TikTok", "Short-form video views, creator followers, shares, and live engagement.", "TT"),
        cardNode("YouTube", "Channel subscribers, watch-time packages, video likes, and shorts reach.", "YT"),
        cardNode("Telegram", "Channel members, post views, reactions, and community growth options.", "TG"),
        cardNode("X / Twitter", "Post impressions, profile followers, reposts, and space listeners.", "X"),
        cardNode("Spotify & Audio", "Track plays, playlist followers, artist listeners, and podcast reach.", "SP")
      ])])],
    ["section-how-it-works", "How ordering works", sectionNode("How ordering works", "Simple workflow", "Launch your campaign in three quick steps",
      "No complicated setup required. Pick a service, paste your public link, and track progress live from your dashboard.",
      [gridNode([
        cardNode("Pick a service", "Filter by social network and read the service notes for speed and start time.", "STEP 01"),
        cardNode("Paste your link", "Enter your public profile or post URL and choose the exact quantity you need.", "STEP 02"),
        cardNode("Track live delivery", "Watch your order move from pending to completed right on your Orders page.", "STEP 03")
      ]), actionNode("Place an order", "/neworder")])],
    ["section-trust-guarantees", "Service guarantees & trust", sectionNode("Service guarantees & trust", "Why customers choose us", "Built for reliable delivery and peace of mind",
      "Every order is backed by transparent status tracking, clear service notes, and responsive support.",
      [gridNode([
        cardNode("Fast automated start", "Orders are queued immediately so your campaigns begin without manual delays.", "INSTANT QUEUE"),
        cardNode("Refill protection", "Eligible services include clearly marked refill coverage right on your orders list.", "REFILL READY"),
        cardNode("No password needed", "We only ever ask for your public post or profile link — never your login credentials.", "100% SAFE"),
        cardNode("Dedicated support team", "Open a ticket anytime with your order ID for fast, personal assistance.", "24/7 HELP")
      ])])],
    ["section-payment-methods", "Accepted payment methods", sectionNode("Accepted payment methods", "Instant balance top-ups", "Flexible ways to fund your account",
      "Add balance anytime using our supported checkout gateways. Your funds are credited automatically once confirmed.",
      [gridNode([
        cardNode("Cards & digital wallets", "Fast checkout with major debit/credit cards and supported regional wallets.", "INSTANT"),
        cardNode("Crypto & global transfers", "Top up with popular cryptocurrencies and international payment options.", "GLOBAL"),
        cardNode("Automatic balance credit", "Your account balance updates automatically as soon as payment is confirmed.", "AUTO CREDIT")
      ])])],
    ["section-reseller-benefits", "Reseller & VIP perks", sectionNode("Reseller & VIP perks", "Scale your agency", "Everything you need to run a high-volume SMM business",
      "Connect via API or launch a white-label child panel with automated order fulfilment.",
      [gridNode([
        cardNode("Wholesale reseller rates", "Access competitive per-1,000 pricing designed for agencies and bulk buyers.", "WHOLESALE"),
        cardNode("Full API automation", "Sync services, submit orders, and check statuses automatically from your own site.", "REST API"),
        cardNode("White-label child panel", "Use your own domain, branding, and custom pricing while we handle the infrastructure.", "WHITE LABEL")
      ])])],
    ["section-support-channels", "Support channels & response times", sectionNode("Support channels & response times", "Customer care", "How to get the fastest resolution for your request",
      "Our support team reviews tickets in the order they arrive. Include your order ID or transaction reference for priority handling.",
      [gridNode([
        cardNode("Order delivery questions", "Share the Order ID from your Orders page so our team can inspect the delivery log.", "ORDER ID"),
        cardNode("Balance & payment help", "Include your payment gateway name, amount, and transaction reference number.", "BILLING"),
        cardNode("Service & API enquiries", "Ask about bulk volume, custom child panels, or API integration details.", "PARTNERS")
      ])])],
    ["section-api-examples", "API endpoints overview", sectionNode("API endpoints overview", "Developer reference", "Standard HTTP POST endpoints for your integration",
      "Send requests to our API URL using your secret API key. All responses are returned in clean JSON format.",
      [gridNode([
        cardNode("action = services", "Fetch the complete list of active services, categories, rates, and min/max limits.", "GET CATALOGUE"),
        cardNode("action = add", "Submit a new order by passing the service ID, target link, and desired quantity.", "CREATE ORDER"),
        cardNode("action = status", "Query the live status, start count, and remaining quantity for one or more order IDs.", "CHECK STATUS"),
        cardNode("action = balance", "Retrieve your current available account balance and currency code.", "GET BALANCE")
      ])])],
    ["section-coupon-guide", "Redeeming promo codes", stepsSection("Redeeming promo codes", "How to apply your voucher or promo code",
      "Have a promotional code? Follow these three steps to credit the bonus directly to your account balance.",
      [["Enter your code", "Type or paste your exact promo code into the coupon field on this page."],
       ["Redeem instantly", "Submit the form to validate the code and apply the credit to your balance."],
       ["Use on any service", "Your bonus funds are added to your main balance and ready for your next order."]])],
    ["section-header-promo", "Top announcement strip", sectionNode("Top announcement strip", "Limited-time update", "New high-speed services and instant balance bonuses are live",
      "Explore our updated catalogue or top up your account balance to get started right away.", [actionNode("View services", "/services")])],
    ["section-footer-links", "Footer summary & quick links", sectionNode("Footer summary & quick links", "Stay connected", "Quick navigation and helpful resources",
      "Bookmark your most-used pages or reach out to our support team whenever you need assistance.",
      [gridNode([
        cardNode("Popular pages", "Jump straight to New Order, Services Catalogue, Add Funds, or Order History.", "NAVIGATION"),
        cardNode("Developer & Reseller", "Connect your store with our REST API or launch your own branded child panel.", "SOLUTIONS"),
        cardNode("Help & Policies", "Read our FAQ, review the Terms of Service, or open a 24/7 support ticket.", "SUPPORT")
      ])])]
  ];
  function styleTree(node, color) {
    if (node.style && node.style.color) node.style.color = color;
    if (Array.isArray(node.components)) node.components.forEach(function (child) { styleTree(child, color); });
  }
  function splitDesign(section, tinted) {
    var intro = section.components[0];
    var body = { tagName: "div", style: { flex: "1 1 340px", "min-width": "0",
      display: "flex", "flex-direction": "column", gap: "16px" }, components: section.components.slice(1) };
    intro.style = copyStyle(intro.style, { flex: "1 1 280px", "max-width": "none",
      padding: "28px", "box-sizing": "border-box", "border-radius": "20px",
      background: design.subSurface, border: "1px solid " + design.border });
    if (tinted) {
      intro.style.background = "linear-gradient(145deg, #1e1b4b, #312e81 60%, #4338ca)";
      intro.style.border = "1px solid rgba(165, 180, 252, 0.3)";
      styleTree(intro, "#ffffff");
    }
    section.style = copyStyle(section.style, { "flex-direction": "row", "flex-wrap": "wrap",
      "align-items": "stretch", gap: "28px", padding: "clamp(20px, 4vw, 36px)" });
    section.components = [intro, body];
    return section;
  }
  function checklistDesign(section) {
    var list = section.components[1];
    if (!list || !Array.isArray(list.components)) return section;
    list.style = { display: "flex", "flex-direction": "column", gap: "12px", "min-width": "0" };
    list.components.forEach(function (card, index) {
      card.style = { display: "grid", "grid-template-columns": "48px minmax(0, 1fr)",
        "column-gap": "18px", "row-gap": "6px", padding: "20px 22px", "min-width": "0",
        "border-radius": "16px", background: design.subSurface,
        border: "1px solid " + design.border };
      card.components[0].content = "0" + (index + 1);
      card.components[0].style = { "grid-row": "span 2", width: "44px", height: "44px",
        display: "flex", "align-items": "center", "justify-content": "center",
        "border-radius": "14px", border: "1px solid rgba(129, 140, 248, 0.4)",
        "font-size": "14px", "font-weight": "800", color: "#a5b4fc",
        background: "rgba(99, 102, 241, 0.16)", padding: "0" };
      card.components[1].style["font-size"] = "18px";
      card.components[2].style["font-size"] = "15px";
    });
    return section;
  }
  function bannerDesign(section, compact) {
    section.style = copyStyle(section.style, {
      background: "linear-gradient(125deg, #172554 0%, #312e81 55%, #4338ca 100%)",
      border: "1px solid rgba(165, 180, 252, 0.32)",
      padding: compact ? "26px 30px" : "clamp(28px, 5vw, 52px)"
    });
    styleTree(section.components[0], "#ffffff");
    if (compact) {
      section.style["flex-direction"] = "row";
      section.style["flex-wrap"] = "wrap";
      section.style["align-items"] = "center";
      section.style["justify-content"] = "space-between";
      section.components[0].style.flex = "1 1 280px";
      section.components[0].components[1].style["font-size"] = "clamp(20px, 3vw, 26px)";
    }
    return section;
  }
  var layoutFamilies = {
    "section-getting-started": "cards", "section-order-guide": "checklist",
    "section-order-status-guide": "checklist", "section-funds-guide": "split",
    "section-support-guide": "checklist", "section-account-help": "split-tinted",
    "section-signup-intro": "split-tinted", "section-account-security": "cards",
    "section-api-guide": "checklist", "section-referral-guide": "split-tinted",
    "section-service-benefits": "cards", "section-help-intro": "split",
    "section-terms-intro": "split", "section-news-intro": "banner",
    "section-article-callout": "compact", "section-subscription-guide": "checklist",
    "section-reseller-guide": "split-tinted", "section-footer-help": "compact",
    "section-platform-showcase": "cards", "section-how-it-works": "cards",
    "section-trust-guarantees": "cards", "section-payment-methods": "split",
    "section-reseller-benefits": "split-tinted", "section-support-channels": "cards",
    "section-api-examples": "cards", "section-coupon-guide": "checklist",
    "section-header-promo": "compact", "section-footer-links": "cards"
  };
  curatedSections.forEach(function (entry) {
    var family = layoutFamilies[entry[0]];
    var content = entry[2];
    if (entry[0] === "section-platform-showcase" && content.components[1] && Array.isArray(content.components[1].components)) {
      var platformColors = ["#db2777", "#0f172a", "#dc2626", "#0284c7", "#334155", "#16a34a"];
      content.components[1].components.forEach(function (card, idx) {
        card.components[0].style = {
          display: "flex", width: "44px", height: "44px", "align-items": "center",
          "justify-content": "center", "border-radius": "12px",
          background: platformColors[idx] || "#4f46e5", color: "#ffffff",
          border: "1px solid rgba(255,255,255,0.18)", "font-size": "14px", "font-weight": "800"
        };
      });
    }
    if (family === "checklist") content = checklistDesign(content);
    if (family === "split" || family === "split-tinted") content = splitDesign(content, family === "split-tinted");
    if (family === "banner" || family === "compact") content = bannerDesign(content, family === "compact");
    addBuilderBlock(entry[0], { label: entry[1], category: "Page Templates",
      bldStaticPreview: true, bldLayoutFamily: family, content: content });
  });

  // Refresh existing static templates while retaining their familiar IDs.
  var refreshedTemplates = {
    "template-services-grid": sectionNode("Services grid", "Our services", "Explore your next opportunity",
      "Read each service description in the catalogue for pricing and delivery details.",
      [gridNode([cardNode("Instagram", "Explore services for your Instagram content.", "IG"),
        cardNode("TikTok", "Find options for your TikTok projects.", "TT"), cardNode("YouTube", "Discover services for your video content.", "YT")])]),
    "template-faq-section": sectionNode("FAQ cards", "Common questions", "A little clarity goes a long way",
      "Edit these answers to match the way your panel works.", [gridNode([
        cardNode("How do I place an order?", "Choose a service, read its description and enter the required details in the order form.", "ORDERING"),
        cardNode("Where can I track my order?", "Open the Orders page to view the latest status and order details.", "TRACKING"),
        cardNode("How can I get help?", "Open a support ticket with your order ID or payment reference and a description of the issue.", "SUPPORT")])]),
    "template-blog-page": sectionNode("Article layout", "Guides & ideas", "Your article title goes here",
      "Add a short introduction that tells readers what they will learn.", [
        textNode("h3", "Start with the essentials", { "font-size": "24px", "font-weight": "700" }),
        textNode("p", "Share your main idea here. Keep each paragraph focused on one point and give readers practical details they can use.", { "font-size": "17px", "max-width": "720px" }),
        cardNode("Key takeaway", "Add a concise summary or one useful action for your reader.", "SUMMARY")])
  };
  refreshedTemplates["template-services-grid"].components[1].components.forEach(function (card, index) {
    card.components[0].content = ["IG", "TT", "YT"][index];
    card.components[0].style = { display: "flex", width: "48px", height: "48px",
      "align-items": "center", "justify-content": "center", "border-radius": "14px",
      background: ["#be185d", "#334155", "#b91c1c"][index], color: "#ffffff",
      "font-size": "15px", "font-weight": "750" };
  });
  refreshedTemplates["template-pricing-table"] = sectionNode("Pricing plans", "Compare your options",
    "A plan for your next step", "Example plans: replace the prices and details with your own offers before publishing.",
    [gridNode(["Starter", "Growth", "Scale"].map(function (name, index) {
      var card = cardNode(name, ["For smaller projects and a simple starting point.",
        "For an active schedule and growing projects.", "For larger projects with more demanding needs."][index], "PLAN 0" + (index + 1));
      card.components.push(textNode("p", ["$10", "$30", "$60"][index], {
        "font-size": "36px", "font-weight": "750", "letter-spacing": "-0.04em" }));
      card.components.push(textNode("p", "Example price \u00b7 edit to match your offer", { "font-size": "13px", color: design.muted }));
      card.components.push(actionNode("Browse services", "/services"));
      if (index === 1) card.style.border = "2px solid " + design.accent;
      return card;
    }))]);
  var featureContent = gridNode([cardNode("Clear service details", "Read requirements and delivery information before you order.", "01"),
    cardNode("Easy order tracking", "Follow progress from your account's order list.", "02"),
    cardNode("Help when you need it", "Send a support ticket with the details of your question.", "03")]);
  featureContent.type = "feature-cards-row";
  refreshedTemplates["feature-cards-row"] = featureContent;
  var welcomeContent = sectionNode("Welcome banner", "Your next project starts here", "A simpler way to manage your social media orders",
    "Explore services, compare options and track your progress from one account.", [actionNode("Explore services", "/services")]);
  welcomeContent.type = "hero-section";
  welcomeContent.style.background = "linear-gradient(135deg, #172554, #312e81)";
  function welcomeInk(node) {
    if (node.style && node.style.color) node.style.color = "#ffffff";
    if (Array.isArray(node.components)) node.components.forEach(welcomeInk);
  }
  welcomeInk(welcomeContent);
  refreshedTemplates["hero-section"] = welcomeContent;
  Object.keys(refreshedTemplates).forEach(function (id) {
    var block = bm.get(id);
    if (block) block.set({ content: normalizeBlockStyles(refreshedTemplates[id]), bldStaticPreview: true });
  });
  // Typography follows the page palette; actions and spacing are useful immediately.
  function improveBasic(id, style, content) {
    var block = bm.get(id);
    if (!block) return;
    var value = normalizeBlockStyles(block.get("content"));
    value = Object.assign({}, value, { style: copyStyle(value.style, style) });
    if (content !== undefined) value.content = content;
    block.set("content", value);
  }
  improveBasic("smm-text", { color: design.ink, "font-size": "16px", "line-height": "1.75",
    padding: "0", margin: "0 0 16px", "max-width": "72ch", "overflow-wrap": "anywhere" },
    "Share a short introduction, explain a benefit, or help your customers take their next step.");
  improveBasic("smm-heading", { color: design.ink, "font-size": "clamp(24px, 4vw, 36px)",
    "font-weight": "750", "letter-spacing": "-0.03em", "line-height": "1.2", "overflow-wrap": "anywhere" }, "Make your next step simple");
  improveBasic("smm-button", actionNode("Get started", "#").style, "Get started");
  improveBasic("smm-link", { color: "#818cf8", "font-size": "16px", "font-weight": "650",
    "text-decoration": "underline", "text-underline-offset": "4px", "line-height": "1.6", "overflow-wrap": "anywhere" }, "Learn more \u2192");
  improveBasic("smm-image", { width: "100%", "max-width": "640px", "border-radius": "18px",
    "object-fit": "cover", border: "1px solid " + design.border, "box-shadow": "0 10px 28px rgba(0, 0, 0, 0.18)" });
  var imageBlock = bm.get("smm-image");
  if (imageBlock) {
    var imageContent = Object.assign({}, imageBlock.get("content"));
    imageContent.attributes = Object.assign({}, imageContent.attributes, {
      src: "/assets/images/builder/image-placeholder.svg",
      alt: "Landscape illustration placeholder", width: "960", height: "600"
    });
    imageBlock.set("content", imageContent);
  }
  improveBasic("row-container", { padding: "20px", gap: "20px", "border-radius": "18px",
    background: design.surface, border: "1px solid " + design.border });
  improveBasic("column-block", { padding: "20px", "min-height": "100px", "border-radius": "14px",
    background: design.surface, border: "1px solid " + design.border, "min-width": "0" });
  improveBasic("bld-section", { padding: "clamp(24px, 4vw, 40px)", background: design.surface,
    border: "1px solid " + design.border, "border-radius": "20px" });

  var basicCard = cardNode("A benefit worth sharing", "Explain one useful idea in a short, easy-to-read paragraph.", "FEATURE");
  basicCard.style["max-width"] = "640px";
  basicCard.style.background = design.surface;
  var basicBadge = textNode("span", "Helpful tip", { display: "inline-flex", "align-items": "center",
    padding: "6px 14px", "border-radius": "99px", "font-size": "12px", "font-weight": "700",
    "letter-spacing": "0.06em", "text-transform": "uppercase",
    background: "rgba(99, 102, 241, 0.16)", color: "#c7d2fe", border: "1px solid rgba(129, 140, 248, 0.4)" });
  var basicList = { tagName: "ul", style: { margin: "0", padding: "20px 24px 20px 38px",
    display: "flex", "flex-direction": "column", gap: "10px", color: design.ink,
    background: design.surface, border: "1px solid " + design.border, "border-radius": "16px",
    "line-height": "1.7", "font-size": "16px", "max-width": "72ch", "box-sizing": "border-box" }, components: [
      textNode("li", "Explain a key benefit in a few clear words."),
      textNode("li", "Share an important delivery or service detail."),
      textNode("li", "Give your visitor a confident next step.") ] };
  var basicQuote = { tagName: "blockquote", style: { margin: "0", padding: "24px 28px",
    border: "1px solid " + design.border, "border-left": "4px solid " + design.accent,
    "border-radius": "16px", background: design.surface, "max-width": "720px",
    "box-shadow": "0 8px 24px rgba(0, 0, 0, 0.14)",
    display: "flex", "flex-direction": "column", gap: "10px", "box-sizing": "border-box" },
    components: [
      textNode("p", "\u201cHighlight one clear idea or customer takeaway you want visitors to remember.\u201d", { "font-size": "20px", "font-weight": "650", "line-height": "1.5" }),
      textNode("p", "Customer or team note \u00b7 Edit in the panel on the right", { "font-size": "13px", color: design.muted })
    ] };
  [["smm-card", "Card", basicCard], ["smm-badge", "Badge", basicBadge],
    ["smm-list", "Bullet list", basicList], ["smm-quote", "Quote", basicQuote]].forEach(function (entry) {
    addBuilderBlock(entry[0], { label: entry[1], category: "Layout", content: entry[2],
      media: '<svg viewBox="0 0 40 40" width="40" height="40" aria-hidden="true"><rect width="40" height="40" rx="8" fill="#e0e7ff"/>' + {
        "smm-card": '<rect x="7" y="9" width="26" height="22" rx="5" fill="#4338ca"/><path d="M12 16h16M12 23h11" stroke="#fff" stroke-width="2" stroke-linecap="round"/>',
        "smm-badge": '<rect x="4" y="13" width="32" height="14" rx="7" fill="#4338ca"/><circle cx="12" cy="20" r="2" fill="#fff"/><path d="M18 20h10" stroke="#fff" stroke-width="2" stroke-linecap="round"/>',
        "smm-list": '<g fill="#4338ca"><circle cx="9" cy="12" r="2"/><circle cx="9" cy="20" r="2"/><circle cx="9" cy="28" r="2"/></g><path d="M16 12h15M16 20h15M16 28h11" stroke="#4338ca" stroke-width="2" stroke-linecap="round"/>',
        "smm-quote": '<path d="M7 13h11v10h-5l-3 5H7Zm15 0h11v10h-5l-3 5h-3Z" fill="#4338ca"/>'
      }[entry[0]] + '</svg>' });
  });

  // Design packs may override existing block content and add new ready-made
  // sections. They run after all synchronous base blocks exist and before the
  // library is decorated/stamped, so new blocks inherit the standard data IDs
  // and library categories.
  if (
    window.ThemeBuilderDesignCore &&
    typeof window.ThemeBuilderDesignCore.install === "function"
  ) {
    window.ThemeBuilderDesignCore.install(editor);
  }

  // Stamp the synchronously registered blocks before the BlockManager can
  // render any DOM for them (deferred blocks are stamped again at the end
  // of the deferred registration callback below).
  stampBlockDataIds();

  /* =========================================================
     DEFERRED BLOCK REGISTRATION
     Register less-common blocks after main thread is free
  ========================================================= */
  setTimeout(function () {
    // Quick Order Form
    addBuilderBlock("quick-order-form", {
      label: "Quick Order Form",
      category: "SMM Forms",
      media: icons.quickOrder,
      content: {
        type: "quick-order-form",
        attributes: { "data-gjs-type": "quick-order-form" },
        style: cardStyle,
        components: [
          {
            tagName: "h3",
            style:
              "font-size:16px;font-weight:700;color:#e2e8f0;margin:0 0 16px",
            content: "New Order",
          },
          { tagName: "label", style: qofLabelStyle, content: "Category" },
          {
            tagName: "select",
            style: qofFieldStyle,
            components: [
              { tagName: "option", content: "\u2014 Select Category \u2014" },
              { tagName: "option", content: "Instagram" },
              { tagName: "option", content: "TikTok" },
              { tagName: "option", content: "YouTube" },
            ],
          },
          { tagName: "label", style: qofLabelStyle, content: "Service" },
          {
            tagName: "select",
            style: qofFieldStyle,
            components: [
              { tagName: "option", content: "\u2014 Select Service \u2014" },
            ],
          },
          { tagName: "label", style: qofLabelStyle, content: "Link" },
          {
            tagName: "input",
            attributes: { type: "text", placeholder: "https://..." },
            style: qofFieldStyle,
          },
          { tagName: "label", style: qofLabelStyle, content: "Quantity" },
          {
            tagName: "input",
            attributes: { type: "number", placeholder: "100", min: "1" },
            style: qofFieldStyle,
          },
          {
            tagName: "button",
            attributes: { type: "submit" },
            style: qofBtnStyle,
            content: "Submit Order",
          },
        ],
      },
    });

    // Mass Order Textarea
    addBuilderBlock("mass-order-textarea", {
      label: "Mass Order",
      category: "SMM Forms",
      media: icons.massOrder,
      content: {
        type: "mass-order-textarea",
        attributes: { "data-gjs-type": "mass-order-textarea" },
        style: cardStyle,
        components: [
          {
            tagName: "h3",
            style:
              "font-size:16px;font-weight:700;color:#e2e8f0;margin:0 0 6px",
            content: "Mass Order",
          },
          {
            tagName: "p",
            style:
              "font-size:12px;color:#64748b;margin:0 0 12px;line-height:1.5",
            content:
              "Format: <strong>service_id | link | quantity</strong> \u2014 one order per line",
          },
          {
            tagName: "textarea",
            style:
              "width:100%;min-height:140px;padding:10px 12px;border:1px solid #e5e7eb;border-radius:6px;font-size:13px;font-family:monospace;resize:vertical;box-sizing:border-box;margin-bottom:12px",
            attributes: { placeholder: "service_id|link|quantity" },
          },
          {
            tagName: "div",
            style:
              "display:flex;justify-content:space-between;align-items:center",
            components: [
              {
                tagName: "span",
                style: "font-size:12px;color:#475569",
                content: "0 / 100 orders",
              },
              {
                tagName: "button",
                attributes: { type: "submit" },
                style: qofBtnStyle + ";width:auto;padding:10px 20px",
                content: "Submit Orders",
              },
            ],
          },
        ],
      },
    });

    // Recent Orders Table
    addBuilderBlock("recent-orders-table", {
      label: "Recent Orders",
      category: "Data Lists",
      media: icons.ordersTable,
      content: {
        type: "recent-orders-table",
        attributes: { "data-gjs-type": "recent-orders-table" },
        style: cardStyle + ";padding:0;overflow:hidden",
        components: [
          {
            tagName: "div",
            style: headerBarStyle,
            components: [
              {
                tagName: "h3",
                style: h3CardTitleStyle,
                content: "Recent Orders",
              },
              {
                tagName: "a",
                style:
                  "font-size:13px;color:#818cf8;text-decoration:none;font-weight:600",
                content: "View all &rarr;",
              },
            ],
          },
          {
            tagName: "div",
            style: "overflow-x:auto",
            components: [
              {
                tagName: "table",
                style: "width:100%;border-collapse:collapse",
                components: [
                  {
                    tagName: "thead",
                    components: [
                      {
                        tagName: "tr",
                        components: [
                          { tagName: "th", style: thStyle, content: "ID" },
                          { tagName: "th", style: thStyle, content: "Service" },
                          { tagName: "th", style: thStyle, content: "Link" },
                          {
                            tagName: "th",
                            style: thStyle + ";text-align:center",
                            content: "Qty",
                          },
                          { tagName: "th", style: thStyle, content: "Status" },
                          { tagName: "th", style: thStyle, content: "Date" },
                        ],
                      },
                    ],
                  },
                  {
                    tagName: "tbody",
                    components: [
                      sampleRow("10042", "IG Followers", "Active"),
                      sampleRow("10041", "TikTok Views", "Completed"),
                      sampleRow("10040", "YT Likes", "Pending"),
                    ],
                  },
                ],
              },
            ],
          },
        ],
      },
    });

    // Services Preview
    addBuilderBlock("services-preview", {
      label: "Services List",
      category: "Data Lists",
      media: icons.servicesList,
      content: {
        type: "services-preview",
        attributes: { "data-gjs-type": "services-preview" },
        style: cardStyle + ";padding:0;overflow:hidden",
        components: [
          {
            tagName: "div",
            style: "padding:16px 20px;border-bottom:1px solid " + borderVar,
            components: [
              {
                tagName: "h3",
                style: h3CardTitleStyle,
                content: "Popular Services",
              },
            ],
          },
          {
            tagName: "div",
            style: "overflow-x:auto",
            components: [
              {
                tagName: "table",
                style: "width:100%;border-collapse:collapse",
                components: [
                  {
                    tagName: "thead",
                    components: [
                      {
                        tagName: "tr",
                        components: [
                          { tagName: "th", style: thStyle, content: "Service" },
                          {
                            tagName: "th",
                            style: thStyle,
                            content: "Platform",
                          },
                          { tagName: "th", style: thStyle, content: "Price" },
                          {
                            tagName: "th",
                            style: thStyle,
                            content: "Min \u2013 Max",
                          },
                        ],
                      },
                    ],
                  },
                  {
                    tagName: "tbody",
                    components: [
                      serviceRow(
                        "Instagram Followers",
                        "Instagram",
                        "0.50",
                        "100",
                        "100k",
                      ),
                      serviceRow(
                        "TikTok Views",
                        "TikTok",
                        "0.20",
                        "1000",
                        "1M",
                      ),
                      serviceRow(
                        "YouTube Subscribers",
                        "YouTube",
                        "2.00",
                        "50",
                        "10k",
                      ),
                      serviceRow(
                        "Telegram Members",
                        "Telegram",
                        "1.20",
                        "100",
                        "50k",
                      ),
                    ],
                  },
                ],
              },
            ],
          },
        ],
      },
    });

    // Announcement Banner
    addBuilderBlock("announcement-banner", {
      label: "Announcement Banner",
      category: "Marketing",
      media: icons.banner,
      content: {
        type: "announcement-banner",
        attributes: { "data-gjs-type": "announcement-banner" },
        style:
          "background:linear-gradient(135deg,#312e81 0%,#4f46e5 55%,#7c3aed 100%);border:1px solid rgba(129,140,248,0.35);border-radius:16px;padding:32px 36px;color:#fff;position:relative;overflow:hidden;box-shadow:0 16px 36px rgba(15,23,42,0.35)",
        components: [
          {
            tagName: "div",
            style:
              "position:absolute;right:-20px;top:-20px;width:120px;height:120px;border-radius:50%;background:rgba(255,255,255,.08)",
          },
          {
            tagName: "h2",
            classes: ["announce-heading"],
            style: "font-size:22px;font-weight:800;margin:0 0 10px;color:#fff;letter-spacing:-0.01em",
            content: "&#127881; Welcome to Our SMM Panel!",
          },
          {
            tagName: "p",
            classes: ["announce-desc"],
            style:
              "font-size:14px;color:rgba(255,255,255,.9);margin:0 0 20px;max-width:520px;line-height:1.65",
            content: "Get fast, reliable social media growth services at wholesale rates with 24/7 automated delivery.",
          },
          {
            tagName: "a",
            classes: ["announce-cta"],
            attributes: { href: "#" },
            style:
              "display:inline-block;background:#0f172a;color:#e0e7ff;border:1px solid rgba(255,255,255,0.2);padding:11px 24px;border-radius:10px;font-size:14px;font-weight:700;text-decoration:none",
            content: "Get Started",
          },
        ],
      },
    });

    // FAQ Accordion
    addBuilderBlock("faq-accordion", {
      label: "FAQ Accordion",
      category: "Marketing",
      media: icons.faq,
      content: {
        type: "faq-accordion",
        attributes: { "data-gjs-type": "faq-accordion" },
        style: cardStyle,
        components: [
          {
            tagName: "h3",
            style:
              "font-size:16px;font-weight:700;color:" + textPrimaryVar + ";margin:0 0 16px",
            content: "Frequently Asked Questions",
          },
          {
            tagName: "div",
            components: faqData.map(function (item) {
              return {
                tagName: "div",
                style: faqItemStyle,
                components: [
                  {
                    tagName: "div",
                    style: faqQStyle,
                    content: item.q + " <span>&#9660;</span>",
                  },
                  { tagName: "div", style: faqAStyle, content: item.a },
                ],
              };
            }),
          },
        ],
      },
    });

    // News Slider
    addBuilderBlock("news-slider", {
      label: "News Slider",
      category: "Marketing",
      media: icons.newsSlider,
      content: {
        type: "news-slider",
        attributes: { "data-gjs-type": "news-slider" },
        style: cardStyle + ";padding:0;overflow:hidden",
        components: [
          {
            tagName: "div",
            style: "display:flex;overflow-x:auto;position:relative",
            components: [
              {
                tagName: "div",
                style: slideStyle,
                components: [
                  {
                    tagName: "span",
                    style:
                      badgeBase +
                      ";background:rgba(59,130,246,0.18);color:#93c5fd;margin-bottom:8px;display:inline-block",
                    content: "Update",
                  },
                  {
                    tagName: "h4",
                    style:
                      "font-size:16px;font-weight:700;color:" + textPrimaryVar + ";margin:8px 0 6px",
                    content: "New services added: Telegram Channels & Groups",
                  },
                  {
                    tagName: "p",
                    style: "font-size:13px;color:#94a3b8;margin:0;line-height:1.6",
                    content:
                      "We have expanded our catalog with over 20 new high-retention Telegram services.",
                  },
                ],
              },
              {
                tagName: "div",
                style: slideStyle + ";opacity:0",
                components: [
                  {
                    tagName: "span",
                    style:
                      badgeBase +
                      ";background:rgba(16,185,129,0.18);color:#6ee7b7;margin-bottom:8px;display:inline-block",
                    content: "Promo",
                  },
                  {
                    tagName: "h4",
                    style:
                      "font-size:16px;font-weight:700;color:" + textPrimaryVar + ";margin:8px 0 6px",
                    content: "20% off all Instagram services this weekend",
                  },
                  {
                    tagName: "p",
                    style: "font-size:13px;color:#94a3b8;margin:0;line-height:1.6",
                    content:
                      "Limited time promotion \u2014 use code INSTA20 at checkout.",
                  },
                ],
              },
            ],
          },
          {
            tagName: "div",
            style: "display:flex;gap:6px;justify-content:center;padding:12px",
            components: [
              {
                tagName: "span",
                style:
                  "width:8px;height:8px;border-radius:50%;background:#6366f1;display:inline-block",
              },
              {
                tagName: "span",
                style:
                  "width:8px;height:8px;border-radius:50%;background:#334155;display:inline-block",
              },
              {
                tagName: "span",
                style:
                  "width:8px;height:8px;border-radius:50%;background:#334155;display:inline-block",
              },
            ],
          },
        ],
      },
    });

    // Divider
    addBuilderBlock("divider", {
      label: "Divider",
      category: "Layout",
      media:
        '<svg viewBox="0 0 24 24" width="28" height="28" xmlns="http://www.w3.org/2000/svg"><line x1="2" y1="12" x2="22" y2="12" stroke="#94a3b8" stroke-width="2"/></svg>',
      content: {
        type: "divider",
        tagName: "hr",
        attributes: {
          "data-gjs-type": "divider",
          "data-bld-origin": "custom",
          "data-bld-block-id": "divider",
        },
        style: "border:none;border-top:1px solid rgba(148,163,184,0.22);margin:24px 0;",
      },
    });

    // Spacer
    addBuilderBlock("spacer", {
      label: "Spacer",
      category: "Layout",
      media: icons.spacer,
      content: {
        type: "spacer",
        attributes: { "data-gjs-type": "spacer" },
        style: "height:32px;width:100%;display:block",
      },
    });

    // ── Stats Row Preset (4 cards) ────────────────────────────
    addBuilderBlock("stats-row-preset", {
      label: "4-Card Stats Row",
      category: "Layout",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f3f4f6"/><rect x="1" y="8" width="4" height="8" rx="1" fill="#6b7280" opacity=".6"/><rect x="7" y="8" width="4" height="8" rx="1" fill="#6b7280" opacity=".6"/><rect x="13" y="8" width="4" height="8" rx="1" fill="#6b7280" opacity=".6"/><rect x="19" y="8" width="4" height="8" rx="1" fill="#6b7280" opacity=".6"/></svg>',
      content: {
        type: "stats-row-preset",
        tagName: "div",
        droppable: true,
        attributes: {
          "data-gjs-type": "stats-row-preset",
          "data-bld-block-id": "stats-row-preset",
        },
        style: gridAuto200,
        components: [
          { type: "balance-widget", style: cardStyle },
          { type: "total-spent-card", style: cardStyle },
          { type: "active-orders-card", style: cardStyle },
          { type: "total-orders-card", style: cardStyle },
        ],
      },
    });

    // ── Full Dashboard Starter Preset ─────────────────────────
    addBuilderBlock("full-dashboard-preset", {
      label: "Full Dashboard",
      category: "Layout",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ede9fe"/><rect x="2" y="2" width="20" height="5" rx="1" fill="#7c3aed" opacity=".4"/><rect x="2" y="9" width="9" height="13" rx="1" fill="#7c3aed" opacity=".3"/><rect x="13" y="9" width="9" height="13" rx="1" fill="#7c3aed" opacity=".3"/></svg>',
      content: {
        type: "full-dashboard-preset",
        tagName: "div",
        droppable: true,
        attributes: {
          "data-gjs-type": "full-dashboard-preset",
          "data-bld-block-id": "full-dashboard-preset",
        },
        style:
          "display:flex;flex-direction:column;gap:20px;padding:24px;box-sizing:border-box;background:rgba(15,23,42,0.55);border:1px solid " +
          borderVar +
          ";border-radius:16px",
        components: [
          // Stats row
          {
            tagName: "div",
            droppable: true,
            style: gridAuto200,
            components: [
              { type: "balance-widget", style: cardStyle },
              { type: "total-spent-card", style: cardStyle },
              { type: "active-orders-card", style: cardStyle },
              { type: "total-orders-card", style: cardStyle },
            ],
          },
          // Middle row: order guidance + recent orders
          {
            tagName: "div",
            droppable: true,
            style: gridAuto260,
            components: [
              {
                tagName: "div",
                style:
                  cardStyle +
                  ";display:flex;flex-direction:column;justify-content:center;gap:10px;min-height:140px",
                components: [
                  {
                    tagName: "span",
                    style:
                      "display:inline-block;align-self:flex-start;padding:4px 10px;border-radius:999px;background:rgba(99,102,241,0.16);color:#a5b4fc;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em",
                    content: "Quick Start",
                  },
                  {
                    tagName: "h4",
                    style: "font-size:16px;font-weight:700;color:" + textPrimaryVar + ";margin:0",
                    content: "Ready to launch a new campaign?",
                  },
                  {
                    tagName: "p",
                    style: "font-size:13px;color:#94a3b8;margin:0;line-height:1.6",
                    content:
                      "Verify your target link is public, check service start times, and submit from the New Order page.",
                  },
                ],
              },
              {
                type: "recent-orders-table",
                style: cardStyle + ";padding:0;overflow:hidden",
              },
            ],
          },
          // Bottom row: services + faq
          {
            tagName: "div",
            droppable: true,
            style: gridAuto260,
            components: [
              {
                type: "services-preview",
                style: cardStyle + ";padding:0;overflow:hidden",
              },
              { type: "faq-accordion", style: cardStyle },
            ],
          },
        ],
      },
    });

    // ── Referral Widget ───────────────────────────────────────
    dc.addType("referral-widget", {
      model: {
        defaults: {
          tagName: "div",
          droppable: false,
          traits: [
            {
              type: "text",
              name: "label_text",
              label: "Label",
              default: "Your Referral Link",
              changeProp: 1,
            },
            {
              type: "text",
              name: "ref_prefix",
              label: "URL Prefix",
              default: "https://yoursite.com/r/",
              changeProp: 1,
            },
          ],
        },
      },
    });
    addBuilderBlock("referral-widget", {
      label: "Referral Widget",
      category: "Stats Cards",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#ecfdf5"/><circle cx="8" cy="8" r="3" fill="none" stroke="#059669" stroke-width="1.5"/><circle cx="17" cy="5" r="2" fill="none" stroke="#059669" stroke-width="1.5"/><circle cx="17" cy="19" r="2" fill="none" stroke="#059669" stroke-width="1.5"/><line x1="11" y1="8" x2="15" y2="6" stroke="#059669" stroke-width="1.5"/><line x1="11" y1="10" x2="15" y2="18" stroke="#059669" stroke-width="1.5"/></svg>',
      content: {
        type: "referral-widget",
        style: cardStyle,
        components: [
          { tagName: "p", style: labelStyle, content: "YOUR REFERRAL LINK" },
          {
            tagName: "div",
            style: "display:flex;align-items:center;gap:8px;margin:10px 0;flex-wrap:wrap",
            components: [
              {
                tagName: "input",
                attributes: {
                  type: "text",
                  value: "https://yoursite.com/r/username",
                  readonly: true,
                },
                style: inputSurfaceStyle,
              },
              {
                tagName: "button",
                style:
                  "padding:9px 14px;background:linear-gradient(135deg,#6366f1 0%,#4f46e5 100%);color:#fff;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap",
                content: "Copy",
              },
            ],
          },
          {
            tagName: "p",
            style: subStyle,
            content: "0 referrals · $0.00 earned",
          },
        ],
      },
    });

    // ── Ticket Summary Card ────────────────────────────────────
    dc.addType("ticket-summary-card", {
      model: {
        defaults: {
          tagName: "div",
          droppable: false,
          traits: [
            {
              type: "text",
              name: "label_text",
              label: "Label",
              default: "Support Tickets",
              changeProp: 1,
            },
            {
              type: "checkbox",
              name: "show_open",
              label: "Show Open Count",
              default: true,
              changeProp: 1,
            },
          ],
        },
      },
    });
    addBuilderBlock("ticket-summary-card", {
      label: "Ticket Summary",
      category: "Stats Cards",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fff7ed"/><rect x="4" y="6" width="16" height="12" rx="2" fill="none" stroke="#ea580c" stroke-width="1.5"/><line x1="8" y1="10" x2="16" y2="10" stroke="#ea580c" stroke-width="1.5"/><line x1="8" y1="13" x2="13" y2="13" stroke="#ea580c" stroke-width="1.5"/></svg>',
      content: {
        type: "ticket-summary-card",
        style: cardStyle,
        components: [
          { tagName: "p", style: labelStyle, content: "SUPPORT TICKETS" },
          {
            tagName: "div",
            style: "display:flex;gap:20px;margin:10px 0",
            components: [
              {
                tagName: "div",
                style: "text-align:center",
                components: [
                  {
                    tagName: "p",
                    style:
                      "font-size:24px;font-weight:800;color:#fb923c;margin:0",
                    content: "0",
                  },
                  { tagName: "p", style: subStyle, content: "Open" },
                ],
              },
              {
                tagName: "div",
                style: "text-align:center",
                components: [
                  {
                    tagName: "p",
                    style:
                      "font-size:24px;font-weight:800;color:#34d399;margin:0",
                    content: "0",
                  },
                  { tagName: "p", style: subStyle, content: "Resolved" },
                ],
              },
            ],
          },
          {
            tagName: "a",
            style:
              "font-size:12px;color:#818cf8;text-decoration:none;font-weight:600",
            content: "View all tickets →",
          },
        ],
      },
    });

    // ── API Key Card ───────────────────────────────────────────
    dc.addType("api-key-card", {
      model: {
        defaults: {
          tagName: "div",
          droppable: false,
          traits: [
            {
              type: "text",
              name: "label_text",
              label: "Label",
              default: "API Key",
              changeProp: 1,
            },
            {
              type: "checkbox",
              name: "show_docs_link",
              label: "Show Docs Link",
              default: true,
              changeProp: 1,
            },
          ],
        },
      },
    });
    addBuilderBlock("api-key-card", {
      label: "API Key",
      category: "Stats Cards",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#f0fdf4"/><circle cx="8" cy="12" r="4" fill="none" stroke="#16a34a" stroke-width="1.5"/><line x1="12" y1="12" x2="21" y2="12" stroke="#16a34a" stroke-width="1.5"/><line x1="19" y1="10" x2="19" y2="12" stroke="#16a34a" stroke-width="1.5"/><line x1="21" y1="12" x2="21" y2="14" stroke="#16a34a" stroke-width="1.5"/></svg>',
      content: {
        type: "api-key-card",
        style: cardStyle,
        components: [
          { tagName: "p", style: labelStyle, content: "API KEY" },
          {
            tagName: "div",
            style: "display:flex;align-items:center;gap:8px;margin:10px 0;flex-wrap:wrap",
            components: [
              {
                tagName: "code",
                style:
                  inputSurfaceStyle +
                  ";font-size:11px;font-family:monospace;overflow:hidden;text-overflow:ellipsis;white-space:nowrap",
                content: "sk-xxxxxxxxxxxxxxxxxxxx",
              },
              {
                tagName: "button",
                style:
                  "padding:9px 12px;background:rgba(15,23,42,0.55);border:1px solid " +
                  borderVar +
                  ";border-radius:8px;font-size:12px;color:" +
                  textPrimaryVar +
                  ";font-weight:600;cursor:pointer",
                content: "&#128065; Show",
              },
            ],
          },
          {
            tagName: "a",
            style: "font-size:12px;color:#818cf8;text-decoration:none;font-weight:600",
            content: "View API Documentation →",
          },
        ],
      },
    });

    // ── Pricing/Stats Banner ───────────────────────────────────
    // Trust kit (Redesign 5.4): payment names, a short promise line and contact buttons.
    // Plain text and links only; owners change the words and link targets in the Edit panel.
    addBuilderBlock("trust-kit", {
      label: "Trust kit",
      category: "Sections",
      content: {
        tagName: "div",
        style: "background:#111827;border:1px solid #1f2937;border-radius:16px;padding:24px 28px;display:grid;gap:14px",
        components: [
          { tagName: "p", style: "margin:0;font-size:12px;font-weight:700;color:#94a3b8;letter-spacing:.06em;text-transform:uppercase", content: "Ways to pay" },
          {
            tagName: "div",
            style: "display:flex;flex-wrap:wrap;gap:8px",
            components: [
              { tagName: "span", style: "display:inline-block;padding:6px 12px;border:1px solid #334155;border-radius:999px;font-size:13px;font-weight:600;color:#e2e8f0;background:#0f172a", content: "Visa" },
              { tagName: "span", style: "display:inline-block;padding:6px 12px;border:1px solid #334155;border-radius:999px;font-size:13px;font-weight:600;color:#e2e8f0;background:#0f172a", content: "Mastercard" },
              { tagName: "span", style: "display:inline-block;padding:6px 12px;border:1px solid #334155;border-radius:999px;font-size:13px;font-weight:600;color:#e2e8f0;background:#0f172a", content: "PayPal" },
              { tagName: "span", style: "display:inline-block;padding:6px 12px;border:1px solid #334155;border-radius:999px;font-size:13px;font-weight:600;color:#e2e8f0;background:#0f172a", content: "Bank transfer" },
            ],
          },
          { tagName: "p", style: "margin:0;font-size:15px;line-height:1.5;color:#e2e8f0", content: "Secure payments. Questions? Contact us any time." },
          {
            tagName: "div",
            style: "display:flex;flex-wrap:wrap;gap:10px",
            components: [
              { tagName: "a", style: "display:inline-block;padding:10px 20px;background:#4f46e5;color:#ffffff;border-radius:8px;font-size:14px;font-weight:600;text-decoration:none", attributes: { href: "#" }, content: "Contact support" },
              { tagName: "a", style: "display:inline-block;padding:10px 20px;background:#16a34a;color:#ffffff;border-radius:8px;font-size:14px;font-weight:600;text-decoration:none", attributes: { href: "#" }, content: "Message us on WhatsApp" },
            ],
          },
        ],
      },
    });

    addBuilderBlock("stats-banner", {
      label: "Stats Banner",
      category: "Sections",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef3c7"/><rect x="2" y="8" width="20" height="8" rx="2" fill="#d97706" opacity=".2"/><text x="4" y="14" font-size="5" fill="#d97706" font-weight="bold">10K+ Clients</text></svg>',
      content: {
        tagName: "div",
        style:
          "background:" +
          surfaceVar +
          ";border:1px solid " +
          borderVar +
          ";border-radius:16px;padding:36px 40px;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:24px;text-align:center;box-shadow:0 12px 30px rgba(2,6,23,0.3)",
        components: [
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#818cf8;margin:0;letter-spacing:-0.02em",
                content: "10K+",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#94a3b8;font-weight:500;margin:6px 0 0",
                content: "Happy Clients",
              },
            ],
          },
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#34d399;margin:0;letter-spacing:-0.02em",
                content: "500+",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#94a3b8;font-weight:500;margin:6px 0 0",
                content: "Services Available",
              },
            ],
          },
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#fbbf24;margin:0;letter-spacing:-0.02em",
                content: "99.9%",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#94a3b8;font-weight:500;margin:6px 0 0",
                content: "Uptime",
              },
            ],
          },
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#c084fc;margin:0;letter-spacing:-0.02em",
                content: "24/7",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#94a3b8;font-weight:500;margin:6px 0 0",
                content: "Support",
              },
            ],
          },
        ],
      },
    });

    // Stamp the deferred blocks registered above (see stampBlockDataIds).
    stampBlockDataIds();
    var pageSelect = document.getElementById("tbPageSelect");
    var activePage =
      pageSelect && pageSelect.value ? pageSelect.value : "dashboard";
    applyPageBlockRestrictions(activePage);
  }, 1);

  /* =========================================================
     DRAG HANDLE + ACTION OVERLAY — merged single mount handler
  ========================================================= */
  var SMM_KNOWN_TYPES = [
    "bld-section",
    "balance-widget",
    "total-spent-card",
    "active-orders-card",
    "total-orders-card",
    "recent-orders-table",
    "services-preview",
    "announcement-banner",
    "faq-accordion",
    "news-slider",
    "row-container",
    "column-block",
    "spacer",
    "divider",
    "referral-widget",
    "ticket-summary-card",
    "api-key-card",
    "stats-row-preset",
    "full-dashboard-preset",
    "hero-section",
    "feature-cards-row",
    "stats-banner",
    "trust-kit",
    "smm-text",
    "smm-heading",
    "smm-image",
    "smm-button",
    "smm-link",
    "smm-custom-html",
  ];

  function requestComponentDelete(model) {
    if (!model) return;
    var childCount =
      model.components && typeof model.components === "function"
        ? model.components().length
        : 0;

    if (childCount <= 1) {
      model.remove();
      return;
    }

    var confirmed = window.confirm(
      "Delete this block and all " +
        childCount +
        " elements inside it? You can undo with Ctrl+Z.",
    );
    if (confirmed) model.remove();
  }

  editor.on("component:mount", function (model) {
    var origin = model.getAttributes()["data-bld-origin"];
    var mountedAttrs = model.getAttributes();
    if (
      mountedAttrs["data-bld-type"] === "section" &&
      mountedAttrs["data-bld-key"]
    ) {
      model.set({
        draggable: false,
        copyable: false,
        removable: false,
        droppable: true,
      });
      return;
    }

    if (
      mountedAttrs["data-bld-type"] === "section" &&
      origin !== "base"
    ) {
      model.set({
        draggable: true,
        copyable: true,
        removable: true,
        droppable: true,
      });
    }
    if (origin === "base") {
      var attrs = model.getAttributes();
      var registered = Boolean(attrs["data-bld-node"]);
      var canEditContent =
        registered && attrs["data-bld-can-content"] === "1";
      model.set({
        selectable: registered,
        hoverable: registered,
        removable: false,
        draggable: false,
        copyable: false,
        droppable: false,
        editable: canEditContent,
      });
      return;
    }

    var type = model.get("type");
    var isLibraryRoot = Boolean(mountedAttrs["data-bld-block-id"]);
    if (SMM_KNOWN_TYPES.indexOf(type) === -1 && !isLibraryRoot) {
      // Layers/canvas dragging is reserved for whole custom blocks; inner
      // parts and unmarked elements must stay fixed (GrapesJS defaults
      // draggable to true, which would render a layer move handle).
      model.set({ draggable: false });
      return;
    }

    var view = model.view;
    if (!view || !view.el) return;
    var el = view.el;

    model.set({ draggable: true, copyable: true, removable: true });
    // Void elements use the floating toolbar; they cannot contain handles.
    if (/^(IMG|BR|HR|INPUT)$/.test(el.tagName)) return;
    el.style.position = el.style.position || "relative";

    // ── Drag handle ─────────────────────────────────────────
    if (!el.querySelector(".builder-drag-handle")) {
      model.set("draggable", true); // allow free drag, not handle-restricted
      var handle = document.createElement("div");
      handle.className = "builder-drag-handle";
      handle.innerHTML = "&#8942;&#8942;";
      handle.title = "Drag to move";
      handle.style.cssText = [
        "position:absolute",
        "top:4px",
        "left:4px",
        "width:20px",
        "height:28px",
        "display:flex",
        "align-items:center",
        "justify-content:center",
        "cursor:grab",
        "color:#475569",
        "font-size:14px",
        "letter-spacing:-2px",
        "line-height:1",
        "z-index:10",
        "user-select:none",
        "border-radius:3px",
        "background:rgba(255,255,255,0.7)",
        "opacity:0",
        "transition:opacity 0.15s ease",
      ].join(";");
      el.appendChild(handle);

      el.addEventListener("mouseenter", function () {
        handle.style.opacity = "1";
      });
      el.addEventListener("mouseleave", function () {
        handle.style.opacity = "0";
      });
    }

    // ── Action overlay (Duplicate / Reset Styles / Delete) ──
    if (!el.querySelector(".builder-action-overlay")) {
      var overlay = document.createElement("div");
      overlay.className = "builder-action-overlay";
      overlay.style.cssText = [
        "position:absolute",
        "top:4px",
        "right:4px",
        "display:flex",
        "gap:4px",
        "z-index:10",
        "opacity:0",
        "transition:opacity 0.15s ease",
      ].join(";");

      function makeBtn(icon, title, onClick) {
        var btn = document.createElement("button");
        btn.innerHTML = icon;
        btn.title = title;
        btn.type = "button";
        btn.style.cssText = [
          "width:24px",
          "height:24px",
          "border:1px solid #334155",
          "border-radius:4px",
          "background:#0a0a0a",
          "color:#cbd5e1",
          "font-size:12px",
          "cursor:pointer",
          "display:flex",
          "align-items:center",
          "justify-content:center",
          "padding:0",
          "line-height:1",
        ].join(";");
        btn.addEventListener("pointerdown", function (e) {
          e.stopPropagation();
        });
        btn.addEventListener("click", function (e) {
          e.stopPropagation();
          e.preventDefault();
          onClick();
        });
        return btn;
      }

      // Duplicate — clone and insert after current model
      overlay.appendChild(
        makeBtn("&#128203;", "Duplicate", function () {
          var parent = model.parent();
          if (!parent) return;
          var idx = parent.components().indexOf(model);
          var clone = model.clone();
          regenerateTreeIdentity(clone);
          parent.components().add(clone, { at: idx + 1 });
          editor.select(clone);
        }),
      );

      // Reset styles only (never destroy traits)
      overlay.appendChild(
        makeBtn("&#8634;", "Reset Styles", function () {
          model.setStyle({});
        }),
      );

      // Delete with confirmation for non-trivial blocks
      overlay.appendChild(
        makeBtn("&#128465;", "Delete", function () {
          requestComponentDelete(model);
        }),
      );

      el.addEventListener("mouseenter", function () {
        overlay.style.opacity = "1";
      });
      el.addEventListener("mouseleave", function (e) {
        if (!el.contains(e.relatedTarget)) {
          overlay.style.opacity = "0";
        }
      });

      el.appendChild(overlay);
    }
  });

  /* =========================================================
     LIVE DB DATA INJECTION
     After a DB-connected block is dropped, fetch real data
     from /builder/block-data and update the canvas preview.
  ========================================================= */

  // URL base for block data endpoint
  // The builder page's BASE_ENDPOINTS is not accessible here (different scope),
  // so we read it from a data attribute injected by PHP on the #gjs-editor element.
  function getBlockDataUrl(blockType, extraParams) {
    var el = document.getElementById("gjs-editor");
    var base = el ? el.getAttribute("data-block-data-url") || "" : "";
    if (!base) return null;
    var url = base + "?type=" + encodeURIComponent(blockType);
    if (extraParams) {
      Object.keys(extraParams).forEach(function (k) {
        url +=
          "&" +
          encodeURIComponent(k) +
          "=" +
          encodeURIComponent(extraParams[k]);
      });
    }
    return url;
  }

  // In-memory cache for block-data fetches (30-second TTL)
  var _blockDataCache = {};
  var BLOCK_DATA_CACHE_MAX_KEYS = 50;
  var BLOCK_DATA_CACHE_TTL_MS = 300000; // 5 minutes

  function blockDataParams(model) {
    if (!model || typeof model.get !== "function") return {};
    var params = {};
    ["max_items", "filter_category", "data_source", "source_type"].forEach(
      function (name) {
        var value = model.get(name);
        if (value !== undefined && value !== null && value !== "") {
          params[name] = value;
        }
      },
    );
    return params;
  }

  function blockDataCacheKey(blockType, params) {
    var keys = Object.keys(params || {}).sort();
    return (
      blockType +
      ":" +
      keys
        .map(function (key) {
          return key + "=" + String(params[key]);
        })
        .join("&")
    );
  }

  function getCachedBlockData(blockType, model) {
    var params = blockDataParams(model);
    var cacheKey = blockDataCacheKey(blockType, params);
    var entry = _blockDataCache[cacheKey];
    if (entry && Date.now() - entry.ts < BLOCK_DATA_CACHE_TTL_MS) {
      return Promise.resolve(entry.data);
    }
    var url = getBlockDataUrl(blockType, params);
    if (!url) return Promise.resolve(null);
    return fetch(url, { method: "GET", credentials: "same-origin" })
      .then(function (r) {
        return r.json();
      })
      .then(function (res) {
        if (res && res.success && res.data) {
          _blockDataCache[cacheKey] = { data: res.data, ts: Date.now() };
          // Evict old keys if over limit
          var keys = Object.keys(_blockDataCache);
          if (keys.length > BLOCK_DATA_CACHE_MAX_KEYS) {
            var oldest = keys.slice().sort(function (a, b) {
              return (
                (_blockDataCache[a] || { ts: 0 }).ts -
                (_blockDataCache[b] || { ts: 0 }).ts
              );
            })[0];
            if (oldest) delete _blockDataCache[oldest];
          }
          return res.data;
        }
        return null;
      })
      .catch(function () {
        return null;
      });
  }

  // Blocks that have live DB data
  var DB_BLOCKS = [
    "balance-widget",
    "total-spent-card",
    "active-orders-card",
    "total-orders-card",
    "recent-orders-table",
    "services-preview",
    "announcement-banner",
    "faq-accordion",
    "news-slider",
  ];

  function showHydrationError(model) {
    var view = model && model.view;
    if (!view || !view.el) return;

    var existing = view.el.querySelector("[data-bld-preview-error]");
    if (existing) return;

    var message = document.createElement("div");
    message.setAttribute("data-bld-preview-error", "1");
    message.style.cssText =
      "padding:8px 10px;margin:8px 0;border:1px solid #f59e0b;" +
      "background:#fffbeb;color:#92400e;font-size:12px;";
    message.textContent =
      "Preview data is unavailable. The block can still be configured and saved.";
    view.el.appendChild(message);
  }

  // Newly hydrated descendants (for example Recent Orders rows) are created
  // after the dropped tree was stamped, so they need stable instance IDs
  // before the next save payload is built. Existing valid IDs are preserved.
  function stampHydratedTree(node) {
    if (!node) return;
    if (typeof opts.ensureStableInstance === "function") {
      opts.ensureStableInstance(node, false);
    }
    if (node.components && typeof node.components === "function") {
      node.components().each(stampHydratedTree);
    }
  }

  // Late block-data responses must not mutate a different page or a model
  // that was removed from the canvas while the request was in flight.
  function componentInsideCurrentWrapper(model) {
    var cursor = model;
    while (cursor) {
      if (typeof cursor.get === "function") {
        var tagName = String(cursor.get("tagName") || "").toLowerCase();
        if (tagName === "body") return true;
      }
      cursor = cursor.parent && cursor.parent();
    }
    return false;
  }

  function hydrationOwnershipLost(ownerPage, ownerGeneration, model) {
    if (typeof opts.getCurrentPage === "function") {
      if (opts.getCurrentPage() !== ownerPage) return true;
    }
    if (typeof opts.getLoadGeneration === "function") {
      if (opts.getLoadGeneration() !== ownerGeneration) return true;
    }
    return !componentInsideCurrentWrapper(model);
  }

  // A drop slot must be a REGISTERED section of the active page; an
  // arbitrary nested node that merely carries data-bld-type="section"
  // is not a valid destination.
  function isRegisteredSectionKey(pageSlug, sectionKey) {
    var sectionsByPage = opts.sectionsByPage;
    if (!sectionsByPage || typeof sectionsByPage !== "object") {
      return true;
    }
    var registry = sectionsByPage[pageSlug];
    if (!registry || typeof registry !== "object") {
      return false;
    }
    return Object.prototype.hasOwnProperty.call(registry, sectionKey);
  }

  function currentDropPageSlug() {
    var pageSelect = document.getElementById("tbPageSelect");
    var pageSlug =
      pageSelect && pageSelect.value ? pageSelect.value : "dashboard";
    if (typeof normalizePageSlug === "function") {
      pageSlug = normalizePageSlug(pageSlug);
    }
    return pageSlug;
  }

  editor.on("component:mount", function (model) {
    var type = model.get("type");
    if (DB_BLOCKS.indexOf(type) === -1) return;
    // Only fetch if this is a freshly dropped block (not loaded from saved layout)
    // Detect: if model has bldHydrated already set (transient, not persisted)
    if (model.get("bldHydrated")) return;
    model.set("bldHydrated", true, { silent: true });

    // Capture request ownership so a late response cannot hydrate a
    // different page or a model that was removed while the request ran.
    var ownerPage =
      typeof opts.getCurrentPage === "function"
        ? opts.getCurrentPage()
        : null;
    var ownerGeneration =
      typeof opts.getLoadGeneration === "function"
        ? opts.getLoadGeneration()
        : null;

    getCachedBlockData(type, model)
      .then(function (payload) {
        var res = payload ? { success: true, data: payload } : null;
        if (hydrationOwnershipLost(ownerPage, ownerGeneration, model)) {
          return;
        }
        if (!res || !res.success || !res.data) {
          withPreviewMutation(function () {
            var undo = editor.UndoManager;
            var wasTracking =
              typeof undo.isTracking === "function" ? undo.isTracking() : true;
            undo.stop();
            try {
              showHydrationError(model);
            } finally {
              if (wasTracking) {
                undo.start();
              }
            }
          });
          return;
        }
        var blockData = res.data;

        withPreviewMutation(function () {
          var undo = editor.UndoManager;
          var wasTracking =
            typeof undo.isTracking === "function" ? undo.isTracking() : true;
          undo.stop();
          try {
            switch (type) {
              case "balance-widget":
                updateTextContent(
                  model,
                  0,
                  1,
                  blockData.currency + (blockData.balance || "0.00"),
                );
                break;

              case "total-spent-card":
                updateTextContent(
                  model,
                  1,
                  null,
                  blockData.currency + (blockData.spent || "0.00"),
                );
                break;

              case "active-orders-card":
                // Navigate: component[0] (flex row) > component[0] (text column) > component[1] (value p)
                try {
                  var val = model
                    .components()
                    .at(0)
                    .components()
                    .at(0)
                    .components()
                    .at(1);
                  if (val) val.set("content", String(blockData.count || 0));
                } catch (e) {}
                break;

              case "total-orders-card":
                updateTextContent(model, 1, null, String(blockData.count || 0));
                break;

              case "recent-orders-table":
                if (!blockData.items || !blockData.items.length) return;
                try {
                  // Path: model > div[1] (overflow-x:auto) > table > tbody
                  var tbody = model
                    .components()
                    .at(1)
                    .components()
                    .at(0)
                    .components()
                    .at(1); // tbody
                  if (!tbody) return;
                  tbody.components().reset(); // clear sample rows
                  blockData.items.forEach(function (order) {
                    var statusColor =
                      {
                        active: "rgba(16,185,129,0.18);color:#6ee7b7",
                        completed: "rgba(59,130,246,0.18);color:#93c5fd",
                        pending: "rgba(245,158,11,0.18);color:#fcd34d",
                        partial: "rgba(139,92,246,0.18);color:#c4b5fd",
                        cancelled: "rgba(239,68,68,0.18);color:#fca5a5",
                      }[order.status] || "rgba(148,163,184,0.16);color:#cbd5e1";
                    tbody.components().add({
                      tagName: "tr",
                      components: [
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:13px;color:#e2e8f0;border-bottom:1px solid #1e293b",
                          content: "#" + order.order_id,
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:13px;color:#e2e8f0;border-bottom:1px solid #1e293b",
                          content: order.service_name || "Service",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:13px;color:#94a3b8;border-bottom:1px solid #1e293b",
                          content: (order.link || "").substring(0, 40),
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:13px;color:#e2e8f0;text-align:center;border-bottom:1px solid #1e293b",
                          content: String(order.quantity),
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;border-bottom:1px solid #1e293b",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;background:" +
                                statusColor,
                              content: order.status,
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:12px;color:#94a3b8;border-bottom:1px solid #1e293b",
                          content: (order.created_at || "").substring(0, 10),
                        },
                      ],
                    });
                  });
                  // Hydrated rows are created after the dropped tree was
                  // stamped; give them stable instance IDs before leaving
                  // the undo-suppressed mutation scope.
                  stampHydratedTree(model);
                } catch (e) {
                  console.warn(
                    "[SMM] recent-orders-table data inject error",
                    e,
                  );
                }
                break;

              case "services-preview":
                if (!blockData.items || !blockData.items.length) return;
                try {
                  var stbody = model
                    .components()
                    .at(1)
                    .components()
                    .at(0)
                    .components()
                    .at(1); // tbody
                  if (!stbody) return;
                  stbody.components().reset();
                  blockData.items.forEach(function (svc) {
                    stbody.components().add({
                      tagName: "tr",
                      components: [
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:13px;color:#e2e8f0;font-weight:500;border-bottom:1px solid #1e293b",
                          content: svc.service_name || "Service",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;border-bottom:1px solid #1e293b",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:rgba(99,102,241,0.18);color:#a5b4fc",
                              content: svc.category_name || "General",
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:13px;font-weight:700;color:#818cf8;border-bottom:1px solid #1e293b",
                          content: "$" + svc.service_price + "/1k",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:12px 14px;font-size:12px;color:#94a3b8;border-bottom:1px solid #1e293b",
                          content:
                            (svc.service_min || "-") +
                            " \u2013 " +
                            (svc.service_max || "-"),
                        },
                      ],
                    });
                  });
                  stampHydratedTree(model);
                } catch (e) {
                  console.warn("[SMM] services-preview data inject error", e);
                }
                break;

              case "announcement-banner":
                try {
                  // Traverse: model > div[0] (card wrapper) > [h4, p, a]
                  var bannerCard = model.components().at(0);
                  if (!bannerCard) break;
                  var bannerChildren = bannerCard.components();
                  var h4El = bannerChildren.at(0);
                  var pEl = bannerChildren.at(1);
                  var ctaEl = bannerChildren.at(2);
                  if (h4El) h4El.set("content", blockData.heading || "Welcome");
                  if (pEl)
                    pEl.set(
                      "content",
                      blockData.body || "Get the best social media services.",
                    );
                  if (ctaEl) {
                    ctaEl.set("content", blockData.cta_text || "Get Started");
                    ctaEl.addAttributes({ href: blockData.cta_url || "#" });
                  }
                } catch (e) {
                  console.warn("[SMM] announcement-banner hydration error:", e);
                }
                break;

              case "faq-accordion":
                if (!blockData.items || !blockData.items.length) return;
                try {
                  var faqContainer = model.components().at(1);
                  if (!faqContainer) return;
                  faqContainer.components().reset();
                  blockData.items.forEach(function (item) {
                    faqContainer.components().add({
                      tagName: "div",
                      style:
                        "border:1px solid #1e293b;background:#0f172a;border-radius:10px;margin-bottom:10px;overflow:hidden",
                      components: [
                        {
                          tagName: "div",
                          style:
                            "padding:14px 16px;font-size:14px;font-weight:600;color:#f8fafc;display:flex;justify-content:space-between",
                          content: item.question + " <span>&#9660;</span>",
                        },
                        {
                          tagName: "div",
                          style:
                            "padding:0 16px 14px;font-size:13px;color:#94a3b8;line-height:1.65",
                          content: item.answer,
                        },
                      ],
                    });
                  });
                  stampHydratedTree(model);
                } catch (e) {
                  console.warn("[SMM] faq data inject error", e);
                }
                break;

              case "news-slider":
                if (!blockData.items || !blockData.items.length) return;
                try {
                  var sliderTrack = model.components().at(0);
                  if (!sliderTrack) return;
                  sliderTrack.components().reset();
                  blockData.items.forEach(function (item) {
                    sliderTrack.components().add({
                      tagName: "div",
                      style:
                        "min-width:100%;padding:24px;box-sizing:border-box",
                      components: [
                        {
                          tagName: "span",
                          style:
                            "display:inline-block;padding:2px 8px;border-radius:20px;font-size:11px;background:#dbeafe;color:#1e40af;margin-bottom:8px",
                          content: item.news_icon || "Update",
                        },
                        {
                          tagName: "h4",
                          style:
                            "font-size:15px;font-weight:700;color:#e2e8f0;margin:8px 0 6px",
                          content: item.news_title || "News Title",
                        },
                        {
                          tagName: "p",
                          style: "font-size:13px;color:#64748b;margin:0",
                          content: (item.news_content || "").substring(0, 120),
                        },
                      ],
                    });
                  });
                  stampHydratedTree(model);
                } catch (e) {
                  console.warn("[SMM] news-slider data inject error", e);
                }
                break;
            }
          } finally {
            if (wasTracking) {
              undo.start();
            }
          }
        });
      })
      .catch(function (err) {
        console.warn("[SMM] block-data cache fetch failed for", type, err);
        if (hydrationOwnershipLost(ownerPage, ownerGeneration, model)) {
          return;
        }
        showHydrationError(model);
      });
  });

  // Helper: update text content of a component at given child path
  // model → child at index childIdx → component at textIdx
  function updateTextContent(model, childIdx, textIdx, value) {
    try {
      var child = childIdx !== null ? model.components().at(childIdx) : model;
      if (!child) return;
      if (textIdx !== null) {
        child = child.components().at(textIdx);
        if (!child) return;
      }
      child.set("content", value);
    } catch (e) {}
  }

  function updateTextContentBySelector(model, selector, value) {
    var targetClass =
      selector.charAt(0) === "#" ? "" : selector.replace(".", "");
    var targetId = selector.charAt(0) === "#" ? selector.slice(1) : "";
    var matched = null;

    if (model.find && typeof model.find === "function") {
      var matches = model.find(selector);
      matched = matches && matches.length ? matches[0] : null;
    }

    if (
      !matched &&
      model.components &&
      typeof model.components === "function"
    ) {
      model.components().each(function visit(child) {
        if (matched) return;
        var attrs = child.getAttributes ? child.getAttributes() : {};
        var classes =
          child.getClasses && typeof child.getClasses === "function"
            ? child.getClasses()
            : [];
        if (
          (targetClass && classes.indexOf(targetClass) !== -1) ||
          (targetId && attrs.id === targetId)
        ) {
          matched = child;
          return;
        }
        if (child.components && typeof child.components === "function") {
          child.components().each(visit);
        }
      });
    }

    if (matched) {
      matched.set("content", String(value));
    }
  }

  function componentHasBaseAncestor(component) {
    var cursor = component;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (attrs["data-bld-origin"] === "base") return true;
      cursor = cursor.parent && cursor.parent();
    }
    return false;
  }

  function findSectionAncestor(component, pageSlug) {
    var cursor = component;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (
        attrs["data-bld-type"] === "section" &&
        attrs["data-bld-key"] &&
        isRegisteredSectionKey(pageSlug, attrs["data-bld-key"])
      ) {
        return cursor;
      }
      cursor = cursor.parent && cursor.parent();
    }
    return null;
  }

  function markDroppedTree(node, rootBlockId) {
    node.addAttributes({
      "data-bld-origin": "custom",
    });
    if (typeof opts.ensureStableInstance === "function") {
      opts.ensureStableInstance(node, false);
    }
    if (node.components && typeof node.components === "function") {
      node.components().each(function (child) {
        markDroppedTree(child, rootBlockId);
      });
    }
  }

  editor.on("block:drag:stop", function (component, block) {
    if (!component || !component.addAttributes) return;

    if (componentHasBaseAncestor(component)) {
      component.remove();
      if (typeof opts.notify === "function") {
        opts.notify(
          "The original theme content is locked. Drop the block before or after it inside the highlighted section.",
        );
      }
      return;
    }

    // Validate block policy for the active page
    var pageSelect = document.getElementById("tbPageSelect");
    var pageSlug =
      typeof normalizePageSlug === "function"
        ? normalizePageSlug(
            pageSelect && pageSelect.value ? pageSelect.value : "dashboard",
          )
        : pageSelect && pageSelect.value
          ? pageSelect.value
          : "dashboard";
    var policy = (opts.blockPolicies || {})[pageSlug] || {
      visible_ids: [],
      advanced_ids: [],
    };
    var blockId = block && block.get ? block.get("id") || "" : "";
    var allowed =
      policy.visible_ids.indexOf(blockId) !== -1 ||
      (advancedModeEnabled && policy.advanced_ids.indexOf(blockId) !== -1);

    if (!allowed) {
      component.remove();
      if (typeof opts.notify === "function") {
        opts.notify(
          "This section isn't designed for this page. Try switching pages from the top bar.",
        );
      }
      return;
    }

    // Require a registered section ancestor: the destination must be a
    // data-bld-key slot registered for the ACTIVE page, not an arbitrary
    // nested node that merely carries data-bld-type="section".
    var dropPageSlug = currentDropPageSlug();
    if (!findSectionAncestor(component, dropPageSlug)) {
      component.remove();
      if (typeof opts.notify === "function") {
        opts.notify("Drop it inside a highlighted area of the page.");
      }
      return;
    }

    component.addAttributes({ "data-bld-block-id": blockId });
    markDroppedTree(component, blockId);
  });

  editor.on("component:add", function (component) {
    if (!component || !component.getAttributes) return;
    var attrs = component.getAttributes();
    if (attrs["data-bld-origin"] === "base") return;

    var parent = component.parent && component.parent();
    var parentAttrs =
      parent && parent.getAttributes ? parent.getAttributes() : {};

    if (parentAttrs["data-bld-type"] === "section") {
      component.addAttributes({ "data-bld-origin": "custom" });
    }
  });

  editor.on("smm:advanced-mode", function (enabled) {
    advancedModeEnabled = enabled === true;
    var pageSelect = document.getElementById("tbPageSelect");
    applyPageBlockRestrictions(
      pageSelect && pageSelect.value ? pageSelect.value : "dashboard",
    );
  });

  function auditRegisteredTraitContract() {
    var allowed = Array.isArray(opts.allowedProps) ? opts.allowedProps : [];
    var missing = [];

    dc.getTypes().forEach(function (typeDefinition) {
      var defaults =
        typeDefinition &&
        typeDefinition.model &&
        typeDefinition.model.prototype &&
        typeDefinition.model.prototype.defaults;
      var resolved =
        typeof defaults === "function" ? defaults.call({}) : defaults || {};
      (resolved.traits || []).forEach(function (trait) {
        var name = trait && trait.name;
        if (name && name !== "data-bld-label" && allowed.indexOf(name) === -1) {
          missing.push(typeDefinition.id + ":" + name);
        }
      });
    });

    if (missing.length) {
      console.error("[SMM] Unregistered builder traits:", missing);
    }
  }

  // Deferred audit after async block registrations
  setTimeout(auditRegisteredTraitContract, 50);
};
