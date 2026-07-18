<?php
declare(strict_types=1);

// Publish version integration test — requires test DB via environment variables.
// Skips with exit code 0 if test DB is not configured.

$testDsn  = getenv("THEME_BUILDER_TEST_DSN");
$testUser = getenv("THEME_BUILDER_TEST_DB_USER") ?: "root";
$testPass = getenv("THEME_BUILDER_TEST_DB_PASS") ?: "";

require_once __DIR__ . "/../../core/lib/theme_builder_validator.php";

if (!$testDsn) {
    echo "publish_version_test: SKIP (set THEME_BUILDER_TEST_DSN)\n";
    exit(0);
}

$passCount = 0;
$failCount = 0;

function assertTrue(bool $cond, string $label): void {
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
    } else {
        $failCount++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

try {
    $conn = new PDO($testDsn, $testUser, $testPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // Clean up from previous runs
    $conn->exec("DELETE FROM theme_layouts WHERE theme_name = 'BuilderTestTheme'");
    $conn->exec("DELETE FROM theme_layout_versions WHERE theme_name = 'BuilderTestTheme'");

    // ── 1. Insert history version 3 and published version 1 ──
    // Published row
    $stmt = $conn->prepare(
        "INSERT INTO theme_layouts (theme_name, page_slug, schema_version, layout_mode, layout_json, layout_css, status, version, created_at, updated_at)
         VALUES (:theme, :page, 5, 'section-slots-with-base-overrides', '{}', '', 'published', 1, NOW(), NOW())"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);

    // History rows: version 1 and version 3
    $stmt = $conn->prepare(
        "INSERT INTO theme_layout_versions (theme_name, page_slug, version, checksum, schema_version, layout_mode, layout_json, layout_css, published_by, published_at)
         VALUES (:theme, :page, :ver, :chk, 5, 'section-slots-with-base-overrides', '{}', '', 1, NOW())"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard", "ver" => 1, "chk" => hash("sha256", "v1")]);
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard", "ver" => 3, "chk" => hash("sha256", "v3")]);

    // ── 2. Extract the version allocation logic (MAX + 1) ──
    $stmt = $conn->prepare(
        "SELECT COALESCE(MAX(version), 0) FROM theme_layout_versions WHERE theme_name = :theme AND page_slug = :page"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);
    $historyVersion = (int) $stmt->fetchColumn();

    $stmt = $conn->prepare(
        "SELECT version FROM theme_layouts WHERE theme_name = :theme AND page_slug = :page AND status = 'published' LIMIT 1"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);
    $publishedVersion = (int) ($stmt->fetchColumn() ?: 0);

    $nextVersion = max($historyVersion, $publishedVersion) + 1;
    assertTrue($nextVersion === 4, "1. Next version = max(3, 1) + 1 = 4, got {$nextVersion}");

    // ── 3. Simulate concurrent publishes (in-sequence simulation) ──
    // Acquire advisory lock
    $lockName = "builder_publish_BuilderTestTheme_dashboard";
    $stmt = $conn->prepare("SELECT GET_LOCK(:lock, 5)");
    $stmt->execute(["lock" => $lockName]);

    // First publish: version 4
    $stmt = $conn->prepare(
        "SELECT COALESCE(MAX(version), 0) FROM theme_layout_versions WHERE theme_name = :theme AND page_slug = :page"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);
    $h1 = (int) $stmt->fetchColumn();

    $stmt = $conn->prepare(
        "SELECT version FROM theme_layouts WHERE theme_name = :theme AND page_slug = :page AND status = 'published' LIMIT 1"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);
    $p1 = (int) ($stmt->fetchColumn() ?: 0);
    $v1 = max($h1, $p1) + 1;

    assertTrue($v1 === 4, "2a. First publish version = {$v1}, expected 4");

    // Insert version 4
    $stmt = $conn->prepare(
        "INSERT INTO theme_layout_versions (theme_name, page_slug, version, checksum, schema_version, layout_mode, layout_json, layout_css, published_by, published_at)
         VALUES (:theme, :page, :ver, :chk, 5, 'section-slots-with-base-overrides', '{}', '', 1, NOW())"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard", "ver" => $v1, "chk" => hash("sha256", "v4")]);

    // Update published row
    $stmt = $conn->prepare(
        "UPDATE theme_layouts SET version = :ver WHERE theme_name = :theme AND page_slug = :page AND status = 'published'"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard", "ver" => $v1]);

    // Second publish: version 5 (simulating within lock)
    $stmt = $conn->prepare(
        "SELECT COALESCE(MAX(version), 0) FROM theme_layout_versions WHERE theme_name = :theme AND page_slug = :page"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);
    $h2 = (int) $stmt->fetchColumn();

    $stmt = $conn->prepare(
        "SELECT version FROM theme_layouts WHERE theme_name = :theme AND page_slug = :page AND status = 'published' LIMIT 1"
    );
    $stmt->execute(["theme" => "BuilderTestTheme", "page" => "dashboard"]);
    $p2 = (int) ($stmt->fetchColumn() ?: 0);
    $v2 = max($h2, $p2) + 1;

    assertTrue($v2 === 5, "2b. Second publish version = {$v2}, expected 5");
    assertTrue($v2 !== $v1, "2c. Versions are unique");

    // Release lock
    $stmt = $conn->prepare("SELECT RELEASE_LOCK(:lock)");
    $stmt->execute(["lock" => $lockName]);

    // ── Cleanup ──
    $conn->exec("DELETE FROM theme_layouts WHERE theme_name = 'BuilderTestTheme'");
    $conn->exec("DELETE FROM theme_layout_versions WHERE theme_name = 'BuilderTestTheme'");

} catch (Throwable $e) {
    fwrite(STDERR, "Database error: " . $e->getMessage() . "\n");
    exit(1);
}

$total = $passCount + $failCount;
fwrite(STDERR, "publish_version_test: {$passCount} passed, {$failCount} failed out of {$total}\n");

if ($failCount > 0) {
    exit(1);
}

echo "publish_version_test: PASS\n";
exit(0);
