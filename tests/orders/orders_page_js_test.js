"use strict";

const assert = require("node:assert/strict");
const page = require("../../assets/js/panel/perfect/orders-page.js");

assert.equal(
  page.actionSelector("cancel", 42),
  '.cancel-order-btn[data-order-id="42"]'
);
assert.equal(
  page.actionSelector("refill", 42),
  '.refill-order-btn[data-order-id="42"]'
);
assert.doesNotMatch(page.actionSelector("cancel", 42), /refill-order-btn/);
assert.doesNotMatch(page.actionSelector("refill", 42), /cancel-order-btn/);

assert.equal(
  page.buildActionUrl("http://127.0.0.1:8080/", "cancel", 42),
  "http://127.0.0.1:8080/orders/cancel/42"
);
assert.equal(
  page.cleanScrollParameter("http://x/orders?filter=id&scroll=250&search=12"),
  "/orders?filter=id&search=12"
);

console.log("orders_page_js_test: PASS");
