import { readFileSync } from "node:fs";
import { strict as assert } from "node:assert";

const source = readFileSync(
  "assets/js/builder/friendly-inspector.js",
  "utf8",
);

assert.match(
  source,
  /var attrWhitelist = capabilities\.attributes \|\| \[\];/,
  "attrWhitelist must be defined for base and custom modes",
);
assert.match(
  source,
  /if \(!isBaseNode \|\| attrWhitelist\.indexOf\("src"\) !== -1\)/,
  "image src control must render for custom blocks",
);
assert.match(
  source,
  /if \(!isBaseNode \|\| attrWhitelist\.indexOf\("alt"\) !== -1\)/,
  "image alt control must render for custom blocks",
);

console.log("inspector_image_contract_test: PASS");
