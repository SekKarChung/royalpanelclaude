// Dev-only visual renderer for the v7 design packs.
//
// Loads the design core + a pack directly from source (no build step, no
// browser editor) and screenshots every design the pack registers. Designers
// and QA use this for a fast visual loop:
//
//   node tests/theme_builder/pack_preview.cjs a
//   node tests/theme_builder/pack_preview.cjs b
//   node tests/theme_builder/pack_preview.cjs basics
//
// Output: artifacts/v7-preview/<pack>/<block-id>.png (desktop 1180px and phone
// 390px are both captured). The static markup mirrors the storefront renderer
// (inline styles + theme variables) closely enough for design review.
const fs = require("node:fs");
const path = require("node:path");
const { chromium } = require("@playwright/test");
const harness = require("./design_pack_harness.js");

const root = path.join(__dirname, "..", "..");
const PACKS = {
  a: "assets/js/builder/section-design-pack-a.js",
  b: "assets/js/builder/section-design-pack-b.js",
  basics: "assets/js/builder/section-design-basics.js",
};
const PALETTE = {
  "--smm-primary": "#d4ff00",
  "--smm-accent": "#10b981",
  "--smm-bg": "#020204",
  "--smm-surface": "#0a0a0a",
  "--smm-secondary": "#1a1a2e",
  "--smm-text": "#e2e8f0",
  "--smm-border": "#1e293b",
};
const VOID_TAGS = {
  img: true, br: true, hr: true, input: true, source: true, meta: true,
  link: true, area: true, base: true, col: true, embed: true, param: true,
  track: true, wbr: true,
};

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

function styleAttr(style) {
  if (!style || typeof style !== "object") return "";
  return Object.keys(style)
    .filter((property) => /^[a-z-]+$/.test(property))
    .map((property) => property + ":" + String(style[property]))
    .join(";");
}

function serialize(component) {
  if (Array.isArray(component)) {
    return component.map(serialize).join("");
  }
  if (!component || typeof component !== "object") return "";
  const tag = String(component.tagName || "div").toLowerCase();
  let attributes = "";
  const sourceAttributes = component.attributes || {};
  Object.keys(sourceAttributes).forEach((name) => {
    if (/^on/i.test(name) || name === "srcdoc" || name === "formaction") return;
    attributes += " " + name + '="' +
      escapeHtml(String(sourceAttributes[name])) + '"';
  });
  const style = styleAttr(component.style || {});
  if (style) attributes += ' style="' + escapeHtml(style) + '"';
  const inner = (component.content !== undefined
    ? escapeHtml(String(component.content))
    : "") + serialize(component.components || []);
  if (VOID_TAGS[tag]) {
    let extra = "";
    if (tag === "img") {
      const src = String(sourceAttributes.src || "");
      if (src.charAt(0) === "/") {
        extra = ' src="file:///' +
          path.join(root, src.replace(/^\//, "")).replace(/\\/g, "/") + '"';
      }
    }
    return "<" + tag + extra + attributes + ">";
  }
  return "<" + tag + attributes + ">" + inner + "</" + tag + ">";
}

function pageHtml(bodyMarkup) {
  const variables = Object.keys(PALETTE)
    .map((name) => name + ":" + PALETTE[name] + ";")
    .join("");
  return "<!doctype html><html><head><meta charset=\"utf-8\">" +
    "<style>:root{" + variables + "}" +
    "*{box-sizing:border-box}html,body{margin:0;padding:0}" +
    "body{background:var(--smm-bg);color:var(--smm-text);" +
    "font-family:Inter,system-ui,-apple-system,Segoe UI,sans-serif;" +
    "-webkit-font-smoothing:antialiased}" +
    ".stage{padding:22px;max-width:1180px;margin:0 auto}" +
    ".phone .stage{max-width:390px;padding:12px}" +
    "a{text-decoration:none}" +
    "</style></head><body class=\"stage-wrap\"><div class=\"stage\">" +
    bodyMarkup + "</div></body></html>";
}

async function main() {
  const packKey = (process.argv[2] || "").toLowerCase();
  const packFile = PACKS[packKey];
  if (!packFile) {
    console.error("Usage: node tests/theme_builder/pack_preview.cjs a|b|basics");
    process.exit(1);
  }
  const { blocks } = harness.loadPack([packFile]);
  const outDir = path.join(root, "artifacts", "v7-preview", packKey);
  fs.mkdirSync(outDir, { recursive: true });

  const browser = await chromium.launch();
  const desktop = await browser.newContext({ viewport: { width: 1240, height: 1000 } });
  const phone = await browser.newContext({ viewport: { width: 390, height: 900 } });
  const problems = [];

  for (const id of Array.from(blocks.keys())) {
    const block = blocks.get(id);
    const content = block.values.content;
    const diagnostics = harness.validateDesign(id, content);
    diagnostics.forEach((message) => problems.push(message));
    const html = pageHtml(serialize(content));
    const file = path.join(outDir, id + ".html");
    fs.writeFileSync(file, html);
    const page = await desktop.newPage();
    await page.setContent(html, { waitUntil: "load" });
    await page.screenshot({ path: path.join(outDir, id + ".png"), fullPage: true });
    await page.close();
    const mobile = await phone.newPage();
    await mobile.setContent(pageHtml(serialize(content)).replace("<body class=\"stage-wrap\">", "<body class=\"stage-wrap phone\">"), { waitUntil: "load" });
    await mobile.screenshot({ path: path.join(outDir, id + "-phone.png"), fullPage: true });
    await mobile.close();
  }
  await browser.close();

  console.log("pack-preview: " + packKey + " -> " + outDir + " (" + blocks.size + " designs)");
  if (problems.length) {
    console.log("PROBLEMS:");
    problems.slice(0, 60).forEach((message) => console.log("  " + message));
    process.exitCode = 1;
  }
}

main().catch((error) => {
  console.error("pack-preview failed:", error);
  process.exit(1);
});
