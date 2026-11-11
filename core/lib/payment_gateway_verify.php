<?php
require_once __DIR__ . '/payment_flow.php';

/** Fiuu's hosted-payment request signature, per the provider PHP SDK. */
function fiuuRequestVcode(string $amount, string $merchantId, string $orderId, string $verifyKey): string
{
    if (!preg_match('/\A\d+\.\d{2}\z/', $amount) || $merchantId === '' || $orderId === '' || $verifyKey === '') {
        throw new InvalidArgumentException('Invalid Fiuu payment request.');
    }
    return md5($amount . $merchantId . $orderId . $verifyKey);
}

/** Prepare the hosted request described by Fiuu's PHP SDK. */
function fiuuHostedPaymentRequest(string $merchantId, string $verifyKey, string $orderId, string $amount, array $customer, bool $sandbox): array
{
    if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $merchantId) || !preg_match('/\A[A-Za-z0-9-]{1,80}\z/', $orderId)) {
        throw new InvalidArgumentException('Invalid Fiuu merchant or order reference.');
    }
    $name = trim((string) ($customer['name'] ?? ''));
    $email = trim((string) ($customer['email'] ?? ''));
    $phone = trim((string) ($customer['phone'] ?? ''));
    if ($name === '' || $phone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Fiuu requires customer name, email and phone.');
    }
    $host = $sandbox ? 'https://sandbox-payment.fiuu.com/RMS/pay/' : 'https://pay.fiuu.com/RMS/pay/';
    return [
        'url' => $host . rawurlencode($merchantId),
        'fields' => [
            'orderid' => $orderId,
            'amount' => $amount,
            'bill_name' => $name,
            'bill_email' => $email,
            'bill_mobile' => $phone,
            'bill_desc' => 'Balance Top Up',
            'currency' => 'MYR',
            'vcode' => fiuuRequestVcode($amount, $merchantId, $orderId, $verifyKey),
        ],
    ];
}

/** Validate and settle a Fiuu server notification. Not exposed until sandbox acceptance. */
function paymentSettleFiuu($conn, array $input, array $settings, ?bool $sandbox = null): string
{
    foreach (['tranID','orderid','status','domain','amount','currency','paydate','appcode','skey'] as $field) {
        if (!isset($input[$field]) || !is_string($input[$field]) || strlen($input[$field]) > 255 || ($field !== 'appcode' && $input[$field] === '')) return 'invalid';
    }
    if (!preg_match('/\A[A-Za-z0-9-]{1,80}\z/', $input['orderid']) ||
        !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $input['tranID']) ||
        !preg_match('/\A\d+\.\d{2}\z/', $input['amount']) ||
        !preg_match('/\A[0-9a-fA-F]{32}\z/', $input['skey'])) return 'invalid';
    $q = $conn->prepare('SELECT p.payment_id, p.payment_status, m.method_extras FROM payments p JOIN payment_methods m ON m.id=p.payment_method WHERE p.payment_method=46 AND p.payment_extra=:reference LIMIT 1');
    $q->execute(['reference' => $input['orderid']]);
    $pending = $q->fetch(PDO::FETCH_ASSOC);
    if (!$pending) return 'unknown_payment';
    $extras = json_decode((string) $pending['method_extras'], true);
    $merchant = is_array($extras) ? ($extras['merchant_id'] ?? '') : '';
    $secret = is_array($extras) ? ($extras['secret_key'] ?? '') : '';
    if (!is_string($merchant) || $merchant === '' || !is_string($secret) || $secret === '') return 'error';
    if ($sandbox !== null && ((int) ($extras['sandbox_mode'] ?? 0) === 1) !== $sandbox) return 'invalid';
    $key = md5($input['tranID'] . $input['orderid'] . $input['status'] . $input['domain'] . $input['amount'] . $input['currency']);
    $expected = md5($input['paydate'] . $input['domain'] . $key . $input['appcode'] . $secret);
    if (!hash_equals($merchant, $input['domain']) || !hash_equals($expected, strtolower($input['skey']))) return 'invalid';
    if ((int)$pending['payment_status'] === 3) return 'duplicate';
    if ($input['status'] !== '00') return 'unpaid';
    try {
        $result = paymentComplete($conn, (int)$pending['payment_id'], $input['tranID'], (float)$input['amount'], $input['currency'],
            ['gateway'=>'fiuu', 'transaction_id'=>$input['tranID']], $settings);
        return !empty($result['duplicate']) ? 'duplicate' : 'completed';
    } catch (Throwable $e) {
        if (class_exists('Logger')) Logger::error('Fiuu settlement failed', ['event'=>'settlement_error'], 'app');
        else error_log('[fiuu] settlement failed');
        return 'error';
    }
}

