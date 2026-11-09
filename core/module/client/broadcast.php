<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

$broadcastData = [];

try {
    $table_name = "notifications_popup";
    $current_page = $_REQUEST["page"] ?? "";

    // Fetch broadcasts with priority sorting and date filtering
    if (!is_object($conn) || !method_exists($conn, "prepare")) {
        echo json_encode(["error" => "Database not available"]);
        exit();
    }

    $next_broadcast = $conn->prepare("
        SELECT * FROM `$table_name`
        WHERE expiry_date >= DATE(now())
        AND status = :status
        AND (start_date IS NULL OR start_date <= NOW())
        ORDER BY
            FIELD(priority, 'urgent', 'high', 'normal', 'low'),
            created_at DESC
    ");
    $next_broadcast->execute(["status" => 1]);
    $next_broadcast = $next_broadcast->fetchAll(PDO::FETCH_ASSOC);

    if ($current_page == "") {
        if (
            isset($_SESSION["neira_userlogin"]) &&
            $_SESSION["neira_userlogin"] == true
        ) {
            $current_page = "neworder";
        } else {
            $current_page = "login";
        }
    }

    foreach ($next_broadcast as $broadcast) {
        $all_pages_json = $broadcast["allPages"] ?? "";
        $pages = @json_decode($all_pages_json, true);
        $show = false;

        // Check user targeting — if the broadcast is members-only (isAllUser == 1),
        // only logged-in users should see it; if isAllUser == 0, all visitors see it.
        $userTargetOk = false;
        if (
            ($broadcast["isAllUser"] ?? 0) == 1 &&
            isset($_SESSION["neira_userlogin"]) &&
            $_SESSION["neira_userlogin"] == true
        ) {
            $userTargetOk = true;
        } elseif (($broadcast["isAllUser"] ?? 0) == 0) {
            $userTargetOk = true;
        }

        // Check page targeting — combine with user targeting using AND logic
        $pageTargetOk = false;
        if (($broadcast["isAllPage"] ?? 0) == 1) {
            $pageTargetOk = true;
        } elseif (
            is_array($pages) &&
            (in_array($current_page, $pages) ||
                strpos($current_page, implode("", $pages)) !== false)
        ) {
            $pageTargetOk = true;
        }

        $show = $userTargetOk && $pageTargetOk;

        // Set default action text if empty
        if (empty($broadcast["action_text"])) {
            $broadcast["action_text"] = "OK";
        }

        if ($show == true) {
            $broadcastData[] = [
                "id" => $broadcast["id"],
                "BROADCAST_TITLE" => htmlspecialchars($broadcast["title"] ?? "", ENT_QUOTES, 'UTF-8'),
                "BROADCAST_DESCRIPTION" => htmlspecialchars($broadcast["description"] ?? "", ENT_QUOTES, 'UTF-8'),
                "BROADCAST_ICON" => $broadcast["icon"] ?? "",
                "BROADCAST_URL" => $broadcast["action_link"] ?? "",
                "BROADCAST_ACTION" => htmlspecialchars($broadcast["action_text"] ?? "OK", ENT_QUOTES, 'UTF-8'),
                "priority" => $broadcast["priority"] ?? "normal",
                "display_duration" => $broadcast["display_duration"] ?? 0,
                "position" => $broadcast["position"] ?? "center",
                "animation" => $broadcast["animation"] ?? "fade",
                "sound_alert" => $broadcast["sound_alert"] ?? 0,
                "backdrop_style" => $broadcast["backdrop_style"] ?? "dimmed",
            ];
        }
    }
} catch (Exception $e) {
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
?>
