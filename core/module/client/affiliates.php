<?php

$title .= $languageArray["affiliates.title"];

if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
    Header("Location:".site_url('logout'));
    exit();
}



if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
        exit();
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail'));
        exit();
    }
    endif;

if( $settings["referral"] == 1  ){
  include 'themes/404.php';
  die();
}

$uye_id = (int)($user["client_id"] ?? 0);
$minimumPayout = max(0.0, (float)($settings["ref_min"] ?? 0));
$minimumPayoutDisplay = number_format($minimumPayout, 2, ".", "");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$payoutsQuery = $conn->prepare(
    "SELECT id, amount, status, payment_details, created_at, paid_at
     FROM referral_payouts
     WHERE client_id = :cid
     ORDER BY created_at DESC, id DESC",
);

$totalsQuery = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN status IN ('pending', 'completed') THEN amount ELSE 0 END), 0) AS committed_amount,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amount
     FROM referral_payouts
     WHERE client_id = :cid",
);

$loadAffiliateState = static function () use ($payoutsQuery, $totalsQuery, $uye_id, $user): array {
    $payoutsQuery->execute(["cid" => $uye_id]);
    $payoutsList = $payoutsQuery->fetchAll(PDO::FETCH_ASSOC);
    foreach ($payoutsList as &$payout) {
        $payout["amount_display"] = number_format((float)($payout["amount"] ?? 0), 2, ".", "");
    }
    unset($payout);

    $totalsQuery->execute(["cid" => $uye_id]);
    $totals = $totalsQuery->fetch(PDO::FETCH_ASSOC) ?: [];

    $committedAmount = max(0.0, (float)($totals["committed_amount"] ?? 0));
    $pendingAmount = max(0.0, (float)($totals["pending_amount"] ?? 0));
    $commissionAvailable = max(0.0, (float)($user["refchar"] ?? 0) - $committedAmount);
    $walletAvailable = max(0.0, (float)($user["balance"] ?? 0) - $pendingAmount);

    return [
        "payoutsList" => $payoutsList,
        "pendingAmount" => $pendingAmount,
        // Affiliate rewards are credited to the client wallet. Pending payouts
        // reserve wallet funds until an administrator approves or rejects them.
        "availableCommission" => min($commissionAvailable, $walletAvailable),
    ];
};

$affiliateState = $loadAffiliateState();
$payoutsList = $affiliateState["payoutsList"];
$pendingAmount = $affiliateState["pendingAmount"];
$availableCommission = $affiliateState["availableCommission"];
$availableCommissionDisplay = number_format($availableCommission, 2, ".", "");
$totalEarningsDisplay = number_format((float)($user["refchar"] ?? 0), 2, ".", "");

$error = false;
$success = false;
$errorText = "";
$successText = "";
$paymentDetails = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = (string)($_POST["csrf_token"] ?? "");
    $sessionToken = (string)($_SESSION["csrf_token"] ?? "");

    if ($submittedToken === "" || $sessionToken === "" || !hash_equals($sessionToken, $submittedToken)) {
        $error = true;
        $errorText = "Invalid security token. Please refresh the page and try again.";
    } else {
        $paymentDetails = trim((string)($_POST["payment_details"] ?? ""));

        if ($paymentDetails === "") {
            $error = true;
            $errorText = "Please enter your payment method details.";
        } elseif ((function_exists("mb_strlen") ? mb_strlen($paymentDetails) : strlen($paymentDetails)) > 2000) {
            $error = true;
            $errorText = "Payment method details must be 2,000 characters or fewer.";
        } else {
            $businessError = "";
            $conn->beginTransaction();
            try {
                // Lock the client row first. This serializes concurrent payout
                // requests for the same account before totals are recalculated.
                $lockStmt = $conn->prepare(
                    "SELECT balance, refchar
                     FROM clients
                     WHERE client_id = :id
                     FOR UPDATE",
                );
                $lockStmt->execute(["id" => $uye_id]);
                $lockedClient = $lockStmt->fetch(PDO::FETCH_ASSOC);
                if (!$lockedClient) {
                    throw new RuntimeException("Client account not found.");
                }

                $pendingCheck = $conn->prepare(
                    "SELECT id
                     FROM referral_payouts
                     WHERE client_id = :cid AND status = 'pending'
                     LIMIT 1",
                );
                $pendingCheck->execute(["cid" => $uye_id]);
                if ($pendingCheck->fetchColumn() !== false) {
                    $businessError = "A payout request is already waiting for review.";
                    throw new RuntimeException("Pending payout already exists.");
                }

                // Re-read payout totals inside the transaction so the amount
                // cannot be based on the page's older snapshot.
                $lockedTotalsQuery = $conn->prepare(
                    "SELECT
                        COALESCE(SUM(CASE WHEN status IN ('pending', 'completed') THEN amount ELSE 0 END), 0) AS committed_amount,
                        COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amount
                     FROM referral_payouts
                     WHERE client_id = :cid",
                );
                $lockedTotalsQuery->execute(["cid" => $uye_id]);
                $lockedTotals = $lockedTotalsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
                $lockedCommitted = max(0.0, (float)($lockedTotals["committed_amount"] ?? 0));
                $lockedPending = max(0.0, (float)($lockedTotals["pending_amount"] ?? 0));
                $lockedCommission = max(0.0, (float)$lockedClient["refchar"] - $lockedCommitted);
                $lockedWallet = max(0.0, (float)$lockedClient["balance"] - $lockedPending);
                $requestedAmount = min($lockedCommission, $lockedWallet);

                if ($requestedAmount < $minimumPayout) {
                    $businessError = "You need at least " . $minimumPayout . " to request a payout.";
                    throw new RuntimeException("Minimum payout not met.");
                }

                $insert = $conn->prepare(
                    "INSERT INTO referral_payouts (client_id, amount, status, payment_details)
                     VALUES (:cid, :amount, 'pending', :details)",
                );
                $insert->execute([
                    "cid" => $uye_id,
                    "amount" => $requestedAmount,
                    "details" => $paymentDetails,
                ]);
                if ($insert->rowCount() !== 1) {
                    throw new RuntimeException("Payout insert failed.");
                }

                $conn->commit();
                $_SESSION["affiliates_flash"] = [
                    "success" => 1,
                    "successText" => "Payout request submitted successfully.",
                ];
                header("Location:" . site_url("affiliates"));
                exit();
            } catch (Throwable $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("AFFILIATE_PAYOUT error: " . $e->getMessage());
                $error = true;
                $errorText = $businessError !== ""
                    ? $businessError
                    : "Failed to submit payout request. Please try again later.";
            }
        }
    }
}

$flash = $_SESSION["affiliates_flash"] ?? [];
unset($_SESSION["affiliates_flash"]);
if (!empty($flash["success"])) {
    $success = true;
    $successText = (string)($flash["successText"] ?? "Payout request submitted successfully.");
}

$GLOBALS["controllerData"] = [
    "payoutsList" => $payoutsList,
    "pendingAmount" => $pendingAmount,
    "availableCommission" => $availableCommission,
    "availableCommissionDisplay" => $availableCommissionDisplay,
    "totalEarningsDisplay" => $totalEarningsDisplay,
    "minimumPayoutDisplay" => $minimumPayoutDisplay,
    "error" => $error ? 1 : 0,
    "errorText" => $errorText,
    "success" => $success ? 1 : 0,
    "successText" => $successText,
    "paymentDetails" => $paymentDetails,
];
