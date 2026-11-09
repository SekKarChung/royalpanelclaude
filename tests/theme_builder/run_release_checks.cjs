const { spawnSync } = require("node:child_process");
for (const name of ["THEME_BUILDER_TEST_DSN", "THEME_BUILDER_BASE_URL"]) {
  if (!process.env[name]) {
    console.error(`Required fixture setting missing: ${name}`);
    process.exit(1);
  }
}
if (process.env.THEME_BUILDER_MUTATION_TESTS !== "1") {
  console.error("Release checks require the dedicated mutation fixture.");
  process.exit(1);
}
const env = { ...process.env, THEME_BUILDER_RELEASE_REQUIRED: "1" };
const fixture = spawnSync(
  "php",
  ["tests/theme_builder/fixture_database.php", "--verify"],
  { env, stdio: "inherit" },
);
if (fixture.error || fixture.status !== 0) process.exit(1);
for (const script of [
  "build:builder",
  "test:builder:js",
  "test:builder:php",
  "test:builder:db",
  "test:builder:e2e",
]) {
  const result = spawnSync("npm", ["run", script], {
    env,
    stdio: "inherit",
    shell: process.platform === "win32",
  });
  if (result.error || result.status !== 0) process.exit(1);
}
