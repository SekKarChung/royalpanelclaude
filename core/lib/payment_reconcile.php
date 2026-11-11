<?php
require_once __DIR__ . '/payment_gateway_verify.php';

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
            require_once __DIR__ . '/payment_stripe.php';
            $stripeClient = paymentStripeClient($extras);
            $retrieve = static function (string $id) use ($stripeClient) {
                return $stripeClient->checkout->sessions->retrieve($id, []);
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
    $transactionId = (string) ($session->payment_intent ?? $sessionId);

    try {
        $amount = paymentStripeVerifiedAmount($currency, (int) ($session->amount_total ?? 0));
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

/** Reconcile a bound Curlec link against the provider when the browser never returns. */
function paymentReconcileCurlec($conn, array $payment, array $settings, ?callable $retrieve = null): string
{
    $linkId = (string) ($payment['payment_gateway_object_id'] ?? '');
    $reference = (string) ($payment['payment_extra'] ?? '');
    if (!preg_match('/\Aplink_[A-Za-z0-9]+\z/', $linkId) || $reference === '') return 'unsupported';
    $q = $conn->prepare('SELECT method_extras FROM payment_methods WHERE id=45');
    $q->execute();
    $extras = json_decode((string) $q->fetchColumn(), true);
    $apiKey = is_array($extras) ? ($extras['api_key'] ?? '') : '';
    $secret = is_array($extras) ? ($extras['secret'] ?? '') : '';
    if (!is_string($apiKey) || $apiKey === '' || !is_string($secret) || $secret === '') return 'error';
    try {
        if ($retrieve === null) {
            $retrieve = static function (string $key, string $secret, string $id): ?array {
                $ch = curl_init('https://api.razorpay.com/v1/payment_links/' . rawurlencode($id));
                curl_setopt_array($ch, [CURLOPT_HTTPAUTH=>CURLAUTH_BASIC, CURLOPT_USERPWD=>$key . ':' . $secret,
                    CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>20,
                    CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_FOLLOWLOCATION=>false]);
                $body = curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                if (!is_string($body) || $status !== 200) return null;
                $data = json_decode($body, true);
                return is_array($data) ? $data : null;
            };
        }
        $link = $retrieve($apiKey, $secret, $linkId);
        if (!is_array($link)) return 'error';
        if (($link['id'] ?? null) !== $linkId || ($link['reference_id'] ?? null) !== $reference) return 'error';
        $linkStatus = $link['status'] ?? null;
        if (in_array($linkStatus, ['created', 'expired', 'cancelled'], true)) return 'unpaid';
        if ($linkStatus !== 'paid') return 'review'; // Partial or unknown states need review.
        if (($link['currency'] ?? null) !== 'MYR' || !is_int($link['amount_paid'] ?? null) || !is_array($link['payments'] ?? null)) return 'error';
        $captured = array_values(array_filter($link['payments'], static fn($row) => is_array($row) && ($row['status'] ?? null) === 'captured'));
        if (count($captured) !== 1) return 'review'; // Partial or ambiguous payments require review.
        $entry = $captured[0];
        if (!isset($entry['payment_id']) || !is_string($entry['payment_id']) || !preg_match('/\Apay_[A-Za-z0-9]+\z/', $entry['payment_id']) ||
            !is_int($entry['amount'] ?? null) || $entry['amount'] !== $link['amount_paid']) return 'error';
        $result = paymentComplete($conn, (int)$payment['payment_id'], $entry['payment_id'], $link['amount_paid'] / 100, 'MYR',
            ['gateway'=>'curlec', 'payment_id'=>$entry['payment_id'], 'payment_link_id'=>$linkId, 'source'=>'reconcile'], $settings);
        return !empty($result['completed']) || !empty($result['duplicate']) ? 'completed' : 'error';
    } catch (Throwable $e) {
        error_log('[curlec-reconcile] provider verification or settlement failed');
        return 'error';
    }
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
    if ($method === 45) {
        return paymentReconcileCurlec($conn, $payment, $settings);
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
