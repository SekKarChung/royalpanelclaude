<?php
$moduleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 10 LIMIT 1");
$moduleQuery->execute();
$module = $moduleQuery->fetch(PDO::FETCH_ASSOC);
$status = $module ? (int)$module["status"] : 1;

$return = '<form class="form" action="' . site_url("admin/settings/modules/module_google_signin") . '" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="' . $_SESSION["csrf_token"] . '">
    <div class="modal-body">
        <div class="form-group">
            <label class="control-label">Google OAuth Login Status</label>
            <select class="form-control" name="status">
                <option value="2" ' . ($status === 2 ? "selected" : "") . '>Active</option>
                <option value="1" ' . ($status === 1 ? "selected" : "") . '>Passive</option>
            </select>
        </div>
        <hr />
        <div class="form-group">
            <label class="control-label">Client ID (gsecret)</label>
            <input type="text" class="form-control" name="gsecret" value="' . htmlspecialchars($settings["gsecret"] ?? "", ENT_QUOTES, 'UTF-8') . '" required>
        </div>
        <div class="form-group">
            <label class="control-label">Client Secret (gkey)</label>
            <input type="text" class="form-control" name="gkey" value="' . htmlspecialchars($settings["gkey"] ?? "", ENT_QUOTES, 'UTF-8') . '" required>
        </div>
        <div class="form-group">
            <label class="control-label">Authorized Redirect URI (Read-only)</label>
            <input type="text" class="form-control" value="' . site_url("google") . '" readonly onclick="this.select()">
            <p class="help-block"><small>Copy this URL and paste it under Authorized Redirect URIs in your Google Cloud Developer Console.</small></p>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save Credentials</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>';

echo json_encode(["content" => $return, "title" => "Google Sign-in Configuration"]);
