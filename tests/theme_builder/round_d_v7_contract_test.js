// Round D / v7 static contract: the section design packs stay wired into the
// builder, the build pipeline and the test pipeline.
const fs = require("node:fs");
const path = require("node:path");

const root = path.join(__dirname, "..", "..");
function read(relative) {
  return fs.readFileSync(path.join(root, relative), "utf8");
}

const template = read("core/temp/admin/appearance/themes-builder.php");
const plugin = read("assets/js/builder/smm-blocks.js");
const build = read("build_builder_assets.cjs");
const packageJson = read("package.json");
const specCandidates = [
  path.join(root, "docs", "specs", "BUILDER_V7_SECTION_LIBRARY_SPEC.md"),
  path.join(root, "..", "docs", "specs", "BUILDER_V7_SECTION_LIBRARY_SPEC.md"),
  path.join(root, "BUILDER_V7_SECTION_LIBRARY_SPEC.md"),
  path.join(root, "..", "BUILDER_V7_SECTION_LIBRARY_SPEC.md"),
];
const specPath = specCandidates.find((p) => fs.existsSync(p)) || path.join(root, "BUILDER_V7_SECTION_LIBRARY_SPEC.md");
const spec = fs.readFileSync(specPath, "utf8");

const assertions = [
  [
    "design core loads before packs and packs before smm-blocks",
    template.indexOf("section-design-core.js") !== -1 &&
      template.indexOf("section-design-core.js") <
        template.indexOf("section-design-pack-a.js") &&
      template.indexOf("section-design-pack-a.js") <
        template.indexOf("section-design-pack-b.js") &&
      template.indexOf("section-design-pack-b.js") <
        template.indexOf("section-design-basics.js") &&
      template.indexOf("section-design-basics.js") <
        template.lastIndexOf("smm-blocks.js"),
  ],
  [
    "smm-blocks installs registered design packs before stamping",
    plugin.includes("ThemeBuilderDesignCore.install(editor)") &&
      plugin.indexOf("ThemeBuilderDesignCore.install(editor)") <
        plugin.lastIndexOf("stampBlockDataIds();"),
  ],
  [
    "build pipeline includes every pack file",
    ["section-design-core.js", "section-design-pack-a.js",
      "section-design-pack-b.js", "section-design-basics.js"].every(
      (file) => build.includes("assets/js/builder/" + file),
    ),
  ],
  [
    "test pipeline includes the v7 suites",
    ["section_design_core_test.js", "section_pack_a_test.js",
      "section_pack_b_test.js", "section_basics_test.js",
      "section_library_integration_test.js"].every(
      (file) => packageJson.includes("tests/theme_builder/" + file),
    ),
  ],
  [
    "spec records the palette-aware and validator constraints",
    spec.includes("position: fixed") &&
      spec.includes("Palette aware only") &&
      spec.includes("33 new") === false,
  ],
  [
    "design packs register through the shared core",
    read("assets/js/builder/section-design-pack-a.js").includes(
      "core.register(",
    ) &&
      read("assets/js/builder/section-design-pack-b.js").includes(
        "core.register(",
      ) &&
      read("assets/js/builder/section-design-basics.js").includes(
        "core.register(",
      ),
  ],
];

const failures = assertions.filter((assertion) => !assertion[1]);
assertions.forEach((assertion) => {
  if (!assertion[1]) console.error("FAIL " + assertion[0]);
});
if (failures.length) {
  console.error(failures.length + " Round D contract assertion(s) failed.");
  process.exit(1);
}
console.log("Round D / v7 contract: all " + assertions.length + " checks passed.");
