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
    strpos($template, 'class="bulk-start-count"') === false &&
        strpos($module, 'bulk_start_count') === false,
    "Set start count bulk action was removed (menu and endpoint)",
);
ok(
    strpos($template, 'class="bulk-export-selected"') === false,
    "Export selected bulk action was removed",
);
// Menu order: Change status, Cancel and refund, Copy to clipboard, Request refill, Request cancel
$orderedLabels = ["Change status", "Cancel and refund", "Copy to clipboard", "Request refill", "Request cancel"];
$lastPos = -1;
$inOrder = true;
foreach ($orderedLabels as $label) {
    $pos = strpos($template, ">" . $label . "</a>");
    if ($pos === false || $pos < $lastPos) {
        $inOrder = false;
        break;
    }
    $lastPos = $pos;
}
ok($inOrder, "Actions menu follows: Change status, Cancel and refund, Copy to clipboard, Request refill, Request cancel");
foreach (["user", "service_id", "service_name", "charge", "status"] as $copyType) {
    ok(
        strpos($template, 'class="bulk-copy" data-copy="' . $copyType . '"') !== false,
        "Copy menu contains '{$copyType}'",
    );
}
ok(
    substr_count($template, 'role="separator" class="divider"') >= 1,
    "Change status / copy submenus keep their dividers",
);

echo "\n--- Request refill / request cancel ---\n";
foreach (["bulkRequestModal", "confirmBulkRequestBtn"] as $id) {
    ok(strpos($template, 'id="' . $id . '"') !== false, "Request modal has #{$id}");
}
ok(
    strpos($template, 'data-request="refill"') !== false && strpos($template, 'data-request="cancel"') !== false,
    "Menu has Request refill and Request cancel",
);
ok(
    strpos($module, 'route(2) == "bulk_request_refill" || route(2) == "bulk_request_cancel"') !== false &&
        strpos($module, 'bulk_request_refill') > strpos($module, '$_POST["csrf_token"]'),
    "Request routes run after the shared CSRF check",
);
ok(
    strpos($module, '(int) $o["refill_type"] !== 2') !== false &&
        strpos($module, '(int) $o["cancel_type"] !== 2') !== false,
    "Requests are only sent when the service has refill / cancel enabled",
);
ok(
    strpos($module, '"action" => $isRefillRequest ? "refill" : "cancel"') !== false,
    "Requests are forwarded to the provider API",
);
ok(
    strpos($script, 'type === "user"') !== false &&
        strpos($script, 'type === "service_id"') !== false &&
        strpos($script, 'type === "service_name"') !== false &&
        strpos($script, 'type === "charge"') !== false &&
        strpos($script, 'type === "status"') !== false,
    "Copy handler supports the new field types",
);

echo "\n--- Selection totals ---\n";
foreach (["charge", "cost", "profit", "qty", "remains"] as $total) {
    ok(strpos($template, 'data-total="' . $total . '"') !== false, "Totals bar shows {$total}");
}
ok(
    strpos($template, "addClass('has-selection')") !== false &&
        strpos($template, "th:not(.checkAll-th) { display: none; }") !== false,
    "Column header is hidden while orders are selected",
);

echo "\n--- Filter chips ---\n";
foreach (["Created", "Provider", "Service", "Mode", "Profit", "Charge", "Source", "Quantity", "Fail reason"] as $chip) {
    ok(strpos($template, "label: '" . $chip . "'") !== false, "Filter chip '{$chip}' is defined");
}
ok(strpos($module, 'route(2) == "filter_options"') !== false, "Filter options endpoint exists");
ok(
    strpos($module, '$filterSql .= adminOrdersAdvancedFilters();') !== false,
    "Advanced filters are applied to every listing branch",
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

echo "\n";
$total = $passed + $failed;
if ($failed > 0) {
    echo "orders_bulk_actions_test: {$passed} passed, {$failed} failed out of {$total}\n";
    exit(1);
}
echo "orders_bulk_actions_test: {$passed} passed out of {$total} — PASS\n";
exit(0);
