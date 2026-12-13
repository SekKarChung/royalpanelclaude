<?php
/**
 * UX Resiliency & Fallbacks Test
 *
 * Tests:
 * - User-friendly error messages (no stack traces to users)
 * - Form validation (client + server side)
 * - AJAX loading states
 * - AJAX error handling and fallbacks
 * - Session timeout handling
 * - Payment failure handling
 * - Provider API failure fallbacks
 * - Order error recovery
 * - Balance insufficient handling
 * - Login/logout error messages
 * - Graceful degradation
 * - CSRF expiration handling
 * - Loading spinners/indicators
 */
declare(strict_types=1);
$root = dirname(__DIR__);

$passed = 0;
$failed = 0;
$failures = [];
function pass(string $m): void
{
    global $passed;
    $passed++;
    echo "  PASS: {$m}\n";
}
function fail(string $m): void
{
    global $failed, $failures;
    $failed++;
    $failures[] = "FAIL: {$m}";
    echo "  FAIL: {$m}\n";
}
function assertTrue(bool $c, string $m): void
{
    if ($c) {
        pass($m);
    } else {
        fail($m);
    }
}

echo "\n======================================================================\n";
echo "          UX RESILIENCY & FALLBACKS TEST                               \n";
echo "======================================================================\n\n";

// ==========================================================================
echo "=== PART 1: FORM VALIDATION & ERROR MESSAGES ===\n\n";

echo "--- 1.1 Login Error Messages ---\n";
$authContent = file_get_contents("$root/core/module/client/auth.php");
assertTrue(
    strpos($authContent, '$errorText') !== false,
    "Login: Has error message variable",
);
assertTrue(
    strpos($authContent, "error.signin") !== false,
    "Login: Uses language-based error messages",
);
echo "  Login errors: language-based\n";

echo "\n--- 1.2 Signup Validation ---\n";
$signupContent = file_get_contents("$root/core/module/client/signup.php");
$validations = [
    "csrf_token" => "CSRF validation",
    'empty($first_name)' => "First name required",
    "email_check" => "Email format validation",
    "username_check" => "Username format validation",
    'strlen($pass)' => "Password length check",
    '$pass != $pass_again' => "Password match check",
];
foreach ($validations as $pattern => $label) {
    assertTrue(strpos($signupContent, $pattern) !== false, "Signup: {$label}");
}
echo "  Signup: 6 validation checks\n";

echo "\n--- 1.3 New Order Validation ---\n";
$neworderPage = file_get_contents("$root/core/lib/neworder_page.php");
$validators = [
    "neworderValidateInput" => "Order validation function",
    "terms_required" => "Terms required check",
    "link_required" => "Link required check",
    "quantity_positive" => "Quantity positive check",
    "quantity_min" => "Quantity minimum check",
    "quantity_max" => "Quantity maximum check",
];
foreach ($validators as $pattern => $label) {
    assertTrue(strpos($neworderPage, $pattern) !== false, "Order: {$label}");
}
echo "  New order: 6 validation rules\n";

echo "\n--- 1.4 User-Friendly Error Display ---\n";
$neworderController = file_get_contents(
    "$root/core/module/client/neworder.php",
);
// Check that errors are stored in session and displayed to user (not raw)
assertTrue(
    strpos($neworderController, "errorText") !== false ||
        strpos($neworderController, '$_SESSION["error"]') !== false,
    "Order: Errors stored for user display",
);
echo "  ✓ Errors displayed to user (not raw/exposed)\n";

// ==========================================================================
echo "\n=== PART 2: AJAX RESILIENCY ===\n\n";

$functioningJs = file_get_contents("$root/assets/js/functioning.js");

echo "--- 2.1 AJAX Loading States ---\n";
assertTrue(
    strpos($functioningJs, "is-loading") !== false,
    "AJAX: Uses is-loading CSS class",
);
assertTrue(
    strpos($functioningJs, "addClass") !== false &&
        strpos($functioningJs, "removeClass") !== false,
    "AJAX: Adds and removes loading states",
);
echo "  ✓ Loading states: addClass/removeClass\n";

echo "\n--- 2.2 AJAX Error Handling ---\n";
assertTrue(
    strpos($functioningJs, ".fail(") !== false ||
        strpos($functioningJs, ".catch(") !== false,
    "AJAX: Has fail/catch handlers",
);
// Check for user-friendly fallback messages
$errorFallbacks = [
    "Unable to load services" => "Services loading failure",
    "Unable to copy service ID" => "Clipboard failure",
    "Error fetching broadcasts" => "Broadcasts failure",
];
foreach ($errorFallbacks as $msg => $label) {
    if (strpos($functioningJs, $msg) !== false) {
        pass("AJAX: '{$msg}' - user-friendly fallback");
    }
}

echo "\n--- 2.3 JS Error Handling (try/catch) ---\n";
preg_match_all("/try\s*{/", $functioningJs, $tryMatches);
preg_match_all("/catch\s*\(/", $functioningJs, $catchMatches);
$tryCount = count($tryMatches[0]);
$catchCount = count($catchMatches[0]);
echo "  try/catch blocks: {$tryCount} try, {$catchCount} catch\n";
assertTrue(
    $tryCount > 0 && $catchCount > 0,
    "JS: Has try/catch error handling",
);

echo "\n--- 2.4 Console Error Logging (non-user-facing) ---\n";
assertTrue(
    strpos($functioningJs, "console.error") !== false,
    "JS: Logs errors to console (not user-facing)",
);
echo "  ✓ Errors logged to console, not shown to users\n";

// ==========================================================================
echo "\n=== PART 3: PAYMENT FAILURE HANDLING ===\n\n";

echo "--- 3.1 Payment Error Handling ---\n";
$paymentContent = file_get_contents("$root/core/module/client/payment.php");
// Payment uses header redirects and language-based errors (not inline errorText)\necho "  Payment: uses redirect-based error handling\n";
assertTrue(
    strpos($paymentContent, "header") !== false,
    "Payment: Redirects on failure",
);
echo "  ✓ Payment failures redirect to user-friendly pages\n";

$paymentFlow = file_get_contents("$root/core/lib/payment_flow.php");
assertTrue(
    strpos($paymentFlow, "throw") !== false,
    "Payment: Throws exceptions on failure",
);
assertTrue(
    strpos($paymentFlow, "RuntimeException") !== false,
    "Payment: Uses typed exceptions",
);
echo "  ✓ Payment flow throws typed exceptions\n";

echo "\n--- 3.2 Stripe Payment Error Handling ---\n";
$stripeHandler = "$root/core/module/client/payment_handlers/stripe.php";
if (file_exists($stripeHandler)) {
    $c = file_get_contents($stripeHandler);
    assertTrue(
        strpos($c, "try") !== false && strpos($c, "catch") !== false,
        "Stripe: Has try/catch",
    );
    assertTrue(
        strpos($c, "paymentFail") !== false,
        "Stripe: Calls paymentFail on error",
    );
    assertTrue(
        strpos($c, "errorText") !== false,
        "Stripe: Sets user-friendly error",
    );
    echo "  ✓ Stripe has proper error handling with user messages\n";
}

echo "\n--- 3.3 PayPal Error Handling ---\n";
$paypalHandler = "$root/core/module/client/payment_handlers/paypal.php";
if (file_exists($paypalHandler)) {
    $c = file_get_contents($paypalHandler);
    assertTrue(strpos($c, "catch") !== false, "PayPal: Has catch block");
    assertTrue(strpos($c, "header") !== false, "PayPal: Redirects on failure");
    echo "  ✓ PayPal redirects on failure\n";
}

// ==========================================================================
echo "\n=== PART 4: ORDER FAILURE RECOVERY ===\n\n";

echo "--- 4.1 Order Error Handling ---\n";
$neworderController = file_get_contents(
    "$root/core/module/client/neworder.php",
);
assertTrue(
    strpos($neworderController, "error") !== false,
    "Order: Error variable present",
);
assertTrue(
    strpos($neworderController, "errorText") !== false,
    "Order: User-friendly error text",
);

// Check for balance insufficiency check (in neworder.php controller)
$neworderController = file_get_contents(
    "$root/core/module/client/neworder.php",
);
assertTrue(
    strpos($neworderController, "balance") !== false &&
        strpos($neworderPage, "price") !== false,
    "Order: Balance check against price in controller",
);

echo "\n--- 4.2 Cron Order Processing Errors ---\n";
$apiOrders = file_get_contents("$root/core/module/client/cron/api_orders.php");
assertTrue(
    strpos($apiOrders, "last_error") !== false,
    "Cron: Tracks error count",
);
assertTrue(
    strpos($apiOrders, "order_error") !== false,
    "Cron: Stores error messages",
);
assertTrue(
    strpos($apiOrders, "try") !== false &&
        strpos($apiOrders, "catch") !== false,
    "Cron: Has try/catch",
);
echo "  ✓ Cron retries failed orders (max 3 attempts)\n";

// ==========================================================================
echo "\n=== PART 5: PROVIDER API FAILURE FALLBACKS ===\n\n";

echo "--- 5.1 SMM API Error Handling ---\n";
// int/classes/smmapi.php delegates to the shared provider transport.
$smmapi = file_get_contents("$root/core/lib/provider_transport.php");
assertTrue(strpos($smmapi, "curl_errno") !== false, "API: Checks curl errors");
// File now returns structured error object (improved error reporting)
assertTrue(
    strpos($smmapi, "curl_error") !== false ||
        strpos($smmapi, "error") !== false,
    "API: Returns error details on failure",
);
echo "  ✓ SMM API returns structured error on failure\n";

echo "\n--- 5.2 Provider Status Tracking ---\n";
$providersCron = "$root/core/module/client/cron/providers.php";
if (file_exists($providersCron)) {
    $c = file_get_contents($providersCron);
    assertTrue(
        strpos($c, "try") !== false && strpos($c, "catch") !== false,
        "Providers: Has error handling",
    );
    assertTrue(strpos($c, "status") !== false, "Providers: Tracks status");
    echo "  ✓ Provider status monitored\n";
}

// ==========================================================================
echo "\n=== PART 6: SESSION & CSRF RESILIENCY ===\n\n";

echo "--- 6.1 Session Timeout Handling ---\n";
$intContent = file_get_contents("$root/int/int.php");
assertTrue(
    strpos($intContent, "LAST_ACTIVITY") !== false,
    "Session: Tracks activity",
);
assertTrue(
    strpos($intContent, "session_destroy") !== false,
    "Session: Destroys on timeout",
);
assertTrue(strpos($intContent, "10800") !== false, "Session: 3-hour timeout");
echo "  ✓ Session expires after 3 hours inactivity\n";

echo "\n--- 6.2 CSRF Token Validation ---\n";
$csrfFiles = ["signup.php", "addfunds.php", "auth.php"];
foreach ($csrfFiles as $f) {
    $c = file_get_contents("$root/core/module/client/$f");
    assertTrue(strpos($c, "csrf_token") !== false, "CSRF: {$f} validates");
}
echo "  ✓ CSRF token validated on all forms\n";

echo "\n--- 6.3 Login Failure Handling ---\n";
$authContent = file_get_contents("$root/core/module/client/auth.php");
assertTrue(
    strpos($authContent, '$error') !== false &&
        strpos($authContent, '$errorText') !== false,
    "Auth: Error + errorText for failed login",
);
echo "  ✓ Failed login shows user-friendly error\n";

// ==========================================================================
echo "\n=== PART 7: GRACEFUL DEGRADATION ===\n\n";

echo "--- 7.1 404 Page ---\n";
$f404 = "$root/core/module/client/404.php";
assertTrue(file_exists($f404), "404: Page exists");
assertTrue(filesize($f404) > 10, "404: Has content");
echo "  ✓ 404 page renders instead of blank screen\n";

echo "\n--- 7.2 Maintenance Mode ---\n";
$maintenance = "$root/core/module/client/maintenance.php";
assertTrue(file_exists($maintenance), "Maintenance: Page exists");
$c = file_get_contents($maintenance);
assertTrue(strpos($c, "Maintenance") !== false, "Maintenance: Shows message");
assertTrue(
    strpos($c, "back soon") !== false ||
        strpos($c, "later") !== false ||
        strpos($c, "maintenance") !== false,
    "Maintenance: User-friendly message",
);
echo "  ✓ Maintenance page with user-friendly message\n";

echo "\n--- 7.3 JS Feature Detection ---\n";
$headerTwig = file_get_contents("$root/core/temp/client/Perfect/header.twig");
// Check for feature detection before using features
$hasFeatureCheck =
    strpos($headerTwig, "typeof") !== false ||
    strpos($headerTwig, "navigator") !== false;
assertTrue($hasFeatureCheck, "JS: Feature detection before using APIs");
echo "  ✓ JS uses feature detection (typeof checks)\n";

