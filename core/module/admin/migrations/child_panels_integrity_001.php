<?php

$config = require __DIR__ . "/../../../../int/config.php";
require_once __DIR__ . "/../../../lib/child_panels_page.php";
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

function childPanelsColumnExists(PDO $conn, string $column): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'child_panels'
           AND COLUMN_NAME = :column_name",
    );
    $stmt->execute(["column_name" => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function childPanelsIndexExists(PDO $conn, string $index): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'child_panels'
           AND INDEX_NAME = :index_name",
    );
    $stmt->execute(["index_name" => $index]);
    return (int) $stmt->fetchColumn() > 0;
}

// Reject orphan rows
$orphanCount = (int) $conn
    ->query(
        "SELECT COUNT(*)
     FROM child_panels cp
     LEFT JOIN clients c ON c.client_id = cp.client_id
     WHERE c.client_id IS NULL",
    )
    ->fetchColumn();
if ($orphanCount > 0) {
    throw new RuntimeException(
        "Migration stopped: child_panels contains {$orphanCount} orphan rows",
    );
}

// Reject duplicate non-canceled domains
$duplicates = $conn
    ->query(
        "SELECT LOWER(TRIM(TRAILING '.' FROM panel_domain)) AS normalized_domain,
            COUNT(*) AS duplicate_count
     FROM child_panels
     WHERE panel_status <> 'canceled'
     GROUP BY LOWER(TRIM(TRAILING '.' FROM panel_domain))
     HAVING COUNT(*) > 1",
    )
    ->fetchAll();
if ($duplicates) {
    throw new RuntimeException(
        "Migration stopped: duplicate non-canceled child-panel domains exist",
    );
}

// Add columns only when absent
if (!childPanelsColumnExists($conn, "panel_domain_claim")) {
    $conn->exec(
        "ALTER TABLE child_panels
         ADD COLUMN panel_domain_claim VARCHAR(191) NULL AFTER panel_domain",
    );
}

if (!childPanelsColumnExists($conn, "request_key")) {
    $conn->exec(
        "ALTER TABLE child_panels
         ADD COLUMN request_key CHAR(64) NULL AFTER panel_admin_password",
    );
}

if (!childPanelsColumnExists($conn, "panel_refund_amount")) {
    $conn->exec(
        "ALTER TABLE child_panels
         ADD COLUMN panel_refund_amount DECIMAL(15,4) NULL AFTER panel_price",
    );
}

if (!childPanelsColumnExists($conn, "panel_refunded_at")) {
    $conn->exec(
        "ALTER TABLE child_panels
         ADD COLUMN panel_refunded_at DATETIME NULL AFTER panel_refund_amount",
    );
}

// Normalize existing domains
$rows = $conn
    ->query("SELECT id, panel_domain, panel_status FROM child_panels")
    ->fetchAll();
$updateDomain = $conn->prepare(
    "UPDATE child_panels
     SET panel_domain = :panel_domain,
         panel_domain_claim = :panel_domain_claim
     WHERE id = :id",
);
foreach ($rows as $row) {
    $normalized = childPanelsNormalizeDomain((string) $row["panel_domain"]);
    if ($normalized === "") {
        throw new RuntimeException(
            "Migration stopped: domain ID {$row["id"]} normalizes to empty string",
        );
    }
    $claim = $row["panel_status"] === "canceled" ? null : $normalized;
    $updateDomain->execute([
        "panel_domain" => $normalized,
        "panel_domain_claim" => $claim,
        "id" => $row["id"],
    ]);
}

// Encrypt legacy credentials
$credRows = $conn
    ->query("SELECT id, panel_admin_password FROM child_panels")
    ->fetchAll();
$updateCred = $conn->prepare(
    "UPDATE child_panels
     SET panel_admin_password = :password
     WHERE id = :id",
);
foreach ($credRows as $row) {
    $password = (string) $row["panel_admin_password"];
    if (substr($password, 0, 3) !== "v1:") {
        $updateCred->execute([
            "password" => childPanelsEncryptCredential($password),
            "id" => $row["id"],
        ]);
    }
}

// Change column types
$conn->exec("SET foreign_key_checks = 0");

$fkExists = (int) $conn
    ->query(
        "SELECT COUNT(*)
     FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME = 'child_panels'
       AND CONSTRAINT_NAME = 'fk_child_panels_client'",
    )
    ->fetchColumn();
if ($fkExists > 0) {
    try {
        $conn->exec("ALTER TABLE child_panels DROP FOREIGN KEY fk_child_panels_client");
    } catch (Exception $ignored) {}
}

$conn->exec(
    "ALTER TABLE child_panels
     ROW_FORMAT=DYNAMIC,
     MODIFY client_id INT(11) NOT NULL,
     MODIFY panel_domain VARCHAR(253) NOT NULL,
     MODIFY panel_domain_claim VARCHAR(191) NULL,
     MODIFY panel_currency VARCHAR(16) NOT NULL,
     MODIFY panel_status VARCHAR(20) NOT NULL DEFAULT 'pending',
     MODIFY panel_price DECIMAL(15,4) NOT NULL DEFAULT 0,
     MODIFY panel_admin_username VARCHAR(64) NOT NULL,
     MODIFY panel_admin_password TEXT NOT NULL,
     CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
);
$conn->exec("SET foreign_key_checks = 1");

// Add indexes only when absent
if (!childPanelsIndexExists($conn, "uq_child_panels_domain_claim")) {
    $conn->exec(
        "CREATE UNIQUE INDEX uq_child_panels_domain_claim
         ON child_panels (panel_domain_claim)",
    );
}

if (!childPanelsIndexExists($conn, "uq_child_panels_client_request")) {
    $conn->exec(
        "CREATE UNIQUE INDEX uq_child_panels_client_request
         ON child_panels (client_id, request_key)",
    );
}

if (!childPanelsIndexExists($conn, "idx_child_panels_status_id")) {
    $conn->exec(
        "CREATE INDEX idx_child_panels_status_id
         ON child_panels (panel_status, id)",
    );
}

if (!childPanelsIndexExists($conn, "idx_child_panels_client_created")) {
    $conn->exec(
        "CREATE INDEX idx_child_panels_client_created
         ON child_panels (client_id, panel_created, id)",
    );
}

if (!childPanelsIndexExists($conn, "idx_child_panels_domain")) {
    $conn->exec(
        "CREATE INDEX idx_child_panels_domain
         ON child_panels (panel_domain)",
    );
}

// Add foreign key only when absent
$fkExists = (int) $conn
    ->query(
        "SELECT COUNT(*)
     FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME = 'child_panels'
       AND CONSTRAINT_NAME = 'fk_child_panels_client'",
    )
    ->fetchColumn();
if ($fkExists === 0) {
    $conn->exec(
        "ALTER TABLE child_panels
         ADD CONSTRAINT fk_child_panels_client
         FOREIGN KEY (client_id) REFERENCES clients(client_id)
         ON UPDATE CASCADE
         ON DELETE RESTRICT",
    );
}

echo "child_panels_integrity_001: COMPLETE\n";
