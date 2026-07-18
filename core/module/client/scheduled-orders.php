<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/scheduled_orders.php';
require_once __DIR__ . '/../../lib/neworder_page.php';

error_log('[SCHEDULED-PAGE] ====== Page entry ====== client_id=' . (int) ($user['client_id'] ?? 0) . ' method=' . ($_SERVER['REQUEST_METHOD'] ?? '?') . ' route=' . (route(1) ?: '/'));

if (($_SESSION['neira_userlogin'] ?? 0) !== 1 || (int) ($user['client_type'] ?? 1) === 1) {
    error_log('[SCHEDULED-PAGE] Auth failed — redirecting to logout');
    header('Location:' . site_url('logout'));
    exit();
}
if ((int) ($settings['sms_verify'] ?? 1) === 2 && (int) ($user['sms_verify'] ?? 1) !== 2) {
    error_log('[SCHEDULED-PAGE] SMS verify required — redirecting');
    header('Location:' . site_url('verify/sms'));
    exit();
}
if ((int) ($settings['mail_verify'] ?? 1) === 2 && (int) ($user['mail_verify'] ?? 1) !== 2) {
    error_log('[SCHEDULED-PAGE] Mail verify required — redirecting');
    header('Location:' . site_url('verify/mail'));
    exit();
}
if (!scheduledOrdersModuleEnabled($conn)) {
    error_log('[SCHEDULED-PAGE] Module disabled — showing 404');
    require PATH . '/core/temp/404.php';
    exit();
}
error_log('[SCHEDULED-PAGE] Auth and module checks passed');

$title = 'Scheduled Orders';
$clientId = (int) $user['client_id'];
$message = (string) ($_SESSION['scheduled_orders_success'] ?? '');
$messageType = $message !== '' ? 'success' : '';
if ($message !== '') {
    error_log('[SCHEDULED-PAGE] Session success message present: ' . substr($message, 0, 120));
}
unset($_SESSION['scheduled_orders_success']);
if (!empty($_SESSION['data']['neworder_error'])) {
    $message = (string) $_SESSION['data']['neworder_error'];
    $messageType = 'error';
    error_log('[SCHEDULED-PAGE] Session neworder_error present: ' . substr($message, 0, 120));
    unset($_SESSION['data']['neworder_error']);
}