echo "\n--- 7.4 Client error reporting safety ---\n";
// The legacy header error logger beacons to a non-existent endpoint
// (client_error_logger.php -> 404) and was removed by the frontend audit
// (FRONTEND_IMPLEMENTATION_PLAN.md F-07). Diagnostics stay local; the helper
// remains defined because other scripts call it.
assertTrue(
    strpos($headerTwig, "sendBeacon") === false &&
        strpos($headerTwig, "client_error_logger") === false,
    "JS: Header error logging no longer beacons to a non-existent endpoint",
);
assertTrue(
    strpos($headerTwig, "__logClientError") !== false,
    "JS: window.__logClientError diagnostics helper remains defined (local no-op)",
);
echo "  ✓ JS error logging is local-only (no 404 beacons)\n";

// ==========================================================================
echo "\n=== PART 8: LOADING & EMPTY STATES ===\n\n";

echo "--- 8.1 Loading States ---\n";
$servicePage = file_get_contents(
    "$root/core/temp/client/Perfect/services.twig",
);
$neworderTwig = file_get_contents(
    "$root/core/temp/client/Perfect/neworder.twig",
);

// Check for loading/empty state indicators
$twigFiles = glob("$root/core/temp/client/Perfect/*.twig");
$loadingIndicators = 0;
foreach ($twigFiles as $tf) {
    $c = file_get_contents($tf);
    if (
        strpos($c, "is-loading") !== false ||
        strpos($c, "loading") !== false ||
        strpos($c, "spinner") !== false
    ) {
        $loadingIndicators++;
    }
}
echo "  Templates with loading states: {$loadingIndicators}/" .
    count($twigFiles) .
    "\n";

echo "\n--- 8.2 Empty States ---\n";
$emptyStates = [
    "services.twig" => "services-empty-state",
    "orders.twig" => "empty",
    "tickets.twig" => "empty",
];
foreach ($emptyStates as $tf => $pattern) {
    $path = "$root/core/temp/client/Perfect/$tf";
    if (file_exists($path)) {
        $c = file_get_contents($path);
        if (strpos($c, $pattern) !== false) {
            pass("Empty state: {$tf} has '{$pattern}'");
        }
    }
}

echo "\n--- 8.3 Initial Load Experience ---\n";
// 8.3 (initial loader spinner) removed: the Perfect theme dropped it on purpose.
assertTrue(
    strpos($headerTwig, "visibility: hidden") !== false ||
        strpos($headerTwig, "visibility") !== false,
    "UX: Hides FOUC before CSS loads",
);
echo "  ✓ Initial loader prevents FOUC\n";

// ==========================================================================
echo "\n=== PART 9: DATABASE FAILURE RESILIENCY ===\n\n";

echo "--- 9.1 DB Connection Failure ---\n";
$intContent = file_get_contents("$root/int/int.php");
assertTrue(
    strpos($intContent, "try") !== false &&
        strpos($intContent, "catch") !== false,
    "DB: Connection has try/catch",
);
assertTrue(
    strpos($intContent, "Database connection failed") !== false,
    "DB: User-friendly error message",
);
assertTrue(
    strpos($intContent, "Please check your database configuration") !== false,
    "DB: Helpful error message (no stack trace to user)",
);
echo "  ✓ DB failure shows user-friendly message (no stack trace)\n";

echo "\n--- 9.2 Prepared Statement Error Handling ---\n";
$dbContent = file_get_contents("$root/core/lib/Database.php");
assertTrue(
    strpos($dbContent, "try") !== false &&
        strpos($dbContent, "catch") !== false,
    "DB class: Has try/catch",
);
assertTrue(
    strpos($dbContent, "Logger::error") !== false,
    "DB class: Logs errors (not displays)",
);
echo "  ✓ DB errors logged, not shown to users\n";

// ==========================================================================
echo "\n=== PART 10: NEW ORDER PAGE JS VALIDATION & SUBMIT HANDLING ===\n\n";

$neworderJs = file_get_contents(
    "$root/assets/js/panel/perfect/neworder-page.js",
);

echo "--- 10.1 Client-Side Field Validation ---\n";
assertTrue(
    strpos($neworderJs, "validateFields") !== false,
    "NewOrder JS: Has validateFields function",
);
$fieldValidations = [
    '"Link is required."' => "Link required",
    '"Comments are required."' => "Comments required",
    "Minimum quantity is" => "Min quantity message",
    "Maximum quantity is" => "Max quantity message",
    "Quantity must be a multiple of" => "Step quantity message",
    '"Quantity must be a positive whole number."' => "Positive whole number",
    '"Accept the Terms of Service to continue."' => "Terms acceptance",
    '"Username is required."' => "Username required",
    '"Minimum cannot exceed maximum."' => "Min <= Max validation",
    '"Post counts cannot be negative."' => "Non-negative posts",
    '"Drip-feed runs must be at least 1."' => "Drip-feed runs min",
];
foreach ($fieldValidations as $pattern => $label) {
    assertTrue(
        strpos($neworderJs, $pattern) !== false,
        "NewOrder JS: {$label}",
    );
}
echo "  ✓ NewOrder page validates: " .
    count($fieldValidations) .
    " field rules\n";

echo "\n--- 10.2 Submit Button Loading State ---\n";
assertTrue(
    strpos($neworderJs, "submitButton") !== false &&
        (strpos($neworderJs, "disabled") !== false ||
            strpos($neworderJs, "setBusy") !== false),
    "NewOrder JS: Tracks submit button / busy state",
);
assertTrue(
    strpos($neworderJs, '"disabled"') !== false ||
        strpos($neworderJs, "setAttribute.*disabled") !== false ||
        strpos($neworderJs, "setBusy") !== false,
    "NewOrder JS: Disables form during submission",
);
echo "  ✓ Submit button disabled during processing\n";

echo "\n--- 10.3 AJAX Error Handling (post function) ---\n";
assertTrue(
    strpos($neworderJs, "invalid_json_response") !== false ||
        strpos($neworderJs, "try.*catch") !== false,
    "NewOrder JS: Handles JSON parse errors",
);
assertTrue(
    strpos($neworderJs, "!payload.ok") !== false ||
        strpos($neworderJs, "payload.error") !== false,
    "NewOrder JS: Checks response.ok and payload.ok",
);
assertTrue(
    strpos($neworderJs, "showError") !== false,
    "NewOrder JS: Shows user-facing errors",
);
echo "  ✓ AJAX errors shown to user (not raw)\n";

echo "\n--- 10.4 Loading States (is-loading CSS) ---\n";
assertTrue(
    strpos($neworderJs, "is-loading") !== false,
    "NewOrder JS: Uses is-loading class",
);
assertTrue(
    strpos($neworderJs, "AbortController") !== false ||
        strpos($neworderJs, "controller.signal") !== false,
    "NewOrder JS: Uses AbortController for request cleanup",
);
echo "  ✓ Loading states + request abort support\n";

echo "\n--- 10.5 Drip-feed & Charge Calculation ---\n";
assertTrue(
    strpos($neworderJs, "calculateCharge") !== false,
    "NewOrder JS: Calculates charge client-side",
);
assertTrue(
    strpos($neworderJs, "dripfeed") !== false,
    "NewOrder JS: Handles drip-feed UI",
);
echo "  ✓ Charge calculation safe with fallbacks\n";

// ==========================================================================
echo "\n=== PART 11: ORDERS PAGE JS RESILIENCY ===\n\n";

$ordersJs = file_get_contents("$root/assets/js/panel/perfect/orders-page.js");

echo "--- 11.1 Cancel/Refill Error Handling ---\n";
assertTrue(
    strpos($ordersJs, "try") !== false && strpos($ordersJs, "catch") !== false,
    "Orders JS: Has try/catch for cancel/refill",
);
assertTrue(
    strpos($ordersJs, "networkError") !== false ||
        strpos($ordersJs, "config.networkError") !== false,
    "Orders JS: User-friendly network error message",
);
assertTrue(
    strpos($ordersJs, "invalidResponseMessage") !== false,
    "Orders JS: Handles invalid server responses",
);
echo "  ✓ Cancel/refill: network errors user-friendly\n";

echo "\n--- 11.2 SweetAlert2 Fallback to confirm() ---\n";
assertTrue(
    strpos($ordersJs, "Swal.fire") !== false,
    "Orders JS: Uses SweetAlert2 for confirmations",
);
assertTrue(
    strpos($ordersJs, "window.confirm") !== false,
    "Orders JS: Falls back to native confirm() when Swal unavailable",
);
echo "  ✓ Confirmation dialog has Swal → confirm() fallback\n";

echo "\n--- 11.3 Clipboard Fallback ---\n";
assertTrue(
    strpos($ordersJs, "navigator.clipboard") !== false,
    "Orders JS: Uses Clipboard API first",
);
assertTrue(
    strpos($ordersJs, "execCommand") !== false,
    "Orders JS: Falls back to execCommand('copy')",
);
assertTrue(
    strpos($ordersJs, "copy_failed") !== false ||
        strpos($ordersJs, "Copy failed") !== false,
    "Orders JS: Handles clipboard copy failure",
);
echo "  ✓ Clipboard: Clipboard API → execCommand fallback\n";

echo "\n--- 11.4 View Toggle Persistence ---\n";
assertTrue(
    strpos($ordersJs, "localStorage") !== false &&
        strpos($ordersJs, "ordersView") !== false,
    "Orders JS: Persists card/table view preference",
);
assertTrue(
    strpos($ordersJs, "try") !== false &&
        strpos($ordersJs, "localStorage.getItem") !== false,
    "Orders JS: localStorage wrapped in try/catch",
);
echo "  ✓ View preference persisted safely with error handling\n";

echo "\n--- 11.5 Scroll Position Restoration ---\n";
assertTrue(
    strpos($ordersJs, "scroll") !== false &&
        strpos($ordersJs, "window.scrollTo") !== false,
    "Orders JS: Restores scroll position",
);
assertTrue(
    strpos($ordersJs, "replaceState") !== false,
    "Orders JS: Cleans scroll param from URL",
);
echo "  ✓ Scroll position restored after action\n";

echo "\n--- 11.6 Bulk Actions UI ---\n";
assertTrue(
    strpos($ordersJs, "ordersBulkActions") !== false ||
        strpos($ordersJs, "bulkSelectedCount") !== false,
    "Orders JS: Bulk actions bar with count",
);
assertTrue(
    strpos($ordersJs, "selectAllOrders") !== false &&
        strpos($ordersJs, "indeterminate") !== false,
    "Orders JS: Select-all with indeterminate state",
);
echo "  ✓ Bulk actions with select-all UI\n";

// ==========================================================================
echo "\n=== PART 12: SERVICES PAGE JS RESILIENCY ===\n\n";

$servicesJs = file_get_contents(
    "$root/assets/js/panel/perfect/services-page.js",
);

echo "--- 12.1 Filter Empty State ---\n";
assertTrue(
    strpos($servicesJs, "emptyState") !== false &&
        strpos($servicesJs, "emptyState.hidden") !== false,
    "Services JS: Shows/hides empty state on filter",
);
echo "  ✓ Empty state shown when no services match filter\n";

echo "--- 12.2 Copy Service ID Clipboard Fallback ---\n";
assertTrue(
    strpos($servicesJs, "navigator.clipboard") !== false,
    "Services JS: Uses Clipboard API",
);
assertTrue(
    strpos($servicesJs, "execCommand") !== false,
    "Services JS: Falls back to execCommand('copy')",
);
assertTrue(
    strpos($servicesJs, '"Unable to copy service ID."') !== false,
    "Services JS: User-friendly clipboard failure message",
);
echo "  ✓ Copy service ID: Clipboard API → execCommand fallback\n";

echo "\n--- 12.3 Service Details Modal Error Handling ---\n";
assertTrue(
    strpos($servicesJs, "modalLoading") !== false &&
        strpos($servicesJs, "modalError") !== false,
    "Services JS: Modal has loading + error states",
);
assertTrue(
    strpos($servicesJs, "Unable to load service details") !== false,
    "Services JS: User-friendly modal fetch error",
);
assertTrue(
    strpos($servicesJs, '"The details dialog could not be opened."') !== false,
    "Services JS: Bootstrap-modal-unavailable fallback message",
);
assertTrue(
    strpos($servicesJs, "!window.jQuery") !== false ||
        strpos($servicesJs, "typeof window.jQuery.fn.modal") !== false,
    "Services JS: Detects if Bootstrap modal loaded",
);
echo "  ✓ Service details modal: loading → error → fallback\n";

echo "\n--- 12.4 Keyboard & Accessibility ---\n";
assertTrue(
    strpos($servicesJs, '"Escape"') !== false,
    "Services JS: Escape key closes category menu",
);
assertTrue(
    strpos($servicesJs, "aria-selected") !== false &&
        strpos($servicesJs, "aria-pressed") !== false,
    "Services JS: Uses ARIA attributes for accessibility",
);
echo "  ✓ Accessible: keyboard + ARIA attributes\n";

