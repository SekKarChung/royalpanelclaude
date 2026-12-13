<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/../../../../int/config.php';
if (empty($_GET['key']) || !hash_equals((string) $config['cron_secret_key'], (string) $_GET['key'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit(1);
}

try {
    $db = $config['db'];
    $conn = new PDO(
        "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4'),
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false],
    );
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database unavailable']);
    exit(1);
}

// S-CRON-04: keep SQL NOW() in the same timezone PHP writes timestamps in (APP_TIMEZONE).
$conn->exec("SET time_zone = '" . date('P') . "'");

$module = $conn->prepare('SELECT status FROM modules WHERE id = 13 LIMIT 1');
$module->execute();
$moduleStatus = $module->fetchColumn();
if ((int) $moduleStatus !== 2) {
    error_log('[SCHEDULED-CRON] Module disabled — status=' . var_export($moduleStatus, true));
    echo json_encode(['status' => 'ok', 'processed' => 0, 'message' => 'Module disabled']);
    exit();
}
error_log('[SCHEDULED-CRON] Module enabled');

require_once __DIR__ . '/cron_lock.php';
require_once __DIR__ . '/../../../lib/scheduled_orders.php';
require_once __DIR__ . '/../../../lib/money.php';
$lock = new CronLock('scheduled_orders');
if (!$lock->acquire()) {
    echo json_encode(['status' => 'ok', 'processed' => 0, 'message' => 'Already running']);
    exit();
}

/** Insert the same order representation created by the standard order form. */
function scheduledOrdersInsertOrder(PDO $conn, array $scheduled, array $payload): int
{
    $now = date('Y.m.d H:i:s');
    // Exact decimal string (money.php): DECIMAL columns take it as-is, no float rounding.
    $price = moneyNormalize($payload['price'] ?? $scheduled['expected_charge']);
    $isSubscription = scheduledOrdersIsSubscription($payload);
    $isApi = !empty($payload['is_api']);
    $dripfeed = (int) ($payload['dripfeed'] ?? 1);
    $runs = max(1, (int) ($payload['runs'] ?? 1));
    $interval = max(0, (int) ($payload['interval'] ?? 0));
    $scheduleId = (int) $scheduled['schedule_id'];

    error_log('[SCHEDULED-CRON] InsertOrder — schedule_id=' . $scheduleId . ' price=' . $price . ' is_subscription=' . ($isSubscription ? 'true' : 'false') . ' is_api=' . ($isApi ? 'true' : 'false') . ' dripfeed=' . $dripfeed . ' quantity=' . (int) ($payload['quantity'] ?? 0));
    $values = [
        'order_request_key' => hash('sha256', 'scheduled-order:' . (int) $scheduled['schedule_id']),
        'order_url_norm' => (string) $scheduled['order_url_norm'],
        'order_extras' => (string) ($payload['order_extras'] ?? ''),
        'order_where' => 'site',
        'order_start' => '0',
        'order_error' => '-',
        'order_detail' => (string) ($payload['order_detail'] ?? ''),
        'client_id' => (int) $scheduled['client_id'],
        'api_orderid' => 0,
        'service_id' => (int) $scheduled['service_id'],
        'order_quantity' => (int) ($payload['quantity'] ?? 0),
        'order_charge' => $isSubscription ? 0 : $price,
        'order_url' => (string) ($payload['link'] ?? ''),
        'order_create' => $now,
        'last_check' => $now,
        'order_api' => $isApi ? (int) ($payload['service_api'] ?? 0) : 0,
        'api_serviceid' => $isApi ? (int) ($payload['api_service'] ?? 0) : 0,
        'subscriptions_type' => (int) ($payload['subscriptions_type'] ?? 1),
        'dripfeed_id' => 0,
        'dripfeed' => 1,
        'api_charge' => 0,
        'api_currencycharge' => 1,
        'order_profit' => $isApi ? 0 : $price,
    ];

    if ($isSubscription) {
        $values = array_merge($values, [
            'subscriptions_status' => 'active', 'subscriptions_username' => (string) ($payload['username'] ?? ''),
            'subscriptions_posts' => (int) ($payload['posts'] ?? 0), 'subscriptions_old_posts' => (int) ($payload['old_posts'] ?? 0),
            'subscriptions_delay' => (int) ($payload['delay'] ?? 0), 'subscriptions_min' => (int) ($payload['minimum'] ?? 0),
            'subscriptions_max' => (int) ($payload['maximum'] ?? 0), 'subscriptions_expiry' => $payload['expiry'] ?? null,
            'subscriptions_delivery' => 0,
        ]);
    } elseif ($dripfeed === 2) {
        $values = array_merge($values, [
            'dripfeed' => 2, 'dripfeed_totalcharges' => $price, 'dripfeed_runs' => $runs,
            'dripfeed_interval' => $interval, 'dripfeed_totalquantity' => (int) ($payload['quantity'] ?? 0) * $runs,
            'dripfeed_delivery' => 0, 'last_check' => date('Y-m-d H:i:s', time() - $interval * 60 - 10),
        ]);
    }

    $columns = array_keys($values);
    $sql = 'INSERT INTO orders (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')';
    $insert = $conn->prepare($sql);
    $insert->execute($values);
    $orderId = (int) $conn->lastInsertId();
    error_log('[SCHEDULED-CRON] InsertOrder — SUCCESS: order_id=' . $orderId . ' schedule_id=' . $scheduleId);
    return $orderId;
}

