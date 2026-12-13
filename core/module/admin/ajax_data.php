

<?php
// admin/ajax_data.php

// Initialize the application context
if (!defined("PATH")) {
    define("PATH", realpath(dirname(__FILE__) . "/../../.."));
}

// Load required files and autoloaders
require_once PATH . "/core/lib/autoload.php";
require_once PATH . "/int/int.php";
// Google dependencies are provided by the root managed autoloader.

// Define the legacy compatibility flag; authentication is enforced below.
if (!defined("KEY")) {
    define("KEY", true);
}

// Start session if not already started
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Check if action is provided
if (!isset($_POST["action"]) || !is_string($_POST["action"])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "error" => "No action specified"]);
    exit();
}

$action = trim($_POST["action"]);
if (empty($action)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "error" => "Invalid action specified",
    ]);
    exit();
}

require_once PATH . "/core/lib/tickets_page.php";

// Check if database connection exists
if (!isset($conn) || !$conn) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "error" => "Database connection not available",
    ]);
    exit();
}

// Check if KEY is defined
if (!defined("KEY") || !KEY) {
    $return =
        "<div class=\"modal-body\"><center><h1>VOID PHP VERSION</h1></center></div>";
    echo json_encode(["content" => $return, "title" => "Error"]);
    exit();
}

// ------------------------------------------------------------------
// SECURITY: Admin authentication check
// ------------------------------------------------------------------
// No admin AJAX action is safe to process without an authenticated admin.
$publicActions = [];

if (!in_array($action, $publicActions, true)) {
    // Verify admin session
    if (
        empty($_SESSION["neira_adminlogin"]) ||
        $_SESSION["neira_adminlogin"] != 1
    ) {
        http_response_code(403);
        echo json_encode([
            "status" => "error",
            "error" => "Admin authentication required.",
        ]);
        exit();
    }

    // Verify admin_access permission from user record
    // NOTE: $user["access"] is already decoded by int.php line 203, do NOT json_decode again
    $userAccess = is_array($user["access"] ?? null) ? $user["access"] : [];
    if (empty($userAccess["admin_access"])) {
        http_response_code(403);
        echo json_encode([
            "status" => "error",
            "error" => "Insufficient permissions.",
        ]);
        exit();
    }

    if ((int) ($settings['otp'] ?? 1) === 2 && ($_SESSION['otp_verified'] ?? false) !== true) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'error' => 'Administrator verification required.']);
        exit();
    }

    // ------------------------------------------------------------------
    // SECURITY: Per-action permission check
    // ------------------------------------------------------------------
    // Some actions expose sensitive data (API keys, secrets, financial info).
    // Users with admin_access but WITHOUT the specific role permission must
    // not be able to retrieve those modals or mutate those resources.
    $actionPermissions = [
        // Providers: exposes API keys and URLs
        "get_provider_status"  => "providers",
        "new_provider"         => "providers",
        "edit_provider"        => "providers",
        "providers_list"       => "providers",
        "get_providers"        => "providers",
        "test_provider"        => "providers",
        "import_services"      => "providers",
        "import_services_list" => "providers",
        "import_service"       => "providers",
        "import_services_last" => "providers",
        "price_providerCal"    => "providers",
        // Bank accounts: exposes financial account details
        "new_bankaccount"      => "bank_accounts",
        "edit_bankaccount"     => "bank_accounts",
        "payment_bankedit"     => "bank_accounts",
        "payment_banknew"      => "bank_accounts",
        // Payment methods: exposes gateway credentials
        "edit_paymentmethod"   => "payments",
        "paymentmethod-sortable" => "payments",
        "import_paymentmethod" => "payments",
        "import_paymentmethod_apply" => "payments",
        "delete_paymentmethod_display" => "payments",
        "bulk_payment_method_action"   => "payments",
        // Payment bonuses
        "new_paymentbonus"     => "payments_bonus",
        "edit_paymentbonus"    => "payments_bonus",
        // Currency
        "add_currency"         => "currency_settings",
        "edit_currency"        => "currency_settings",
        // Client discount modal belongs to the Clients module
        "coustm_rate"          => "users",
        // Services
        "new_service"          => "services",
        "edit_service"         => "services",
        "edit_description"     => "services",
        "service-sortable"     => "services",
        // Categories are managed from the Services module
        "new_category"         => "services",
        "edit_category"        => "services",
        "category-sortable"    => "services",
        // Subscriptions
        "new_subscriptions"    => "subscriptions",
        "edit_subscriptions"   => "subscriptions",
        // Users
        "new_user"             => "users",
        "edit_user"            => "users",
        "pass_user"            => "users",
        "alert_user"           => "users",
        "secret_user"          => "users",
        "export_user"          => "users",
        "price_user"           => "users",
        "copy_price"           => "users",
        // Modules
        "module_ref"           => "modules",
        "module_child"         => "modules",
        "module_balance"       => "modules",
        "module_cache"         => "modules",
        "module_level"         => "modules",
        "module_updates"       => "modules",
        "module_google_signin" => "modules",
        "module_invoices"      => "modules",
        // Integrations are managed from Settings > Integrations, guarded by "modules"
        "edit_google"          => "modules",
        "edit_code"            => "modules",
        "edit_seo"             => "modules",
        // Orders
        "details"              => "orders",
        "order_errors"         => "orders",
        "order_comment"        => "orders",
        "order_details"        => "orders",
        "order_partial"        => "orders",
        "order_start"          => "orders",
        "order_cancel_reason"  => "orders",
        // Client contact list belongs to the Clients module
        "all_numbers"          => "users",
        // Tickets
        "new_ticket"           => "tickets",
        "edit_ticket"          => "tickets",
        // Payments
        "payment_edit"         => "payments",
        "payment_new"          => "payments",
        "payment_detail"       => "payments",
        "payment_complete_confirm" => "payments",
        // Announcements are managed under Appearance, guarded by "pages"
        "new_news"             => "pages",
        "edit_news"            => "pages",
        // Subscriptions expiry
        "subscriptions_expiry" => "subscriptions",
        // Coupons
        "yeni_kupon"           => "kuponlar",
        // Debug dashboard (read-only logs), same permission as the Logs page
        "debug_fetch"          => "logs",
    ];

    if (!array_key_exists($action, $actionPermissions)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'error' => 'Unknown action.']);
        exit();
    }
    if (isset($actionPermissions[$action])) {
        $requiredPermission = $actionPermissions[$action];
        if (empty($userAccess[$requiredPermission])) {
            http_response_code(403);
            echo json_encode([
                "status" => "error",
                "error" => "You do not have permission to perform this action.",
            ]);
            exit();
        }
    }
}

