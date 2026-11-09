<?php
require_once __DIR__ . '/payment_flow.php';

/** Fetch one Billplz bill. Returns the decoded bill or null on any transport/HTTP failure. */
function billplzFetchBill(string $apiKey, string $billId): ?array
{
    $ch = curl_init('https://www.billplz.com/api/v3/bills/' . rawurlencode($billId));
    curl_setopt_array($ch, [
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $apiKey . ':',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        return null;
    }
    $json = json_decode((string) $body, true);
    return is_array($json) ? $json : null;
}

/** Fetch ToyyibPay transactions for one bill code. Returns the decoded list or null on failure. */
function toyyibFetchTransactions(string $secret, string $billCode, bool $sandbox): ?array
{
    $base = $sandbox ? 'https://dev.toyyibpay.com' : 'https://toyyibpay.com';
    $ch = curl_init($base . '/index.php/api/getBillTransactions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['userSecretKey' => $secret, 'billCode' => $billCode]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        return null;
    }
    $json = json_decode((string) $body, true);
    return is_array($json) ? $json : null;
}

/**
 * Settle one Billplz bill. Authority is the server-side bill fetch, never the callback fields.
 * $fetch is injectable for tests: callable(string $apiKey, string $billId): ?array
 */
function paymentSettleBillplz($conn, string $billId, array $settings, ?callable $fetch = null): string
{
    $stmt = $conn->prepare(
        'SELECT p.payment_id, p.payment_status, p.payment_extra, m.method_extras
           FROM payments p INNER JOIN payment_methods m ON m.id = p.payment_method
          WHERE p.payment_method = 44 AND p.payment_gateway_object_id = :bill
          LIMIT 1'
    );
    $stmt->execute(['bill' => $billId]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$payment) {
        return 'unknown_bill';
    }
    if ((int) $payment['payment_status'] === 3) {
        return 'duplicate';
    }

    $extras = json_decode((string) $payment['method_extras'], true);
    $apiKey = is_array($extras) ? trim((string) ($extras['api_key'] ?? '')) : '';
    $collectionId = is_array($extras) ? trim((string) ($extras['collection_id'] ?? '')) : '';
    if ($apiKey === '' || $collectionId === '') {
        return 'error';
    }

    $bill = ($fetch ?? 'billplzFetchBill')($apiKey, $billId);
    if (!is_array($bill)) {
        return 'error';
    }
    if ((string) ($bill['id'] ?? '') !== $billId
        || (string) ($bill['collection_id'] ?? '') !== $collectionId
        || (string) ($bill['reference_1'] ?? '') !== (string) $payment['payment_extra']) {
        error_log('[billplz] bill ' . $billId . ' does not match payment ' . (int) $payment['payment_id']);
        return 'error';
    }
    if (($bill['paid'] ?? false) !== true || (string) ($bill['state'] ?? '') !== 'paid') {
        return 'unpaid';
    }

    try {
        $result = paymentComplete(
            $conn,
            (int) $payment['payment_id'],
            $billId,
            ((int) ($bill['paid_amount'] ?? 0)) / 100,
            'MYR',
            ['gateway' => 'billplz', 'bill_id' => $billId, 'paid_at' => (string) ($bill['paid_at'] ?? '')],
            $settings
        );
    } catch (Throwable $e) {
        error_log('[billplz] settlement failed for bill ' . $billId . ': ' . $e->getMessage());
        return 'error';
    }
    return !empty($result['duplicate']) ? 'duplicate' : 'completed';
}

/**
 * Settle one ToyyibPay bill. $orderRef is billExternalReferenceNo (stored in payments.payment_extra).
 * $fetch is injectable for tests: callable(string $secret, string $billCode, bool $sandbox): ?array
 */
function paymentSettleToyyib($conn, string $orderRef, string $billCode, array $settings, ?callable $fetch = null): string
{
    if ($orderRef === '' || $billCode === '') {
        return 'unknown_bill';
    }
    $stmt = $conn->prepare(
        'SELECT p.payment_id, p.payment_status, p.payment_gateway_object_id, m.method_extras
           FROM payments p INNER JOIN payment_methods m ON m.id = p.payment_method
          WHERE p.payment_method = 40 AND p.payment_extra = :ref
          LIMIT 1'
    );
    $stmt->execute(['ref' => $orderRef]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$payment) {
        return 'unknown_bill';
    }
    if ((int) $payment['payment_status'] === 3) {
        return 'duplicate';
    }
    $bound = (string) ($payment['payment_gateway_object_id'] ?? '');
    if ($bound !== '' && $bound !== $billCode) {
        return 'error';
    }

    $extras = json_decode((string) $payment['method_extras'], true);
    $secret = is_array($extras) ? trim((string) ($extras['secret_key'] ?? '')) : '';
    $sandbox = is_array($extras) && !empty($extras['sandbox_mode']) && (int) $extras['sandbox_mode'] === 1;
    if ($secret === '') {
        return 'error';
    }

    $rows = ($fetch ?? 'toyyibFetchTransactions')($secret, $billCode, $sandbox);
    if (!is_array($rows)) {
        return 'error';
    }
    $paidRow = null;
    foreach ($rows as $row) {
        if (is_array($row)
            && (string) ($row['billpaymentStatus'] ?? '') === '1'
            && (string) ($row['billExternalReferenceNo'] ?? '') === $orderRef) {
            $paidRow = $row;
            break;
        }
    }
    if ($paidRow === null) {
        return 'unpaid';
    }

    $transactionId = (string) ($paidRow['billpaymentInvoiceNo'] ?? $paidRow['billpaymentTransactionId'] ?? '');
    if ($transactionId === '') {
        error_log('[toyyibpay] paid row without transaction id for ' . $orderRef);
        return 'error';
    }

    try {
        $result = paymentComplete(
            $conn,
            (int) $payment['payment_id'],
            $transactionId,
            (float) ($paidRow['billpaymentAmount'] ?? 0),
            'MYR',
            ['gateway' => 'toyyibpay', 'bill_code' => $billCode, 'order_id' => $orderRef],
            $settings
        );
    } catch (Throwable $e) {
        error_log('[toyyibpay] settlement failed for ' . $orderRef . ': ' . $e->getMessage());
        return 'error';
    }
    return !empty($result['duplicate']) ? 'duplicate' : 'completed';
}
