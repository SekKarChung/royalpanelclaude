<?php

$title = "";
  //unset($_SESSION["kashier_code"]);

$title .= $languageArray["addfunds.title"];

if( $_SESSION["neira_userlogin"] != 1  || (int) $user["client_type"] === 1  ){
    Header("Location:".site_url('logout'));
    exit();
}

if((int) $settings["sms_verify"] === 2 && (int) $user["sms_verify"] !== 2){
    header("Location:".site_url('verify/sms'));
    exit();
}
if((int) $settings["mail_verify"] === 2 && (int) $user["mail_verify"] !== 2 ){
    header("Location:".site_url('verify/mail'));
    exit();
}


$payment_url = null;

// Clear persisted add funds amount on non-POST requests (e.g., currency change/page reload)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_SESSION['data']['payment_amount'])) {
        unset($_SESSION['data']['payment_amount']);
    }
}

if(isset($_SESSION["khalti_code"]) && $_SESSION["khalti_code"]){
    $khalti_code = $_SESSION["khalti_code"];
    unset($_SESSION["khalti_code"]);
}

// Gateway handler map — IDs mapped to initiator handler files
$gatewayHandlers = [
    1 => 'paytr.php',
    2 => 'paytr_havale.php',
    3 => 'paywant.php',
    4 => 'shopier.php',
    5 => 'shoplemo.php',
    6 => 'coinpayments.php',
    9 => '2checkout.php',
    10 => 'cardlink.php',
    11 => 'paypal.php',
    12 => 'paytm.php',
    13 => 'weepay.php',
    14 => 'paytmqr.php',
    20 => 'opay.php',
    22 => 'webmoney.php',
    23 => 'kashier.php',
    24 => 'coinbase.php',
    26 => 'stripe.php',
    27 => 'thawani.php',
    28 => 'youcan.php',
    29 => 'esewa.php',
    30 => 'khalti.php',
    31 => 'flutterwave.php',
    35 => 'mollie.php',
    36 => 'mercadopago.php',
    38 => 'payumoney.php',
    40 => 'toyyibpay.php',
    41 => 'gbprimepay.php',
    42 => 'payeer.php',
    43 => 'senangpay.php',
    44 => 'billplz.php',
    45 => 'curlec.php',
    46 => 'fiuu.php',
];

// Add a gateway ID only after its initiator and callback fixtures pass.
// Billplz and ToyyibPay remain unavailable for new payments until their
// signed callbacks and immutable settlement snapshots pass integration tests.
$certifiedGatewayIds = [26, 43, 45];

// Required non-empty `method_extras` columns per certified handler. A gateway
// that is missing credentials is silently omitted from the client-facing list,
// never rendered as a broken/erroring payment option.
$gatewayCredentialRequirements = [
    26 => ['stripe_publishable_key', 'stripe_secret_key', 'stripe_webhooks_secret'],
    40 => ['secret_key', 'category_code'],
    43 => ['merchant_id', 'secret_key'],
    44 => ['api_key', 'collection_id', 'x_signature'],
    45 => ['api_key', 'secret'],
    46 => ['merchant_id', 'verify_key', 'secret_key'],
];

$PaytmQR = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
$PaytmQR->execute(array("id" => 14));
$PaytmQR = $PaytmQR->fetch(PDO::FETCH_ASSOC);
$PaytmQRimg = json_decode($PaytmQR['method_extras'] ?? '{}', true);
$PaytmQRimage = $PaytmQRimg["merchant_key"] ?? '';

$stmt = $conn->prepare(
    'SELECT * FROM payment_methods
     WHERE method_type=2 AND COALESCE(method_visible, 1)=1
     ORDER BY method_line ASC'
);
$stmt->execute();
$paymentRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$accessRaw = $user['access'] ?? '{}';
$userAccess = is_array($accessRaw) ? $accessRaw : json_decode($accessRaw, true);
$allowed = isset($userAccess['allowed_payment_methods']) &&
    is_array($userAccess['allowed_payment_methods'])
    ? array_map('intval', $userAccess['allowed_payment_methods'])
    : null;

