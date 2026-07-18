<?php
declare(strict_types=1);

$dsn = getenv("THEME_BUILDER_TEST_DSN") ?: "";
if ($dsn === "") {
    echo "settings_publish_test: SKIP (set THEME_BUILDER_TEST_DSN)\n";
    exit(0);
}

$conn = new PDO(
    $dsn,
    getenv("THEME_BUILDER_TEST_DB_USER") ?: "",
    getenv("THEME_BUILDER_TEST_DB_PASS") ?: "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$theme = "BuilderSettingsTestTheme";
$pass = 0;
$fail = 0;

function check(bool $condition, string $message): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
        return;
    }
    $fail++;
    fwrite(STDERR, "FAIL: {$message}\n");
}

try {
    $conn->beginTransaction();
    $conn->prepare(
        "DELETE FROM theme_builder_theme_setting_versions WHERE theme_name=:theme",
    )->execute(["theme" => $theme]);
    $conn->prepare(
        "DELETE FROM theme_builder_theme_settings WHERE theme_name=:theme",
    )->execute(["theme" => $theme]);

    $draftJson = json_encode(
        ["--smm-primary" => "#112233"],
        JSON_THROW_ON_ERROR,
    );
    $draftChecksum = hash("sha256", $draftJson);

    $insertDraft = $conn->prepare(
        "INSERT INTO theme_builder_theme_settings
            (theme_name, status, version, color_vars_json, checksum, updated_at)
         VALUES
            (:theme, 'draft', 0, :json, :checksum, NOW())",
    );
    $insertDraft->execute([
        "theme" => $theme,
        "json" => $draftJson,
        "checksum" => $draftChecksum,
    ]);

    $historyVersion = 0;
    $publishedVersion = 0;
    $newVersion = max($historyVersion, $publishedVersion) + 1;
    check($newVersion === 1, "first settings version is 1");

    $insertPublished = $conn->prepare(
        "INSERT INTO theme_builder_theme_settings
            (theme_name, status, version, color_vars_json, checksum, published_at, updated_at)
         VALUES
            (:theme, 'published', :version, :json, :checksum, NOW(), NOW())",
    );
    $insertPublished->execute([
        "theme" => $theme,
        "version" => $newVersion,
        "json" => $draftJson,
        "checksum" => $draftChecksum,
    ]);

    $insertHistory = $conn->prepare(
        "INSERT INTO theme_builder_theme_setting_versions
            (theme_name, version, color_vars_json, checksum, published_at)
         VALUES
            (:theme, :version, :json, :checksum, NOW())",
    );
    $insertHistory->execute([
        "theme" => $theme,
        "version" => $newVersion,
        "json" => $draftJson,
        "checksum" => $draftChecksum,
    ]);

    $countStmt = $conn->prepare(
        "SELECT COUNT(*) FROM theme_builder_theme_settings
         WHERE theme_name=:theme AND status IN ('draft','published')",
    );
    $countStmt->execute(["theme" => $theme]);
    check((int) $countStmt->fetchColumn() === 2, "draft and published rows coexist");

    $historyStmt = $conn->prepare(
        "SELECT COUNT(*) FROM theme_builder_theme_setting_versions
         WHERE theme_name=:theme AND version=1",
    );
    $historyStmt->execute(["theme" => $theme]);
    check((int) $historyStmt->fetchColumn() === 1, "history version 1 exists");

    $conn->rollBack();
} catch (Throwable $error) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    throw $error;
}

if ($fail > 0) {
    fwrite(
        STDERR,
        "settings_publish_test: {$pass} passed, {$fail} failed\n",
    );
    exit(1);
}

echo "settings_publish_test: PASS ({$pass}/{$pass})\n";
