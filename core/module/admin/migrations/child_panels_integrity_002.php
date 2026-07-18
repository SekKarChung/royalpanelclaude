<?php
declare(strict_types=1);

$mode = $argv[1] ?? "--check";
if (!in_array($mode, ["--check", "--apply"], true)) {
    fwrite(STDERR, "Usage: php child_panels_integrity_002.php [--check|--apply]\n");
    exit(2);
}

$config = require __DIR__ . "/../../../../int/config.php";
$db = $config["db"];
$conn = new PDO(
    "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4"),
    $db["user"],
    $db["pass"],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ],
);

$columnType = $conn
    ->query(
        "SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'child_panels'
           AND COLUMN_NAME = 'panel_domain'",
    )
    ->fetchColumn();

if ($columnType !== false && stripos((string) $columnType, "varchar(253)") !== false) {
    echo "OK: child_panels.panel_domain is VARCHAR(253)\n";
    exit(0);
}

if ($mode !== "--apply") {
    fwrite(STDERR, "MISSING: child_panels.panel_domain must be VARCHAR(253)\n");
    exit(1);
}

$tooLong = (int) $conn
    ->query("SELECT COUNT(*) FROM child_panels WHERE CHAR_LENGTH(panel_domain) > 253")
    ->fetchColumn();
if ($tooLong > 0) {
    throw new RuntimeException(
        "Migration stopped: {$tooLong} child-panel domains exceed 253 characters",
    );
}

// Compact InnoDB rows limit indexed utf8mb4 columns to 191 characters. The
// existing exact-domain index needs the modern DYNAMIC row format before this
// column can safely support the RFC hostname maximum of 253 characters.
$conn->exec(
    "ALTER TABLE child_panels
     ROW_FORMAT=DYNAMIC,
     MODIFY panel_domain VARCHAR(253) NOT NULL",
);

$verifiedType = $conn
    ->query(
        "SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'child_panels'
           AND COLUMN_NAME = 'panel_domain'",
    )
    ->fetchColumn();
if ($verifiedType === false || stripos((string) $verifiedType, "varchar(253)") === false) {
    throw new RuntimeException("Migration failed: panel_domain was not converted to VARCHAR(253)");
}

echo "Converted child_panels.panel_domain to VARCHAR(253)\n";
