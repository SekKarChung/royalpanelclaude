const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const inspector = read("assets/js/builder/friendly-inspector.js");
const library = read("assets/js/builder/section-library.js");
const css = read("assets/css/admin/builder.css");
const template = read("core/temp/admin/appearance/themes-builder.php");
const i18n = read("assets/js/builder/i18n-en.js");

const assertions = [
  [
    "collectComponentBreadcrumbs defined",
    inspector.includes("function collectComponentBreadcrumbs(component)")
  ],
  [
    "breadcrumb hierarchy navigation rendered",
    inspector.includes('class="fi-breadcrumbs"') &&
      inspector.includes('data-fi-action="select-crumb"')
  ],
  [
    "breadcrumb click handler selects parent component",
    inspector.includes('control.getAttribute("data-fi-action") === "select-crumb"')
  ],
  [
    "replace section toggle in template",
    template.includes('id="bldToggleReplaceMode"') &&
      template.includes("Replace selected section")
  ],
  [
    "replace mode handler in editor app",
    editor.includes("replaceSelectedSectionWithBlock") &&
      editor.includes("_isReplaceModeActive")
  ],
  [
    "property explainer subtitles present",
    inspector.includes("inside breathing room") &&
      inspector.includes("outside spacing") &&
      inspector.includes("text thickness")
  ],
  [
    "expanded everyday synonyms in library",
    library.includes('logo: ["image", "brand"') &&
      library.includes('cart: ["order"') &&
      library.includes('login: ["auth"')
  ],
  [
    "expanded search synonyms in i18n",
    i18n.includes('logo: "brand logo') &&
      i18n.includes('cart: "order orders')
  ],
  [
    "round C styles added to builder.css",
    css.includes(".fi-breadcrumbs") &&
      css.includes(".bld-replace-toggle") &&
      css.includes(".fi-sub__hint")
  ]
];

const failures = assertions.filter(function (a) {
  return !a[1];
});
assertions.forEach(function (a) {
  console.log((a[1] ? "PASS " : "FAIL ") + a[0]);
});
if (failures.length) {
  console.error(failures.length + " Round C assertion(s) failed.");
  process.exit(1);
}
console.log("Round C UX contract: all " + assertions.length + " checks passed.");