if (route(1) === 'cancel') {
    error_log('[SCHEDULED-PAGE] Cancel route triggered — schedule_id_raw=' . (route(2) ?: 'none') . ' method=' . ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        error_log('[SCHEDULED-PAGE] Cancel rejected — not POST (got ' . ($_SERVER['REQUEST_METHOD'] ?? '?') . ')');
        http_response_code(405);
        exit('Method not allowed');
    }
    if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
        error_log('[SCHEDULED-PAGE] Cancel rejected — CSRF token mismatch. session_token_len=' . strlen((string) ($_SESSION['csrf_token'] ?? '')) . ' post_token_len=' . strlen((string) ($_POST['csrf_token'] ?? '')));
        $message = 'Your session expired. Please try again.';
        $messageType = 'error';
    } elseif (!preg_match('/^[1-9]\d*$/', (string) route(2))) {
        error_log('[SCHEDULED-PAGE] Cancel rejected — invalid schedule_id pattern: ' . (route(2) ?: 'empty'));
        $message = 'Invalid scheduled order.';
        $messageType = 'error';
    } else {
        $scheduleId = (int) route(2);
        error_log('[SCHEDULED-PAGE] Cancel attempt — schedule_id=' . $scheduleId . ' client_id=' . $clientId);
        try {
            error_log('[SCHEDULED-PAGE] Cancel — BEGIN transaction');
            $conn->beginTransaction();
            $scheduleStmt = $conn->prepare(
                "SELECT schedule_id, expected_charge, payload FROM scheduled_orders
                 WHERE schedule_id = :id AND client_id = :client_id AND status = 'scheduled' FOR UPDATE",
            );
            $scheduleStmt->execute(['id' => $scheduleId, 'client_id' => $clientId]);
            $scheduledOrder = $scheduleStmt->fetch(PDO::FETCH_ASSOC);
            if (!$scheduledOrder) {
                error_log('[SCHEDULED-PAGE] Cancel — order not found or not in scheduled state for id=' . $scheduleId);
                throw new RuntimeException('This scheduled order has already been submitted or cancelled.');
            }
            error_log('[SCHEDULED-PAGE] Cancel — order found: charge=' . (float) $scheduledOrder['expected_charge'] . ' payload_len=' . strlen((string) $scheduledOrder['payload']));

            $cancel = $conn->prepare(
                "UPDATE scheduled_orders SET status = 'canceled', canceled_at = NOW(), refunded_at = NOW(), updated_at = NOW()
                 WHERE schedule_id = :id AND status = 'scheduled'",
            );
            $cancel->execute(['id' => $scheduleId]);
            if ($cancel->rowCount() !== 1) {
                error_log('[SCHEDULED-PAGE] Cancel — rowCount=' . $cancel->rowCount() . ' (expected 1), order likely already modified');
                throw new RuntimeException('This scheduled order can no longer be cancelled.');
            }
            error_log('[SCHEDULED-PAGE] Cancel — status updated to canceled');

            $charge = (float) $scheduledOrder['expected_charge'];
            $payload = json_decode((string) $scheduledOrder['payload'], true);
            $isSubscription = is_array($payload) && !empty($payload['is_subscription']);
            if ($charge > 0 && !$isSubscription) {
                error_log('[SCHEDULED-PAGE] Cancel — refunding charge=' . $charge . ' to client_id=' . $clientId);
                // Native prepared statements reject duplicate named params; use unique names.
                $refund = $conn->prepare(
                    'UPDATE clients SET balance = balance + :charge_bal, spent = spent - :charge_spent WHERE client_id = :client_id',
                );
                $refund->execute(['charge_bal' => $charge, 'charge_spent' => $charge, 'client_id' => $clientId]);
                if ($refund->rowCount() !== 1) {
                    error_log('[SCHEDULED-PAGE] Cancel — WARNING: balance refund rowCount=' . $refund->rowCount() . ' (expected 1)');
                }
                $report = $conn->prepare(
                    'INSERT INTO client_report SET client_id = :client_id, action = :action, report_ip = :ip, report_date = NOW()',
                );
                $report->execute([
                    'client_id' => $clientId,
                    'action' => $charge . ' balance refunded for cancelled scheduled order #' . $scheduleId . '.',
                    'ip' => function_exists('GetIP') ? GetIP() : '',
                ]);
                error_log('[SCHEDULED-PAGE] Cancel — refund complete, report inserted');
            } else {
                error_log('[SCHEDULED-PAGE] Cancel — no refund needed (charge=' . $charge . ' isSubscription=' . ($isSubscription ? 'true' : 'false') . ')');
            }
            $conn->commit();
            error_log('[SCHEDULED-PAGE] Cancel — COMMIT success for schedule_id=' . $scheduleId);
            $message = 'Scheduled order #' . $scheduleId . ' was cancelled' . ($charge > 0 && !$isSubscription ? ' and its reserved balance was refunded.' : '.') ;
            $messageType = 'success';
        } catch (Throwable $exception) {
            if ($conn->inTransaction()) {
                error_log('[SCHEDULED-PAGE] Cancel — ROLLBACK due to exception: ' . $exception->getMessage());
                $conn->rollBack();
            }
            error_log('[SCHEDULED-PAGE] Cancel — FAILED schedule_id=' . $scheduleId . ' exception_class=' . get_class($exception) . ' message=' . $exception->getMessage() . ' file=' . $exception->getFile() . ':' . $exception->getLine());
            $message = 'Unable to cancel this scheduled order. Please try again.';
            $messageType = 'error';
        }
    }
}

$list = $conn->prepare(
    "SELECT so.*, s.service_name
     FROM scheduled_orders so
     LEFT JOIN services s ON s.service_id = so.service_id
     WHERE so.client_id = :client_id
     ORDER BY FIELD(so.status, 'scheduled', 'processing', 'submitted', 'failed', 'canceled'), so.scheduled_for ASC, so.schedule_id DESC",
);
$list->execute(['client_id' => $clientId]);
$scheduledOrders = $list->fetchAll(PDO::FETCH_ASSOC);
error_log('[SCHEDULED-PAGE] Listing query — client_id=' . $clientId . ' row_count=' . count($scheduledOrders));

