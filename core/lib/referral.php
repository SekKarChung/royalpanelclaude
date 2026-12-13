<?php
/**
 * Credit a referral commission to the referrer of $client.
 *
 * $client must contain client_id and referral (the referrer's referral_code).
 * $sourcePaymentId > 0 makes the award idempotent: referral_awards.source_payment_id is the primary key,
 * so one source payment can award at most once. 0 is used for manual admin credits that have no payment row.
 * Returns true only when a commission was credited.
 */
function referralAward($conn, array $settings, array $client, $amount, int $sourcePaymentId = 0): bool
{
    $referralCode = trim((string) ($client['referral'] ?? ''));
    $referredId = (int) ($client['client_id'] ?? 0);
    if ($referralCode === '' || $referredId < 1 || (int) ($settings['referral'] ?? 0) !== 2) {
        return false;
    }

    require_once __DIR__ . '/money.php';
    $percentRaw = $settings['ref_bonus'] ?? 0;
    $percent = is_numeric($percentRaw) ? moneyNormalize(is_string($percentRaw) ? $percentRaw : (float) $percentRaw) : '0';
    if (moneyCmp($percent, '0') <= 0 || moneyCmp($percent, '100') > 0) {
        return false;
    }
    // Exact decimal string: amount x percent / 100, rounded half up to cents.
    $commission = moneyRound(bcdiv(bcmul(moneyNormalize(is_string($amount) ? $amount : (float) $amount), $percent, MONEY_WORK_SCALE), '100', MONEY_WORK_SCALE), 2);
    if (moneyCmp($commission, '0') <= 0) {
        return false;
    }

    $ownTransaction = !$conn->inTransaction();
    try {
        if ($ownTransaction) {
            $conn->beginTransaction();
        }

        $find = $conn->prepare(
            'SELECT client_id, balance FROM clients
              WHERE referral_code = :code AND client_type != 1
              LIMIT 1 FOR UPDATE'
        );
        $find->execute(['code' => $referralCode]);
        $referrer = $find->fetch(PDO::FETCH_ASSOC);
        if (!$referrer || (int) $referrer['client_id'] === $referredId) {
            if ($ownTransaction) {
                $conn->rollBack();
            }
            return false;
        }

        if ($sourcePaymentId > 0) {
            $claim = $conn->prepare(
                'INSERT IGNORE INTO referral_awards (source_payment_id, referrer_id, referred_id, amount)
                 VALUES (:source, :referrer, :referred, :amount)'
            );
            $claim->execute([
                'source' => $sourcePaymentId,
                'referrer' => (int) $referrer['client_id'],
                'referred' => $referredId,
                'amount' => $commission,
            ]);
            if ($claim->rowCount() !== 1) {
                if ($ownTransaction) {
                    $conn->rollBack();
                }
                return false;
            }
        }

        $credit = $conn->prepare('UPDATE clients SET balance = balance + :amount WHERE client_id = :id');
        $credit->execute(['amount' => $commission, 'id' => (int) $referrer['client_id']]);

        $note = 'Referral Amount of Referred Client id : ' . $referredId;
        $now = date('Y-m-d H:i:s');
        $insert = $conn->prepare(
            'INSERT INTO payments SET
             client_id=:client_id, client_balance=:client_balance, payment_amount=:amount,
             payment_method=0, payment_status=3, payment_delivery=2, payment_mode="Manuel",
             payment_note=:note, payment_extra=:note2, payment_bank=0,
             payment_create_date=:created, payment_update_date=:updated, payment_ip=:ip'
        );
        $insert->execute([
            'client_id' => (int) $referrer['client_id'],
            'client_balance' => moneyRound(moneyAdd((string) $referrer['balance'], $commission), 2),
            'amount' => $commission,
            'note' => $note,
            'note2' => $note,
            'created' => $now,
            'updated' => $now,
            'ip' => function_exists('GetIP') ? (string) GetIP() : 'cron',
        ]);

        if ($ownTransaction) {
            $conn->commit();
        }
        return true;
    } catch (Throwable $e) {
        if ($ownTransaction && $conn->inTransaction()) {
            $conn->rollBack();
        }
        if (!$ownTransaction) { throw $e; }
        error_log('[referral] award failed for referred client ' . $referredId . ': ' . $e->getMessage());
        return false;
    }
}
