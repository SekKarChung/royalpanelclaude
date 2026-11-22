<?php
header("Content-Type: application/json");
header("Cache-Control: no-store");

require_once __DIR__ . '/../../lib/broadcast_helpers.php';

$broadcastData = [];

try {
    $table_name = "notifications_popup";
    $current_page = is_string($_REQUEST["page"] ?? null) ? trim($_REQUEST["page"]) : "";

    if (!is_object($conn) || !method_exists($conn, "prepare")) {
        echo json_encode(["error" => "Database not available"]);
        exit();
    }

    // Live broadcasts only: active, started, not past the expiry date. Highest priority first.
    $next_broadcast = $conn->prepare("
        SELECT * FROM `$table_name`
        WHERE expiry_date >= :today
        AND status = :status
        AND (start_date IS NULL OR start_date <= :now)
        ORDER BY
            FIELD(priority, 'urgent', 'high', 'normal', 'low'),
            created_at DESC
    ");
    $next_broadcast->execute(["status" => 1, "today" => date("Y-m-d"), "now" => date("Y-m-d H:i:s")]);
    $next_broadcast = $next_broadcast->fetchAll(PDO::FETCH_ASSOC);

    $loggedIn = isset($_SESSION["neira_userlogin"]) && $_SESSION["neira_userlogin"] == true;

    if ($current_page == "") {
        $current_page = $loggedIn ? "neworder" : "login";
    }

    foreach ($next_broadcast as $broadcast) {
        $pages = json_decode((string) ($broadcast["allPages"] ?? ""), true);

        // Members-only broadcasts (isAllUser == 1) need a logged-in user;
        // isAllUser == 0 is shown to every visitor.
        $userTargetOk = (string) ($broadcast["isAllUser"] ?? "0") !== "1" || $loggedIn;

        // Page targeting: exact page match. An empty page list matches nothing.
        $pageTargetOk = (string) ($broadcast["isAllPage"] ?? "0") === "1"
            || (is_array($pages) && in_array($current_page, array_map("strval", $pages), true));

        if (!$userTargetOk || !$pageTargetOk) {
            continue;
        }

        $broadcastData[] = [
            "id" => (int) $broadcast["id"],
            // Changes whenever the broadcast is edited, so an updated message is shown again.
            "version" => (string) ($broadcast["updated_at"] ?? ""),
            "BROADCAST_TITLE" => htmlspecialchars((string) ($broadcast["title"] ?? ""), ENT_QUOTES, 'UTF-8'),
            // Sanitised allow-list HTML (formatting from the admin editor is preserved).
            "BROADCAST_DESCRIPTION" => broadcast_sanitize_html((string) ($broadcast["description"] ?? "")),
            "BROADCAST_ICON" => (string) ($broadcast["icon"] ?? ""),
            "BROADCAST_URL" => preg_match('#^https?://#i', (string) ($broadcast["action_link"] ?? "")) ? (string) $broadcast["action_link"] : "",
            "BROADCAST_ACTION" => htmlspecialchars((string) (($broadcast["action_text"] ?? "") !== "" ? $broadcast["action_text"] : "OK"), ENT_QUOTES, 'UTF-8'),
            "priority" => $broadcast["priority"] ?? "normal",
            "display_duration" => (int) ($broadcast["display_duration"] ?? 0),
            "position" => $broadcast["position"] ?? "center",
            "animation" => $broadcast["animation"] ?? "fade",
            "sound_alert" => (int) ($broadcast["sound_alert"] ?? 0),
            "backdrop_style" => $broadcast["backdrop_style"] ?? "dimmed",
        ];
    }
} catch (Throwable $e) {
    // Log error and return empty broadcast list on failure
    if (class_exists("Logger", false)) {
        Logger::error(
            "Broadcast fetch failed",
            ["error" => $e->getMessage()],
            "broadcast",
        );
    }
    error_log("Broadcast endpoint error: " . $e->getMessage());
}

echo json_encode($broadcastData);
exit();
