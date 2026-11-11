const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const assertions = [
  [
    "conflict codes are recognised",
    editor.includes("DRAFT_CHANGED: true") &&
      editor.includes("function isBuilderConflictError(error)") &&
      editor.includes("var isConflict = isBuilderConflictError(error);"),
  ],
  [
    "HTTP 5xx non-JSON is reported as a server error, not an expired session",
    editor.includes('contentTypeError.code = "SERVER_ERROR"'),
  ],
  [
    "brand save offers Reload latest on DRAFT_CONFLICT",
    editor.includes('error.code === "DRAFT_CONFLICT"') &&
      editor.includes('label: "Reload latest"'),
  ],
  [
    "unload guard covers every page and the brand candidate",
    editor.includes("function hasUnsavedWork()") &&
      editor.includes("if (hasUnsavedWork()) {"),
  ],
  [
    "in-flight save clears dirty on a page the user left",
    editor.includes("activePage !== snapshot.page &&") &&
      editor.includes("currentSt.revision === snapshot.revision"),
  ],
  [
    "page switch keeps an unsaved brand candidate",
    editor.includes('typeof window.cancelColorPreview === "function" &&') &&
      editor.includes("!brandState.localDirty"),
  ],
  [
    "new-tab preview saves first and drops opener",
    editor.includes("win.opener = null") &&
      editor.includes("var previewSave = activeState().dirty"),
  ],
  [
    "new-tab preview no longer passes css as body class",
    !editor.includes('String((data && data.css) || "")'),
  ],
  [
    "export does not force a save",
    editor.includes("saveDraft({ silent: true, force: false })"),
  ],
  [
    "no mojibake left in editor-app.js",
    !/â/.test(editor),
  ],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) {
    console.log("PASS " + item[0]);
  } else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("recheck_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("recheck_contract_test: all " + assertions.length + " checks passed");
