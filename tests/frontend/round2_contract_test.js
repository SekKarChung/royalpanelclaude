const fs = require("fs");
const path = require("path");
const assert = require("assert");

const root = path.resolve(__dirname, "..", "..");
const read = (p) => fs.readFileSync(path.join(root, p), "utf8");
let passed = 0;
function check(name, fn) {
  try { fn(); passed++; console.log("PASS: " + name); }
  catch (e) { console.error("FAIL: " + name + " -> " + e.message); process.exitCode = 1; }
}

const mirrored = [
  "js/functioning.js",
  "js/panel/perfect/orders-page.js",
  "js/panel/perfect/neworder-page.js",
  "js/panel/perfect/services-page.js",
  "js/panel/perfect/tickets-page.js",
];
mirrored.forEach((rel) =>
  check("assets/" + rel + " is byte-identical to public/assets/" + rel, () => {
    assert.strictEqual(read("assets/" + rel), read("public/assets/" + rel));
  })
);

check("orders-page re-enables button when confirm is declined", () => {
  assert.ok(/if \(!confirmed\) \{\s*button\.disabled = false;\s*return;\s*\}/.test(read("assets/js/panel/perfect/orders-page.js")));
});
check("neworder-page honours minimum drip-feed interval", () => {
  const s = read("assets/js/panel/perfect/neworder-page.js");
  assert.ok(s.includes("minimumDripfeedInterval"));
  assert.ok(s.includes("config.minimumInterval"));
  assert.ok(s.includes("minimumInterval: state.minimumInterval"));
});
check("neworder-page quantity input has no native step conflict", () => {
  assert.ok(!s_has("step: service.qty_increment > 0 ? service.qty_increment : 1,"));
  function s_has(t) { return read("assets/js/panel/perfect/neworder-page.js").includes(t); }
});
check("neworder-page favorites loader aborts pending service request", () => {
  const s = read("assets/js/panel/perfect/neworder-page.js");
  const i = s.indexOf("function loadFavoriteServices()");
  assert.ok(i > 0);
  assert.ok(s.slice(i, i + 400).includes("state.serviceController?.abort();"));
});
check("services-page guards stale details responses", () => {
  assert.ok(read("assets/js/panel/perfect/services-page.js").includes("detailRun !== detailSequence"));
});
check("tickets-page guards the '0' order subject and resets on bfcache", () => {
  const s = read("assets/js/panel/perfect/tickets-page.js");
  assert.ok(s.includes('orderSubjectId !== "0" && subject.value === orderSubjectId'));
  assert.ok(s.includes("pageshow"));
});
check("footer.twig guards NewYearEvent and has fresh cache-bust values", () => {
  const s = read("core/temp/client/Perfect/footer.twig");
  assert.ok(s.includes("typeof window.NewYearEvent !== 'function'"));
  assert.ok(!s.includes("neworder-page.js?v=20260630-2"));
  assert.ok(!s.includes("functioning.js?v=20260713-1"));
});
check("ajax_data.php does not leak exception text and throttles client errors", () => {
  const s = read("core/module/client/ajax_data.php");
  assert.ok(!s.includes('"message" => $e->getMessage()'));
  assert.ok(s.includes("client_error_count"));
});
check("fixed templates contain no mojibake", () => {
  ["404.twig", "signup.twig", "affiliates.twig"].forEach((f) => {
    assert.ok(!/Ã|â€/.test(read("core/temp/client/Perfect/" + f)), f);
  });
});

console.log("round2_contract_test: " + passed + " passed");
