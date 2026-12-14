"""Run builder release checks against a fresh, disposable database and local server."""
import argparse
import json
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[2]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--grep", help="Run matching browser cases for diagnosis; default runs the full release suite")
    parser.add_argument("--browser", choices=("chromium", "firefox", "webkit", "all"), default="chromium",
                        help="Playwright browser engine for the authenticated suite")
    parser.add_argument("--customer-only", action="store_true", help="Exercise signup, checkout validation and a local order on a new database")
    args = parser.parse_args()
    for key in ("DB_HOST", "DB_USER", "DB_PASS"):
        if key not in os.environ:
            raise RuntimeError(f"{key} must be explicitly set for the isolated test server")
    if not args.customer_only and (ROOT / "core/temp/client/FixtureTest").exists():
        raise RuntimeError("Reserved fixture theme exists; refusing to overwrite it")

    suite = "customer" if args.customer_only else "builder"
    output = ROOT / "artifacts" / (suite + "-release-" + secrets.token_hex(4))
    output.mkdir(parents=True)
    database = "royalpanel_backend_test_" + secrets.token_hex(4) + "_builder_test"
    mysql = os.environ.get("MYSQL_CLIENT_BINARY") or (
        "C:/xampp/mysql/bin/mysql.exe" if os.name == "nt" else "mysql"
    )
    with socket.socket() as probe:
        probe.bind(("127.0.0.1", 0))
        port = probe.getsockname()[1]
    address = f"127.0.0.1:{port}"
    base = "http://" + address
    state = output / "builder-state.json"
    manifest = output / "builder-manifest.json"
    env = os.environ.copy()
    env.update(
        APP_ENV="production", APP_DEBUG="false", APP_TIMEZONE="UTC",
        DB_NAME=database, ALLOWED_HOSTS=address,
        CRON_SECRET_KEY=secrets.token_hex(32),
        INSTALL_ADMIN_EMAIL="fixture@example.invalid",
        INSTALL_ADMIN_USERNAME="fixture-admin",
        INSTALL_ADMIN_PASSWORD=secrets.token_urlsafe(24), INSTALL_CURRENCY="MYR",
        THEME_BUILDER_TEST_DSN=(
            f"mysql:host={env['DB_HOST']};dbname={database};charset=utf8mb4"
        ),
        THEME_BUILDER_TEST_DB_USER=env["DB_USER"],
        THEME_BUILDER_TEST_DB_PASS=env["DB_PASS"],
        THEME_BUILDER_MUTATION_TESTS="1", THEME_BUILDER_BASE_URL=base,
        THEME_BUILDER_STORAGE_STATE=str(state),
        THEME_BUILDER_FIXTURE_MANIFEST=str(manifest),
    )
    env["ADMIN_USER"] = env["INSTALL_ADMIN_USERNAME"]
    env["ADMIN_PASS"] = env["INSTALL_ADMIN_PASSWORD"]
    results = []
    npm = ["cmd", "/d", "/c", "npm"] if os.name == "nt" else ["npm"]

    def sql(statement, target=None):
        # This account is explicitly supplied for a disposable test server.
        client_env = env.copy()
        client_env["MYSQL_PWD"] = env["DB_PASS"]
        command = [mysql, "-h", env["DB_HOST"], "-u", env["DB_USER"]]
        if target:
            command.append(target)
        result = subprocess.run(
            command, input=statement, capture_output=True, text=True,
            env=client_env, encoding="utf8", errors="replace",
        )
        if result.returncode:
            raise RuntimeError("Fixture database client failed: " + result.stderr)

    def run(label, command, timeout=180, required=True):
        with (output / (label + ".log")).open("w", encoding="utf8") as log:
            result = subprocess.run(
                command, cwd=ROOT, env=env, stdout=log,
                stderr=subprocess.STDOUT, timeout=timeout,
            )
        results.append({"name": label, "exit": result.returncode})
        (output / "builder-results.json").write_text(json.dumps(results, indent=2))
        print(f"{label}: exit {result.returncode}", flush=True)
        if label in ("customer", "services") or label.startswith("browser"):
            # Keep cookies, request bodies and screenshots out of CI output.
            for line in (output / (label + ".log")).read_text(encoding="utf8", errors="replace").splitlines():
                summary = re.match(r"^\s*(\d+ (?:passed|failed|skipped|did not run))\b", line)
                failed = re.search(r"^\s*\d+\) .*?([\w.-]+\.spec\.js:\d+:\d+)", line)
                if summary or failed:
                    print(f"{label}: {(summary or failed).group(1)}", flush=True)
        if required and result.returncode:
            raise RuntimeError(f"{label} failed; see {output}")
        return result.returncode

    sql(f"CREATE DATABASE `{database}` CHARACTER SET utf8mb4")
    server = None
    server_log = None
    try:
        sql((ROOT / "db/schema.sql").read_text(encoding="utf8"), database)
        run("migrations", ["php", "core/module/admin/migrations/run_migration_cli.php", "--apply"])
        run("install", ["php", "tools/install.php"])
        if args.customer_only:
            env["CUSTOMER_FIXTURE_URL"] = base
            run("seed", ["php", "tests/addfunds/customer_fixture.php", "seed"])
        else:
            run("fixture", ["php", "tests/theme_builder/fixture_database.php", "--seed"])
        server_log = (output / "server.log").open("w", encoding="utf8")
        server = subprocess.Popen(
            ["php", "-S", address, "-t", str(ROOT / "public"),
             str(ROOT / "tests/support/public_router.php")],
            cwd=ROOT, env=env, stdout=server_log, stderr=subprocess.STDOUT,
        )
        for _ in range(100):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                    break
            except OSError:
                if server.poll() is not None:
                    raise RuntimeError("Fixture server exited during startup")
                time.sleep(0.02)
        else:
            raise RuntimeError("Fixture server did not start")
        if args.customer_only:
            run("customer", ["node", str(ROOT / "node_modules/@playwright/test/cli.js"),
                             "test", "-c", "tests/addfunds/playwright.config.js",
                             "--output", str(output / "results")])
            run("verify", ["php", "tests/addfunds/customer_fixture.php", "verify"])
            run("google-signup", ["php", "tests/addfunds/google_fixture.php"])
            run("google-login", ["php", "tests/addfunds/google_fixture.php"])
            env["ROYALPANEL_BASE_URL"] = base
            env.pop("SERVICES_STORAGE_STATE", None)
            run("services", ["node", str(ROOT / "node_modules/@playwright/test/cli.js"),
                             "test", "-c", "tests/services/playwright.config.js", "--workers", "1",
                             "--output", str(output / "services")])
            print("Customer journey passed. Evidence:", output)
            return
        run("login", ["node", "tests/theme_builder/make_storage_state.cjs", base, str(state)], 90)
        auth = json.loads(Path(str(state) + ".auth.json").read_text())
        env.update(
            THEME_BUILDER_RELEASE_REQUIRED="1", THEME_BUILDER_FIXTURE_BASE_URL=base,
            THEME_BUILDER_FIXTURE_COOKIE=auth["cookie"], THEME_BUILDER_FIXTURE_CSRF=auth["csrf"],
        )
        run("database", npm + ["run", "test:builder:db"], 600)
        # The full browser suite includes the authenticated HTTP integration specs.
        # Pass the filter to Playwright directly so Windows shells do not interpret regex metacharacters.
        browser_command = ["node", str(ROOT / "node_modules/@playwright/test/cli.js"),
                           "test", "-c", "tests/theme_builder/playwright.config.js"]
        if args.grep:
            browser_command += ["--grep", args.grep]
        # Each engine gets its own process. Keep the mutation fixture serial.
        engines = ("chromium", "firefox", "webkit") if args.browser == "all" else (args.browser,)
        for engine in engines:
            label = "browser" if engine == "chromium" else "browser-" + engine
            run(label, browser_command + ["--browser", engine], 2400)
    finally:
        if server:
            server.terminate()
            server.wait(timeout=10)
        if server_log:
            server_log.close()
        try:
            if manifest.exists():
                run("cleanup", ["php", "tests/theme_builder/fixture_database.php", "--cleanup"])
        finally:
            try:
                sql(f"DROP DATABASE `{database}`")
            finally:
                state.unlink(missing_ok=True)
                Path(str(state) + ".auth.json").unlink(missing_ok=True)
    print(f"Release evidence: {output}")


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(str(error), file=sys.stderr)
        sys.exit(1)
