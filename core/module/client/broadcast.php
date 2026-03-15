<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

$table_name = "notifications_popup";
$current_page = $_REQUEST["page"] ?? '';

// Fetch broadcasts with priority sorting and date filtering
$next_broadcast = $conn->prepare("
    SELECT * FROM `$table_name` 
    WHERE expiry_date >= DATE(now()) 
    AND status = :status 
    AND (start_date IS NULL OR start_date <= NOW())
    ORDER BY 
        FIELD(priority, 'urgent', 'high', 'normal', 'low'),
        created_at DESC
");
$next_broadcast->execute(array("status" => 1));
$next_broadcast = $next_broadcast->fetchAll(PDO::FETCH_ASSOC);

$broadcastData = array();

if($current_page == "") {
    if(isset($_SESSION["neira_userlogin"]) && $_SESSION["neira_userlogin"] == true) {
        $current_page = "neworder";
    } else {
        $current_page = "login";
    }
}

foreach($next_broadcast as $broadcast) {
    $all_pages_json = $broadcast["allPages"];
    $pages = json_decode($all_pages_json, true);
    $show = false;
    
    // Check user targeting
    if($broadcast["isAllUser"] == 1 && isset($_SESSION["neira_userlogin"]) && $_SESSION["neira_userlogin"] == true) {
        $show = true;
    } elseif($broadcast["isAllUser"] == 0) {
        $show = true;
    } else {
        $show = false;
    }
    
    // Check page targeting
    if($broadcast["isAllPage"] == 1) {
        $show = true;
    } elseif(is_array($pages) && (in_array($current_page, $pages) || strpos($current_page, implode('', $pages)) !== false)) {
        $show = true;
    } else {
        $show = false;
    }
    
    // Set default action text if empty
    if(!$broadcast["action_text"]) {
        $broadcast["action_text"] = "OK";
    }
    
    if($show == true) {
        $broadcastData[] = array(
            "id" => $broadcast["id"],
            "BROADCAST_TITLE" => $broadcast["title"],
            "BROADCAST_DESCRIPTION" => $broadcast["description"],
            "BROADCAST_ICON" => $broadcast["icon"],
            "BROADCAST_URL" => $broadcast["action_link"],
            "BROADCAST_ACTION" => $broadcast["action_text"],
            "priority" => $broadcast["priority"] ?? 'normal',
            "display_duration" => $broadcast["display_duration"] ?? 0,
            "position" => $broadcast["position"] ?? 'center',
            "animation" => $broadcast["animation"] ?? 'fade',
            "sound_alert" => $broadcast["sound_alert"] ?? 0,
            "backdrop_style" => $broadcast["backdrop_style"] ?? 'dimmed'
        );
    }
}

echo json_encode($broadcastData);
exit();
?>
