<?php
declare(strict_types=1);

/** A missing or ambiguous reservation type cannot safely be refunded or submitted. */
function scheduledOrdersIsSubscription(array $payload): bool
{
    if (!array_key_exists('is_subscription', $payload) || !is_bool($payload['is_subscription'])) {
        throw new RuntimeException('Scheduled order reservation type is missing or invalid; manual review required.');
    }
    return $payload['is_subscription'];
}

/** Helpers shared by the order form and scheduled-order pages. */
function scheduledOrdersModuleEnabled($conn): bool
{
    $stmt = $conn->prepare("SELECT status FROM modules WHERE id = 13 LIMIT 1");
    $stmt->execute();
    $status = $stmt->fetchColumn();
    $enabled = $status !== false && (int) $status === 2;
    error_log('[SCHEDULED-LIB] Module enabled check — raw_status=' . var_export($status, true) . ' result=' . ($enabled ? 'true' : 'false'));
    return $enabled;
}

function scheduledOrdersParseDateTime(string $value, string $timezone = ''): ?string
{
    $value = trim($value);
    error_log('[SCHEDULED-LIB] Validating schedule');
    try {
        $timezoneObject = $timezone !== '' ? new DateTimeZone($timezone) : new DateTimeZone(date_default_timezone_get());
    } catch (Throwable $exception) {
        error_log('[SCHEDULED-LIB] Invalid timezone');
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $value, $timezoneObject);
    $errors = DateTimeImmutable::getLastErrors();
    if ($date === false || ($errors !== false && ((int) $errors['warning_count'] > 0 || (int) $errors['error_count'] > 0))) {
        $warnCount = is_array($errors) ? (int) ($errors['warning_count'] ?? 0) : 0;
        $errCount = is_array($errors) ? (int) ($errors['error_count'] ?? 0) : 0;
        error_log('[SCHEDULED-LIB] ParseDateTime — PARSE FAILED: date_false=' . ($date === false ? 'true' : 'false') . ' warnings=' . $warnCount . ' errors=' . $errCount);
        return null;
    }

    // Cron runs every minute. Requiring a small lead time makes the selected time reliable.
    $minTime = new DateTimeImmutable('+1 minute', $timezoneObject);
    if ($date <= $minTime) {
        error_log('[SCHEDULED-LIB] ParseDateTime — REJECTED: date <= now+1min (date="' . $date->format('Y-m-d H:i:s') . '" min="' . $minTime->format('Y-m-d H:i:s') . '")');
        return null;
    }
    $result = $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    error_log('[SCHEDULED-LIB] ParseDateTime — SUCCESS: result="' . $result . '"');
    return $result;
}

/**
 * Store an already validated order as a scheduled order and reserve its charge.
 * The payload is a snapshot so a later service-price change cannot alter it.
 */
