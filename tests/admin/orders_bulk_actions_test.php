<?php
/**
 * Admin Orders — bulk actions contract test.
 *
 * Verifies the bulk action set on /admin/orders: the new UI options are wired
 * to CSRF-protected, validated endpoints that only touch allowed fields.
 *
 * Run: php tests/admin/orders_bulk_actions_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$module = file_get_contents($root . "/core/module/admin/orders.php");
$template = file_get_contents($root . "/core/temp/admin/orders.php");
$script = file_get_contents($root . "/assets/js/admin/script.js");

$passed = 0;
$failed = 0;
function ok(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  PASS: {$label}\n";
    } else {
        $failed++;
        echo "  FAIL: {$label}\n";
    }
}

echo "\n=== Admin orders bulk actions ===\n\n";

echo "--- Menu options ---\n";
foreach (["pending", "inprogress", "processing", "completed", "partial", "error", "fail"] as $status) {
    ok(
        strpos($template, 'data-status="' . $status . '"') !== false,
        "Change status menu contains '{$status}'",
    );
}
ok(
    strpos($template, 'class="bulk-start-count"') !== false,
    "Set start count bulk action is in the menu",
);
ok(
    strpos($template, 'class="bulk-export-selected"') !== false,
    "Export selected bulk action is in the menu",
);
foreach (["user", "service_id", "service_name", "charge", "status"] as $copyType) {
    ok(
        strpos($template, 'class="bulk-copy" data-copy="' . $copyType . '"') !== false,
        "Copy menu contains '{$copyType}'",
    );
}
ok(
    substr_count($template, 'role="separator" class="divider"') >= 2,
    "Bulk menu groups actions with dividers",
);

echo "\n--- Set start count modal ---\n";
foreach (["bulkStartCountModal", "bulkStartCountOrders", "bulkStartCountValue", "confirmBulkStartCountBtn"] as $id) {
    ok(strpos($template, 'id="' . $id . '"') !== false, "Modal has #{$id}");
}
ok(
    strpos($template, 'type="number" class="form-control" id="bulkStartCountValue"') !== false,
    "Start count input is a number field",
);
ok(
    strpos($template, "whole number of 0 or more") !== false,
    "Client validates whole numbers before posting",
);
ok(
    strpos($template, "site_url(\"admin/orders/bulk_start_count\")") !== false,
    "Client posts to the bulk_start_count endpoint",
);

echo "\n--- Server endpoint ---\n";
ok(
    strpos($module, 'route(2) == "bulk_start_count"') !== false,
    "bulk_start_count route exists",
);
ok(
    strpos($module, 'bulk_start_count') > strpos($module, '$_POST["csrf_token"]'),
    "bulk_start_count runs after the shared CSRF check",
);
ok(
    strpos($module, "start_count") !== false &&
        strpos($module, "whole number of 0 or more") !== false,
    "Server rejects empty/non-numeric/negative start counts",
);
ok(
    strpos($module, 'array_fill(0, count($ids), "?")') !== false &&
        strpos($module, 'array_merge([$startCount], $ids)') !== false,
    "Start count update uses a prepared statement",
);
ok(
    strpos($module, "order_status != 'canceled'") !== false,
    "Start count update skips canceled orders",
);
ok(
    strpos($module, "'bulk_update_start_count'") !== false,
    "Start count change writes an admin audit log entry",
);
ok(
    strpos($script, 'type === "user"') !== false &&
        strpos($script, 'type === "service_id"') !== false &&
        strpos($script, 'type === "service_name"') !== false &&
        strpos($script, 'type === "charge"') !== false &&
        strpos($script, 'type === "status"') !== false,
    "Copy handler supports the new field types",
);

echo "\n--- Status whitelist hardening ---\n";
// order_status is a MySQL ENUM('pending','inprogress','completed','partial','processing','canceled').
// 'error'/'fail' are derived from order_error by effectiveStatusCaseSql(), never written
// into order_status, so they must be handled by $derivedMarkers instead of the allow-list.
ok(
    strpos($module, '$allowedBulkStatuses') !== false,
    "Bulk status update has an allow-list",
);
foreach (["pending", "inprogress", "processing", "completed", "partial"] as $status) {
    ok(
        preg_match(
            '/\$allowedBulkStatuses\s*=\s*\[[^\]]*"' . $status . '"/s',
            $module,
        ) === 1,
        "Allow-list contains valid order_status enum value '{$status}'",
    );
}
foreach (["error", "fail"] as $status) {
    ok(
        preg_match(
            '/\$allowedBulkStatuses\s*=\s*\[[^\]]*"' . $status . '"/s',
            $module,
        ) === 0,
        "Allow-list does not contain '{$status}' (not a valid order_status enum value)",
    );
}
ok(
    strpos($module, '$derivedMarkers') !== false &&
        preg_match('/"error"\s*=>\s*"Error:/', $module) === 1 &&
        preg_match('/"fail"\s*=>\s*"Failed:/', $module) === 1,
    "Derived 'error'/'fail' statuses are written to order_error instead of order_status",
);
ok(
    strpos($module, "Invalid status for bulk update.") !== false,
    "Invalid bulk status is rejected with a plain message",
);
ok(
    strpos($module, '$update->rowCount()') !== false,
    "Bulk status response reports the updated row count",
);

echo "\n--- Selected CSV export ---\n";
ok(
    strpos($template, "'.selectOrder:checked'") !== false,
    "Selected export reads only checked orders",
);
ok(
    strpos($template, "orders_selected_export_") !== false,
    "Selected export uses its own filename",
);
ok(
    strpos($template, "Exported ' + \$checked.length + ' selected order(s)") !== false,
    "Selected export shows a count in the success message",
);

echo "\n";
$total = $passed + $failed;
if ($failed > 0) {
    echo "orders_bulk_actions_test: {$passed} passed, {$failed} failed out of {$total}\n";
    exit(1);
}
echo "orders_bulk_actions_test: {$passed} passed out of {$total} — PASS\n";
exit(0);
