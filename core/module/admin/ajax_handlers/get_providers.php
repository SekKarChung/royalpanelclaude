<?php
// core/module/admin/ajax_handlers/get_providers.php

// No direct access
if(!defined('PATH')) exit;

try {
    // First, check if we have database connection
    if (!isset($conn) || !$conn) {
        throw new PDOException('Database connection not available');
    }

    // Count total records first
    $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM service_api");
    $countStmt->execute();
    $countResult = $countStmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $conn->prepare("SELECT id, api_name FROM service_api ORDER BY api_name ASC");
    $stmt->execute();
    $providers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Add debug information
    $debug_info = [
        'query_executed' => true,
        'total_records_in_table' => $countResult['total'],
        'record_count_returned' => count($providers),
        'providers_found' => !empty($providers),
        'sample_provider' => !empty($providers) ? $providers[0] : null
    ];

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'providers' => $providers,
        'debug' => $debug_info
    ]);

} catch (PDOException $e) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage(),
        'debug' => [
            'connection_exists' => isset($conn),
            'connection_valid' => isset($conn) && $conn !== null
        ]
    ]);
}
exit();
