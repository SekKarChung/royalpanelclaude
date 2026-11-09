<?php
require_once __DIR__ . '/payment_gateway_verify.php';

/** Convert Stripe minor units to a decimal amount; zero-decimal currencies are not divided. */
function paymentStripeVerifiedAmount(string $currency, int $minor): float
{
    $zeroDecimal = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    return in_array(strtoupper($currency), $zeroDecimal, true) ? (float) $minor : $minor / 100;
}

/** $retrieve is injectable for tests: callable(string $sessionId): object with payment_status/currency/amount_total/payment_intent */
function paymentReconcileStripe($conn, array $payment, array $settings, ?callable $retrieve = null): string
{
    $sessionId = (string) ($payment['payment_extra'] ?? '');
    $stmt = $conn->prepare('SELECT method_extras FROM payment_methods WHERE id = 26');
    $stmt->execute();
    $extras = json_decode((string) $stmt->fetchColumn(), true);
    $secret = is_array($extras) ? trim((string) ($extras['stripe_secret_key'] ?? '')) : '';
    if ($secret === '' || strpos($sessionId, 'cs_') !== 0) {
        return 'unsupported';
    }

    try {
        if ($retrieve === null) {
            require_once __DIR__ . '/stripe/stripe-php/init.php';
            \Stripe\Stripe::setApiKey($secret);
            $retrieve = static function (string $id) {
                return \Stripe\Checkout\Session::retrieve($id);
            };
        }
        $session = $retrieve($sessionId);
    } catch (Throwable $e) {
        error_log('[stripe-reconcile] lookup failed for ' . $sessionId . ': ' . $e->getMessage());
        return 'error';
    }

    if ((string) ($session->payment_status ?? '') !== 'paid') {
        return 'unpaid';
    }
    $currency = strtoupper((string) ($session->currency ?? ''));
    $amount = paymentStripeVerifiedAmount($currency, (int) ($session->amount_total ?? 0));
    $transactionId = (string) ($session->payment_intent ?? $sessionId);

    try {
        paymentComplete(
            $conn,
            (int) $payment['payment_id'],
            $transactionId,
            $amount,
            $currency,
            ['gateway' => 'stripe', 'session_id' => $sessionId, 'source' => 'reconcile'],
            $settings
        );
    } catch (Throwable $e) {
        error_log('[stripe-reconcile] settlement failed for ' . $sessionId . ': ' . $e->getMessage());
        return 'error';
    }
    return 'completed';
}

/** Ask the gateway whether a pending payment was paid, crediting it when it was. */
function paymentReconcile($conn, array $payment, array $settings): string
{
    $method = (int) ($payment['payment_method'] ?? 0);
    $objectId = (string) ($payment['payment_gateway_object_id'] ?? '');
    $reference = (string) ($payment['payment_extra'] ?? '');

    if ($method === 26) {
        return paymentReconcileStripe($conn, $payment, $settings);
    }
    if ($method === 44) {
        if ($objectId === '') {
            return 'unsupported';
        }
        $outcome = paymentSettleBillplz($conn, $objectId, $settings);
    } elseif ($method === 40) {
        if ($objectId === '') {
            $note = json_decode((string) ($payment['payment_note'] ?? ''), true);
            $objectId = is_array($note) ? (string) ($note['bill_code'] ?? '') : '';
        }
        if ($objectId === '' || $reference === '') {
            return 'unsupported';
        }
        $outcome = paymentSettleToyyib($conn, $reference, $objectId, $settings);
    } else {
        return 'unsupported';
    }

    if ($outcome === 'completed' || $outcome === 'duplicate') {
        return 'completed';
    }
    if ($outcome === 'unpaid' || $outcome === 'unknown_bill') {
        return 'unpaid';
    }
    return 'error';
}