// ------------------------------------------------------------------
// SECURITY: CSRF token validation for all state-changing actions
// ------------------------------------------------------------------
$csrfExemptActions = array_merge($publicActions, ["get_provider_status", "get_providers", "providers_list", "import_services_list", "import_services_last"]);

if (!in_array($action, $csrfExemptActions, true)) {
    $submittedToken = (string) ($_POST["csrf_token"] ?? "");
    $sessionToken = (string) ($_SESSION["csrf_token"] ?? "");
    if (
        $submittedToken === "" ||
        $sessionToken === "" ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        http_response_code(403);
        echo json_encode([
            "status" => "error",
            "message" => "Invalid or missing CSRF token.",
        ]);
        exit();

    }
}

// Centralized logging for admin AJAX (replaces ad-hoc ajax_log/error_log.txt)
Logger::ajax($action, [
    "method" => $_SERVER["REQUEST_METHOD"] ?? "",
    "uri" => $_SERVER["REQUEST_URI"] ?? "",
    "user" => $_SESSION["neira_userid"] ?? null,
]);

// Provide a simple status endpoint for provider balance polling
if ($action === "get_provider_status") {
    $providerId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    if ($providerId <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid provider id",
        ]);
        exit();
    }
    $stmt = $conn->prepare(
        "SELECT balance, last_balance_check, balance_error FROM service_api WHERE id = :id",
    );
    $stmt->execute(["id" => $providerId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo json_encode([
            "status" => "error",
            "message" => "Provider not found",
        ]);
        exit();
    }
    if (!empty($row["balance_error"])) {
        echo json_encode([
            "status" => "error",
            "message" => htmlspecialchars($row["balance_error"]),
        ]);
    } elseif (!empty($row["last_balance_check"])) {
        echo json_encode([
            "status" => "complete",
            "balance" => $row["balance"],
            "last_balance_check_formatted" => !empty($row["last_balance_check"])
                ? date("Y-m-d H:i:s", strtotime($row["last_balance_check"]))
                : null,
            "balance_error" => null,
        ]);
    } else {
        echo json_encode(["status" => "pending"]);
    }
    exit();
}

