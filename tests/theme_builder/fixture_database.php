<?php
declare(strict_types=1);

// Comprehensive audit Step 35: dedicated fixture database lifecycle.
//
// Safety gate (mirrors the plan exactly):
//   dsn = getenv('THEME_BUILDER_TEST_DSN')
//   - dsn empty + release-required mode  -> failure, exit 1
//   - dsn empty locally                  -> explicit SKIP, exit 0
//   - THEME_BUILDER_MUTATION_TESTS != 1  -> refuse mutation fixtures
//   - database name must end in _builder_test, else refuse (nonzero exit)
//   - the app bootstrap must report the same database name
//
// Modes (run from the repository root):
//   php tests/theme_builder/fixture_database.php --verify    read-only checks
//   php tests/theme_builder/fixture_database.php --seed      create fixture rows
//   php tests/theme_builder/fixture_database.php --cleanup   delete owned rows
//   php tests/theme_builder/fixture_database.php --app-db    print app DB name
//   php tests/theme_builder/fixture_database.php --manifest  print manifest JSON
//
// Seeding only writes rows tagged to the reserved fixture theme
// ("FixtureTest") and custom pages (alpha/beta). Cleanup removes fixture
// namespace rows plus manifest-owned pages, orders, themes, and assets. The
// database suffix/app-name gates keep this isolated from shared/live data.

$root = dirname(__DIR__, 2);
$manifestPath = getenv('THEME_BUILDER_FIXTURE_MANIFEST') ?: __DIR__ . '/.fixture_manifest.json';
$mode = $argv[1] ?? "--verify";

// The real canonical checksum function keeps fixture checksums in the same
// hash domain the server uses (pages-status re-hashes canonically).
require_once $root . "/core/lib/theme_builder_validator.php";

$releaseRequired = getenv("THEME_BUILDER_RELEASE_REQUIRED") === "1";
$mutationFlag = getenv("THEME_BUILDER_MUTATION_TESTS") === "1";
$dsn = (string) (getenv("THEME_BUILDER_TEST_DSN") ?: "");

function fail(string $message): never
{
    fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
    exit(1);
}

function appDatabaseName(string $root): string
{
    // The fixture app's own bootstrap reports which database it will use.
    $config = require $root . "/int/config.php";
    return (string) ($config["db"]["name"] ?? "");
}

if ($mode === "--app-db") {
    echo appDatabaseName($root) . PHP_EOL;
    exit(0);
}

if ($mode === "--manifest") {
    if (!is_file($manifestPath)) {
        echo "{}" . PHP_EOL;
        exit(0);
    }
    echo (string) file_get_contents($manifestPath);
    exit(0);
}

/* -- Gate 1: fixture DSN -------------------------------------------------- */
if ($dsn === "") {
    if ($releaseRequired) {
        fail("THEME_BUILDER_TEST_DSN is required in release mode.");
    }
    echo "SKIP fixture_database (" . $mode . "): set THEME_BUILDER_TEST_DSN to the dedicated fixture database." . PHP_EOL;
    exit(0);
}

/* -- Gate 2: mutation flag ------------------------------------------------ */
if (($mode === "--seed" || $mode === "--cleanup") && !$mutationFlag) {
    if ($releaseRequired) {
        fail("THEME_BUILDER_MUTATION_TESTS=1 is required for fixture mutations in release mode.");
    }
    echo "SKIP fixture_database (" . $mode . "): set THEME_BUILDER_MUTATION_TESTS=1 to allow fixture mutations." . PHP_EOL;
    exit(0);
}

/* -- Gate 3: dedicated database name -------------------------------------- */
try {
    $conn = new PDO(
        $dsn,
        (string) (getenv("THEME_BUILDER_TEST_DB_USER") ?: ""),
        (string) (getenv("THEME_BUILDER_TEST_DB_PASS") ?: ""),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    );
} catch (Throwable $error) {
    fail("cannot connect to THEME_BUILDER_TEST_DSN: " . $error->getMessage());
}

$databaseName = (string) $conn->query("SELECT DATABASE()")->fetchColumn();
if (!str_ends_with($databaseName, "_builder_test")) {
    fail("refusing to touch database '" . $databaseName . "': name must end in _builder_test.");
}

/* -- Gate 4: the fixture app must report the same database name ----------- */
$appName = appDatabaseName($root);
if ($appName !== "" && $appName !== $databaseName) {
    fail(
        "fixture mismatch: test DSN points at '" . $databaseName .
        "' but the app bootstrap reports '" . $appName . "'.",
    );
}

