const fs = require("fs");
const path = require("path");

// Regression pin for the "not live yet" / Go-live pending decision.
// Root cause (production bug): the builder counted a page as having
// unpublished work whenever a DRAFT ROW merely existed (loadedStatus ===
// "draft"). After a publish the draft row is retained byte-identical to the
// published version, so the builder wrongly reported "N not live yet" and
// listed the live page as publishable. The authoritative signal is the
// server's has_unpublished_changes (cached in _serverDraftPages); a page is
// pending only when it has unsaved edits (dirty) or the server says so.
// See editor-app.js applyPageStatusDots (Step 14) for the source of truth.

const root = path.resolve(__dirname, "..", "..");
const editorApp = fs.readFileSync(
  path.join(root, "assets", "js", "builder", "editor-app.js"),
  "utf8",
);

const buggyPatterns = [
  // countUnpublishedChanges must not treat a loaded draft row as pending.
  'if (st.dirty || st.loadedStatus === "draft") {',
  // The current-page pending check in listPendingPublishItems.
  'currentState.loadedStatus === "draft"',
  // The pageStates pending loops in both the review list and the manifest.
  'if (st && (st.dirty || st.loadedStatus === "draft")) addPage(slug);',
];

const requiredPatterns = [
  // Pending is decided by dirty or the server decision table.
  "if (st.dirty || _serverDraftPages[slug]) {",
  'if (currentState.dirty || _serverDraftPages[current]) {',
  "if (st && (st.dirty || _serverDraftPages[slug])) addPage(slug);",
  // The page-state badge reads the server decision, not draft existence.
  ": _serverDraftPages[pageSlug]",
  // A successful save marks the page pending eagerly (self-healing on the
  // next pages-status refresh, which rebuilds _serverDraftPages wholesale).
  "_serverDraftPages[snapshot.page] = true;",
  // Brand colours pending comes from the server decision too, not the mere
  // existence of a draft settings row.
  "response.has_unpublished_changes !== undefined",
];

let failed = 0;

buggyPatterns.forEach((needle) => {
  const absent = editorApp.indexOf(needle) === -1;
  if (absent) {
    console.log("PASS: removed existence heuristic -> " + needle);
  } else {
    console.error("FAIL: stale draft-existence pending check still present -> " + needle);
    failed++;
  }
});

requiredPatterns.forEach((needle) => {
  const present = editorApp.indexOf(needle) !== -1;
  if (present) {
    console.log("PASS: server-decision pending logic present -> " + needle);
  } else {
    console.error("FAIL: expected pending logic rewrite missing -> " + needle);
    failed++;
  }
});

if (failed > 0) {
  console.error("pending_status_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("pending_status_contract_test: ALL PASSED");
