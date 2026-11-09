"use strict";

// Test sanitizeOrderIds by extracting it from the source
const fs = require("fs");
const path = require("path");
const vm = require("vm");

// Load and evaluate the module to extract sanitizeOrderIds
const jsCode = fs.readFileSync(
  path.join(__dirname, "../../assets/js/panel/perfect/tickets-page.js"),
  "utf-8",
);

// Create a sandbox with the function exposed on window
let calledInit = false;
const sandbox = {
  window: { TicketsPage: {} },
  document: {
    readyState: "complete",
    // initAttachments queries these optional controls before returning on
    // pages that do not have the ticket attachment UI. Keep this DOM stub
    // aligned with the browser API used by the production script.
    getElementById: () => null,
    addEventListener: (event, fn) => {
      if (event === "DOMContentLoaded") {
        // Don't call the init function - it needs DOM elements
      }
    },
    querySelector: () => null,
  },
  console,
};
vm.createContext(sandbox);
vm.runInContext(jsCode, sandbox);

const sanitize = sandbox.window.TicketsPage.sanitizeOrderIds;

let passed = 0;
function check(condition, message) {
  if (!condition) {
    console.error("FAIL:", message);
    process.exit(1);
  }
  passed++;
}

check(typeof sanitize === "function", "sanitizeOrderIds is a function");
check(sanitize("") === "", "empty input returns empty");
check(
  sanitize("10, 10, abc20") === "10,20",
  "whitespace and non-numeric removed, deduped",
);
check(
  sanitize(",,10,,20,,") === "10,20",
  "leading/trailing/double commas removed",
);
check(sanitize("20,10,20") === "20,10", "duplicates preserve first-seen order");
check(sanitize("5") === "5", "single ID preserved");

console.log(`All ${passed} JS tests passed.`);
