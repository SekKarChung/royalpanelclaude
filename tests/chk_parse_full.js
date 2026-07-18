const fs = require("fs");
const path = require("path");
const projectRoot = path.resolve(__dirname, "..");
const src = fs.readFileSync(
  path.join(projectRoot, "assets/js/builder/editor-app.js"),
  "utf-8",
);

// Check for BOM
if (src.charCodeAt(0) === 0xfeff) {
  console.log("BOM DETECTED at start");
}

// Check last lines
const lines = src.split("\n");
console.log("Total lines:", lines.length);
console.log("Last 5 lines:");
for (let i = Math.max(0, lines.length - 5); i < lines.length; i++) {
  console.log(`  Line ${i + 1}: [${lines[i]}]`);
}

// Try espree parsing
try {
  const espree = require("espree");
  espree.parse(src, { ecmaVersion: 2020, tolerant: true });
  console.log("ESPREE: Parse OK");
} catch (e) {
  console.log("ESPREE ERROR:", e.message);
  if (e.lineNumber) console.log("  at line:", e.lineNumber, "col:", e.column);
}

// Check bracket/brace/paren balance
let depth = { "(": 0, "[": 0, "{": 0 };
let inSingle = false,
  inDouble = false,
  inTpl = false;
let inComment = false,
  inLineComment = false;
let lastOpenQuote = 0;

for (let i = 0; i < src.length; i++) {
  const ch = src[i];
  const prev = i > 0 ? src[i - 1] : "";
  const prev2 = i > 1 ? src[i - 2] : "";

  if (inLineComment && ch === "\n") {
    inLineComment = false;
    continue;
  }
  if (inLineComment) continue;
  if (inComment) {
    if (prev === "*" && ch === "/") inComment = false;
    continue;
  }

  if (inSingle) {
    if (ch === "\\") {
      i++;
      continue;
    }
    if (ch === "'") {
      inSingle = false;
    }
    continue;
  }
  if (inDouble) {
    if (ch === "\\") {
      i++;
      continue;
    }
    if (ch === '"') {
      inDouble = false;
    }
    continue;
  }
  if (inTpl) {
    if (ch === "\\") {
      i++;
      continue;
    }
    if (ch === "`") {
      inTpl = false;
    }
    continue;
  }

  if (ch === "/" && prev === "/") {
    inLineComment = true;
    continue;
  }
  if (ch === "*" && prev === "/") {
    inComment = true;
    continue;
  }

  if (ch === "'") {
    inSingle = true;
    lastOpenQuote = i;
    continue;
  }
  if (ch === '"') {
    inDouble = true;
    lastOpenQuote = i;
    continue;
  }
  if (ch === "`") {
    inTpl = true;
    lastOpenQuote = i;
    continue;
  }

  if (ch === "(") depth["("]++;
  if (ch === ")") depth["("]--;
  if (ch === "[") depth["["]++;
  if (ch === "]") depth["["]--;
  if (ch === "{") depth["{"]++;
  if (ch === "}") depth["{"]--;
}

console.log("\nFinal state:");
console.log("  inSingle:", inSingle, "inDouble:", inDouble, "inTpl:", inTpl);
console.log(
  "  depth (: " + depth["("] + "  [: " + depth["["] + "  {: " + depth["{"],
);
if (inSingle || inDouble || inTpl) {
  const lineNum = src.substring(0, lastOpenQuote).split("\n").length;
  console.log("  Last open quote at line:", lineNum, "char:", lastOpenQuote);
}

// Also check if the last meaningful code is complete
const lastCodeLine = lines[lines.length - 2]; // line 2409 in 1-based
console.log("\nLine 2409:", JSON.stringify(lastCodeLine));
