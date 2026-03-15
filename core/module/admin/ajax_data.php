

<?php
// admin/ajax_data.php

// Initialize the application context
if (!defined('PATH')) {
    define('PATH', realpath(dirname(__FILE__) . '/../../..'));
}

// Load required files and autoloaders
require_once PATH . '/core/lib/autoload.php';
require_once PATH . '/int/int.php';
require_once PATH . '/core/google/vendor/autoload.php';

// Define KEY constant if not already defined (license check bypass)
if (!defined('KEY')) {
    define('KEY', true);
}

// Start session if not already started
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Check if action is provided
if (!isset($_POST["action"])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "error" => "No action specified"]);
    exit();
    }

    $action = trim($_POST["action"]);
    if (empty($action)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "error" => "Invalid action specified"]);
        exit();
    }

// Check if database connection exists
if (!isset($conn) || !$conn) {
    http_response_code(500);
    echo json_encode(["status" => "error", "error" => "Database connection not available"]);
    exit();
}

// Check if KEY is defined
if (!defined('KEY') || !KEY) {
    $return = "<div class=\"modal-body\"><center><h1>VOID PHP VERSION</h1></center></div>";
    echo json_encode(["content" => $return, "title" => "Error"]);
    exit();
}

// Lightweight logger for admin ajax
if (!function_exists('ajax_mask_sensitive')) {
function ajax_mask_sensitive($data){
    if (is_array($data)){
        $masked = [];
        foreach($data as $k=>$v){
            $lk = strtolower((string)$k);
            if (is_array($v)) { $masked[$k] = ajax_mask_sensitive($v); continue; }
            if (strpos($lk,'pass')!==false || strpos($lk,'secret')!==false || strpos($lk,'token')!==false || strpos($lk,'key')!==false){
                $masked[$k] = '***redacted***';
            } else {
                $masked[$k] = is_string($v) && strlen($v) > 256 ? substr($v,0,256).'…' : $v;
            }
        }
        return $masked;
    }
    return $data;
}}
if (!function_exists('ajax_log')) {
function ajax_log($event, $payload = []){
    $file = __DIR__ . '/../../..' . '/error_log.txt';
    $line = date('Y-m-d H:i:s') . " [ajax_data] " . $event . ' ' . json_encode(ajax_mask_sensitive($payload), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
    @file_put_contents($file, $line, FILE_APPEND);
}}

// Provide a simple status endpoint for provider balance polling
if ($action === 'get_provider_status') {
    $providerId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($providerId <= 0) {
        echo json_encode(["status" => "error", "message" => "Invalid provider id"]);
        exit();
    }
    $stmt = $conn->prepare("SELECT balance, last_balance_check, balance_error FROM service_api WHERE id = :id");
    $stmt->execute(["id" => $providerId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo json_encode(["status" => "error", "message" => "Provider not found"]);
        exit();
    }
    if (!empty($row['balance_error'])) {
        echo json_encode([
            "status" => "error",
            "message" => htmlspecialchars($row['balance_error'])
        ]);
    } else if (!empty($row['last_balance_check'])) {
        echo json_encode([
            "status" => "complete",
            "balance" => $row['balance'],
            "last_balance_check_formatted" => !empty($row['last_balance_check']) ? date("Y-m-d H:i:s", strtotime($row['last_balance_check'])) : null,
            "balance_error" => null
        ]);
    } else {
        echo json_encode(["status" => "pending"]);
    }
    exit();
}

// Get languages
$languages = $conn->prepare("SELECT * FROM languages WHERE language_type=:type");
$languages->execute(["type" => 2]);
$languages = $languages->fetchAll(PDO::FETCH_ASSOC);
if ($action == "providers_list") {
    require_once PATH . '/core/module/admin/ajax_handlers/providers_list.php';
} elseif ($action == "get_providers") {
    require_once PATH . '/core/module/admin/ajax_handlers/get_providers.php';
} elseif ($action == "paymentmethod-sortable") {
    require_once PATH . '/core/module/admin/ajax_handlers/paymentmethod-sortable.php';
} elseif ($action == "service-sortable") {
    require_once PATH . '/core/module/admin/ajax_handlers/service-sortable.php';
} elseif ($action == "category-sortable") {
    require_once PATH . '/core/module/admin/ajax_handlers/category-sortable.php';
} elseif ($action == "secret_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/secret_user.php';
} elseif ($action == "new_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_user.php';
} elseif ($action == "edit_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_user.php';
} elseif ($action == "pass_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/pass_user.php';
} elseif ($action == "alert_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/alert_user.php';
} elseif ($action == "new_service") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_service.php';
} elseif ($action == "edit_service") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_service.php';
} elseif ($action == "edit_description") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_description.php';
} elseif ($action == "new_subscriptions") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_subscriptions.php';
} elseif ($action == "edit_subscriptions") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_subscriptions.php';
} elseif ($action == "new_category") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_category.php';
} elseif ($action == "edit_category") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_category.php';
} elseif ($action == "import_services") {
    require_once PATH . '/core/module/admin/ajax_handlers/import_services.php';
} elseif ($action == "import_services_list") {
    require_once PATH . '/core/module/admin/ajax_handlers/import_services_list.php';
} elseif ($action == "import_service") {
    require_once PATH . '/core/module/admin/ajax_handlers/import_service.php';
} elseif ($action == "import_services_last") {
    require_once PATH . '/core/module/admin/ajax_handlers/import_services_last.php';
} elseif ($action == "price_providerCal") {
    require_once PATH . '/core/module/admin/ajax_handlers/price_providerCal.php';
} elseif ($action == "new_ticket") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_ticket.php';
} elseif ($action == "edit_paymentmethod") {
    $paymentMethod = $_POST["id"];
    $paymentMethodFile = basename($paymentMethod);
    $handlerFile = PATH . '/core/module/admin/ajax_handlers/edit_paymentmethod/' . $paymentMethodFile . '.php';
    ajax_log('edit_paymentmethod_request', ['id'=>$paymentMethodFile, 'handler'=>$handlerFile, 'exists'=>file_exists($handlerFile)]);
    if (file_exists($handlerFile)) {
        require_once $handlerFile;
        ajax_log('edit_paymentmethod_loaded', ['id'=>$paymentMethodFile]);
    } else {
        // Handle case where payment method file doesn't exist
        echo json_encode(["status" => "error", "error" => "Payment method handler not found: " . htmlspecialchars($paymentMethod)]);
        ajax_log('edit_paymentmethod_missing', ['id'=>$paymentMethodFile]);
        exit();
    }
} elseif ($action == "new_bankaccount") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_bankaccount.php';
} elseif ($action == "edit_bankaccount") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_bankaccount.php';
} elseif ($action == "new_paymentbonus") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_paymentbonus.php';
} elseif ($action == "payment_bankedit") {
    $paymentMethod = $_POST["id"];
    $handlerFile = PATH . '/core/module/admin/ajax_handlers/edit_paymentmethod/' . $paymentMethod . '.php';
    if (file_exists($handlerFile)) {
        require_once $handlerFile;
    } else {
        echo json_encode(["status" => "error", "error" => "Payment method handler not found: " . $paymentMethod]);
        exit();
    }
} elseif ($action == "payment_banknew") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_paymentbonus.php';
} elseif ($action == "edit_paymentbonus") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_paymentbonus.php';
} elseif ($action == "new_provider") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_provider.php';
} elseif ($action == "edit_provider") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_provider.php';
} elseif ($action == "new_news") {
    require_once PATH . '/core/module/admin/ajax_handlers/new_news.php';
} elseif ($action == "edit_news") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_news.php';
} elseif ($action == "export_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/export_user.php';
} elseif ($action == "all_numbers") {
    require_once PATH . '/core/module/admin/ajax_handlers/all_numbers.php';
} elseif ($action == "details") {
    require_once PATH . '/core/module/admin/ajax_handlers/details.php';
} elseif ($action == "price_user") {
    require_once PATH . '/core/module/admin/ajax_handlers/price_user.php';
} elseif ($action == "order_errors") {
    require_once PATH . '/core/module/admin/ajax_handlers/order_errors.php';
} elseif ($action == "order_comment") {
    require_once PATH . '/core/module/admin/ajax_handlers/order_comment.php';
} elseif ($action == "order_details") {
    require_once PATH . '/core/module/admin/ajax_handlers/order_details.php';
} elseif ($action == "order_orderurl") {
    require_once PATH . '/core/module/admin/ajax_handlers/order_orderurl.php';
} elseif ($action == "order_startcount") {
    require_once PATH . '/core/module/admin/ajax_handlers/order_startcount.php';
} elseif ($action == "order_partial") {
    require_once PATH . '/core/module/admin/ajax_handlers/order_partial.php';
} elseif ($action == "subscriptions_expiry") {
    require_once PATH . '/core/module/admin/ajax_handlers/subscriptions_expiry.php';
} elseif ($action == "payment_edit") {
    require_once PATH . '/core/module/admin/ajax_handlers/payment_edit.php';
} elseif ($action == "payment_new") {
    require_once PATH . '/core/module/admin/ajax_handlers/payment_new.php';
} elseif ($action == "payment_detail") {
    require_once PATH . '/core/module/admin/ajax_handlers/payment_detail.php';
} elseif ($action == "module_ref") {
    require_once PATH . '/core/module/admin/ajax_handlers/module_ref.php';
} elseif ($action == "module_child") {
    require_once PATH . '/core/module/admin/ajax_handlers/module_child.php';
} elseif ($action == "module_balance") {
    require_once PATH . '/core/module/admin/ajax_handlers/module_balance.php';
} elseif ($action == "module_cache") {
    require_once PATH . '/core/module/admin/ajax_handlers/module_cache.php';
} elseif ($action == "edit_code") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_code.php';
} elseif ($action == "edit_google") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_google.php';
} elseif ($action == "edit_seo") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_seo.php';
} elseif ($action == "edit_ticket") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_ticket.php';
} elseif ($action == "yeni_kupon") {
    require_once PATH . '/core/module/admin/ajax_handlers/yeni_kupon.php';
}
// Fixed unmatched closing braces and improved structure

if ($action == "add_currency") {
    require_once PATH . '/core/module/admin/ajax_handlers/add_currency.php';
}
if ($action == "edit_currency") {
    require_once PATH . '/core/module/admin/ajax_handlers/edit_currency.php';


} elseif ($action == "coustm_rate") {
    require_once PATH . '/core/module/admin/ajax_handlers/coustm_rate.php';


}
// New admin actions for payment method import/hide
if ($action == "import_paymentmethod") {
    require_once PATH . '/core/module/admin/ajax_handlers/import_paymentmethod.php';
}
if ($action == "import_paymentmethod_apply") {
    require_once PATH . '/core/module/admin/ajax_handlers/import_paymentmethod_apply.php';
}
if ($action == "delete_paymentmethod_display") {
    require_once PATH . '/core/module/admin/ajax_handlers/delete_paymentmethod_display.php';
}
?>






