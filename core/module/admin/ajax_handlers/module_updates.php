<?php
$moduleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 8 LIMIT 1");
$moduleQuery->execute();
$module = $moduleQuery->fetch(PDO::FETCH_ASSOC);
$status = $module ? (int)$module["status"] : 1;

$return = '<form class="form" action="' . site_url("admin/settings/modules/module_updates") . '" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="' . $_SESSION["csrf_token"] . '">
    <div class="modal-body">
        <div class="form-group">
            <label class="control-label">Service Updates Module Status</label>
            <select class="form-control" name="status">
                <option value="2" ' . ($status === 2 ? "selected" : "") . '>Active</option>
                <option value="1" ' . ($status === 1 ? "selected" : "") . '>Passive</option>
            </select>
        </div>
        <hr />
        <div class="form-group">
            <label class="checkbox-inline">
                <input type="checkbox" name="clear_logs" value="1"> Clear all auto-published service updates logs
            </label>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Update Settings</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>';

echo json_encode(["content" => $return, "title" => "Service Updates Logging"]);
