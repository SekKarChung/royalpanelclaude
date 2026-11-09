<?php
declare(strict_types=1);

// This cleanup is only for the authenticated first-owner browser journey.
// It refuses to touch anything except the dedicated *_builder_test database
// that the fixture app itself is configured to use.
$root = dirname(__DIR__, 2);
$dsn = (string) (getenv("THEME_BUILDER_TEST_DSN") ?: "");
$testUser = (string) (getenv("THEME_BUILDER_TEST_DB_USER") ?: "");
$testPass = (string) (getenv("THEME_BUILDER_TEST_DB_PASS") ?: "");

if ($dsn === "" || !preg_match('/(?:dbname|database)=([^;]+)/i', $dsn, $match)) {
    fwrite(STDERR, "Refusing Perfect fixture cleanup without a named test DSN.\n");
    exit(1);
}
$expectedName = trim($match[1], " `\t\n\r\0\x0B");
if (!str_ends_with($expectedName, "_builder_test")) {
    fwrite(STDERR, "Refusing Perfect fixture cleanup outside *_builder_test.\n");
    exit(1);
}

try {
    $config = require $root . "/int/config.php";
    $appName = (string) ($config["db"]["name"] ?? "");
    $pdo = new PDO($dsn, $testUser, $testPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $actualName = (string) $pdo->query("SELECT DATABASE()")->fetchColumn();
    if (
        $actualName !== $expectedName ||
        $actualName !== $appName ||
        !str_ends_with($actualName, "_builder_test")
    ) {
        throw new RuntimeException("Fixture DSN and application database do not match.");
    }

    foreach ([
        "theme_builder_theme_setting_versions",
        "theme_builder_theme_settings",
        "theme_layout_versions",
        "theme_layouts",
    ] as $table) {
        $statement = $pdo->prepare("DELETE FROM {$table} WHERE theme_name = ?");
        $statement->execute(["Perfect"]);
        echo $table . "_removed=" . $statement->rowCount() . PHP_EOL;
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Perfect fixture cleanup failed: " . $error->getMessage() . PHP_EOL);
    exit(1);
}
