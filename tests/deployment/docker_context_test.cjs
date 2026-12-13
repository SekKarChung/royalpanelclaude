const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const root = path.resolve(__dirname, "../..");
const dockerfilePath = fs.existsSync(path.join(root, "Dockerfile"))
  ? path.join(root, "Dockerfile")
  : path.join(root, "RoyalPanel_1462026", "Dockerfile");
const dockerfile = fs.readFileSync(dockerfilePath, "utf8");

const ignorePath = fs.existsSync(path.join(root, "Dockerfile.dockerignore"))
  ? path.join(root, "Dockerfile.dockerignore")
  : path.join(root, "RoyalPanel_1462026", "Dockerfile.dockerignore");
const ignore = new Set(fs.readFileSync(ignorePath, "utf8").split(/\r?\n/).map(line => line.trim()));
const directoryAllowances = [...ignore].filter(line => line.startsWith("!") && line.endsWith("/**")).map(line => line.slice(1, -3));
let sources = 0;
let appTools = 0;
for (const line of dockerfile.split(/\r?\n/)) {
  const match = line.match(/^COPY\s+(?!.*--from=)(.+)$/i);
  if (!match) continue;
  const words = match[1].trim().split(/\s+/);
  for (const source of words.slice(0, -1)) {
    assert.ok(fs.existsSync(path.join(root, source)), `Docker source missing: ${source}`);
    const normalized = source.replace(/\/$/, "");
    assert.ok(ignore.has(`!${source}`) || ignore.has(`!${normalized}`) || directoryAllowances.some(dir => normalized === dir || normalized.startsWith(dir + "/")), `Docker context does not allow ${source}`);
    sources++;
  }
  const toolMatch = line.match(/^COPY\s+(tools\/.*)\s+tools\/$/i);
  if (toolMatch) {
    appTools = toolMatch[1].trim().split(/\s+/).length;
  }
}
assert.ok(sources > 10, "Expected all Dockerfile context sources to be checked");
console.log(`Docker build context includes ${sources} explicitly copied sources`);
console.log(`Docker build context includes ${appTools} explicitly copied tools`);

// Both the source and public copies must be present in a clean checkout.
const appRoot = path.dirname(dockerfilePath);
for (const file of ['grapesjs/grapes.min.css', 'grapesjs/grapes.min.js', 'qrcode-generator/qrcode.js']) {
  const source = fs.readFileSync(path.join(appRoot, 'assets/vendor', file));
  const published = fs.readFileSync(path.join(appRoot, 'public/assets/vendor', file));
  assert.ok(source.length && source.equals(published), 'Missing or outdated builder asset: ' + file);
}
console.log('Builder editor and QR assets are present and synchronized');

const composerPath = fs.existsSync(path.join(root, "composer.json"))
  ? path.join(root, "composer.json")
  : path.join(root, "RoyalPanel_1462026", "composer.json");
const manifest = JSON.parse(fs.readFileSync(composerPath, "utf8"));
assert.ok(manifest.require["ext-bcmath"], "Composer must require BCMath for transfers");
assert.match(dockerfile, /docker-php-ext-install[^\n]*\bbcmath\b/, "Container must install BCMath");
console.log("Transfer BCMath runtime dependency is declared and installed");