$paymentsById = [];
$methodList = [];

foreach ($paymentRows as $paymentRow) {
    $id = (int) $paymentRow['id'];
    if (!isset($gatewayHandlers[$id])) {
        continue;
    }
    // Only show certified gateways
    if (!in_array($id, $certifiedGatewayIds, true)) {
        continue;
    }
    // Only offer a gateway that is active and has every required credential
    // configured; skip (do not error) when any required column is empty.
    if ((int) ($paymentRow['method_type'] ?? 0) !== 2) {
        continue;
    }
    $rawExtras = $paymentRow['method_extras'] ?? [];
    $extras = is_array($rawExtras) ? $rawExtras : (json_decode((string) $rawExtras, true) ?: []);
    if (isset($gatewayCredentialRequirements[$id])) {
        $missingCredential = false;
        foreach ($gatewayCredentialRequirements[$id] as $requiredKey) {
            if (
                !isset($extras[$requiredKey]) ||
                trim((string) $extras[$requiredKey]) === ''
            ) {
                $missingCredential = true;
                break;
            }
        }
        if ($missingCredential) {
            continue;
        }
    }
    if ($allowed !== null && !in_array($id, $allowed, true)) {
        continue;
    }

    $paymentRow['_extras'] = $extras;
    $paymentsById[$id] = $paymentRow;
    $methodList[] = [
        'id' => $id,
        'method_name' => trim((string) ($extras['name'] ?? $paymentRow['method_name'])),
        'content' => (string) ($extras['content'] ?? ''),
        'min' => (float) $paymentRow['method_min'],
        'max' => (float) $paymentRow['method_max'],
        'fee' => is_numeric($extras['fee'] ?? null) ? (float) $extras['fee'] : 0.0,
    ];
}

if(isset($_POST["paytmqr_orderid"]) && $_POST["paytmqr_orderid"] !="" ){
    $paytmqr_orderid = $_POST["paytmqr_orderid"];
}

$payments = $conn->prepare(
    'SELECT payments.payment_id, payments.payment_create_date,
            payments.payment_amount, payments.payment_currency,
            payments.payment_status, payment_methods.method_name
     FROM payments
     INNER JOIN payment_methods ON payments.payment_method=payment_methods.id
     WHERE payments.client_id=:client_id
     ORDER BY payments.payment_id DESC
     LIMIT 10'
);
$payments->execute(['client_id' => $user['client_id']]);
$lastPaymentsList = $payments->fetchAll(PDO::FETCH_ASSOC);

$currSymbolMap = [];
$currs = $conn->query("SELECT name, symbol FROM currency")->fetchAll(PDO::FETCH_ASSOC);
foreach ($currs as $curr) {
    $currSymbolMap[$curr['name']] = $curr['symbol'];
}

foreach ($lastPaymentsList as $key => $pay) {
    $pay_curr = $pay['payment_currency'] ?: ($currency['name'] ?? 'USD');
    $symbol = $currSymbolMap[$pay_curr] ?? ($currency['symbol'] ?? '$');
    $lastPaymentsList[$key]['payment_formatted_amount'] = $symbol . ' ' . number_format($pay['payment_amount'], 2);
}

$bankPayment  = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
$bankPayment-> execute(array("id"=>7 ));
$bankPayment = $bankPayment->fetch(PDO::FETCH_ASSOC);

$bankPaymentsEnabled =
    !empty($bankPayment) &&
    (int) $bankPayment['method_type'] === 2 &&
    (int) ($bankPayment['method_visible'] ?? 1) === 1;

$bankList   = $conn->prepare("SELECT * FROM bank_accounts");
$bankList -> execute(array( ));
$bankList   = $bankList->fetchAll(PDO::FETCH_ASSOC);