echo "fixture_database: database=" . $databaseName . " app=" . ($appName ?: "(unknown)") . " mode=" . $mode . PHP_EOL;

/* -- Verify mode: read-only, exit without reseeding/deleting -------------- */
if ($mode === "--verify") {
    // The dedicated fixture theme layout table must exist (migration applied).
    try {
        $conn->query("SELECT 1 FROM theme_layouts LIMIT 1");
        $conn->query("SELECT 1 FROM theme_layout_versions LIMIT 1");
        $conn->query("SELECT 1 FROM theme_builder_theme_settings LIMIT 1");
        $conn->query("SELECT 1 FROM theme_builder_preview_snapshots LIMIT 1");
    } catch (Throwable $error) {
        fail("fixture schema missing: " . $error->getMessage());
    }
    echo "fixture_database --verify: ok (no rows were changed)." . PHP_EOL;
    exit(0);
}

$theme = "FixtureTest";
$manifest = [
    "database" => $databaseName,
    "theme" => $theme,
    "theme_layouts" => [],
    "theme_layout_versions" => [],
    "theme_settings" => [],
    "pages" => [],
    "themes" => [],
    "orders" => [],
    "asset_dir" => null,
    "created_at" => date("c"),
];

function writeManifest(string $path, array $manifest): void
{
    file_put_contents($path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function readManifest(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function fixtureCopyDir(string $source, string $target, bool $staticOnly = false): void
{
    if (!is_dir($target) && !mkdir($target, 0777, true)) {
        throw new RuntimeException("cannot create " . $target);
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($entries as $entry) {
        $relative = substr($entry->getPathname(), strlen($source) + 1);
        $destination = $target . "/" . $relative;
        if ($entry->isDir()) {
            if (!is_dir($destination)) {
                mkdir($destination, 0777, true);
            }
        } else {
            $extension = strtolower(pathinfo($destination, PATHINFO_EXTENSION));
            if (!$staticOnly || in_array($extension, ['css','js','woff','woff2','ttf','eot','svg','png','jpg','jpeg','gif','ico','webp','map'], true)) {
                copy($entry->getPathname(), $destination);
            }
        }
    }
}

function fixtureRemoveDir(string $target): void
{
    if (!is_dir($target)) {
        return;
    }
    $resolved = realpath($target);
    $allowed = [realpath(dirname(__DIR__, 2) . '/core/temp/client') . DIRECTORY_SEPARATOR . 'FixtureTest', realpath(dirname(__DIR__, 2) . '/public/assets') . DIRECTORY_SEPARATOR . 'FixtureTest'];
    $workspace = realpath(dirname(__DIR__, 2));
    $insideWorkspace = $resolved !== false && $workspace !== false &&
        str_starts_with(strtolower(str_replace('\\', '/', $resolved)) . '/', strtolower(str_replace('\\', '/', $workspace)) . '/');
    if (!$insideWorkspace || !in_array($resolved, $allowed, true) || basename($resolved) !== 'FixtureTest') {
        throw new RuntimeException('Refusing fixture cleanup outside the reserved theme directory.');
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    // On Windows, a recently served file can stay locked briefly. Never
    // continue with a partly removed fixture when the lock persists.
    $remove = static function (string $path, bool $directory): void {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            if ($directory ? @rmdir($path) : @unlink($path)) return;
            clearstatcache(true, $path);
            if (!file_exists($path)) return;
            usleep(50000);
        }
        throw new RuntimeException("Unable to remove fixture path: " . $path);
    };
    foreach ($entries as $entry) {
        $remove($entry->getPathname(), $entry->isDir() && !$entry->isLink());
    }
    $remove($target, true);
}

function fixtureLayout(string $marker, string $page, string $sectionKey = "page-main"): string
{
    return json_encode([
        "bld-schema-version" => 7,
        "bld-mode" => "section-slots-with-node-overrides-v2",
        "bld-theme" => "FixtureTest",
        "bld-page" => $page,
        "sections" => [
            $sectionKey => [
                "before" => [],
                "after" => [
                    [
                        "tagName" => "p",
                        "attributes" => [
                            "data-bld-origin" => "custom",
                            "data-bld-instance" =>
                                "bld-fixture-" . $page . "-0",
                        ],
                        "content" => $marker,
                    ],
                ],
            ],
        ],
        "base-overrides" => [],
        "gjs-styles" => [],
    ], JSON_UNESCAPED_SLASHES);
}

/* -- Cleanup mode --------------------------------------------------------- */
if ($mode === "--cleanup") {
    $manifest = readManifest($manifestPath);
    if ($manifest && ($manifest["database"] ?? "") !== $databaseName) {
        fail("manifest belongs to another database; refusing cleanup.");
    }

    foreach (["theme_builder_theme_setting_versions", "theme_layout_versions", "theme_layouts", "theme_builder_theme_settings", "theme_builder_preview_snapshots"] as $table) {
        $stmt = $conn->prepare("DELETE FROM {$table} WHERE theme_name = :theme");
        $stmt->execute(["theme" => "FixtureTest"]);
    }
    foreach (["theme_layouts", "theme_layout_versions", "theme_settings"] as $table) {
        foreach (($manifest[$table] ?? []) as $id) {
            $stmt = $conn->prepare("DELETE FROM " . ($table === "theme_settings" ? "theme_builder_theme_settings" : $table) . " WHERE id = :id");
            $stmt->execute(["id" => (int) $id]);
        }
    }
    foreach (($manifest["pages"] ?? []) as $id) {
        $stmt = $conn->prepare("DELETE FROM pages WHERE page_id = :id");
        $stmt->execute(["id" => (int) $id]);
    }
    foreach (($manifest["orders"] ?? []) as $id) {
        try {
            $stmt = $conn->prepare("DELETE FROM orders WHERE id = :id");
            $stmt->execute(["id" => (int) $id]);
        } catch (Throwable $error) {
            // Recorded mock rows only; absence is fine.
        }
    }
    foreach (($manifest["themes"] ?? []) as $id) {
        $stmt = $conn->prepare("DELETE FROM themes WHERE id = :id");
        $stmt->execute(["id" => (int) $id]);
    }
    if (!empty($manifest["asset_dir"])) {
        fixtureRemoveDir($root . "/" . $manifest["asset_dir"]);
    }
    if (!empty($manifest['public_asset_dir'])) fixtureRemoveDir($root . '/' . $manifest['public_asset_dir']);
    if (is_file($manifestPath)) {
        @unlink($manifestPath);
    }
    echo "fixture_database --cleanup: reserved theme rows and manifest-owned data removed." . PHP_EOL;
    exit(0);
}

/* -- Corrupt-draft incident mode ------------------------------------------ */
if ($mode === "--corrupt-draft") {
    if (!$mutationFlag) {
        fail("--corrupt-draft is a mutation fixture; set THEME_BUILDER_MUTATION_TESTS=1.");
    }
    $page = (string) ($argv[2] ?? "");
    if ($page === "") {
        fail("usage: --corrupt-draft <page>");
    }
    $manifest = readManifest($manifestPath);
    if (!$manifest || ($manifest["database"] ?? "") !== $databaseName) {
        fail("run --seed first; the manifest must belong to " . $databaseName . ".");
    }
    $brokenJson = '{"broken';
    $checksum = hash("sha256", "fixture-broken-draft");
    $existing = $conn->prepare(
        "SELECT id FROM theme_layouts
         WHERE theme_name = :theme AND page_slug = :page AND status = 'draft' LIMIT 1",
    );
    $existing->execute(["theme" => $theme, "page" => $page]);
    $existingId = $existing->fetchColumn();
    if ($existingId) {
        $update = $conn->prepare(
            "UPDATE theme_layouts SET layout_json = :json, checksum = :checksum, updated_at = NOW()
             WHERE id = :id",
        );
        $update->execute(["json" => $brokenJson, "checksum" => $checksum, "id" => (int) $existingId]);
    } else {
        $insert = $conn->prepare(
            "INSERT INTO theme_layouts
                (theme_name, page_slug, layout_json, layout_html, layout_css, checksum, validation_json, status, updated_at)
             VALUES (:theme, :page, :json, NULL, '', :checksum, NULL, 'draft', NOW())",
        );
        $insert->execute([
            "theme" => $theme,
            "page" => $page,
            "json" => $brokenJson,
            "checksum" => $checksum,
        ]);
        $manifest["theme_layouts"][] = (int) $conn->lastInsertId();
        writeManifest($manifestPath, $manifest);
    }
    echo "corrupt draft page=" . $page . " checksum=" . $checksum . PHP_EOL;
    exit(0);
}

/* -- Seed mode ------------------------------------------------------------ */
if ($mode !== "--seed") {
    fail("unknown mode: " . $mode);
}

// Seeding is deterministic: clear our previous owned rows first.
if (is_file($manifestPath)) {
    $previous = readManifest($manifestPath);
    if (($previous["database"] ?? "") === $databaseName) {
        foreach (["theme_layouts", "theme_layout_versions", "theme_settings"] as $table) {
            foreach (($previous[$table] ?? []) as $id) {
                $stmt = $conn->prepare("DELETE FROM " . ($table === "theme_settings" ? "theme_builder_theme_settings" : $table) . " WHERE id = :id");
                $stmt->execute(["id" => (int) $id]);
            }
        }
        foreach (($previous["pages"] ?? []) as $id) {
            $stmt = $conn->prepare("DELETE FROM pages WHERE page_id = :id");
            $stmt->execute(["id" => (int) $id]);
        }
        foreach (($previous["themes"] ?? []) as $id) {
            $stmt = $conn->prepare("DELETE FROM themes WHERE id = :id");
            $stmt->execute(["id" => (int) $id]);
        }
        if (!empty($previous["asset_dir"])) {
            fixtureRemoveDir($root . "/" . $previous["asset_dir"]);
        }
    }
}

// Earlier browser/API tests can create new history and snapshot rows that
// were not part of the seed manifest. FixtureTest is a reserved namespace in
// this dedicated database, so clear it fully before rebuilding baseline data.
foreach (["theme_builder_theme_setting_versions", "theme_layout_versions", "theme_layouts", "theme_builder_theme_settings", "theme_builder_preview_snapshots"] as $table) {
    $stmt = $conn->prepare("DELETE FROM {$table} WHERE theme_name = :theme");
    $stmt->execute(["theme" => "FixtureTest"]);
}

$conn->beginTransaction();
try {
    $insertLayout = $conn->prepare(
        "INSERT INTO theme_layouts
            (theme_name, page_slug, schema_version, layout_mode, layout_json,
             layout_html, layout_css, checksum, validation_json, status,
             version, published_at, updated_at)
         VALUES
            (:theme, :page, :schema, :mode, :json, NULL, '', :checksum, NULL,
             :status, :version, :published_at, NOW())",
    );

    // Published rows carry the live marker; draft rows the draft marker.
    // blogpost gets an identical draft/published pair so the state endpoints
    // can prove "no unpublished changes" with real rows.
    $layoutSeeds = [
        ["dashboard", "draft", "FIXTURE_DRAFT_MARKER_DASHBOARD", null],
        ["dashboard", "published", "FIXTURE_LIVE_MARKER_DASHBOARD", "2026-01-01 00:00:00"],
        ["services", "draft", "FIXTURE_DRAFT_MARKER", null],
        ["services", "published", "FIXTURE_LIVE_MARKER", "2026-01-01 00:00:00"],
        ["faq", "draft", "FIXTURE_DRAFT_MARKER_FAQ", null],
        ["blogpost", "draft", "FIXTURE_IDENTICAL_MARKER", null],
        ["blogpost", "published", "FIXTURE_IDENTICAL_MARKER", "2026-01-01 00:00:00"],
        ["alpha", "draft", "FIXTURE_DRAFT_MARKER_ALPHA", null],
        ["beta", "published", "FIXTURE_LIVE_MARKER_BETA", "2026-01-01 00:00:00"],
    ];
    foreach ($layoutSeeds as [$page, $status, $marker, $publishedAt]) {
        $sectionKey = $page === "dashboard" ? "account-dashboard" : "page-main";
        $json = fixtureLayout($marker, $page, $sectionKey);
        $insertLayout->execute([
            "theme" => $theme,
            "page" => $page,
            "schema" => 7,
            "mode" => "section-slots-with-node-overrides-v2",
            "json" => $json,
            "checksum" => themeBuilderLayoutChecksum(json_decode($json, true)),
            "status" => $status,
            "version" => $status === "published" ? 1 : null,
            "published_at" => $publishedAt,
        ]);
        $manifest["theme_layouts"][] = (int) $conn->lastInsertId();
    }

    $insertVersion = $conn->prepare(
        "INSERT INTO theme_layout_versions
            (theme_name, page_slug, version, schema_version, layout_mode,
             layout_json, layout_html, layout_css, checksum, published_by, published_at)
         VALUES
            (:theme, 'services', 1, 7, 'section-slots-with-node-overrides-v2',
             :json, NULL, '', :checksum, NULL, '2026-01-01 00:00:00')",
    );
    $servicesJson = fixtureLayout("FIXTURE_LIVE_MARKER", "services");
    $insertVersion->execute([
        "theme" => $theme,
        "json" => $servicesJson,
        "checksum" => themeBuilderLayoutChecksum(json_decode($servicesJson, true)),
    ]);
    $manifest["theme_layout_versions"][] = (int) $conn->lastInsertId();

    $insertSettings = $conn->prepare(
        "INSERT INTO theme_builder_theme_settings
            (theme_name, color_vars_json, checksum, status, updated_at)
         VALUES (:theme, :vars, :checksum, :status, NOW())",
    );
    $colorVars = json_encode(["--smm-primary" => "#06b6d4"], JSON_UNESCAPED_SLASHES);
    $insertSettings->execute([
        "theme" => $theme,
        "vars" => $colorVars,
        "checksum" => hash("sha256", $colorVars),
        "status" => "draft",
    ]);
    $manifest["theme_settings"][] = (int) $conn->lastInsertId();

    // Dedicated fixture theme row: previews resolve against the fixture
    // theme folder copy so the reference theme data stays untouched.
    $extrasStmt = $conn->prepare(
        "SELECT theme_extras FROM themes WHERE theme_dirname = 'Perfect' LIMIT 1",
    );
    $extrasStmt->execute();
    $extras = (string) ($extrasStmt->fetchColumn() ?: "{}");
    $themeStmt = $conn->prepare(
        "SELECT id FROM themes WHERE theme_dirname = :dirname LIMIT 1",
    );
    $themeStmt->execute(["dirname" => $theme]);
    if (!$themeStmt->fetchColumn()) {
        $insertTheme = $conn->prepare(
            "INSERT INTO themes (theme_name, theme_dirname, theme_extras)
             VALUES (:name, :dirname, :extras)",
        );
        $insertTheme->execute([
            "name" => $theme,
            "dirname" => $theme,
            "extras" => $extras,
        ]);
        $manifest["themes"][] = (int) $conn->lastInsertId();
    }

    // Custom pages alpha/beta with distinct titles/content.
    try {
        $existing = $conn->prepare("SELECT page_id FROM pages WHERE page_get = :slug LIMIT 1");
        foreach ([
            ["alpha", "Fixture Alpha", "Fixture alpha page content marker"],
            ["beta", "Fixture Beta", "Fixture beta page content marker"],
        ] as [$slug, $name, $content]) {
            $existing->execute(["slug" => $slug]);
            if ($existing->fetchColumn()) {
                continue; // Owned by another setup; never overwrite.
            }
            $insertPage = $conn->prepare(
                "INSERT INTO pages (page_get, page_name, page_content)
                 VALUES (:slug, :name, :content)",
            );
            $insertPage->execute(["slug" => $slug, "name" => $name, "content" => $content]);
            $manifest["pages"][] = (int) $conn->lastInsertId();
        }
    } catch (Throwable $error) {
        // The pages table shape varies between installations; alpha/beta are
        // best-effort and recorded only when actually created.
    }

    // Mock SMM rows: only if the orders table accepts the minimal shape.
    try {
        $insertOrder = $conn->prepare(
            "INSERT INTO orders
                (client_id, service_id, order_error, order_detail, order_profit,
                 order_quantity, order_extras, order_url, order_create, last_check)
             VALUES
                (1, 1, '', 'Fixture order row', 0, 100, '', 'https://example.test/fixture', NOW(), NOW())",
        );
        $insertOrder->execute();
        $manifest["orders"][] = (int) $conn->lastInsertId();
    } catch (Throwable $error) {
        // Shape differs; block-data fixtures are optional for these suites.
    }

    $conn->commit();
} catch (Throwable $error) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    fail("seeding failed: " . $error->getMessage());
}

// Byte copy of the reference theme's template folder for the fixture theme
// (recorded as the fixture-owned asset directory; cleanup removes it).
$sourceThemeDir = $root . "/core/temp/client/Perfect";
$assetDir = "core/temp/client/" . $theme;
if (is_dir($sourceThemeDir)) {
    fixtureRemoveDir($root . "/" . $assetDir);
    fixtureCopyDir($sourceThemeDir, $root . "/" . $assetDir);
    $manifest["asset_dir"] = $assetDir;
    $publicAssetDir = 'public/assets/' . $theme;
    fixtureRemoveDir($root . '/' . $publicAssetDir);
    fixtureCopyDir($sourceThemeDir, $root . '/' . $publicAssetDir, true);
    $manifest['public_asset_dir'] = $publicAssetDir;
}

writeManifest($manifestPath, $manifest);
echo "fixture_database --seed: " . count($manifest["theme_layouts"]) . " layouts, " .
    count($manifest["theme_layout_versions"]) . " history rows, " .
    count($manifest["theme_settings"]) . " settings rows, " .
    count($manifest["pages"]) . " custom pages, " .
    count($manifest["orders"]) . " mock orders recorded." . PHP_EOL;
