import { readFileSync } from "node:fs";
import { strict as assert } from "node:assert";

const source = readFileSync("assets/js/builder/editor-app.js", "utf8");

assert.match(
  source,
  /function storePayloadToServer\(page, payload, expectedChecksum\)/,
  "save transport must accept the expected draft checksum",
);
assert.match(
  source,
  /requestPayload\.expected_checksum = expectedChecksum/,
  "save transport must send expected_checksum",
);
assert.match(
  source,
  /var expectedChecksum = requestState\.savedChecksum/,
  "queued save must read the latest server checksum when execution starts",
);
assert.match(
  source,
  /data\.status === "draft" \? data\.checksum \|\| null : null/,
  "published fallback checksum must not be treated as a draft checksum",
);
assert.match(
  source,
  /currentSt\.loadedStatus = "draft"/,
  "successful save must mark page state as draft-backed",
);
assert.doesNotMatch(
  source,
  /\(e\.key === "Delete" \|\| e\.key === "Backspace"\)/,
  "Backspace must not be a component deletion shortcut",
);
assert.match(
  source,
  /themeSettingsRevert: base \+ "\/theme-settings-revert"/,
  "color scheme revert endpoint must be wired in getEndpoints",
);
assert.match(
  source,
  /restorePayload\.expected_checksum = restoreState\.savedChecksum/,
  "history restore must send the current draft checksum",
);

console.log("editor_save_contract_test: PASS");