// Test provider connection
if ($action === "test_provider") {
    $providerId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    if ($providerId <= 0) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid provider id",
        ]);
        exit();
    }

    $stmt = $conn->prepare(
        "SELECT api_url, api_key FROM service_api WHERE id = :id",
    );
    $stmt->execute(["id" => $providerId]);
    $provider = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$provider) {
        echo json_encode([
            "success" => false,
            "message" => "Provider not found",
        ]);
        exit();
    }

    try {
        require_once PATH . "/core/module/client/cron/smmapi.php";
        $smmapi = new SMMApi();
        $result = $smmapi->action(
            ["key" => $provider["api_key"], "action" => "balance"],
            $provider["api_url"],
        );

        if (
            isset($result["balance"]) ||
            (is_object($result) && isset($result->balance))
        ) {
            echo json_encode([
                "success" => true,
                "message" => "Connection successful",
            ]);
        } else {
            echo json_encode([
                "success" => false,
                "message" => "Invalid response from provider",
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            "success" => false,
            "message" => "Error: " . $e->getMessage(),
        ]);
    }
    exit();
}

// Get languages
$languages = $conn->prepare(
    "SELECT * FROM languages WHERE language_type=:type",
);
$languages->execute(["type" => 2]);
$languages = $languages->fetchAll(PDO::FETCH_ASSOC);

$ticketModalActions = ["new_ticket", "edit_ticket"];
if (in_array($action, $ticketModalActions, true)) {
    $submittedToken = (string) ($_POST["csrf_token"] ?? "");
    $sessionToken = (string) ($_SESSION["csrf_token"] ?? "");
    if (
        $submittedToken === "" ||
        $sessionToken === "" ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        http_response_code(403);
        echo json_encode([
            "status" => "error",
            "message" => "Invalid CSRF token.",
        ]);
        exit();
    }
}

