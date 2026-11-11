const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const coach = require("../../assets/js/builder/task-coach.js");
const template = read("core/temp/admin/appearance/themes-builder.php");
const editor = read("assets/js/builder/editor-app.js");
const tasks = coach.TASKS;
const ADVANCE = ["click", "input", "change", "exists"];
const BANNED = /\b(section|component|node|selector|css|html|checksum|slug|json|token|dom)\b/i;

function everyStep(test) {
  return tasks.every(function (task) {
    return task.steps.every(function (step) {
      return test(step, task);
    });
  });
}

// "#someId ..." or '[data-rail-tab="x"]' targets must exist in the template.
function targetKnown(selector) {
  if (!selector) return true;
  const idMatch = /^#([A-Za-z0-9_-]+)/.exec(selector);
  if (idMatch) {
    return template.includes('id="' + idMatch[1] + '"') || editor.includes('"' + idMatch[1] + '"');
  }
  const rail = /^\[data-rail-tab="([a-z]+)"\]$/.exec(selector);
  if (rail) return template.includes('data-rail-tab="' + rail[1] + '"');
  const device = /^\[data-device="([A-Za-z]+)"\]$/.exec(selector);
  if (device) return template.includes('data-device="' + device[1] + '"');
  return selector === ".bld-card-add" ? editor.includes('"bld-card-add"') : false;
}

const assertions = [
  ["five tasks in the agreed order", tasks.map(function (t) { return t.id; }).join(",") === "look,text,announcement,phone,publish"],
  ["every task has 2 to 5 steps", tasks.every(function (t) { return t.steps.length >= 2 && t.steps.length <= 5; })],
  ["every step has short text and hint", everyStep(function (s) { return s.text.length > 0 && s.text.length <= 90 && s.hint.length > 0 && s.hint.length <= 120; })],
  ["every step uses a known advance type", everyStep(function (s) { return ADVANCE.indexOf(s.advance) !== -1; })],
  ["exists steps name the selector to wait for", everyStep(function (s) { return s.advance !== "exists" || typeof s.exists === "string"; })],
  ["non-exists steps have a target", everyStep(function (s) { return s.advance === "exists" || typeof s.target === "string"; })],
  ["every target exists in the template or editor", everyStep(function (s) { return targetKnown(s.target) && (s.advance !== "exists" || targetKnown(s.exists) || /^#friendlyInspector/.test(s.exists)); })],
  ["no developer words in labels, text, hints or done text", tasks.every(function (t) { return !BANNED.test(t.label) && !BANNED.test(t.doneText) && t.steps.every(function (s) { return !BANNED.test(s.text) && !BANNED.test(s.hint); }); })],
  ["task labels are unique", new Set(tasks.map(function (t) { return t.label; })).size === tasks.length],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) console.log("PASS " + item[0]);
  else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("task_coach_test: " + failed + " failed");
  process.exit(1);
}
console.log("task_coach_test: all " + assertions.length + " checks passed");
