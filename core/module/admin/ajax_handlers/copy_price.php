<?php
// ajax_handlers/copy_price.php
// Returns modal HTML for "Copy custom rates"

if (empty($user["access"]["users"])) {
    http_response_code(403);
    echo json_encode(["status" => "error", "error" => "Insufficient permissions."]);
    exit();
}

$selectedIds = $_POST["ids"] ?? [];
if (!is_array($selectedIds)) {
    $selectedIds = [];
}
$cleanIds = [];
foreach ($selectedIds as $rawId) {
    $cid = (int)$rawId;
    if ($cid > 0 && !in_array($cid, $cleanIds, true)) {
        $cleanIds[] = $cid;
    }
}

if (empty($cleanIds)) {
    echo json_encode([
        "title" => "Copy custom rates",
        "content" => '<div class="modal-body"><div class="alert alert-warning">Please select at least one client first.</div></div><div class="modal-footer" style="text-align:left;border-top:none;"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>'
    ]);
    exit();
}

$placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
$targetStmt = $conn->prepare("
    SELECT c.client_id, c.username, COUNT(cp.id) AS rate_count 
    FROM clients c 
    LEFT JOIN clients_price cp ON cp.client_id = c.client_id 
    WHERE c.client_id IN ({$placeholders}) 
    GROUP BY c.client_id, c.username 
    ORDER BY c.username ASC
");
$targetStmt->execute(array_values($cleanIds));
$targetUsers = $targetStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all users for "From user" dropdown, prioritizing users with rates > 0
$sourceStmt = $conn->query("
    SELECT c.client_id, c.username, COUNT(cp.id) AS rate_count 
    FROM clients c 
    LEFT JOIN clients_price cp ON cp.client_id = c.client_id 
    GROUP BY c.client_id, c.username 
    ORDER BY rate_count DESC, c.username ASC
");
$sourceUsers = $sourceStmt->fetchAll(PDO::FETCH_ASSOC);

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$content = '<form class="form" id="copyCustomRatesForm" action="' . $h(site_url("admin/clients/copy_price")) . '" method="post" data-xhr="true">'
    . '<input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">'
    . '<div class="modal-body" style="padding: 20px 24px;">'
    . '<div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">'
    // Left: From user
    . '<div style="flex: 1; min-width: 0;">'
    . '<label style="display: block; font-weight: 600; color: #222; margin-bottom: 8px;">From user</label>'
    . '<select name="from_user_id" id="copyRatesFromUser" class="form-control" style="height: 36px; border-radius: 4px;" required>'
    . '<option value="">Select user</option>';

foreach ($sourceUsers as $u) {
    $uid = (int)$u["client_id"];
    $rc  = (int)$u["rate_count"];
    $label = $h($u["username"]) . ' (' . $rc . ')';
    $content .= '<option value="' . $uid . '">' . $label . '</option>';
}

$content .= '</select>'
    . '</div>'
    // Arrow
    . '<div style="display: flex; align-items: center; justify-content: center; padding-top: 35px; font-size: 18px; color: #555; flex-shrink: 0;">&rarr;</div>'
    // Right: To user
    . '<div style="flex: 1; min-width: 0;">'
    . '<label style="display: block; font-weight: 600; color: #222; margin-bottom: 8px;">To user</label>'
    . '<div class="copy-rates-to-box" style="height: 180px; overflow-y: scroll; background-color: #ebebeb; border: 1px solid #ccc; border-radius: 4px; padding: 6px 12px; font-size: 13.5px; line-height: 1.6; color: #333;">';

foreach ($targetUsers as $t) {
    $tid = (int)$t["client_id"];
    $trc = (int)$t["rate_count"];
    $content .= '<div>' . $h($t["username"]) . ' (' . $trc . ')</div>'
        . '<input type="hidden" name="to_user_ids[]" value="' . $tid . '">';
}

$content .= '</div>'
    . '</div>'
    . '</div>'
    . '</div>'
    // Modal footer matching Image 2
    . '<div class="modal-footer" style="text-align: left; border-top: none; padding: 10px 24px 20px 24px;">'
    . '<button type="submit" class="btn btn-primary" style="background-color: #6b8db9; border-color: #5c7fa8; padding: 6px 18px;">Copy rates</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal" style="padding: 6px 18px; margin-left: 6px;">Cancel</button>'
    . '</div>'
    . '</form>';

echo json_encode([
    "title" => "Copy custom rates",
    "content" => $content,
]);