if ($_POST && isset($_POST['payment_bank'])) {
    if (!$bankPaymentsEnabled) {
        http_response_code(404);
        exit();
    }

    // CSRF validation
    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])
    ) {
        $error = 1;
        $errorText = 'Invalid request token. Refresh the page and try again.';
    }

    // Validate bank account ID
    $bankId = filter_var($_POST['payment_bank'] ?? null, FILTER_VALIDATE_INT);
    if (!$error) {
        $bankStmt = $conn->prepare('SELECT id FROM bank_accounts WHERE id=:id');
        $bankStmt->execute(['id' => $bankId]);
        if (!$bankStmt->fetchColumn()) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.bank.account'];
        }
    }

    // Validate amount
    $bankAmount = null;
    if (!$error) {
        $bankAmount = paymentNormalizeAmount($_POST['payment_bank_amount'] ?? null);
        if ($bankAmount === null) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.bank.amount'];
        }
    }

    // Validate sender name
    $senderName = '';
    if (!$error) {
        $senderName = trim((string) ($_POST['payment_gonderen'] ?? ''));
        $senderLen = mb_strlen($senderName, 'UTF-8');
        if ($senderLen < 2 || $senderLen > 100) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.bank.sender'];
        }
    }

    // Validate and store uploaded file
    $storedRelativePath = null;
    if (!$error) {
        $upload = $_FILES['payment_bank_image'] ?? null;
        $allowedMimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        if (
            !$upload ||
            $upload['error'] !== UPLOAD_ERR_OK ||
            $upload['size'] <= 0 ||
            $upload['size'] > 5 * 1024 * 1024 ||
            !is_uploaded_file($upload['tmp_name'])
        ) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.bank.payment_bank_image'];
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($upload['tmp_name']);
            if (!isset($allowedMimeTypes[$mime])) {
                $error = 1;
                $errorText = $languageArray['error.addfunds.bank.payment_bank_image'];
            } else {
                $directory = PATH . '/private/bank_receipts';
                if (!is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }
                $filename = bin2hex(random_bytes(16)) . '.' . $allowedMimeTypes[$mime];
                $absolutePath = $directory . '/' . $filename;
                if (!move_uploaded_file($upload['tmp_name'], $absolutePath)) {
                    $error = 1;
                    $errorText = $languageArray['error.addfunds.bank.payment_bank_image'];
                } else {
                    @chmod($absolutePath, 0600);
                    $storedRelativePath = $filename;
                }
            }
        }
    }

    // Check rate limit
    if (!$error && open_bankpayment($user['client_id']) == 2) {
        $error = 1;
        $errorText = $languageArray['error.addfunds.bank.limit'];
    }

    // Create pending payment record
    if (!$error) {
        try {
            $baseCode = siteCurrencyCode();
            $bankBaseAmount = currencyConvertCodes($conn, (float)$bankAmount, (string)$currency['name'], $baseCode);
            $bankAmounts = paymentCalculateAmounts(number_format($bankBaseAmount, 2, '.', ''), 0.0);
            $pending = paymentCreatePending(
                $conn,
                $user,
                $bankPayment,
                $bankAmounts,
                $baseCode,
                $baseCode,
                1.0,
                'BANK-' . paymentGenerateCode(),
                [
                    'gateway' => 'bank',
                    'bank_id' => $bankId,
                    'sender_name' => $senderName,
                    'submitted_amount' => $bankAmount,
                    'submitted_currency' => (string)$currency['name'],
                    'image' => $storedRelativePath,
                ]
            );
        } catch (\Throwable $e) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.bank.fail'] ?? 'Payment processing failed. Please try again.';
            // Clean up orphaned upload
            if ($storedRelativePath !== null) {
                $absolutePath = PATH . '/private/bank_receipts/' . $storedRelativePath;
                if (is_file($absolutePath)) {
                    @unlink($absolutePath);
                }
            }
        }
    }

    // Clean up uploaded receipt if any later step failed
    if ($error && $storedRelativePath !== null) {
        $absolutePath = PATH . '/private/bank_receipts/' . $storedRelativePath;
        if (is_file($absolutePath)) {
            @unlink($absolutePath);
        }
    }

    if (!$error) {
        // Link to the bank account
        $conn->prepare('UPDATE payments SET payment_bank=:bank_id WHERE payment_id=:id')
             ->execute(['bank_id' => $bankId, 'id' => $pending['payment_id']]);

        unset($_SESSION['data']);
        $success = 1;
        $successText = $languageArray['error.addfunds.bank.success'];

        if ($settings['alert_newbankpayment'] == 2) {
            if ($settings['alert_type'] == 3) {
                $sendmail = 1;
                $sendsms = 1;
            } elseif ($settings['alert_type'] == 2) {
                $sendmail = 1;
                $sendsms = 0;
            } elseif ($settings['alert_type'] == 1) {
                $sendmail = 0;
                $sendsms = 1;
            }
            if ($sendsms) {
                SMSUser($settings['admin_telephone'], 'New bank payment request received. Request ID #' . $pending['payment_id'] . '.');
            }
            if ($sendmail) {
                sendMail([
                    'subject' => 'New Bank Payment Request',
                    'body' => 'A new bank payment request has been submitted. Request ID #' . $pending['payment_id'] . '.',
                    'mail' => $settings['admin_mail'],
                ]);
            }
        }
    }
}

