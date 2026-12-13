<?php
require_once __DIR__ . '/currency.php';
require_once __DIR__ . '/referral.php';
require_once __DIR__ . '/money.php';

require_once __DIR__ . '/payment_contract.php';

/**
 * $amount converted between currency codes as an exact decimal string. The
 * same currency keeps the stored DECIMAL value exactly; a real conversion
 * uses the exchange rate and is rounded to 8 decimals.
 */
function paymentConvertExact($conn, $amount, string $fromCode, string $toCode): string
{
    if (currencyNormaliseCode($fromCode) !== '' && currencyNormaliseCode($fromCode) === currencyNormaliseCode($toCode)) {
        return moneyNormalize(is_string($amount) ? $amount : (float) $amount);
    }
    return moneyNormalize(currencyConvertCodes($conn, $amount, $fromCode, $toCode));
}

/** Client IP for audit rows; cron scripts do not load the web helper GetIP(). */
function paymentClientIp(): string
{
    return function_exists('GetIP') ? (string) GetIP() : 'cron';
}

function paymentNormalizeAmount($raw): ?string
{
    if (!is_scalar($raw)) {
        return null;
    }

    $value = trim((string) $raw);
    if (!preg_match('/^(?:0|[1-9]\d{0,12})(?:\.\d{1,2})?$/', $value)) {
        return null;
    }

    $amount = round((float) $value, 2);
    if (!is_finite($amount) || $amount <= 0) {
        return null;
    }

    return number_format($amount, 2, '.', '');
}

function paymentGenerateCode(): string
{
    return bin2hex(random_bytes(16));
}

