<?php
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    echo json_encode(["error" => "Invalid security token"]);
    exit;
}
try {
    $id = intval($_POST["id"] ?? 0);

    if( $id <= 0 ):
        echo json_encode(["error" => "Invalid order ID"]);
        exit;
    endif;

    $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)");
    $row->execute(["id" => $id]);
    $row = $row->fetch(PDO::FETCH_ASSOC);

    if( !$row ):
        echo json_encode(["error" => "Order not found"]);
        exit;
    endif;


    // Format the expiry date for display
    $expiryValue = '';
    $expRaw = (string) ($row["subscriptions_expiry"] ?? ""); if( $expRaw !== "" && strpos($expRaw, "0000-00-00") !== 0 && strpos($expRaw, "1970-01-01") !== 0 ):
        $expiryValue = date("Y-m-d", strtotime($row["subscriptions_expiry"]));
    endif;

    $csrf_token = $_SESSION['csrf_token'] ?? '';
    $return = "<form class=\"form\" action=\"" . site_url("admin/subscriptions/set_expiry/" . intval($id)) . "\" method=\"post\">\r\n";
    $return .= "    <input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') . "\">\r\n";
    $return .= "    <div class=\"modal-body\">\r\n";
    $return .= "        <div class=\"service-mode__block\">\r\n";
    $return .= "            <div class=\"form-group\">\r\n";
    $return .= "                <label>Subscription End Date</label>\r\n";
    $return .= "                <input class=\"form-control\" type=\"date\" value=\"" . htmlspecialchars($expiryValue, ENT_QUOTES, 'UTF-8') . "\" name=\"expiry\" min=\"" . date('Y-m-d') . "\" onclick=\"if(typeof this.showPicker === 'function') this.showPicker();\">\r\n";
    $return .= "                <small class=\"form-text text-muted\">Leave empty to remove the end date. The subscription is served through the chosen day.</small>\r\n";
    $return .= "            </div>\r\n";
    $return .= "        </div>\r\n";
    $return .= "    </div>\r\n";
    $return .= "    <div class=\"modal-footer\">\r\n";
    $return .= "        <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n";
    $return .= "        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n";
    $return .= "    </div>\r\n";
    $return .= "</form>\r\n";

    echo json_encode([
        "content" => $return,
        "title" => "Set Subscription End Date (ID: " . intval($row["order_id"]) . ")"
    ]);

} catch (Exception $e) {
    echo json_encode(["error" => "Error: " . $e->getMessage()]);
}
?>