/** Forward a verified notification to Fiuu's IPN acknowledgement endpoint. */
function fiuuAcknowledgeNotification(array $input, ?callable $send = null): bool
{
    if (count($input) > 50) return false;
    foreach ($input as $key => $value) {
        if (!is_string($key) || !preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $key) || !is_string($value) || strlen($value) > 4096) return false;
    }
    $input['treq'] = '1';
    if ($send !== null) return $send($input) === true;
    $ch = curl_init('https://pay.fiuu.com/RMS/API/chkstat/returnipn.php');
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($input, '', '&', PHP_QUERY_RFC3986),
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>15,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_FOLLOWLOCATION=>false]);
    $result = curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $result !== false && $status >= 200 && $status < 300;
}

/** Convert verified settlement outcomes into Fiuu callback or IPN responses. */
function fiuuNotificationResponse(string $outcome, array $input, ?callable $ack = null): array
{
    if (!in_array($outcome, ['completed', 'duplicate', 'unpaid'], true)) {
        return ['status' => $outcome === 'error' ? 503 : 403, 'body' => 'Notification not accepted'];
    }
    if (($input['nbcb'] ?? null) === '1') return ['status' => 200, 'body' => 'CBTOKEN:MPSTATOK'];
    if (($input['nbcb'] ?? null) === '2') {
        return fiuuAcknowledgeNotification($input, $ack)
            ? ['status' => 200, 'body' => 'OK']
            : ['status' => 503, 'body' => 'Acknowledgement unavailable'];
    }
    return ['status' => 400, 'body' => 'Invalid notification type'];
}

/** Retrieve a Curlec/Razorpay payment using the merchant's API credentials. */
function curlecFetchPayment(string $apiKey, string $secret, string $paymentId): ?array
{
    $ch = curl_init('https://api.razorpay.com/v1/payments/' . rawurlencode($paymentId));
    curl_setopt_array($ch, [
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $apiKey . ':' . $secret,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($body) || $status !== 200) return null;
    $payment = json_decode($body, true);
    return is_array($payment) ? $payment : null;
}

/** Authenticate a bound payment-link callback, then verify the payment server-side. */
function paymentSettleCurlec($conn, array $input, array $settings, ?callable $fetch = null): string
{
    $keys = ['razorpay_payment_id', 'razorpay_signature', 'razorpay_payment_link_reference_id', 'razorpay_payment_link_id', 'razorpay_payment_link_status'];
    foreach ($keys as $key) {
        if (!isset($input[$key]) || !is_string($input[$key]) || $input[$key] === '' || strlen($input[$key]) > 255) return 'invalid';
    }
    $id = $input['razorpay_payment_id'];
    $reference = $input['razorpay_payment_link_reference_id'];
    $link = $input['razorpay_payment_link_id'];
    $status = $input['razorpay_payment_link_status'];
    $signature = $input['razorpay_signature'];
    if (!preg_match('/\Apay_[A-Za-z0-9]+\z/', $id) || !preg_match('/\Aplink_[A-Za-z0-9]+\z/', $link) || !preg_match('/\A[0-9a-f]{64}\z/', $signature)) return 'invalid';
    $q = $conn->prepare('SELECT p.payment_id, p.payment_status, p.payment_gateway_object_id, m.method_extras FROM payments p JOIN payment_methods m ON m.id=p.payment_method WHERE p.payment_method=45 AND p.payment_extra=:reference LIMIT 1');
    $q->execute(['reference' => $reference]);
    $pending = $q->fetch(PDO::FETCH_ASSOC);
    if (!$pending) return 'unknown_payment';
    $extras = json_decode((string) $pending['method_extras'], true);
    $key = is_array($extras) ? ($extras['api_key'] ?? '') : '';
    $secret = is_array($extras) ? ($extras['secret'] ?? '') : '';
    if (!is_string($key) || $key === '' || !is_string($secret) || $secret === '') return 'error';
    $expected = hash_hmac('sha256', $link . '|' . $reference . '|' . $status . '|' . $id, $secret);
    if (!hash_equals($expected, $signature)) return 'invalid';
    $bound = (string) ($pending['payment_gateway_object_id'] ?? '');
    if ($bound === '' || !hash_equals($bound, $link)) return 'unbound';
    if ((int)$pending['payment_status'] === 3) return 'duplicate';
    if ($status !== 'paid') return 'unpaid';
    try {
        $verified = ($fetch ?? 'curlecFetchPayment')($key, $secret, $id);
        if (!is_array($verified)) return 'error';
        if (($verified['id'] ?? null) !== $id || ($verified['status'] ?? null) !== 'captured') return 'unpaid';
        $minor = $verified['amount'] ?? null;
        $currency = $verified['currency'] ?? null;
        if (!is_int($minor) || $minor <= 0 || $currency !== 'MYR') return 'invalid';
        $result = paymentComplete($conn, (int)$pending['payment_id'], $id, $minor / 100, $currency,
            ['gateway' => 'curlec', 'payment_id' => $id, 'payment_link_id' => $link], $settings);
        return !empty($result['duplicate']) ? 'duplicate' : 'completed';
    } catch (Throwable $e) {
        if (class_exists('Logger')) Logger::error('Curlec verification or settlement failed', ['event' => 'settlement_error'], 'app');
        else error_log('[curlec] verification or settlement failed');
        return 'error';
    }
}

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
