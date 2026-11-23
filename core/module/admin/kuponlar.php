<?php

  if( empty($user["access"]["kuponlar"]) || !$user["access"]["kuponlar"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

require_once __DIR__ . '/../../lib/coupon_helpers.php';

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$action = (string) (route(2) ?: '');
if (is_numeric($action)) {
    $action = '';
}
$couponFeatures = coupon_schema_features($conn);
$isXhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

/** Respond to a mutating action: JSON for XHR (legacy modal), otherwise flash + redirect. */
$couponRespond = function (string $type, string $message, string $redirect = 'admin/kuponlar') use ($isXhr): void {
    if ($isXhr) {
        // Shape understood by the shared admin data-xhr form handler.
        at_json(['t' => $type === 'success' ? 'success' : 'error', 'm' => $message, 's' => $type === 'success' ? 'success' : 'error', 'r' => $type === 'success' ? site_url($redirect) : '']);
    }
    at_flash('coupons', $type, $message);
    at_redirect($redirect);
};

$couponFind = function (int $id) use ($conn): ?array {
    if ($id <= 0) {
        return null;
    }
    $stmt = $conn->prepare("SELECT * FROM kuponlar WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
};

if ($action !== '' && $action !== 'export' && !at_csrf_ok()) {
    $couponRespond('error', 'Your session expired or the request was invalid. Reload the page and try again.');
}

switch ($action) {
    /* ------------------------------------------------------------- create */
    case 'new':
        [$data, $errors] = coupon_collect_input($_POST, $couponFeatures, false);
        if (!$errors) {
            $dupe = $conn->prepare("SELECT COUNT(*) FROM kuponlar WHERE kuponadi = :code");
            $dupe->execute(['code' => $data['kuponadi']]);
            if ((int) $dupe->fetchColumn() > 0) {
                $errors[] = 'A coupon with the code "' . $data['kuponadi'] . '" already exists.';
            }
        }
        if ($errors) {
            $_SESSION['coupon_old'] = ['mode' => 'new'] + array_diff_key($_POST, ['csrf_token' => 1]);
            $couponRespond('error', implode(' ', $errors));
        }
        try {
            $cols = array_keys($data);
            $sql = "INSERT INTO kuponlar (" . implode(', ', $cols) . ") VALUES (:" . implode(', :', $cols) . ")";
            $conn->prepare($sql)->execute($data);
        } catch (\Throwable $e) {
            error_log('coupon create: ' . $e->getMessage());
            $_SESSION['coupon_old'] = ['mode' => 'new'] + array_diff_key($_POST, ['csrf_token' => 1]);
            $couponRespond('error', 'The coupon could not be created.');
        }
        at_audit($conn, $user, 'coupon_create', "Created coupon {$data['kuponadi']} ({$data['tutar']} × {$data['adet']} uses)");
        $couponRespond('success', 'Coupon ' . $data['kuponadi'] . ' created.');
        break;

    /* --------------------------------------------------------------- edit */
    case 'edit':
        $coupon = $couponFind((int) ($_POST['id'] ?? 0));
        if (!$coupon) {
            $couponRespond('error', 'That coupon no longer exists.');
        }
        [$data, $errors] = coupon_collect_input($_POST, $couponFeatures, true);
        if ($errors) {
            $_SESSION['coupon_old'] = ['mode' => 'edit', 'id' => $coupon['id']] + array_diff_key($_POST, ['csrf_token' => 1]);
            $couponRespond('error', implode(' ', $errors));
        }
        try {
            $sets = [];
            foreach (array_keys($data) as $col) {
                $sets[] = "{$col} = :{$col}";
            }
            $conn->prepare("UPDATE kuponlar SET " . implode(', ', $sets) . " WHERE id = :id")->execute($data + ['id' => $coupon['id']]);
        } catch (\Throwable $e) {
            error_log('coupon edit: ' . $e->getMessage());
            $couponRespond('error', 'The coupon could not be saved.');
        }
        at_audit($conn, $user, 'coupon_update', "Updated coupon {$coupon['kuponadi']}: amount {$coupon['tutar']} → {$data['tutar']}, uses left {$coupon['adet']} → {$data['adet']}");
        $couponRespond('success', 'Coupon ' . $coupon['kuponadi'] . ' saved.');
        break;

    /* ------------------------------------------------------- pause/resume */
    case 'toggle':
        $coupon = $couponFind((int) ($_POST['id'] ?? 0));
        if (!$coupon || !$couponFeatures['is_active']) {
            $couponRespond('error', $coupon ? 'Pausing coupons needs the coupon lifecycle migration.' : 'That coupon no longer exists.');
        }
        $next = (string) $coupon['is_active'] === '1' ? 0 : 1;
        $conn->prepare("UPDATE kuponlar SET is_active = :a WHERE id = :id")->execute(['a' => $next, 'id' => $coupon['id']]);
        at_audit($conn, $user, 'coupon_toggle', ($next ? 'Resumed' : 'Paused') . " coupon {$coupon['kuponadi']}");
        $couponRespond('success', 'Coupon ' . $coupon['kuponadi'] . ($next ? ' is active again.' : ' paused. Clients cannot redeem it until you resume it.'));
        break;

    /* ------------------------------------------------------------- delete */
    case 'delete':
        $coupon = $couponFind((int) ($_POST['id'] ?? ($_POST['kupon_id'] ?? 0)));
        if (!$coupon) {
            $couponRespond('error', 'That coupon no longer exists.');
        }
        $conn->prepare("DELETE FROM kuponlar WHERE id = :id")->execute(['id' => $coupon['id']]);
        at_audit($conn, $user, 'coupon_delete', "Deleted coupon {$coupon['kuponadi']} ({$coupon['adet']} uses left)");
        $couponRespond('success', 'Coupon ' . $coupon['kuponadi'] . ' deleted. Its redemption history is kept.');
        break;

    /* --------------------------------------------------------------- bulk */
    case 'bulk':
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $op = (string) ($_POST['op'] ?? '');
        if (!$ids || !in_array($op, ['activate', 'pause', 'delete'], true)) {
            $couponRespond('error', 'Select at least one coupon and an action.');
        }
        if ($op !== 'delete' && !$couponFeatures['is_active']) {
            $couponRespond('error', 'Pausing coupons needs the coupon lifecycle migration.');
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        if ($op === 'delete') {
            $stmt = $conn->prepare("DELETE FROM kuponlar WHERE id IN ($in)");
        } else {
            $stmt = $conn->prepare("UPDATE kuponlar SET is_active = " . ($op === 'activate' ? 1 : 0) . " WHERE id IN ($in)");
        }
        $stmt->execute($ids);
        $n = $stmt->rowCount();
        $verb = ['activate' => 'activated', 'pause' => 'paused', 'delete' => 'deleted'][$op];
        at_audit($conn, $user, 'coupon_bulk_' . $op, ucfirst($verb) . " {$n} coupon(s): #" . implode(', #', $ids));
        $couponRespond('success', $n . ' coupon' . ($n === 1 ? '' : 's') . ' ' . $verb . '.');
        break;

    /* ------------------------------------------------------------- export */
    case 'export':
        $where = '';
        $binds = [];
        if (($_GET['coupon'] ?? '') !== '') {
            $where = 'WHERE kk.kuponadi = :code';
            $binds['code'] = (string) $_GET['coupon'];
        }
        $usedAt = $couponFeatures['used_at'] ? 'kk.created_at' : "''";
        $stmt = $conn->prepare("SELECT kk.id, kk.kuponadi, kk.tutar, {$usedAt} AS used_at, kk.uye_id, c.username, c.email, c.first_name, c.last_name
            FROM kupon_kullananlar kk LEFT JOIN clients c ON c.client_id = kk.uye_id {$where} ORDER BY kk.id DESC LIMIT 100000");
        $stmt->execute($binds);
        $rows = (function () use ($stmt) {
            while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                yield [$r['id'], $r['kuponadi'], $r['tutar'], $r['used_at'], $r['uye_id'], $r['username'] ?? '', $r['email'] ?? '', trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))];
            }
        })();
        at_csv_download('coupon-redemptions-' . date('Ymd-His') . '.csv', ['ID', 'Coupon', 'Amount', 'Used at', 'Client ID', 'Username', 'Email', 'Name'], $rows);
        break;

    /* --------------------------------------------------------------- list */
    case '':
        break;

    default:
        at_redirect('admin/kuponlar');
}

$couponFlash = at_take_flash('coupons');
$couponOld = $_SESSION['coupon_old'] ?? null;
unset($_SESSION['coupon_old']);
$now = date('Y-m-d H:i:s');

$kuponlar = [];
$kupon_kullananlar = [];
$couponStats = ['active' => 0, 'uses_left' => 0, 'redemptions' => 0, 'credited' => 0.0, 'last30' => 0];
$redeemTotal = 0;
$redeemPage = max(1, (int) ($_GET['rpage'] ?? 1));
$redeemPerPage = 25;
$redeemSearch = trim((string) ($_GET['rq'] ?? ''));
$redeemCoupon = trim((string) ($_GET['coupon'] ?? ''));

try {
    $kuponlar = $conn->query("SELECT k.*, COALESCE(u.used, 0) AS used_count, COALESCE(u.credited, 0) AS credited
        FROM kuponlar k
        LEFT JOIN (SELECT kuponadi, COUNT(*) AS used, SUM(tutar) AS credited FROM kupon_kullananlar GROUP BY kuponadi) u ON u.kuponadi = k.kuponadi
        ORDER BY k.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($kuponlar as &$k) {
        $k['state'] = coupon_state($k, $now);
        if ($k['state'] === 'active') {
            $couponStats['active']++;
            $couponStats['uses_left'] += (int) $k['adet'];
        }
    }
    unset($k);

    $agg = $conn->query("SELECT COUNT(*) AS n, COALESCE(SUM(tutar), 0) AS total FROM kupon_kullananlar")->fetch(PDO::FETCH_ASSOC);
    $couponStats['redemptions'] = (int) ($agg['n'] ?? 0);
    $couponStats['credited'] = (float) ($agg['total'] ?? 0);
    if ($couponFeatures['used_at']) {
        $couponStats['last30'] = (int) $conn->query("SELECT COUNT(*) FROM kupon_kullananlar WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
    }

    $where = [];
    $binds = [];
    if ($redeemSearch !== '') {
        $where[] = "(c.username LIKE :q1 OR c.email LIKE :q2 OR kk.kuponadi LIKE :q3 OR CONCAT_WS(' ', c.first_name, c.last_name) LIKE :q4)";
        $like = '%' . addcslashes($redeemSearch, '%_\\') . '%';
        $binds += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
    }
    if ($redeemCoupon !== '') {
        $where[] = 'kk.kuponadi = :code';
        $binds['code'] = $redeemCoupon;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $count = $conn->prepare("SELECT COUNT(*) FROM kupon_kullananlar kk LEFT JOIN clients c ON c.client_id = kk.uye_id {$whereSql}");
    $count->execute($binds);
    $redeemTotal = (int) $count->fetchColumn();
    $redeemPages = max(1, (int) ceil($redeemTotal / $redeemPerPage));
    $redeemPage = min($redeemPage, $redeemPages);
    $offset = ($redeemPage - 1) * $redeemPerPage;
    $usedAt = $couponFeatures['used_at'] ? 'kk.created_at' : 'NULL';
    $stmt = $conn->prepare("SELECT kk.id, kk.uye_id, kk.kuponadi, kk.tutar, {$usedAt} AS used_at, c.first_name, c.last_name, c.email, c.username
        FROM kupon_kullananlar kk LEFT JOIN clients c ON c.client_id = kk.uye_id {$whereSql}
        ORDER BY kk.id DESC LIMIT {$redeemPerPage} OFFSET {$offset}");
    $stmt->execute($binds);
    $kupon_kullananlar = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    error_log('coupons page: ' . $e->getMessage());
    $couponFlash = $couponFlash ?: ['type' => 'error', 'message' => 'Some coupon data could not be loaded.'];
}
$redeemPages = max(1, (int) ceil($redeemTotal / $redeemPerPage));
$couponCurrency = (string) ($settings['site_currency'] ?? '');
$suggestedCode = coupon_generate_code();

require admin_view('kuponlar');
