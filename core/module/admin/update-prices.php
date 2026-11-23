<?php

if (empty($user["access"]["update-prices"]) || !$user["access"]["update-prices"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

require_once __DIR__ . '/../../lib/price_update_helpers.php';

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$priceAction = (string) (route(2) ?: '');
$precision = function_exists('settingPrecision') ? settingPrecision('rate_rounding_precision', 4, 4) : 4;
$currency = (string) ($settings['site_currency'] ?? '');

/** Services (and optional custom client prices) matched by the filters. */
$priceLoadTargets = function (array $params) use ($conn): array {
    [$where, $binds] = price_update_where($params, 's');
    $stmt = $conn->prepare("SELECT s.service_id, s.service_name, s.service_price, s.service_api, s.category_id FROM services s WHERE {$where} ORDER BY s.service_id ASC");
    $stmt->execute($binds);
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $custom = [];
    if ($params['include_custom'] && $services) {
        $stmt = $conn->prepare("SELECT cp.id, cp.client_id, cp.service_id, cp.service_price FROM clients_price cp INNER JOIN services s ON s.service_id = cp.service_id WHERE {$where} ORDER BY cp.id ASC");
        $stmt->execute($binds);
        $custom = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return [$services, $custom];
};

$priceProviderNames = function () use ($conn): array {
    $names = [];
    try {
        foreach ($conn->query("SELECT id, api_name FROM service_api ORDER BY api_name ASC")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $names[(int) $row['id']] = (string) $row['api_name'];
        }
    } catch (\Throwable $e) {
        error_log('update-prices providers: ' . $e->getMessage());
    }
    return $names;
};

/* ---------------------------------------------------------------- preview */
if ($priceAction === 'preview') {
    if (!at_csrf_ok()) {
        at_json(['ok' => false, 'errors' => ['Your session expired. Reload the page and try again.']], 403);
    }
    [$params, $errors] = price_update_parse($_POST);
    if ($errors) {
        at_json(['ok' => false, 'errors' => $errors], 422);
    }
    try {
        [$services, $custom] = $priceLoadTargets($params);
    } catch (\Throwable $e) {
        error_log('update-prices preview: ' . $e->getMessage());
        at_json(['ok' => false, 'errors' => ['Could not load services.']], 500);
    }
    $sumBefore = 0.0;
    $sumAfter = 0.0;
    $changed = 0;
    $floored = 0;
    $samples = [];
    foreach ($services as $svc) {
        $old = (float) $svc['service_price'];
        $new = price_update_compute($old, $params, $precision);
        $sumBefore += $old;
        $sumAfter += $new;
        if (!price_same($old, $new)) {
            $changed++;
        }
        $floor = $precision > 0 ? 1 / (10 ** $precision) : 1.0;
        if ($params['direction'] === 'decrease' && price_same($new, $floor) && $old > $floor) {
            $floored++;
        }
        if (count($samples) < 8 && !price_same($old, $new)) {
            $samples[] = [
                'id' => (int) $svc['service_id'],
                'name' => mb_strimwidth(strip_tags((string) $svc['service_name']), 0, 70, '…'),
                'old' => number_format($old, $precision, '.', ''),
                'new' => number_format($new, $precision, '.', ''),
            ];
        }
    }
    $count = count($services);
    at_json([
        'ok' => true,
        'summary' => price_update_describe($params, $priceProviderNames(), $currency),
        'services' => $count,
        'changed' => $changed,
        'custom' => count($custom),
        'floored' => $floored,
        'avg_before' => $count ? number_format($sumBefore / $count, $precision, '.', '') : '0',
        'avg_after' => $count ? number_format($sumAfter / $count, $precision, '.', '') : '0',
        'samples' => $samples,
        'currency' => $currency,
    ]);
}

/* ------------------------------------------------------------------- undo */
if ($priceAction === 'undo') {
    if (!at_csrf_ok()) {
        at_flash('prices', 'error', 'Your session expired. Reload the page and try again.');
        at_redirect('admin/update-prices');
    }
    $snapshot = price_snapshot_load((string) ($_POST['snapshot'] ?? ''));
    if (!$snapshot) {
        at_flash('prices', 'error', 'That price change could not be found.');
        at_redirect('admin/update-prices');
    }
    if (!empty($snapshot['undone_at'])) {
        at_flash('prices', 'error', 'That price change was already undone.');
        at_redirect('admin/update-prices');
    }

    $restored = 0;
    $skipped = 0;
    $conn->beginTransaction();
    try {
        $read = $conn->prepare("SELECT service_price FROM services WHERE service_id = :id FOR UPDATE");
        $write = $conn->prepare("UPDATE services SET service_price = :price WHERE service_id = :id");
        foreach ((array) $snapshot['services'] as $id => [$old, $new]) {
            $read->execute(['id' => (int) $id]);
            $current = $read->fetchColumn();
            // Only restore rows nobody changed since; never clobber later manual edits.
            if ($current === false || !price_same((float) $current, (float) $new)) {
                $skipped++;
                continue;
            }
            $write->execute(['price' => $old, 'id' => (int) $id]);
            $restored++;
        }
        $readC = $conn->prepare("SELECT service_price FROM clients_price WHERE id = :id FOR UPDATE");
        $writeC = $conn->prepare("UPDATE clients_price SET service_price = :price WHERE id = :id");
        foreach ((array) ($snapshot['custom'] ?? []) as $id => [$old, $new]) {
            $readC->execute(['id' => (int) $id]);
            $current = $readC->fetchColumn();
            if ($current === false || !price_same((float) $current, (float) $new)) {
                $skipped++;
                continue;
            }
            $writeC->execute(['price' => $old, 'id' => (int) $id]);
            $restored++;
        }
        $conn->commit();
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('update-prices undo: ' . $e->getMessage());
        at_flash('prices', 'error', 'Undo failed. No prices were changed.');
        at_redirect('admin/update-prices');
    }

    $snapshot['undone_at'] = date('Y-m-d H:i:s');
    price_snapshot_write($snapshot);
    at_audit($conn, $user, 'bulk_price_undo', 'Undid price change ' . $snapshot['id'] . ' (' . ($snapshot['summary'] ?? '') . "): restored {$restored}, skipped {$skipped}");
    $msg = "Undo complete: {$restored} price" . ($restored === 1 ? '' : 's') . ' restored.';
    if ($skipped) {
        $msg .= " {$skipped} skipped because they were edited after the change.";
    }
    at_flash('prices', $skipped ? 'warning' : 'success', $msg);
    at_redirect('admin/update-prices');
}

/* ------------------------------------------------------------------ apply */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($priceAction === '' || $priceAction === 'decrease' || $priceAction === 'apply')) {
    if (!at_csrf_ok()) {
        at_flash('prices', 'error', 'Your session expired. Reload the page and try again.');
        at_redirect('admin/update-prices');
    }
    [$params, $errors] = price_update_parse($_POST, $priceAction === 'decrease' ? 'decrease' : null);
    if ($errors) {
        $_SESSION['price_update_old'] = array_diff_key($_POST, ['csrf_token' => 1]);
        at_flash('prices', 'error', implode(' ', $errors));
        at_redirect('admin/update-prices');
    }

    $serviceRows = [];
    $customRows = [];
    $conn->beginTransaction();
    try {
        [$services, $custom] = $priceLoadTargets($params);
        $update = $conn->prepare("UPDATE services SET service_price = :price WHERE service_id = :id");
        foreach ($services as $svc) {
            $old = (float) $svc['service_price'];
            $new = price_update_compute($old, $params, $precision);
            if (price_same($old, $new)) {
                continue;
            }
            $update->execute(['price' => $new, 'id' => (int) $svc['service_id']]);
            $serviceRows[(int) $svc['service_id']] = [$old, $new];
        }
        $updateC = $conn->prepare("UPDATE clients_price SET service_price = :price WHERE id = :id");
        foreach ($custom as $row) {
            $old = (float) $row['service_price'];
            $new = price_update_compute($old, $params, $precision);
            if (price_same($old, $new)) {
                continue;
            }
            $updateC->execute(['price' => $new, 'id' => (int) $row['id']]);
            $customRows[(int) $row['id']] = [$old, $new];
        }
        $conn->commit();
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('update-prices apply: ' . $e->getMessage());
        $_SESSION['price_update_old'] = array_diff_key($_POST, ['csrf_token' => 1]);
        at_flash('prices', 'error', 'Price update failed. All changes have been rolled back.');
        at_redirect('admin/update-prices');
    }

    $summary = price_update_describe($params, $priceProviderNames(), $currency);
    $total = count($serviceRows) + count($customRows);
    if ($total === 0) {
        at_flash('prices', 'warning', 'No prices changed: no services matched those filters.');
        at_redirect('admin/update-prices');
    }

    $snapshotId = price_snapshot_save([
        'summary' => $summary,
        'params' => $params,
        'admin' => (string) ($user['username'] ?? ''),
    ], $serviceRows, $customRows);

    at_audit($conn, $user, 'bulk_price_update', $summary . ': ' . count($serviceRows) . ' services, ' . count($customRows) . ' custom prices' . ($snapshotId ? " (snapshot {$snapshotId})" : ''));

    $msg = 'Updated ' . count($serviceRows) . ' service price' . (count($serviceRows) === 1 ? '' : 's');
    if ($customRows) {
        $msg .= ' and ' . count($customRows) . ' custom client price' . (count($customRows) === 1 ? '' : 's');
    }
    $msg .= ' (' . $summary . ').';
    if (!$snapshotId) {
        $msg .= ' Undo is unavailable because the backup could not be written to private/price_snapshots.';
    }
    at_flash('prices', $snapshotId ? 'success' : 'warning', $msg);
    at_redirect('admin/update-prices');
}

if ($priceAction !== '') {
    at_redirect('admin/update-prices');
}

/* ------------------------------------------------------------------- page */
$priceFlash = at_take_flash('prices');
$priceOld = $_SESSION['price_update_old'] ?? [];
unset($_SESSION['price_update_old']);

$priceProviders = $priceProviderNames();
$priceCategories = [];
$priceStats = ['total' => 0, 'manual' => 0, 'api' => 0, 'custom' => 0, 'avg' => 0.0];
try {
    $priceCategories = $conn->query("SELECT c.category_id, c.category_name, COUNT(s.service_id) AS services FROM categories c LEFT JOIN services s ON s.category_id = c.category_id GROUP BY c.category_id, c.category_name ORDER BY c.category_line ASC, c.category_id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $row = $conn->query("SELECT COUNT(*) AS total, SUM(service_api = 0) AS manual, SUM(service_api <> 0) AS api, AVG(service_price) AS avg FROM services")->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $priceStats['total'] = (int) $row['total'];
        $priceStats['manual'] = (int) $row['manual'];
        $priceStats['api'] = (int) $row['api'];
        $priceStats['avg'] = (float) $row['avg'];
    }
    $priceStats['custom'] = (int) $conn->query("SELECT COUNT(*) FROM clients_price")->fetchColumn();
} catch (\Throwable $e) {
    error_log('update-prices page: ' . $e->getMessage());
}
$priceHistory = price_snapshot_list(8);
$pricePrecision = $precision;
$priceCurrency = $currency;

require admin_view('update-prices');
