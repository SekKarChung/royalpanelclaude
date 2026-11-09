<?php
require_once __DIR__ . '/../../lib/payment_flow.php';

$method_name = route(1);
$siteCurrencyCode = siteCurrencyCode();

// This legacy endpoint does not authenticate 2Checkout callbacks safely.
if (strtolower((string) $method_name) === '2checkout') {
    http_response_code(410);
    exit('Payment method unavailable');
}


// Perfect Money was retired. Keep historical payment records intact, but never
// accept a new initiation or callback on its legacy route.
if (strtolower((string) $method_name) === "perfectmoney"):
    http_response_code(410);
    header("Location:" . site_url("addfunds"));
    exit();
endif;

// Only the reviewed Stripe branch is reachable through this legacy dispatcher.
// Other certified gateways use their dedicated callback routes.
if (strtolower((string) $method_name) !== 'stripe') {
    http_response_code(410);
    exit('Payment method unavailable');
}

if (
    !countRow([
        "table" => "payment_methods",
        "where" => ["method_get" => $method_name],
    ])
):
    header("Location:" . site_url());
    exit();
endif;

$method = $conn->prepare(
    "SELECT * FROM payment_methods WHERE method_get=:get ",
);
$method->execute(["get" => $method_name]);
$method = $method->fetch(PDO::FETCH_ASSOC);
$extras = json_decode($method["method_extras"], true);

if ($method_name == "stripe"):
    $method = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
    $method->execute(["id" => 26]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method["method_extras"], true);

    $stripe_secret_key = $extra["stripe_secret_key"];
    $fee = $extra["fee"];
    $currency = $extra["currency"];

    require_once __DIR__ . "/../../lib/stripe/stripe-php/init.php";

    \Stripe\Stripe::setApiKey($stripe_secret_key);

    if (
        $_SERVER["REQUEST_METHOD"] !== "POST" ||
        !isset($_SERVER["HTTP_STRIPE_SIGNATURE"])
    ) {
        http_response_code(400);
        exit();
    }

    $payload = @file_get_contents("php://input");
    $sig_header = $_SERVER["HTTP_STRIPE_SIGNATURE"];
    $endpoint_secret = (string) ($extra["stripe_webhooks_secret"] ?? "");

    if ($endpoint_secret === "") {
        Logger::error("Stripe webhook secret not configured", [], "stripe");
        http_response_code(500);
        exit();
    }

    try {
        $event = \Stripe\Webhook::constructEvent(
            $payload,
            $sig_header,
            $endpoint_secret,
        );
    } catch (\UnexpectedValueException $e) {
        Logger::error(
            "Stripe webhook: invalid payload",
            ["error" => $e->getMessage()],
            "stripe",
        );
        http_response_code(400);
        exit();
    } catch (\Stripe\Exception\SignatureVerificationException $e) {
        Logger::error(
            "Stripe webhook: invalid signature",
            ["error" => $e->getMessage()],
            "stripe",
        );
        http_response_code(400);
        exit();
    }

    if (in_array($event->type, ["checkout.session.completed", "checkout.session.async_payment_succeeded"], true)) {
        $session = $event->data->object;
        $session_id = $session->id;

        $paymentStmt = $conn->prepare(
            "SELECT payment_id, payment_gateway_currency
             FROM payments
             WHERE payment_method=26 AND payment_extra=:extra
             LIMIT 1",
        );
        $paymentStmt->execute(["extra" => $session_id]);
        $payment = $paymentStmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            http_response_code(200);
            exit();
        }

        if (($session->payment_status ?? "") !== "paid") {
            http_response_code(202);
            exit();
        }

        $verifiedCurrency = strtoupper((string) ($session->currency ?? ""));
        $zeroDecimalCurrencies = [
            "BIF", "CLP", "DJF", "GNF", "JPY", "KMF", "KRW", "MGA",
            "PYG", "RWF", "UGX", "VND", "VUV", "XAF", "XOF", "XPF",
        ];
        $minorAmount = (int) ($session->amount_total ?? 0);
        $verifiedAmount = in_array($verifiedCurrency, $zeroDecimalCurrencies, true)
            ? (float) $minorAmount
            : $minorAmount / 100;
        $transactionId = (string) ($session->payment_intent ?? $session_id);

        try {
            paymentComplete(
                $conn,
                (int) $payment["payment_id"],
                $transactionId,
                $verifiedAmount,
                $verifiedCurrency,
                [
                    "gateway" => "stripe",
                    "event_id" => (string) $event->id,
                    "session_id" => $session_id,
                    "payment_intent" => $transactionId,
                    "amount" => $verifiedAmount,
                    "currency" => $verifiedCurrency,
                ],
                is_array($settings ?? null) ? $settings : [],
            );
            http_response_code(200);
            echo "OK";
        } catch (Throwable $e) {
            Logger::error(
                "Stripe webhook completion failed",
                [
                    "payment_id" => (int) $payment["payment_id"],
                    "session_id" => $session_id,
                    "error" => $e->getMessage(),
                ],
                "stripe",
            );
            http_response_code(500);
            echo "NO";
        }
    } else {
        http_response_code(200);
    }
    exit();
endif;
