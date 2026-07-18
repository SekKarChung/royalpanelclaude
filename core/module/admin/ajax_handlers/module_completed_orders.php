<?php
$moduleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 12 LIMIT 1");
$moduleQuery->execute();
$module = $moduleQuery->fetch(PDO::FETCH_ASSOC);
$status = $module ? (int)$module["status"] : 1;

$itemsPerPage = isset($settings["completed_orders_per_page"]) ? (int)$settings["completed_orders_per_page"] : 100;

$return = '<form class="form" action="' . site_url("admin/settings/modules/module_completed_orders") . '" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="' . $_SESSION["csrf_token"] . '">
    <div class="modal-body">
        <div class="form-group">
            <label class="control-label">Completed Orders Module Status</label>
            <select class="form-control" name="status">
                <option value="2" ' . ($status === 2 ? "selected" : "") . '>Active</option>
                <option value="1" ' . ($status === 1 ? "selected" : "") . '>Passive</option>
            </select>
        </div>
        <hr />
        <div class="form-group">
            <label class="control-label">Orders Per Page</label>
            <input type="number" class="form-control" name="items_per_page" value="' . $itemsPerPage . '" min="5" max="100" required>
            <p class="help-block" style="font-size: 11px; margin-top: 5px;">Number of completed orders to display per page (5-100).</p>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save Settings</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>';

echo json_encode(["content" => $return, "title" => "Completed Orders Setup"]);