function scheduledOrdersFailAndRefund(PDO $conn, int $scheduleId, string $reason): void
{
    error_log('[SCHEDULED-CRON] FailAndRefund — schedule_id=' . $scheduleId . ' reason=' . $reason);
    $conn->beginTransaction();
    try {
        $row = $conn->prepare("SELECT client_id, expected_charge, payload FROM scheduled_orders WHERE schedule_id = :id AND status = 'processing' FOR UPDATE");
        $row->execute(['id' => $scheduleId]);
        $scheduled = $row->fetch(PDO::FETCH_ASSOC);
        if (!$scheduled) {
            error_log('[SCHEDULED-CRON] FailAndRefund — order not found or not processing for schedule_id=' . $scheduleId);
            $conn->rollBack();
            return;
        }
        $charge = (string) $scheduled['expected_charge'];
        $payload = json_decode((string) $scheduled['payload'], true);
        if (!is_array($payload)) throw new RuntimeException('Cannot determine reservation type from invalid scheduled order payload; manual review required.');
        $isSubscription = scheduledOrdersIsSubscription($payload);
        error_log('[SCHEDULED-CRON] FailAndRefund — charge=' . $charge . ' is_subscription=' . ($isSubscription ? 'true' : 'false') . ' client_id=' . (int) $scheduled['client_id']);
        if (moneyCmp($charge, '0') > 0 && !$isSubscription) {
            error_log('[SCHEDULED-CRON] FailAndRefund — refunding charge=' . $charge . ' to client_id=' . (int) $scheduled['client_id']);
            // Native prepared statements reject duplicate named params; use unique names.
            $refund = $conn->prepare('UPDATE clients SET balance = balance + :charge_bal, spent = spent - :charge_spent WHERE client_id = :client_id');
            $refund->execute(['charge_bal' => $charge, 'charge_spent' => $charge, 'client_id' => (int) $scheduled['client_id']]);
            if ($refund->rowCount() !== 1) throw new RuntimeException('Scheduled order refund account unavailable.');
            $report = $conn->prepare('INSERT INTO client_report SET client_id = :client_id, action = :action, report_ip = \'\', report_date = NOW()');
            $report->execute(['client_id' => (int) $scheduled['client_id'], 'action' => $charge . ' balance refunded for failed scheduled order #' . $scheduleId . '.']);
            error_log('[SCHEDULED-CRON] FailAndRefund — refund complete');
        } else {
            error_log('[SCHEDULED-CRON] FailAndRefund — no refund (charge=' . $charge . ' is_subscription=' . ($isSubscription ? 'true' : 'false') . ')');
        }
        $fail = $conn->prepare("UPDATE scheduled_orders SET status = 'failed', failure_reason = :reason, refunded_at = NOW(), updated_at = NOW() WHERE schedule_id = :id AND status = 'processing'");
        $fail->execute(['reason' => substr($reason, 0, 255), 'id' => $scheduleId]);
        $conn->commit();
        error_log('[SCHEDULED-CRON] FailAndRefund — COMMIT: status set to failed for schedule_id=' . $scheduleId);
    } catch (Throwable $exception) {
        if ($conn->inTransaction()) {
            error_log('[SCHEDULED-CRON] FailAndRefund — ROLLBACK (inner exception): ' . $exception->getMessage());
            $conn->rollBack();
        }
        error_log('[SCHEDULED-CRON] FailAndRefund — CRITICAL: double failure for schedule_id=' . $scheduleId . ' original_reason=' . $reason . ' inner_exception=' . $exception->getMessage());
    }
}