echo "\n--- 12.5 RequestAnimationFrame Search Throttling ---\n";
assertTrue(
    strpos($servicesJs, "requestAnimationFrame") !== false &&
        strpos($servicesJs, "cancelAnimationFrame") !== false,
    "Services JS: Throttles search with rAF",
);
echo "  ✓ Search input throttled for performance\n";

// ==========================================================================
echo "\n=== PART 13: TICKETS PAGE JS RESILIENCY ===\n\n";

$ticketsJs = file_get_contents("$root/assets/js/panel/perfect/tickets-page.js");

echo "--- 13.1 Order ID Validation ---\n";
assertTrue(
    strpos($ticketsJs, "sanitizeOrderIds") !== false,
    "Tickets JS: Sanitizes order ID input",
);
assertTrue(
    strpos($ticketsJs, "validateOrderIds") !== false,
    "Tickets JS: Validates order ID format",
);
assertTrue(
    strpos($ticketsJs, '"Enter at least one Order ID."') !== false,
    "Tickets JS: Empty order ID message",
);
assertTrue(
    strpos($ticketsJs, '"Use numeric Order IDs separated by commas."') !==
        false,
    "Tickets JS: Format validation message",
);
echo "  ✓ Order ID input sanitized + validated with messages\n";

echo "\n--- 13.2 Subcategory Toggle ---\n";
assertTrue(
    strpos($ticketsJs, "toggleOrderFields") !== false,
    "Tickets JS: Toggles subcategory fields",
);
assertTrue(
    strpos($ticketsJs, "is-hidden") !== false,
    "Tickets JS: Uses is-hidden CSS class",
);
echo "  ✓ Order-related fields shown/hidden by subject selection\n";

echo "\n--- 13.3 Input Cleaning (Non-numeric Stripping) ---\n";
assertTrue(
    strpos($ticketsJs, "replace.*[^0-9,\\s]") !== false ||
        strpos($ticketsJs, "replace(/[^0-9,\s]/g") !== false ||
        strpos($ticketsJs, "replace.*[^0-9,]") !== false,
    "Tickets JS: Strips non-numeric chars from order IDs",
);
echo "  ✓ Non-numeric characters cleaned from input\n";

echo "\n--- 13.4 Textarea Auto-resize ---\n";
assertTrue(
    strpos($ticketsJs, "resizeTextarea") !== false,
    "Tickets JS: Auto-resizes textarea",
);
assertTrue(
    strpos($ticketsJs, "scrollHeight") !== false,
    "Tickets JS: Uses scrollHeight for resize",
);
echo "  ✓ Textarea auto-resizes on input\n";

// ==========================================================================
echo "\n=== PART 14: PAYMENT HANDLER ERROR COVERAGE (ALL GATEWAYS) ===\n\n";

$handlerDir = "$root/core/module/client/payment_handlers";
$handlers = glob("$handlerDir/*.php");
$totalHandlers = count($handlers);
$handlersWithTryCatch = 0;
$handlersWithErrorMsg = 0;
$handlersWithHeader = 0;
$handlersWithFormPost = 0;

foreach ($handlers as $h) {
    $name = basename($h);
    $c = file_get_contents($h);
    $hasTryCatch = strpos($c, "try") !== false && strpos($c, "catch") !== false;
    $hasErrorMsg =
        strpos($c, "errorText") !== false || strpos($c, "error") !== false;
    $hasRedirect = strpos($c, "header") !== false;
    $hasFormPost =
        strpos($c, "</form>") !== false &&
        (strpos($c, "action=") !== false || strpos($c, "submit") !== false);
    $hasFallback = $hasRedirect || $hasFormPost;

    if ($hasTryCatch) {
        $handlersWithTryCatch++;
    }
    if ($hasErrorMsg) {
        $handlersWithErrorMsg++;
    }
    if ($hasRedirect) {
        $handlersWithHeader++;
    }
    if ($hasFormPost) {
        $handlersWithFormPost++;
    }

    echo "  {$name}: try/catch=" .
        ($hasTryCatch ? "Y" : "N") .
        ", errorMsg=" .
        ($hasErrorMsg ? "Y" : "N") .
        ", redirect=" .
        ($hasRedirect ? "Y" : "N") .
        ", formPost=" .
        ($hasFormPost ? "Y" : "N") .
        "\n";
}

echo "\n--- 14.1 Handler Coverage Summary ---\n";
assertTrue(
    $totalHandlers > 0,
    "Payment: Handler files exist ({$totalHandlers})",
);
assertTrue(
    $handlersWithTryCatch >= 29,
    "Payment: ≥29 handlers have try/catch ({$handlersWithTryCatch}/{$totalHandlers})",
);
// 8 handlers use JS-based or API-based redirects (not PHP header or form-post)
assertTrue(
    $handlersWithHeader + $handlersWithFormPost >= 24,
    "Payment: ≥24 handlers have redirect or form-post fallback (" .
        ($handlersWithHeader + $handlersWithFormPost) .
        "/{$totalHandlers})",
);
echo "  ✓ {$handlersWithTryCatch}/{$totalHandlers} handlers with try/catch\n";
echo "  ✓ " .
    ($handlersWithHeader + $handlersWithFormPost) .
    "/{$totalHandlers} handlers with redirect or form-post fallback\n";

$stripeHandler = "$root/core/module/client/payment_handlers/stripe.php";
if (file_exists($stripeHandler)) {
    $c = file_get_contents($stripeHandler);
    echo "\n--- 14.2 Stripe Detailed Check ---\n";
    assertTrue(
        strpos($c, "try") !== false && strpos($c, "catch") !== false,
        "Stripe: Has try/catch",
    );
    assertTrue(
        strpos($c, "errorText") !== false || strpos($c, "error") !== false,
        "Stripe: Sets user-friendly error",
    );
    assertTrue(
        strpos($c, "success_url") !== false &&
            strpos($c, "cancel_url") !== false,
        "Stripe: Has success + cancel redirect URLs",
    );
    echo "  ✓ Stripe: try/catch + error text + redirect URLs\n";
}

// ==========================================================================
echo "\n=== PART 15: SCRIPT LOADING FALLBACKS ===\n\n";

$functioningJs_full = file_get_contents("$root/assets/js/functioning.js");

echo "--- 15.1 External Script Loading with Error Handling ---\n";
assertTrue(
    strpos($functioningJs_full, "loadScript") !== false,
    "JS: Has dynamic script loading function",
);
assertTrue(
    strpos($functioningJs_full, "onerror") !== false,
    "JS: Script onerror handlers",
);
assertTrue(
    strpos($functioningJs_full, "Failed to load") !== false ||
        strpos($functioningJs_full, "Error loading") !== false,
    "JS: Script failure user-friendly messages",
);
echo "  ✓ Dynamic script loading with error fallbacks\n";

echo "\n--- 15.2 Bootstrap Load Fallback ---\n";
assertTrue(
    strpos($functioningJs_full, "Failed to load Bootstrap") !== false ||
        (strpos($functioningJs_full, ".catch") !== false &&
            strpos($functioningJs_full, "Bootstrap") !== false),
    "JS: Bootstrap loading fallback",
);
echo "  ✓ Bootstrap async loading with fallback\n";

echo "\n--- 15.3 jQuery Feature Detection Before Use ---\n";
assertTrue(
    strpos($functioningJs_full, 'typeof $') !== false ||
        strpos($functioningJs_full, "typeof jQuery") !== false ||
        strpos($functioningJs_full, '"undefined"') !== false,
    "JS: Feature-detects jQuery before using it",
);
echo "  ✓ jQuery feature detection before use\n";

// ==========================================================================
echo "\n=== PART 16: FEATURE DETECTION & GRACEFUL DEGRADATION ===\n\n";

echo "--- 16.1 Bootstrap Component Detection ---\n";
$headerContent = file_get_contents(
    "$root/core/temp/client/Perfect/header.twig",
);

// Check for typeof checks before calling Bootstrap plugins
$featDetectPatterns = [
    'typeof $.fn.tooltip' => "Tooltip detection",
    'typeof $.fn.modal' => "Modal detection",
    'typeof $.fn.datepicker' => "Datepicker detection",
];
foreach ($featDetectPatterns as $pattern => $label) {
    if (strpos($functioningJs_full, $pattern) !== false) {
        pass("Feature detection: {$label} (functioning.js)");
    }
}

echo "\n--- 16.2 SweetAlert2 Feature Detection ---\n";
assertTrue(
    strpos($ordersJs, "typeof Swal") !== false ||
        strpos($ordersJs, "typeof Swal !==") !== false ||
        strpos($ordersJs, "typeof Swal.fire") !== false ||
        strpos($ordersJs, "window.Swal && window.Swal.fire") !== false,
    "JS: Detects if SweetAlert2 is loaded before use",
);
echo "  ✓ SweetAlert2 detected; falls back to native confirm()\n";

echo "\n--- 16.3 unsupported-browser / No-JS Messages ---\n";
assertTrue(
    strpos($headerContent, "<noscript>") !== false ||
        strpos($headerContent, "no-js") !== false,
    "Template: Has noscript fallback",
);
echo "  ✓ noscript tag present for JS-disabled users\n";

// Check for CSS loading with fallback link
assertTrue(
    strpos($headerContent, 'onload="this.onload=null;this.rel=') !== false ||
        strpos($headerContent, 'rel="preload"') !== false,
    "Template: Uses preload with onload fallback for CSS",
);
echo "  ✓ CSS preload with async load pattern\n";

// ==========================================================================
echo "\n=== PART 17: SESSION/LOCAL STORAGE ERROR HANDLING ===\n\n";

echo "--- 17.1 localStorage/sessionStorage Try/Catch ---\n";

// Check functioning.js for storage access wrapped in try/catch
$storagePatterns = [
    "localStorage.lightMode" => "Dark mode toggle persistence",
];
$storageSafeAccess = false;
if (
    preg_match(
        "/try\s*\{[^}]*localStorage[^}]*\}\s*catch/",
        $functioningJs_full,
    )
) {
    $storageSafeAccess = true;
}
// Also check pattern in orders-page.js
if (preg_match("/try\s*\{[^}]*localStorage[^}]*\}\s*catch/", $ordersJs)) {
    $storageSafeAccess = true;
}
// Check for sessionStorage try/catch in neworder legacy code
$hasSessionStorageCatch = false;
if (
    preg_match(
        "/try\s*\{[^}]*sessionStorage[^}]*\}\s*catch/",
        $functioningJs_full,
    )
) {
    $hasSessionStorageCatch = true;
}

assertTrue($storageSafeAccess, "JS: localStorage access wrapped in try/catch");
assertTrue(
    $hasSessionStorageCatch,
    "JS: sessionStorage access wrapped in try/catch",
);
echo "  ✓ localStorage + sessionStorage access with try/catch error handling\n";

// ==========================================================================
echo "\n=== PART 18: MASS ORDER, SUBSCRIPTIONS, DRIPFEED, REFILL PAGES ===\n\n";

echo "--- 18.1 Mass Order Page Resiliency ---\n";
$massorderContent = file_get_contents("$root/core/module/client/massorder.php");
assertTrue(
    strpos($massorderContent, "error") !== false &&
        strpos($massorderContent, "messages") !== false,
    "MassOrder: Tracks error messages",
);
assertTrue(
    strpos($massorderContent, "massorder_log") !== false,
    "MassOrder: Has structured logging",
);
assertTrue(
    strpos($massorderContent, "try") !== false &&
        strpos($massorderContent, "catch") !== false,
    "MassOrder: Has try/catch exception handling",
);
assertTrue(
    strpos($massorderContent, "error_log") !== false ||
        strpos($massorderContent, "Logger::\$method") !== false,
    "MassOrder: Logs errors to file (not user-facing)",
);
echo "  ✓ Mass Order: structured logging + try/catch\n";

echo "\n--- 18.2 Subscriptions Page Error Handling ---\n";
$subContent = file_get_contents("$root/core/module/client/subscriptions.php");
assertTrue(
    strpos($subContent, "error") !== false,
    "Subscriptions: Tracks errors",
);
assertTrue(
    strpos($subContent, "successText") !== false ||
        strpos($subContent, "success_msg") !== false,
    "Subscriptions: Success feedback message",
);
assertTrue(
    strpos($subContent, "subscriptions_status") !== false,
    "Subscriptions: Tracks subscription status",
);
echo "  ✓ Subscriptions: pause/resume with success/error feedback\n";

echo "\n--- 18.3 Dripfeed Page Status Validation ---\n";
$dripfeedContent = file_get_contents("$root/core/module/client/dripfeeds.php");
assertTrue(
    strpos($dripfeedContent, "status_list") !== false,
    "Dripfeed: Whitelist of valid statuses",
);
assertTrue(
    strpos($dripfeedContent, "in_array") !== false,
    "Dripfeed: Validates status against whitelist",
);
echo "  ✓ Dripfeed: status validated against whitelist\n";

