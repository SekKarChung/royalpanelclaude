<?php
declare(strict_types=1);

$config = require __DIR__ . "/../../int/config.php";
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
    ]
);

$passes = 0;
$fails = 0;

function schemaCheck(bool $condition, string $message): void
{
    global $passes, $fails;
    if ($condition) {
        $passes++;
        echo "PASS: {$message}\n";
    } else {
        $fails++;
        echo "FAIL: {$message}\n";
    }
}

// Column type checks
$columns = $conn->query(
    "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'child_panels'"
)->fetchAll(PDO::FETCH_ASSOC);

$columnMap = [];
foreach ($columns as $col) {
    $columnMap[$col["COLUMN_NAME"]] = $col;
}

schemaCheck(
    stripos($columnMap["panel_domain"]["COLUMN_TYPE"] ?? "", "varchar(253)") !== false,
    "panel_domain is varchar(253)"
);
schemaCheck(
    stripos($columnMap["panel_currency"]["COLUMN_TYPE"] ?? "", "varchar(16)") !== false,
    "panel_currency is varchar(16)"
);
schemaCheck(
    stripos($columnMap["panel_price"]["COLUMN_TYPE"] ?? "", "decimal(15,4)") !== false,
    "panel_price is decimal(15,4)"
);
schemaCheck(
    isset($columnMap["panel_domain_claim"]),
    "panel_domain_claim exists"
);
schemaCheck(
    stripos($columnMap["request_key"]["COLUMN_TYPE"] ?? "", "char(64)") !== false,
    "request_key is char(64)"
);
schemaCheck(
    stripos($columnMap["panel_refund_amount"]["COLUMN_TYPE"] ?? "", "decimal(15,4)") !== false,
    "panel_refund_amount is decimal(15,4)"
);
schemaCheck(
    isset($columnMap["panel_refunded_at"]),
    "panel_refunded_at exists"
);

// Index checks
$indexes = $conn->query(
    "SELECT INDEX_NAME, NON_UNIQUE
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'child_panels'"
)->fetchAll(PDO::FETCH_ASSOC);

$indexMap = [];
foreach ($indexes as $idx) {
    $indexMap[$idx["INDEX_NAME"]] = $idx["NON_UNIQUE"];
}

schemaCheck(
    isset($indexMap["uq_child_panels_domain_claim"]) && $indexMap["uq_child_panels_domain_claim"] == 0,
    "uq_child_panels_domain_claim exists and is unique"
);
schemaCheck(
    isset($indexMap["uq_child_panels_client_request"]) && $indexMap["uq_child_panels_client_request"] == 0,
    "uq_child_panels_client_request exists and is unique"
);
schemaCheck(
    isset($indexMap["idx_child_panels_status_id"]),
    "idx_child_panels_status_id exists"
);
schemaCheck(
    isset($indexMap["idx_child_panels_client_created"]),
    "idx_child_panels_client_created exists"
);

// Foreign key check
$fkCount = (int) $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME = 'child_panels'
       AND CONSTRAINT_NAME = 'fk_child_panels_client'"
)->fetchColumn();
schemaCheck($fkCount > 0, "fk_child_panels_client exists");

// Data integrity: zero non-canceled rows have NULL panel_domain_claim
$badClaims = (int) $conn->query(
    "SELECT COUNT(*)
     FROM child_panels
     WHERE panel_status <> 'canceled'
       AND (panel_domain_claim IS NULL OR panel_domain_claim = '')"
)->fetchColumn();
schemaCheck($badClaims === 0, "zero non-canceled rows have NULL/empty panel_domain_claim");

// Zero canceled rows have non-NULL panel_domain_claim
$badCanceled = (int) $conn->query(
    "SELECT COUNT(*)
     FROM child_panels
     WHERE panel_status = 'canceled'
       AND panel_domain_claim IS NOT NULL"
)->fetchColumn();
schemaCheck($badCanceled === 0, "zero canceled rows have non-NULL panel_domain_claim");

// Zero password values fail v1: prefix
$badPasswords = (int) $conn->query(
    "SELECT COUNT(*)
     FROM child_panels
     WHERE panel_admin_password IS NOT NULL
       AND panel_admin_password != ''
       AND panel_admin_password NOT LIKE 'v1:%'"
)->fetchColumn();
schemaCheck($badPasswords === 0, "zero panel_admin_password values fail v1: prefix");

// Zero status values outside required set
$badStatuses = (int) $conn->query(
    "SELECT COUNT(*)
     FROM child_panels
     WHERE panel_status NOT IN ('pending','active','frozen','expired','canceled')"
)->fetchColumn();
schemaCheck($badStatuses === 0, "zero panel_status values are outside required set");

echo "\n{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