// A crash after a claim must not leave a customer's order stuck forever.
$recoveryCount = $conn->exec("UPDATE scheduled_orders SET status = 'scheduled', processing_started_at = NULL WHERE status = 'processing' AND processing_started_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
if ($recoveryCount > 0) {
    error_log('[SCHEDULED-CRON] Recovery — unstuck ' . $recoveryCount . ' orders stuck in processing > 5 min');
}
$due = $conn->query("SELECT schedule_id FROM scheduled_orders WHERE status = 'scheduled' AND scheduled_for <= NOW() ORDER BY scheduled_for ASC LIMIT 25")->fetchAll(PDO::FETCH_COLUMN);
$processed = 0;
$failed = 0;
$skipped = 0;
error_log('[SCHEDULED-CRON] ====== Processing run START ====== due_count=' . count($due));

foreach ($due as $id) {
    try {
        $claim = $conn->prepare("UPDATE scheduled_orders SET status = 'processing', processing_started_at = NOW(), updated_at = NOW() WHERE schedule_id = :id AND status = 'scheduled' AND scheduled_for <= NOW()");
        $claim->execute(['id' => (int) $id]);
        if ($claim->rowCount() !== 1) {
            $skipped++;
            error_log('[SCHEDULED-CRON] Claim — SKIPPED schedule_id=' . $id . ' (rowCount=' . $claim->rowCount() . ', likely claimed by parallel run or already processed)');
            continue;
        }
        error_log('[SCHEDULED-CRON] Claim — SUCCESS schedule_id=' . $id);

        $conn->beginTransaction();
        $row = $conn->prepare("SELECT * FROM scheduled_orders WHERE schedule_id = :id AND status = 'processing' FOR UPDATE");
        $row->execute(['id' => (int) $id]);
        $scheduled = $row->fetch(PDO::FETCH_ASSOC);
        $payload = $scheduled ? json_decode((string) $scheduled['payload'], true) : null;
        if (!$scheduled || !is_array($payload)) {
            error_log('[SCHEDULED-CRON] Validate — INVALID DATA: schedule_id=' . $id . ' has_scheduled=' . ($scheduled ? 'true' : 'false') . ' payload_is_array=' . (is_array($payload) ? 'true' : 'false'));
            throw new RuntimeException('Invalid scheduled order data.');
        }
        error_log('[SCHEDULED-CRON] Validate — OK: schedule_id=' . $id . ' client_id=' . (int) $scheduled['client_id'] . ' service_id=' . (int) $scheduled['service_id'] . ' scheduled_for=' . $scheduled['scheduled_for']);

        $client = $conn->prepare('SELECT client_id FROM clients WHERE client_id = :client_id FOR UPDATE');
        $client->execute(['client_id' => (int) $scheduled['client_id']]);
        if (!$client->fetchColumn()) {
            error_log('[SCHEDULED-CRON] Client check — NOT FOUND: client_id=' . (int) $scheduled['client_id']);
            throw new RuntimeException('Customer account is unavailable.');
        }
        error_log('[SCHEDULED-CRON] Client check — OK: client_id=' . (int) $scheduled['client_id']);

        $service = $conn->prepare('SELECT s.service_id FROM services s INNER JOIN categories c ON c.category_id = s.category_id WHERE s.service_id = :service_id AND s.service_type = 2 AND c.category_type = 2 LIMIT 1');
        $service->execute(['service_id' => (int) $scheduled['service_id']]);
        if (!$service->fetchColumn()) {
            error_log('[SCHEDULED-CRON] Service check — NOT AVAILABLE: service_id=' . (int) $scheduled['service_id']);
            throw new RuntimeException('The scheduled service is no longer available.');
        }
        error_log('[SCHEDULED-CRON] Service check — OK: service_id=' . (int) $scheduled['service_id']);

        if (!empty($payload['deny_duplicates'])) {
            error_log('[SCHEDULED-CRON] Duplicate check schedule_id=' . $id);
            $duplicate = $conn->prepare(
                "SELECT 1 FROM orders
                  WHERE client_id = :dup_client_a AND service_id = :dup_service_a
                    AND TRIM(TRAILING '/' FROM order_url) = :dup_url_a AND order_create >= (NOW() - INTERVAL 90 DAY)
                    AND order_status IN ('pending','processing','inprogress')
                 UNION ALL
                 SELECT 1 FROM scheduled_orders
                  WHERE client_id = :dup_client_b AND service_id = :dup_service_b
                    AND order_url_norm = :dup_url_b AND status IN ('scheduled','processing')
                    AND schedule_id <> :current_schedule_id
                 LIMIT 1",
            );
            $duplicate->execute([
                'dup_client_a' => (int) $scheduled['client_id'],
                'dup_service_a' => (int) $scheduled['service_id'],
                'dup_url_a' => (string) $scheduled['order_url_norm'],
                'dup_client_b' => (int) $scheduled['client_id'],
                'dup_service_b' => (int) $scheduled['service_id'],
                'dup_url_b' => (string) $scheduled['order_url_norm'],
                'current_schedule_id' => (int) $scheduled['schedule_id'],
            ]);
            if ($duplicate->fetchColumn()) {
                error_log('[SCHEDULED-CRON] Duplicate check — DUPLICATE DETECTED for schedule_id=' . $id);
                throw new RuntimeException('A duplicate active or scheduled order exists for this link.');
            }
            error_log('[SCHEDULED-CRON] Duplicate check — passed for schedule_id=' . $id);
        }

        $orderId = scheduledOrdersInsertOrder($conn, $scheduled, $payload);
        $done = $conn->prepare("UPDATE scheduled_orders SET status = 'submitted', submitted_order_id = :order_id, updated_at = NOW() WHERE schedule_id = :id AND status = 'processing'");
        $done->execute(['order_id' => $orderId, 'id' => (int) $scheduled['schedule_id']]);
        if ($done->rowCount() !== 1) {
            error_log('[SCHEDULED-CRON] Finalize — rowCount=' . $done->rowCount() . ' (expected 1) for schedule_id=' . $id);
            throw new RuntimeException('Could not finalize the scheduled order.');
        }
        $conn->commit();
        $processed++;
        error_log('[SCHEDULED-CRON] Process — SUCCESS: schedule_id=' . $id . ' → order_id=' . $orderId);
    } catch (Throwable $exception) {
        if ($conn->inTransaction()) {
            error_log('[SCHEDULED-CRON] Process — ROLLBACK schedule_id=' . $id . ': ' . $exception->getMessage());
            $conn->rollBack();
        }
        $failed++;
        error_log('[SCHEDULED-CRON] Process — FAILED schedule_id=' . $id . ' exception_class=' . get_class($exception) . ' message=' . $exception->getMessage());
        scheduledOrdersFailAndRefund($conn, (int) $id, $exception->getMessage());
    }
}

error_log('[SCHEDULED-CRON] ====== Processing run END ====== due=' . count($due) . ' processed=' . $processed . ' failed=' . $failed . ' skipped=' . $skipped);
// A refund failure leaves a processing row for reconciliation. Keep the job
// unhealthy on subsequent runs too, until that row is safely resolved.
$unresolved = (int) $conn->query("SELECT COUNT(*) FROM scheduled_orders WHERE status = 'processing'")->fetchColumn();
if ($unresolved > 0) {
    error_log('[SCHEDULED-CRON] Unresolved processing orders require attention: ' . $unresolved);
    http_response_code(503);
    echo json_encode(['status' => 'error', 'processed' => $processed, 'unresolved' => $unresolved]);
    exit(1);
}
echo json_encode(['status' => 'ok', 'processed' => $processed]);