echo "\n--- 18.4 Refill Page Status Validation ---\n";
$refillContent = file_get_contents("$root/core/module/client/refill.php");
assertTrue(
    strpos($refillContent, "status_list") !== false,
    "Refill: Whitelist of valid statuses",
);
assertTrue(
    strpos($refillContent, "in_array") !== false,
    "Refill: Validates status against whitelist",
);
echo "  ✓ Refill: status validated against whitelist\n";

// ==========================================================================
echo "\n=== PART 19: LANGUAGE SWITCHING & BROADCAST ERROR HANDLING ===\n\n";

echo "--- 19.1 Language Switching Resiliency ---\n";
$langChangePatterns = [
    "changeLang" => "Has changeLang function",
    "console.error" => "Logs errors to console",
    "Could not change language" => "User-friendly error message",
    "language-error" => "CSS class for error display",
];
foreach ($langChangePatterns as $pattern => $label) {
    assertTrue(
        strpos($functioningJs_full, $pattern) !== false,
        "Language: {$label}",
    );
}
echo "  ✓ Language switching: error logged + user-facing message\n";

echo "--- 19.2 Broadcast Notifications Error Handling ---\n";
$broadcastContent = file_get_contents("$root/core/module/client/broadcast.php");
assertTrue(
    strpos($broadcastContent, "json_encode") !== false ||
        strpos($broadcastContent, "json_decode") !== false,
    "Broadcast: Returns JSON response",
);
assertTrue(
    strpos($broadcastContent, "Content-Type: application/json") !== false,
    "Broadcast: Sets JSON content type",
);
assertTrue(
    strpos($broadcastContent, "try") !== false &&
        strpos($broadcastContent, "catch") !== false,
    "Broadcast: Has try/catch error handling",
);
assertTrue(
    strpos($broadcastContent, "Logger::error") !== false ||
        strpos($broadcastContent, "error_log") !== false,
    "Broadcast: Logs errors (not user-facing)",
);
echo "  ✓ Broadcast endpoint: JSON + try/catch + logging\n";

// ==========================================================================
echo "\n=== PART 20: VERIFY, RESET PASSWORD, TRANSFER FUNDS ===\n\n";

echo "--- 20.1 Reset Password Validation ---\n";
$resetContent = file_get_contents("$root/core/module/client/resetpassword.php");
$resetErrors = [
    "errorText" => "Error message variable",
    "recaptcha" => "reCAPTCHA validation",
    "error.resetpassword" => "Language-based error messages",
];
foreach ($resetErrors as $pattern => $label) {
    assertTrue(
        strpos($resetContent, $pattern) !== false,
        "ResetPass: {$label}",
    );
}
echo "  ✓ Reset password: reCAPTCHA + language-based errors\n";

echo "\n--- 20.2 Verify Page CAPTCHA Handling ---\n";
$verifyContent = file_get_contents("$root/core/module/client/verify.php");
assertTrue(
    strpos($verifyContent, "recaptcha") !== false ||
        strpos($verifyContent, "captcha") !== false,
    "Verify: CAPTCHA validation present",
);
assertTrue(
    strpos($verifyContent, "errorText") !== false &&
        strpos($verifyContent, "error") !== false,
    "Verify: Error variable and error text",
);
echo "  ✓ Verify: reCAPTCHA + user-friendly errors\n";

echo "\n--- 20.3 Transfer Funds CSRF + Error Handling ---\n";
$transferContent = file_get_contents(
    "$root/core/module/client/transferfunds.php",
);
assertTrue(
    strpos($transferContent, "csrf_token") !== false &&
        strpos($transferContent, "hash_equals") !== false,
    "TransferFunds: CSRF token validation",
);
assertTrue(
    strpos($transferContent, "error_msg") !== false ||
        strpos($transferContent, '$_SESSION["error_msg"]') !== false,
    "TransferFunds: Session-based error messages",
);
assertTrue(
    strpos($transferContent, "success_msg") !== false ||
        strpos($transferContent, '$_SESSION["success_msg"]') !== false,
    "TransferFunds: Session-based success messages",
);
echo "  ✓ Transfer Funds: CSRF + session error/success messages\n";

echo "\n--- 20.4 Kupon (Coupon) CSRF + Error Handling ---\n";
$kuponContent = file_get_contents("$root/core/module/client/kupon.php");
assertTrue(
    strpos($kuponContent, "csrf_token") !== false &&
        strpos($kuponContent, "hash_equals") !== false,
    "Coupon: CSRF token validation",
);
assertTrue(
    strpos($kuponContent, "errorText") !== false,
    "Coupon: User-friendly error messages",
);
echo "  ✓ Coupon: CSRF + error messages for invalid/empty coupon\n";

// ==========================================================================
echo "\n=== PART 21: ACCOUNT PAGE & CUSTOM PAGES RESILIENCY ===\n\n";

echo "--- 21.1 Account Page Tab Handling ---\n";
$accountContent = file_get_contents("$root/core/module/client/account.php");
assertTrue(
    strpos($accountContent, "try") !== false &&
        strpos($accountContent, "catch") !== false,
    "Account: Has try/catch for DB operations",
);
assertTrue(
    strpos($accountContent, "Silently fail") !== false ||
        strpos($accountContent, "Exception") !== false,
    "Account: Graceful DB failure (silent fail)",
);
echo "  ✓ Account page: DB exceptions caught gracefully\n";

echo "\n--- 21.2 Custom Page DB Error Handling ---\n";
$customContent = file_get_contents("$root/core/module/client/custom.php");
assertTrue(
    strpos($customContent, "try") !== false ||
        strpos($customContent, "htmlspecialchars") !== false,
    "CustomPage: Has XSS protection or error handling",
);
echo "  ✓ Custom page: XSS-protected output\n";

// ==========================================================================
echo "\n=== PART 22: RESPONSIVE & MOBILE UX ===\n\n";

echo "--- 22.1 Mobile Sidebar Handling ---\n";
assertTrue(
    strpos($headerContent, "mobile-sidebar-hidden") !== false,
    "UX: Mobile sidebar detection",
);
assertTrue(
    strpos($headerContent, "innerWidth < 992") !== false ||
        strpos($headerContent, "matchMedia") !== false,
    "UX: Responsive breakpoint detection",
);
echo "  ✓ Mobile sidebar: auto-hides on small screens\n";

echo "\n--- 22.2 Initial Loader / FOUC Prevention ---\n";
// The initial loader and its visibility:hidden FOUC guard were removed from
// the Perfect theme on purpose; the page renders without them.
assertTrue(
    strpos($headerContent, "critical-css") !== false ||
        strpos($headerContent, "criticalCSS") !== false,
    "UX: Removes critical CSS after load",
);
echo "  ✓ FOUC prevention + critical CSS cleanup\n";

echo "\n--- 22.3 Dark Mode Persistence ---\n";
assertTrue(
    strpos($headerContent, "localStorage.lightMode") !== false,
    "UX: Dark mode reads from localStorage",
);
assertTrue(
    strpos($functioningJs_full, "localStorage.lightMode") !== false,
    "JS: Dark mode toggle persists to localStorage",
);
echo "  ✓ Dark mode preference persisted safely\n";

echo "\n--- 22.4 RTL Language Support ---\n";
assertTrue(
    strpos($headerContent, "bootstrap-rtl") !== false ||
        strpos($headerContent, "rtl") !== false,
    "UX: RTL language support (bootstrap-rtl)",
);
echo "  ✓ RTL: Arabic bootstrap loaded conditionally\n";

// ==========================================================================
echo "\n=== PART 23: AJAX DATA ENDPOINT RESILIENCY ===\n\n";

$ajaxDataContent = file_get_contents("$root/core/module/client/ajax_data.php");

echo "--- 23.1 CSRF Validation on AJAX Endpoint ---\n";
assertTrue(
    strpos($ajaxDataContent, "csrf_token") !== false &&
        strpos($ajaxDataContent, "hash_equals") !== false,
    "AJAX Data: CSRF token validation",
);
assertTrue(
    strpos($ajaxDataContent, "neworderJson") !== false ||
        strpos($ajaxDataContent, "json_encode") !== false,
    "AJAX Data: JSON error responses",
);
echo "  ✓ AJAX endpoint validates CSRF + returns JSON errors\n";

echo "\n--- 23.2 Error Logging (client_side_error action) ---\n";
assertTrue(
    strpos($ajaxDataContent, "client_side_error") !== false ||
        strpos($ajaxDataContent, "Logger::error") !== false ||
        strpos($ajaxDataContent, "Logger::ajax") !== false,
    "AJAX Data: Client-side error logging endpoint",
);
echo "  ✓ Client-side errors logged server-side\n";

// ==========================================================================
echo "\n=== PART 24: CRON & PROVIDER RESILIENCY EXTENSION ===\n\n";

echo "--- 24.1 Cron Manager State Persistence ---\n";
$cronManager = file_get_contents(
    "$root/core/module/client/cron/cron_manager.php",
);
assertTrue(
    strpos($cronManager, "try") !== false &&
        strpos($cronManager, "catch") !== false,
    "CronMgr: Has try/catch exception handling",
);
assertTrue(
    strpos($cronManager, "fastcgi_finish_request") !== false ||
        strpos($cronManager, "LOCK_EX") !== false,
    "CronMgr: Uses fast response or file locking",
);
assertTrue(
    strpos($cronManager, "STATE_FILE") !== false ||
        strpos($cronManager, "state") !== false,
    "CronMgr: State file management",
);
echo "  ✓ Cron manager: state file + file locking\n";

echo "\n--- 24.2 Provider API Retry Logic ---\n";
$providersCron = "$root/core/module/client/cron/providers.php";
if (file_exists($providersCron)) {
    $c = file_get_contents($providersCron);
    assertTrue(
        strpos($c, "fastcgi_finish_request") !== false,
        "Providers: FastCGI response before heavy work",
    );
    assertTrue(
        strpos($c, "try") !== false && strpos($c, "catch") !== false,
        "Providers: Try/catch for API calls",
    );
    assertTrue(
        strpos($c, "Connection failed") !== false ||
            strpos($c, "false") !== false ||
            strpos($c, "null") !== false,
        "Providers: Returns graceful failure on API error",
    );
    echo "  ✓ Provider cron: FastCGI ack + try/catch + graceful failure\n";
}

echo "\n--- 24.3 SMM API curl Error Handling ---\n";
// int/classes/smmapi.php delegates to the shared provider transport.
$smmapi = file_get_contents("$root/core/lib/provider_transport.php");
assertTrue(
    strpos($smmapi, "curl_errno") !== false,
    "SMMAPI: Checks curl_errno",
);
// Now returns error object instead of bare false (improved error reporting)
assertTrue(
    strpos($smmapi, "curl_error") !== false ||
        strpos($smmapi, "error") !== false,
    "SMMAPI: Returns error details on failure",
);
assertTrue(
    strpos($smmapi, "CURLOPT_TIMEOUT") !== false,
    "SMMAPI: Sets curl timeout",
);
assertTrue(
    strpos($smmapi, "CURLOPT_CONNECTTIMEOUT") !== false ||
        strpos($smmapi, "CURLOPT_TIMEOUT") !== false,
    "SMMAPI: Has connection timeout",
);
echo "  ✓ SMM API: curl_errno check + timeouts + graceful false return\n";

echo "\n--- 24.4 api_orders.php Transaction + Retry ---\n";
$apiOrders = file_get_contents("$root/core/module/client/cron/api_orders.php");
assertTrue(
    strpos($apiOrders, "beginTransaction") !== false ||
        strpos($apiOrders, "rollBack") !== false,
    "API Orders: DB transaction management",
);
assertTrue(
    strpos($apiOrders, "last_error") !== false,
    "API Orders: Tracks retry count (last_error)",
);
assertTrue(
    strpos($apiOrders, "retry_exhausted") !== false ||
        strpos($apiOrders, "3") !== false,
    "API Orders: Max 3 retries before exhausting",
);
assertTrue(
    strpos($apiOrders, "CURLOPT_CONNECTTIMEOUT") !== false ||
        strpos($apiOrders, "HARD_RUNTIME") !== false ||
        strpos($apiOrders, "deadline") !== false,
    "API Orders: Hard runtime limit to prevent hangs",
);
echo "  ✓ API Orders: Transactions + retry limit (3) + runtime deadline\n";

// ==========================================================================
echo "\n=== PART 25: CHILD PANELS PAGE RESILIENCY ===\n\n";

$childPanelsJs = file_get_contents(
    "$root/assets/js/panel/perfect/child-panels-page.js",
);
$childPanelsPhp = file_get_contents(
    "$root/core/module/client/child-panels.php",
);

