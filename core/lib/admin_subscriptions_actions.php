<?php
/**
 * Admin subscriptions: POST actions + text diagnostics. Included by core/module/admin/subscriptions.php.
 * Scope vars: $conn (PDO), $user (array), route(). Every branch ends with exit().
 */
require_once PATH . '/core/lib/subscription_actions.php';

if (!function_exists('subs_admin_flash')) {
    function subs_admin_flash(bool $ok, string $text): void
    {
        $_SESSION['admin_flash']['subscriptions'] = $ok
            ? ['success' => true, 'successText' => $text]
            : ['error' => true, 'errorText' => $text];
    }
    function subs_admin_redirect(): void
    {
        $back = 'admin/subscriptions';
        if (isset($_POST['return_to']) && is_string($_POST['return_to'])
            && preg_match('#^admin/subscriptions(/[0-9]{1,6})?(/[a-z]+)?(\?[A-Za-z0-9_=&%.+\-]*)?$#', $_POST['return_to'])) {
            $back = $_POST['return_to'];
        }
        header('Location:' . site_url($back));
        exit();
    }
    function subs_tail_lines(string $file, int $maxBytes = 65536): array
    {
        $size = @filesize($file);
        if ($size === false || $size === 0) { return []; }
        $fh = @fopen($file, 'rb');
        if (!$fh) { return []; }
        if ($size > $maxBytes) { fseek($fh, -$maxBytes, SEEK_END); }
        $chunk = stream_get_contents($fh);
        fclose($fh);
        return preg_split('/\r\n|\r|\n/', (string) $chunk, -1, PREG_SPLIT_NO_EMPTY);
    }
}

$subsAccess = !empty($user['access']['subscriptions']);
if (!$subsAccess) { return; }