if ($action == "providers_list") {
    require_once PATH . "/core/module/admin/ajax_handlers/providers_list.php";
} elseif ($action == "get_providers") {
    require_once PATH . "/core/module/admin/ajax_handlers/get_providers.php";
} elseif ($action == "paymentmethod-sortable") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/paymentmethod-sortable.php";
} elseif ($action == "service-sortable") {
    require_once PATH . "/core/module/admin/ajax_handlers/service-sortable.php";
} elseif ($action == "category-sortable") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/category-sortable.php";
} elseif ($action == "secret_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/secret_user.php";
} elseif ($action == "new_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_user.php";
} elseif ($action == "edit_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_user.php";
} elseif ($action == "pass_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/pass_user.php";
} elseif ($action == "alert_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/alert_user.php";
} elseif ($action == "new_service") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_service.php";
} elseif ($action == "edit_service") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_service.php";
} elseif ($action == "edit_description") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_description.php";
} elseif ($action == "new_subscriptions") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/new_subscriptions.php";
} elseif ($action == "edit_subscriptions") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/edit_subscriptions.php";
} elseif ($action == "new_category") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_category.php";
} elseif ($action == "edit_category") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_category.php";
} elseif ($action == "import_services") {
    require_once PATH . "/core/module/admin/ajax_handlers/import_services.php";
} elseif ($action == "import_services_list") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/import_services_list.php";
} elseif ($action == "import_service") {
    require_once PATH . "/core/module/admin/ajax_handlers/import_service.php";
} elseif ($action == "import_services_last") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/import_services_last.php";
} elseif ($action == "price_providerCal") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/price_providerCal.php";
} elseif ($action == "new_ticket") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_ticket.php";
} elseif ($action == "edit_paymentmethod") {
    $paymentMethod = $_POST["id"];
    $paymentMethodFile = basename($paymentMethod);
    if (strtolower($paymentMethodFile) === "perfectmoney") {
        http_response_code(410);
        echo json_encode([
            "status" => "error",
            "error" => "Perfect Money has been retired.",
        ]);
        exit();
    }
    $handlerFile =
        PATH .
        "/core/module/admin/ajax_handlers/edit_paymentmethod/" .
        $paymentMethodFile .
        ".php";
    Logger::ajax("edit_paymentmethod_request", [
        "id" => $paymentMethodFile,
        "handler" => $handlerFile,
        "exists" => file_exists($handlerFile),
    ]);
    if (file_exists($handlerFile)) {
        require_once $handlerFile;
        Logger::ajax("edit_paymentmethod_loaded", ["id" => $paymentMethodFile]);
    } else {
        // Handle case where payment method file doesn't exist
        echo json_encode([
            "status" => "error",
            "error" =>
                "Payment method handler not found: " .
                htmlspecialchars($paymentMethod),
        ]);
        Logger::ajax("edit_paymentmethod_missing", [
            "id" => $paymentMethodFile,
        ]);
        exit();
    }
} elseif ($action == "new_bankaccount") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_bankaccount.php";
} elseif ($action == "edit_bankaccount") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_bankaccount.php";
} elseif ($action == "new_paymentbonus") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_paymentbonus.php";
} elseif ($action == "payment_bankedit") {
    require_once PATH . "/core/module/admin/ajax_handlers/payment_bankedit.php";
} elseif ($action == "payment_banknew") {
    require_once PATH . "/core/module/admin/ajax_handlers/payment_banknew.php";
} elseif ($action == "edit_paymentbonus") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/edit_paymentbonus.php";
} elseif ($action == "new_provider") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_provider.php";
} elseif ($action == "edit_provider") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_provider.php";
} elseif ($action == "new_news") {
    require_once PATH . "/core/module/admin/ajax_handlers/new_news.php";
} elseif ($action == "edit_news") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_news.php";
} elseif ($action == "export_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/export_user.php";
} elseif ($action == "all_numbers") {
    require_once PATH . "/core/module/admin/ajax_handlers/all_numbers.php";
} elseif ($action == "details") {
    require_once PATH . "/core/module/admin/ajax_handlers/details.php";
} elseif ($action == "price_user") {
    require_once PATH . "/core/module/admin/ajax_handlers/price_user.php";
} elseif ($action == "order_errors") {
    require_once PATH . "/core/module/admin/ajax_handlers/order_errors.php";
} elseif ($action == "order_comment") {
    require_once PATH . "/core/module/admin/ajax_handlers/order_comment.php";
} elseif ($action == "order_details") {
    require_once PATH . "/core/module/admin/ajax_handlers/order_details.php";
} elseif ($action == "order_cancel_reason") {
    require_once PATH . "/core/module/admin/ajax_handlers/order_cancel_reason.php";
} elseif ($action == "order_start") {
    require_once PATH . "/core/module/admin/ajax_handlers/order_start.php";
} elseif ($action == "order_partial") {
    require_once PATH . "/core/module/admin/ajax_handlers/order_partial.php";
} elseif ($action == "subscriptions_expiry") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/subscriptions_expiry.php";
} elseif ($action == "payment_edit") {
    require_once PATH . "/core/module/admin/ajax_handlers/payment_edit.php";
} elseif ($action == "payment_new") {
    require_once PATH . "/core/module/admin/ajax_handlers/payment_new.php";
} elseif ($action == "payment_detail") {
    require_once PATH . "/core/module/admin/ajax_handlers/payment_detail.php";
} elseif ($action == "payment_complete_confirm") {
    require_once PATH . "/core/module/admin/ajax_handlers/payment_complete_confirm.php";
} elseif ($action == "module_ref") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_ref.php";
} elseif ($action == "module_child") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_child.php";
} elseif ($action == "module_balance") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_balance.php";
} elseif ($action == "module_cache") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_cache.php";
} elseif ($action == "module_level") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_level.php";
} elseif ($action == "module_updates") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_updates.php";
} elseif ($action == "module_google_signin") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_google_signin.php";
} elseif ($action == "module_invoices") {
    require_once PATH . "/core/module/admin/ajax_handlers/module_invoices.php";
} elseif ($action == "edit_code") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_code.php";
} elseif ($action == "edit_google") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_google.php";
} elseif ($action == "edit_seo") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_seo.php";
} elseif ($action == "edit_ticket") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_ticket.php";
} elseif ($action == "yeni_kupon") {
    require_once PATH . "/core/module/admin/ajax_handlers/yeni_kupon.php";
}
// Fixed unmatched closing braces and improved structure

if ($action == "add_currency") {
    require_once PATH . "/core/module/admin/ajax_handlers/add_currency.php";
}
if ($action == "edit_currency") {
    require_once PATH . "/core/module/admin/ajax_handlers/edit_currency.php";
} elseif ($action == "coustm_rate") {
    require_once PATH . "/core/module/admin/ajax_handlers/coustm_rate.php";
} elseif ($action == "copy_price") {
    require_once PATH . "/core/module/admin/ajax_handlers/copy_price.php";
}
// New admin actions for payment method import/hide
if ($action == "import_paymentmethod") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/import_paymentmethod.php";
}
if ($action == "import_paymentmethod_apply") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/import_paymentmethod_apply.php";
}
if ($action == "delete_paymentmethod_display") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/delete_paymentmethod_display.php";
}
// Debug dashboard (admin/debug): read-only log data, guarded by the "logs" permission above.
if ($action == "debug_fetch") {
    require_once PATH . "/core/module/admin/ajax_handlers/debug_fetch.php";
}
if ($action == "bulk_payment_method_action") {
    require_once PATH .
        "/core/module/admin/ajax_handlers/bulk_payment_method_action.php";
}


?>