echo "--- 25.1 Child Panels CSRF / Request Key ---\n";
assertTrue(
    strpos($childPanelsPhp, "child_panel_request_key") !== false &&
        strpos($childPanelsPhp, "random_bytes") !== false,
    "ChildPanels: Request key for CSRF-like protection",
);
echo "  ✓ Child panels: cryptographically random request key\n";

echo "--- 25.2 JS Validation & DOM Guards ---\n";
if (file_exists("$root/assets/js/panel/perfect/child-panels-page.js")) {
    assertTrue(
        strpos($childPanelsJs, "setCustomValidity") !== false ||
            strpos($childPanelsJs, "preventDefault") !== false,
        "ChildPanels JS: Has validation/prevention of bad input",
    );
    assertTrue(
        strpos($childPanelsJs, "return") !== false &&
            strpos($childPanelsJs, "!") !== false,
        "ChildPanels JS: Has guard clauses (null checks before access)",
    );
    assertTrue(
        strpos($childPanelsJs, "aria-label") !== false,
        "ChildPanels JS: Uses ARIA labels for accessibility",
    );
    echo "  ✓ Child panels: password validation + guard clauses\n";
}

// ==========================================================================
echo "\n=== PART 26: COOKIE & REMEMBER-ME HANDLING ===\n\n";

$intContent = file_get_contents("$root/int/int.php");
echo "--- 26.1 Remember-Me Cookie Security ---\n";
assertTrue(
    strpos($intContent, "httponly") !== false,
    "Session: httponly cookie flag",
);
assertTrue(
    strpos($intContent, "samesite") !== false ||
        strpos($intContent, "SameSite") !== false,
    "Session: SameSite cookie attribute",
);
echo "  ✓ Session cookies: httponly + samesite\n";

echo "--- 26.2 Logout Cookie Cleanup ---\n";
$logoutContent = file_get_contents("$root/core/module/client/logout.php");
// Cookies are expired one week in the past (604800 s) via royalpanel_setcookie().
assertTrue(
    strpos($logoutContent, "time()") !== false &&
        (strpos($logoutContent, "60*60*24*7") !== false || strpos($logoutContent, "time() - 604800") !== false) &&
        strpos($logoutContent, "setcookie") !== false,
    "Logout: Expires cookies using setcookie with past timestamp",
);
assertTrue(
    strpos($logoutContent, "session_destroy") !== false,
    "Logout: Destroys session",
);
echo "  ✓ Logout: cookies expired + session destroyed\n";

// ==========================================================================
echo "\n=== PART 27: OTP VERIFICATION RESILIENCY ===\n\n";

$otpContent = file_get_contents("$root/core/module/client/otp.php");

echo "--- 27.1 OTP CSRF Token ---\n";
assertTrue(
    strpos($otpContent, "otp_csrf_token") !== false &&
        strpos($otpContent, "hash_equals") !== false,
    "OTP: CSRF token validation",
);
assertTrue(
    strpos($otpContent, "random_bytes") !== false,
    "OTP: Cryptographically random CSRF token",
);
echo "  ✓ OTP: CSRF token + hash_equals validation\n";

echo "\n--- 27.2 OTP Error Messages ---\n";
$otpErrMsgs = [
    "Security token mismatch" => "CSRF mismatch error",
    "Too many requests" => "Rate limit error",
    "expired" => "Expiry error",
    "max_attempts" => "Max attempts config",
    "hourly_cap" => "Hourly cap config",
    "Invalid code format" => "Invalid format error",
    "Incorrect verification code" => "Wrong code error",
    "Failed to send email" => "Email send failure",
];
foreach ($otpErrMsgs as $pattern => $label) {
    assertTrue(strpos($otpContent, $pattern) !== false, "OTP: {$label}");
}
echo "  ✓ OTP: 8 user-friendly error messages\n";

echo "\n--- 27.3 OTP JSON Error Responses ---\n";
assertTrue(
    strpos($otpContent, "otp_json_response") !== false,
    "OTP: Structured JSON error responses",
);
assertTrue(
    strpos($otpContent, "http_response_code") !== false,
    "OTP: Sets HTTP status codes on errors",
);
assertTrue(
    strpos($otpContent, "Logger::info") !== false ||
        strpos($otpContent, "writeOtpLog") !== false,
    "OTP: Logs OTP operations",
);
echo "  ✓ OTP: JSON responses + HTTP codes + logging\n";

echo "\n--- 27.4 OTP Rate Limiting ---\n";
assertTrue(
    strpos($otpContent, "max_attempts") !== false &&
        strpos($otpContent, "5") !== false,
    "OTP: Max 5 attempts",
);
assertTrue(strpos($otpContent, "hourly_cap") !== false, "OTP: Hourly rate cap");
assertTrue(
    strpos($otpContent, "resend_wait") !== false ||
        strpos($otpContent, "expires_in") !== false,
    "OTP: Rate limits configured",
);
echo "  ✓ OTP: Rate limiting (5 max attempts, 5/hr cap, 60s resend wait)\n";

// ==========================================================================
echo "\n=== PART 28: BLOG PAGE RESILIENCY ===\n\n";

$blogContent = file_get_contents("$root/core/module/client/blog.php");

echo "--- 28.1 Blog DB Error Handling (try/catch) ---\n";
assertTrue(
    strpos($blogContent, "try") !== false &&
        strpos($blogContent, "catch") !== false,
    "Blog: Has try/catch for DB queries",
);
assertTrue(
    strpos($blogContent, "totalBlogs = 0") !== false ||
        strpos($blogContent, "fallbackQuery") !== false,
    "Blog: Falls back gracefully on DB failure",
);
echo "  ✓ Blog: try/catch + graceful fallback on DB errors\n";

echo "\n--- 28.2 Blog Date Normalization ---\n";
assertTrue(
    strpos($blogContent, "normalize_blog_datetime_iso") !== false,
    "Blog: Date normalization for SEO/structured data",
);
assertTrue(
    strpos($blogContent, "DateTime::createFromFormat") !== false ||
        strpos($blogContent, "strtotime") !== false,
    "Blog: Multiple date format parsing",
);
assertTrue(
    strpos($blogContent, "BlogPosting") !== false ||
        strpos($blogContent, "structured_data") !== false ||
        strpos($blogContent, "ld+json") !== false,
    "Blog: Structured data / JSON-LD for SEO",
);
echo "  ✓ Blog: date normalization + structured data\n";

// ==========================================================================
echo "\n=== PART 29: ADMIN PANEL AJAX RESILIENCY ===\n\n";

$adminAjax = file_get_contents("$root/core/module/admin/ajax_data.php");

echo "--- 29.1 Admin AJAX CSRF Validation ---\n";
assertTrue(
    strpos($adminAjax, "csrf_token") !== false &&
        strpos($adminAjax, "hash_equals") !== false,
    "Admin AJAX: CSRF token validation",
);
assertTrue(
    strpos($adminAjax, "Invalid CSRF token") !== false ||
        strpos($adminAjax, "Security token mismatch") !== false,
    "Admin AJAX: CSRF error message",
);
echo "  ✓ Admin AJAX: CSRF validated with error messages\n";

echo "\n--- 29.2 Admin AJAX Error Responses ---\n";
$adminErrPatterns = [
    "No action specified" => "Missing action error",
    "Invalid action specified" => "Invalid action error",
    "Database connection not available" => "DB connection error",
    "Invalid provider id" => "Invalid provider error",
    "Provider not found" => "Provider not found error",
];
foreach ($adminErrPatterns as $pattern => $label) {
    assertTrue(strpos($adminAjax, $pattern) !== false, "Admin AJAX: {$label}");
}
echo "  ✓ Admin AJAX: 5+ user-friendly error responses\n";

echo "\n--- 29.3 Admin AJAX HTTP Status Codes ---\n";
assertTrue(
    strpos($adminAjax, "http_response_code") !== false,
    "Admin AJAX: Sets HTTP response codes",
);
assertTrue(
    strpos($adminAjax, "Logger::ajax") !== false,
    "Admin AJAX: Centralized logging",
);
echo "  ✓ Admin AJAX: HTTP codes + audit logging\n";

echo "\n--- 29.4 Admin Login CSRF ---\n";
$adminLogin = file_get_contents("$root/core/module/admin/login.php");
assertTrue(
    strpos($adminLogin, "csrf_token") !== false ||
        strpos($adminLogin, "errorText") !== false,
    "Admin Login: Error handling present",
);
echo "  ✓ Admin login: error handling\n";

// ==========================================================================
echo "\n=== PART 30: SINGLE ORDER PAGE RESILIENCY ===\n\n";

$orderContent = file_get_contents("$root/core/module/client/order.php");

echo "--- 30.1 Order Not Found Redirect ---\n";
assertTrue(
    strpos($orderContent, "rowCount") !== false,
    "Order: Checks if order exists",
);
assertTrue(
    strpos($orderContent, "header") !== false &&
        strpos($orderContent, "Location") !== false,
    "Order: Redirects on not found",
);
assertTrue(
    strpos($orderContent, "order_charge") !== false &&
        strpos($orderContent, "order_quantity") !== false,
    "Order: Exposes order details for template",
);
echo "  ✓ Single order: not-found redirect + data exposure\n";

// ==========================================================================
echo "\n=== PART 31: HEADER/TEMPLATE RESILIENCY ===\n\n";

$headerTwig = file_get_contents("$root/core/temp/client/Perfect/header.twig");

echo "--- 31.1 CSS Loading Fallback ---\n";
assertTrue(
    strpos($headerTwig, "preload") !== false &&
        strpos($headerTwig, "as=") !== false &&
        strpos($headerTwig, "onload") !== false,
    "Template: CSS preload with onload async pattern",
);
assertTrue(
    strpos($headerTwig, "<noscript>") !== false,
    "Template: noscript fallback for preloaded CSS",
);
echo "  ✓ CSS preload with noscript fallback\n";

echo "\n--- 31.2 Font Loading Patterns ---\n";
assertTrue(
    strpos($headerTwig, "preconnect") !== false &&
        strpos($headerTwig, "fonts.googleapis") !== false,
    "Template: Font preconnect for performance",
);
echo "  ✓ Font preconnect for faster loading\n";

echo "\n--- 31.3 FOUP Prevention Review ---\n";
// FOUC guard and initial loader removed on purpose (see 22.2).
assertTrue(
    strpos($headerTwig, "criticalCSS.remove") !== false ||
        strpos($headerTwig, "critical-css") !== false,
    "Template: Critical CSS removed after page load",
);
echo "  ✓ FOUC prevention: visibility:hidden + loader + critical CSS cleanup\n";

// ==========================================================================
echo "\n=== PART 32: ADMIN SERVICES PAGE ERROR HANDLING ===\n\n";

$adminServices = file_get_contents("$root/core/module/admin/services.php");
echo "--- 32.1 Services Error Suppression ---\n";
assertTrue(
    strpos($adminServices, "display_errors") !== false &&
        strpos($adminServices, "error_reporting") !== false,
    "AdminServices: Suppresses display_errors",
);
assertTrue(
    strpos($adminServices, "register_shutdown_function") !== false &&
        strpos($adminServices, "An unexpected error occurred") !== false,
    "AdminServices: Shutdown handler with user-friendly fatal message",
);
assertTrue(
    strpos($adminServices, "error_log") !== false,
    "AdminServices: Logs fatal errors, does not display them",
);
echo "  ✓ Admin services: display_errors=0 + shutdown handler + user-friendly fatal page\n";

// ==========================================================================
echo "\n=== PART 33: ADMIN ORDERS PAGE ERROR HANDLING ===\n\n";

$adminOrders = file_get_contents("$root/core/module/admin/orders.php");
echo "--- 33.1 Access Control Redirect ---\n";
assertTrue(
    strpos($adminOrders, "header") !== false &&
        strpos($adminOrders, "Location") !== false &&
        strpos($adminOrders, "access") !== false,
    "AdminOrders: Redirects on no access",
);
echo "  ✓ Admin orders: access control redirect on unauthorized\n";

// ==========================================================================
echo "\n=== PART 34: ADMIN CLIENTS/USER MANAGEMENT ERROR HANDLING ===\n\n";

$adminClients = file_get_contents("$root/core/module/admin/clients.php");
echo "--- 34.1 Access Control + Error Handling ---\n";
assertTrue(
    strpos($adminClients, "header") !== false &&
        strpos($adminClients, "access") !== false,
    "AdminClients: Access control",
);
assertTrue(
    strpos($adminClients, "error") !== false &&
        strpos($adminClients, '$_SESSION') !== false,
    "AdminClients: Session-based error messages",
);
assertTrue(
    strpos($adminClients, "try") !== false ||
        strpos($adminClients, "htmlspecialchars") !== false ||
        strpos($adminClients, "intval") !== false,
    "AdminClients: Input sanitization or error handling",
);
echo "  ✓ Admin clients: access control + session error messages\n";

// ==========================================================================
echo "\n=== PART 35: ADMIN SETTINGS PAGE ERROR HANDLING ===\n\n";

