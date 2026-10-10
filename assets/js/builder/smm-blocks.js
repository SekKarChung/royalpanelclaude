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

  function addBuilderBlock(blockId, definition) {
    if (DISABLED_TRANSACTION_BLOCKS[blockId]) {
      return null;
    }
    definition = definition || {};
    var existingAttrs = definition.attributes || {};
    definition.attributes = Object.assign({}, existingAttrs, {
      "data-id": blockId,
    });
    return bm.add(blockId, definition);
  }

  // Stamp every registered block with a data-id attribute before the
  // BlockManager renders its DOM. GrapesJS copies a block's "attributes"
  // property onto the rendered .gjs-block element, which lets the page
  // policy (applyPageBlockRestrictions) and click-to-add resolve a DOM
  // block element back to its block model.
  function stampBlockDataIds() {
    bm.getAll().each(function (block) {
      var blockAttributes = block.get("attributes") || {};
      if (blockAttributes["data-id"]) return;
      block.set(
        "attributes",
        Object.assign({}, blockAttributes, { "data-id": block.get("id") }),
      );
    });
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
        "min-height": "100px",
        padding: "20px",
        "box-sizing": "border-box",
        border: "1px dashed rgba(14,165,233,0.3)",
        "border-radius": "8px",
        background: "rgba(14,165,233,0.02)",
      },
      components: [
        {
          tagName: "span",
          style:
            "font-size:12px;color:#93c5fd;display:block;text-align:center;padding:20px 0",
          content: "Drop blocks here",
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
            "display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:20px",
          components: [
            {
              type: "balance-widget",
              attributes: { "data-gjs-type": "balance-widget" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 6px",
                  content: "YOUR BALANCE",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:32px;font-weight:700;color:#e2e8f0;margin:0",
                  content: "$0.00",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:6px 0 0",
                  content: "Available funds",
                },
              ],
            },
            {
              type: "total-spent-card",
              attributes: { "data-gjs-type": "total-spent-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 6px",
                  content: "TOTAL SPENT",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:32px;font-weight:700;color:#e2e8f0;margin:0",
                  content: "$0.00",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:6px 0 0",
                  content: "All time",
                },
              ],
            },
            {
              type: "active-orders-card",
              attributes: { "data-gjs-type": "active-orders-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 6px",
                  content: "ACTIVE ORDERS",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:32px;font-weight:700;color:#e2e8f0;margin:0",
                  content: "0",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:6px 0 0",
                  content: "In progress",
                },
              ],
            },
            {
              type: "total-orders-card",
              attributes: { "data-gjs-type": "total-orders-card" },
              style:
                "background:#0a0a0a;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px 24px",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;margin:0 0 6px",
                  content: "TOTAL ORDERS",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:32px;font-weight:700;color:#e2e8f0;margin:0",
                  content: "0",
                },
                {
                  tagName: "p",
                  style: "font-size:12px;color:#475569;margin:6px 0 0",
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
            "background:linear-gradient(135deg,#4f46e5,#7c3aed);border-radius:12px;padding:24px 28px;color:#fff;margin-bottom:20px",
          components: [
            {
              tagName: "h3",
              style: "font-size:20px;font-weight:700;margin:0 0 8px;color:#fff",
              content: "🎉 Welcome to Our SMM Panel!",
            },
            {
              tagName: "p",
              style:
                "font-size:14px;color:rgba(255,255,255,.85);margin:0 0 16px",
              content:
                "Get the best social media services with instant delivery.",
            },
            {
              tagName: "a",
              attributes: { href: "#" },
              style:
                "display:inline-block;background:#0a0a0a;color:#818cf8;padding:10px 24px;border-radius:8px;font-weight:600;font-size:14px;text-decoration:none",
              content: "Get Started",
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
      style: "max-width:500px;margin:0 auto",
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
              content: "Contact Us",
            },
            {
              tagName: "p",
              style: "font-size:13px;color:#64748b;margin:0 0 20px",
              content: "We'll get back to you within 24 hours.",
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
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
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
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:16px;box-sizing:border-box",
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
                "width:100%;padding:10px 12px;border:1px solid #334155;border-radius:8px;font-size:14px;margin-bottom:20px;box-sizing:border-box;resize:vertical",
            },
            {
              tagName: "button",
              style:
                "width:100%;padding:12px;background:#4f46e5;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600",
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
            "display:grid;grid-template-columns:repeat(4,1fr);gap:20px;background:linear-gradient(135deg,#0f172a,#1e293b);border-radius:16px;padding:32px 28px",
          components: [
            {
              tagName: "div",
              style: "text-align:center",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:36px;font-weight:700;color:#10b981;margin:0",
                  content: "50K+",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;color:rgba(255,255,255,.6);margin:4px 0 0",
                  content: "Orders Completed",
                },
              ],
            },
            {
              tagName: "div",
              style: "text-align:center",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:36px;font-weight:700;color:#3b82f6;margin:0",
                  content: "12K+",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;color:rgba(255,255,255,.6);margin:4px 0 0",
                  content: "Happy Clients",
                },
              ],
            },
            {
              tagName: "div",
              style: "text-align:center",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:36px;font-weight:700;color:#f59e0b;margin:0",
                  content: "99.9%",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;color:rgba(255,255,255,.6);margin:4px 0 0",
                  content: "Uptime",
                },
              ],
            },
            {
              tagName: "div",
              style: "text-align:center",
              components: [
                {
                  tagName: "p",
                  style:
                    "font-size:36px;font-weight:700;color:#ec4899;margin:0",
                  content: "24/7",
                },
                {
                  tagName: "p",
                  style:
                    "font-size:13px;color:rgba(255,255,255,.6);margin:4px 0 0",
                  content: "Support",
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
  var cardStyle = [
    "background:#0a0a0a",
    "border-radius:10px",
    "box-shadow:0 2px 12px rgba(0,0,0,.08)",
    "padding:20px 24px",
    "font-family:inherit",
  ].join(";");

  var labelStyle =
    "font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.05em;margin:0 0 6px";
  var valueStyle =
    "font-size:32px;font-weight:700;color:#e2e8f0;line-height:1.1;margin:0";
  var subStyle = "font-size:12px;color:#475569;margin:6px 0 0";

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
                "width:48px;height:48px;border-radius:50%;background:#d1fae5;display:flex;align-items:center;justify-content:center",
              components: [
                {
                  tagName: "span",
                  style: "font-size:22px",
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
    "width:100%;padding:9px 12px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;color:#cbd5e1;background:#0a0a0a;box-sizing:border-box;margin-bottom:12px;outline:none";
  var qofLabelStyle =
    "display:block;font-size:12px;font-weight:600;color:#cbd5e1;margin-bottom:4px";
  var qofBtnStyle =
    "width:100%;padding:10px;background:#4f46e5;color:#fff;border:none;border-radius:6px;font-size:14px;font-weight:600;cursor:pointer";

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
    "display:inline-block;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:600";
  var statusColors = {
    Pending: "#fef3c7;color:#d97706",
    Active: "#d1fae5;color:#065f46",
    Completed: "#dbeafe;color:#1e40af",
    Partial: "#ede9fe;color:#6d28d9",
    Cancelled: "#fee2e2;color:#991b1b",
  };

  function sampleRow(id, service, status) {
    var bg = statusColors[status] || "#f3f4f6;color:#cbd5e1";
    return {
      tagName: "tr",
      components: [
        {
          tagName: "td",
          style:
            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6",
          content: "#" + id,
        },
        {
          tagName: "td",
          style:
            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6",
          content: service,
        },
        {
          tagName: "td",
          style:
            "padding:10px 12px;font-size:13px;color:#64748b;border-bottom:1px solid #f3f4f6",
          content: "https://instagram.com/user",
        },
        {
          tagName: "td",
          style:
            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6;text-align:center",
          content: "1,000",
        },
        {
          tagName: "td",
          style: "padding:10px 12px;border-bottom:1px solid #f3f4f6",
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
            "padding:10px 12px;font-size:12px;color:#475569;border-bottom:1px solid #f3f4f6",
          content: "Today",
        },
      ],
    };
  }

  var thStyle =
    "padding:10px 12px;font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.05em;background:#f9fafb;border-bottom:2px solid #e5e7eb;white-space:nowrap";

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
            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6",
          content: name,
        },
        {
          tagName: "td",
          style: "padding:10px 12px;border-bottom:1px solid #f3f4f6",
          components: [
            {
              tagName: "span",
              style: badgeBase + ";background:#dbeafe;color:#1e40af",
              content: category,
            },
          ],
        },
        {
          tagName: "td",
          style:
            "padding:10px 12px;font-size:13px;font-weight:600;color:#818cf8;border-bottom:1px solid #f3f4f6",
          content: "$" + price + "/1k",
        },
        {
          tagName: "td",
          style:
            "padding:10px 12px;font-size:12px;color:#64748b;border-bottom:1px solid #f3f4f6",
          content: minq + " – " + maxq,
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
              "border:1px solid #e5e7eb;border-radius:8px;margin-bottom:8px;overflow:hidden",
            components: [
              {
                tagName: "div",
                style:
                  "padding:14px 16px;font-size:14px;font-weight:600;color:#e2e8f0;cursor:pointer;display:flex;justify-content:space-between;align-items:center;user-select:none",
                content: "Question " + n + " <span>&#9660;</span>",
              },
              {
                tagName: "div",
                style:
                  "padding:0 16px 14px;font-size:13px;color:#64748b;line-height:1.6",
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
      a: "Most orders start within a few minutes and complete within 24–72 hours depending on the service.",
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
    "border:1px solid #e5e7eb;border-radius:8px;margin-bottom:8px;overflow:hidden";
  var faqQStyle =
    "padding:14px 16px;font-size:14px;font-weight:600;color:#e2e8f0;cursor:pointer;display:flex;justify-content:space-between;align-items:center;user-select:none";
  var faqAStyle =
    "padding:0 16px 14px;font-size:13px;color:#64748b;line-height:1.6";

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
        gap: "16px",
        width: "100%",
        "box-sizing": "border-box",
        "min-height": "60px",
        padding: "8px",
        background: "rgba(59,130,246,0.03)",
        border: "1px dashed rgba(59,130,246,0.25)",
        "border-radius": "8px",
      },
      components: [
        {
          tagName: "div",
          type: "column-block",
          attributes: { "data-gjs-type": "column-block" },
          droppable: true,
          style: {
            "grid-column": "span 6",
            "min-height": "60px",
            background: "rgba(59,130,246,0.04)",
            border: "1px dashed rgba(59,130,246,0.2)",
            "border-radius": "6px",
            display: "flex",
            "align-items": "center",
            "justify-content": "center",
          },
          components: [
            {
              tagName: "span",
              style: "font-size:12px;color:#93c5fd",
              content: "Drop here (6 cols)",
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
            "min-height": "60px",
            background: "rgba(59,130,246,0.04)",
            border: "1px dashed rgba(59,130,246,0.2)",
            "border-radius": "6px",
            display: "flex",
            "align-items": "center",
            "justify-content": "center",
          },
          components: [
            {
              tagName: "span",
              style: "font-size:12px;color:#93c5fd",
              content: "Drop here (6 cols)",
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
            default: "8px",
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
        "flex:0 0 calc(50% - 8px);min-height:80px;background:rgba(79,70,229,.04);border:1px dashed #c7d2fe;border-radius:6px;box-sizing:border-box;padding:8px",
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
            style:
              "padding:16px 20px;border-bottom:1px solid #f3f4f6;display:flex;justify-content:space-between;align-items:center",
            components: [
              {
                tagName: "h3",
                style: "font-size:15px;font-weight:700;color:#e2e8f0;margin:0",
                content: "Recent Orders",
              },
              {
                tagName: "a",
                style:
                  "font-size:13px;color:#818cf8;text-decoration:none;font-weight:500",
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
            style: "padding:16px 20px;border-bottom:1px solid #f3f4f6",
            components: [
              {
                tagName: "h3",
                style: "font-size:15px;font-weight:700;color:#e2e8f0;margin:0",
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
          "background:linear-gradient(135deg,#4f46e5 0%,#7c3aed 100%);border-radius:10px;padding:32px 36px;color:#fff;position:relative;overflow:hidden",
        components: [
          {
            tagName: "div",
            style:
              "position:absolute;right:-20px;top:-20px;width:120px;height:120px;border-radius:50%;background:rgba(255,255,255,.08)",
          },
          {
            tagName: "h2",
            classes: ["announce-heading"],
            style: "font-size:22px;font-weight:800;margin:0 0 10px;color:#fff",
            content: "&#127881; Welcome to Our SMM Panel!",
          },
          {
            tagName: "p",
            classes: ["announce-desc"],
            style:
              "font-size:14px;color:rgba(255,255,255,.85);margin:0 0 20px;max-width:480px;line-height:1.6",
            content: "Get the best social media services at the lowest prices.",
          },
          {
            tagName: "a",
            classes: ["announce-cta"],
            attributes: { href: "#" },
            style:
              "display:inline-block;background:#0a0a0a;color:#818cf8;padding:10px 22px;border-radius:6px;font-size:14px;font-weight:700;text-decoration:none",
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
              "font-size:15px;font-weight:700;color:#e2e8f0;margin:0 0 16px",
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
                      ";background:#dbeafe;color:#1e40af;margin-bottom:8px;display:inline-block",
                    content: "Update",
                  },
                  {
                    tagName: "h4",
                    style:
                      "font-size:15px;font-weight:700;color:#e2e8f0;margin:8px 0 6px",
                    content: "New services added: Telegram Channels & Groups",
                  },
                  {
                    tagName: "p",
                    style: "font-size:13px;color:#64748b;margin:0",
                    content:
                      "We have expanded our catalog with over 20 new Telegram services.",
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
                      ";background:#d1fae5;color:#065f46;margin-bottom:8px;display:inline-block",
                    content: "Promo",
                  },
                  {
                    tagName: "h4",
                    style:
                      "font-size:15px;font-weight:700;color:#e2e8f0;margin:8px 0 6px",
                    content: "20% off all Instagram services this weekend",
                  },
                  {
                    tagName: "p",
                    style: "font-size:13px;color:#64748b;margin:0",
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
                  "width:8px;height:8px;border-radius:50%;background:#4f46e5;display:inline-block",
              },
              {
                tagName: "span",
                style:
                  "width:8px;height:8px;border-radius:50%;background:#e5e7eb;display:inline-block",
              },
              {
                tagName: "span",
                style:
                  "width:8px;height:8px;border-radius:50%;background:#e5e7eb;display:inline-block",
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
        style: "border:none;border-top:1px solid #334155;margin:20px 0;",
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
        style: "height:30px;width:100%;display:block",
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
        style:
          "display:grid;grid-template-columns:repeat(4,1fr);gap:16px;width:100%;box-sizing:border-box",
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
          "display:flex;flex-direction:column;gap:20px;padding:20px;box-sizing:border-box;background:#f9fafb;min-height:100vh",
        components: [
          // Stats row
          {
            tagName: "div",
            droppable: true,
            style: "display:grid;grid-template-columns:repeat(4,1fr);gap:16px",
            components: [
              { type: "balance-widget", style: cardStyle },
              { type: "total-spent-card", style: cardStyle },
              { type: "active-orders-card", style: cardStyle },
              { type: "total-orders-card", style: cardStyle },
            ],
          },
          // Middle row: order form + recent orders
          {
            tagName: "div",
            droppable: true,
            style: "display:grid;grid-template-columns:1fr 2fr;gap:16px",
            components: [
              {
                tagName: "div",
                style:
                  cardStyle +
                  ";display:flex;align-items:center;justify-content:center;min-height:120px;color:#64748b;font-size:14px",
                content:
                  "Order form placeholder — use the New Order page to configure.",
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
            style: "display:grid;grid-template-columns:2fr 1fr;gap:16px",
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
            style: "display:flex;align-items:center;gap:8px;margin:10px 0",
            components: [
              {
                tagName: "input",
                attributes: {
                  type: "text",
                  value: "https://yoursite.com/r/username",
                  readonly: true,
                },
                style:
                  "flex:1;padding:8px 10px;border:1px solid #e5e7eb;border-radius:6px;font-size:12px;color:#cbd5e1;background:#f9fafb;box-sizing:border-box",
              },
              {
                tagName: "button",
                style:
                  "padding:8px 12px;background:#4f46e5;color:#fff;border:none;border-radius:6px;font-size:12px;cursor:pointer;white-space:nowrap",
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
            style: "display:flex;gap:16px;margin:8px 0",
            components: [
              {
                tagName: "div",
                style: "text-align:center",
                components: [
                  {
                    tagName: "p",
                    style:
                      "font-size:24px;font-weight:700;color:#ea580c;margin:0",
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
                      "font-size:24px;font-weight:700;color:#10b981;margin:0",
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
            style: "display:flex;align-items:center;gap:8px;margin:8px 0",
            components: [
              {
                tagName: "code",
                style:
                  "flex:1;padding:8px 10px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;font-size:11px;font-family:monospace;color:#cbd5e1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap",
                content: "sk-xxxxxxxxxxxxxxxxxxxx",
              },
              {
                tagName: "button",
                style:
                  "padding:8px 12px;background:#1e293b;border:1px solid #e5e7eb;border-radius:6px;font-size:12px;cursor:pointer",
                content: "&#128065; Show",
              },
            ],
          },
          {
            tagName: "a",
            style: "font-size:12px;color:#818cf8;text-decoration:none",
            content: "View API Documentation →",
          },
        ],
      },
    });

    // ── Pricing/Stats Banner ───────────────────────────────────
    addBuilderBlock("stats-banner", {
      label: "Stats Banner",
      category: "Sections",
      media:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="40" height="40"><rect width="24" height="24" rx="4" fill="#fef3c7"/><rect x="2" y="8" width="20" height="8" rx="2" fill="#d97706" opacity=".2"/><text x="4" y="14" font-size="5" fill="#d97706" font-weight="bold">10K+ Clients</text></svg>',
      content: {
        tagName: "div",
        style:
          "background:#111827;border-radius:12px;padding:36px 40px;display:grid;grid-template-columns:repeat(4,1fr);gap:24px;text-align:center",
        components: [
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#fff;margin:0",
                content: "10K+",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#475569;margin:4px 0 0",
                content: "Happy Clients",
              },
            ],
          },
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#fff;margin:0",
                content: "500+",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#475569;margin:4px 0 0",
                content: "Services Available",
              },
            ],
          },
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#fff;margin:0",
                content: "99.9%",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#475569;margin:4px 0 0",
                content: "Uptime",
              },
            ],
          },
          {
            tagName: "div",
            components: [
              {
                tagName: "p",
                style: "font-size:32px;font-weight:800;color:#fff;margin:0",
                content: "24/7",
              },
              {
                tagName: "p",
                style: "font-size:13px;color:#475569;margin:4px 0 0",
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
    if (mountedAttrs["data-bld-type"] === "section") {
      model.set({
        draggable: false,
        copyable: false,
        removable: false,
        droppable: true,
      });
      return;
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
    if (SMM_KNOWN_TYPES.indexOf(type) === -1) {
      // Layers/canvas dragging is reserved for whole custom blocks; inner
      // parts and unmarked elements must stay fixed (GrapesJS defaults
      // draggable to true, which would render a layer move handle).
      model.set({ draggable: false });
      return;
    }

    var view = model.view;
    if (!view || !view.el) return;
    var el = view.el;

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

  editor.on("component:mount", function (model) {
    var type = model.get("type");
    if (DB_BLOCKS.indexOf(type) === -1) return;
    // Only fetch if this is a freshly dropped block (not loaded from saved layout)
    // Detect: if model has bldHydrated already set (transient, not persisted)
    if (model.get("bldHydrated")) return;
    model.set("bldHydrated", true, { silent: true });

    getCachedBlockData(type, model)
      .then(function (payload) {
        var res = payload ? { success: true, data: payload } : null;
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
                        active: "#d1fae5;color:#065f46",
                        completed: "#dbeafe;color:#1e40af",
                        pending: "#fef3c7;color:#d97706",
                        partial: "#ede9fe;color:#6d28d9",
                        cancelled: "#fee2e2;color:#991b1b",
                      }[order.status] || "#f3f4f6;color:#cbd5e1";
                    tbody.components().add({
                      tagName: "tr",
                      components: [
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6",
                          content: "#" + order.order_id,
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6",
                          content: order.service_name || "Service",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:13px;color:#64748b;border-bottom:1px solid #f3f4f6",
                          content: (order.link || "").substring(0, 40),
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:13px;text-align:center;border-bottom:1px solid #f3f4f6",
                          content: String(order.quantity),
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;border-bottom:1px solid #f3f4f6",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:600;background:" +
                                statusColor,
                              content: order.status,
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:12px;color:#475569;border-bottom:1px solid #f3f4f6",
                          content: (order.created_at || "").substring(0, 10),
                        },
                      ],
                    });
                  });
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
                            "padding:10px 12px;font-size:13px;color:#cbd5e1;border-bottom:1px solid #f3f4f6",
                          content: svc.service_name || "Service",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;border-bottom:1px solid #f3f4f6",
                          components: [
                            {
                              tagName: "span",
                              style:
                                "display:inline-block;padding:2px 8px;border-radius:20px;font-size:11px;background:#dbeafe;color:#1e40af",
                              content: svc.category_name || "General",
                            },
                          ],
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:13px;font-weight:600;color:#818cf8;border-bottom:1px solid #f3f4f6",
                          content: "$" + svc.service_price + "/1k",
                        },
                        {
                          tagName: "td",
                          style:
                            "padding:10px 12px;font-size:12px;color:#64748b;border-bottom:1px solid #f3f4f6",
                          content:
                            (svc.service_min || "-") +
                            " \u2013 " +
                            (svc.service_max || "-"),
                        },
                      ],
                    });
                  });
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
                        "border:1px solid #e5e7eb;border-radius:8px;margin-bottom:8px;overflow:hidden",
                      components: [
                        {
                          tagName: "div",
                          style:
                            "padding:14px 16px;font-size:14px;font-weight:600;color:#e2e8f0;display:flex;justify-content:space-between",
                          content: item.question + " <span>&#9660;</span>",
                        },
                        {
                          tagName: "div",
                          style:
                            "padding:0 16px 14px;font-size:13px;color:#64748b;line-height:1.6",
                          content: item.answer,
                        },
                      ],
                    });
                  });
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

  function findSectionAncestor(component) {
    var cursor = component;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (attrs["data-bld-type"] === "section" && attrs["data-bld-key"]) {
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

    // Require a registered section ancestor
    if (!findSectionAncestor(component)) {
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
