<?php

if (empty($user["access"]["payments"]) || !$user["access"]["payments"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

// Receipt files are never served by the web server. Legacy files remain
// available only through this authorization gate until migration is complete.
if ((string) route(2) === 'receipt') {
    $id = filter_var(route(3), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id || empty($_SESSION['neira_adminlogin'])
        || ((int) ($settings['otp'] ?? 1) === 2 && ($_SESSION['otp_verified'] ?? false) !== true)) {
        http_response_code(403); exit('Forbidden');
    }
    $stmt = $conn->prepare('SELECT payment_note, payment_extra FROM payments WHERE payment_id=:id');
    $stmt->execute(['id' => $id]);
    $receiptRow = $stmt->fetch(PDO::FETCH_ASSOC);
    $noteData = json_decode((string) ($receiptRow['payment_note'] ?? ''), true);
    $extraData = json_decode((string) ($receiptRow['payment_extra'] ?? ''), true);
    $metadata = array_replace(is_array($extraData) ? $extraData : [], is_array($noteData) ? $noteData : []);
    $image = $metadata['image'] ?? '';
    $root = PATH . '/private/bank_receipts';
    if (is_string($image) && preg_match('~^assets/images/bank_payments/([^/]+)$~', $image, $matches)) {
        $root = PATH . '/assets/images/bank_payments';
        $image = $matches[1];
    }
    $realRoot = realpath($root);
    $path = is_string($image) && preg_match('/\A[a-zA-Z0-9._-]+\z/', $image) && $realRoot !== false
        ? realpath($realRoot . DIRECTORY_SEPARATOR . $image) : false;
    if (!$path || !is_file($path) || strncmp($path, $realRoot . DIRECTORY_SEPARATOR, strlen($realRoot . DIRECTORY_SEPARATOR)) !== 0) {
        http_response_code(404); exit('Receipt not found');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        http_response_code(404); exit('Receipt not found');
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="receipt-' . (int) $id . '"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path); exit();
}

if (!route(2)):
    $route[2] = "online";
endif;

// Initialize safe defaults to prevent undefined variable warnings
$success = 0;
$error = 0;
$successText = "";
$errorText = "";
$referrer = "";
$search = "";
$search_link = "";
$search_word = "";
$search_where = "username";

if (
    isset($_SESSION["client"], $_SESSION["client"]["data"]) &&
    is_array($_SESSION["client"]["data"])
):
    $data = $_SESSION["client"]["data"];
    // SAFE: Only extract explicitly allowed keys, not arbitrary $$key injection
    $allowedSessionKeys = ["payment_amount", "payment_method", "successText", "errorText"];
    foreach ($allowedSessionKeys as $key) {
        if (isset($data[$key])) {
            $$key = $data[$key];
        }
    }
    unset($_SESSION["client"]);
endif;

if (route(3) && is_numeric(route(3))):
    $page = route(3);
else:
    $page = 1;
endif;

function searchStatu($statu)
{
    switch ($statu) {
        case "completed":
            $statu = 3;
            break;
        case "pending":
            $statu = 1;
            break;
        case "canceled":
            $statu = 2;
            break;
        case "expired":
            $statu = 4;
            break;
    }

    return $statu;
}

function paymentStatu($statu)
{
    switch ($statu) {
        case 3:
            $statu = "done";
            break;
        case 1:
            $statu = "waiting";
            break;
        case 2:
            $statu = "canceled";
            break;
        case 4:
            $statu = "expired";
            break;
    }

    return $statu;
}

function paymentsRequirePostAndCsrf(): void
{
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(405);
        echo json_encode(["t" => "error", "m" => "Method not allowed.", "s" => "error"]);
        exit();
    }
    $submitted = (string) ($_POST["csrf_token"] ?? "");
    $expected = (string) ($_SESSION["csrf_token"] ?? "");
    if ($submitted === "" || $expected === "" || !hash_equals($expected, $submitted)) {
        http_response_code(403);
        echo json_encode(["t" => "error", "m" => "Invalid security token. Refresh the page and try again.", "s" => "error"]);
        exit();
    }
}

if ($_POST):
    paymentsRequirePostAndCsrf();
    if (route(2) == "edit-bank"):
        $id = route(3);
        $payment = $conn->prepare(
            "SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payment_id=:id ",
        );
        $payment->execute(["id" => $id]);
        $payment = $payment->fetch(PDO::FETCH_ASSOC);
        $bank = $_POST["bank"] ?? null;
        $status = $_POST["status"] ?? null;
        $note = (string) ($_POST["note"] ?? "");
        $bankMetadata = json_decode((string) ($payment["payment_note"] ?? ""), true);
        if (is_array($bankMetadata)) {
            $bankMetadata['admin_note'] = $note;
            $note = json_encode($bankMetadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        if (
            (int) $payment["payment_status"] === 3 ||
            (int) $payment["payment_delivery"] === 2
        ):
            $error = 1;
            $errorText = "Completed or delivered payments cannot be edited";
            $icon = "error";
            // Call referral commission for bank payment confirmation
        elseif ((int) $payment["payment_status"] === 4):
            $error = 1;
            $errorText = "Expired payments cannot be edited";
            $icon = "error";
        elseif (empty($bank)):
            $error = 1;
            $errorText = "Bank cannot be empty";
            $icon = "error";
        elseif (
            !countRow([
                "table" => "bank_accounts",
                "where" => ["id" => (int) $bank],
            ])
        ):
            $error = 1;
            $errorText = "Selected bank account not found";
            $icon = "error";
        elseif (empty($status) && $payment["payment_delivery"] == 1):
            $error = 1;
            $errorText = "Payment status cannot be empty";
            $icon = "error";
        else:
            if ($status == "3" && $payment["payment_delivery"] == 1):
                $conn->beginTransaction();
                // Lock the row and re-assert the pending state before crediting:
                // two concurrent confirm requests must not credit twice.
                $claim = $conn->prepare(
                    "SELECT payment_id FROM payments
                      WHERE payment_id=:id AND payment_status=1 AND payment_delivery=1
                      FOR UPDATE"
                );
                $claim->execute(["id" => $id]);
                if (!$claim->fetchColumn()) {
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Payment was already processed.";
                    $icon = "error";
                } else {
                $updateStmt = $conn->prepare(
                    "UPDATE payments SET payment_status=:status, payment_bank=:bank, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, client_balance=:balance WHERE payment_id=:id AND payment_status=1 AND payment_delivery=1",
                );
                $updateOk =
                    $updateStmt->execute([
                        "id" => $id,
                        "status" => 3,
                        "delivery" => 2,
                        "bank" => $bank,
                        "note" => $note,
                        "date" => date("Y-m-d H:i:s"),
                        "balance" => $payment["balance"],
                    ]) && $updateStmt->rowCount() === 1;
                $update2 = $conn->prepare(
                    "UPDATE clients SET balance = balance + :amount WHERE client_id = :id",
                );
                $balanceOk = $updateOk && $update2->execute([
                    "id" => $payment["client_id"],
                    "amount" => $payment["payment_amount"],
                ]);
                if ($balanceOk):
                    $newPaymentId = (int) $id;
                    $bonusApplied = 0.0;

                    // Admin Audit Log entry
                    $auditStmt = $conn->prepare("
                        INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                        VALUES (:aid, 'confirm_payment', :detail, :ip)
                    ");
                    $auditStmt->execute([
                        "aid" => (int)$_SESSION["neira_userid"],
                        "detail" => "Credited client ID #{$payment['client_id']} amount {$payment['payment_amount']} via confirmed bank payment ID #{$id}",
                        "ip" => GetIP()
                    ]);
                    @file_put_contents(PATH . "/logs/audit_debug.log", date('[Y-m-d H:i:s]') . " AUDIT: confirm_payment by admin=" . ((int)$_SESSION["neira_userid"]) . " payment=#{$id} amount={$payment['payment_amount']}\n", FILE_APPEND);
                    if (
                        !empty($_POST["apply_bonus"]) &&
                        (float) $payment["payment_amount"] > 0
                    ) {
                        $bonusInfo = paymentResolveBonus(
                            $conn,
                            7,
                            (float) $payment["payment_amount"],
                        );
                        if ($bonusInfo["amount"] > 0) {
                            $balanceAfterMain =
                                (float) $payment["balance"] +
                                (float) $payment["payment_amount"];
                            paymentRecordBonus(
                                $conn,
                                $newPaymentId,
                                (int) $payment["client_id"],
                                $bonusInfo["amount"],
                                "Bank",
                                $payment["payment_ip"] ?: GetIP(),
                                $balanceAfterMain,
                            );
                            $bonusApplied = $bonusInfo["amount"];
                        }
                    }
                    $conn->commit();
                    if ((float) $payment["payment_amount"] > 0) {
                        referralCommission($payment, $payment["payment_amount"], 7, (int) $payment["payment_id"]);
                    }
                    $error = 1;
                    $errorText =
                        "Transaction successful" .
                        ($bonusApplied > 0
                            ? " (bonus: +" .
                                number_format($bonusApplied, 2) .
                                ")"
                            : "");
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
                }
            else:
                if (!$status):
                    $status = $payment["payment_status"];
                endif;
                $update = $conn->prepare(
                    "UPDATE payments SET payment_status=:status, payment_bank=:bank, payment_note=:note, payment_update_date=:date WHERE payment_id=:id ",
                );
                $update = $update->execute([
                    "id" => $id,
                    "status" => $status,
                    "bank" => $bank,
                    "note" => $note,
                    "date" => date("Y-m-d H:i:s"),
                ]);
                if ($update):
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
        endif;
        echo json_encode([
            "t" => ($icon === "success" ? "success" : "error"),
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer,
        ]);
    elseif (route(2) == "new-bank"):
        $bank = $_POST["bank"] ?? null;
        $amount = $_POST["amount"] ?? null;
        $username = trim($_POST["username"] ?? "");
        $note = $_POST["note"] ?? "";
        if (empty($bank)):
            $error = 1;
            $errorText = "Bank cannot be empty";
            $icon = "error";
        elseif (
            !countRow([
                "table" => "bank_accounts",
                "where" => ["id" => (int) $bank],
            ])
        ):
            $error = 1;
            $errorText = "Selected bank account not found";
            $icon = "error";
        elseif (empty($amount)):
            $error = 1;
            $errorText = "Amount cannot be empty";
            $icon = "error";
        elseif (!is_numeric($amount)):
            $error = 1;
            $errorText = "The amount must be a numeric value.";
            $icon = "error";
        elseif (
            !countRow([
                "table" => "clients",
                "where" => ["username" => $username],
            ])
        ):
            $error = 1;
            $errorText = "User not found";
            $icon = "error";
        else:
            $user = $conn->prepare(
                "SELECT * FROM clients WHERE username=:username ",
            );
            $user->execute(["username" => $username]);
            $user = $user->fetch(PDO::FETCH_ASSOC);
            $payment_ip = $user["login_ip"] ?: $_SERVER["REMOTE_ADDR"];

            // Idempotency check — prevent duplicate submissions
            $idempotencyKey = (string) ($_POST["idempotency_key"] ?? "");
            if ($idempotencyKey === "" || empty($_SESSION["payment_idempotency_keys"][$idempotencyKey])) {
                $error = 1;
                $errorText = "Duplicate submission detected. Refresh the page and try again.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => ""]);
                exit();
            }
            unset($_SESSION["payment_idempotency_keys"][$idempotencyKey]);
            // Purge expired idempotency keys (older than 1 hour)
            if (!empty($_SESSION["payment_idempotency_keys"])) {
                $now = time();
                foreach ($_SESSION["payment_idempotency_keys"] as $k => $ts) {
                    if ($now - $ts > 3600) { unset($_SESSION["payment_idempotency_keys"][$k]); }
                }
            }

            $conn->beginTransaction();
            $insert = $conn->prepare(
                "INSERT INTO payments SET payment_status=:status, payment_mode=:mode, payment_amount=:amount, payment_bank=:bank, payment_method=:method, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, payment_create_date=:date2, client_id=:client_id, client_balance=:balance, payment_ip=:ip ",
            );
            $insert = $insert->execute([
                "status" => 3,
                "delivery" => 2,
                "bank" => $bank,
                "mode" => "Manual",
                "amount" => $amount,
                "method" => 7,
                "note" => $note,
                "date" => date("Y-m-d H:i:s"),
                "date2" => date("Y-m-d H:i:s"),
                "balance" => $user["balance"],
                "client_id" => $user["client_id"],
                "ip" => $payment_ip,
            ]);
            $update2 = $conn->prepare(
                "UPDATE clients SET balance = balance + :credit WHERE client_id = :id",
            );
            $update2 = $update2->execute([
                "id" => $user["client_id"],
                "credit" => $amount,
            ]);
            if ($update2 && $insert):
                $newPaymentId = (int) $conn->lastInsertId();
                $bonusApplied = 0.0;

                // Admin Audit Log entry
                $auditStmt = $conn->prepare("
                    INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                    VALUES (:aid, 'create_payment_credit', :detail, :ip)
                ");
                $auditStmt->execute([
                    "aid" => (int)$_SESSION["neira_userid"],
                    "detail" => "Manually credited client ID #{$user['client_id']} amount {$amount} via new payment entry",
                    "ip" => GetIP()
                ]);
                @file_put_contents(PATH . "/logs/audit_debug.log", date('[Y-m-d H:i:s]') . " AUDIT: create_payment_credit by admin=" . ((int)$_SESSION["neira_userid"]) . " amount={$amount}\n", FILE_APPEND);
                if (!empty($_POST["apply_bonus"]) && (float) $amount > 0) {
                    $bonusInfo = paymentResolveBonus($conn, 7, (float) $amount);
                    if ($bonusInfo["amount"] > 0) {
                        $balanceAfterMain =
                            (float) $user["balance"] + (float) $amount;
                        paymentRecordBonus(
                            $conn,
                            $newPaymentId,
                            (int) $user["client_id"],
                            $bonusInfo["amount"],
                            "Bank",
                            $payment_ip,
                            $balanceAfterMain,
                        );
                        $bonusApplied = $bonusInfo["amount"];
                    }
                }
                $conn->commit();
                if ((float) $amount > 0) {
                    referralCommission($user, $amount, 7);
                }
                $error = 1;
                $errorText =
                    "Transaction successful" .
                    ($bonusApplied > 0
                        ? " (bonus: +" . number_format($bonusApplied, 2) . ")"
                        : "");
                $icon = "success";
                $referrer = site_url("admin/payments/bank");
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;
        endif;
        echo json_encode([
            "t" => ($icon === "success" ? "success" : "error"),
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer,
        ]);
    elseif (route(2) == "new-online"):
        $method = $_POST["method"] ?? null;
        $amount = $_POST["amount"] ?? null;
        $username = trim($_POST["username"] ?? "");
        $note = $_POST["note"] ?? "";
        if (!isset($method) || $method === ""):
            $error = 1;
            $errorText = "Payment method cannot be empty";
            $icon = "error";
        elseif (
            (int) $method > 0 &&
            !countRow([
                "table" => "payment_methods",
                "where" => ["id" => (int) $method],
            ])
        ):
            $error = 1;
            $errorText = "Selected payment method not found";
            $icon = "error";
        elseif (empty($amount)):
            $error = 1;
            $errorText = "Amount cannot be empty";
            $icon = "error";
        elseif (!is_numeric($amount)):
            $error = 1;
            $errorText = "The amount must be a numeric value.";
            $icon = "error";
        elseif (
            !countRow([
                "table" => "clients",
                "where" => ["username" => $username],
            ])
        ):
            $error = 1;
            $errorText = "User not found";
            $icon = "error";
        else:
            $user = $conn->prepare(
                "SELECT * FROM clients WHERE username=:username ",
            );
            $user->execute(["username" => $username]);
            $user = $user->fetch(PDO::FETCH_ASSOC);

            $payment_ip = $user["login_ip"] ?: $_SERVER["REMOTE_ADDR"];
            $risk_check = $conn->prepare(
                "SELECT COUNT(*) as count FROM payments WHERE payment_ip = :ip AND payment_create_date >= NOW() - INTERVAL 1 DAY",
            );
            $risk_check->execute(["ip" => $payment_ip]);
            $payment_count = $risk_check->fetch(PDO::FETCH_ASSOC)["count"];
            $fraud_risk = $payment_count >= 5 ? 1 : 0;

            // Idempotency check — prevent duplicate submissions
            $idempotencyKey = (string) ($_POST["idempotency_key"] ?? "");
            if ($idempotencyKey === "" || empty($_SESSION["payment_idempotency_keys"][$idempotencyKey])) {
                $error = 1;
                $errorText = "Duplicate submission detected. Refresh the page and try again.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => ""]);
                exit();
            }
            unset($_SESSION["payment_idempotency_keys"][$idempotencyKey]);
            // Purge expired idempotency keys (older than 1 hour)
            if (!empty($_SESSION["payment_idempotency_keys"])) {
                $now = time();
                foreach ($_SESSION["payment_idempotency_keys"] as $k => $ts) {
                    if ($now - $ts > 3600) { unset($_SESSION["payment_idempotency_keys"][$k]); }
                }
            }

            $conn->beginTransaction();
            $insert = $conn->prepare(
                "INSERT INTO payments SET payment_status=:status, payment_mode=:mode, payment_amount=:amount, payment_method=:method, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, payment_create_date=:date2, client_id=:client_id, client_balance=:balance, payment_ip=:ip, fraud_risk=:fraud_risk ",
            );

            $insert = $insert->execute([
                "status" => 3,
                "delivery" => 2,
                "mode" => "Manual",
                "amount" => $amount,
                "method" => $method,
                "note" => $note,
                "date" => date("Y-m-d H:i:s"),
                "date2" => date("Y-m-d H:i:s"),
                "balance" => $user["balance"],
                "client_id" => $user["client_id"],
                "ip" => $payment_ip,
                "fraud_risk" => $fraud_risk,
            ]);
            $update2 = $conn->prepare(
                "UPDATE clients SET balance = balance + :credit WHERE client_id = :id",
            );
            $update2 = $update2->execute([
                "id" => $user["client_id"],
                "credit" => $amount,
            ]);
            if ($update2 && $insert):
                $newPaymentId = (int) $conn->lastInsertId();
                $bonusApplied = 0.0;
                if (
                    !empty($_POST["apply_bonus"]) &&
                    (float) $amount > 0 &&
                    (int) $method > 0
                ) {
                    $bonusInfo = paymentResolveBonus(
                        $conn,
                        (int) $method,
                        (float) $amount,
                    );
                    if ($bonusInfo["amount"] > 0) {
                        $methodNameForBonus = "Unknown";
                        $mStmt = $conn->prepare(
                            "SELECT method_name FROM payment_methods WHERE id = :mid LIMIT 1",
                        );
                        $mStmt->execute(["mid" => (int) $method]);
                        $mRow = $mStmt->fetch(PDO::FETCH_ASSOC);
                        if ($mRow) {
                            $methodNameForBonus = $mRow["method_name"];
                        }
                        $balanceAfterMain =
                            (float) $user["balance"] + (float) $amount;
                        paymentRecordBonus(
                            $conn,
                            $newPaymentId,
                            (int) $user["client_id"],
                            $bonusInfo["amount"],
                            $methodNameForBonus,
                            $payment_ip,
                            $balanceAfterMain,
                        );
                        $bonusApplied = $bonusInfo["amount"];
                    }
                }
                $conn->commit();
                if ($amount > 0) {
                    referralCommission($user, $amount, $method);
                }
                $error = 1;
                $errorText =
                    "Transaction successful" .
                    ($bonusApplied > 0
                        ? " (bonus: +" . number_format($bonusApplied, 2) . ")"
                        : "");
                $icon = "success";
                $referrer = site_url("admin/payments/online");
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;
        endif;
        echo json_encode([
            "t" => ($icon === "success" ? "success" : "error"),
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer,
        ]);
    elseif (route(2) == "complete-payment"):
        $id = (int) route(3);
        if ($id <= 0):
            $error = 1;
            $errorText = "Invalid payment ID";
            $icon = "error";
        else:
            $conn->beginTransaction();
            $payStmt = $conn->prepare(
                "SELECT payments.*, clients.balance AS current_balance, clients.referral, payment_methods.method_name
                 FROM payments
                 INNER JOIN clients ON clients.client_id = payments.client_id
                 LEFT JOIN payment_methods ON payment_methods.id = payments.payment_method
                 WHERE payments.payment_id = :id
                 FOR UPDATE",
            );
            $payStmt->execute(["id" => $id]);
            $payment = $payStmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment):
                $conn->rollBack();
                $error = 1;
                $errorText = "Payment not found";
                $icon = "error";
            elseif (
                (int) $payment["payment_status"] === 3 ||
                (int) $payment["payment_delivery"] === 2
            ):
                $conn->rollBack();
                $error = 1;
                $errorText =
                    "Payment already completed or delivered — no changes made";
                $icon = "error";
            elseif ((int) $payment["payment_status"] !== 1):
                $conn->rollBack();
                $error = 1;
                $errorText =
                    "Only pending payments can be completed (current status: " .
                    (int) $payment["payment_status"] .
                    ")";
                $icon = "error";
            else:
                $admin_note = trim($_POST["admin_note"] ?? "");
                $amountToCredit = (float) $payment["payment_amount"];

                $bonusStmt = $conn->prepare(
                    "SELECT bonus_amount, bonus_type FROM payments_bonus
                     WHERE bonus_method = :method AND bonus_from <= :amount
                     ORDER BY bonus_from DESC LIMIT 1",
                );
                $bonusStmt->execute([
                    "method" => (int) $payment["payment_method"],
                    "amount" => $amountToCredit,
                ]);
                $bonusRow = $bonusStmt->fetch(PDO::FETCH_ASSOC);
                $bonusAmount = 0.0;
                $applyBonus = !empty($_POST["apply_bonus"]);
                if ($applyBonus && $bonusRow) {
                    $bonusAmount =
                        (int) $bonusRow["bonus_type"] === 1
                            ? (float) $bonusRow["bonus_amount"]
                            : round(
                                ($amountToCredit *
                                    (float) $bonusRow["bonus_amount"]) /
                                    100,
                                2,
                            );
                    $bonusAmount = max(0.0, $bonusAmount);
                }
                $totalCredit = round($amountToCredit + $bonusAmount, 2);

                $updatePayment = $conn->prepare(
                    "UPDATE payments SET
                     payment_status = 3,
                     payment_delivery = 2,
                     payment_bonus_amount = 0.00,
                     client_balance = :balance_before,
                     payment_update_date = :now,
                     payment_note = CONCAT(IFNULL(payment_note,''), :note_suffix)
                     WHERE payment_id = :id",
                );
                $noteSuffix =
                    "\n[Admin Manual Complete] " .
                    ($admin_note !== "" ? $admin_note : "No reason provided") .
                    " by admin " .
                    (int) $user["id"] .
                    " at " .
                    date("Y-m-d H:i:s");
                $updatePayment->execute([
                    "balance_before" => (float) $payment["current_balance"],
                    "now" => date("Y-m-d H:i:s"),
                    "note_suffix" => $noteSuffix,
                    "id" => $id,
                ]);

                $updateClient = $conn->prepare(
                    "UPDATE clients SET balance = balance + :credit WHERE client_id = :cid",
                );
                $updateClient->execute([
                    "credit" => $amountToCredit,
                    "cid" => (int) $payment["client_id"],
                ]);

                if ($bonusAmount > 0) {
                    paymentRecordBonus(
                        $conn,
                        $id,
                        (int) $payment["client_id"],
                        (float) $bonusAmount,
                        $payment["method_name"] ?? "Unknown",
                        $payment["payment_ip"] ?? GetIP(),
                        (float) $payment["current_balance"] + $amountToCredit,
                    );
                }

                if ($updatePayment && $updateClient):
                    $conn->commit();
                    referralCommission(
                        $payment,
                        $amountToCredit,
                        (int) $payment["payment_method"],
                        (int) $payment["payment_id"],
                    );
                    $error = 1;
                    $errorText =
                        "Payment #" .
                        $id .
                        " completed successfully. Credited: " .
                        number_format($totalCredit, 2) .
                        ($bonusAmount > 0
                            ? " (includes " .
                                number_format($bonusAmount, 2) .
                                " bonus)"
                            : "");
                    $icon = "success";
                    $referrer = site_url("admin/payments/online");
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Failed to complete payment — database error";
                    $icon = "error";
                endif;
            endif;
        endif;
        echo json_encode([
            "t" => ($icon === "success" ? "success" : "error"),
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer ?? "",
        ]);
    elseif (route(2) == "edit-online"):
        $id = route(3);
        $payment = $conn->prepare(
            "SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payment_id=:id ",
        );
        $payment->execute(["id" => $id]);
        $payment = $payment->fetch(PDO::FETCH_ASSOC);
        $method = $_POST["method"] ?? null;
        $note = $_POST["note"] ?? "";

        if (!$payment):
            $error = 1;
            $errorText = "Payment not found";
            $icon = "error";
        elseif (
            $payment["payment_mode"] === "Otomatik" ||
            $payment["payment_mode"] === "Automatic"
        ):
            $error = 1;
            $errorText = "Automatic mode payments cannot be edited";
            $icon = "error";
        elseif ((int) $payment["payment_status"] === 3):
            $error = 1;
            $errorText = "Completed payments cannot be edited";
            $icon = "error";
        elseif ((int) $payment["payment_status"] === 4):
            $error = 1;
            $errorText = "Expired payments cannot be edited";
            $icon = "error";
        elseif (!isset($method) || $method === ""):
            $error = 1;
            $errorText = "Payment method cannot be empty";
            $icon = "error";
        elseif (
            (int) $method > 0 &&
            !countRow([
                "table" => "payment_methods",
                "where" => ["id" => (int) $method],
            ])
        ):
            $error = 1;
            $errorText = "Selected payment method not found";
            $icon = "error";
        else:
            $conn->beginTransaction();
            $update = $conn->prepare(
                "UPDATE payments SET  payment_method=:method, payment_note=:note, payment_update_date=:date2 WHERE payment_id=:id ",
            );
            $update = $update->execute([
                "method" => $method,
                "note" => $note,
                "date2" => date("Y-m-d H:i:s"),
                "id" => $id,
            ]);
            if ($update):
                $conn->commit();
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
                $referrer = site_url("admin/payments/online");
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;
        endif;
        echo json_encode([
            "t" => ($icon === "success" ? "success" : "error"),
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer,
        ]);
    endif;
endif;

if (route(2) == "bank"):
    // Get counts for filters
    $bank_counts_raw = $conn
        ->query(
            "SELECT payment_bank, COUNT(payment_id) as count FROM payments WHERE payment_method = 7 GROUP BY payment_bank",
        )
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $status_counts_raw = $conn
        ->query(
            "SELECT payment_status, COUNT(payment_id) as count FROM payments WHERE payment_method = 7 GROUP BY payment_status",
        )
        ->fetchAll(PDO::FETCH_KEY_PAIR);

    $banks_from_db = $conn
        ->query("SELECT id, bank_name FROM bank_accounts")
        ->fetchAll(PDO::FETCH_ASSOC);
    $all_banks = [];
    foreach ($banks_from_db as $b) {
        $all_banks[$b["id"]] = $b["bank_name"];
    }

    $status_list = [
        "1" => "Pending",
        "2" => "Canceled",
        "3" => "Completed",
        "4" => "Expired",
    ];

    $where_clauses = ["payments.payment_method = 7"];
    $query_params = [];

    if (isset($_GET["bank"]) && $_GET["bank"] !== "") {
        $where_clauses[] = "payments.payment_bank = :bank";
        $query_params["bank"] = $_GET["bank"];
    }
    if (isset($_GET["status"]) && $_GET["status"] !== "") {
        $where_clauses[] = "payments.payment_status = :status";
        $query_params["status"] = $_GET["status"];
    }

    $search_word = $_GET["search"] ?? "";
    $search_where = $_GET["search_type"] ?? "username";
    $allowedBankSearchFields = [
        "username",
        "payment_id",
        "payment_note",
        "payment_ip",
    ];
    if (!in_array($search_where, $allowedBankSearchFields, true)) {
        $search_where = "username";
    }
    if (!empty($search_word)) {
        if ($search_where == "username") {
            $clients = $conn->prepare(
                "SELECT client_id FROM clients WHERE username LIKE :search",
            );
            $clients->execute(["search" => "%" . $search_word . "%"]);
            $client_ids = $clients->fetchAll(PDO::FETCH_COLUMN);
            $id_list = !empty($client_ids)
                ? implode(",", array_map("intval", $client_ids))
                : "0";
            $where_clauses[] = "payments.client_id IN (" . $id_list . ")";
        } elseif ($search_where == "payment_note") {
            $where_clauses[] =
                "(payments.payment_note LIKE :search_word OR payments.payment_gateway_txn_id LIKE :search_word OR payments.payment_extra LIKE :search_word)";
            $query_params["search_word"] = "%" . $search_word . "%";
        } else {
            $where_clauses[] =
                "payments." . $search_where . " LIKE :search_word";
            $query_params["search_word"] = "%" . $search_word . "%";
        }
    }

    $search = "WHERE " . implode(" AND ", $where_clauses);

    $count_query = "SELECT COUNT(payments.payment_id) FROM payments INNER JOIN clients ON clients.client_id = payments.client_id $search";
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->execute($query_params);
    $count = $count_stmt->fetchColumn();

    $sort_by_allowed = [
        "payment_id",
        "payment_create_date",
        "payment_update_date",
    ];
    $sort_by = in_array($_GET["sort"] ?? "", $sort_by_allowed)
        ? $_GET["sort"]
        : "payment_id";
    $sort_dir_allowed = ["asc", "desc"];
    $sort_dir = in_array(strtolower($_GET["dir"] ?? ""), $sort_dir_allowed)
        ? strtolower($_GET["dir"])
        : "desc";
    $order_by = "ORDER BY $sort_by $sort_dir";

    $to = 50;
    $pageCount = ceil($count / $to);
    if ($page > $pageCount):
        $page = 1;
    endif;
    $where_limit = $page * $to - $to;
    $paginationArr = [
        "count" => $pageCount,
        "current" => $page,
        "next" => $page + 1,
        "previous" => $page - 1,
    ];

    $payments_query = "SELECT payments.*, bank_accounts.bank_name, clients.username
                       FROM payments
                       LEFT JOIN bank_accounts ON bank_accounts.id=payments.payment_bank
                       INNER JOIN clients ON clients.client_id=payments.client_id
                       $search $order_by LIMIT $where_limit,$to";
    $payments_stmt = $conn->prepare($payments_query);
    $payments_stmt->execute($query_params);
    $payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);

    $link_params = $_GET;
    unset($link_params["url"]);
    $search_link = "";
    if (!empty($link_params)) {
        $search_link = "?" . http_build_query($link_params);
    }

    require admin_view("payments_bank");

    // Get counts for filters
    // NULL or other modes count as Manual

    // Build WHERE clause

    // Handle search

    // Count total results

    // Sorting
    // A common practice to remove the routing parameter
    // Ensure Fee and Child panel appear if they have records
    // Already decoded by index.php (Task 1)
elseif (route(2) == "referral"):
    $titleAdmin = "Referral Payouts";
    $access = $user["access"]["payments"];
    if ($access):
        // Payout Approval
        if (route(3) == "approve" && isset($_POST["id"])):
            // Require POST + CSRF
            if ($_SERVER["REQUEST_METHOD"] !== "POST") {
                http_response_code(405);
                exit();
            }
            $submittedToken = (string) ($_POST["csrf_token"] ?? "");
            $expectedToken = (string) ($_SESSION["csrf_token"] ?? "");
            if ($submittedToken === "" || $expectedToken === "" || !hash_equals($expectedToken, $submittedToken)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF security token.";
                header("Location:" . site_url("admin/payments/referral"));
                exit();
            }
            $payoutId = (int)$_POST["id"];

            $conn->beginTransaction();
            try {
                // Fetch payout
                $payoutStmt = $conn->prepare("SELECT * FROM referral_payouts WHERE id = :id AND status = 'pending' FOR UPDATE");
                $payoutStmt->execute(["id" => $payoutId]);
                $payout = $payoutStmt->fetch(PDO::FETCH_ASSOC);

                if ($payout) {
                    // Check if client has sufficient balance to deduct
                    $clientStmt = $conn->prepare("SELECT balance FROM clients WHERE client_id = :cid FOR UPDATE");
                    $clientStmt->execute(["cid" => $payout["client_id"]]);
                    $client = $clientStmt->fetch(PDO::FETCH_ASSOC);

                    if ($client && (float)$client["balance"] >= (float)$payout["amount"]) {
                        // Deduct from client balance
                        $deduct = $conn->prepare("UPDATE clients SET balance = balance - :amount WHERE client_id = :cid");
                        $deduct->execute(["amount" => $payout["amount"], "cid" => $payout["client_id"]]);

                        // Mark payout as completed
                        $complete = $conn->prepare("UPDATE referral_payouts SET status = 'completed', paid_at = NOW() WHERE id = :id");
                        $complete->execute(["id" => $payoutId]);

                        $conn->commit();
                        $_SESSION["client"]["data"]["success"] = 1;
                        $_SESSION["client"]["data"]["successText"] = "Payout approved and funds deducted from client balance.";
                    } else {
                        $conn->rollBack();
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Client has insufficient account balance to complete this payout.";
                    }
                } else {
                    $conn->rollBack();
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Payout request not found or already processed.";
                }
            } catch (Exception $e) {
                $conn->rollBack();
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Error processing payout: " . $e->getMessage();
            }
            header("Location:" . site_url("admin/payments/referral"));
            exit();
        endif;

        // Payout Rejection
        if (route(3) == "reject" && isset($_POST["id"])):
            // Require POST + CSRF
            if ($_SERVER["REQUEST_METHOD"] !== "POST") {
                http_response_code(405);
                exit();
            }
            $submittedToken = (string) ($_POST["csrf_token"] ?? "");
            $expectedToken = (string) ($_SESSION["csrf_token"] ?? "");
            if ($submittedToken === "" || $expectedToken === "" || !hash_equals($expectedToken, $submittedToken)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF security token.";
                header("Location:" . site_url("admin/payments/referral"));
                exit();
            }
            $payoutId = (int)$_POST["id"];

            $update = $conn->prepare("UPDATE referral_payouts SET status = 'rejected' WHERE id = :id AND status = 'pending'");
            $update->execute(["id" => $payoutId]);

            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Payout request rejected.";
            header("Location:" . site_url("admin/payments/referral"));
            exit();
        endif;

        // Fetch payouts list
        $payoutsList = $conn->query("
            SELECT rp.*, c.username
            FROM referral_payouts rp
            INNER JOIN clients c ON c.client_id = rp.client_id
            ORDER BY rp.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    endif;
    require admin_view("payments_referral");
    exit();

elseif (route(2) == "online"):
    $method_counts_raw = $conn
        ->query(
            "SELECT payment_method, COUNT(payment_id) as count FROM payments GROUP BY payment_method",
        )
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $status_counts_raw = $conn
        ->query(
            "SELECT payment_status, COUNT(payment_id) as count FROM payments GROUP BY payment_status",
        )
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $fraud_risk_counts_raw = $conn
        ->query(
            "SELECT fraud_risk, COUNT(payment_id) as count FROM payments GROUP BY fraud_risk",
        )
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $mode_counts_raw_unprocessed = $conn
        ->query(
            "SELECT payment_mode, COUNT(payment_id) as count FROM payments GROUP BY payment_mode",
        )
        ->fetchAll(PDO::FETCH_KEY_PAIR);

    $mode_counts_raw = ["Otomatik" => 0, "Manuel" => 0];
    if (is_array($mode_counts_raw_unprocessed)) {
        foreach ($mode_counts_raw_unprocessed as $mode => $count) {
            if ($mode === "Otomatik") {
                $mode_counts_raw["Otomatik"] += $count;
            } elseif ($mode === "Manual" || $mode === "Manuel") {
                $mode_counts_raw["Manuel"] += $count;
            } else {
                $mode_counts_raw["Manuel"] += $count;
            }
        }
    }

    $methods_from_db = $conn
        ->query("SELECT id, method_name FROM payment_methods")
        ->fetchAll(PDO::FETCH_ASSOC);
    $all_methods = [];
    foreach ($methods_from_db as $m) {
        $all_methods[$m["id"]] = $m["method_name"];
    }
    $all_methods["0"] = "Bonus";
    $all_methods["-1"] = "Free";
    if (!isset($all_methods["-2"]) && isset($method_counts_raw[-2])) {
        $all_methods["-2"] = "Fee";
    }
    if (!isset($all_methods["-3"]) && isset($method_counts_raw[-3])) {
        $all_methods["-3"] = "Child panel";
    }

    $status_list = [
        "1" => "Pending",
        "2" => "Canceled",
        "3" => "Completed",
        "4" => "Expired",
    ];
    $fraud_risk_list = ["0" => "Low", "1" => "High"];

    $where_clauses = [];
    $query_params = [];

    if (isset($_GET["method"]) && $_GET["method"] !== "") {
        $where_clauses[] = "payments.payment_method = :method";
        $query_params["method"] = $_GET["method"];
    }
    if (isset($_GET["status"]) && $_GET["status"] !== "") {
        $where_clauses[] = "payments.payment_status = :status";
        $query_params["status"] = $_GET["status"];
    }
    if (isset($_GET["fraud"]) && $_GET["fraud"] !== "") {
        $where_clauses[] = "payments.fraud_risk = :fraud";
        $query_params["fraud"] = $_GET["fraud"];
    }
    if (isset($_GET["mode"]) && $_GET["mode"] !== "") {
        if ($_GET["mode"] === "Manuel" || $_GET["mode"] === "Manual") {
            $where_clauses[] =
                "(payments.payment_mode IS NULL OR payments.payment_mode != 'Otomatik')";
        } else {
            $where_clauses[] = "payments.payment_mode = :mode";
            $query_params["mode"] = $_GET["mode"];
        }
    }

    $search_word = $_GET["search"] ?? "";
    $search_where = $_GET["search_type"] ?? "username";
    $allowedPaymentSearchFields = [
        "username",
        "payment_id",
        "payment_code",
        "payment_note",
        "payment_ip",
    ];
    if (!in_array($search_where, $allowedPaymentSearchFields, true)) {
        $search_where = "username";
    }
    if (!empty($search_word)) {
        if ($search_where == "username") {
            $clients = $conn->prepare(
                "SELECT client_id FROM clients WHERE username LIKE :search",
            );
            $clients->execute(["search" => "%" . $search_word . "%"]);
            $client_ids = $clients->fetchAll(PDO::FETCH_COLUMN);
            $id_list = !empty($client_ids)
                ? implode(",", array_map("intval", $client_ids))
                : "0";
            $where_clauses[] = "payments.client_id IN (" . $id_list . ")";
        } elseif ($search_where == "payment_note") {
            $where_clauses[] =
                "(payments.payment_note LIKE :search_word OR payments.payment_gateway_txn_id LIKE :search_word OR payments.payment_extra LIKE :search_word)";
            $query_params["search_word"] = "%" . $search_word . "%";
        } else {
            $where_clauses[] =
                "payments." . $search_where . " LIKE :search_word";
            $query_params["search_word"] = "%" . $search_word . "%";
        }
    }

    $search = !empty($where_clauses)
        ? "WHERE " . implode(" AND ", $where_clauses)
        : "";

    $count_query = "SELECT COUNT(payments.payment_id) FROM payments INNER JOIN clients ON clients.client_id = payments.client_id $search";
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->execute($query_params);
    $count = $count_stmt->fetchColumn();

    $sort_by_allowed = [
        "payment_id",
        "payment_create_date",
        "payment_update_date",
    ];
    $sort_by = in_array($_GET["sort"] ?? "", $sort_by_allowed)
        ? $_GET["sort"]
        : "payment_id";
    $sort_dir_allowed = ["asc", "desc"];
    $sort_dir = in_array(strtolower($_GET["dir"] ?? ""), $sort_dir_allowed)
        ? strtolower($_GET["dir"])
        : "desc";
    $order_by = "ORDER BY $sort_by $sort_dir";

    $to = 50;
    $pageCount = ceil($count / $to);
    if ($page > $pageCount):
        $page = 1;
    endif;
    $where_limit = $page * $to - $to;
    $paginationArr = [
        "count" => $pageCount,
        "current" => $page,
        "next" => $page + 1,
        "previous" => $page - 1,
    ];

    $payments_query = "SELECT payments.*, payment_methods.method_name, clients.username
                       FROM payments
                       LEFT JOIN payment_methods ON payment_methods.id = payments.payment_method
                       INNER JOIN clients ON clients.client_id = payments.client_id
                       $search $order_by LIMIT $where_limit,$to";
    $payments_stmt = $conn->prepare($payments_query);
    $payments_stmt->execute($query_params);
    $payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);

    $link_params = $_GET;
    unset($link_params["url"]);
    $search_link = "";
    if (!empty($link_params)) {
        $search_link = "?" . http_build_query($link_params);
    }

    require admin_view("payments");
endif;