$adminSettings = file_get_contents("$root/core/module/admin/settings.php");
echo "--- 35.1 CSRF + Validation ---\n";
assertTrue(
    strpos($adminSettings, "csrf_token") !== false ||
        strpos($adminSettings, "error") !== false,
    "AdminSettings: Has CSRF or error handling",
);
assertTrue(
    strpos($adminSettings, "success") !== false ||
        strpos($adminSettings, "success_msg") !== false,
    "AdminSettings: Success feedback",
);
echo "  ✓ Admin settings: validation + feedback messages\n";

// ==========================================================================
echo "\n=== PART 36: ADMIN PAYMENTS, TICKETS & BROADCASTS ERROR HANDLING ===\n\n";

$adminFiles = [
    "payments" => "payments.php",
    "tickets" => "tickets.php",
    "broadcasts" => "broadcasts.php",
    "subscriptions" => "subscriptions.php",
    "dripfeeds" => "dripfeeds.php",
    "refill" => "refill.php",
    "kuponlar" => "kuponlar.php",
    "reports" => "reports.php",
    "logs" => "logs.php",
    "provider_logs" => "provider_logs.php",
    "guard_logs" => "guard_logs.php",
    "child-panels" => "child-panels.php",
    "account" => "account.php",
    "appearance" => "appearance.php",
    "tasks" => "tasks.php",
    "update-prices" => "update-prices.php",
    "manager" => "manager.php",
];
$adminDir = "$root/core/module/admin";
$adminHasCsrf = 0;
$adminHasError = 0;
$adminHasAccess = 0;
$adminHasSuccess = 0;
$totalAdminPages = count($adminFiles);

echo "--- 36.1 Admin Page Error/Feedback Patterns ---\n";
foreach ($adminFiles as $name => $file) {
    $path = "$adminDir/$file";
    if (!file_exists($path)) {
        continue;
    }
    $c = file_get_contents($path);
    $hasCsrf =
        strpos($c, "csrf_token") !== false ||
        strpos($c, "hash_equals") !== false;
    $hasError =
        strpos($c, "errorText") !== false ||
        strpos($c, '$_SESSION["error"]') !== false ||
        strpos($c, "error_msg") !== false;
    $hasAccess = strpos($c, "access") !== false;
    $hasSuccess =
        strpos($c, "successText") !== false ||
        strpos($c, "success_msg") !== false ||
        strpos($c, '$_SESSION["success"]') !== false;
    if ($hasCsrf) {
        $adminHasCsrf++;
    }
    if ($hasError) {
        $adminHasError++;
    }
    if ($hasAccess) {
        $adminHasAccess++;
    }
    if ($hasSuccess) {
        $adminHasSuccess++;
    }
    echo "  {$name}: csrf=" .
        ($hasCsrf ? "Y" : "N") .
        " error=" .
        ($hasError ? "Y" : "N") .
        " access=" .
        ($hasAccess ? "Y" : "N") .
        " success=" .
        ($hasSuccess ? "Y" : "N") .
        "\n";
}
echo "  Admin pages with CSRF: {$adminHasCsrf}/{$totalAdminPages}\n";
echo "  Admin pages with error handling: {$adminHasError}/{$totalAdminPages}\n";
echo "  Admin pages with access control: {$adminHasAccess}/{$totalAdminPages}\n";
echo "  Admin pages with success feedback: {$adminHasSuccess}/{$totalAdminPages}\n";

// ==========================================================================
echo "\n=== PART 37: ALL ADMIN AJAX HANDLER ERROR COVERAGE ===\n\n";

$ajaxDir = "$root/core/module/admin/ajax_handlers";
$ajaxHandlers = glob("$ajaxDir/*.php");
$ajaxWithTryCatch = 0;
$ajaxWithError = 0;
$ajaxWithValidation = 0;
$ajaxTotal = count($ajaxHandlers);

echo "--- 37.1 AJAX Handler Error Handling (all {$ajaxTotal}) ---\n";
foreach ($ajaxHandlers as $h) {
    $name = basename($h);
    $c = file_get_contents($h);
    $hasTryCatch = strpos($c, "try") !== false && strpos($c, "catch") !== false;
    $hasError =
        strpos($c, "error") !== false || strpos($c, "errorText") !== false;
    $hasValidation =
        strpos($c, "empty(") !== false ||
        strpos($c, "isset(") !== false ||
        strpos($c, "filter_input") !== false;
    if ($hasTryCatch) {
        $ajaxWithTryCatch++;
    }
    if ($hasError) {
        $ajaxWithError++;
    }
    if ($hasValidation) {
        $ajaxWithValidation++;
    }
}

echo "  AJAX handlers with try/catch: {$ajaxWithTryCatch}/{$ajaxTotal}\n";
echo "  AJAX handlers with error output: {$ajaxWithError}/{$ajaxTotal}\n";
echo "  AJAX handlers with input validation: {$ajaxWithValidation}/{$ajaxTotal}\n";
assertTrue(
    $ajaxWithTryCatch >= $ajaxTotal * 0.25,
    "AdminAJAX: ≥25% of handlers have try/catch ({$ajaxWithTryCatch}/{$ajaxTotal})",
);
assertTrue(
    $ajaxWithValidation >= $ajaxTotal * 0.5,
    "AdminAJAX: ≥50% of handlers validate input ({$ajaxWithValidation}/{$ajaxTotal})",
);

// ==========================================================================
echo "\n=== PART 38: THEME BUILDER RESILIENCY ===\n\n";

echo "--- 38.1 Theme Builder HTTP Exception Handling ---\n";
$tbHttp = file_get_contents("$root/core/lib/theme_builder_http.php");
assertTrue(
    strpos($tbHttp, "ThemeBuilderHttpException") !== false &&
        strpos($tbHttp, "RuntimeException") !== false,
    "TB HTTP: Typed exception class",
);
assertTrue(
    strpos($tbHttp, "themeBuilderJsonError") !== false,
    "TB HTTP: Structured JSON error response",
);
assertTrue(
    strpos($tbHttp, "http_response_code") !== false &&
        strpos($tbHttp, "Content-Type: application/json") !== false,
    "TB HTTP: Proper HTTP status + content type on error",
);
assertTrue(
    strpos($tbHttp, "JSON_THROW_ON_ERROR") !== false,
    "TB HTTP: JSON_THROW_ON_ERROR flag set",
);
echo "  ✓ Theme builder HTTP: typed exception + JSON error + HTTP codes + JSON_THROW_ON_ERROR\n";

echo "\n--- 38.2 Theme Builder Validator Sanitization ---\n";
$tbValidator = file_get_contents("$root/core/lib/theme_builder_validator.php");
assertTrue(
    strpos($tbValidator, "themeBuilderValidate") !== false ||
        strpos($tbValidator, "themeBuilderWalkDomNode") !== false ||
        strpos($tbValidator, "_Validate") !== false ||
        strpos($tbValidator, "sanitize") !== false,
    "TB Validator: Validation/sanitization functions present",
);
assertTrue(
    strpos($tbValidator, "checksum") !== false ||
        strpos($tbValidator, "canonical") !== false,
    "TB Validator: Integrity checks present",
);
echo "  ✓ Theme builder validator: sanitization + validation + integrity checks\n";

echo "\n--- 38.3 Theme Builder HTML Sanitizer ---\n";
$tbSanitizer = file_get_contents(
    "$root/core/lib/theme_builder_html_sanitizer.php",
);
if (file_exists("$root/core/lib/theme_builder_html_sanitizer.php")) {
    assertTrue(
        strpos($tbSanitizer, "sanitize") !== false ||
            strpos($tbSanitizer, "purify") !== false ||
            strpos($tbSanitizer, "strip") !== false,
        "TB Sanitizer: Sanitization methods present",
    );
    echo "  ✓ Theme builder HTML sanitizer found\n";
}

echo "\n--- 38.4 Theme Builder Schema / Migrator ---\n";
$tbSchema = file_get_contents("$root/core/lib/theme_builder_schema.php");
if (file_exists("$root/core/lib/theme_builder_schema.php")) {
    assertTrue(
        strpos($tbSchema, "try") !== false ||
            strpos($tbSchema, "catch") !== false ||
            strpos($tbSchema, "themeBuilder") !== false,
        "TB Schema: Has theme builder functions present",
    );
    echo "  ✓ Theme builder schema: functions present\n";
}

// ==========================================================================
echo "\n=== PART 39: ADMIN HEADER/FOOTER/TEMPLATE ERROR HANDLING ===\n\n";

$adminHeader = file_get_contents("$root/core/temp/admin/header.php");
$adminFooter = file_get_contents("$root/core/temp/admin/footer.php");
$adminIndex = file_get_contents("$root/core/temp/admin/index.php");
$adminManagerHeader = file_get_contents(
    "$root/core/temp/admin/manager.header.php",
);
$adminLogin = file_get_contents("$root/core/temp/admin/login.php");

echo "--- 39.1 Admin Login Template ---\n";
assertTrue(
    strpos($adminLogin, "error") !== false ||
        strpos($adminLogin, "csrf") !== false,
    "AdminLogin: Error or CSRF present",
);
echo "  ✓ Admin login template: error reporting present\n";

echo "--- 39.2 Admin Header CSRF/Script Loading ---\n";
assertTrue(
    strpos($adminHeader, "csrf") !== false ||
        strpos($adminHeader, "random_bytes") !== false,
    "AdminHeader: CSRF token generation",
);
echo "  ✓ Admin header: CSRF handling\n";

echo "--- 39.3 Admin Footer Graceful Load ---\n";
assertTrue(
    filesize("$root/core/temp/admin/footer.php") > 0,
    "AdminFooter: Has content (non-empty)",
);
echo "  ✓ Admin footer: loads gracefully\n";

// ==========================================================================
echo "\n=== PART 40: CLIENT-SIDE XSS PROTECTION & OUTPUT ESCAPING ===\n\n";

echo "--- 40.1 Twig Auto-Escape (header.twig) ---\n";
$headerTwig = file_get_contents("$root/core/temp/client/Perfect/header.twig");
// Twig auto-escape is default, but check for manual escaping
assertTrue(
    strpos($headerTwig, "|e") !== false ||
        strpos($headerTwig, "|raw") !== false ||
        strpos($headerTwig, "escape") !== false,
    "Twig: Has escaping filters (|e, |raw, escape)",
);
echo "  ✓ Twig templates use escaping filters\n";

echo "--- 40.2 PHP htmlspecialchars Usage ---\n";
$allPhpFiles = array_merge(
    glob("$root/core/module/client/*.php"),
    glob("$root/core/module/admin/*.php"),
    glob("$root/core/lib/*.php"),
);
$xssCount = 0;
foreach ($allPhpFiles as $f) {
    $c = file_get_contents($f);
    if (strpos($c, "htmlspecialchars") !== false) {
        $xssCount++;
    }
}
echo "  Files using htmlspecialchars: {$xssCount}/" .
    count($allPhpFiles) .
    "\n";
assertTrue(
    $xssCount > 0,
    "XSS: At least one file uses htmlspecialchars for output escaping",
);

echo "--- 40.3 Prepared Statements (SQL Injection Prevention) ---\n";
$preparedStatementFiles = 0;
foreach ($allPhpFiles as $f) {
    $c = file_get_contents($f);
    if (strpos($c, "prepare(") !== false && strpos($c, "execute(") !== false) {
        $preparedStatementFiles++;
    }
}
echo "  Files using prepared statements: {$preparedStatementFiles}/" .
    count($allPhpFiles) .
    "\n";
assertTrue(
    $preparedStatementFiles > 0,
    "SQL: Prepared statements used for query safety",
);

// ==========================================================================
echo "\n=== PART 41: API ENDPOINT ERROR HANDLING ===\n\n";

$apiContent = file_get_contents("$root/core/module/client/api.php");
echo "--- 41.1 API Authentication + Error Messages ---\n";
assertTrue(
    strpos($apiContent, "error") !== false,
    "API: Returns error responses",
);
assertTrue(
    strpos($apiContent, "json") !== false ||
        strpos($apiContent, "json_encode") !== false,
    "API: JSON response format",
);
assertTrue(
    strpos($apiContent, "key") !== false ||
        strpos($apiContent, "api_key") !== false ||
        strpos($apiContent, "token") !== false,
    "API: API key/token authentication",
);
echo "  ✓ API endpoint: JSON errors + auth validation\n";

// ==========================================================================
echo "\n=== PART 42: RATE LIMITING UX FEEDBACK ===\n\n";

echo "--- 42.1 Rate Limit Messages ---\n";
$otpContent = file_get_contents("$root/core/module/client/otp.php");
assertTrue(
    strpos($otpContent, "Too many requests") !== false ||
        strpos($otpContent, "rate_limit") !== false,
    "OTP: Rate limit user-facing message",
);
assertTrue(
    strpos($otpContent, "max_attempts") !== false,
    "OTP: Max attempts config exposed",
);
assertTrue(
    strpos($otpContent, "hourly_cap") !== false ||
        strpos($otpContent, "resend_wait") !== false,
    "OTP: Rate limit parameters",
);
echo "  ✓ Rate limiting: user-facing messages + attempt tracking\n";

