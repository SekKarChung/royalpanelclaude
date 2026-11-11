<?php
/**
 * Admin Clients — Bulk actions and totals contract test.
 *
 * Verifies:
 * 1. "Actions" dropdown sequence and choices match Image 1 (Suspend all, Activate all, Delete custom rates, Copy rates from user).
 * 2. "Delete All" is removed from the dropdown.
 * 3. Copy custom rates modal structure matches Image 2 (From user, arrow, To user box with counts, Copy rates, Cancel).
 * 4. Show / Hide Totals above users table matches Image 3 & 4 (SHOW TOTALS divider, HIDE TOTALS header, Total user balance, Total user spent).
 * 5. Backend copy_price endpoint and database query integrity.
 *
 * Run: php tests/admin/clients_bulk_actions_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$module = file_get_contents($root . "/core/module/admin/clients.php");
$template = file_get_contents($root . "/core/temp/admin/clients.php");
$ajaxData = file_get_contents($root . "/core/module/admin/ajax_data.php");
$copyHandler = file_get_contents($root . "/core/module/admin/ajax_handlers/copy_price.php");
$priceHandler = file_get_contents($root . "/core/module/admin/ajax_handlers/price_user.php");

$passed = 0;
$failed = 0;

function ok(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "\n=== Testing Admin Clients Bulk Actions & Totals (Images 1-4) ===\n\n";

// 1. Menu options sequence and choices (Image 1)
echo "--- 1. Actions Dropdown Menu Sequence & Choices (Image 1) ---\n";
$posSuspend = strpos($template, '<li><a class="bulkorder" data-type="deactive">Suspend all</a></li>');
$posActivate = strpos($template, '<li><a class="bulkorder" data-type="active">Activate all</a></li>');
$posDeleteRates = strpos($template, '<li><a class="bulkorder" data-type="del_price">Delete custom rates</a></li>');
$posCopyRates = strpos($template, '<li><a class="bulkorder" data-type="copy_price">Copy rates from user</a></li>');

ok($posSuspend !== false, "Menu has 'Suspend all'");
ok($posActivate !== false, "Menu has 'Activate all'");
ok($posDeleteRates !== false, "Menu has 'Delete custom rates'");
ok($posCopyRates !== false, "Menu has 'Copy rates from user'");
ok(
    $posSuspend < $posActivate && $posActivate < $posDeleteRates && $posDeleteRates < $posCopyRates,
    "Menu options appear in the exact Image 1 order: Suspend all -> Activate all -> Delete custom rates -> Copy rates from user"
);

// 2. Removal of "Delete All"
echo "\n--- 2. Removal of 'Delete All' Option ---\n";
$hasDeleteAllInMenu = preg_match('/<ul class="dropdown-menu">[\s\S]*?Delete All[\s\S]*?<\/ul>/i', $template);
ok(!$hasDeleteAllInMenu, "'Delete All' option has been removed from the Actions dropdown menu");

// 3. Show / Hide Totals (Images 3 & 4)
echo "\n--- 3. Show / Hide Totals above users table (Images 3 & 4) ---\n";
ok(strpos($template, 'class="clients-totals-divider"') !== false, "Totals divider element exists");
ok(strpos($template, 'SHOW TOTALS') !== false, "Divider contains 'SHOW TOTALS' text (Image 3)");
ok(strpos($template, 'class="clients-totals-box"') !== false, "Totals box container exists");
ok(strpos($template, 'HIDE TOTALS') !== false, "Totals header contains 'HIDE TOTALS' (Image 4)");
ok(strpos($template, 'Total user balance') !== false, "Totals box contains 'Total user balance' label (Image 4)");
ok(strpos($template, 'Total user spent') !== false, "Totals box contains 'Total user spent' label (Image 4)");

// Position of totals divider: must be before table-responsive
$posTotalsDivider = strpos($template, 'clients-totals-divider');
$posTableWrap = strpos($template, 'orders-table-wrap');
ok($posTotalsDivider !== false && $posTableWrap !== false && $posTotalsDivider < $posTableWrap, "Totals divider is placed above the users table");

// Backend aggregation for totals
ok(strpos($module, 'SUM(balance)') !== false, "Backend queries SUM(balance) from clients");
ok(strpos($module, 'SUM(spent)') !== false, "Backend queries SUM(spent) from clients");
ok(strpos($module, '$displayTotalBalance') !== false, "Backend prepares display total balance");
ok(strpos($module, '$displayTotalSpent') !== false, "Backend prepares display total spent");

// 4. Copy Custom Rates Modal (Image 2)
echo "\n--- 4. Copy Custom Rates Modal (Image 2) ---\n";
ok(file_exists($root . "/core/module/admin/ajax_handlers/copy_price.php"), "copy_price AJAX handler exists");
ok(strpos($ajaxData, '"copy_price"') !== false, "ajax_data.php permits 'copy_price' for users module");
ok(strpos($ajaxData, 'copy_price.php') !== false, "ajax_data.php dispatches to copy_price.php");

ok(strpos($copyHandler, 'Copy custom rates') !== false, "Modal title is 'Copy custom rates' (Image 2)");
ok(strpos($copyHandler, 'From user') !== false, "Modal contains 'From user' field (Image 2)");
ok(strpos($copyHandler, 'Select user') !== false, "Dropdown has placeholder 'Select user' (Image 2)");
ok(strpos($copyHandler, '&rarr;') !== false, "Modal contains arrow '->' between From and To users (Image 2)");
ok(strpos($copyHandler, 'To user') !== false, "Modal contains 'To user' field (Image 2)");
ok(strpos($copyHandler, 'copy-rates-to-box') !== false, "Target box container with scrolling exists (Image 2)");
ok(strpos($copyHandler, 'Copy rates') !== false, "Submit button has text 'Copy rates' (Image 2)");
ok(strpos($copyHandler, 'Cancel') !== false, "Cancel button exists (Image 2)");
ok(strpos($copyHandler, 'admin/clients/copy_price') !== false, "Modal form targets admin/clients/copy_price");

// 5. Backend copy_price Execution
echo "\n--- 5. Backend copy_price Execution ---\n";
ok(strpos($module, '$action == "copy_price"') !== false, "clients.php handles 'copy_price' route");
ok(strpos($module, 'from_user_id') !== false, "Backend reads from_user_id");
ok(strpos($module, 'to_user_ids') !== false, "Backend reads to_user_ids");
ok(strpos($module, 'DELETE FROM clients_price WHERE client_id = :id') !== false, "Backend cleans existing target custom prices");
ok(strpos($module, 'INSERT INTO clients_price') !== false, "Backend inserts copied custom prices");
ok(strpos($module, 'UPDATE clients SET coustm_rate') !== false, "Backend syncs coustm_rate percentage");
ok(strpos($module, 'clientsAudit') !== false, "Backend logs the copy action in audit trail");

// 6. Special Pricing Modal UI/UX
echo "\n--- 6. Special Pricing Modal UI/UX Enhancements ---\n";
ok(strpos($priceHandler, 'sp-summary-card') !== false, "Summary card header exists");
ok(strpos($priceHandler, 'id="spSearch"') !== false, "Live search input exists");
ok(strpos($priceHandler, 'id="spCategorySelect"') !== false, "Category filter dropdown exists");
ok(strpos($priceHandler, 'data-filter="all"') !== false && strpos($priceHandler, 'data-filter="custom"') !== false, "Filter pills (All, Custom, Default) exist");
ok(strpos($priceHandler, 'id="spToggleBulk"') !== false, "Quick bulk adjuster toggle exists");
ok(strpos($priceHandler, 'id="spBulkPanel"') !== false, "Bulk adjuster panel exists");
ok(strpos($priceHandler, 'sp-preset-btn') !== false, "Quick discount presets exist (-5%, -10%, etc.)");
ok(strpos($priceHandler, 'sp-table') !== false && strpos($priceHandler, 'position: sticky') !== false, "Sticky header table exists");
ok(strpos($priceHandler, 'sp-diff-badge') !== false, "Real-time discount/markup percentage badges exist");
ok(strpos($priceHandler, 'js-price-delete') !== false, "Single-row reset buttons exist");
ok(strpos($priceHandler, 'id="spEmptyState"') !== false, "Empty state fallback exists");
ok(strpos($priceHandler, 'sp-pagination-controls') !== false, "Client-side pagination controls exist");
ok(strpos($priceHandler, 'data-xhr="true"') !== false, "Form submits via AJAX with data-xhr");
ok(strpos($priceHandler, 'price[') !== false, "Form maintains price[id] input contract");

echo "\n=======================================================\n";
echo "Results: {$passed} passed, {$failed} failed.\n";
echo "=======================================================\n\n";

if ($failed > 0) {
    exit(1);
}
