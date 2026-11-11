<?php
/**
 * Removes per-client link rows whose category, service or client no longer
 * exists. Deleting a category never cleaned clients_category, so grants could
 * outlive the item they point at.
 *
 *   php tools/prune_orphan_client_links.php           # report only
 *   php tools/prune_orphan_client_links.php --apply   # back up, then delete
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/project_paths.php';
$appRoot = royalpanelApplicationRoot();
chdir($appRoot);

$apply = in_array("--apply", $argv, true);

$config = require $appRoot . "/int/config.php";
$pdo = new PDO(
    "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
    $config["db"]["user"],
    $config["db"]["pass"],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$queries = [
    "clients_category missing category" =>
        "SELECT cc.* FROM clients_category cc LEFT JOIN categories k ON k.category_id = cc.category_id WHERE k.category_id IS NULL",
    "clients_category missing client" =>
        "SELECT cc.* FROM clients_category cc LEFT JOIN clients c ON c.client_id = cc.client_id WHERE c.client_id IS NULL",
    "clients_service missing service" =>
        "SELECT cs.* FROM clients_service cs LEFT JOIN services s ON s.service_id = cs.service_id WHERE s.service_id IS NULL",
    "clients_service missing client" =>
        "SELECT cs.* FROM clients_service cs LEFT JOIN clients c ON c.client_id = cs.client_id WHERE c.client_id IS NULL",
    "clients_price missing service" =>
        "SELECT cp.* FROM clients_price cp LEFT JOIN services s ON s.service_id = cp.service_id WHERE s.service_id IS NULL",
    "clients_price missing client" =>
        "SELECT cp.* FROM clients_price cp LEFT JOIN clients c ON c.client_id = cp.client_id WHERE c.client_id IS NULL",
];

// One row can fail two checks; collect by primary key so nothing is deleted twice.
$victims = [
    "clients_category" => [],
    "clients_service" => [],
    "clients_price" => [],
];
$report = [];

foreach ($queries as $label => $sql) {
    $rows = $pdo->query($sql)->fetchAll();
    $report[$label] = count($rows);
    if (empty($rows)) {
        continue;
    }
    $table = explode(" ", $label)[0];
    foreach ($rows as $row) {
        $key = (int)$row["client_id"] . "-" . (int)($row["category_id"] ?? $row["service_id"] ?? 0);
        $victims[$table][$key] = $row;
    }
}

$total = 0;
foreach ($victims as $rows) {
    $total += count($rows);
}

foreach ($report as $label => $count) {
    echo str_pad($label, 36) . $count . "\n";
}
echo "total distinct rows to remove: {$total}\n";

if (!$apply) {
    echo "dry run — nothing deleted, pass --apply to remove\n";
    exit(0);
}

if ($total === 0) {
    echo "nothing to prune\n";
    exit(0);
}

$backupDir = $appRoot . "/backups";
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}
$backupPath = $backupDir . "/orphan_client_links_" . date("Ymd_His") . ".json";
file_put_contents($backupPath, json_encode([
    "generated" => date("c"),
    "rows" => $victims,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "backup written: {$backupPath}\n";

$deletes = [
    "clients_category" => ["client_id", "category_id"],
    "clients_service" => ["client_id", "service_id"],
    "clients_price" => ["client_id", "service_id"],
];

$pdo->beginTransaction();
try {
    foreach ($victims as $table => $rows) {
        if (empty($rows)) {
            continue;
        }
        [$clientCol, $itemCol] = $deletes[$table];
        $stmt = $pdo->prepare("DELETE FROM {$table} WHERE {$clientCol} = :c AND {$itemCol} = :i");
        foreach ($rows as $row) {
            $stmt->execute(["c" => (int)$row["client_id"], "i" => (int)$row[$itemCol]]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "prune failed, transaction rolled back: " . $e->getMessage() . "\n");
    exit(1);
}

echo "pruned {$total} orphan row(s)\n";