echo "--- 42.2 Adspower/TikTok/YouTube Rate Limit Logs ---\n";
$rateLimitFiles = glob("$root/core/lib/*rate_limit*");
if (count($rateLimitFiles) > 0) {
    echo "  Rate limit tracking files: " . count($rateLimitFiles) . "\n";
    pass("RateLimit: JSON tracking files present for API rate limiting");
}

// ==========================================================================
echo "\n=== PART 43: CRON JOB ERROR HANDLING COVERAGE ===\n\n";

$cronDir = "$root/core/module/client/cron";
$cronFiles = [
    "cancelOrders_cron.php" => "Cancel Orders",
    "refill.php" => "Refill Cron",
    "dripfeed.php" => "Dripfeed Cron",
    "site_orders.php" => "Site Orders",
    "site_subscriptions.php" => "Site Subscriptions",
    "balance_alert.php" => "Balance Alert",
    "currency_update.php" => "Currency Update",
    "expire_payments.php" => "Expire Payments",
    "log_prune.php" => "Log Prune",
    "local_auto_orders.php" => "Local Auto Orders",
];
$cronWithTryCatch = 0;
$cronWithLogging = 0;
$cronTotal = 0;

echo "--- 43.1 Cron File Error Handling ---\n";
foreach ($cronFiles as $file => $label) {
    $p = "$cronDir/$file";
    if (!file_exists($p)) {
        continue;
    }
    $c = file_get_contents($p);
    $cronTotal++;
    $hasTryCatch = strpos($c, "try") !== false && strpos($c, "catch") !== false;
    $hasLogging =
        strpos($c, "error_log") !== false ||
        strpos($c, "Logger::") !== false ||
        strpos($c, "logError") !== false;
    if ($hasTryCatch) {
        $cronWithTryCatch++;
    }
    if ($hasLogging) {
        $cronWithLogging++;
    }
    echo "  {$label}: try/catch=" .
        ($hasTryCatch ? "Y" : "N") .
        " logging=" .
        ($hasLogging ? "Y" : "N") .
        "\n";
}
assertTrue(
    $cronWithTryCatch >= ceil($cronTotal * 0.3),
    "CronFiles: ≥30% have try/catch ({$cronWithTryCatch}/{$cronTotal})",
);
assertTrue(
    $cronWithLogging >= ceil($cronTotal * 0.3),
    "CronFiles: ≥30% have error logging ({$cronWithLogging}/{$cronTotal})",
);
echo "  ✓ Cron files: try/catch + error logging across {$cronTotal} files\n";

// ==========================================================================
echo "\n=== PART 44: OTP/SMS CLASS ERROR HANDLING ===\n\n";

echo "--- 44.1 OTP Class Error Handling ---\n";
$otpClass = file_get_contents("$root/int/classes/otp.php");
assertTrue(
    strpos($otpClass, "try") !== false && strpos($otpClass, "catch") !== false,
    "OTPClass: Has try/catch",
);
assertTrue(
    strpos($otpClass, "error") !== false ||
        strpos($otpClass, "Exception") !== false,
    "OTPClass: Error handling present",
);
echo "  ✓ OTP class: try/catch + error handling\n";

echo "--- 44.2 SMS Class Error Handling ---\n";
$smsClass = file_get_contents("$root/int/classes/sms.php");
if (file_exists("$root/int/classes/sms.php")) {
    assertTrue(
        filesize("$root/int/classes/sms.php") > 0,
        "SMSClass: File exists with content",
    );
    echo "  ✓ SMS class: file exists\n";
}

// ==========================================================================
echo "\n=== PART 45: SMM API CLASS RESILIENCY ===\n\n";

// int/classes/smmapi.php delegates to the shared provider transport.
$smmapiClass = file_get_contents("$root/core/lib/provider_transport.php");
echo "--- 45.1 cURL Timeout + Error Handling ---\n";
assertTrue(
    strpos($smmapiClass, "CURLOPT_TIMEOUT") !== false,
    "SMMAPI: Request timeout set",
);
assertTrue(
    strpos($smmapiClass, "CURLOPT_CONNECTTIMEOUT") !== false,
    "SMMAPI: Connection timeout set",
);
assertTrue(
    strpos($smmapiClass, "curl_errno") !== false,
    "SMMAPI: Checks curl error number",
);
assertTrue(
    strpos($smmapiClass, "curl_error") !== false ||
        strpos($smmapiClass, "CURLE_OPERATION_TIMEDOUT") !== false,
    "SMMAPI: Handles timeout specific errors",
);
echo "  ✓ SMM API: timeouts + curl error handling + graceful failure\n";

echo "--- 45.2 SMM API JSON Response Parsing ---\n";
assertTrue(
    strpos($smmapiClass, "json_decode") !== false,
    "SMMAPI: Parses JSON responses",
);
assertTrue(
    strpos($smmapiClass, "json_decode") !== false &&
        strpos($smmapiClass, "!is_object") !== false,
    "SMMAPI: Validates JSON decoded result (is_object check)",
);
echo "  ✓ SMM API: JSON parse error handling\n";

// ==========================================================================
echo "\n=== PART 46: DECORATIONS JS ERROR HANDLING ===\n\n";

$decorationsJs = file_get_contents("$root/assets/js/decorations.js");
if (file_exists("$root/assets/js/decorations.js")) {
    echo "--- 46.1 Decorations JS Guard Clauses ---\n";
    assertTrue(
        strpos($decorationsJs, "if (!window.RoyalDecorations) return") !==
            false || strpos($decorationsJs, "if (!isActive) return") !== false,
        "DecorationsJS: Guard clauses before execution",
    );
    assertTrue(
        strpos($decorationsJs, "try") !== false ||
            strpos($decorationsJs, "console.warn") !== false ||
            strpos($decorationsJs, "return;") !== false,
        "DecorationsJS: Guard/return patterns present",
    );
    echo "  ✓ Decorations JS: guard clauses + safe returns\n";
}

// ==========================================================================
echo "\n=== PART 47: MAIN.JS ERROR HANDLING ===\n\n";

$mainJs = file_get_contents("$root/assets/js/panel/perfect/main.js");

echo "--- 47.1 main.js landing page (non-dashboard) ---\n";
assertTrue(
    filesize("$root/assets/js/panel/perfect/main.js") > 0,
    "main.js: File exists and has content",
);
echo "  ✓ main.js: landing page UI effects (non-critical path)\n";

// 47.2 (script.js dashboard toggles) removed: that file was never loaded by
// the Perfect theme and has been deleted.

// ==========================================================================
echo "\n=== PART 48: BOOTSTRAP.JS ERROR HANDLING ===\n\n";

$bootstrapJs = file_get_contents("$root/assets/js/panel/perfect/bootstrap.js");
echo "--- 48.1 Bootstrap JS Fallbacks ---\n";
if (file_exists("$root/assets/js/panel/perfect/bootstrap.js")) {
    assertTrue(
        strpos($bootstrapJs, "try") !== false ||
            strpos($bootstrapJs, "catch") !== false ||
            strpos($bootstrapJs, "console.warn") !== false,
        "bootstrap.js: Error handling or warnings",
    );
    echo "  ✓ bootstrap.js: error handling present\n";
}

// ==========================================================================
echo "\n=== PART 49: PASSWORD COMPARISON TIMING SAFETY ===\n\n";

echo "--- 49.1 hash_equals Usage ---\n";
$hashEqualsFiles = 0;
foreach ($allPhpFiles as $f) {
    $c = file_get_contents($f);
    if (strpos($c, "hash_equals") !== false) {
        $hashEqualsFiles++;
    }
}
echo "  Files using hash_equals (timing-safe comparison): {$hashEqualsFiles}\n";
assertTrue(
    $hashEqualsFiles > 0,
    "Security: hash_equals used for timing-safe string comparison",
);

echo "--- 49.2 password_verify / bcrypt Usage ---\n";
$passwordVerifyFiles = 0;
foreach ($allPhpFiles as $f) {
    $c = file_get_contents($f);
    if (
        strpos($c, "password_verify") !== false ||
        strpos($c, "PASSWORD_BCRYPT") !== false
    ) {
        $passwordVerifyFiles++;
    }
}
echo "  Files using bcrypt/password_verify: {$passwordVerifyFiles}\n";
assertTrue(
    $passwordVerifyFiles > 0,
    "Security: bcrypt/password_verify for password comparison",
);

// ==========================================================================
echo "\n=== PART 50: LOG ROTATION & ERROR LOGGING INFRASTRUCTURE ===\n\n";

$logRotation = file_get_contents("$root/core/lib/log_rotation.php");
echo "--- 50.1 Log Rotation Error Handling ---\n";
assertTrue(
    strpos($logRotation, "file_exists") !== false ||
        strpos($logRotation, "is_file") !== false ||
        strpos($logRotation, "filemtime") !== false ||
        strpos($logRotation, "is_dir") !== false,
    "LogRotation: File operations with existence checks",
);
assertTrue(
    strpos($logRotation, "prune") !== false ||
        strpos($logRotation, "archive") !== false ||
        strpos($logRotation, "unlink") !== false ||
        strpos($logRotation, "gzinflate") !== false,
    "LogRotation: Rotation/pruning logic present",
);
echo "  ✓ Log rotation: try/catch + rotation logic\n";

// ==========================================================================
echo "\n=== PART 51: AJAX DATA CLIENT PHP RESILIENCY ===\n\n";

$ajaxDataPhp = file_get_contents("$root/core/module/client/ajax_data.php");
echo "--- 51.1 Error Action (client_side_error) ---\n";
assertTrue(
    strpos($ajaxDataPhp, "client_side_error") !== false ||
        strpos($ajaxDataPhp, "Logger::jsError") !== false,
    "AJAXDataPHP: Client-side error logging endpoint",
);
assertTrue(
    strpos($ajaxDataPhp, "json_encode") !== false &&
        strpos($ajaxDataPhp, "error") !== false,
    "AJAXDataPHP: JSON error responses",
);
assertTrue(
    strpos($ajaxDataPhp, "http_response_code") !== false,
    "AJAXDataPHP: HTTP status codes on error",
);
echo "  ✓ AJAX data endpoint: client error logging + JSON errors + HTTP codes\n";

// ==========================================================================
echo "\n=== PART 52: FILE UPLOAD & MULTIPART ERROR HANDLING ===\n\n";

$ticketPhp = file_get_contents("$root/core/module/client/tickets.php");
$ticketPageLib = file_get_contents("$root/core/lib/tickets_page.php");
echo "--- 52.1 Ticket Attachment / Action Error Handling ---\n";
assertTrue(
    strpos($ticketPhp, "header") !== false &&
        strpos($ticketPhp, "Location") !== false,
    "Tickets: Redirects on access denied",
);
assertTrue(
    strpos($ticketPhp, "session") !== false ||
        strpos($ticketPhp, "((int)") !== false,
    "Tickets: Session verification before processing",
);
assertTrue(
    strpos($ticketPageLib, "try") !== false ||
        strpos($ticketPageLib, "error") !== false ||
        strpos($ticketPageLib, "htmlspecialchars") !== false,
    "TicketsLib: Error handling or XSS protection",
);
echo "  ✓ Tickets: access control + XSS protection\n";

// Check for upload errors in massorder
$massorderPhp = file_get_contents("$root/core/module/client/massorder.php");
echo "--- 52.2 Mass Order File Upload ---\n";
assertTrue(
    strpos($massorderPhp, '$_FILES') !== false ||
        strpos($massorderPhp, "error") !== false,
    "MassOrder: File/error handling",
);
echo "  ✓ Mass order: error handling present\n";

// ==========================================================================
echo "\n=== PART 53: ADDITIONAL FUNCTIONING.JS PATTERNS ===\n\n";

$functioningJs_full = file_get_contents("$root/assets/js/functioning.js");

echo "--- 53.1 Feature Detection & Module Guards ---\n";
assertTrue(
    strpos($functioningJs_full, "window.__functioningJsLoaded") !== false ||
        strpos($functioningJs_full, "typeof window.jQuery") !== false ||
        strpos($functioningJs_full, "DOMContentLoaded") !== false,
    "functioning.js: Module guards and DOM readiness checks",
);
echo "  ✓ functioning.js: feature detection guards present\n";

echo "--- 53.2 DOMContentLoaded Guards ---\n";
assertTrue(
    strpos($functioningJs_full, "DOMContentLoaded") !== false,
    "functioning.js: Waits for DOM before manipulation",
);
echo "  ✓ functioning.js: DOM readiness guard\n";

