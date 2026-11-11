// Round 3 / V1 — WCAG contrast guard for the builder token pairs.
// Parses the token blocks straight from builder.css so the check can never
// drift from the stylesheet: dark :root block + the light chrome overrides.
const fs = require("fs");
const path = require("path");

const cssPath = path.join(
  __dirname,
  "..",
  "..",
  "assets",
  "css",
  "admin",
  "builder.css",
);
const css = fs.readFileSync(cssPath, "utf8");

function parseBlock(startMarker) {
  const start = css.indexOf(startMarker);
  if (start === -1) throw new Error("token block not found: " + startMarker);
  const open = css.indexOf("{", start);
  const close = css.indexOf("}", open);
  const body = css.slice(open + 1, close);
  const tokens = {};
  const re = /--([a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{6})\s*;/g;
  let match;
  while ((match = re.exec(body))) tokens[match[1]] = match[2];
  return tokens;
}

const dark = parseBlock(":root {");
const light = parseBlock("body.bld-chrome-light {");

function srgbToLinear(value) {
  const channel = value / 255;
  return channel <= 0.04045
    ? channel / 12.92
    : Math.pow((channel + 0.055) / 1.055, 2.4);
}

function luminance(hex) {
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);
  return (
    0.2126 * srgbToLinear(r) +
    0.7152 * srgbToLinear(g) +
    0.0722 * srgbToLinear(b)
  );
}

function ratio(a, b) {
  const l1 = luminance(a);
  const l2 = luminance(b);
  const [hi, lo] = l1 >= l2 ? [l1, l2] : [l2, l1];
  return (hi + 0.05) / (lo + 0.05);
}

const failures = [];
function check(label, fgToken, bgToken, tokens, minimum) {
  const fg = tokens[fgToken];
  const bg = tokens[bgToken];
  if (!fg || !bg) throw new Error("missing token for " + label);
  const value = ratio(fg, bg);
  const ok = value >= minimum;
  console.log(
    (ok ? "PASS " : "FAIL ") +
      label.padEnd(34) +
      fg +
      " on " +
      bg +
      "  " +
      value.toFixed(2) +
      ":1",
  );
  if (!ok) failures.push(label + " (" + value.toFixed(2) + ":1)");
}

console.log("-- dark editor --");
for (const surface of ["bld-bg", "bld-panel", "bld-panel-2", "bld-panel-3"]) {
  check("fg on " + surface, "bld-fg", surface, dark, 4.5);
  check("fg-soft on " + surface, "bld-fg-soft", surface, dark, 4.5);
  check("fg-mute on " + surface, "bld-fg-mute", surface, dark, 4.5);
}
// faint is decoration-only; keep it above the 3:1 non-text bar.
for (const surface of ["bld-bg", "bld-panel", "bld-panel-2"]) {
  check("faint (decoration) on " + surface, "bld-fg-faint", surface, dark, 3);
}

console.log("-- light editor --");
for (const surface of ["bld-panel", "bld-panel-2", "bld-panel-3"]) {
  check("fg on " + surface, "bld-fg", surface, light, 4.5);
  check("fg-soft on " + surface, "bld-fg-soft", surface, light, 4.5);
  check("fg-mute on " + surface, "bld-fg-mute", surface, light, 4.5);
}

const guided = parseBlock("body.bld-chrome-light .bld-guided {");
console.log("-- guided light editor --");
for (const surface of ["bld-bg", "bld-panel", "bld-panel-2", "bld-panel-3"]) {
  check("guided fg on " + surface, "bld-fg", surface, guided, 4.5);
  check("guided help on " + surface, "bld-fg-soft", surface, guided, 4.5);
}
check("guided primary text", "bld-fg", "bld-amber", guided, 4.5);
check("guided scope label", "bld-blue", "bld-panel-2", guided, 4.5);
check("guided focus on panel", "bld-blue", "bld-panel", guided, 3);
if (failures.length) {
  console.error("contrast_check: FAILED -> " + failures.join(", "));
  process.exit(1);
}
console.log("contrast_check: all token pairs pass.");
