<?php
// Client invoice fetcher
if ($_SESSION["neira_userlogin"] != 1) {
    header("Location:" . site_url("auth"));
    exit();
}

$invoiceModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 11 LIMIT 1");
$invoiceModuleQuery->execute();
$invoiceModule = $invoiceModuleQuery->fetch(PDO::FETCH_ASSOC);
if (!$invoiceModule || (int)$invoiceModule["status"] !== 2) {
    require PATH . '/core/temp/404.php';
    exit();
}

$paymentId = (int)route(1);
$stmt = $conn->prepare("SELECT payments.*, payment_methods.method_name FROM payments
    INNER JOIN payment_methods ON payment_methods.id = payments.payment_method
    WHERE payments.payment_id = :id AND payments.client_id = :cid LIMIT 1");
$stmt->execute(["id" => $paymentId, "cid" => $user["client_id"]]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment || (int)$payment["payment_status"] !== 3) {
    require PATH . '/core/temp/404.php';
    exit();
}

// Render invoice HTML directly and exit to prevent index.php from attempting to render missing template file
$prefix = $settings["invoice_prefix"] ?? "INV-";
$c_name = $settings["invoice_company_name"] ?: $settings["site_name"];
$c_address = $settings["invoice_company_address"] ?: "Billing Department";

$item_desc_pattern = $settings["invoice_item_description"] ?: "Deposit to account balance via {method_name}";
$item_description = strtr($item_desc_pattern, [
    "{method_name}" => $payment["method_name"],
    "{payment_id}" => $payment["payment_id"],
    "{amount}" => number_format($payment["payment_amount"], 2),
    "{currency}" => $payment["payment_currency"] ?: "USD",
]);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice #<?= $prefix . $payment["payment_id"] ?></title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #555; line-height: 1.6; padding: 30px; }
        .invoice-box { max-width: 800px; margin: auto; padding: 30px; border: 1px solid #eee; box-shadow: 0 0 10px rgba(0, 0, 0, .15); font-size: 16px; background: #fff; }
        .invoice-box table { width: 100%; line-height: inherit; text-align: left; border-collapse: collapse; }
        .invoice-box table td { padding: 5px; vertical-align: top; }
        .invoice-box table tr td:nth-child(2) { text-align: right; }
        .invoice-box table tr.top table td { padding-bottom: 20px; }
        .invoice-box table tr.top table td.title { font-size: 45px; line-height: 45px; color: #333; font-weight: bold; }
        .invoice-box table tr.information table td { padding-bottom: 40px; }
        .invoice-box table tr.heading td { background: #eee; border-bottom: 1px solid #ddd; font-weight: bold; }
        .invoice-box table tr.details td { padding-bottom: 20px; }
        .invoice-box table tr.item td { border-bottom: 1px solid #eee; }
        .invoice-box table tr.item.last td { border-bottom: none; }
        .invoice-box table tr.total td:nth-child(2) { border-top: 2px solid #eee; font-weight: bold; }
        .print-btn { display: block; width: 100px; margin: 20px auto; padding: 10px; background: #007bff; color: #fff; text-align: center; text-decoration: none; border-radius: 5px; font-weight: bold; }
        @media print { .print-btn { display: none; } .invoice-box { border: none; box-shadow: none; } }
    </style>
</head>
<body>
    <div class="invoice-box">
        <table>
            <tr class="top">
                <td colspan="2">
                    <table>
                        <tr>
                            <td class="title" style="vertical-align: middle;">
                                <div style="display: flex; align-items: center; gap: 15px;">
                                    <?php if (!empty($settings["invoice_logo"])): ?>
                                        <img src="<?= site_url($settings["invoice_logo"]) ?>" style="max-height: 55px; max-width: 250px; object-fit: contain;">
                                    <?php endif; ?>
                                    <span><?= htmlspecialchars($c_name) ?></span>
                                </div>
                            </td>
                            <td>
                                Invoice #: <?= $prefix . $payment["payment_id"] ?><br>
                                Date: <?= date("Y-m-d", strtotime($payment["payment_create_date"])) ?><br>
                                Status: <strong style="color: #28a745;">PAID</strong>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr class="information">
                <td colspan="2">
                    <table>
                        <tr>
                            <td>
                                <strong>Vendor:</strong><br>
                                <?= htmlspecialchars($c_name) ?><br>
                                <?= nl2br(htmlspecialchars($c_address)) ?>
                            </td>
                            <td>
                                <strong>Billed To:</strong><br>
                                <?php
                                $billed_name = trim($user["first_name"] . ' ' . $user["last_name"]);
                                if (strcasecmp($billed_name, 'admin account') !== 0 && strcasecmp($billed_name, 'user account') !== 0 && !empty($billed_name)):
                                ?>
                                    <?= htmlspecialchars($billed_name) ?><br>
                                <?php endif; ?>
                                <?php if (!empty($user["company"])): ?>
                                    Company: <?= htmlspecialchars($user["company"]) ?><br>
                                <?php endif; ?>
                                Username: <?= htmlspecialchars($user["username"]) ?><br>
                                Email: <?= htmlspecialchars($user["email"]) ?>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr class="heading">
                <td>Item</td>
                <td>Price</td>
            </tr>
            <tr class="item last">
                <td><?= htmlspecialchars($item_description) ?></td>
                <td><?= number_format($payment["payment_amount"], 2) ?> <?= htmlspecialchars($payment["payment_currency"] ?: "USD") ?></td>
            </tr>
            <tr class="total">
                <td></td>
                <td>Total: <?= number_format($payment["payment_amount"], 2) ?> <?= htmlspecialchars($payment["payment_currency"] ?: "USD") ?></td>
            </tr>
        </table>
    </div>
    <a href="javascript:window.print()" class="print-btn">Print Invoice</a>
</body>
</html>
<?php
exit(); // prevent Twig renderer from trying to load missing template page
