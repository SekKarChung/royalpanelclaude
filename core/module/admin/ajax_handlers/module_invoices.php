<?php
$moduleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 11 LIMIT 1");
$moduleQuery->execute();
$module = $moduleQuery->fetch(PDO::FETCH_ASSOC);
$status = $module ? (int)$module["status"] : 1;

$return = '<form class="form" action="' . site_url("admin/settings/modules/module_invoices") . '" method="post" data-xhr="true" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="' . $_SESSION["csrf_token"] . '">
    <div class="modal-body">
        <div class="row">
            <div class="col-md-6" style="border-right: 1px solid #eee;">
                <div class="form-group">
                    <label class="control-label">Invoices Module Status</label>
                    <select class="form-control" name="status">
                        <option value="2" ' . ($status === 2 ? "selected" : "") . '>Active</option>
                        <option value="1" ' . ($status === 1 ? "selected" : "") . '>Passive</option>
                    </select>
                </div>
                <hr />
                <div class="form-group">
                    <label class="control-label">Invoice ID Prefix</label>
                    <input type="text" class="form-control" name="invoice_prefix" value="' . htmlspecialchars($settings["invoice_prefix"] ?? "INV-", ENT_QUOTES, 'UTF-8') . '" required>
                </div>
                <div class="form-group">
                    <label class="control-label">Company Billing Name</label>
                    <input type="text" class="form-control" name="invoice_company_name" value="' . htmlspecialchars($settings["invoice_company_name"] ?? "", ENT_QUOTES, 'UTF-8') . '" required>
                </div>
                <div class="form-group">
                    <label class="control-label">Company Logo (Optional)</label>
                    <input type="file" class="form-control" name="invoice_logo" accept="image/*">
                </div>
                ' . (!empty($settings["invoice_logo"]) ? '
                <div class="form-group">
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="remove_logo" value="1"> Remove current logo
                        </label>
                    </div>
                </div>
                ' : '') . '
                <div class="form-group">
                    <label class="control-label">Company Address / Details</label>
                    <textarea class="form-control" name="invoice_company_address" rows="4">' . htmlspecialchars($settings["invoice_company_address"] ?? "", ENT_QUOTES, 'UTF-8') . '</textarea>
                </div>
                <div class="form-group">
                    <label class="control-label">Invoice Item Description</label>
                    <input type="text" class="form-control" name="invoice_item_description" value="' . htmlspecialchars($settings["invoice_item_description"] ?? "Deposit to account balance via {method_name}", ENT_QUOTES, 'UTF-8') . '" required>
                    <p class="help-block" style="font-size: 11px; margin-top: 5px;">Placeholders: <code>{method_name}</code>, <code>{payment_id}</code>, <code>{amount}</code>, <code>{currency}</code></p>
                </div>
            </div>
            <div class="col-md-6">
                <label class="control-label" style="display:block; margin-bottom: 10px;">Live Invoice Preview</label>
                <div class="invoice-preview-container" style="background: #f8f9fa; padding: 10px; border: 1px solid #ccc; border-radius: 4px; max-height: 440px; overflow-y: auto;">
                    <div class="invoice-box-preview" style="max-width: 100%; padding: 15px; border: 1px solid #eee; box-shadow: 0 0 5px rgba(0,0,0,.05); background: #fff; color: #555; font-family: \'Helvetica Neue\', Helvetica, Arial, sans-serif;">
                        <table style="width: 100%; border-collapse: collapse; line-height: 1.4;">
                            <tr class="top">
                                <td colspan="2" style="padding: 4px; vertical-align: top; padding-bottom: 10px;">
                                    <table style="width: 100%; border-collapse: collapse;">
                                         <tr>
                                             <td class="title" style="padding: 0; vertical-align: middle;">
                                                 <div style="display: flex; align-items: center; gap: 10px;">
                                                     <img id="preview-logo-img" src="' . (!empty($settings["invoice_logo"]) ? site_url($settings["invoice_logo"]) : '') . '" style="max-height: 40px; display: ' . (!empty($settings["invoice_logo"]) ? 'inline-block' : 'none') . ';">
                                                     <span id="preview-company-name" style="font-size: 20px; font-weight: bold; color: #333;">' . htmlspecialchars($settings["invoice_company_name"] ?: "Company Name", ENT_QUOTES, 'UTF-8') . '</span>
                                                 </div>
                                             </td>
                                            <td style="font-size: 11px; text-align: right; padding: 0; line-height: 1.2;">
                                                Invoice #: <span id="preview-invoice-num">INV-123</span><br>
                                                Date: ' . date("Y-m-d") . '<br>
                                                Status: <strong style="color: #28a745;">PAID</strong>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr class="information">
                                <td colspan="2" style="padding: 4px; vertical-align: top; padding-bottom: 15px;">
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <tr>
                                            <td style="width: 50%; font-size: 11px; padding: 0; line-height: 1.3;">
                                                <strong>Vendor:</strong><br>
                                                <span id="preview-vendor-name">Company Name</span><br>
                                                <span id="preview-vendor-address" style="white-space: pre-wrap;">Address details</span>
                                            </td>
                                            <td style="width: 50%; font-size: 11px; text-align: right; padding: 0; line-height: 1.3;">
                                                <strong>Billed To:</strong><br>
                                                John Doe<br>
                                                Company: <span id="preview-client-company">Optional Company</span><br>
                                                Username: clientusername<br>
                                                Email: client@example.com
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr class="heading" style="background: #eee; font-weight: bold;">
                                <td style="padding: 3px; font-size: 11px;">Item</td>
                                <td style="padding: 3px; font-size: 11px; text-align: right;">Price</td>
                            </tr>
                            <tr class="item last" style="border-bottom: none;">
                                <td id="preview-item-desc" style="font-size: 11px; padding: 3px; max-width: 200px; word-break: break-all;">Deposit to account balance via Credit Card</td>
                                <td style="font-size: 11px; padding: 3px; text-align: right; white-space: nowrap;">100.00 USD</td>
                            </tr>
                            <tr class="total">
                                <td style="padding: 3px;"></td>
                                <td style="border-top: 2px solid #eee; font-weight: bold; font-size: 12px; text-align: right; padding: 3px; padding-top: 5px; white-space: nowrap;">Total: 100.00 USD</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save Settings</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>

