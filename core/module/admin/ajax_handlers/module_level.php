<?php
$moduleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
$moduleQuery->execute();
$module = $moduleQuery->fetch(PDO::FETCH_ASSOC);
$status = $module ? (int)$module["status"] : 1;

$levelsQuery = $conn->query("SELECT * FROM user_levels ORDER BY min_spent ASC");
$levels = $levelsQuery->fetchAll(PDO::FETCH_ASSOC);

$return = '<form class="form" action="' . site_url("admin/settings/modules/module_level") . '" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="' . $_SESSION["csrf_token"] . '">
    <div class="modal-body">
        <div class="form-group">
            <label class="control-label">User Level System Status</label>
            <select class="form-control" name="status">
                <option value="2" ' . ($status === 2 ? "selected" : "") . '>Active</option>
                <option value="1" ' . ($status === 1 ? "selected" : "") . '>Passive</option>
            </select>
        </div>
        <hr />
        <label class="control-label">Configure Tiers</label>
        <div class="table-responsive">
            <table class="table table-bordered" id="levelsTable">
                <thead>
                    <tr>
                        <th>Tier Name</th>
                        <th>Min Spent ($)</th>
                        <th>Discount (%)</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>';

foreach ($levels as $index => $level) {
    $return .= '<tr>
        <td>
            <input type="hidden" name="levels[' . $index . '][id]" value="' . $level["id"] . '">
            <input type="text" class="form-control input-sm" name="levels[' . $index . '][name]" value="' . htmlspecialchars($level["name"], ENT_QUOTES, 'UTF-8') . '" required>
        </td>
        <td>
            <input type="number" step="0.01" min="0" class="form-control input-sm" name="levels[' . $index . '][min_spent]" value="' . $level["min_spent"] . '" required>
        </td>
        <td>
            <input type="number" step="0.01" min="0" max="100" class="form-control input-sm" name="levels[' . $index . '][discount_percent]" value="' . $level["discount_percent"] . '" required>
        </td>
        <td>
            <button type="button" class="btn btn-danger btn-xs btn-remove-level">Remove</button>
        </td>
    </tr>';
}

$return .= '</tbody>
            </table>
            <button type="button" class="btn btn-default btn-sm btn-add-level">Add Level Row</button>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save Settings</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>
<script>
$(document).ready(function() {
    let index = ' . count($levels) . ';
    $(".btn-add-level").on("click", function() {
        let row = `<tr>
            <td>
                <input type="text" class="form-control input-sm" name="levels\${index}[name]" placeholder="New Tier" required>
            </td>
            <td>
                <input type="number" step="0.01" min="0" class="form-control input-sm" name="levels\${index}[min_spent]" value="0.00" required>
            </td>
            <td>
                <input type="number" step="0.01" min="0" max="100" class="form-control input-sm" name="levels\${index}[discount_percent]" value="0.00" required>
            </td>
            <td>
                <button type="button" class="btn btn-danger btn-xs btn-remove-level">Remove</button>
            </td>
        </tr>`;
        $("#levelsTable tbody").append(row);
        index++;
    });

    $(document).on("click", ".btn-remove-level", function() {
        $(this).closest("tr").remove();
    });
});
</script>';

echo json_encode(["content" => $return, "title" => "User Level System Settings"]);