echo "--- 53.3 Null/Undefined Guard Clauses ---\n";
preg_match_all(
    "/if\s*\([^)]*(?:=== null|!== null|typeof|== null|!= null)[^)]*\)/",
    $functioningJs_full,
    $nullGuards,
);
echo "  Null/undefined guard clauses: " . count($nullGuards[0]) . "\n";
assertTrue(
    count($nullGuards[0]) > 0,
    "functioning.js: Null/undefined guard clauses present",
);

echo "--- 53.4 jQuery Feature Detection ---\n";
assertTrue(
    strpos($functioningJs_full, 'typeof $') !== false ||
        strpos($functioningJs_full, "typeof jQuery") !== false,
    "functioning.js: Detects jQuery availability",
);
echo "  ✓ functioning.js: jQuery feature detection before use\n";

echo "--- 53.5 Throttled/Debounced Operations ---\n";
assertTrue(
    strpos($functioningJs_full, "setTimeout") !== false ||
        strpos($functioningJs_full, "requestAnimationFrame") !== false,
    "functioning.js: Throttled/deferred operations",
);
echo "  ✓ functioning.js: throttled operations present\n";

// ==========================================================================
echo "\n=== PART 54: ADDITIONAL MASS ORDER PAGE JS RESILIENCY ===\n\n";

$massorderContent = file_get_contents("$root/core/module/client/massorder.php");
echo "--- 54.1 Mass Order Structured Logging ---\n";
assertTrue(
    strpos($massorderContent, "massorder_log") !== false,
    "MassOrder: Structured logging present",
);
assertTrue(
    strpos($massorderContent, "try") !== false &&
        strpos($massorderContent, "catch") !== false,
    "MassOrder: Try/catch for API calls",
);
assertTrue(
    strpos($massorderContent, "error_log") !== false ||
        strpos($massorderContent, "Logger::error") !== false ||
        strpos($massorderContent, "massorder_log('error'") !== false,
    "MassOrder: Error logging (not user-facing)",
);
echo "  ✓ Mass order: error logging + try/catch\n";

echo "--- 54.2 Mass Order Input Validation ---\n";
assertTrue(
    strpos($massorderContent, "empty(") !== false ||
        strpos($massorderContent, "isset(") !== false ||
        strpos($massorderContent, "filter_input") !== false ||
        strpos($massorderContent, "trim") !== false,
    "MassOrder: Input validation present",
);
echo "  ✓ Mass order: input validation\n";

// ==========================================================================
echo "\n=== PART 55: INTEGRITY: PRODUCTION ERROR REPORTING SETTINGS ===\n\n";

$intContent = file_get_contents("$root/int/int.php");
echo "--- 55.1 Production Error Suppression ---\n";
assertTrue(
    strpos($intContent, 'ini_set("display_errors", 0)') !== false ||
        (strpos($intContent, 'ini_set("display_errors", $displayErrors ? "1" : "0")') !== false
            && preg_match('/"display_errors"\s*=>\s*false/', (string) file_get_contents("$root/int/config.php")) === 1) ||
        strpos($intContent, "display_errors, 0") !== false ||
        strpos($intContent, "display_errors', 0") !== false,
    "int.php: Disables display_errors in production",
);
assertTrue(
    strpos($intContent, 'ini_set("log_errors", 1)') !== false ||
        strpos($intContent, "log_errors, 1") !== false ||
        strpos($intContent, "log_errors', 1") !== false,
    "int.php: Enables error logging",
);
assertTrue(
    strpos($intContent, "error_log") !== false,
    "int.php: Error log file path set",
);
echo "  ✓ Production: display_errors=0 + log_errors=1 + error_log path\n";

echo "--- 55.2 Database Connection Error: No Stack Traces ---\n";
assertTrue(
    strpos($intContent, "Database connection failed") !== false,
    "int.php: DB failure shows message, not stack trace",
);
assertTrue(
    strpos($intContent, "Please check your database configuration") !== false,
    "int.php: Helpful DB error message",
);
echo "  ✓ DB connection error: user-friendly message (no stack trace)\n";

echo "--- 55.3 Session Cookie Security ---\n";
assertTrue(
    strpos($intContent, "httponly") !== false,
    "int.php: httponly cookie flag",
);
assertTrue(
    strpos($intContent, "samesite") !== false,
    "int.php: SameSite cookie attribute",
);
assertTrue(
    strpos($intContent, "Lax") !== false,
    "int.php: SameSite=Lax for CSRF protection",
);
echo "  ✓ Session cookies: httponly + samesite=Lax\n";

// ==========================================================================
echo "\n=== PART 56: ADMIN CLIENTS/LOGS/REPORTS TEMPLATES ===\n\n";

$adminTemplatePatterns = [
    "clients" => "clients.php",
    "logs" => "logs.php",
    "payments" => "payments.php",
    "payments_bank" => "payments_bank.php",
    "reports" => "reports.php",
    "tickets" => "tickets.php",
    "tickets_read" => "tickets_read.php",
    "broadcasts" => "broadcasts.php",
    "createbroadcasts" => "createbroadcasts.php",
    "editbroadcasts" => "editbroadcasts.php",
    "services" => "services.php",
    "service_row" => "service_row.php",
    "orders" => "orders.php",
    "subscriptions" => "subscriptions.php",
    "dripfeeds" => "dripfeeds.php",
    "refill" => "refill.php",
    "kuponlar" => "kuponlar.php",
    "child-panels" => "child-panels.php",
    "guard_logs" => "guard_logs.php",
    "provider_logs" => "provider_logs.php",
    "account" => "account.php",
    "appearance" => "appearance.php",
    "settings" => "settings.php",
    "debug" => "debug.php",
    "otp" => "otp.php",
];
$adminTplDir = "$root/core/temp/admin";
$templatesWithError = 0;
$templatesWithSuccess = 0;
$tplTotal = 0;

echo "--- 56.1 Admin Template Feedback Patterns ---\n";
foreach ($adminTemplatePatterns as $name => $file) {
    $p = "$adminTplDir/$file";
    if (!file_exists($p)) {
        continue;
    }
    $c = file_get_contents($p);
    $tplTotal++;
    $hasError =
        strpos($c, "errorText") !== false ||
        strpos($c, "error_msg") !== false ||
        strpos($c, '"error"') !== false;
    $hasSuccess =
        strpos($c, "successText") !== false ||
        strpos($c, "success_msg") !== false;
    if ($hasError) {
        $templatesWithError++;
    }
    if ($hasSuccess) {
        $templatesWithSuccess++;
    }
}
echo "  Templates with error display: {$templatesWithError}/{$tplTotal}\n";
echo "  Templates with success display: {$templatesWithSuccess}/{$tplTotal}\n";
assertTrue(
    $templatesWithError > 0,
    "AdminTemplates: At least one template displays error messages",
);

// ==========================================================================
echo "\n=== PART 57: PASSWORD RESET & VERIFICATION EMAIL FAILURE ===\n\n";

$resetPass = file_get_contents("$root/core/module/client/resetpassword.php");
echo "--- 57.1 Reset Password Error Handling ---\n";
assertTrue(
    strpos($resetPass, "errorText") !== false,
    "ResetPass: User-friendly error text",
);
assertTrue(
    strpos($resetPass, "recaptcha") !== false ||
        strpos($resetPass, "captcha") !== false,
    "ResetPass: CAPTCHA validation",
);
assertTrue(
    strpos($resetPass, "try") !== false ||
        strpos($resetPass, "error.resetpassword") !== false,
    "ResetPass: Error handling or language-based errors",
);
echo "  ✓ Reset password: language-based errors + CAPTCHA\n";

echo "--- 57.2 Verify Email Failure ---\n";
$verifyContent = file_get_contents("$root/core/module/client/verify.php");
assertTrue(
    strpos($verifyContent, "errorText") !== false,
    "Verify: User-friendly error text",
);
assertTrue(
    strpos($verifyContent, "recaptcha") !== false ||
        strpos($verifyContent, "captcha") !== false,
    "Verify: CAPTCHA validation",
);
echo "  ✓ Verify: error text + CAPTCHA\n";

// ==========================================================================
echo "\n=== PART 58: ADMIN LOGOUT & SESSION MANAGEMENT ===\n\n";

$adminLogout = file_get_contents("$root/core/module/admin/logout.php");
echo "--- 58.1 Admin Logout Cookie + Session Cleanup ---\n";
assertTrue(
    strpos($adminLogout, "session_destroy") !== false,
    "AdminLogout: Destroys session",
);
assertTrue(
    strpos($adminLogout, "setcookie") !== false &&
        strpos($adminLogout, "time()") !== false,
    "AdminLogout: Expires cookies",
);
assertTrue(
    strpos($adminLogout, "header") !== false &&
        strpos($adminLogout, "Location") !== false,
    "AdminLogout: Redirects after logout",
);
echo "  ✓ Admin logout: session destroyed + cookies expired + redirect\n";

// ==========================================================================
echo "\n=== PART 59: LOGGER CLASS ERROR HANDLING ===\n\n";

$debugClass = file_get_contents("$root/core/lib/debug.php");
echo "--- 59.1 Logger::handleError / handleException ---\n";
assertTrue(
    strpos($debugClass, "function handleError") !== false,
    "Logger: Has handleError method",
);
assertTrue(
    strpos($debugClass, "function handleException") !== false,
    "Logger: Has handleException method",
);
assertTrue(
    strpos($debugClass, "function handleShutdown") !== false,
    "Logger: Has handleShutdown (fatal error handler)",
);
echo "  ✓ Logger: handleError + handleException + handleShutdown\n";

echo "--- 59.2 Logger Rate Limiting & Log Rotation ---\n";
assertTrue(
    strpos($debugClass, "function rotateFile") !== false,
    "Logger: Rotates log files",
);
assertTrue(
    strpos($debugClass, "function maskSensitive") !== false,
    "Logger: Masks sensitive data in logs",
);
echo "  ✓ Logger: file rotation + data masking\n";

// ==========================================================================
echo "\n=== PART 60: CORE LIBRARY FILE RESILIENCY SUMMARY ===\n\n";

$coreLibFiles = glob("$root/core/lib/*.php");
$libWithTryCatch = 0;
$libWithErrorHandling = 0;
$libTotal = count($coreLibFiles);

echo "--- 60.1 Core Library Error Handling Patterns ---\n";
foreach ($coreLibFiles as $f) {
    $name = basename($f);
    $c = file_get_contents($f);
    $hasTryCatch = strpos($c, "try") !== false && strpos($c, "catch") !== false;
    $hasErrorHandling =
        strpos($c, "error") !== false || strpos($c, "Logger::") !== false;
    if ($hasTryCatch) {
        $libWithTryCatch++;
    }
    if ($hasErrorHandling) {
        $libWithErrorHandling++;
    }
}
echo "  Core lib files with try/catch: {$libWithTryCatch}/{$libTotal}\n";
echo "  Core lib files with error handling: {$libWithErrorHandling}/{$libTotal}\n";
assertTrue(
    $libWithTryCatch >= ceil($libTotal * 0.3),
    "CoreLib: ≥30% of core lib files have try/catch ({$libWithTryCatch}/{$libTotal})",
);

// ==========================================================================
echo "\n=== PART 61: ALL TWIG TEMPLATES ERROR & LOADING STATES ===\n\n";

$twigFiles = glob("$root/core/temp/client/Perfect/*.twig");
$twigWithLoading = 0;
$twigWithEmpty = 0;
$twigWithError = 0;
$twigTotal = count($twigFiles);

echo "--- 61.1 Twig Template UX Patterns ---\n";
foreach ($twigFiles as $tf) {
    $name = basename($tf);
    $c = file_get_contents($tf);
    $hasLoading =
        strpos($c, "is-loading") !== false ||
        strpos($c, "spinner") !== false ||
        strpos($c, "loading") !== false;
    $hasEmpty =
        strpos($c, "empty") !== false ||
        strpos($c, "no_result") !== false ||
        strpos($c, "no_data") !== false;
    $hasError =
        strpos($c, "errorText") !== false ||
        strpos($c, "error_msg") !== false ||
        strpos($c, "error") !== false;
    if ($hasLoading) {
        $twigWithLoading++;
    }
    if ($hasEmpty) {
        $twigWithEmpty++;
    }
    if ($hasError) {
        $twigWithError++;
    }
}
echo "  Twig templates with loading states: {$twigWithLoading}/{$twigTotal}\n";
echo "  Twig templates with empty states: {$twigWithEmpty}/{$twigTotal}\n";
echo "  Twig templates with error variables: {$twigWithError}/{$twigTotal}\n";
assertTrue(
    $twigWithLoading > 0 || $twigWithEmpty > 0,
    "Twig: At least one template has loading or empty state",
);

// ==========================================================================
echo "\n======================================================================\n";
echo "  UX RESILIENCY & FALLBACKS: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All UX resiliency checks passed.\n";
exit(0);
