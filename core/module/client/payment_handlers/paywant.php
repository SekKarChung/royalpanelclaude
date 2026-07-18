<?php
$payment_types = "";
foreach ($extra["payment_type"] as $i => $v) {
    $payment_types .= $v . ",";
}
$payment_types = substr($payment_types, 0, -1);
$hashOlustur = base64_encode(
    hash_hmac(
        "sha256",
        $user["email"] .
            "|" .
            $user["email"] .
            "|" .
            $user["client_id"] .
            $extra["apiKey"],
        $extra["apiSecret"],
        true,
    ),
);
$postData = [
    "apiKey" => $extra["apiKey"],
    "hash" => $hashOlustur,
    "returnData" => $user["email"],
    "userEmail" => $user["email"],
    "userIPAddress" => GetIP(),
    "userID" => $user["client_id"],
    "proApi" => true,
    "productData" => [
        "name" => $amount . " TL Balance (" . $paymentCode . ")",
        "amount" => $amount_fee * 100,
        "extraData" => $paymentCode,
        "paymentChannel" => $payment_types, // 1 Mobil Ödeme, 2 Kredi Kartı,3 Banka Havale/Eft/Atm,4 Türk Telekom Ödeme (TTNET),5 Mikrocard,6 CashU
        "commissionType" => $extra["commissionType"], // 1 seçilirse komisyonu bizden al, 2 olursa komisyonu müşteri ödesin
    ],
];
try {
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => "http://api.paywant.com/gateway.php",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => "",
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => http_build_query($postData),
    ]);
    $response = curl_exec($curl);
    $err = curl_error($curl);
    if (!$err):
        $jsonDecode = json_decode($response, false);
        $jsonDecode->Message = str_replace(
            "https://",
            "",
            str_replace("http://", "", $jsonDecode->Message),
        );
        $jsonDecode->Message = "https://" . $jsonDecode->Message;
        if ($jsonDecode->Status == 100):
            unset($_SESSION["data"]);
            $insert = $conn->prepare(
                "INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip ",
            );
            $insert->execute([
                "c_id" => $user["client_id"],
                "amount" => $amount_fee,
                "code" => $paymentCode,
                "method" => $method_id,
                "mode" => "Otomatik",
                "date" => date("Y.m.d H:i:s"),
                "ip" => GetIP(),
            ]);
            $success = 1;
            $successText = $languageArray["error.addfunds.online.success"];
            $payment_url = "https://www.paytr.com/odeme/api/" . $token;
            $_POST = $result;
        else:
            $error = 1;
            $errorText = $languageArray["error.addfunds.online.fail"];
        endif;
    else:
        $error = 1;
        $errorText = $languageArray["error.addfunds.online.fail"];
    endif;
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [PAYWANT] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