function scheduledOrdersCreate(
    $conn,
    array $user,
    array $service,
    array $payload,
    float $charge,
    string $scheduledFor,
    string $requestKey,
): int {
    $clientId = (int) $user['client_id'];
    $normalisedLink = (string) ($payload['normalized_link'] ?? '');
    $serviceId = (int) $service['service_id'];
    $isSubscription = scheduledOrdersIsSubscription($payload);

    error_log('[SCHEDULED-LIB] Create client_id=' . $clientId . ' service_id=' . $serviceId);

    $conn->beginTransaction();
    error_log('[SCHEDULED-LIB] Create — BEGIN transaction');
    try {
        $clientStmt = $conn->prepare(
            'SELECT balance, debit_limit, balance_type FROM clients WHERE client_id = :client_id FOR UPDATE',
        );
        $clientStmt->execute(['client_id' => $clientId]);
        $client = $clientStmt->fetch(PDO::FETCH_ASSOC);
        if (!$client) {
            error_log('[SCHEDULED-LIB] Create — client_id=' . $clientId . ' NOT FOUND');
            throw new RuntimeException('client_not_found');
        }
        error_log('[SCHEDULED-LIB] Client locked');

        $existingStmt = $conn->prepare('SELECT schedule_id, service_id, order_url_norm, scheduled_for, expected_charge, payload FROM scheduled_orders WHERE client_id = :client_id AND request_key = :request_key LIMIT 1');
        $existingStmt->execute(['client_id' => $clientId, 'request_key' => $requestKey]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            $existingPayload = json_decode((string) $existing['payload'], true);
            if ((int)$existing['service_id'] !== $serviceId || (string)$existing['order_url_norm'] !== $normalisedLink || (string)$existing['scheduled_for'] !== $scheduledFor || (string)$existing['expected_charge'] !== sprintf('%.8F', $charge) || !is_array($existingPayload) || $existingPayload != $payload) {
                throw new DomainException('request_key_conflict');
            }
            $conn->commit();
            return (int)$existing['schedule_id'];
        }

        if (!empty($service['deny_duplicates']) || !empty($service['instagram_second'])) {
            error_log('[SCHEDULED-LIB] Create — duplicate check enabled (deny_duplicates=' . (!empty($service['deny_duplicates']) ? 'true' : 'false') . ' instagram_second=' . (!empty($service['instagram_second']) ? 'true' : 'false') . ')');
            $duplicate = $conn->prepare(
                "SELECT 1 FROM orders
                  WHERE client_id = :dup_client_a AND service_id = :dup_service_a
                    AND order_url_norm = :dup_url_a
                    AND order_status IN ('pending','processing','inprogress')
                    AND (dripfeed_status IS NULL OR dripfeed_status = 'active')
                UNION ALL
                 SELECT 1 FROM scheduled_orders
                  WHERE client_id = :dup_client_b AND service_id = :dup_service_b
                    AND order_url_norm = :dup_url_b AND status IN ('scheduled','processing')
                 LIMIT 1",
            );
            $duplicate->execute([
                'dup_client_a' => $clientId,
                'dup_service_a' => $serviceId,
                'dup_url_a' => $normalisedLink,
                'dup_client_b' => $clientId,
                'dup_service_b' => $serviceId,
                'dup_url_b' => $normalisedLink,
            ]);
            if ($duplicate->fetchColumn() !== false) {
                error_log('[SCHEDULED-LIB] Duplicate detected');
                throw new DomainException('duplicate_order');
            }
            error_log('[SCHEDULED-LIB] Create — duplicate check passed');
        }

        $chargeImmediately = !$isSubscription;
        error_log('[SCHEDULED-LIB] Create — charge_immediately=' . ($chargeImmediately ? 'true' : 'false'));
        if ($chargeImmediately) {
            $insufficient = ((int) $client['balance_type'] === 2 && $charge > (float) $client['balance']) ||
                ((int) $client['balance_type'] === 1 && (float) $client['balance'] - $charge < -1 * (float) $client['debit_limit']);
            if ($insufficient) {
                error_log('[SCHEDULED-LIB] Insufficient balance');
                throw new DomainException('insufficient_balance');
            }
            error_log('[SCHEDULED-LIB] Create — balance check passed');
        }

        $insert = $conn->prepare(
            "INSERT INTO scheduled_orders
                (client_id, service_id, order_url_norm, scheduled_for, expected_charge, request_key, payload, status, created_at)
             VALUES
                (:client_id, :service_id, :url, :scheduled_for, :charge, :request_key, :payload, 'scheduled', NOW())",
        );
        $insert->execute([
            'client_id' => $clientId,
            'service_id' => $serviceId,
            'url' => $normalisedLink,
            'scheduled_for' => $scheduledFor,
            'charge' => $charge,
            'request_key' => $requestKey,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
        $scheduleId = (int) $conn->lastInsertId();
        error_log('[SCHEDULED-LIB] Create — INSERT success: schedule_id=' . $scheduleId . ' payload_size=' . strlen(json_encode($payload, JSON_THROW_ON_ERROR)));

        if ($chargeImmediately && $charge > 0) {
            error_log('[SCHEDULED-LIB] Create — deducting balance: charge=' . $charge);
            // Native prepared statements reject duplicate named params; use unique names.
            $balance = $conn->prepare(
                'UPDATE clients SET balance = balance - :charge_bal, spent = spent + :charge_spent WHERE client_id = :client_id',
            );
            $balance->execute(['charge_bal' => $charge, 'charge_spent' => $charge, 'client_id' => $clientId]);
            if ($balance->rowCount() !== 1) {
                throw new RuntimeException('Scheduled order balance reservation failed.');
            }

            // Use positional placeholders here. The panel runs native MySQL
            // prepares, and this keeps the audit insert compatible with both
            // PDO and the LoggedPDO wrapper without named-parameter edge cases.
            $report = $conn->prepare(
                'INSERT INTO client_report (client_id, action, report_ip, report_date) VALUES (?, ?, ?, NOW())',
            );
            $report->execute([
                $clientId,
                $charge . ' balance reserved for scheduled order #' . $scheduleId . '.',
                function_exists('GetIP') ? GetIP() : '',
            ]);
            error_log('[SCHEDULED-LIB] Create — balance deducted, report inserted');
        } else {
            error_log('[SCHEDULED-LIB] Create — no balance deduction (charge_immediately=' . ($chargeImmediately ? 'true' : 'false') . ' charge=' . $charge . ')');
        }

        $conn->commit();
        error_log('[SCHEDULED-LIB] Create — COMMIT success: schedule_id=' . $scheduleId);
        return $scheduleId;
    } catch (Throwable $exception) {
        if ($conn->inTransaction()) {
            error_log('[SCHEDULED-LIB] Create — ROLLBACK: exception_class=' . get_class($exception) . ' message=' . $exception->getMessage());
            $conn->rollBack();
        }
        error_log('[SCHEDULED-LIB] Create — FAILED: client_id=' . $clientId . ' service_id=' . $serviceId . ' charge=' . $charge . ' exception=' . $exception->getMessage());
        throw $exception;
    }
}
