<?php
declare(strict_types=1);
/** Repair missing active-order duplicate keys using the same normalizer as new orders. */
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check', '--apply'], true) || count($argv) !== 2) {
    fwrite(STDERR, "Usage: php tools/backfill_active_order_links.php --check|--apply\n"); exit(2);
}
require_once __DIR__ . '/project_paths.php';
require_once royalpanelApplicationRoot() . '/core/lib/neworder_page.php';
foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $field) {
    if (getenv($field) === false || ($field !== 'DB_PASS' && getenv($field) === '')) { fwrite(STDERR, "Explicit database environment required.\n"); exit(2); }
}
$host=getenv('DB_HOST'); $name=getenv('DB_NAME');
if (strpbrk($host.$name, ";\r\n") !== false) { fwrite(STDERR, "Invalid database configuration.\n"); exit(2); }
try {
    $db=new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4",getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    $column=$db->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='order_url_norm' AND DATA_TYPE='varchar'")->fetchColumn();
    if ($column===false || (int)$column<1 || !function_exists('mb_strlen')) throw new RuntimeException('Normalized link column or mbstring unavailable');
    $select=$db->prepare("SELECT order_id, order_url FROM orders WHERE order_id>:id AND order_status IN ('pending','processing','inprogress') AND TRIM(COALESCE(order_url,''))<>'' AND (order_url_norm IS NULL OR order_url_norm='') ORDER BY order_id LIMIT 500");
    $update=$db->prepare("UPDATE orders SET order_url_norm=:normalized WHERE order_id=:id AND BINARY order_url=BINARY :original AND order_status IN ('pending','processing','inprogress') AND (order_url_norm IS NULL OR order_url_norm='')");
    $after=0; $needed=0; $invalid=0; $updated=0; $changed=0;
    do {
        $select->execute(['id'=>$after]); $rows=$select->fetchAll(PDO::FETCH_ASSOC);
        if (($argv[1] === '--apply') && $rows) $db->beginTransaction();
        try {
            foreach ($rows as $row) {
                $after=(int)$row['order_id']; $needed++;
                $normalized=neworderNormalizeLink((string)$row['order_url']);
                // A bare scheme ("http://" normalizes to "http:") is not a link.
                if ($normalized==='' || preg_match('#^[a-z][a-z0-9+.-]*:/*$#i',$normalized) || !mb_check_encoding($normalized,'UTF-8') || mb_strlen($normalized,'UTF-8')>(int)$column) { $invalid++; continue; }
                if ($argv[1] === '--apply') {
                    $update->execute(['normalized'=>$normalized,'id'=>$after,'original'=>$row['order_url']]);
                    if ($update->rowCount()===1) $updated++; else $changed++;
                }
            }
            if ($db->inTransaction()) $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    } while (count($rows)===500);
    echo "Active orders needing normalized links: {$needed}; updated: {$updated}; require review: {$invalid}; changed concurrently: {$changed}\n";
    exit(($invalid>0 || $changed>0 || ($argv[1]==='--check' && $needed>0)) ? 1 : 0);
} catch (Throwable $e) { fwrite(STDERR, "Order link backfill failed; check database access and schema.\n"); exit(1); }
