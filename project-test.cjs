const { spawnSync } = require("node:child_process");
const path = require("node:path");
const scripts = require("./test-scripts.json");
const script = process.argv[2];
if (!Object.prototype.hasOwnProperty.call(scripts, script)) throw new Error("Unknown test suite");
const npmCli = process.env.npm_execpath;
if (!npmCli) throw new Error("Run this command through npm");
const forwarded = process.argv.slice(3);
const npmArgs = [npmCli, "run", script, ...(forwarded.length ? ["--", ...forwarded] : [])];
const python = process.env.PYTHON || (() => {
  const uvPy = path.join(process.env.APPDATA || "", "uv", "python", "cpython-3.12-windows-x86_64-none", "python.exe");
  if (process.platform === "win32" && require("node:fs").existsSync(uvPy)) return uvPy;
  return process.platform === "win32" ? "python" : "python3";
})();
const runner = require("node:fs").existsSync(path.resolve(__dirname, "tools/run_project_checks.py"))
  ? path.resolve(__dirname, "tools/run_project_checks.py")
  : path.resolve(__dirname, "../tools/run_project_checks.py");
const args = [runner, "--", process.execPath, ...npmArgs];
const result = spawnSync(python, args, { stdio: "inherit" });
if (result.error) { console.error(result.error.message); process.exit(1); }
process.exit(result.status === null ? 1 : result.status);
