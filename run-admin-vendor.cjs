const fs = require("node:fs");
const path = require("node:path");
const local = path.join(__dirname, "tools", "vendor-admin-assets.cjs");
const organized = path.join(__dirname, "..", "tools", "vendor-admin-assets.cjs");
const script = fs.existsSync(local) ? local : organized;
if (!fs.existsSync(script)) throw new Error("Cannot find the admin vendor asset builder");
require(script);
