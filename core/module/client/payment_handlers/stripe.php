<?php

// Stripe initiator – creates a Checkout Session and redirects.
// Balance credit happens exclusively through the signed webhook in payment.php.

$log_file = __DIR__ . '/../../../../error_log.txt';

$extraConf = json_decode($method['method_extras'], true);
$secretKey = $extraConf['stripe_secret_key'] ?? '';

if (empty($secretKey)) {
    $error = 1;
    $errorText = 'Stripe configuration is incomplete. Please contact support.';
    error_log(date('[Y-m-d H:i:s]') . " Stripe Error: Missing secret key\n", 3, $log_file);
} else {
    require_once __DIR__ . '/../../lib/stripe/stripe-php/init.php';

    \Stripe\Stripe::setApiKey($secretKey);

    $gatewayCurrency = strtolower(trim((string) ($extraConf['currency'] ?? 'usd')));
    try {
        $effectiveRate = currencyConvertCodes($conn, 1.0, (string)$currency['name'], strtoupper($gatewayCurrency));
    } catch (Throwable $e) {
        $effectiveRate = 0.0;
    }
    if ($effectiveRate <= 0) {
        $error = 1;
        $errorText = 'The selected currency cannot be converted for Stripe.';
        return;
    }
    $gatewayCharge = (float)$amounts['charged'] * $effectiveRate;
    $zeroDecimalCurrencies = ['bif','clp','djf','gnf','jpy','kmf','krw','mga','pyg','rwf','ugx','vnd','vuv','xaf','xof','xpf'];
    $unitAmount = in_array($gatewayCurrency, $zeroDecimalCurrencies, true)
        ? (int) round($gatewayCharge)
        : (int) round($gatewayCharge * 100);

    if ($unitAmount < 1) {
        $error = 1;
        $errorText = 'The amount is too small for the configured Stripe currency.';
        return;
    }

    $actualGatewayAmount = in_array($gatewayCurrency, $zeroDecimalCurrencies, true)
        ? (float) $unitAmount
        : $unitAmount / 100;

    $gatewayReference = 'STR-' . paymentGenerateCode();
    $pending = paymentCreatePending(
        $conn,
        $user,
        $method,
        $amounts,
        (string) $currency['name'],
        strtoupper($gatewayCurrency),
        $effectiveRate,
        $gatewayReference,
        ['gateway' => 'stripe']
    );

    // Persist the exact amount Stripe receives after minor-unit rounding so the
    // signed webhook can compare like-for-like (especially for JPY-style currencies).
    $conn->prepare(
        'UPDATE payments SET payment_gateway_amount=:amount WHERE payment_id=:id'
    )->execute([
        'amount' => number_format($actualGatewayAmount, 4, '.', ''),
        'id' => $pending['payment_id'],
    ]);

    try {
        $session = \Stripe\Checkout\Session::create([
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => $gatewayCurrency,
                    'product_data' => [
                        'name' => 'Balance Top Up',
                    ],
                    'unit_amount' => $unitAmount,
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'client_reference_id' => (string) $pending['payment_id'],
            'metadata' => [
                'payment_id' => (string) $pending['payment_id'],
                'private_code' => $pending['private_code'],
            ],
            'success_url' => site_url('addfunds') . '?payment=processing',
            'cancel_url' => site_url('addfunds') . '?payment=cancelled',
        ]);

        // Update payment_extra with the Stripe session ID for tracking
        $conn->prepare('UPDATE payments SET payment_extra=:session_id WHERE payment_id=:id')
             ->execute([
                 'session_id' => $session->id,
                 'id' => $pending['payment_id'],
             ]);

        header('Location: ' . $session->url);
        exit();
    } catch (\Stripe\Exception\ApiErrorException $e) {
        paymentFail($conn, $pending['payment_id'], 'stripe_api_error', [
            'error' => $e->getMessage(),
        ]);
        $error = 1;
        $errorText = 'Could not create Stripe checkout. Please try again later.';
        error_log(date('[Y-m-d H:i:s]') . " Stripe API Error: " . $e->getMessage() . "\n", 3, $log_file);
    }
}
