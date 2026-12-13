<?php
/**
 * Admin Debug Dashboard - AJAX data fetcher
 * Provides log data, statistics, and system info for the debug dashboard.
 */

// Security: Only allow for admin users
if (empty($user['access']['admin_access'])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$subAction = $_POST['sub_action'] ?? $_GET['sub_action'] ?? '';

switch ($subAction) {
    case 'get_error_logs':
        $lines = max(1, min(500, (int)($_POST['lines'] ?? 100)));
        $logs = Logger::getRecentLogs('error', $lines);
        echo json_encode(['status' => 'ok', 'data' => $logs]);
        break;

    case 'get_ajax_logs':
        $lines = max(1, min(500, (int)($_POST['lines'] ?? 50)));
        $logs = Logger::getRecentLogs('ajax', $lines);
        echo json_encode(['status' => 'ok', 'data' => $logs]);
        break;

    case 'get_cron_logs':
        $lines = max(1, min(500, (int)($_POST['lines'] ?? 50)));
        $logs = Logger::getRecentLogs('cron', $lines);
        echo json_encode(['status' => 'ok', 'data' => $logs]);
        break;

    case 'get_db_logs':
        $lines = max(1, min(500, (int)($_POST['lines'] ?? 50)));
        $logs = Logger::getRecentLogs('db', $lines);
        echo json_encode(['status' => 'ok', 'data' => $logs]);
        break;

    case 'get_app_logs':
        $lines = max(1, min(500, (int)($_POST['lines'] ?? 50)));
        $logs = Logger::getRecentLogs('app', $lines);
        echo json_encode(['status' => 'ok', 'data' => $logs]);
        break;

    case 'get_stats':
        $fileSizes = Logger::getLogFileSizes();
        $errorCount = Logger::getLogCount('error');
        $ajaxCount = Logger::getLogCount('ajax');
        $cronCount = Logger::getLogCount('cron');
        $dbCount = Logger::getLogCount('db');
        $appCount = Logger::getLogCount('app');

        // Get PHP info
        $phpVersion = phpversion();
        $memoryUsage = memory_get_usage(true);
        $peakMemory = memory_get_peak_usage(true);
        $elapsed = Logger::elapsed();

        echo json_encode([
            'status' => 'ok',
            'data' => [
                'fileSizes' => $fileSizes,
                'counts' => [
                    'error' => $errorCount,
                    'ajax'  => $ajaxCount,
                    'cron'  => $cronCount,
                    'db'    => $dbCount,
                    'app'   => $appCount,
                ],
                'php' => [
                    'version'      => $phpVersion,
                    'memory'       => $memoryUsage,
                    'peak_memory'  => $peakMemory,
                    'elapsed_ms'   => round($elapsed * 1000, 2),
                ],
            ],
        ]);
        break;

    case 'get_query_stats':
        // Get query stats from LoggedPDO if available
        global $conn;
        $queryCount = 0;
        $totalTime = 0;
        $slowQueries = [];

        if ($conn instanceof LoggedPDO) {
            $queryCount = $conn->getQueryCount();
            $totalTime = $conn->getTotalQueryTime();
            $slowQueries = $conn->getSlowQueries();
        }

        echo json_encode([
            'status' => 'ok',
            'data' => [
                'query_count'  => $queryCount,
                'total_time'   => round($totalTime, 4),
                'slow_queries' => array_slice($slowQueries, -20), // Last 20 slow queries
            ],
        ]);
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Unknown sub_action']);
        break;
}
exit();
