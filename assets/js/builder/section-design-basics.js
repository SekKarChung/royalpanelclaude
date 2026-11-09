/**
 * Design pack C - polished default designs for the basic elements.
 *
 * Overrides only the basic block ids listed in BUILDER_V7_SECTION_LIBRARY_SPEC.md
 * (bld-section, row-container, column-block, smm-card, smm-badge, smm-list,
 * smm-quote, smm-text, smm-heading, smm-image, smm-button, smm-link, divider,
 * spacer). Basic elements must stay simple, editable native components with
 * their historical root tags so the inspector, save contract and saved drafts
 * keep working.
 */
(function () {
  "use strict";

  var core = window.ThemeBuilderDesignCore;
  if (!core) return;

  function slotHint(ui, label) {
    return ui.txt("span", label, {
      "font-size": "12.5px",
      "font-weight": "650",
      "letter-spacing": "0.04em",
      "color": ui.T.muted,
      "line-height": "1.5",
      "text-align": "center"
    });
  }

  // Section shell: gradient surface, header and a visible empty body slot.
  function sectionDesign(ui) {
    var T = ui.T;
    var dropSlot = ui.node("div", {
      display: "flex",
      "align-items": "center",
      "justify-content": "center",
      "min-height": "116px",
      padding: "18px",
      "border-radius": T.radiusSm,
      "border": "1px dashed " + T.border,
      "background-color": "rgba(255, 255, 255, 0.02)",
      "box-sizing": "border-box",
      "min-width": "0"
    }, [slotHint(ui, "Drop a card, text, image or button here")]);
    dropSlot.droppable = true;

    var content = ui.section({
      label: "Section",
      tone: "elevated",
      eyebrow: "New section",
      title: "Start a new section",
      description: "Give this section a short heading, then add your own content below.",
      gap: "20px",
      children: [dropSlot]
    });
    content.droppable = true;
    return content;
  }

  function columnPlaceholder(ui, title, text) {
    var T = ui.T;
    var column = ui.node("div", {
      display: "flex",
      "flex-direction": "column",
      gap: "8px",
      padding: "clamp(16px, 2.4vw, 22px)",
      "border-radius": T.radiusSm,
      "background-color": "rgba(255, 255, 255, 0.035)",
      "border": "1px solid " + T.border,
      "min-width": "0",
      "min-height": "104px",
      "box-sizing": "border-box"
    }, [
      ui.heading(title, {
        "font-size": "16px",
        "font-weight": "720",
        "letter-spacing": "-0.01em",
        "line-height": "1.3"
      }, "h4"),
      ui.para(text, {
        "font-size": "13.5px",
        "line-height": "1.6",
        "color": T.muted
      })
    ]);
    column.type = "column-block";
    column.attributes = { "data-gjs-type": "column-block" };
    column.droppable = true;
    return column;
  }

  // Two labelled placeholder columns built from native components.
  function rowDesign(ui) {
    var T = ui.T;
    var content = ui.node("div", {
      display: "grid",
      "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 240px), 1fr))",
      gap: "16px",
      padding: "clamp(18px, 3vw, 26px)",
      "background-color": T.surface,
      "background-image": T.lift,
      border: "1px solid " + T.border,
      "border-radius": T.radiusSm,
      "box-shadow": T.shadowSoft,
      width: "100%",
      "box-sizing": "border-box",
      "min-width": "0"
    }, [
      columnPlaceholder(ui, "Left column",
        "Place a card, image or button in this column. Drag more elements in to build your layout."),
      columnPlaceholder(ui, "Right column",
        "Use the second column for supporting text, a second card or a short call to action.")
    ]);
    content.type = "row-container";
    content.attributes = { "data-gjs-type": "row-container" };
    content.droppable = true;
    return content;
  }

  // A single padded column card that accepts dropped elements.
  function columnDesign(ui) {
    var T = ui.T;
    var content = ui.node("div", {
      display: "flex",
      "flex-direction": "column",
      gap: "8px",
      padding: "clamp(18px, 2.6vw, 24px)",
      "min-height": "112px",
      "background-color": T.surface,
      "background-image": T.lift,
      border: "1px solid " + T.border,
      "border-radius": T.radiusSm,
      "box-shadow": T.shadowSoft,
      "min-width": "0",
      "box-sizing": "border-box"
    }, [
      ui.heading("Column container", {
        "font-size": "17px",
        "font-weight": "720",
        "letter-spacing": "-0.01em",
        "line-height": "1.3"
      }, "h4"),
      ui.para("Drag elements into this column or edit this text to make it your own.",
        {
          "font-size": "14px",
          "line-height": "1.65",
          "color": T.muted
        })
    ]);
    content.type = "column-block";
    content.attributes = { "data-gjs-type": "column-block" };
    content.droppable = true;
    return content;
  }

  // Feature card: accent icon tile, heading, paragraph and arrow link.
  function cardDesign(ui) {
    var T = ui.T;
    return ui.card([
      ui.row([
        ui.iconTile("\u2726", "accent", 46),
        ui.pill("Highlight", "soft")
      ], { "justify-content": "space-between", gap: "12px" }),
      ui.heading("A benefit worth sharing", {
        "font-size": "20px",
        "font-weight": "750",
        "letter-spacing": "-0.02em",
        "line-height": "1.3"
      }, "h3"),
      ui.para("Explain one useful idea in a short, friendly paragraph so visitors can decide quickly.",
        {
          "font-size": "14.5px",
          "line-height": "1.65",
          "color": T.muted
        }),
      ui.arrowLink("Learn more", "#")
    ], { "max-width": "640px" });
  }

  // Compact label pill with an accent dot.
  function badgeDesign(ui) {
    var T = ui.T;
    return ui.node("span", {
      display: "inline-flex",
      "align-items": "center",
      gap: "9px",
      "align-self": "flex-start",
      padding: "8px 15px",
      "border-radius": "999px",
      "background-color": "rgba(255, 255, 255, 0.04)",
      border: "1px solid " + T.border,
      "box-sizing": "border-box",
      "max-width": "100%"
    }, [
      ui.dot(),
      ui.txt("span", "New: instant balance top-ups are live", {
        "font-size": "12.5px",
        "font-weight": "700",
        "letter-spacing": "0.03em",
        "line-height": "1.4",
        "color": T.ink
      })
    ]);
  }

  // Three scannable list rows with check tiles.
  function listDesign(ui) {
    var T = ui.T;
    var rows = [
      "Share the exact public link for the post or profile you want to grow.",
      "Choose a quantity that fits your campaign and your budget.",
      "Follow delivery progress any time from your Orders page."
    ].map(function (line) {
      return ui.node("li", {
        display: "grid",
        "grid-template-columns": "28px minmax(0, 1fr)",
        "column-gap": "12px",
        "align-items": "start",
        "min-width": "0"
      }, [
        ui.iconTile("\u2713", "accent", 28, {
          "border-radius": "9px",
          "font-size": "14px"
        }),
        ui.txt("span", line, {
          "font-size": "14.5px",
          "line-height": "1.6",
          "color": T.ink,
          "overflow-wrap": "anywhere"
        })
      ]);
    });
    return ui.node("ul", {
      "list-style": "none",
      margin: "0",
      padding: T.padCompact,
      display: "flex",
      "flex-direction": "column",
      gap: "12px",
      "background-color": T.surface,
      "background-image": T.lift,
      border: "1px solid " + T.border,
      "border-radius": T.radiusSm,
      "box-shadow": T.shadowSoft,
      "max-width": "640px",
      "box-sizing": "border-box"
    }, rows);
  }

  // Pull quote with accent mark and author row.
  function quoteDesign(ui) {
    var T = ui.T;
    return ui.node("blockquote", {
      margin: "0",
      padding: "clamp(20px, 3vw, 30px)",
      "border-radius": T.radiusSm,
      "background-color": T.surface,
      "background-image": T.lift,
      border: "1px solid " + T.border,
      "box-shadow": T.shadowSoft,
      "max-width": "720px",
      "box-sizing": "border-box",
      display: "flex",
      "flex-direction": "column",
      gap: "14px"
    }, [
      ui.txt("span", "\u201C", {
        "font-size": "42px",
        "font-weight": "800",
        "line-height": "0.8",
        color: T.accent
      }),
      ui.para("A clear, friendly note that reminds visitors why they can trust your service.",
        {
          "font-size": "19px",
          "font-weight": "620",
          "line-height": "1.55",
          "letter-spacing": "-0.01em",
          color: T.ink
        }),
      ui.row([
        ui.iconTile("AJ", "soft", 42),
        ui.stack([
          ui.txt("span", "Alex Jordan", {
            "font-size": "14px",
            "font-weight": "720",
            "line-height": "1.3"
          }),
          ui.txt("span", "Verified customer", {
            "font-size": "12.5px",
            "line-height": "1.4",
            color: T.muted
          })
        ], { gap: "2px" })
      ], { gap: "12px" })
    ]);
  }

  // Readable body paragraph, capped to a comfortable line length.
  function textDesign(ui) {
    var T = ui.T;
    return {
      type: "smm-text",
      tagName: "p",
      style: {
        margin: "0 0 16px",
        color: T.muted,
        "font-size": "16px",
        "line-height": "1.75",
        "max-width": "72ch",
        "overflow-wrap": "anywhere",
        "font-family": T.font
      },
      content: "Use this paragraph to introduce a service, explain a benefit, or answer a common question in plain language."
    };
  }

  // Display heading with the built-in clamp scale.
  function headingDesign(ui) {
    var T = ui.T;
    return {
      tagName: "h2",
      style: {
        margin: "0 0 12px",
        color: T.ink,
        "font-size": "clamp(26px, 4vw, 40px)",
        "font-weight": "780",
        "letter-spacing": "-0.035em",
        "line-height": "1.12",
        "overflow-wrap": "anywhere"
      },
      content: "A headline that gets noticed"
    };
  }

  // Placeholder image with rounded corners, border and soft shadow.
  function imageDesign(ui) {
    var T = ui.T;
    return {
      tagName: "img",
      attributes: {
        src: "/assets/images/builder/image-placeholder.svg",
        alt: "Caption note: replace this picture with your own image and describe it for readers.",
        title: "Replace this placeholder with your own picture",
        width: "960",
        height: "600"
      },
      style: {
        display: "block",
        width: "100%",
        "max-width": "640px",
        height: "auto",
        "aspect-ratio": "16 / 9",
        "object-fit": "cover",
        "background-color": "rgba(255, 255, 255, 0.045)",
        "background-image": T.lift,
        "border-radius": T.radiusSm,
        border: "1px solid " + T.border,
        "box-shadow": T.shadow,
        "box-sizing": "border-box",
        color: "transparent",
        "font-size": "0"
      }
    };
  }

  // Primary action button with a comfortable touch target.
  function buttonDesign(ui) {
    return ui.btn("Place your order", "#", "primary");
  }

  // Accent arrow link with a full-size touch target.
  function linkDesign(ui) {
    var link = ui.arrowLink("See how it works", "#");
    link.style["min-height"] = "44px";
    return link;
  }

  // Thin gradient divider with generous breathing room.
  function dividerDesign(ui) {
    var T = ui.T;
    return {
      type: "divider",
      tagName: "hr",
      attributes: { "data-gjs-type": "divider" },
      style: {
        border: "none",
        height: "1px",
        width: "100%",
        margin: "clamp(22px, 4vw, 34px) 0",
        "background-color": "transparent",
        "background-image": "linear-gradient(90deg, transparent, " + T.border + " 18%, rgba(255, 255, 255, 0.30) 50%, " + T.border + " 82%, transparent)"
      }
    };
  }

  // Empty 32px spacing block; behaviour is unchanged.
  function spacerDesign() {
    return {
      type: "spacer",
      tagName: "div",
      attributes: { "data-gjs-type": "spacer" },
      style: {
        height: "32px",
        width: "100%",
        display: "block"
      }
    };
  }

  core.register(function (editor, ui) {
    ui.applyBlock(editor, "bld-section", "Section", sectionDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "row-container", "Row", rowDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "column-block", "Column", columnDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-card", "Card", cardDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-badge", "Badge", badgeDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-list", "Bullet list", listDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-quote", "Quote", quoteDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-text", "Text", textDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-heading", "Heading", headingDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-image", "Image", imageDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-button", "Button", buttonDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "smm-link", "Link", linkDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "divider", "Divider", dividerDesign(ui), { family: "basics" });
    ui.applyBlock(editor, "spacer", "Spacer", spacerDesign(), { family: "basics" });
  });
})();