/** Bind the gateway object once; a conflicting object must never replace it. */
function paymentBindGatewayObject($conn, int $paymentId, string $objectId): void
{
    if ($paymentId <= 0 || $objectId === '' || strlen($objectId) > 255) throw new InvalidArgumentException('Invalid gateway object.');
    $stmt = $conn->prepare('UPDATE payments SET payment_gateway_object_id=:object WHERE payment_id=:id AND payment_gateway_object_id IS NULL AND payment_status=1');
    $stmt->execute(['object' => $objectId, 'id' => $paymentId]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Gateway object could not be bound to pending payment.');
}

/** Resolve a gateway conversion without silently charging at an invented rate. */
function paymentGatewayExchangeRate($conn, string $from, string $to, $override = null): float
{
    if ($override !== null && $override !== '' && !(is_numeric($override) && (float) $override === 0.0)) {
        if (!currencyValidRate($override)) throw new InvalidArgumentException('Invalid gateway exchange rate.');
        return (float) $override;
    }
    $rate = currencyConvertCodes($conn, 1.0, $from, $to);
    if (!currencyValidRate($rate)) throw new RuntimeException('Gateway exchange rate is unavailable.');
    return $rate;
}

function paymentCalculateAmounts(string $requestedAmount, float $feePercent): array
{
    $requested = (float) $requestedAmount;
    $feePercent = max(0.0, $feePercent);
    $fee = round($requested * $feePercent / 100, 2);

    return [
        'requested' => number_format($requested, 2, '.', ''),
        'fee' => number_format($fee, 2, '.', ''),
        'charged' => number_format($requested + $fee, 2, '.', ''),
    ];
}

function paymentCreatePending(
    $conn,
    array $user,
    array $method,
    array $amounts,
    string $panelCurrency,
    string $gatewayCurrency,
    float $exchangeRate,
    string $gatewayReference,
    array $metadata = []
): array {
    if (!currencyValidRate($exchangeRate)) throw new InvalidArgumentException('Invalid gateway exchange rate.');
    $paymentCode = paymentGenerateCode();
    $gatewayAmount = round((float) $amounts['charged'] * $exchangeRate, 4);
    $minorAmount = (int) ($method['id'] ?? 0) === 26 ? paymentStripeMinorUnits($gatewayAmount, $gatewayCurrency) : paymentMinorUnits($gatewayAmount, $gatewayCurrency);
    if (!is_finite($gatewayAmount) || $minorAmount <= 0) {
        throw new InvalidArgumentException('Gateway amount must be positive in minor units.');
    }

    $baseCode = paymentBaseCurrency($conn);
    $creditBase = paymentConvertExact($conn, $amounts['requested'], $panelCurrency, $baseCode);
    $bonusBase = paymentResolveBonus($conn, (int) $method['id'], $creditBase)['amount'];
    $stmt = $conn->prepare(
        'INSERT INTO payments SET
         payment_credit_base=:credit_base,
         payment_bonus_base=:bonus_base,
         payment_base_currency=:base_currency,
         payment_expected_minor=:expected_minor,
         client_id=:client_id,
         client_balance=:client_balance,
         payment_amount=:payment_amount,
         payment_requested_amount=:requested_amount,
         payment_fee_amount=:fee_amount,
         payment_charged_amount=:charged_amount,
         payment_gateway_amount=:gateway_amount,
         payment_currency=:payment_currency,
         payment_gateway_currency=:gateway_currency,
         payment_exchange_rate=:exchange_rate,
         payment_privatecode=:private_code,
         payment_method=:payment_method,
         payment_status=1,
         payment_delivery=1,
         payment_mode="Otomatik",
         payment_create_date=:created_at,
         payment_update_date=:updated_at,
         payment_ip=:payment_ip,
         payment_extra=:gateway_reference,
         payment_note=:payment_note,
         payment_bank=0'
    );

    $now = date('Y-m-d H:i:s');
    $stmt->execute([
        'credit_base' => $creditBase,
        'bonus_base' => $bonusBase,
        'base_currency' => $baseCode,
        'expected_minor' => $minorAmount,
        'client_id' => (int) $user['client_id'],
        'client_balance' => (float) $user['balance'],
        'payment_amount' => $amounts['requested'],
        'requested_amount' => $amounts['requested'],
        'fee_amount' => $amounts['fee'],
        'charged_amount' => $amounts['charged'],
        'gateway_amount' => number_format($gatewayAmount, 4, '.', ''),
        'payment_currency' => $panelCurrency,
        'gateway_currency' => $gatewayCurrency,
        'exchange_rate' => $exchangeRate,
        'private_code' => $paymentCode,
        'payment_method' => (int) $method['id'],
        'created_at' => $now,
        'updated_at' => $now,
        'payment_ip' => paymentClientIp(),
        'gateway_reference' => $gatewayReference,
        'payment_note' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
    ]);

    return [
        'payment_id' => (int) $conn->lastInsertId(),
        'private_code' => $paymentCode,
        'gateway_reference' => $gatewayReference,
        'gateway_amount' => number_format($gatewayAmount, 4, '.', ''),
    ];
}

function paymentResolveBonus($conn, int $methodId, float|string $requestedAmount): array
{
    $stmt = $conn->prepare(
        'SELECT bonus_amount, bonus_type
         FROM payments_bonus
         WHERE bonus_method=:method AND bonus_from<=:amount
         ORDER BY bonus_from DESC LIMIT 1'
    );
    $stmt->execute(['method' => $methodId, 'amount' => $requestedAmount]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return ['amount' => moneyRound('0', 2), 'row' => null];
    }

    // Exact decimal string: fixed bonuses as stored, percentage bonuses
    // computed exactly and rounded half up to cents.
    $bonus = (int) $row['bonus_type'] === 1
        ? moneyRound(moneyNormalize((string) $row['bonus_amount']), 2)
        : moneyRound(bcdiv(bcmul(moneyNormalize($requestedAmount), moneyNormalize((string) $row['bonus_amount']), MONEY_WORK_SCALE), '100', MONEY_WORK_SCALE), 2);

    return ['amount' => moneyCmp($bonus, '0') > 0 ? $bonus : moneyRound('0', 2), 'row' => $row];
}

function paymentComplete(
    $conn,
    int $paymentId,
    string $gatewayTransactionId,
    float $verifiedGatewayAmount,
    string $verifiedGatewayCurrency,
    array $callbackData,
    array $settings
): array {
    if ($gatewayTransactionId === '' || trim($gatewayTransactionId) !== $gatewayTransactionId || strlen($gatewayTransactionId) > 255) {
        throw new InvalidArgumentException('A valid gateway transaction ID is required.');
    }
    $conn->beginTransaction();

    try {
        $stmt = $conn->prepare(
            'SELECT payments.*, clients.balance, clients.referral, payment_methods.method_name
             FROM payments
             INNER JOIN clients ON clients.client_id=payments.client_id
             INNER JOIN payment_methods ON payment_methods.id=payments.payment_method
             WHERE payments.payment_id=:id
             FOR UPDATE'
        );
        $stmt->execute(['id' => $paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            throw new RuntimeException('Payment not found.');
        }

        // Expiry marks delivery as processed without crediting the wallet.
        // An authenticated late success may settle that row under this lock.
        $status = (int) $payment['payment_status'];
        if ($status === 3 || ((int) $payment['payment_delivery'] === 2 && $status !== 4)) {
            $conn->commit();
            return ['completed' => false, 'duplicate' => true];
        }

        if ($payment['payment_gateway_txn_id'] &&
            !hash_equals((string) $payment['payment_gateway_txn_id'], $gatewayTransactionId)) {
            throw new RuntimeException('Gateway transaction ID mismatch.');
        }

        $expectedGatewayAmount = (float) $payment['payment_gateway_amount'];
        $expectedMinor = $payment['payment_expected_minor'] ?? null;
        $minorConverter = (int) $payment['payment_method'] === 26 ? 'paymentStripeMinorUnits' : 'paymentMinorUnits';
        if (!is_finite($verifiedGatewayAmount) || $verifiedGatewayAmount <= 0 ||
            $minorConverter($verifiedGatewayAmount, $verifiedGatewayCurrency) !==
                ($expectedMinor !== null ? (int) $expectedMinor : $minorConverter($expectedGatewayAmount, $verifiedGatewayCurrency))) {
            throw new RuntimeException('Gateway amount mismatch.');
        }

        if (strcasecmp((string) $payment['payment_gateway_currency'], $verifiedGatewayCurrency) !== 0) {
            throw new RuntimeException('Gateway currency mismatch.');
        }

        $requested = (float) $payment['payment_requested_amount'];
        $baseCode = paymentBaseCurrency($conn);
        if ($payment['payment_credit_base'] !== null && $payment['payment_bonus_base'] !== null) {
            $snapshotCode = (string) $payment['payment_base_currency'];
            $creditAmount = paymentConvertExact($conn, (string) $payment['payment_credit_base'], $snapshotCode, $baseCode);
            $bonus = ['amount' => paymentConvertExact($conn, (string) $payment['payment_bonus_base'], $snapshotCode, $baseCode)];
        } else {
            // Historical pending rows have no snapshot; preserve their existing contract.
            $paymentCode = currencyNormaliseCode($payment['payment_currency'] ?? $baseCode) ?: $baseCode;
            $creditAmount = paymentConvertExact($conn, (string) $payment['payment_requested_amount'], $paymentCode, $baseCode);
            $bonus = paymentResolveBonus($conn, (int) $payment['payment_method'], $creditAmount);
        }
        // Exact DECIMAL strings: the credit is bound to SQL without float rounding.
        $balanceBefore = moneyNormalize((string) $payment['balance']);

        $updateClient = $conn->prepare(
            'UPDATE clients SET balance=balance+:credit WHERE client_id=:client_id'
        );
        $updateClient->execute([
            'credit' => $creditAmount,
            'client_id' => (int) $payment['client_id'],
        ]);

        $updatePayment = $conn->prepare(
            'UPDATE payments SET
             client_balance=:client_balance,
             payment_amount=:payment_amount,
            payment_bonus_amount=:bonus_amount,
             payment_status=3,
             payment_delivery=2,
             payment_gateway_txn_id=:gateway_txn_id,
             payment_note=:payment_note,
             payment_update_date=:updated_at
             WHERE payment_id=:payment_id'
        );
        $updatePayment->execute([
            'client_balance' => $balanceBefore,
            'payment_amount' => $requested,
            'gateway_txn_id' => $gatewayTransactionId,
            'bonus_amount' => moneyRound(moneyNormalize($bonus['amount']), 2),
            'payment_note' => json_encode($callbackData, JSON_UNESCAPED_SLASHES),
            'updated_at' => date('Y-m-d H:i:s'),
            'payment_id' => $paymentId,
        ]);

        if (moneyCmp($bonus['amount'], '0') > 0) {
            paymentRecordBonus($conn, $paymentId, (int) $payment['client_id'], $bonus['amount'], $payment['method_name'], $payment['payment_ip'], moneyAdd($balanceBefore, $creditAmount));
        }

        $report = $conn->prepare(
            'INSERT INTO client_report SET
             client_id=:client_id, action=:action, report_ip=:ip, report_date=:date'
        );
        $report->execute([
            'client_id' => (int) $payment['client_id'],
            'action' => sprintf(
                'New %.2f %s payment completed with %s; bonus %.2f.',
                $creditAmount,
                $baseCode,
                $payment['method_name'],
                $bonus['amount']
            ),
            'ip' => paymentClientIp(),
            'date' => date('Y-m-d H:i:s'),
        ]);

        // Deposit, bonus and referral are one atomic accounting operation.
        referralAward($conn, $settings, $payment, $creditAmount, $paymentId);
        $conn->commit();
        // After the commit: an alert failure must never undo or hide a settled payment.
        paymentNotifyAdmin($settings, $creditAmount, $baseCode, (string) $payment['method_name']);

        return [
            'completed' => true,
            'duplicate' => false,
            'credited_amount' => $creditAmount + $bonus['amount'],
        ];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

/**
 * Sends the admin a "new payment" e-mail and/or SMS when Settings > Alerts has
 * it switched on (alert_newpayment = 2). alert_type: 1 SMS, 2 e-mail, 3 both.
 * Never throws.
 */
function paymentNotifyAdmin(array $settings, float $amount, string $currency, string $methodName): void
{
    if ((int) ($settings['alert_newpayment'] ?? 1) !== 2) {
        return;
    }
    $type = (int) ($settings['alert_type'] ?? 0);
    $text = sprintf('A new payment has been received: %.2f %s via %s.', $amount, $currency, $methodName);
    try {
        if (($type === 1 || $type === 3) && function_exists('SMSUser') && !empty($settings['admin_telephone'])) {
            SMSUser($settings['admin_telephone'], $text);
        }
        if (($type === 2 || $type === 3) && function_exists('sendMail') && !empty($settings['admin_mail'])) {
            sendMail(['subject' => 'New Payment Received', 'body' => $text, 'mail' => $settings['admin_mail']]);
        }
    } catch (Throwable $e) {
        error_log('[payment] Admin payment alert failed: ' . get_class($e));
    }
}

function paymentFail($conn, int $paymentId, string $reason, array $callbackData = []): void
{
    $stmt = $conn->prepare(
        'UPDATE payments
         SET payment_status=2, payment_note=:note,
             payment_update_date=:updated_at
         WHERE payment_id=:id AND payment_status NOT IN (3, 4)'
    );
    $stmt->execute([
        'note' => json_encode(
            ['reason' => $reason, 'callback' => $callbackData],
            JSON_UNESCAPED_SLASHES
        ),
        'updated_at' => date('Y-m-d H:i:s'),
        'id' => $paymentId,
    ]);
}

/** Amounts may be exact decimal strings (preferred) or legacy floats. */
function paymentRecordBonus($conn, int $mainPaymentId, int $clientId, float|string $bonusAmount, string $methodName, string $ip, float|string $balanceAfterMain): void
{
    $bonusAmount = moneyNormalize($bonusAmount);
    if (moneyCmp($bonusAmount, '0') <= 0) {
        return;
    }
    $balanceAfterMain = moneyNormalize($balanceAfterMain);

    // 1. Credit client balance with the bonus
    $updateClientBonus = $conn->prepare(
        'UPDATE clients SET balance=balance+:bonus WHERE client_id=:client_id'
    );
    $updateClientBonus->execute([
        'bonus' => $bonusAmount,
        'client_id' => $clientId,
    ]);

    // 2. Insert new payment row for the bonus
    $insertBonusPayment = $conn->prepare(
        'INSERT INTO payments SET
         client_id=:client_id,
         client_balance=:client_balance,
         payment_amount=:amount,
         payment_method=0,
         payment_status=3,
         payment_delivery=2,
         payment_mode="Manuel",
         payment_create_date=:now,
         payment_update_date=:now2,
         payment_note=:note,
         payment_bank=0,
         payment_ip=:ip'
    );
    $insertBonusPayment->execute([
        'client_id' => $clientId,
        // payments amounts are DECIMAL(15,2).
        'client_balance' => moneyRound($balanceAfterMain, 2),
        'amount' => moneyRound($bonusAmount, 2),
        'now' => date('Y-m-d H:i:s'),
        'now2' => date('Y-m-d H:i:s'),
        'note' => $methodName . ' Transaction Bonus #' . $mainPaymentId,
        'ip' => $ip,
    ]);
}

/**
 * Locks one payment row and reports whether it is still pending.
 * Must be called inside an open transaction, before any balance write.
 */
function paymentLockPending($conn, int $paymentId): bool
{
    $stmt = $conn->prepare(
        'SELECT payment_status, payment_delivery FROM payments WHERE payment_id=:id FOR UPDATE'
    );
    $stmt->execute(['id' => $paymentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row !== false
        && (int) $row['payment_status'] === 1
        && (int) $row['payment_delivery'] === 1;
}
