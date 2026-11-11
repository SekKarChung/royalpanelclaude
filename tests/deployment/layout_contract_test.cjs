const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const root = path.resolve(__dirname, "../..");
const app = fs.existsSync(path.join(root, "core")) ? root : path.join(root, "RoyalPanel_1462026");
const pkg = JSON.parse(fs.readFileSync(path.join(app, "package.json"), "utf8"));
const tests = JSON.parse(fs.readFileSync(path.join(app, "test-scripts.json"), "utf8"));
const names = Object.keys(pkg.scripts).filter(name => name === "test" || name.startsWith("test:"));
assert.deepEqual(names.sort(), Object.keys(tests).sort(), "Every npm test must have one preserved snapshot command");
for (const name of names) {
  assert.equal(pkg.scripts[name], `node project-test.cjs ${name}`, `Test entry does not use the layout adapter: ${name}`);
  assert.equal(typeof tests[name], "string");
  assert.ok(tests[name].trim(), `Missing original command: ${name}`);
}
for (const file of ["tools/project_paths.php", "tools/run_project_checks.py", ".github/workflows/ci.yml", "tests/backend/organized_layout_smoke.php"]) {
  assert.ok(fs.existsSync(path.join(root, file)), `Missing repository entry point: ${file}`);
}
console.log(`Organized layout exposes ${names.length} npm test commands`);
