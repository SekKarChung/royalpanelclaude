<?php
$title .= "Use Coupon";

if ($_SESSION["neira_userlogin"] != 1 || $user["client_type"] == 1) {
    Header("Location:" . site_url("logout"));
    exit();
}
// Same verification gate as placing an order: a coupon credits the wallet.
if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
    header("Location:" . site_url("verify/sms"));
    exit();
} elseif ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
    header("Location:" . site_url("verify/mail"));
    exit();
}
require_once __DIR__ . "/../../lib/coupon_helpers.php";

if (!route(1)) {
    if ($_POST) {
        // CSRF Token Validation
        if (
            !isset($_POST["csrf_token"]) ||
            !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
        ) {
            $error = 1;
            $errorText =
                "Invalid security token. Please refresh the page and try again.";
        } else {
            foreach ($_POST as $key => $value) {
                $_SESSION["data"][$key] = $value;
            }

            $kuponadi = coupon_clean_code($_POST["kuponadi"] ?? "");

            if (empty($kuponadi)) {
                $error = 1;
                $errorText = "Please fill in all fields.";
            } else {
                $varmi = $conn->prepare(
                    "SELECT count(*) as toplam FROM kuponlar WHERE kuponadi = ?",
                );
                $varmi->execute([$kuponadi]);
                $count = $varmi->fetch(PDO::FETCH_ASSOC);

                if ($count["toplam"] > 0) {
                    $conn->beginTransaction();
                    try {
                        // Lock the coupon row to prevent concurrent overspend
                        $kuponal = $conn->prepare(
                            "SELECT * FROM kuponlar WHERE kuponadi = ? FOR UPDATE",
                        );
                        $kuponal->execute([$kuponadi]);
                        $kuponal = $kuponal->fetch(PDO::FETCH_ASSOC);

                        $blockReason = $kuponal ? coupon_block_reason($kuponal) : "Coupon not found.";
                        if ($blockReason !== null) {
                            $conn->rollBack();
                            $error = 1;
                            $errorText = $blockReason;
                        } else {
                            // Check if user already used this coupon (inside transaction)
                            $kullanmismi = $conn->prepare(
                                "SELECT * FROM kupon_kullananlar WHERE uye_id=:uye_id and kuponadi =:kuponadi",
                            );
                            $kullanmismi->execute([
                                "uye_id" => $user["client_id"],
                                "kuponadi" => $kuponal["kuponadi"],
                            ]);
                            $kullanmismi = $kullanmismi->fetch(PDO::FETCH_ASSOC);

                            if ($kullanmismi) {
                                $conn->rollBack();
                                $error = 1;
                                $errorText = "You have already used this coupon.";
                            } else {
                                $uyebakiye = $conn->prepare(
                                    "SELECT balance FROM clients WHERE client_id=:client_id FOR UPDATE",
                                );
                                $uyebakiye->execute([
                                    "client_id" => $user["client_id"],
                                ]);
                                $uyebakiye = $uyebakiye->fetch(PDO::FETCH_ASSOC);

                                $bakiyeguncelle = $conn->prepare(
                                    "UPDATE clients SET balance=balance+:amount WHERE client_id=:c_id ",
                                );
                                $bakiyeguncelle->execute([
                                    "c_id" => $user["client_id"],
                                    "amount" => $kuponal["tutar"],
                                ]);

                                // Conditional decrement: only decrement if adet > 0 (race-safe)
                                $adetdusur = $conn->prepare(
                                    "UPDATE kuponlar SET adet=adet-1 WHERE id=:kupon_id AND adet > 0 ",
                                );
                                $adetdusur->execute(["kupon_id" => $kuponal["id"]]);

                                if ($adetdusur->rowCount() === 0) {
                                    $conn->rollBack();
                                    $error = 1;
                                    $errorText = "This coupon has been depleted.";
                                } else {
                                    $kullanildi = $conn->prepare(
                                        "insert into kupon_kullananlar SET uye_id=:uye_id,kuponadi=:kuponadi,tutar=:tutar ",
                                    );
                                    $kullanildi->execute([
                                        "uye_id" => $user["client_id"],
                                        "kuponadi" => $kuponal["kuponadi"],
                                        "tutar" => $kuponal["tutar"],
                                    ]);
                                    $conn->prepare(
                                        "INSERT INTO client_report SET client_id=:c, action=:a, report_ip=:ip, report_date=NOW()",
                                    )->execute([
                                        "c" => $user["client_id"],
                                        "a" => "Coupon " . $kuponal["kuponadi"] . " redeemed: +" . $kuponal["tutar"] . " balance",
                                        "ip" => GetIP(),
                                    ]);
                                    $conn->commit();

                                    $success = 1;
                                    $successText =
                                        "Coupon amount has been added to your balance. Thank you.";
                                }
                            }
                        }
                    } catch (\Exception $e) {
                        if ($conn->inTransaction()) {
                            $conn->rollBack();
                        }
                        $error = 1;
                        // uq_kupon_user_code: one redemption per client per coupon.
                        $errorText = ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062)
                            ? "You have already used this coupon."
                            : "An error occurred. Please try again.";
                    }
                } else {
                    $error = 1;
                    $errorText = "Coupon not found.";
                }
            }
        } // end POST else
    } // end if POST
} elseif (route(1) && preg_replace("/[^a-zA-Z]/", "", route(1))) {
    header("Location:" . site_url("404"));
}