$decodeFailures = 0;
$timezoneFallbacks = 0;
foreach ($scheduledOrders as &$scheduledOrder) {
    $payload = json_decode((string) $scheduledOrder['payload'], true);
    if (!is_array($payload)) {
        $decodeFailures++;
        error_log('[SCHEDULED-PAGE] Payload decode failed for schedule_id=' . $scheduledOrder['schedule_id'] . ' status=' . $scheduledOrder['status']);
        $payload = [];
    } else {
        $payload = $payload;
    }
    $scheduledOrder['service_name'] = (string) ($scheduledOrder['service_name'] ?: ($payload['service_name'] ?? 'Unavailable service'));
    $scheduledOrder['quantity'] = (string) ($payload['quantity'] ?? '—');
    $scheduledOrder['link'] = (string) ($payload['link'] ?? $scheduledOrder['order_url_norm']);
    $scheduledOrder['scheduled_for_display'] = (string) $scheduledOrder['scheduled_for'];
    if (!empty($payload['schedule_timezone'])) {
        try {
            $scheduledOrder['scheduled_for_display'] = (new DateTimeImmutable((string) $scheduledOrder['scheduled_for'], new DateTimeZone(date_default_timezone_get())))
                ->setTimezone(new DateTimeZone((string) $payload['schedule_timezone']))
                ->format('M j, Y g:i A');
        } catch (Throwable $exception) {
            $timezoneFallbacks++;
            error_log('[SCHEDULED-PAGE] Timezone conversion failed for schedule_id=' . $scheduledOrder['schedule_id'] . ' tz=' . $payload['schedule_timezone'] . ' — ' . $exception->getMessage());
        }
    }
    $scheduledOrder['charge_display'] = rateFormat((float) $scheduledOrder['expected_charge'] * (float) ($currency['value'] ?? 1));
    $scheduledOrder['can_cancel'] = $scheduledOrder['status'] === 'scheduled';
}
unset($scheduledOrder);
if ($decodeFailures > 0 || $timezoneFallbacks > 0) {
    error_log('[SCHEDULED-PAGE] Data processing issues: decode_failures=' . $decodeFailures . ' timezone_fallbacks=' . $timezoneFallbacks);
}

// Reuse the established service data source and client-specific prices for the scheduler form.
$categoriesById = [];
foreach (neworderFetchVisibleServices($conn, $clientId) as $row) {
    $categoryId = (int) $row['category_id'];
    if (!isset($categoriesById[$categoryId])) {
        $categoriesById[$categoryId] = [
            'category_id' => $categoryId,
            'category_name' => (string) $row['category_name'],
            'category_icon' => (string) $row['category_icon'],
            'services' => [],
        ];
    }
    $localized = json_decode((string) ($row['name_lang'] ?? ''), true);
    $categoriesById[$categoryId]['services'][] = [
        'service_id' => (int) $row['service_id'],
        'service_name' => is_array($localized) && !empty($localized[$user['lang'] ?? 'en'])
            ? (string) $localized[$user['lang'] ?? 'en']
            : (string) $row['service_name'],
    ];
}
error_log('[SCHEDULED-PAGE] Categories for form — category_count=' . count($categoriesById) . ' total_services=' . array_sum(array_map(fn($c) => count($c['services']), $categoriesById)));

$GLOBALS['controllerData'] = [
    'title' => $title,
    'scheduledOrders' => $scheduledOrders,
    'scheduledOrdersMessage' => $message,
    'scheduledOrdersMessageType' => $messageType,
    'categories' => array_values($categoriesById),
    'serviceCategory' => array_values($categoriesById),
];
error_log('[SCHEDULED-PAGE] ====== Page exit ====== orders_listed=' . count($scheduledOrders) . ' message_type=' . ($messageType ?: 'none') . ' categories=' . count($categoriesById));
