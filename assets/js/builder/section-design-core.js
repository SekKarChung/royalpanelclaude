/**
 * Theme builder design core - shared visual language for ready-made sections
 * and basic elements.
 *
 * Loaded before the design packs and before smm-blocks.js. Packs register an
 * installer with ThemeBuilderDesignCore.register(); smm-blocks calls
 * ThemeBuilderDesignCore.install(editor) after every base block exists and
 * before block data IDs / library decoration are stamped.
 *
 * Rules for every helper and pack:
 *  - ES5 only (var, function, no arrow functions, no template literals).
 *  - Return plain GrapesJS component definitions: { tagName, style, components,
 *    content, attributes, type }.
 *  - Style objects use lowercase CSS property names and string values.
 *  - Colours come from the theme CSS variables exposed by the builder palette:
 *    --smm-primary / --primary-color, --smm-accent / --accent-color,
 *    --smm-surface / --card-bg, --smm-secondary, --smm-text / --text-primary,
 *    --smm-border / --border-color. Never hard-code a brand colour.
 *  - No scripts, forms, iframes, images with external URLs, or on* handlers.
 *  - Keep each section below ~110 components: layouts are validated with a
 *    250-component budget per page.
 */
window.ThemeBuilderDesignCore = (function () {
  "use strict";

  var packs = [];

  // ---------------------------------------------------------------- tokens
  var T = {
    ink: "var(--text-primary, var(--smm-text, #f1f5f9))",
    muted: "var(--text-secondary, var(--smm-muted, #94a3b8))",
    surface: "var(--card-bg, var(--smm-surface, #111827))",
    surfaceSoft: "var(--smm-secondary, #1a1a2e)",
    border: "var(--border-color, var(--smm-border, #334155))",
    accent: "var(--primary-color, var(--smm-primary, #ffd700))",
    accent2: "var(--accent-color, var(--smm-accent, #10b981))",
    accentInk: "#0b1020",
    dark: "#0b1020",
    darkSoft: "rgba(11, 16, 32, 0.78)",
    radius: "22px",
    radiusSm: "14px",
    radiusXs: "10px",
    shadow: "0 22px 50px rgba(0, 0, 0, 0.32)",
    shadowSoft: "0 12px 28px rgba(0, 0, 0, 0.20)",
    gap: "clamp(14px, 2vw, 22px)",
    pad: "clamp(22px, 4vw, 44px)",
    padCompact: "clamp(18px, 3vw, 30px)",
    textWidth: "720px",
    font: "inherit",
    // Neutral translucent layers keep surfaces readable on dark palettes and
    // stay subtle on light ones.
    lift: "linear-gradient(180deg, rgba(255, 255, 255, 0.055), rgba(255, 255, 255, 0.012))"
  };

  function copy(base, extra) {
    return Object.assign({}, base, extra || {});
  }

  // ------------------------------------------------------------ primitives
  function node(tag, style, components, content, attributes) {
    var out = { tagName: tag, style: style || {} };
    if (components && components.length) {
      out.components = components;
    }
    if (content !== undefined && content !== null) {
      out.content = String(content);
    }
    if (attributes) {
      out.attributes = attributes;
    }
    return out;
  }

  function txt(tag, value, style, attributes) {
    return node(tag, copy({
      margin: "0",
      color: T.ink,
      "line-height": "1.65",
      "overflow-wrap": "anywhere",
      "font-family": T.font
    }, style), null, value, attributes);
  }

  function para(value, style) {
    return txt("p", value, style);
  }

  function heading(value, style, level) {
    return txt(level || "h2", value, copy({
      "font-size": "clamp(24px, 3.4vw, 38px)",
      "font-weight": "750",
      "letter-spacing": "-0.03em",
      "line-height": "1.16",
      "color": T.ink
    }, style));
  }

  function sub(value, style) {
    return para(value, copy({
      "font-size": "16px",
      "line-height": "1.7",
      "color": T.muted,
      "max-width": T.textWidth
    }, style));
  }

  function stack(children, style) {
    return node("div", copy({
      display: "flex",
      "flex-direction": "column",
      gap: "14px",
      "min-width": "0"
    }, style), children);
  }

  function row(children, style) {
    return node("div", copy({
      display: "flex",
      "flex-wrap": "wrap",
      "align-items": "center",
      gap: "12px",
      "min-width": "0"
    }, style), children);
  }

  function grid(children, style) {
    return node("div", copy({
      display: "grid",
      gap: T.gap,
      "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 240px), 1fr))",
      "min-width": "0",
      "box-sizing": "border-box"
    }, style), children);
  }

  function pill(label, tone, extraStyle) {
    var tones = {
      accent: {
        "background-color": T.accent,
        "background-image": "linear-gradient(0deg, rgba(0, 0, 0, 0.80), rgba(0, 0, 0, 0.80))",
        "border": "1px solid " + T.accent,
        "color": T.accent
      },
      soft: {
        "background-color": T.surfaceSoft,
        "border": "1px solid " + T.border,
        "color": T.ink
      },
      dark: {
        "background-color": T.dark,
        "border": "1px solid rgba(255, 255, 255, 0.16)",
        "color": "#ffffff"
      }
    };
    var style = copy({
      display: "inline-flex",
      "align-items": "center",
      "gap": "7px",
      "align-self": "flex-start",
      padding: "6px 13px",
      "border-radius": "999px",
      "font-size": "11.5px",
      "font-weight": "750",
      "letter-spacing": "0.09em",
      "text-transform": "uppercase",
      "line-height": "1.3",
      "box-sizing": "border-box",
      "max-width": "100%",
      "white-space": "normal"
    }, tones[tone || "accent"]);
    return node("span", copy(style, extraStyle || {}), null, label);
  }

  function dot(style) {
    return node("span", copy({
      display: "inline-block",
      width: "8px",
      height: "8px",
      "border-radius": "999px",
      "background-color": T.accent,
      "flex": "0 0 auto"
    }, style));
  }

  function iconTile(glyph, tone, size, extraStyle) {
    var tones = {
      accent: {
        "background-color": T.accent,
        "color": T.accentInk,
        border: "1px solid rgba(255, 255, 255, 0.14)"
      },
      soft: {
        "background-color": T.surfaceSoft,
        "color": T.accent,
        border: "1px solid " + T.border
      },
      outline: {
        "background-color": "transparent",
        "color": T.accent,
        border: "1px solid " + T.accent
      },
      dark: {
        "background-color": T.dark,
        "color": "#ffffff",
        border: "1px solid rgba(255, 255, 255, 0.16)"
      }
    };
    var px = size || 46;
    return node("span", copy({
      display: "inline-flex",
      "align-items": "center",
      "justify-content": "center",
      width: px + "px",
      height: px + "px",
      "min-width": px + "px",
      "border-radius": "13px",
      "font-size": (px >= 44 ? 17 : 14) + "px",
      "font-weight": "800",
      "letter-spacing": "-0.01em",
      "line-height": "1",
      "box-sizing": "border-box",
      "flex": "0 0 auto"
    }, tones[tone || "accent"]), null, glyph);
  }

  function btn(label, href, tone, extraStyle) {
    var tones = {
      primary: {
        "background-color": T.accent,
        "border": "1px solid " + T.accent,
        "color": T.accentInk,
        "box-shadow": "0 12px 26px rgba(0, 0, 0, 0.26)"
      },
      ghost: {
        "background-color": T.surfaceSoft,
        "border": "1px solid " + T.border,
        "color": T.ink
      },
      dark: {
        "background-color": T.dark,
        "border": "1px solid rgba(255, 255, 255, 0.16)",
        "color": "#ffffff"
      },
      light: {
        "background-color": "#ffffff",
        "border": "1px solid rgba(11, 16, 32, 0.14)",
        "color": T.accentInk
      }
    };
    var style = copy({
      display: "inline-flex",
      "align-items": "center",
      "justify-content": "center",
      gap: "8px",
      padding: "13px 22px",
      "min-height": "46px",
      "box-sizing": "border-box",
      "max-width": "100%",
      "border-radius": "12px",
      "font-size": "14.5px",
      "font-weight": "750",
      "line-height": "1.35",
      "text-align": "center",
      "text-decoration": "none",
      "white-space": "normal",
      "overflow-wrap": "anywhere"
    }, tones[tone || "primary"]);
    return node("a", copy(style, extraStyle || {}), null, label, { href: href || "#" });
  }

  function arrowLink(label, href, extraStyle) {
    return node("a", copy({
      display: "inline-flex",
      "align-items": "center",
      gap: "8px",
      "align-self": "flex-start",
      "min-height": "40px",
      "color": T.accent,
      "font-size": "14.5px",
      "font-weight": "700",
      "text-decoration": "none",
      "line-height": "1.4"
    }, extraStyle || {}), null, label + "  \u2192", { href: href || "#" });
  }

  function card(children, style) {
    return node("div", copy({
      display: "flex",
      "flex-direction": "column",
      gap: "14px",
      padding: T.padCompact,
      "border-radius": T.radiusSm,
      "background-color": T.surface,
      "background-image": T.lift,
      border: "1px solid " + T.border,
      "box-shadow": T.shadowSoft,
      "min-width": "0",
      "box-sizing": "border-box"
    }, style), children);
  }

  function featureCard(icon, title, text, style) {
    return card([
      iconTile(icon, "accent"),
      heading(title, {
        "font-size": "19px",
        "letter-spacing": "-0.02em",
        "line-height": "1.3"
      }, "h3"),
      para(text, {
        "font-size": "14.5px",
        "line-height": "1.65",
        "color": T.muted
      })
    ], style);
  }

  function checkRow(title, text) {
    return node("div", {
      display: "grid",
      "grid-template-columns": "30px minmax(0, 1fr)",
      "column-gap": "13px",
      "row-gap": "4px",
      "align-items": "start",
      "min-width": "0"
    }, [
      iconTile("\u2713", "accent", 28, {
        "border-radius": "9px",
        "font-size": "14px",
        "grid-row": text ? "span 2" : "auto"
      }),
      txt("h3", title, {
        "font-size": "15.5px",
        "font-weight": "720",
        "line-height": "1.35"
      }),
      text ? para(text, {
        "font-size": "13.5px",
        "line-height": "1.6",
        "color": T.muted,
        "grid-column": "2"
      }) : null
    ].filter(Boolean));
  }

  function numberRow(number, title, text, style) {
    return node("div", copy({
      display: "grid",
      "grid-template-columns": "42px minmax(0, 1fr)",
      "column-gap": "15px",
      "row-gap": "5px",
      padding: "18px",
      "border-radius": T.radiusSm,
      "background-color": T.surface,
      "background-image": T.lift,
      border: "1px solid " + T.border,
      "min-width": "0",
      "box-sizing": "border-box"
    }, style), [
      iconTile(number, "soft", 38, {
        "border-radius": "11px",
        "font-size": "13px",
        "grid-row": text ? "span 2" : "auto"
      }),
      txt("h3", title, {
        "font-size": "16px",
        "font-weight": "720",
        "line-height": "1.35"
      }),
      text ? para(text, {
        "font-size": "13.5px",
        "line-height": "1.6",
        "color": T.muted,
        "grid-column": "2"
      }) : null
    ].filter(Boolean));
  }

  function statCell(value, label, style) {
    return node("div", copy({
      display: "flex",
      "flex-direction": "column",
      gap: "6px",
      padding: "18px 20px",
      "border-radius": T.radiusSm,
      "background-color": "rgba(255, 255, 255, 0.035)",
      border: "1px solid " + T.border,
      "min-width": "0",
      "box-sizing": "border-box"
    }, style), [
      txt("strong", value, {
        "font-size": "clamp(22px, 2.6vw, 30px)",
        "font-weight": "800",
        "letter-spacing": "-0.03em",
        "line-height": "1.1",
        "color": T.ink
      }),
      txt("span", label, {
        "font-size": "12.5px",
        "font-weight": "600",
        "letter-spacing": "0.02em",
        "color": T.muted
      })
    ]);
  }

  function quoteCard(item, style) {
    var stars = item.stars === undefined ? 5 : item.stars;
    var starRow = [];
    var i;
    for (i = 0; i < 5; i += 1) {
      starRow.push(txt("span", i < stars ? "\u2605" : "\u2606", {
        "font-size": "14px",
        "line-height": "1",
        color: i < stars ? T.accent : T.muted
      }));
    }
    return card([
      node("div", { display: "flex", gap: "4px", "align-items": "center" }, starRow),
      para("\u201c" + item.quote + "\u201d", {
        "font-size": "16px",
        "line-height": "1.6",
        "font-weight": "600",
        color: T.ink,
        "flex": "1 1 auto"
      }),
      node("div", {
        display: "flex",
        "align-items": "center",
        gap: "12px",
        "padding-top": "4px"
      }, [
        iconTile(item.initials || "RP", "soft", 40),
        stack([
          txt("span", item.name, {
            "font-size": "14px",
            "font-weight": "720",
            "line-height": "1.3"
          }),
          txt("span", item.role, {
            "font-size": "12.5px",
            "color": T.muted,
            "line-height": "1.4"
          })
        ], { gap: "2px" })
      ])
    ], style);
  }

  function planCard(plan) {
    var features = (plan.features || []).map(function (feature) {
      return node("div", {
        display: "flex",
        gap: "9px",
        "align-items": "flex-start",
        "min-width": "0"
      }, [
        txt("span", "\u2713", {
          color: T.accent,
          "font-weight": "800",
          "font-size": "14px",
          "line-height": "1.55",
          "flex": "0 0 auto"
        }),
        txt("span", feature, {
          "font-size": "13.5px",
          "line-height": "1.55",
          color: T.muted,
          "min-width": "0"
        })
      ]);
    });
    var children = [];
    if (plan.badge) {
      children.push(pill(plan.badge, plan.featured ? "accent" : "soft"));
    }
    children.push(txt("span", plan.name, {
      "font-size": "13px",
      "font-weight": "750",
      "letter-spacing": "0.08em",
      "text-transform": "uppercase",
      color: plan.featured ? T.accent : T.muted
    }));
    children.push(node("div", {
      display: "flex",
      "align-items": "flex-end",
      gap: "8px",
      "flex-wrap": "wrap"
    }, [
      txt("strong", plan.price, {
        "font-size": "clamp(30px, 3.4vw, 42px)",
        "font-weight": "800",
        "letter-spacing": "-0.04em",
        "line-height": "1"
      }),
      txt("span", plan.period || "", {
        "font-size": "13px",
        "font-weight": "600",
        color: T.muted,
        "line-height": "1.9"
      })
    ]));
    if (plan.note) {
      children.push(para(plan.note, {
        "font-size": "13px",
        "line-height": "1.6",
        color: T.muted
      }));
    }
    children.push(node("div", {
      height: "1px",
      "background-color": "rgba(255, 255, 255, 0.10)",
      margin: "2px 0"
    }));
    children.push(node("div", {
      display: "flex",
      "flex-direction": "column",
      gap: "9px",
      "min-width": "0"
    }, features));
    children.push(node("div", { "margin-top": "auto", "padding-top": "6px" }, [
      btn(plan.ctaLabel || "Choose plan", plan.ctaHref || "/services",
        plan.featured ? "primary" : "ghost", { width: "100%" })
    ]));
    return node("div", {
      display: "flex",
      "flex-direction": "column",
      gap: "16px",
      padding: "clamp(20px, 2.6vw, 30px)",
      "border-radius": T.radius,
      "background-color": T.surface,
      "background-image": plan.featured
        ? "linear-gradient(180deg, rgba(255, 255, 255, 0.10), rgba(255, 255, 255, 0.015))"
        : T.lift,
      border: plan.featured ? "2px solid " + T.accent : "1px solid " + T.border,
      "box-shadow": plan.featured ? T.shadow : T.shadowSoft,
      "min-width": "0",
      "box-sizing": "border-box",
      "position": "relative"
    }, children);
  }

  // Compact product mockups built from layout primitives. They give sections a
  // premium visual without external images.
  function mockup(kind) {
    var bar = node("div", {
      display: "flex",
      "align-items": "center",
      gap: "6px",
      "padding-bottom": "12px",
      "border-bottom": "1px solid rgba(255, 255, 255, 0.08)",
      "margin-bottom": "14px"
    }, [
      node("span", {
        width: "8px",
        height: "8px",
        "border-radius": "999px",
        "background-color": T.accent
      }),
      node("span", {
        width: "8px",
        height: "8px",
        "border-radius": "999px",
        "background-color": "rgba(255, 255, 255, 0.22)"
      }),
      node("span", {
        width: "8px",
        height: "8px",
        "border-radius": "999px",
        "background-color": "rgba(255, 255, 255, 0.22)"
      }),
      node("span", {
        flex: "1 1 auto",
        height: "8px",
        "border-radius": "999px",
        "background-color": "rgba(255, 255, 255, 0.06)"
      })
    ]);
    var tiles = [];
    var labels = kind === "orders"
      ? ["#1042", "#1041", "#1039", "#1034"]
      : ["Total orders", "Active", "Completed", "Balance"];
    var values = kind === "orders"
      ? ["In progress", "Pending", "Completed", "Refunded"]
      : ["12,480", "36", "12,302", "$842.10"];
    var i;
    for (i = 0; i < 4; i += 1) {
      tiles.push(node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "5px",
        padding: "11px 12px",
        "border-radius": "10px",
        "background-color": "rgba(255, 255, 255, 0.04)",
        border: "1px solid rgba(255, 255, 255, 0.08)",
        "min-width": "0"
      }, [
        txt("span", kind === "orders" ? labels[i] : labels[i], {
          "font-size": "10px",
          "font-weight": "650",
          "letter-spacing": "0.04em",
          "text-transform": "uppercase",
          "line-height": "1.3",
          color: T.muted,
          "white-space": "nowrap",
          overflow: "hidden",
          "text-overflow": "ellipsis"
        }),
        txt("strong", values[i], {
          "font-size": "13.5px",
          "font-weight": "750",
          "line-height": "1.3",
          color: kind === "orders" ? T.ink : T.ink,
          "white-space": "nowrap",
          overflow: "hidden",
          "text-overflow": "ellipsis"
        })
      ]));
    }
    var chartBars = [];
    var heights = [34, 52, 44, 68, 58, 82, 74, 92];
    for (i = 0; i < heights.length; i += 1) {
      chartBars.push(node("span", {
        display: "block",
        flex: "1 1 0",
        height: heights[i] + "px",
        "border-radius": "5px 5px 2px 2px",
        "background-color": i === heights.length - 2 || i === heights.length - 1
          ? T.accent
          : "rgba(255, 255, 255, 0.16)"
      }));
    }
    var body = kind === "chart"
      ? [node("div", {
          display: "flex",
          "align-items": "flex-end",
          gap: "7px",
          height: "110px",
          padding: "4px 0 0"
        }, chartBars)]
      : [node("div", {
          display: "grid",
          "grid-template-columns": "repeat(2, minmax(0, 1fr))",
          gap: "9px"
        }, tiles),
        node("div", {
          display: "flex",
          "align-items": "flex-end",
          gap: "7px",
          height: "86px",
          "padding-top": "14px"
        }, chartBars)];
    return node("div", {
      padding: "clamp(16px, 2.4vw, 24px)",
      "border-radius": "18px",
      "background-color": T.dark,
      "background-image": "radial-gradient(120% 120% at 85% 0%, rgba(255, 255, 255, 0.10), transparent 55%)",
      border: "1px solid rgba(255, 255, 255, 0.12)",
      "box-shadow": "0 24px 50px rgba(0, 0, 0, 0.35)",
      "min-width": "0",
      "box-sizing": "border-box",
      overflow: "hidden"
    }, [bar].concat(body));
  }

  // ------------------------------------------------------------- section
  var TONES = {
    plain: {
      shell: {
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "box-shadow": T.shadowSoft
      },
      title: T.ink,
      text: T.muted
    },
    elevated: {
      shell: {
        "background-color": T.surface,
        "background-image": "linear-gradient(180deg, rgba(255, 255, 255, 0.075), rgba(255, 255, 255, 0.015))",
        border: "1px solid " + T.border,
        "box-shadow": T.shadow
      },
      title: T.ink,
      text: T.muted
    },
    hero: {
      shell: {
        "background-color": T.surfaceSoft,
        "background-image": "radial-gradient(120% 140% at 12% 0%, rgba(255, 255, 255, 0.14), transparent 58%), radial-gradient(90% 110% at 92% 8%, rgba(255, 255, 255, 0.08), transparent 60%), linear-gradient(135deg, " + T.surfaceSoft + ", " + T.surface + ")",
        border: "1px solid " + T.border,
        "box-shadow": T.shadow
      },
      title: T.ink,
      text: T.muted
    },
    band: {
      shell: {
        "background-color": T.surfaceSoft,
        "background-image": "radial-gradient(110% 130% at 12% 0%, rgba(255, 255, 255, 0.13), transparent 62%), linear-gradient(120deg, " + T.surfaceSoft + ", " + T.surface + ")",
        border: "1px solid " + T.border,
        "box-shadow": T.shadowSoft
      },
      title: T.ink,
      text: T.muted
    },
    accent: {
      shell: {
        "background-color": T.accent,
        "background-image": "radial-gradient(120% 140% at 88% 0%, rgba(255, 255, 255, 0.35), transparent 55%), linear-gradient(0deg, rgba(0, 0, 0, 0.05), rgba(0, 0, 0, 0.05))",
        border: "1px solid rgba(11, 16, 32, 0.18)",
        "box-shadow": T.shadow
      },
      title: T.accentInk,
      text: "rgba(11, 16, 32, 0.76)"
    },
    bare: {
      shell: {
        "background-color": "transparent",
        "background-image": "none",
        border: "1px solid transparent",
        "box-shadow": "none"
      },
      title: T.ink,
      text: T.muted
    }
  };

  function headerBlock(opts, tone) {
    var toneStyle = TONES[opts.tone || "plain"] || TONES.plain;
    var children = [];
    if (opts.eyebrow) {
      children.push(pill(opts.eyebrow, opts.tone === "accent" ? "dark" : "accent"));
    }
    children.push(heading(opts.title, {
      color: toneStyle.title,
      "font-size": opts.titleSize || "clamp(24px, 3.4vw, 38px)",
      "max-width": "860px"
    }, opts.level || "h2"));
    if (opts.description) {
      children.push(sub(opts.description, {
        color: toneStyle.text,
        "font-size": opts.textSize || "16px"
      }));
    }
    if (opts.actions && opts.actions.length) {
      children.push(row(opts.actions, {
        "margin-top": "4px",
        gap: "12px"
      }));
    }
    var header = stack(children, {
      gap: opts.gap || "13px",
      "max-width": opts.headerWidth || "860px"
    });
    if (opts.headerAlign === "center") {
      header.style["align-items"] = "center";
      header.style["text-align"] = "center";
      children.forEach(function (child) {
        if (child.style && child.style["align-self"] === "flex-start") {
          child.style["align-self"] = "center";
        }
        if (child.style) {
          child.style["text-align"] = "center";
          if (child.style["max-width"] === undefined && child.tagName !== "p") {
            child.style["max-width"] = "820px";
          }
        }
      });
    }
    return header;
  }

  function section(opts) {
    opts = opts || {};
    var toneKey = opts.tone || "plain";
    var tone = TONES[toneKey] || TONES.plain;
    var shell = copy({
      display: "flex",
      "flex-direction": "column",
      gap: opts.gap || "26px",
      padding: opts.padding || (toneKey === "hero" ? "clamp(26px, 5vw, 56px)" : T.pad),
      "border-radius": T.radius,
      "box-sizing": "border-box",
      width: "100%",
      "min-width": "0",
      position: "relative",
      overflow: "hidden",
      margin: "14px 0"
    }, tone.shell);
    var children = [];
    if (opts.eyebrow || opts.title || opts.description) {
      children.push(headerBlock(opts, toneKey));
    }
    (opts.children || []).forEach(function (child) {
      if (child) children.push(child);
    });
    return {
      type: "bld-section",
      tagName: "section",
      attributes: {
        "data-bld-type": "section",
        "data-bld-label": opts.label || "Section"
      },
      style: shell,
      components: children
    };
  }

  // ------------------------------------------------------------ composers
  function hero(opts) {
    opts = opts || {};
    var tone = opts.tone || "hero";
    var actions = opts.actions || [
      btn(opts.primaryLabel || "Explore services", opts.primaryHref || "/services", "primary"),
      btn(opts.secondaryLabel || "How it works", opts.secondaryHref || "/faq", "ghost")
    ];
    var chips = (opts.chips || []).map(function (chip) {
      return node("div", {
        display: "inline-flex",
        "align-items": "center",
        gap: "8px",
        padding: "7px 12px",
        "border-radius": "999px",
        "background-color": "rgba(255, 255, 255, 0.06)",
        border: "1px solid rgba(255, 255, 255, 0.10)",
        "min-width": "0"
      }, [
        dot(chip.accent === false ? { "background-color": "rgba(255, 255, 255, 0.35)" } : null),
        txt("span", chip.label, {
          "font-size": "12.5px",
          "font-weight": "650",
          "line-height": "1.3",
          color: T.ink
        })
      ]);
    });
    var aside = opts.aside || null;
    var contentChildren = [];
    if (opts.eyebrow) contentChildren.push(pill(opts.eyebrow, tone === "accent" ? "dark" : "accent"));
    contentChildren.push(heading(opts.title, {
      "font-size": opts.titleSize || "clamp(30px, 4.6vw, 54px)",
      "letter-spacing": "-0.035em",
      "line-height": "1.08",
      "max-width": "720px",
      color: tone === "accent" ? T.accentInk : T.ink
    }, "h1"));
    if (opts.description) {
      contentChildren.push(sub(opts.description, {
        "font-size": "17px",
        "max-width": "640px",
        color: tone === "accent" ? "rgba(11, 16, 32, 0.78)" : T.muted
      }));
    }
    contentChildren.push(row(actions, { "margin-top": "6px" }));
    if (chips.length) {
      contentChildren.push(node("div", {
        display: "flex",
        "flex-wrap": "wrap",
        gap: "8px",
        "margin-top": "4px"
      }, chips));
    }
    var content = stack(contentChildren, {
      gap: "16px",
      "flex": aside ? "1 1 420px" : "1 1 auto",
      "min-width": "0",
      "max-width": aside ? "660px" : "100%"
    });
    var components = [content];
    if (aside) {
      components.push(node("div", {
        flex: "1 1 340px",
        "min-width": "0",
        display: "flex",
        "align-items": "stretch"
      }, [aside]));
    }
    return section({
      label: opts.label || "Hero section",
      tone: tone,
      padding: opts.padding || "clamp(26px, 5vw, 58px)",
      gap: "clamp(20px, 3vw, 34px)",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(20px, 4vw, 42px)",
          "align-items": "center",
          "min-width": "0"
        }, components)
      ]
    });
  }

  function featureGrid(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return featureCard(item.icon || "\u2726", item.title, item.text, {
        "min-height": "100%"
      });
    });
    return section({
      label: opts.label || "Feature grid",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: opts.headerAlign || "center",
      children: [
        grid(items, {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, " +
            (opts.minWidth || "250") + "px), 1fr))"
        }),
        opts.action || null
      ].filter(Boolean)
    });
  }

  function bento(opts) {
    opts = opts || {};
    var spotlight = opts.spotlight || {};
    var cards = (opts.items || []).map(function (item) {
      return featureCard(item.icon || "\u25C6", item.title, item.text);
    });
    var spotlightNode = node("div", {
      display: "flex",
      "flex-wrap": "wrap",
      gap: "clamp(18px, 3vw, 34px)",
      "align-items": "center",
      padding: "clamp(20px, 3vw, 32px)",
      "border-radius": T.radius,
      "background-color": T.dark,
      "background-image": "radial-gradient(120% 140% at 90% 0%, rgba(255, 255, 255, 0.14), transparent 58%)",
      border: "1px solid rgba(255, 255, 255, 0.12)",
      "box-shadow": T.shadow,
      "min-width": "0",
      "box-sizing": "border-box"
    }, [
      stack([
        spotlight.eyebrow ? pill(spotlight.eyebrow, "dark") : null,
        heading(spotlight.title || "One workspace for every order", {
          "font-size": "clamp(22px, 3vw, 34px)",
          color: "#ffffff",
          "max-width": "520px"
        }, "h3"),
        para(spotlight.text || "Track orders, manage balance and get help without leaving your account.", {
          "font-size": "15px",
          color: "rgba(255, 255, 255, 0.72)",
          "max-width": "520px"
        }),
        spotlight.action || null
      ].filter(Boolean), { flex: "1 1 300px", gap: "12px" }),
      node("div", {
        flex: "1 1 280px",
        "min-width": "0",
        display: "flex"
      }, [mockup(spotlight.mockup || "dashboard")])
    ]);
    return section({
      label: opts.label || "Bento features",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [spotlightNode, grid(cards)].slice(0, cards.length ? 2 : 1)
    });
  }

  function guide(opts) {
    opts = opts || {};
    var variant = opts.variant || "cards";
    var items = opts.items || [];
    var body;
    if (variant === "timeline" || variant === "checklist") {
      body = node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "12px",
        "max-width": "820px",
        "min-width": "0"
      }, items.map(function (item, index) {
        return numberRow("0" + (index + 1), item.title, item.text);
      }));
    } else {
      body = grid(items.map(function (item, index) {
        return node("div", {
          display: "flex",
          "flex-direction": "column",
          gap: "12px",
          padding: T.padCompact,
          "border-radius": T.radiusSm,
          "background-color": T.surface,
          "background-image": T.lift,
          border: "1px solid " + T.border,
          "box-shadow": T.shadowSoft,
          "min-width": "0",
          "box-sizing": "border-box"
        }, [
          node("div", {
            display: "flex",
            "align-items": "center",
            "justify-content": "space-between",
            gap: "10px"
          }, [
            iconTile("0" + (index + 1), "accent", 40, { "font-size": "13px" }),
            txt("span", "STEP " + (index + 1), {
              "font-size": "10.5px",
              "font-weight": "750",
              "letter-spacing": "0.12em",
              color: T.muted
            })
          ]),
          heading(item.title, {
            "font-size": "18.5px",
            "letter-spacing": "-0.02em",
            "line-height": "1.3"
          }, "h3"),
          para(item.text, {
            "font-size": "14px",
            "line-height": "1.65",
            color: T.muted
          })
        ]);
      }));
    }
    return section({
      label: opts.label || "Step-by-step guide",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "Step-by-step guide",
      title: opts.title,
      description: opts.description,
      headerAlign: opts.headerAlign || "left",
      children: [body, opts.action || null].filter(Boolean)
    });
  }

  function pricing(opts) {
    opts = opts || {};
    var plans = (opts.plans || []).map(planCard);
    return section({
      label: opts.label || "Pricing plans",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "center",
      children: [
        grid(plans, {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, " +
            (opts.minWidth || "240") + "px), 1fr))",
          "align-items": "stretch"
        }),
        opts.note ? para(opts.note, {
          "font-size": "12.5px",
          "text-align": "center",
          color: T.muted,
          "align-self": "center"
        }) : null
      ].filter(Boolean)
    });
  }

  function testimonials(opts) {
    opts = opts || {};
    var cards = (opts.items || []).map(function (item) {
      return quoteCard(item, { "min-height": "100%" });
    });
    return section({
      label: opts.label || "Customer reviews",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "Reviews",
      title: opts.title,
      description: opts.description,
      headerAlign: "center",
      children: [
        grid(cards, {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 260px), 1fr))",
          "align-items": "stretch"
        }),
        opts.note ? sub(opts.note, {
          "font-size": "13px",
          "text-align": "center",
          "align-self": "center"
        }) : null
      ].filter(Boolean)
    });
  }

  function ctaBand(opts) {
    opts = opts || {};
    var accent = opts.tone !== "band";
    var actions = opts.actions || [
      btn(opts.buttonLabel || "Get started", opts.buttonHref || "/services", accent ? "dark" : "primary"),
      accent
        ? arrowLink(opts.linkLabel || "Talk to support", opts.linkHref || "/tickets", {
            color: T.accentInk,
            "opacity": "0.85"
          })
        : arrowLink(opts.linkLabel || "Talk to support", opts.linkHref || "/tickets")
    ];
    return section({
      label: opts.label || "Call to action",
      tone: accent ? "accent" : "band",
      padding: "clamp(22px, 4vw, 40px)",
      gap: "0",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(16px, 3vw, 32px)",
          "align-items": "center",
          "justify-content": "space-between",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "dark") : null,
            heading(opts.title || "Ready to grow your next campaign?", {
              "font-size": "clamp(22px, 3.2vw, 34px)",
              "max-width": "640px",
              color: accent ? T.accentInk : T.ink
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "15px",
              "line-height": "1.65",
              "max-width": "620px",
              color: accent ? "rgba(11, 16, 32, 0.78)" : T.muted
            }) : null
          ].filter(Boolean), { flex: "1 1 360px", gap: "11px" }),
          row(actions, { "flex": "0 1 auto" })
        ])
      ]
    });
  }

  function metrics(opts) {
    opts = opts || {};
    var items = opts.items || [];
    var body;
    if (opts.variant === "ribbon") {
      body = node("div", {
        display: "grid",
        "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 160px), 1fr))",
        gap: "1px",
        "border-radius": T.radiusSm,
        overflow: "hidden",
        border: "1px solid " + T.border,
        "background-color": "rgba(255, 255, 255, 0.05)"
      }, items.map(function (item) {
        return node("div", {
          display: "flex",
          "flex-direction": "column",
          gap: "6px",
          padding: "clamp(16px, 2.4vw, 24px)",
          "background-color": T.surface,
          "min-width": "0",
          "box-sizing": "border-box"
        }, [
          txt("strong", item.value, {
            "font-size": "clamp(21px, 2.6vw, 29px)",
            "font-weight": "800",
            "letter-spacing": "-0.03em",
            "line-height": "1.1",
            color: T.ink
          }),
          txt("span", item.label, {
            "font-size": "12.5px",
            "font-weight": "600",
            color: T.muted,
            "line-height": "1.4"
          })
        ]);
      }));
    } else {
      body = grid(items.map(function (item) {
        return statCell(item.value, item.label);
      }), {
        "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 170px), 1fr))"
      });
    }
    return section({
      label: opts.label || "Key numbers",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: opts.headerAlign || "left",
      children: [body, opts.action || null].filter(Boolean)
    });
  }

  function faqSplit(opts) {
    opts = opts || {};
    var cards = (opts.items || []).map(function (item) {
      return node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "8px",
        padding: "18px 20px",
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        node("div", {
          display: "flex",
          gap: "10px",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          node("span", { "margin-top": "2px" }, [dot()]),
          txt("h3", item.q, {
            "font-size": "15.5px",
            "font-weight": "720",
            "line-height": "1.4",
            "min-width": "0"
          })
        ]),
        para(item.a, {
          "font-size": "13.5px",
          "line-height": "1.65",
          color: T.muted,
          "padding-left": "18px"
        })
      ]);
    });
    return section({
      label: opts.label || "Questions and answers",
      tone: opts.tone || "plain",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(20px, 4vw, 44px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
            heading(opts.title || "Questions, answered", {
              "font-size": "clamp(24px, 3.2vw, 36px)"
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "15px",
              "line-height": "1.7",
              color: T.muted,
              "max-width": "420px"
            }) : null,
            opts.action || arrowLink("Visit help centre", "/faq")
          ].filter(Boolean), { flex: "1 1 280px", gap: "12px" }),
          node("div", {
            flex: "2 1 420px",
            display: "flex",
            "flex-direction": "column",
            gap: "10px",
            "min-width": "0"
          }, cards)
        ])
      ]
    });
  }

  function logoStrip(opts) {
    opts = opts || {};
    var chips = (opts.items || []).map(function (item) {
      return node("div", {
        display: "flex",
        "align-items": "center",
        gap: "11px",
        padding: "12px 15px",
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        iconTile(item.glyph || "\u25CF", "soft", 36),
        stack([
          txt("span", item.name, {
            "font-size": "14px",
            "font-weight": "720",
            "line-height": "1.3"
          }),
          item.meta ? txt("span", item.meta, {
            "font-size": "11.5px",
            color: T.muted,
            "line-height": "1.35"
          }) : null
        ].filter(Boolean), { gap: "1px" })
      ]);
    });
    return section({
      label: opts.label || "Supported platforms",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: opts.headerAlign || "center",
      padding: "clamp(20px, 3vw, 32px)",
      gap: "20px",
      children: [
        node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 190px), 1fr))",
          gap: "10px",
          "min-width": "0"
        }, chips)
      ]
    });
  }

  function mediaChecklist(opts) {
    opts = opts || {};
    var checks = (opts.items || []).map(function (item) {
      return checkRow(item.title, item.text);
    });
    return section({
      label: opts.label || "Checklist with preview",
      tone: opts.tone || "plain",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(20px, 4vw, 44px)",
          "align-items": "center",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
            heading(opts.title || "Everything in one place", {
              "font-size": "clamp(24px, 3.2vw, 36px)",
              "max-width": "520px"
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "15px",
              "line-height": "1.7",
              color: T.muted
            }) : null,
            node("div", {
              display: "flex",
              "flex-direction": "column",
              gap: "14px",
              "margin-top": "4px"
            }, checks),
            opts.action || null
          ].filter(Boolean), { flex: "1 1 340px", gap: "13px", "min-width": "0" }),
          node("div", {
            flex: "1 1 300px",
            "min-width": "0",
            display: "flex",
            "align-items": "center"
          }, [opts.visual || mockup(opts.mockup || "dashboard")])
        ])
      ]
    });
  }

  function articleGrid(opts) {
    opts = opts || {};
    var cards = (opts.items || []).map(function (item, index) {
      return node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "11px",
        padding: T.padCompact,
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "box-shadow": T.shadowSoft,
        "min-width": "0",
        "box-sizing": "border-box",
        "grid-column": index === 0 && opts.featuredFirst ? "1 / -1" : "auto"
      }, [
        node("div", {
          display: "flex",
          "align-items": "center",
          gap: "9px",
          "flex-wrap": "wrap"
        }, [
          item.tag ? pill(item.tag, "accent") : null,
          txt("span", item.meta || "3 min read", {
            "font-size": "12px",
            "font-weight": "600",
            color: T.muted
          })
        ].filter(Boolean)),
        heading(item.title, {
          "font-size": "19px",
          "letter-spacing": "-0.02em",
          "line-height": "1.32"
        }, "h3"),
        para(item.excerpt, {
          "font-size": "14px",
          "line-height": "1.65",
          color: T.muted
        }),
        arrowLink(optionsReadMore(item), item.href || "/blog")
      ]);
    });
    return section({
      label: opts.label || "Article grid",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "From the blog",
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        grid(cards, {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 260px), 1fr))"
        })
      ]
    });
  }

  function optionsReadMore(item) {
    return item.linkLabel || "Read article";
  }

  function articleHeader(opts) {
    opts = opts || {};
    var children = [];
    children.push(row([
      opts.tag ? pill(opts.tag, "accent") : null,
      txt("span", opts.meta || "Updated this week  \u00B7  4 min read", {
        "font-size": "12.5px",
        "font-weight": "600",
        color: T.muted
      })
    ].filter(Boolean), { gap: "12px" }));
    children.push(heading(opts.title || "Your article title goes here", {
      "font-size": "clamp(30px, 4.4vw, 50px)",
      "letter-spacing": "-0.035em",
      "line-height": "1.1",
      "max-width": "880px"
    }, "h1"));
    if (opts.lead) {
      children.push(para(opts.lead, {
        "font-size": "17.5px",
        "line-height": "1.7",
        "color": T.muted,
        "max-width": "760px"
      }));
    }
    if (opts.actions) {
      children.push(row(opts.actions));
    }
    return section({
      label: opts.label || "Article header",
      tone: opts.tone || "hero",
      padding: "clamp(24px, 4vw, 44px)",
      children: [stack(children, { gap: "14px" })]
    });
  }

  function newsletter(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Newsletter",
      tone: opts.tone || "band",
      padding: "clamp(20px, 3.4vw, 34px)",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(16px, 3vw, 28px)",
          "align-items": "center",
          "justify-content": "space-between",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
            heading(opts.title || "New guides in your inbox", {
              "font-size": "clamp(20px, 2.8vw, 28px)",
              "max-width": "560px"
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "14.5px",
              "color": T.muted,
              "max-width": "560px",
              "line-height": "1.65"
            }) : null
          ].filter(Boolean), { flex: "1 1 320px", gap: "10px" }),
          stack([
            node("div", {
              display: "flex",
              gap: "8px",
              "flex-wrap": "wrap",
              "min-width": "0"
            }, [
              node("div", {
                display: "flex",
                "align-items": "center",
                padding: "0 14px",
                "min-height": "46px",
                "min-width": "min(100%, 220px)",
                flex: "1 1 200px",
                "border-radius": "12px",
                "background-color": "rgba(255, 255, 255, 0.05)",
                border: "1px solid " + T.border
              }, [
                txt("span", opts.placeholder || "you@example.com", {
                  "font-size": "13.5px",
                  color: T.muted
                })
              ]),
              btn(opts.buttonLabel || "Subscribe", opts.buttonHref || "/blog", "primary")
            ]),
            txt("span", opts.note || "Layout only: connect your own newsletter form when ready.", {
              "font-size": "11.5px",
              color: T.muted,
              "line-height": "1.5"
            })
          ], { flex: "1 1 340px", gap: "9px" })
        ])
      ]
    });
  }

  function toc(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item, index) {
      return node("div", {
        display: "grid",
        "grid-template-columns": "34px minmax(0, 1fr)",
        "column-gap": "12px",
        "align-items": "center",
        padding: "13px 16px",
        "border-radius": T.radiusXs,
        "background-color": "rgba(255, 255, 255, 0.035)",
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        txt("span", String(index + 1).padStart(2, "0"), {
          "font-size": "12px",
          "font-weight": "750",
          color: T.accent
        }),
        txt("span", item, {
          "font-size": "14px",
          "font-weight": "650",
          "line-height": "1.45"
        })
      ]);
    });
    return section({
      label: opts.label || "Document contents",
      tone: opts.tone || "plain",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 4vw, 40px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
            heading(opts.title || "On this page", {
              "font-size": "clamp(22px, 3vw, 30px)"
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "14.5px",
              "line-height": "1.7",
              color: T.muted
            }) : null,
            opts.action || null
          ].filter(Boolean), { flex: "1 1 260px", gap: "11px" }),
          node("div", {
            flex: "2 1 420px",
            display: "flex",
            "flex-direction": "column",
            gap: "8px",
            "min-width": "0"
          }, items)
        ])
      ]
    });
  }

  function megaFooter(opts) {
    opts = opts || {};
    var columns = (opts.columns || []).map(function (column) {
      return stack([
        txt("span", column.title, {
          "font-size": "11.5px",
          "font-weight": "750",
          "letter-spacing": "0.1em",
          "text-transform": "uppercase",
          color: T.muted
        }),
        node("div", {
          display: "flex",
          "flex-direction": "column",
          gap: "8px",
          "min-width": "0"
        }, (column.links || []).map(function (link) {
          return node("a", {
            display: "inline-flex",
            "align-items": "center",
            "min-height": "30px",
            color: T.ink,
            "font-size": "13.5px",
            "text-decoration": "none",
            "line-height": "1.45",
            "opacity": "0.86"
          }, null, link.label, { href: link.href || "#" });
        }))
      ], { gap: "12px", "min-width": "0" });
    });
    return section({
      label: opts.label || "Footer",
      tone: "hero",
      padding: "clamp(26px, 4vw, 46px)",
      gap: "clamp(22px, 3vw, 34px)",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(22px, 4vw, 44px)",
          "min-width": "0"
        }, [
          stack([
            row([
              iconTile(opts.brandGlyph || "RP", "accent", 42),
              txt("strong", opts.brand || "RoyalPanel", {
                "font-size": "18px",
                "font-weight": "800",
                "letter-spacing": "-0.02em"
              })
            ], { gap: "11px" }),
            para(opts.tagline || "A simpler way to manage your social media orders.", {
              "font-size": "13.5px",
              "line-height": "1.7",
              color: T.muted,
              "max-width": "300px"
            }),
            row((opts.socials || []).map(function (social) {
              return node("a", {
                display: "inline-flex",
                "align-items": "center",
                "justify-content": "center",
                "min-width": "36px",
                "height": "36px",
                "padding": "0 10px",
                "border-radius": "10px",
                "background-color": "rgba(255, 255, 255, 0.06)",
                border: "1px solid " + T.border,
                color: T.ink,
                "font-size": "11.5px",
                "font-weight": "700",
                "text-decoration": "none"
              }, null, social, { href: "#" });
            }), { gap: "8px" })
          ].filter(Boolean), { flex: "1 1 240px", gap: "13px" }),
          node("div", {
            flex: "2 1 420px",
            display: "grid",
            "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 140px), 1fr))",
            gap: "20px",
            "min-width": "0"
          }, columns)
        ]),
        node("div", {
          height: "1px",
          "background-color": "rgba(255, 255, 255, 0.10)"
        }),
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "10px",
          "justify-content": "space-between",
          "align-items": "center"
        }, [
          txt("span", opts.copyright || "\u00A9 " + new Date().getFullYear() + " RoyalPanel. All rights reserved.", {
            "font-size": "12px",
            color: T.muted
          }),
          row((opts.legal || []).map(function (labelLabel) {
            return txt("span", labelLabel, {
              "font-size": "12px",
              color: T.muted
            });
          }), { gap: "14px" })
        ])
      ]
    });
  }

  function footerBar(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Footer support strip",
      tone: "band",
      padding: "clamp(18px, 2.8vw, 26px)",
      gap: "0",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "16px",
          "align-items": "center",
          "justify-content": "space-between",
          "min-width": "0"
        }, [
          row([
            iconTile(opts.glyph || "\u2726", "accent", 36),
            stack([
              txt("strong", opts.title || "Need a hand?", {
                "font-size": "16px",
                "font-weight": "720",
                "line-height": "1.3"
              }),
              txt("span", opts.text || "Browse the help centre or open a support ticket.", {
                "font-size": "13px",
                color: T.muted,
                "line-height": "1.45"
              })
            ], { gap: "1px" })
          ], { gap: "12px", "flex": "1 1 300px" }),
          row(opts.actions || [
            arrowLink("Help centre", "/faq"),
            btn("Open a ticket", "/tickets", "primary")
          ], { gap: "12px" })
        ])
      ]
    });
  }

  function errorHero(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Page not found",
      tone: "hero",
      padding: "clamp(30px, 6vw, 64px)",
      children: [
        stack([
          pill(opts.eyebrow || "404 error", "accent"),
          heading(opts.title || "This page took a wrong turn", {
            "font-size": "clamp(28px, 4.2vw, 46px)",
            "letter-spacing": "-0.035em",
            "line-height": "1.1",
            "text-align": "center"
          }, "h1"),
          para(opts.description || "The link may be out of date. Try one of the popular pages below, or ask support for help.", {
            "font-size": "16px",
            "line-height": "1.7",
            color: T.muted,
            "text-align": "center",
            "max-width": "560px"
          }),
          row(opts.actions || [
            btn("Back to services", "/services", "primary"),
            btn("Open support", "/tickets", "ghost")
          ], { "justify-content": "center", "margin-top": "6px" }),
          node("div", {
            display: "flex",
            "flex-wrap": "wrap",
            gap: "8px",
            "justify-content": "center",
            "margin-top": "4px"
          }, (opts.links || ["Dashboard", "New order", "Add funds", "FAQ", "API"]).map(function (label) {
            return node("a", {
              display: "inline-flex",
              "align-items": "center",
              "min-height": "38px",
              padding: "0 14px",
              "border-radius": "999px",
              "background-color": "rgba(255, 255, 255, 0.05)",
              border: "1px solid " + T.border,
              color: T.ink,
              "font-size": "12.5px",
              "font-weight": "650",
              "text-decoration": "none"
            }, null, label, { href: "#" });
          }))
        ], {
          "align-items": "center",
          gap: "14px",
          "max-width": "760px",
          "margin": "0 auto"
        })
      ]
    });
  }

  function trustStrip(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return node("div", {
        display: "flex",
        gap: "12px",
        "align-items": "flex-start",
        padding: "16px 18px",
        "border-radius": T.radiusSm,
        "background-color": "rgba(255, 255, 255, 0.035)",
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        iconTile(item.icon || "\u2713", "accent", 34),
        stack([
          txt("h3", item.title, {
            "font-size": "14.5px",
            "font-weight": "720",
            "line-height": "1.35"
          }),
          item.text ? txt("span", item.text, {
            "font-size": "12.5px",
            "line-height": "1.55",
            color: T.muted
          }) : null
        ].filter(Boolean), { gap: "3px" })
      ]);
    });
    return section({
      label: opts.label || "Trust badges",
      tone: opts.tone || "plain",
      padding: opts.padding || "clamp(18px, 2.8vw, 26px)",
      gap: "18px",
      children: [
        opts.title ? heading(opts.title, {
          "font-size": "clamp(20px, 2.6vw, 26px)",
          "text-align": opts.headerAlign === "center" ? "center" : "left"
        }, "h2") : null,
        node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 210px), 1fr))",
          gap: "10px",
          "min-width": "0"
        }, items)
      ].filter(Boolean)
    });
  }

  function welcomePanel(opts) {
    opts = opts || {};
    return hero({
      label: opts.label || "Account welcome",
      tone: "hero",
      eyebrow: opts.eyebrow || "Your account",
      title: opts.title || "Welcome back to your dashboard",
      description: opts.description || "All of your orders, balance and support tools in one place.",
      primaryLabel: opts.primaryLabel || "Place a new order",
      primaryHref: opts.primaryHref || "/neworder",
      secondaryLabel: opts.secondaryLabel || "View orders",
      secondaryHref: opts.secondaryHref || "/orders",
      chips: opts.chips || [],
      aside: opts.aside || null
    });
  }

  function actionGrid(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "12px",
        padding: "18px",
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "box-shadow": T.shadowSoft,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        iconTile(item.icon || "\u2192", "soft", 40),
        heading(item.title, {
          "font-size": "16.5px",
          "letter-spacing": "-0.02em",
          "line-height": "1.3"
        }, "h3"),
        para(item.text, {
          "font-size": "13px",
          "line-height": "1.55",
          color: T.muted,
          "flex": "1 1 auto"
        }),
        arrowLink(item.linkLabel || "Open", item.href || "#")
      ]);
    });
    return section({
      label: opts.label || "Quick actions",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 200px), 1fr))",
          gap: "12px",
          "min-width": "0"
        }, items)
      ]
    });
  }

  function statusLegend(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item, index) {
      return node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "7px",
        padding: "15px 16px",
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        row([
          iconTile("0" + (index + 1), "soft", 28, {
            "border-radius": "8px",
            "font-size": "11px"
          }),
          txt("strong", item.label, {
            "font-size": "13.5px",
            "font-weight": "720",
            "line-height": "1.3"
          })
        ], { gap: "9px" }),
        para(item.text, {
          "font-size": "12.5px",
          "line-height": "1.55",
          color: T.muted
        })
      ]);
    });
    return section({
      label: opts.label || "Order status legend",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "Order statuses",
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 180px), 1fr))",
          gap: "10px",
          "min-width": "0"
        }, items),
        opts.note ? para(opts.note, {
          "font-size": "12.5px",
          color: T.muted
        }) : null
      ].filter(Boolean)
    });
  }

  function formatCard(opts) {
    opts = opts || {};
    var lines = (opts.lines || []).map(function (line) {
      return node("div", {
        display: "grid",
        "grid-template-columns": "24px minmax(0, 1fr)",
        "column-gap": "10px",
        "align-items": "start"
      }, [
        txt("span", line.marker || "\u2022", {
          "font-size": "13px",
          color: T.accent,
          "font-weight": "750",
          "line-height": "1.6"
        }),
        txt("span", line.text, {
          "font-size": "13.5px",
          "line-height": "1.6",
          "color": T.ink,
          "font-family": "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace"
        })
      ]);
    });
    return section({
      label: opts.label || "Order format",
      tone: opts.tone || "plain",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 4vw, 38px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
            heading(opts.title || "Order format", {
              "font-size": "clamp(22px, 3vw, 30px)"
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "14px",
              "line-height": "1.7",
              color: T.muted
            }) : null,
            opts.action || null
          ].filter(Boolean), { flex: "1 1 260px", gap: "11px" }),
          node("div", {
            flex: "1.4 1 340px",
            "border-radius": T.radiusSm,
            "background-color": T.dark,
            "background-image": "radial-gradient(120% 120% at 90% 0%, rgba(255, 255, 255, 0.10), transparent 55%)",
            border: "1px solid rgba(255, 255, 255, 0.12)",
            "box-shadow": T.shadow,
            padding: "clamp(16px, 2.4vw, 24px)",
            "min-width": "0",
            "box-sizing": "border-box",
            display: "flex",
            "flex-direction": "column",
            gap: "9px"
          }, [
            row([
              dot(),
              txt("span", opts.cardTitle || "Mass order example", {
                "font-size": "12px",
                "font-weight": "700",
                "letter-spacing": "0.06em",
                "text-transform": "uppercase",
                color: "rgba(255, 255, 255, 0.72)"
              })
            ], { gap: "8px" })
          ].concat(lines))
        ])
      ]
    });
  }

  function paymentSteps(opts) {
    opts = opts || {};
    var steps = (opts.items || []).map(function (item, index) {
      return numberRow("0" + (index + 1), item.title, item.text);
    });
    var methods = (opts.methods || []).map(function (method) {
      return node("div", {
        display: "flex",
        "align-items": "center",
        gap: "9px",
        padding: "9px 13px",
        "border-radius": "999px",
        "background-color": "rgba(255, 255, 255, 0.045)",
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box"
      }, [
        iconTile(method.glyph || "\u25CF", "soft", 26, {
          "border-radius": "8px",
          "font-size": "10px"
        }),
        txt("span", method.label, {
          "font-size": "12.5px",
          "font-weight": "650",
          "line-height": "1.3"
        })
      ]);
    });
    return section({
      label: opts.label || "Payment steps",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "Add funds",
      title: opts.title || "Add funds in three simple steps",
      description: opts.description,
      headerAlign: "left",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 3.4vw, 34px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          node("div", {
            flex: "1.3 1 380px",
            display: "flex",
            "flex-direction": "column",
            gap: "10px",
            "min-width": "0"
          }, steps),
          stack([
            opts.methodsTitle ? txt("span", opts.methodsTitle, {
              "font-size": "11.5px",
              "font-weight": "750",
              "letter-spacing": "0.1em",
              "text-transform": "uppercase",
              color: T.muted
            }) : null,
            node("div", {
              display: "flex",
              "flex-wrap": "wrap",
              gap: "8px",
              "min-width": "0"
            }, methods),
            opts.action || null
          ].filter(Boolean), { flex: "1 1 260px", gap: "12px" })
        ])
      ]
    });
  }

  function promoBanner(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Promo banner",
      tone: "accent",
      padding: "clamp(20px, 3.4vw, 32px)",
      gap: "0",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "16px",
          "align-items": "center",
          "justify-content": "space-between",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "dark") : null,
            heading(opts.title || "Limited-time bonus on your next top-up", {
              "font-size": "clamp(20px, 2.8vw, 28px)",
              "max-width": "640px",
              color: T.accentInk
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "14px",
              "line-height": "1.6",
              "color": "rgba(11, 16, 32, 0.78)",
              "max-width": "600px"
            }) : null
          ].filter(Boolean), { flex: "1 1 340px", gap: "9px" }),
          row(opts.actions || [
            btn(opts.buttonLabel || "Add funds", opts.buttonHref || "/addfunds", "dark")
          ], { gap: "10px" })
        ])
      ]
    });
  }

  function slaCards(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return card([
        row([
          iconTile(item.icon || "\u2726", "soft", 38),
          item.meta ? pill(item.meta, "soft") : null
        ].filter(Boolean), { gap: "9px", "justify-content": "space-between" }),
        heading(item.title, {
          "font-size": "17px",
          "letter-spacing": "-0.02em",
          "line-height": "1.32"
        }, "h3"),
        para(item.text, {
          "font-size": "13.5px",
          "line-height": "1.62",
          color: T.muted
        })
      ], { "min-height": "100%" });
    });
    return section({
      label: opts.label || "Support response times",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "Support",
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        grid(items, {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 240px), 1fr))",
          "align-items": "stretch"
        }),
        opts.action || null
      ].filter(Boolean)
    });
  }

  function checklist(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return checkRow(item.title, item.text);
    });
    return section({
      label: opts.label || "Checklist",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: opts.headerAlign || "left",
      children: [
        node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 280px), 1fr))",
          gap: "16px",
          "min-width": "0",
          "max-width": "960px"
        }, items),
        opts.action || null
      ].filter(Boolean)
    });
  }

  function topicCards(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return node("a", {
        display: "flex",
        "flex-direction": "column",
        gap: "10px",
        padding: "18px",
        "border-radius": T.radiusSm,
        "background-color": T.surface,
        "background-image": T.lift,
        border: "1px solid " + T.border,
        "box-shadow": T.shadowSoft,
        "min-width": "0",
        "box-sizing": "border-box",
        "text-decoration": "none",
        color: T.ink
      }, [
        row([
          iconTile(item.icon || "\u2726", "soft", 38),
          txt("span", item.count || "", {
            "font-size": "11.5px",
            "font-weight": "700",
            "color": T.muted
          })
        ], { gap: "9px", "justify-content": "space-between" }),
        txt("h3", item.title, {
          "font-size": "16px",
          "font-weight": "720",
          "line-height": "1.32"
        }),
        txt("span", item.text || "", {
          "font-size": "12.5px",
          "line-height": "1.55",
          color: T.muted
        })
      ], null, { href: item.href || "#" });
    });
    return section({
      label: opts.label || "Help topics",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow || "Help centre",
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        node("div", {
          display: "grid",
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 210px), 1fr))",
          gap: "11px",
          "min-width": "0"
        }, items)
      ]
    });
  }

  function codeSample(opts) {
    opts = opts || {};
    var lines = (opts.lines || []).map(function (line) {
      return txt("span", line, {
        display: "block",
        "font-family": "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace",
        "font-size": "12.5px",
        "line-height": "1.75",
        color: "rgba(255, 255, 255, 0.82)",
        "white-space": "pre-wrap",
        "overflow-wrap": "anywhere"
      });
    });
    return node("div", {
      "border-radius": T.radiusSm,
      "background-color": T.dark,
      "background-image": "radial-gradient(120% 120% at 92% 0%, rgba(255, 255, 255, 0.10), transparent 55%)",
      border: "1px solid rgba(255, 255, 255, 0.12)",
      "box-shadow": T.shadow,
      padding: "clamp(16px, 2.4vw, 24px)",
      "min-width": "0",
      "box-sizing": "border-box",
      display: "flex",
      "flex-direction": "column",
      gap: "10px"
    }, [
      row([
        dot(),
        txt("span", opts.title || "Example request", {
          "font-size": "11.5px",
          "font-weight": "700",
          "letter-spacing": "0.07em",
          "text-transform": "uppercase",
          color: "rgba(255, 255, 255, 0.7)"
        }),
        opts.badge ? pill(opts.badge, "dark") : null
      ].filter(Boolean), { gap: "9px" }),
      node("div", {
        display: "flex",
        "flex-direction": "column",
        gap: "1px",
        "min-width": "0"
      }, lines),
      opts.note ? txt("span", opts.note, {
        "font-size": "11.5px",
        "line-height": "1.5",
        color: "rgba(255, 255, 255, 0.55)"
      }) : null
    ].filter(Boolean));
  }

  function endpointRows(opts) {
    opts = opts || {};
    var rows = (opts.rows || []).map(function (item) {
      return node("div", {
        display: "grid",
        "grid-template-columns": "64px minmax(0, 1fr)",
        "column-gap": "14px",
        "row-gap": "3px",
        padding: "13px 16px",
        "border-radius": T.radiusXs,
        "background-color": "rgba(255, 255, 255, 0.035)",
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box",
        "align-items": "start"
      }, [
        node("span", {
          display: "inline-flex",
          "align-items": "center",
          "justify-content": "center",
          padding: "3px 0",
          "border-radius": "6px",
          "background-color": "rgba(255, 255, 255, 0.07)",
          border: "1px solid " + T.border,
          color: T.accent,
          "font-size": "10.5px",
          "font-weight": "800",
          "letter-spacing": "0.05em",
          "grid-row": "span 2"
        }, null, item.method || "GET"),
        txt("strong", item.path, {
          "font-family": "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace",
          "font-size": "13.5px",
          "font-weight": "700",
          "line-height": "1.4",
          "overflow-wrap": "anywhere"
        }),
        txt("span", item.text, {
          "font-size": "12.5px",
          "line-height": "1.5",
          color: T.muted,
          "grid-column": "2"
        })
      ]);
    });
    return section({
      label: opts.label || "API endpoints",
      tone: opts.tone || "plain",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 4vw, 38px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          stack([
            opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
            heading(opts.title || "Standard endpoints", {
              "font-size": "clamp(22px, 3vw, 32px)",
              "max-width": "420px"
            }, "h2"),
            opts.description ? para(opts.description, {
              "font-size": "14px",
              "line-height": "1.7",
              color: T.muted
            }) : null,
            opts.sample || null
          ].filter(Boolean), { flex: "1 1 280px", gap: "12px" }),
          node("div", {
            flex: "1.4 1 380px",
            display: "flex",
            "flex-direction": "column",
            gap: "8px",
            "min-width": "0"
          }, rows)
        ])
      ]
    });
  }

  function tierCards(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Commission tiers",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "center",
      children: [
        grid((opts.tiers || []).map(function (tier, index) {
          return node("div", {
            display: "flex",
            "flex-direction": "column",
            gap: "13px",
            padding: "clamp(18px, 2.6vw, 26px)",
            "border-radius": T.radiusSm,
            "background-color": T.surface,
            "background-image": tier.featured
              ? "linear-gradient(180deg, rgba(255, 255, 255, 0.09), rgba(255, 255, 255, 0.015))"
              : T.lift,
            border: tier.featured ? "2px solid " + T.accent : "1px solid " + T.border,
            "box-shadow": T.shadowSoft,
            "min-width": "0",
            "box-sizing": "border-box"
          }, [
            row([
              iconTile("0" + (index + 1), tier.featured ? "accent" : "soft", 34),
              tier.badge ? pill(tier.badge, "soft") : null
            ].filter(Boolean), { gap: "9px", "justify-content": "space-between" }),
            txt("strong", tier.value, {
              "font-size": "clamp(24px, 3vw, 32px)",
              "font-weight": "800",
              "letter-spacing": "-0.03em",
              "line-height": "1.1"
            }),
            txt("span", tier.label, {
              "font-size": "13px",
              "font-weight": "650",
              "color": T.muted,
              "line-height": "1.45"
            }),
            node("div", {
              "border-radius": T.radiusXs,
              "background-color": "rgba(255, 255, 255, 0.04)",
              border: "1px solid " + T.border,
              padding: "11px 13px",
              display: "flex",
              "flex-direction": "column",
              gap: "6px",
              "min-width": "0",
              "box-sizing": "border-box"
            }, [
              txt("span", "You keep", {
                "font-size": "10.5px",
                "font-weight": "750",
                "letter-spacing": "0.09em",
                "text-transform": "uppercase",
                color: T.muted
              }),
              txt("strong", tier.keep || "", {
                "font-size": "15px",
                "font-weight": "750"
              })
            ])
          ]);
        }), {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 220px), 1fr))",
          "align-items": "stretch"
        }),
        opts.note ? para(opts.note, {
          "font-size": "12.5px",
          color: T.muted,
          "text-align": "center",
          "align-self": "center"
        }) : null
      ].filter(Boolean)
    });
  }

  function benefitsList(opts) {
    opts = opts || {};
    var items = (opts.items || []).map(function (item) {
      return checkRow(item.title, item.text);
    });
    return section({
      label: opts.label || "Benefits",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 3.6vw, 36px)",
          "align-items": "flex-start",
          "min-width": "0"
        }, [
          node("div", {
            flex: "1.2 1 360px",
            display: "grid",
            "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 250px), 1fr))",
            gap: "16px",
            "min-width": "0"
          }, items),
          stack([
            opts.aside && opts.aside.title ? heading(opts.aside.title, {
              "font-size": "18px",
              "line-height": "1.3"
            }, "h3") : null,
            opts.aside && opts.aside.text ? para(opts.aside.text, {
              "font-size": "13.5px",
              "line-height": "1.65",
              color: T.muted
            }) : null,
            opts.action || null
          ].filter(Boolean), {
            flex: "1 1 240px",
            gap: "11px",
            padding: T.padCompact,
            "border-radius": T.radiusSm,
            "background-color": "rgba(255, 255, 255, 0.035)",
            border: "1px solid " + T.border,
            "min-width": "0",
            "box-sizing": "border-box"
          })
        ])
      ]
    });
  }

  function compareRows(opts) {
    opts = opts || {};
    var head = ["What you get"].concat(opts.columns || []);
    var header = node("div", {
      display: "grid",
      "grid-template-columns": "1.4fr repeat(" + (opts.columns || []).length + ", minmax(0, 1fr))",
      gap: "10px",
      padding: "0 4px"
    }, head.map(function (label, index) {
      return txt("span", label, {
        "font-size": index === 0 ? "11.5px" : "11.5px",
        "font-weight": "750",
        "letter-spacing": "0.06em",
        "text-transform": "uppercase",
        color: index === 0 ? T.muted : T.accent,
        "text-align": index === 0 ? "left" : "center"
      });
    }));
    var rows = (opts.rows || []).map(function (item) {
      var cells = [
        txt("span", item.label, {
          "font-size": "13.5px",
          "font-weight": "650",
          "line-height": "1.5"
        })
      ];
      (item.values || []).forEach(function (value) {
        cells.push(txt("span", value, {
          "font-size": "13px",
          "font-weight": value === "\u2713" ? "800" : "600",
          "line-height": "1.5",
          color: value === "\u2713" ? T.accent : T.muted,
          "text-align": "center"
        }));
      });
      return node("div", {
        display: "grid",
        "grid-template-columns": "1.4fr repeat(" + (item.values || []).length + ", minmax(0, 1fr))",
        gap: "10px",
        padding: "12px 14px",
        "border-radius": T.radiusXs,
        "background-color": "rgba(255, 255, 255, 0.035)",
        border: "1px solid " + T.border,
        "min-width": "0",
        "box-sizing": "border-box",
        "align-items": "center"
      }, cells);
    });
    return section({
      label: opts.label || "Comparison",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      children: [
        node("div", {
          display: "flex",
          "flex-direction": "column",
          gap: "8px",
          "min-width": "0",
          overflow: "auto"
        }, [header].concat(rows)),
        opts.note ? para(opts.note, { "font-size": "12px", color: T.muted }) : null
      ].filter(Boolean)
    });
  }

  function authPanel(opts) {
    opts = opts || {};
    var bullets = (opts.bullets || []).map(function (item) {
      return checkRow(item.title, item.text);
    });
    return section({
      label: opts.label || "Account introduction",
      tone: "plain",
      children: [
        node("div", {
          display: "flex",
          "flex-wrap": "wrap",
          gap: "clamp(18px, 3.4vw, 34px)",
          "align-items": "stretch",
          "min-width": "0"
        }, [
          node("div", {
            flex: "1 1 320px",
            display: "flex",
            "flex-direction": "column",
            gap: "13px",
            padding: "clamp(20px, 3vw, 32px)",
            "border-radius": T.radius,
            "background-color": T.surfaceSoft,
            "background-image": "radial-gradient(120% 140% at 90% 0%, rgba(255, 255, 255, 0.14), transparent 55%), linear-gradient(135deg, " + T.surfaceSoft + ", " + T.dark + ")",
            border: "1px solid " + T.border,
            "box-shadow": T.shadow,
            "min-width": "0",
            "box-sizing": "border-box",
            "justify-content": "space-between"
          }, [
            stack([
              opts.eyebrow ? pill(opts.eyebrow, "accent") : null,
              heading(opts.title || "Welcome back. Pick up where you left off.", {
                "font-size": "clamp(23px, 3vw, 32px)",
                "line-height": "1.18",
                color: T.ink
              }, "h2"),
              btn(opts.linkLabel || "Go to the form", "#", "primary")
            ].filter(Boolean), { gap: "12px" })
          ].filter(Boolean)),
          node("div", {
            flex: "1.3 1 360px",
            display: "flex",
            "flex-direction": "column",
            gap: "14px",
            "justify-content": "center",
            "min-width": "0"
          }, bullets)
        ])
      ]
    });
  }

  function emptyState(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Empty state",
      tone: "plain",
      padding: "clamp(24px, 4vw, 44px)",
      children: [
        stack([
          iconTile(opts.glyph || "\u25CB", "soft", 52),
          heading(opts.title || "Nothing here yet", {
            "font-size": "clamp(21px, 2.8vw, 26px)",
            "text-align": "center",
            "line-height": "1.3"
          }, "h2"),
          para(opts.description || "When you place your first order, it will appear here with its live status.", {
            "font-size": "14.5px",
            "line-height": "1.65",
            color: T.muted,
            "text-align": "center",
            "max-width": "460px"
          }),
          row(opts.actions || [
            btn(opts.buttonLabel || "Place your first order", opts.buttonHref || "/neworder", "primary"),
            btn("Browse services", "/services", "ghost")
          ], { "justify-content": "center" })
        ], {
          "align-items": "center",
          "text-align": "center",
          "max-width": "620px",
          "margin": "0 auto",
          gap: "13px"
        })
      ]
    });
  }

  function highlights(opts) {
    opts = opts || {};
    return section({
      label: opts.label || "Account highlights",
      tone: opts.tone || "plain",
      eyebrow: opts.eyebrow,
      title: opts.title,
      description: opts.description,
      headerAlign: "left",
      pad: true,
      children: [
        grid((opts.items || []).map(function (item) {
          return statCell(item.value, item.label);
        }), {
          "grid-template-columns": "repeat(auto-fit, minmax(min(100%, 170px), 1fr))"
        }),
        opts.action || null
      ].filter(Boolean)
    });
  }

  // ---------------------------------------------------- edition + blocks
  function applyBlock(editor, id, label, content, options) {
    var manager = editor.BlockManager;
    var block = manager.get(id);
    var definition = {
      label: label,
      category: "Page Templates",
      content: content,
      attributes: { "data-id": id },
      bldStaticPreview: true
    };
    if (options && options.family) {
      definition.bldLayoutFamily = options.family;
    }
    if (block) {
      block.set(definition);
    } else {
      manager.add(id, definition);
    }
  }

  function register(installer) {
    if (typeof installer === "function") packs.push(installer);
  }

  function install(editor) {
    packs.forEach(function (installer) {
      try {
        installer(editor, api);
      } catch (error) {
        if (window.console && console.error) {
          console.error("[builder:design-pack] failed: " + (error && error.message ? error.message : error));
        }
      }
    });
  }

  var api = {
    T: T,
    node: node,
    txt: txt,
    para: para,
    sub: sub,
    heading: heading,
    stack: stack,
    row: row,
    grid: grid,
    pill: pill,
    dot: dot,
    iconTile: iconTile,
    btn: btn,
    arrowLink: arrowLink,
    card: card,
    featureCard: featureCard,
    checkRow: checkRow,
    numberRow: numberRow,
    statCell: statCell,
    quoteCard: quoteCard,
    planCard: planCard,
    mockup: mockup,
    section: section,
    hero: hero,
    featureGrid: featureGrid,
    bento: bento,
    guide: guide,
    pricing: pricing,
    testimonials: testimonials,
    ctaBand: ctaBand,
    metrics: metrics,
    faqSplit: faqSplit,
    logoStrip: logoStrip,
    mediaChecklist: mediaChecklist,
    articleGrid: articleGrid,
    articleHeader: articleHeader,
    newsletter: newsletter,
    toc: toc,
    megaFooter: megaFooter,
    footerBar: footerBar,
    errorHero: errorHero,
    trustStrip: trustStrip,
    welcomePanel: welcomePanel,
    actionGrid: actionGrid,
    statusLegend: statusLegend,
    formatCard: formatCard,
    paymentSteps: paymentSteps,
    promoBanner: promoBanner,
    slaCards: slaCards,
    checklist: checklist,
    topicCards: topicCards,
    codeSample: codeSample,
    endpointRows: endpointRows,
    tierCards: tierCards,
    benefitsList: benefitsList,
    compareRows: compareRows,
    authPanel: authPanel,
    emptyState: emptyState,
    highlights: highlights,
    applyBlock: applyBlock,
    register: register,
    install: install
  };

  return api;
})();
