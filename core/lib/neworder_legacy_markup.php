<?php

/**
 * Transitional renderer for installed legacy themes.
 *
 * Modern themes render the typed `service` and `saved` payload directly in
 * JavaScript. Older bundled themes still expect an HTML fragment in `details`.
 * Keeping that compatibility renderer isolated prevents the API controller
 * from constructing markup and makes removing the legacy contract explicit.
 */
function neworderLegacyDetails(
    array $service,
    string $description,
    ?string $averageTime,
    array $saved,
    int $minimumDripfeedInterval,
): string {
    $escape = static fn($value): string => htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8",
    );
    $package = (int) ($service["service_package"] ?? 0);
    $min = (int) ($service["service_min"] ?? 0);
    $max = (int) ($service["service_max"] ?? 0);
    $details = "";

    if (trim($description) !== "") {
        $details .= '<div class="form-group fields" id="description"><label class="control-label">Description</label><div class="panel-body border-solid border-rounded" id="service_description">' .
            nl2br($escape($description)) .
            "</div></div>";
    }
    $details .= '<div class="form-group fields"><label class="control-label">Average time</label><div class="panel-body border-solid border-rounded">' .
        $escape($averageTime ?? "Not Enough Data") .
        "</div></div>";

    if (in_array($package, [1, 2, 3, 4], true)) {
        $label = (int) ($service["want_username"] ?? 1) === 2 ? "Username" : "Link";
        $details .= '<div class="form-group fields" id="order_link"><label class="control-label" for="field-orderform-fields-link">' .
            $label .
            '</label><input class="form-control" name="link" value="' .
            $escape($saved["link"] ?? "") .
            '" type="text" id="field-orderform-fields-link"></div>';
    }
    if ($package === 1 || $package === 3) {
        $disabled = $package === 3 ? ' disabled=""' : "";
        $details .= '<div class="form-group fields" id="order_quantity"><label class="control-label" for="neworder_quantity">Quantity</label><input class="form-control" name="quantity" value="' .
            $escape($saved["quantity"] ?? "") .
            '" type="text" id="neworder_quantity"' .
            $disabled .
            '></div><small class="help-block min-max">Min: ' .
            $min .
            " - Max: " .
            $max .
            "</small>";
    }
    if ($package >= 11 && $package <= 19) {
        $details .= '<div class="form-group fields" id="order_link"><label class="control-label">Username</label><input class="form-control" name="username" value="' .
            $escape($saved["username"] ?? "") .
            '" type="text"></div><div class="row"><div class="col-md-6"><div class="form-group fields"><label>New Posts</label><input class="form-control" name="posts" value="' .
            $escape($saved["posts"] ?? "") .
            '" type="number"></div></div><div class="col-md-6"><div class="form-group fields"><label>Old Posts</label><input class="form-control" name="old_posts" value="' .
            $escape($saved["old_posts"] ?? "") .
            '" type="number"></div></div></div><div class="form-group fields" id="order_min"><label>Quantity</label><div class="row"><div class="col-md-6"><input class="form-control" name="min" value="' .
            $escape($saved["min"] ?? "") .
            '" placeholder="Minimum"></div><div class="col-md-6"><input class="form-control" name="max" value="' .
            $escape($saved["max"] ?? "") .
            '" placeholder="Maximum"></div></div><small class="help-block min-max">Min: ' .
            $min .
            " - Max: " .
            $max .
            "</small></div>";
        $details .= '<div class="form-group fields" id="order_delay"><label>Order Delay</label><select class="form-control" name="delay">';
        foreach ([0 => "No delay", 300 => "5 minutes", 600 => "10 minutes", 900 => "15 minutes", 1800 => "30 minutes", 3600 => "60 minutes", 5400 => "90 minutes"] as $seconds => $label) {
            $selected = (string) ($saved["delay"] ?? "0") === (string) $seconds ? " selected" : "";
            $details .= '<option value="' . $seconds . '"' . $selected . ">" . $label . "</option>";
        }
        $details .= '</select><label for="expiryDate">Expiry Date</label><input class="form-control" name="expiry" id="expiryDate" value="' .
            $escape($saved["expiry"] ?? "") .
            '" type="text"></div>';
    }
    if (in_array($package, [3, 4], true)) {
        $details .= '<div class="form-group fields" id="order_comment"><label>Comments</label><textarea class="form-control counter" name="comments" id="neworder_comment" rows="10">' .
            $escape($saved["comments"] ?? "") .
            "</textarea></div>";
    }
    if ((int) ($service["service_dripfeed"] ?? 0) === 2) {
        $checked = !empty($saved["dripfeed_checked"]) ? " checked" : "";
        $details .= '<div id="dripfeed"><label><input type="checkbox" id="dripfeedcheckbox" name="drip-feed"' .
            $checked .
            '> Drip-feed</label><div id="dripfeed-options"><label>Runs</label><input class="form-control" name="runs" value="' .
            $escape($saved["runs"] ?? "") .
            '" id="dripfeed-runs"><label>Interval</label><input class="form-control" name="interval" value="' .
            $escape($saved["interval"] ?? "") .
            '" min="' .
            max(1, $minimumDripfeedInterval) .
            '" id="dripfeed-interval"><input class="form-control" name="total_quantity" value="' .
            $escape($saved["total_quantity"] ?? "") .
            '" id="dripfeed-totalquantity" readonly></div></div>';
    }

    return $details;
}