$subsAct = route(2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPosted = (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) ? $_POST['csrf_token'] : '';
    if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrfPosted)) {
        subs_admin_flash(false, 'Invalid security token. Please try again.');
        subs_admin_redirect();
    }

    // ---- single status change ----
    $singleMap = [
        'subscriptions_pause'    => 'paused',
        'subscriptions_complete' => 'completed',
        'subscriptions_active'   => 'active',
        'subscriptions_canceled' => 'canceled',
    ];
    if (isset($singleMap[$subsAct])) {
        $id = (int) route(3);
        $res = subs_change_status($conn, $id, $singleMap[$subsAct], null, $singleMap[$subsAct] === 'canceled');
        subs_admin_flash($res['ok'], $res['ok']
            ? 'Subscription #' . $id . ' is now ' . subs_status_label($singleMap[$subsAct]) . '.' . $res['msg']
            : $res['msg']);
        subs_admin_redirect();
    }

    // ---- bulk status change ----
    if ($subsAct === 'multi-action') {
        $bulk = (isset($_POST['bulkStatus']) && is_string($_POST['bulkStatus'])) ? $_POST['bulkStatus'] : '';
        if (!in_array($bulk, ['active', 'paused', 'completed', 'canceled'], true)) {
            subs_admin_flash(false, 'Invalid status value for bulk operation.');
            subs_admin_redirect();
        }
        $picked = (isset($_POST['order']) && is_array($_POST['order'])) ? $_POST['order'] : [];
        $ids = [];
        foreach ($picked as $oid => $flag) {
            if ((string) $flag === '1' && (int) $oid > 0) { $ids[(int) $oid] = true; }
        }
        $ids = array_slice(array_keys($ids), 0, 200);
        $okCount = 0;
        $skipped = [];
        foreach ($ids as $oid) {
            $res = subs_change_status($conn, $oid, $bulk, null, $bulk === 'canceled');
            if ($res['ok']) { $okCount++; } else { $skipped[] = $res['msg']; }
        }
        $text = 'Updated ' . $okCount . ' subscription(s) to ' . subs_status_label($bulk) . '.';
        if ($skipped) {
            $text .= ' Skipped ' . count($skipped) . ': ' . implode(' ', array_slice($skipped, 0, 5));
        }
        subs_admin_flash($okCount > 0 || !$skipped, $text);
        subs_admin_redirect();
    }

    // ---- set end date ----
    if ($subsAct === 'set_expiry') {
        $id  = (int) route(3);
        $raw = (isset($_POST['expiry']) && is_string($_POST['expiry'])) ? trim($_POST['expiry']) : '';
        $expiry = null; // NULL = no end date
        if ($raw !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $raw);
            if (!$d || $d->format('Y-m-d') !== $raw) {
                subs_admin_flash(false, 'Invalid date format. Use YYYY-MM-DD (e.g. 2026-12-31).');
                subs_admin_redirect();
            }
            if ($raw < date('Y-m-d')) {
                subs_admin_flash(false, 'End date must be today or later.');
                subs_admin_redirect();
            }
            $expiry = $raw;
        }
        $st = $conn->prepare("SELECT o.subscriptions_status, o.api_orderid, s.api_servicetype
                              FROM orders o LEFT JOIN services s ON s.service_id = o.service_id
                              WHERE o.order_id = :id AND o.subscriptions_type = '2'
                                AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)");
        $st->execute(['id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            subs_admin_flash(false, 'Subscription #' . $id . ' not found.');
            subs_admin_redirect();
        }
        $reviveExpired = ($row['subscriptions_status'] === 'expired')
            && !($row['api_servicetype'] === 'Subscription reselling' && (int) $row['api_orderid'] !== 0);
        $upd = $conn->prepare("UPDATE orders
                               SET subscriptions_expiry = :expiry,
                                   subscriptions_status = CASE WHEN :revive = 1 THEN 'active' ELSE subscriptions_status END
                               WHERE order_id = :id AND subscriptions_type = '2'
                                 AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)");
        $upd->bindValue(':expiry', $expiry, $expiry === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $upd->bindValue(':revive', $reviveExpired ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':id', $id, PDO::PARAM_INT);
        $upd->execute();
        subs_admin_flash(true, 'End date for #' . $id . ' ' . ($expiry === null ? 'removed.' : 'set to ' . $expiry . '.')
            . ($reviveExpired ? ' Subscription re-activated.' : ''));
        subs_admin_redirect();
    }

    // ---- force refetch (unstick) ----
    if ($subsAct === 'force-refetch') {
        $rawIds = (isset($_POST['id']) && is_string($_POST['id'])) ? $_POST['id'] : (string) route(3);
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)), function ($v) { return $v > 0; }))), 0, 100);
        $resetCount = 0;
        foreach ($ids as $sid) {
            $svc = $conn->prepare("SELECT s.api_servicetype, o.api_orderid, o.subscriptions_status
                                   FROM orders o JOIN services s ON s.service_id = o.service_id
                                   WHERE o.order_id = :id AND o.subscriptions_type = 2
                                     AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)");
            $svc->execute(['id' => $sid]);
            $r = $svc->fetch(PDO::FETCH_ASSOC);
            if (!$r || !in_array($r['subscriptions_status'], ['active', 'limit'], true)) { continue; } // never revive canceled/paused/completed/expired
            $isReselling = ($r['api_servicetype'] === 'Subscription reselling');
            $detail = ($isReselling && (int) $r['api_orderid'] === 0) ? 'cronpending' : ''; // column is NOT NULL
            $upd = $conn->prepare("UPDATE orders
                                   SET order_error = '-', order_detail = :detail, order_extras = '', last_error = 0,
                                       last_check = DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                                   WHERE order_id = :id AND subscriptions_type = 2
                                     AND subscriptions_status IN ('active','limit')
                                     AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)");
            $upd->execute(['id' => $sid, 'detail' => $detail]);
            $resetCount += $upd->rowCount();
        }
        subs_admin_flash(true, 'Force-refetched ' . $resetCount . ' order(s). They will be picked up on the next cron run.');
        subs_admin_redirect();
    }
}

