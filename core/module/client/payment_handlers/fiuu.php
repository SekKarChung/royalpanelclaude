<?php
// This initiator remains excluded from the client gateway allowlist until the
// notification route and merchant sandbox have been accepted.
require_once __DIR__ . '/../../../lib/payment_gateway_verify.php';

try {
    $merchant = $extra['merchant_id'] ?? '';
    $verifyKey = $extra['verify_key'] ?? '';
    $secret = $extra['secret_key'] ?? '';
    if (!is_string($merchant) || !is_string($verifyKey) || !is_string($secret) || $secret === '') {
        throw new InvalidArgumentException('Incomplete Fiuu configuration.');
    }
    $orderId = 'FIUU-' . paymentGenerateCode();
    $rate = paymentGatewayExchangeRate($conn, (string) ($currency['name'] ?? ''), 'MYR', $extra['exchange_rate'] ?? null);
    $gatewayAmount = number_format(round((float) $amounts['charged'] * $rate, 2), 2, '.', '');
    $request = fiuuHostedPaymentRequest($merchant, $verifyKey, $orderId, $gatewayAmount, [
        'name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
        'email' => $user['email'] ?? '',
        'phone' => $user['telephone'] ?? '',
    ], (int) ($extra['sandbox_mode'] ?? 0) === 1);
    paymentCreatePending($conn, $user, $method, $amounts, (string) $currency['name'], 'MYR', $rate, $orderId, ['gateway' => 'fiuu']);
    echo '<form id="fiuu-form" action="' . htmlspecialchars($request['url'], ENT_QUOTES, 'UTF-8') . '" method="POST">';
    foreach ($request['fields'] as $key => $value) {
        echo '<input type="hidden" name="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
    }
    echo '<noscript><button type="submit">Continue to payment</button></noscript></form><script>document.getElementById("fiuu-form").submit();</script>';
    exit();
} catch (Throwable $e) {
    $error = 1;
    $errorText = 'Payment processing failed. Please try again later.';
    Logger::error('Payment initiation failed', ['gateway' => 'fiuu', 'event' => 'initiation_error'], 'app');
}