<script>
$(document).ready(function() {
    // Add modal-lg to make dialog wider on load
    $("#modalSize").addClass("modal-lg");

    function updateInvoicePreview() {
        var prefix = $(\'input[name="invoice_prefix"]\').val() || "";
        var name = $(\'input[name="invoice_company_name"]\').val() || "";
        var address = $(\'textarea[name="invoice_company_address"]\').val() || "";
        var itemDescPattern = $(\'input[name="invoice_item_description"]\').val() || "Deposit to account balance via {method_name}";

        function escapeHtml(text) {
            return text
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/\'/g, "&#039;");
        }

        $("#preview-company-name").text(name ? name : "Company Name");
        $("#preview-vendor-name").text(name ? name : "Company Name");
        $("#preview-invoice-num").text(prefix + "123");
        $("#preview-vendor-address").html(escapeHtml(address).replace(/\\n/g, "<br>"));

        var previewItem = itemDescPattern
            .replace(/{method_name}/g, "Credit Card")
            .replace(/{payment_id}/g, "123")
            .replace(/{amount}/g, "100.00")
            .replace(/{currency}/g, "USD");

        $("#preview-item-desc").text(previewItem);
    }

    // Bind real-time input change events
    $(\'input[name="invoice_prefix"], input[name="invoice_company_name"], textarea[name="invoice_company_address"], input[name="invoice_item_description"]\').on("input change", updateInvoicePreview);

    $(\'input[name="invoice_logo"]\').on("change", function() {
        var file = this.files[0];
        if (file) {
            var reader = new FileReader();
            reader.onload = function(e) {
                $("#preview-logo-img").attr("src", e.target.result).show();
            };
            reader.readAsDataURL(file);
        }
    });

    $(\'input[name="remove_logo"]\').on("change", function() {
        if ($(this).is(":checked")) {
            $("#preview-logo-img").hide();
        } else {
            var file = $(\'input[name="invoice_logo"]\')[0].files[0];
            if (file) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    $("#preview-logo-img").attr("src", e.target.result).show();
                };
                reader.readAsDataURL(file);
            } else {
                var origLogo = "' . (!empty($settings["invoice_logo"]) ? site_url($settings["invoice_logo"]) : '') . '";
                if (origLogo) {
                    $("#preview-logo-img").attr("src", origLogo).show();
                } else {
                    $("#preview-logo-img").hide();
                }
            }
        }
    });

    // Clean up modal-lg styling when modal is closed
    $("#modalDiv").on("hidden.bs.modal.invoice-cleanup", function () {
        $("#modalSize").removeClass("modal-lg");
        $("#modalDiv").off("hidden.bs.modal.invoice-cleanup");
    });

    // Run initial preview population
    updateInvoicePreview();
});
</script>';

echo json_encode(["content" => $return, "title" => "Payment Invoices Setup"]);
