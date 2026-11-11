<?php
require_once __DIR__ . "/../../lib/transfer_amounts.php";

if ((int) ($settings["enable_transfer_funds"] ?? 1) !== 2) {
    header("Location: " . site_url(""));
    exit();
}

$success_msg = $_SESSION["success_msg"];
unset($_SESSION["success_msg"]);

$error_msg = $_SESSION["error_msg"];
unset($_SESSION["error_msg"]);

$title .= $languageArray["transferfunds.title"];
if ($_SESSION["neira_userlogin"] != 1 || $user["client_type"] == 1) {
    Header("Location:" . site_url("logout"));
        exit();
}

if ($_SESSION["neira_userlogin"] == 1):
    if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
        header("Location:" . site_url("verify/sms"));
        exit();
    }
    if ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
        header("Location:" . site_url("verify/mail"));
        exit();
    }
endif;

$client = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
$client->execute(["id" => $_SESSION["neira_userid"]]);
$client = $client->fetchAll(PDO::FETCH_ASSOC);
$client = $client[0];

if ($_POST && $_POST["username"]) {
    // CSRF Token Validation
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $error = 1;
        $errorText =
            "Invalid security token. Please refresh the page and try again.";
    } else {
        foreach ($_POST as $key => $value):
            $_SESSION["data"][$key] = $value;
        endforeach;

        $receiver_username = $_POST["username"];
        $amountRaw = trim((string) ($_POST["amount"] ?? ""));
        // Plain decimal only, at most 2 decimals; rejects 1e3, 0x1A, INF, negatives.
        $amount = preg_match('/^\d{1,9}(\.\d{1,2})?$/', $amountRaw) ? $amountRaw : "";

        $fees = $conn->prepare("SELECT fundstransfer_fees FROM settings");
        $fees->execute([]);
        $fees = $fees->fetchAll(PDO::FETCH_ASSOC);
        $fees = $fees[0]["fundstransfer_fees"];

        if (!is_numeric($amount) or !($amount > 0)) {
            $error = 1;
            $errorText = $languageArray["transferfunds.bank.amountNotNumeric"];
        } elseif ((float) $amount <= 0) {
            $error = 1;
            $errorText = $languageArray["transferfunds.bank.amountNotNumeric"];
        } else {
            $receiver = $conn->prepare(
                "SELECT * FROM clients WHERE username=:username && client_id !=:id && client_type != 1",
            );
            $receiver->execute([
                "username" => $receiver_username,
                "id" => $_SESSION["neira_userid"],
            ]);
            $receiver = $receiver->fetchAll(PDO::FETCH_ASSOC);
            $receiver = $receiver[0] ?? null;
            $receiver_id = $receiver["client_id"] ?? null;

            if ($receiver_id === null) {
                $error = 1;
                $errorText =
                    $languageArray["transferfunds.bank.usernameNotFound"];
            } else {
                if (!is_numeric($fees) || !preg_match('/^\d{1,3}(?:\.\d{1,8})?$/', (string) $fees)
                    || bccomp((string) $fees, '100', 8) > 0) {
                    $error = 1;
                    $errorText = 'Transfer fee configuration is invalid.';
                } else {
                $net = bcdiv(bcmul($amount, bcsub('100', (string) $fees, 8), 10), '100', 10);
                $afterFees = bcadd($net, '0.005', 2);

                // Wrap transfer in transaction with FOR UPDATE to prevent
                // race conditions (balance loophole)
                try {
                    $conn->beginTransaction();

                    // A consistent lock order prevents opposing transfers deadlocking.
                    $ids = [(int) $client['client_id'], (int) $receiver_id];
                    sort($ids, SORT_NUMERIC);
                    $lock = $conn->prepare('SELECT * FROM clients WHERE client_id=:id FOR UPDATE');
                    $locked = [];
                    foreach ($ids as $id) {
                        $lock->execute(['id' => $id]);
                        $locked[$id] = $lock->fetch(PDO::FETCH_ASSOC);
                    }
                    $freshSender = $locked[(int) $client['client_id']] ?? null;
                    $freshReceiver = $locked[(int) $receiver_id] ?? null;
                    if (!$freshSender || !$freshReceiver || (int) $freshSender['client_type'] === 1
                        || (int) $freshReceiver['client_type'] === 1
                        || ((int) $settings['sms_verify'] === 2 && (int) $freshSender['sms_verify'] !== 2)
                        || ((int) $settings['mail_verify'] === 2 && (int) $freshSender['mail_verify'] !== 2)
                        || bccomp($afterFees, '0', 2) <= 0
                        || !transferBalanceCovers((string) $freshSender['balance'], $amount)) {
                        throw new RuntimeException('Transfer is unavailable.');
                    }

                    // Reject an identical transfer repeated within 15 seconds (double click or retry).
                    $recent = $conn->prepare(
                        "SELECT 1 FROM payments
                          WHERE client_id = :cid AND payment_method = 17 AND payment_amount = :neg
                            AND payment_note = :note AND payment_create_date > :since
                          LIMIT 1",
                    );
                    $recent->execute([
                        "cid" => (int) $client["client_id"],
                        "neg" => "-" . $amount,
                        "note" => "Transfer funds to " . $receiver_username,
                        "since" => date("Y-m-d H:i:s", time() - 15),
                    ]);
                    if ($recent->fetchColumn()) {
                        throw new RuntimeException("Duplicate transfer.");
                    }

                    // Deduct from sender
                    $exec = $conn->prepare(
                        "UPDATE clients SET balance = balance - :amount WHERE client_id = :id",
                    );
                    $exec->execute([
                        "amount" => $amount,
                        "id" => $client["client_id"],
                    ]);

                    // Credit receiver
                    $exec = $conn->prepare(
                        "UPDATE clients SET balance = balance + :afterFees WHERE client_id = :id",
                    );
                    $exec->execute([
                        "afterFees" => $afterFees,
                        "id" => $receiver_id,
                    ]);

                    // Sender payment record
                    $insert = $conn->prepare(
                        "INSERT INTO payments SET payment_status=:status, payment_mode=:mode, payment_amount=:amount, payment_bank=:bank, payment_method=:method, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, payment_create_date=:date2, client_id=:client_id, client_balance=:balance",
                    );
                    $insert = $insert->execute([
                        "status" => 3,
                        "delivery" => 1,
                        "bank" => 0,
                        "mode" => "Manuel",
                        "amount" => bcsub('0', $amount, 2),
                        "method" => 17,
                        "note" => "Transfer funds to " . $receiver_username,
                        "date" => date("Y-m-d H:i:s"),
                        "date2" => date("Y-m-d H:i:s"),
                        "balance" => $freshSender["balance"],
                        "client_id" => $client["client_id"],
                    ]);

                    // Receiver payment record
                    $insert2 = $conn->prepare(
                        "INSERT INTO payments SET payment_status=:status, payment_mode=:mode, payment_amount=:amount, payment_bank=:bank, payment_method=:method, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, payment_create_date=:date2, client_id=:client_id, client_balance=:balance",
                    );
                    $insert2 = $insert2->execute([
                        "status" => 3,
                        "delivery" => 1,
                        "bank" => 0,
                        "mode" => "Manuel",
                        "amount" => $afterFees,
                        "method" => 17,
                        "note" =>
                            "Transfered funds from " . $client["username"],
                        "date" => date("Y-m-d H:i:s"),
                        "date2" => date("Y-m-d H:i:s"),
                        "balance" => $freshReceiver["balance"],
                        "client_id" => $receiver["client_id"],
                    ]);

                    $conn
                        ->prepare(
                            "INSERT INTO client_report SET client_id=:cid, action=:act, report_ip=:ip, report_date=:dt",
                        )
                        ->execute([
                            "cid" => $client["client_id"],
                            "act" =>
                                "Transferred " .
                                $afterFees .
                                " to " .
                                $receiver_username,
                            "ip" => GetIP(),
                            "dt" => date("Y-m-d H:i:s"),
                        ]);

                    $conn->prepare('INSERT INTO client_report SET client_id=:cid, action=:act, report_ip=:ip, report_date=:dt')
                        ->execute(['cid' => $receiver_id, 'act' => 'Received transfer from ' . $client['username'], 'ip' => GetIP(), 'dt' => date('Y-m-d H:i:s')]);
                    $conn->commit();
                    try {
                    sendMail([
                        "subject" => "Funds received",
                        "body" =>
                            "Hello " .
                            $receiver_username .
                            ", " .
                            $client["username"] .
                            " Transfered $" .
                            $afterFees .
                            " to your wallet.  " .
                            site_url("login"),
                        "mail" => $receiver["email"],
                    ]);

                    } catch (Throwable $e) {
                        Logger::error('Transfer notification failed', ['exception_class' => get_class($e)], 'error');
                    }

                    $success = 1;
                    $successText = str_replace(
                        "{name}",
                        $receiver_username,
                        $languageArray["transferfunds.bank.done"],
                    );
                    $_SESSION["success_msg"] = $successText;
                    header("Location:" . site_url("transferfunds"));
                    exit();
                } catch (Throwable $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    $error = 1;
                    if ($e instanceof RuntimeException && $e->getMessage() === "Duplicate transfer.") {
                        $errorText = "This transfer was already submitted. Check your payment history before trying again.";
                    } elseif ($e instanceof RuntimeException && $e->getMessage() === "Transfer is unavailable.") {
                        $errorText =
                            $languageArray["transferfunds.bank.enoughBalance"] ??
                            "Transaction failed. Please try again.";
                    } else {
                        error_log("[transferfunds] unexpected failure: " . $e->getMessage());
                        $errorText = "Transaction failed. Please try again later.";
                    }
                }
                }
            }
        }
    } // end CSRF else
}

if ($payment_url):
    echo '<script>setTimeout(function(){window.location="' .
        $payment_url .
        '"},1000)</script>';
endif;