// --- Online payment dispatch ---

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_type'])) {
    $_SESSION['data'] = $_POST;

    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])
    ) {
        $error = 1;
        $errorText = 'Invalid request token. Refresh the page and try again.';
    } else {
        $methodId = filter_var($_POST['payment_type'], FILTER_VALIDATE_INT);
        $requestedAmount = paymentNormalizeAmount($_POST['payment_amount'] ?? null);

        if ($methodId === false || !isset($paymentsById[$methodId])) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.online.method'];
        } elseif ($requestedAmount === null) {
            $error = 1;
            $errorText = $languageArray['error.addfunds.online.amount'];
        } else {
            $method = $paymentsById[$methodId];
            $extra = $method['_extras'];
            $amount = (float) $requestedAmount;
            $minimum = (float) $method['method_min'];
            $maximum = (float) $method['method_max'];
            try {
                $baseAmount = currencyConvertCodes($conn, $amount, (string)$currency['name'], siteCurrencyCode());
            } catch (Throwable $e) {
                $baseAmount = 0.0;
                $error = 1;
                $errorText = 'The selected currency cannot be converted. Please choose another currency.';
            }

            if (!$error && $baseAmount < $minimum) {
                $error = 1;
                $errorText = str_replace(
                    '{min}',
                    number_format($minimum, 2) . ' ' . abcus('id', $settings['site_currency'], 'symbol'),
                    $languageArray['error.addfunds.online.min']
                );
            } elseif (!$error && $maximum > 0 && $baseAmount > $maximum) {
                $error = 1;
                $errorText = str_replace(
                    '{max}',
                    number_format($maximum, 2) . ' ' . abcus('id', $settings['site_currency'], 'symbol'),
                    $languageArray['error.addfunds.online.max']
                );
            } elseif (!$error) {
                $feePercent = is_numeric($extra['fee'] ?? null) ? (float) $extra['fee'] : 0.0;
                $amounts = paymentCalculateAmounts($requestedAmount, $feePercent);
                $amount_fee = (float) $amounts['charged'];
                $method_id = $methodId;
                $paymentCode = paymentGenerateCode();

                $handler = __DIR__ . '/payment_handlers/' . $gatewayHandlers[$methodId];
                if (!is_file($handler)) {
                    $error = 1;
                    $errorText = $languageArray['error.addfunds.online.fail'];
                } else {
                    require $handler;
                }
            }
        }
    }
}

if (!empty($payment_url)) {
    unset($_SESSION['data']);
    header('Location: ' . $payment_url);
    exit();
}
