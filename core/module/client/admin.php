<?php
// The central bootstrap controls error reporting for all routes.
if ((int) ($settings['otp'] ?? 1) === 2
    && !empty($user['access']['admin_access'])
    && ($_SESSION['otp_verified'] ?? false) !== true) {
    if (in_array((string) route(1), ['ajax_data', 'ajax_log'], true)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'error' => 'Administrator verification required.']);
        exit();
    }
    if ((string) route(1) !== 'login') {
        header('Location:' . site_url(!empty($_SESSION['neira_adminlogin']) ? 'otp' : 'admin/login'));
        exit();
    }
}
$themeBuilderJsonActions = [
    "csrf",
    "preview",
    "block-data",
    "load",
    "save",
    "validate",
    "publish",
    "status",
    "revert",
    "restore-version",
    "history",
    "export",
    "upload-image",
    "list-uploads",
    "theme-settings-load",
    "theme-settings-save",
    "theme-settings-publish",
    "theme-settings-revert",
    "save-branding",
    "preview-link",
    "pages-status",
    "policy",
    "compare-pages",
    "version-layout",
    "version-preview",
];

$isThemeBuilderJsonRequest =
    route(1) === "appearance" &&
    route(2) === "themes" &&
    route(4) === "builder" &&
    in_array((string) route(5), $themeBuilderJsonActions, true);

$hasValidAdminSession =
    !empty($user["access"]["admin_access"]) &&
    !empty($_SESSION["neira_adminlogin"]);

if ($isThemeBuilderJsonRequest && !$hasValidAdminSession) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "success" => false,
        "code" => "AUTH_EXPIRED",
        "message" => "Your admin session expired. Sign in again before saving or publishing.",
    ]);
    exit();
}

// Check for valid admin session
// Removed strict IP check which causes redirect loops when switching between client/admin
if (
    !empty($user["access"]["admin_access"]) &&
    isset($_SESSION["neira_adminlogin"]) &&
    $_SESSION["neira_adminlogin"]
) {
    if (!route(1)) {
        $route[1] = "index";
    }

    if (!file_exists(admin_controller(route(1)))) {
        $route[1] = "index";
    }

    // Child panels: hard limits that admin permissions cannot lift.
    if (function_exists("royalpanelIsChildPanel") && royalpanelIsChildPanel()) {
        require_once PATH . "/core/lib/child_panel_guard.php";
        $childPanelDenial = childPanelGuardDenial(
            $route,
            (string) ($_SERVER["REQUEST_METHOD"] ?? "GET"),
            $_POST,
        );
        if ($childPanelDenial !== null) {
            $wantsJson =
                (string) route(1) === "ajax_data" ||
                ($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST";
            http_response_code(403);
            if ($wantsJson) {
                header("Content-Type: application/json; charset=utf-8");
                echo json_encode([
                    "status" => "error",
                    "error" => $childPanelDenial,
                    "t" => "error",
                    "s" => "error",
                    "m" => $childPanelDenial,
                ]);
            } else {
                header("Content-Type: text/plain; charset=utf-8");
                echo $childPanelDenial;
            }
            exit();
        }
    }

    require admin_controller(route(1));
} elseif (
    !empty($_SESSION["admin_impersonation"]["admin_id"]) &&
    (string) route(1) === "clients" &&
    (string) route(2) === "exit_impersonation"
) {
    // Impersonation swaps $user to the client, so the normal gate above fails.
    // Keep the hand-back endpoint reachable instead of trapping the operator.
    require admin_controller("clients");
} else {
    // If not a valid admin, send to login
    $route[1] = "login";
    require admin_controller(route(1));
}
