// Build the canonical bundle and its public deployment copies together.
// The template prefers minified files and falls back to plain sources, so
// both formats must contain the same changes for either document root.
const fs = require("node:fs");
const path = require("node:path");
const { minify } = require("terser");
const ROOT = __dirname;

const FILES = [
  "assets/js/builder/base-node-utils.js",
  "assets/js/builder/i18n-en.js",
  "assets/js/builder/telemetry.js",
  "assets/js/builder/task-coach.js",
  "assets/js/builder/section-library.js",
  "assets/js/builder/section-design-core.js",
  "assets/js/builder/section-design-pack-a.js",
  "assets/js/builder/section-design-pack-b.js",
  "assets/js/builder/section-design-basics.js",
  "assets/js/builder/smm-blocks.js",
  "assets/js/builder/friendly-inspector.js",
  "assets/js/builder/editor-interactions.js",
  "assets/js/builder/page-state.js",
  "assets/js/builder/bootstrap-guard.js",
  "assets/js/builder/beginner-workspace.js",
  "assets/js/builder/easy-studio.js",
  "assets/js/builder/comfort-kit.js",
  "assets/js/builder/editor-app.js",
];
const COPY_ASSETS = ["assets/css/admin/builder.css", "assets/images/builder/image-placeholder.svg"];

(async () => {
  let totalBefore = 0;
  let totalAfter = 0;
  const artifacts = [];
  for (const file of FILES) {
    const source = fs.readFileSync(path.join(ROOT, file));
    totalBefore += source.length;
    const code = source.toString("utf8");
    const result = await minify(code, {
      compress: { passes: 2 },
      mangle: true,
      format: { comments: false },
    });
    if (!result || typeof result.code !== "string") {
      throw new Error("Failed to minify " + file);
    }
    const out = file.replace(/\.js$/, ".min.js");
    const minified = Buffer.from(result.code + "\n");
    artifacts.push(
      [out, minified],
      ["public/" + file, source],
      ["public/" + out, minified],
    );
    totalAfter += Buffer.byteLength(result.code);
    console.log(
      "minified " +
        file +
        " -> " +
        out +
        " (" +
        Math.round(Buffer.byteLength(code) / 1024) +
        " KB -> " +
        Math.round(Buffer.byteLength(result.code) / 1024) +
        " KB)",
    );
  }
  for (const file of COPY_ASSETS) {
    artifacts.push(["public/" + file, fs.readFileSync(path.join(ROOT, file))]);
  }
  // Resolve and minify every input before writing output, so a syntax error
  // or missing stylesheet cannot leave a partially refreshed bundle.
  if (process.argv.includes('--check')) {
    const stale = artifacts.filter(([file, content]) => {
      const destination = path.join(ROOT, file);
      return !fs.existsSync(destination) || !fs.readFileSync(destination).equals(content);
    }).map(([file]) => file);
    if (stale.length) throw new Error('Stale deployment assets: ' + stale.join(', '));
    console.log('Builder deployment assets are current');
    return;
  }
  for (const [file, content] of artifacts) {
    const destination = path.join(ROOT, file);
    fs.mkdirSync(path.dirname(destination), { recursive: true });
    fs.writeFileSync(destination, content);
  }
  console.log(
    "build:builder total " +
      Math.round(totalBefore / 1024) +
      " KB -> " +
      Math.round(totalAfter / 1024) +
      " KB",
  );
  console.log(
    "build:builder synchronized " +
      (FILES.length + COPY_ASSETS.length) +
      " source/style/image copies and " + FILES.length + " minified copies into public/assets",
  );
})().catch((error) => {
  console.error("build:builder failed: " + (error && error.stack));
  process.exit(1);
});
