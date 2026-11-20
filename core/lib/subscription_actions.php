<?php
/**
 * Shared subscription status rules + provider cancel call.
 * Used by: core/module/client/subscriptions.php, core/lib/admin_subscriptions_actions.php
 */

if (!function_exists('subs_allowed_transitions')) {

    function subs_allowed_transitions(): array
    {
        return [
            'active'    => ['paused', 'completed', 'canceled'],
            'paused'    => ['active', 'completed', 'canceled'],
            'limit'     => ['active', 'paused', 'completed', 'canceled'],
            'expired'   => ['active'],
            'canceled'  => ['active'],
            'completed' => [],
        ];
    }

    function subs_can_transition(string $from, string $to): bool
    {
        $map = subs_allowed_transitions();
        return isset($map[$from]) && in_array($to, $map[$from], true);
    }

    function subs_status_label(string $status): string
    {
        $labels = [
            'active'    => 'Active',
            'paused'    => 'Paused',
            'completed' => 'Completed',
            'canceled'  => 'Canceled',
            'expired'   => 'Expired',
            'limit'     => 'Low Balance',
            'processing' => 'Processing',
        ];
        return $labels[$status] ?? ucfirst($status);
    }

    /**
     * Calls provider "cancel" (standard SMM API v2: action=cancel, orders=<id>).
     * Returns ['ok'=>bool, 'called'=>bool, 'msg'=>string].
     */
    function subs_provider_cancel(array $row): array
    {
        $isReselling = (($row['api_servicetype'] ?? '') === 'Subscription reselling');
        $apiOrderId  = (int) ($row['api_orderid'] ?? 0);
        if (!$isReselling || $apiOrderId === 0) {
            return ['ok' => true, 'called' => false, 'msg' => ''];
        }
        if (empty($row['api_url']) || empty($row['api_key'])) {
            return ['ok' => false, 'called' => false, 'msg' => 'Provider credentials are missing.'];
        }

        $ch = curl_init($row['api_url']);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'key'    => $row['api_key'],
                'action' => 'cancel',
                'orders' => $apiOrderId,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider unreachable (' . $err . ').'];
        }
        if ($http < 200 || $http >= 300) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider returned HTTP ' . $http . '.'];
        }
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider returned an unreadable response.'];
        }
        // Accepted error shapes: {"error":"..."} | [{"order":1,"cancel":{"error":"..."}}] | [{"error":"..."}]
        $errText = null;
        if (!empty($json['error'])) {
            $errText = $json['error'];
        } else {
            foreach ($json as $item) {
                if (!is_array($item)) { continue; }
                if (!empty($item['error'])) { $errText = $item['error']; break; }
                if (isset($item['cancel']) && is_array($item['cancel']) && !empty($item['cancel']['error'])) {
                    $errText = $item['cancel']['error'];
                    break;
                }
            }
        }
        if ($errText !== null) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider error: ' . (is_scalar($errText) ? (string) $errText : 'unknown')];
        }
        return ['ok' => true, 'called' => true, 'msg' => ''];
    }

    /**
     * Atomic, rule-checked status change for a PARENT subscription.
     *
     * @param int|null $clientId   non-null = restrict to this client (client area)
     * @param bool     $forceLocal true = cancel locally even if the provider call fails (admin, cancel only)
     * @param array    $onlyFrom   non-empty = current status must be in this list
     * @return array ['ok'=>bool, 'msg'=>string]
     */
    function subs_change_status(PDO $conn, int $id, string $to, ?int $clientId = null, bool $forceLocal = false, array $onlyFrom = []): array
    {
        $sql = "SELECT o.order_id, o.client_id, o.subscriptions_status, o.api_orderid, o.subscriptions_expiry,
                       s.api_servicetype, sa.api_url, sa.api_key
                FROM orders o
                LEFT JOIN services s ON s.service_id = o.service_id
                LEFT JOIN service_api sa ON sa.id = s.service_api
                WHERE o.order_id = :id
                  AND o.subscriptions_type = '2'
                  AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)";
        $params = ['id' => $id];
        if ($clientId !== null) {
            $sql .= " AND o.client_id = :cid";
            $params['cid'] = $clientId;
        }
        $st = $conn->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' not found.'];
        }

        $from = (string) $row['subscriptions_status'];
        if ($from === $to) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' is already ' . subs_status_label($to) . '.'];
        }
        if ($onlyFrom && !in_array($from, $onlyFrom, true)) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' cannot be changed from ' . subs_status_label($from) . '.'];
        }
        if (!subs_can_transition($from, $to)) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ': ' . subs_status_label($from) . ' → ' . subs_status_label($to) . ' is not allowed.'];
        }

        $isReselling = (($row['api_servicetype'] ?? '') === 'Subscription reselling');
        $hasProviderId = ((int) $row['api_orderid']) !== 0;

        if ($to === 'active' && $from === 'canceled' && $isReselling && $hasProviderId) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' was canceled at the provider and cannot be re-activated. Create a new order.'];
        }
        if ($to === 'active' && $from === 'expired') {
            $exp = (string) ($row['subscriptions_expiry'] ?? '');
            $hasExpiry = ($exp !== '' && strpos($exp, '0000-00-00') !== 0 && strpos($exp, '1970-01-01') !== 0);
            if ($hasExpiry && strtotime($exp) < strtotime('today')) {
                return ['ok' => false, 'msg' => 'Subscription #' . $id . ' is expired. Set a new end date (or clear it) first.'];
            }
        }

        $note = '';
        // Cancel AND Pause both stop the provider order (provider has no pause action).
        // Only an explicit forceLocal on CANCEL may bypass a provider failure; pause never may.
        if ($to === 'canceled' || $to === 'paused') {
            $r = subs_provider_cancel($row);
            if (!$r['ok']) {
                if (!($forceLocal && $to === 'canceled')) {
                    return ['ok' => false, 'msg' => 'Provider stop failed: ' . $r['msg'] . ' Nothing was changed.'];
                }
                $note = ' WARNING: provider cancel failed (' . $r['msg'] . ') — canceled locally only.';
            } elseif ($r['called']) {
                $note = ($to === 'paused') ? ' Provider order stopped; a new one is placed on resume.' : ' Provider subscription canceled.';
            }
        }

        // Resume of a provider-backed sub: detach the dead provider order so the cron submits a fresh one.
        $resubmit = ($to === 'active' && $from === 'paused' && $isReselling && $hasProviderId);
        $sql = "UPDATE orders SET subscriptions_status = :to";
        if ($resubmit) {
            $sql .= ", api_orderid = 0, order_detail = 'cronpending', order_error = '-', order_extras = '', last_error = 0,
                       last_check = DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
            $note = ' A new provider order will be placed on the next cron run.';
        }
        $sql .= " WHERE order_id = :id AND subscriptions_status = :from AND subscriptions_type = '2'";
        $u = $conn->prepare($sql);
        $u->execute(['to' => $to, 'id' => $id, 'from' => $from]);
        if ($u->rowCount() === 0) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' was changed by another process. Reload and retry.'];
        }
        return ['ok' => true, 'msg' => $note];
    }
}
