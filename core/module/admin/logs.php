<?php

  if( empty($user["access"]["logs"]) || !$user["access"]["logs"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

require_once __DIR__ . '/../../lib/log_viewer_helpers.php';

if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$logAction = (string) (route(2) ?: '');
$logFilters = log_filters_from_get($_GET, route(2));
$backTo = function () {
    $ref = (string) ($_POST['return'] ?? '');
    // Only allow returning to our own logs page with its query string.
    return preg_match('~\A\?[A-Za-z0-9_=&%.+\-]*\z~', $ref) ? 'admin/logs' . $ref : 'admin/logs';
};

/* ------------------------------------------------------- mutating actions */
if (in_array($logAction, ['delete', 'multi-action', 'purge'], true)) {
    if (!at_csrf_ok()) {
        at_flash('logs', 'error', 'Your session expired or the request was invalid. Reload the page and try again.');
        at_redirect('admin/logs');
    }

    if ($logAction === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $deleted = 0;
        if ($id > 0) {
            $delete = $conn->prepare("DELETE FROM client_report WHERE id = :id");
            $delete->execute(['id' => $id]);
            $deleted = $delete->rowCount();
        }
        at_flash('logs', $deleted ? 'success' : 'error', $deleted ? 'Log entry deleted.' : 'That log entry no longer exists.');
        at_redirect($backTo());
    }

    if ($logAction === 'multi-action') {
        // New form posts ids[]; the legacy form posted log[ID]=1.
        $ids = (array) ($_POST['ids'] ?? []);
        if (!$ids && is_array($_POST['log'] ?? null)) {
            $ids = array_keys($_POST['log']);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            at_flash('logs', 'error', 'Select at least one log entry.');
            at_redirect($backTo());
        }
        $deleted = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $delete = $conn->prepare("DELETE FROM client_report WHERE id IN ($in)");
            $delete->execute($chunk);
            $deleted += $delete->rowCount();
        }
        at_audit($conn, $user, 'client_logs_delete', "Deleted {$deleted} client log entries");
        at_flash('logs', 'success', $deleted . ' log entr' . ($deleted === 1 ? 'y' : 'ies') . ' deleted.');
        at_redirect($backTo());
    }

    if ($logAction === 'purge') {
        $days = (int) ($_POST['days'] ?? 0);
        if (!in_array($days, LOG_PURGE_DAYS, true)) {
            at_flash('logs', 'error', 'Choose how old the logs to delete should be.');
            at_redirect('admin/logs');
        }
        $deleted = 0;
        try {
            // Compare in database time: report_date is written with NOW(). $days is allow-listed above.
            $purge = $conn->prepare("DELETE FROM client_report WHERE report_date < DATE_SUB(NOW(), INTERVAL {$days} DAY) LIMIT 5000");
            do {
                $purge->execute();
                $batch = $purge->rowCount();
                $deleted += $batch;
            } while ($batch === 5000 && $deleted < 2000000);
        } catch (\Throwable $e) {
            error_log('logs purge: ' . $e->getMessage());
            at_flash('logs', 'error', 'Cleanup stopped after ' . number_format($deleted) . ' entries because of a database error.');
            at_redirect('admin/logs');
        }
        at_audit($conn, $user, 'client_logs_purge', "Deleted {$deleted} client log entries older than {$days} days");
        at_flash('logs', 'success', number_format($deleted) . ' log entr' . ($deleted === 1 ? 'y' : 'ies') . " older than {$days} days deleted.");
        at_redirect('admin/logs');
    }
}

/* ----------------------------------------------------------------- export */
if ($logAction === 'export') {
    if ($logFilters['view'] === 'admin') {
        [$whereSql, $binds] = log_admin_where($logFilters);
        $stmt = $conn->prepare("SELECT admin_logs.id, admin_logs.created_at, clients.username, admin_logs.action, admin_logs.detail, admin_logs.ip_address
            FROM admin_logs LEFT JOIN clients ON clients.client_id = admin_logs.admin_id {$whereSql} ORDER BY admin_logs.id DESC LIMIT " . LOG_EXPORT_LIMIT);
        $headers = ['ID', 'Date', 'Admin', 'Action', 'Detail', 'IP address'];
    } else {
        [$whereSql, $binds] = log_client_where($logFilters);
        $stmt = $conn->prepare("SELECT client_report.id, client_report.report_date, clients.username, clients.email, client_report.action, client_report.report_ip
            FROM client_report LEFT JOIN clients ON clients.client_id = client_report.client_id {$whereSql} ORDER BY client_report.id DESC LIMIT " . LOG_EXPORT_LIMIT);
        $headers = ['ID', 'Date', 'Username', 'Email', 'Event', 'IP address'];
    }
    $stmt->execute($binds);
    $rows = (function () use ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            yield $row;
        }
    })();
    at_csv_download(($logFilters['view'] === 'admin' ? 'admin-activity-' : 'client-activity-') . date('Ymd-His') . '.csv', $headers, $rows);
}

if ($logAction !== '' && !is_numeric($logAction)) {
    at_redirect('admin/logs');
}

/* ------------------------------------------------------------------- page */
$logFlash = at_take_flash('logs');
$logs = [];
$count = 0;
$logStats = ['total' => 0, 'today' => 0, 'logins' => 0, 'ips' => 0, 'admin' => 0];
$adminActions = [];
$logClient = null;

try {
    if ($logFilters['view'] === 'admin') {
        [$whereSql, $binds] = log_admin_where($logFilters);
        $countStmt = $conn->prepare("SELECT COUNT(admin_logs.id) FROM admin_logs LEFT JOIN clients ON clients.client_id = admin_logs.admin_id {$whereSql}");
    } else {
        [$whereSql, $binds] = log_client_where($logFilters);
        $countStmt = $conn->prepare("SELECT COUNT(client_report.id) FROM client_report LEFT JOIN clients ON clients.client_id = client_report.client_id {$whereSql}");
    }
    $countStmt->execute($binds);
    $count = (int) $countStmt->fetchColumn();

    $pageCount = max(1, (int) ceil($count / $logFilters['per']));
    if ($logFilters['page'] > $pageCount) {
        $logFilters['page'] = $pageCount;
    }
    $offset = ($logFilters['page'] - 1) * $logFilters['per'];
    $limit = (int) $logFilters['per'];

    if ($logFilters['view'] === 'admin') {
        $stmt = $conn->prepare("SELECT admin_logs.*, clients.username AS admin_username
            FROM admin_logs LEFT JOIN clients ON clients.client_id = admin_logs.admin_id {$whereSql}
            ORDER BY admin_logs.id DESC LIMIT {$limit} OFFSET {$offset}");
    } else {
        $stmt = $conn->prepare("SELECT client_report.id, client_report.client_id, client_report.action, client_report.report_ip, client_report.report_date,
                clients.username, clients.email, clients.first_name, clients.last_name
            FROM client_report LEFT JOIN clients ON clients.client_id = client_report.client_id {$whereSql}
            ORDER BY client_report.id DESC LIMIT {$limit} OFFSET {$offset}");
    }
    $stmt->execute($binds);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Overview numbers (indexed on report_date / id).
    $logStats['total'] = (int) $conn->query("SELECT COUNT(*) FROM client_report")->fetchColumn();
    $logStats['today'] = (int) $conn->query("SELECT COUNT(*) FROM client_report WHERE report_date >= CURDATE()")->fetchColumn();
    $logStats['logins'] = (int) $conn->query("SELECT COUNT(*) FROM client_report WHERE report_date >= CURDATE() AND action LIKE '%logged in%'")->fetchColumn();
    $logStats['ips'] = (int) $conn->query("SELECT COUNT(DISTINCT report_ip) FROM client_report WHERE report_date >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetchColumn();
    $logStats['admin'] = (int) $conn->query("SELECT COUNT(*) FROM admin_logs")->fetchColumn();
    if ($logFilters['view'] === 'admin') {
        $adminActions = $conn->query("SELECT action, COUNT(*) AS n FROM admin_logs GROUP BY action ORDER BY action ASC")->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($logFilters['client'] > 0) {
        $c = $conn->prepare("SELECT client_id, username, email FROM clients WHERE client_id = :id");
        $c->execute(['id' => $logFilters['client']]);
        $logClient = $c->fetch(PDO::FETCH_ASSOC) ?: ['client_id' => $logFilters['client'], 'username' => null, 'email' => null];
    }
} catch (\Throwable $e) {
    error_log('logs page: ' . $e->getMessage());
    $logFlash = $logFlash ?: ['type' => 'error', 'message' => 'Some log data could not be loaded.'];
}

$pageCount = max(1, (int) ceil($count / $logFilters['per']));
$guardCount = 0;
try {
    $guardCount = (int) $conn->query("SELECT COUNT(*) FROM guard_log")->fetchColumn();
} catch (\Throwable $e) {
    $guardCount = 0;
}

require admin_view('logs');
