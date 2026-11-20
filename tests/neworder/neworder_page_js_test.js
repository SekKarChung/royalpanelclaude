"use strict";

const assert = require("node:assert/strict");
const NewOrderPage = require("../../assets/js/panel/perfect/neworder-page.js");

assert.equal(NewOrderPage.firstValidQuantity(250, 100), 300);
assert.equal(NewOrderPage.firstValidQuantity(250, 0), 250);

assert.equal(
  NewOrderPage.calculateCharge({ package: 1, price_per_1000: 2.5 }, 400, 1),
  1
);
assert.equal(
  NewOrderPage.calculateCharge({ package: 1, price_per_1000: 2.5 }, 400, 3),
  3
);
assert.equal(
  NewOrderPage.calculateCharge({ package: 2, price_per_1000: 2.5 }, 0, 1),
  2.5
);
assert.equal(
  NewOrderPage.calculateCharge({ package: 11, price_per_1000: 2.5 }, 0, 1),
  null
);

assert.deepEqual(
  NewOrderPage.validateFields(
    {
      package: 1,
      min: 250,
      max: 10000,
      qty_increment: 100,
      api_servicetype: "",
    },
    { link: "https://example.com/post", quantity: "300" }
  ),
  []
);

assert.equal(
  NewOrderPage.validateFields(
    {
      package: 11,
      min: 10,
      max: 100,
      qty_increment: 0,
      api_servicetype: "Subscription reselling",
    },
    { username: "example", old_posts: "5", min: "10", max: "50" }
  ).length,
  0
);

// --- Step 1 additional JS assertions ---

// Comment lines normalization
assert.deepEqual(NewOrderPage.commentLines(" one \r\n\r\n two\n"), [
  "one",
  "two",
]);

// Package 4 comment count validation
assert.equal(
  NewOrderPage.validateFields(
    {
      package: 4,
      min: 2,
      max: 3,
      qty_increment: 0,
      dripfeed: false,
      api_servicetype: "",
    },
    {
      link: "https://example.com/post",
      comments: "one\ntwo\nthree\nfour",
    },
    { termsRequired: false }
  )[0].field,
  "comments"
);

// Drip-feed: max applies per run, so total (400 x 3) may exceed it
assert.deepEqual(
  NewOrderPage.validateFields(
    {
      package: 1,
      min: 100,
      max: 1000,
      qty_increment: 1,
      dripfeed: true,
      api_servicetype: "",
    },
    {
      link: "https://example.com/post",
      quantity: "400",
      "drip-feed": "on",
      runs: "3",
      interval: "60",
    },
    { termsRequired: false }
  ),
  []
);

// Terms required validation
assert.equal(
  NewOrderPage.validateFields(
    {
      package: 1,
      min: 100,
      max: 1000,
      qty_increment: 1,
      dripfeed: false,
      api_servicetype: "",
    },
    {
      link: "https://example.com/post",
      quantity: "100",
      neworder_check: "",
    },
    { termsRequired: true }
  )[0].field,
  "neworder_check"
);

// Local ISO date
assert.match(NewOrderPage.localIsoDate(new Date(2026, 5, 10)), /^2026-06-10$/);

console.log("neworder_page_js_test: PASS");

const bigDripfeedErrors = NewOrderPage.validateFields(
  { package: 1, min: 10, max: 1000, qty_increment: 0, dripfeed: true },
  {
    link: "https://example.com/p",
    quantity: "500",
    "drip-feed": "on",
    runs: "30",
    interval: "30",
  },
  { minimumInterval: 1 }
);
assert.deepEqual(bigDripfeedErrors, [], "drip-feed total may exceed per-run max");

const tooManyRunsErrors = NewOrderPage.validateFields(
  { package: 1, min: 10, max: 1000, qty_increment: 0, dripfeed: true },
  {
    link: "https://example.com/p",
    quantity: "500",
    "drip-feed": "on",
    runs: "1001",
    interval: "30",
  },
  { minimumInterval: 1 }
);
assert.equal(tooManyRunsErrors[0].field, "runs");
