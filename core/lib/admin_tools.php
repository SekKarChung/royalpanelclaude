<?php
/**
 * Small shared helpers for the admin "tools" pages
 * (update-prices, kuponlar/coupons, logs).
 */

if (!function_exists('at_e')) {
    function at_e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('at_csrf_ok')) {
    /** True when the request is a POST carrying the session CSRF token. */
    function at_csrf_ok(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && isset($_POST['csrf_token'], $_SESSION['csrf_token'])
            && is_string($_POST['csrf_token'])
            && hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token']);
    }
}

if (!function_exists('at_flash')) {
    function at_flash(string $page, string $type, string $message): void
    {
        $_SESSION['admin_flash'][$page] = ['type' => $type === 'success' ? 'success' : ($type === 'warning' ? 'warning' : 'error'), 'message' => $message];
    }
}

if (!function_exists('at_take_flash')) {
    function at_take_flash(string $page): ?array
    {
        $flash = $_SESSION['admin_flash'][$page] ?? null;
        unset($_SESSION['admin_flash'][$page]);
        return is_array($flash) && isset($flash['message']) ? $flash : null;
    }
}

if (!function_exists('at_redirect')) {
    function at_redirect(string $path): void
    {
        header('Location: ' . site_url($path));
        exit();
    }
}

if (!function_exists('at_json')) {
    function at_json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload);
        exit();
    }
}

if (!function_exists('at_audit')) {
    /** Best-effort write to the admin audit trail (admin_logs). Never throws. */
    function at_audit($conn, array $user, string $action, string $detail): void
    {
        try {
            $ip = function_exists('GetIP') ? (string) GetIP() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $stmt = $conn->prepare('INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, :action, :detail, :ip)');
            $stmt->execute([
                'aid' => (int) ($user['client_id'] ?? $user['id'] ?? 0),
                'action' => mb_substr($action, 0, 255),
                'detail' => $detail,
                'ip' => mb_substr($ip, 0, 45),
            ]);
        } catch (\Throwable $e) {
            error_log('admin audit write failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('at_csv_cell')) {
    /** Neutralise spreadsheet formula injection (=, +, -, @, tab, CR). */
    function at_csv_cell($value): string
    {
        $value = (string) $value;
        if ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false && !is_numeric($value)) {
            return "'" . $value;
        }
        return $value;
    }
}

if (!function_exists('at_csv_download')) {
    /** Stream rows as a CSV attachment and exit. */
    function at_csv_download(string $filename, array $headers, iterable $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($out, array_map('at_csv_cell', array_values($row)), ',', '"', '\\');
        }
        fclose($out);
        exit();
    }
}

if (!function_exists('at_relative_time')) {
    /** "just now", "5 min ago", "3 h ago", "2 d ago", or the date for older values. */
    function at_relative_time(?string $datetime, ?int $now = null): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return '';
        }
        $now = $now ?? time();
        $diff = $now - $ts;
        if ($diff < 0) {
            return 'in the future';
        }
        if ($diff < 60) {
            return 'just now';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . ' min ago';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . ' h ago';
        }
        if ($diff < 86400 * 30) {
            return floor($diff / 86400) . ' d ago';
        }
        return date('M j, Y', $ts);
    }
}

if (!function_exists('at_parse_decimal')) {
    /** Parse "12.5", "12,5" or " 1 200.50 " into a float; null when not a number. */
    function at_parse_decimal($value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $value = str_replace([' ', "\u{00A0}"], '', trim((string) $value));
        if ($value === '') {
            return null;
        }
        if (strpos($value, ',') !== false && strpos($value, '.') === false) {
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }
        return is_numeric($value) ? (float) $value : null;
    }
}

if (!function_exists('at_pagination_window')) {
    /** Page numbers to render, with null marking a gap. */
    function at_pagination_window(int $current, int $total, int $radius = 2): array
    {
        if ($total <= 1) {
            return [];
        }
        $pages = [1];
        for ($p = max(2, $current - $radius); $p <= min($total - 1, $current + $radius); $p++) {
            $pages[] = $p;
        }
        $pages[] = $total;
        $pages = array_values(array_unique($pages));
        $out = [];
        $prev = 0;
        foreach ($pages as $p) {
            if ($p - $prev > 1) {
                $out[] = null;
            }
            $out[] = $p;
            $prev = $p;
        }
        return $out;
    }
}
