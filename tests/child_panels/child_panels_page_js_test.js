"use strict";

const fs = require("fs");
const path = require("path");
const assert = require("assert");

const root = path.resolve(__dirname, "../../");

const adminSource = fs.readFileSync(
    path.join(root, "assets/js/admin/child-panels.js"),
    "utf8"
);
const clientSource = fs.readFileSync(
    path.join(root, "assets/js/panel/perfect/child-panels-page.js"),
    "utf8"
);

assert(adminSource.includes('"use strict"'), 'admin: contains "use strict"');
assert(adminSource.includes(".panel-action"), "admin: contains .panel-action");
assert(adminSource.includes("panelActionForm"), "admin: contains panelActionForm");
assert(adminSource.includes("credential-toggle"), "admin: contains credential-toggle");
assert(adminSource.includes("submit.disabled = true"), "admin: disables submit button");

assert(clientSource.includes('"use strict"'), 'client: contains "use strict"');
assert(clientSource.includes("[data-password-target]"), "client: contains data-password-target");
assert(clientSource.includes("[data-child-panels-form]"), "client: contains data-child-panels-form");
assert(clientSource.includes("Passwords do not match."), "client: contains passwords do not match message");
assert(clientSource.includes("submit.disabled = true"), "client: disables submit button");
assert(!clientSource.includes("$."), "client: does not use jQuery");

console.log("child_panels_page_js_test: PASS");