// --- DIAGNOSTIC ENDPOINT: Check cron job health ---
if (
    route(2) === "diagnostic" &&
    isset($user["access"]["subscriptions"]) &&
    $user["access"]["subscriptions"]
):
    header("Content-Type: text/plain");
    header("X-Content-Type-Options: nosniff");
    echo "=== Subscription System Diagnostic ===\n\n";

    echo "1. Checking subscription_logs table:\n";
    try {
        $check = $conn->query("SELECT COUNT(*) as cnt FROM subscription_logs");
        $cnt = $check->fetchColumn();
        echo "   subscription_logs rows: " . $cnt . "\n";
    } catch (PDOException $e) {
        echo "   TABLE DOES NOT EXIST: " . $e->getMessage() . "\n";
    }

    echo "\n2. Subscription orders by status:\n";
    $statusQuery = $conn->query("
        SELECT subscriptions_status, COUNT(*) as cnt
        FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)
        GROUP BY subscriptions_status
        ORDER BY cnt DESC
    ");
    while ($row = $statusQuery->fetch(PDO::FETCH_ASSOC)) {
        echo "   {$row["subscriptions_status"]}: {$row["cnt"]}\n";
    }

    echo "\n2b. Subscription orders by api_servicetype:\n";
    $svcTypeQuery = $conn->query("
        SELECT s.api_servicetype, COUNT(*) as cnt
        FROM orders o JOIN services s ON s.service_id = o.service_id
        WHERE o.subscriptions_type = 2
        AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
        GROUP BY s.api_servicetype
    ");
    while ($row = $svcTypeQuery->fetch(PDO::FETCH_ASSOC)) {
        $type = $row["api_servicetype"] ?: "(empty/NULL)";
        echo "   {$type}: {$row["cnt"]}\n";
    }
    echo "\n";

    echo "2c. Last cron activity (from log files):\n";
    $apiSubLog = PATH . '/logs/debug_cron_subscriptions.log';
    if (file_exists($apiSubLog)) {
        $lines = subs_tail_lines($apiSubLog);
        $lastApiLine = '';
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (strpos($lines[$i], '[API_SUBS]') !== false) {
                $lastApiLine = $lines[$i];
                break;
            }
        }
        echo "   api_subscriptions.php: " . ($lastApiLine ?: 'no activity found') . "\n";
    } else {
        echo "   api_subscriptions.php log: file not found at {$apiSubLog}\n";
    }

    $checkSubLog = PATH . '/logs/debug_cron_subs_status.log';
    if (file_exists($checkSubLog)) {
        $lines2 = subs_tail_lines($checkSubLog);
        $lastCheckLine = '';
        for ($i = count($lines2) - 1; $i >= 0; $i--) {
            if (strpos($lines2[$i], 'Script Started') !== false) {
                $lastCheckLine = $lines2[$i];
                break;
            }
        }
        echo "   check_subs_status.php: " . ($lastCheckLine ?: 'no activity found') . "\n";
    } else {
        echo "   check_subs_status.php log: file not found at {$checkSubLog}\n";
    }
    echo "\n";

    echo "\n3. Subscription orders with missing data:\n";
    $missingQuery = $conn->query("
        SELECT COUNT(*) as cnt FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)
          AND (subscriptions_username IS NULL OR subscriptions_username = '')
    ");
    $missing = $missingQuery->fetchColumn();
    echo "   Missing username: {$missing}\n";

    // Check for type=2 but status not set
    $noStatusQuery = $conn->query("
        SELECT COUNT(*) as cnt FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_status IS NULL OR subscriptions_status = '')
    ");
    $noStatus = $noStatusQuery->fetchColumn();
    echo "   Missing status: {$noStatus}\n";

    echo "\n4. Services with subscription packages (11-19):\n";
    $svcQuery = $conn->query("
        SELECT service_id, service_name, service_package, service_api, service_price, api_servicetype
        FROM services
        WHERE service_package >= 11 AND service_package <= 19
        ORDER BY service_id
    ");
    while ($row = $svcQuery->fetch(PDO::FETCH_ASSOC)) {
        $apiStatus =
            $row["service_api"] == 0
                ? "LOCAL"
                : "API(" . $row["service_api"] . ")";
        $svcType = $row["api_servicetype"] ?? "N/A";
        echo "   ID {$row["service_id"]}: {$row["service_name"]} (pkg={$row["service_package"]}, {$apiStatus}, type={$svcType}, price={$row["service_price"]})\n";
    }

    echo "\n5. Subscription orders ready for local cron (local_auto_orders.php — non-reselling, any service_api):\n";
    try {
        $readyQuery = $conn->query("
            SELECT COUNT(*) as cnt
            FROM orders o
            JOIN services s ON s.service_id = o.service_id
            WHERE o.subscriptions_type = 2
              AND o.subscriptions_status IN ('active', 'limit')
              AND o.order_error = '-'
              AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
              AND (o.subscriptions_expiry IS NULL OR o.subscriptions_expiry >= CURDATE() OR o.subscriptions_expiry = '1970-01-01')
              AND (o.order_detail IS NULL OR o.order_detail = '' OR o.order_detail NOT IN ('cronpending', 'cronprocessing'))
              AND (s.api_servicetype IS NULL OR s.api_servicetype = '' OR s.api_servicetype = '2' OR s.api_servicetype = 'Default' OR (s.api_servicetype NOT IN ('Subscription reselling', '1')))
              AND o.last_check < (NOW() - INTERVAL 2 MINUTE)
        ");
        $ready = $readyQuery->fetchColumn();
        echo "   Ready for local cron: {$ready}\n";
    } catch (Exception $e) {
        echo "   ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n6. Subscription orders ready for API cron (api_subscriptions.php — 'Subscription reselling' only):\n";
    try {
        $apiReadyQuery = $conn->query("
            SELECT COUNT(*) as cnt
            FROM orders o
            JOIN services s ON s.service_id = o.service_id
            WHERE o.subscriptions_type = 2
              AND o.subscriptions_status IN ('active', 'limit')
              AND s.service_api != 0
              AND s.api_servicetype = 'Subscription reselling'
              AND o.order_error = '-'
              AND o.order_detail = 'cronpending'
              AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
        ");
        $apiReady = $apiReadyQuery->fetchColumn();
        echo "   Ready for API cron: {$apiReady}\n";
    } catch (Exception $e) {
        echo "   ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n7. Stuck orders (provider reselling, active, no api_orderid, not queued):\n";
    try {
        $stuckQuery = $conn->query("
            SELECT o.order_id, o.subscriptions_status, o.order_detail
            FROM orders o
            JOIN services s ON s.service_id = o.service_id
            WHERE o.subscriptions_type = 2
              AND o.subscriptions_status = 'active'
              AND s.service_api != 0
              AND s.api_servicetype = 'Subscription reselling'
              AND (o.api_orderid = 0 OR o.api_orderid IS NULL)
              AND (o.order_detail IS NULL OR o.order_detail NOT IN ('cronpending', 'cronprocessing'))
              AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
            ORDER BY o.order_id
        ");
        $stuckOrders = $stuckQuery->fetchAll(PDO::FETCH_ASSOC);
        if (empty($stuckOrders)) {
            echo "   None found.\n";
        } else {
            foreach ($stuckOrders as $so) {
                $detail_preview = substr(
                    str_replace("\n", " ", $so["order_detail"]),
                    0,
                    80,
                );
                echo "   Order #{$so["order_id"]}: status={$so["subscriptions_status"]}, detail={$detail_preview}...\n";
            }
        }
    } catch (Exception $e) {
        echo "   ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n=== End Diagnostic ===\n";
    exit();
endif;

// --- SINGLE ORDER CHECK: Debug specific order IDs ---
if (
    route(2) === "order-check" &&
    isset($_GET["ids"]) &&
    isset($user["access"]["subscriptions"]) &&
    $user["access"]["subscriptions"]
):
    header("Content-Type: text/plain");
    header("X-Content-Type-Options: nosniff");
    $ids = array_slice(array_values(array_filter(array_map("intval", explode(",", (string) (is_string($_GET["ids"]) ? $_GET["ids"] : ""))), function ($v) { return $v > 0; })), 0, 50);
    if (!$ids) { echo "No valid ids.\n"; exit(); }
    $placeholders = implode(",", array_fill(0, count($ids), "?"));

    echo "=== Order Check for IDs: " . implode(", ", $ids) . " ===\n\n";

    $stmt = $conn->prepare("
        SELECT
            o.order_id, o.client_id, o.service_id, o.order_url,
            o.subscriptions_type, o.subscriptions_status, o.subscriptions_username,
            o.subscriptions_posts, o.subscriptions_old_posts, o.subscriptions_delivery,
            o.subscriptions_min, o.subscriptions_max, o.subscriptions_delay,
            o.order_error, o.order_detail, o.order_extras, o.last_error,
            o.last_check, o.api_orderid, o.order_api, o.api_serviceid,
            o.order_create, o.subscriptions_expiry,
            s.service_name, s.service_package, s.service_api, s.api_servicetype,
            s.api_service
        FROM orders o
        JOIN services s ON s.service_id = o.service_id
        WHERE o.order_id IN ($placeholders)
        ORDER BY o.order_id
    ");
    $stmt->execute($ids);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($orders)) {
        echo "No orders found with the given IDs.\n";
        exit();
    }

    foreach ($orders as $o) {
        echo "--- Order #{$o["order_id"]} ---\n";
        echo "  Service: {$o["service_name"]} (pkg={$o["service_package"]})\n";
        echo "  Service API: {$o["service_api"]} | api_servicetype: '{$o["api_servicetype"]}'\n";
        echo "  Subscriptions: type={$o["subscriptions_type"]} status={$o["subscriptions_status"]}\n";
        echo "  Username: '{$o["subscriptions_username"]}'\n";
        echo "  Posts: new={$o["subscriptions_posts"]} old={$o["subscriptions_old_posts"]} delivered={$o["subscriptions_delivery"]}\n";
        echo "  Min/Max/Delay: {$o["subscriptions_min"]}/{$o["subscriptions_max"]}/{$o["subscriptions_delay"]}\n";
        echo "  Expiry: {$o["subscriptions_expiry"]}\n";
        echo "  Order error: '{$o["order_error"]}'\n";
        echo "  Order detail: '{$o["order_detail"]}'\n";
        echo "  Order extras: '{$o["order_extras"]}'\n";
        echo "  Last error count: {$o["last_error"]}\n";
        echo "  Last check: {$o["last_check"]}\n";
        echo "  API order ID: {$o["api_orderid"]}\n";
        echo "  Order API: {$o["order_api"]} | API service ID: {$o["api_serviceid"]}\n";
        echo "  Created: {$o["order_create"]}\n\n";

        $svcType = $o["api_servicetype"] ?? "";
        $err = $o["order_error"] ?? "-";
        $detail = $o["order_detail"] ?? "";
        $apiOid = $o["api_orderid"] ?? 0;
        $status = $o["subscriptions_status"] ?? "";
        $lastCheck = strtotime($o["last_check"] ?? "2000-01-01");
        $minutesAgo = (time() - $lastCheck) / 60;

        echo "  --- ROUTING DIAGNOSTIC ---\n";

        if ($err !== "-") {
            echo "  ⚠ BLOCKED: order_error is '{$err}' (must be '-')\n";
            echo "    Fix: Manually UPDATE orders SET order_error='-' WHERE order_id={$o["order_id"]}\n";
        } elseif ($status !== "active" && $status !== "limit") {
            echo "  ⚠ BLOCKED: subscriptions_status is '{$status}' (must be 'active' or 'limit')\n";
        } elseif ($svcType === "Subscription reselling") {
            echo "  → ROUTE: api_subscriptions.php + check_subs_status.php\n";
            if ($detail !== "cronpending" && empty($apiOid)) {
                echo "  ⚠ BLOCKED: order_detail is '{$detail}' (not 'cronpending') and no api_orderid\n";
                echo "    Fix: Use Force Refetch from the admin subscriptions page, or manually UPDATE orders SET order_detail='cronpending', order_error='-' WHERE order_id={$o["order_id"]}\n";
            } elseif ($detail === "cronpending") {
                echo "  ✓ Ready for api_subscriptions.php\n";
            } elseif (!empty($apiOid)) {
                echo "  ✓ Has api_orderid={$apiOid}, waiting for check_subs_status.php\n";
            }
        } elseif ($svcType === "1") {
            echo "  ⚠ BLOCKED: Service is DISABLED (api_servicetype=1)\n";
        } else {
            echo "  → ROUTE: local_auto_orders.php (api_servicetype='{$svcType}')\n";
            if (!empty($apiOid) && $apiOid != 0) {
                echo "  ⚠ BLOCKED: Has api_orderid={$apiOid} but local cron expects NULL/0\n";
            } elseif ($minutesAgo < 2) {
                echo "  ⏳ Last check was {$minutesAgo} min ago (waiting for next cron run)\n";
            } else {
                echo "  ✓ Ready for local_auto_orders.php\n";
            }
        }
        echo "\n";
    }

    echo "=== End Order Check ===\n";
    exit();
endif;
