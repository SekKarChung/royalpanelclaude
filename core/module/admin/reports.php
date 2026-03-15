<?php

$titleAdmin = "Reports";

if( $user["access"]["reports"] != 1  ):
    header("Location:".site_url("admin"));
    exit();
endif;

if( isset($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

// --- Helper Functions for Reports (Scoped to this module to avoid core modification) ---

function reportDayCharge($day, $ay, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];
    
    // Status Filter
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        $orParts = [];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $orParts[] = "order_status = '" . $statu . "'";
            }
        }
        if(!empty($orParts)) $where .= implode(" OR ", $orParts);
        else $where .= "1=1"; 
        $where .= ")";
    }
    
    // Service Filter
    if (!empty($extra["services"]) && is_array($extra["services"])) {
        $where .= " AND service_id IN (" . implode(',', array_map('intval', $extra["services"])) . ")";
    }

    // User Filter
    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
            $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
            $where .= " AND client_id = :client_id";
            $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $ay . "-" . $day . " 00:00:00";
    $last  = $year . "-" . $ay . "-" . $day . " 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1'" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute($params);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    return number_format($row["SUM(order_charge)"] ?? 0, 2, ".", ",");
}

function reportMonthCharge($month, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];

    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        $orParts = [];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $orParts[] = "order_status = '" . $statu . "'";
            }
        }
        if(!empty($orParts)) $where .= implode(" OR ", $orParts);
        else $where .= "1=1";
        $where .= ")";
    }

    if (!empty($extra["services"]) && is_array($extra["services"])) {
        $where .= " AND service_id IN (" . implode(',', array_map('intval', $extra["services"])) . ")";
    }

    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
             $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
             $where .= " AND client_id = :client_id";
             $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $month . "-1 00:00:00";
    $last  = $year . "-" . $month . "-31 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1'" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute($params);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    return number_format($row["SUM(order_charge)"] ?? 0, 2, ".", ",");
}

function reportMonthChargeNet($month, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];

    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        $orParts = [];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $orParts[] = "order_status = '" . $statu . "'";
            }
        }
        if(!empty($orParts)) $where .= implode(" OR ", $orParts);
        else $where .= "1=1";
        $where .= ")";
    }

    if (!empty($extra["services"]) && is_array($extra["services"])) {
        $where .= " AND service_id IN (" . implode(',', array_map('intval', $extra["services"])) . ")";
    }

    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
             $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
             $where .= " AND client_id = :client_id";
             $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $month . "-1 00:00:00";
    $last  = $year . "-" . $month . "-31 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query1 = "SELECT SUM(order_profit) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1' AND order_api != '0'" . $where;
    $stmt1  = $conn->prepare($query1);
    $stmt1->execute($params);
    $row1   = $stmt1->fetch(PDO::FETCH_ASSOC);

    $query2 = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1'" . $where;
    $stmt2  = $conn->prepare($query2);
    $stmt2->execute($params);
    $row2   = $stmt2->fetch(PDO::FETCH_ASSOC);

    $charge = ($row2["SUM(order_charge)"] ?? 0) - ($row1["SUM(order_profit)"] ?? 0);
    return number_format($charge, 2, ".", ",");
}

function reportDayPayments($day, $ay, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];

    if (!empty($extra["methods"]) && is_array($extra["methods"])) {
        $where .= " AND payment_method IN (" . implode(',', array_map('intval', $extra["methods"])) . ")";
    }

    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
             $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
             $where .= " AND client_id = :client_id";
             $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $ay . "-" . $day . " 00:00:00";
    $last  = $year . "-" . $ay . "-" . $day . " 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute($params);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    return number_format($row["SUM(payment_amount)"] ?? 0, 2, ".", ",");
}

function reportMonthPayments($ay, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];

    if (!empty($extra["methods"]) && is_array($extra["methods"])) {
        $where .= " AND payment_method IN (" . implode(',', array_map('intval', $extra["methods"])) . ")";
    }

    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
             $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
             $where .= " AND client_id = :client_id";
             $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $ay . "-1 00:00:00";
    $last  = $year . "-" . $ay . "-31 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute($params);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    return number_format($row["SUM(payment_amount)"] ?? 0, 2, ".", ",");
}

function reportDayOrders($day, $month, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];

    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        $orParts = [];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $orParts[] = "order_status = '" . $statu . "'";
            }
        }
        if(!empty($orParts)) $where .= implode(" OR ", $orParts);
        else $where .= "1=1";
        $where .= ")";
    }

    if (!empty($extra["services"]) && is_array($extra["services"])) {
        $where .= " AND service_id IN (" . implode(',', array_map('intval', $extra["services"])) . ")";
    }

    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
             $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
             $where .= " AND client_id = :client_id";
             $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $month . "-" . $day . " 00:00:00";
    $last  = $year . "-" . $month . "-" . $day . " 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT count(*) as cnt FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function reportMonthOrders($month, $year, $extra = null) {
    global $conn;
    $where = "";
    $params = [];

    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        $orParts = [];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $orParts[] = "order_status = '" . $statu . "'";
            }
        }
        if(!empty($orParts)) $where .= implode(" OR ", $orParts);
        else $where .= "1=1";
        $where .= ")";
    }

    if (!empty($extra["services"]) && is_array($extra["services"])) {
        $where .= " AND service_id IN (" . implode(',', array_map('intval', $extra["services"])) . ")";
    }

    if (!empty($extra["user_filter"])) {
        if(is_array($extra["user_filter"])){
             $where .= " AND client_id IN (" . implode(',', array_map('intval', $extra["user_filter"])) . ")";
        } else {
             $where .= " AND client_id = :client_id";
             $params['client_id'] = $extra["user_filter"];
        }
    }

    $first = $year . "-" . $month . "-1 00:00:00";
    $last  = $year . "-" . $month . "-31 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT count(*) as cnt FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}


// --- Main Controller Logic ---

// Fetch Services for Filter
$services       = $conn->prepare("SELECT * FROM services RIGHT JOIN categories ON categories.category_id = services.category_id LEFT JOIN service_api ON service_api.id = services.service_api ORDER BY categories.category_line,services.service_line ASC ");
$services       -> execute(array());
$services       = $services->fetchAll(PDO::FETCH_ASSOC);
$serviceList    = array_group_by($services, 'category_name');

// Fetch Payment Methods for Filter
$methods  = $conn->prepare("SELECT * FROM payment_methods");
$methods->execute(array());
$methods  = $methods->fetchAll(PDO::FETCH_ASSOC);

// Fetch All Users for Filter (Optimized for Dropdown)
$allUsers = $conn->query("SELECT client_id, username FROM clients ORDER BY username ASC")->fetchAll(PDO::FETCH_ASSOC);

// Determine Action
if( !route(2) ):
    $action = "profit";
else:
    $action = route(2);
endif;

// Fetch Years for Filter
if( $action == "payments" ):
    $years    = $conn->query("SELECT payment_create_date FROM payments GROUP BY YEAR(payment_create_date) ORDER BY YEAR(payment_create_date) ASC")->fetchAll(PDO::FETCH_ASSOC);
    $yearKey = "payment_create_date";
else:
    $years    = $conn->query("SELECT order_create FROM orders GROUP BY YEAR(order_create) ORDER BY YEAR(order_create) ASC")->fetchAll(PDO::FETCH_ASSOC);
    $yearKey = "order_create";
endif;

$yearList = []; $i=0;
foreach ($years as $key) {
    $yearList[$i] = date("Y",strtotime($key[$yearKey]));
    $i+=1;
}

if( count($yearList) == 0 ): $yearList[0] = date("Y"); endif;

if( isset($_GET["year"]) ):
    $year = $_GET["year"];
else:
    $year = date("Y");
endif;

// --- Extended Analytics Data Fetching ---

// 1. Top 5 Services by Order Volume (for Widget)
$topServicesOrders = $conn->prepare("SELECT service_id, COUNT(*) as count FROM orders WHERE YEAR(order_create) = :year GROUP BY service_id ORDER BY count DESC LIMIT 5");
$topServicesOrders->execute(['year' => $year]);
$topServicesOrders = $topServicesOrders->fetchAll(PDO::FETCH_ASSOC);

if(is_array($topServicesOrders)){
    foreach($topServicesOrders as &$item){
        // Normalize keys to lowercase to handle PDO case sensitivity issues
        $item = array_change_key_case($item, CASE_LOWER);
        
        $s = $conn->prepare("SELECT service_name FROM services WHERE service_id=:id");
        $s->execute(['id'=>$item['service_id']]);
        $sName = $s->fetch(PDO::FETCH_ASSOC);
        $item['service_name'] = $sName ? $sName['service_name'] : 'Deleted/Unknown Service';
    }
} else {
    $topServicesOrders = [];
}

// 2. Order Status Distribution
$orderStatusDist = $conn->prepare("SELECT order_status, COUNT(*) as count FROM orders WHERE YEAR(order_create) = :year GROUP BY order_status");
$orderStatusDist->execute(['year' => $year]);
$orderStatusDist = $orderStatusDist->fetchAll(PDO::FETCH_ASSOC);
// Map status keys to readable English
$statusMap = [
    'pending' => 'Pending',
    'inprogress' => 'In Progress',
    'completed' => 'Completed',
    'partial' => 'Partial',
    'processing' => 'Processing',
    'canceled' => 'Canceled',
    'fail' => 'Failed'
];

if(is_array($orderStatusDist)){
    foreach($orderStatusDist as &$sItem){
         $sItem = array_change_key_case($sItem, CASE_LOWER);
         $sItem['label'] = isset($statusMap[$sItem['order_status']]) ? $statusMap[$sItem['order_status']] : ucfirst($sItem['order_status']);
    }
} else {
    $orderStatusDist = [];
}

// 3. Payment Method Distribution
$paymentDist = $conn->prepare("SELECT payment_method, SUM(payment_amount) as total FROM payments WHERE YEAR(payment_create_date) = :year AND payment_status=3 GROUP BY payment_method");
$paymentDist->execute(['year' => $year]);
$paymentDist = $paymentDist->fetchAll(PDO::FETCH_ASSOC);

if(is_array($paymentDist)){
    foreach($paymentDist as &$pItem){
        $pItem = array_change_key_case($pItem, CASE_LOWER);
        $p = $conn->prepare("SELECT method_name FROM payment_methods WHERE id=:id");
        $p->execute(['id'=>$pItem['payment_method']]);
        $pName = $p->fetch(PDO::FETCH_ASSOC);
        $pItem['method_name'] = $pName ? $pName['method_name'] : 'Method #'.$pItem['payment_method'];
    }
} else {
    $paymentDist = [];
}

// 4. All Services Performance (for Table)
$allServicesStats = $conn->prepare("
    SELECT service_id, COUNT(*) as count, SUM(order_charge) as total_earnings 
    FROM orders 
    WHERE YEAR(order_create) = :year 
    GROUP BY service_id 
    ORDER BY total_earnings DESC 
    LIMIT 200
");
$allServicesStats->execute(['year' => $year]);
$allServicesStats = $allServicesStats->fetchAll(PDO::FETCH_ASSOC);
if(is_array($allServicesStats)){
    foreach($allServicesStats as &$item){
         $item = array_change_key_case($item, CASE_LOWER);
         $s = $conn->prepare("SELECT service_name FROM services WHERE service_id=:id");
         $s->execute(['id'=>$item['service_id']]);
         $sName = $s->fetch(PDO::FETCH_ASSOC);
         $item['service_name'] = $sName ? $sName['service_name'] : 'Unknown Service';
    }
} else {
    $allServicesStats = [];
}

// 5. Top Users
$topUsers = $conn->prepare("
    SELECT o.client_id, c.username, COUNT(*) as order_count, SUM(o.order_charge) as total_spend 
    FROM orders o 
    LEFT JOIN clients c ON o.client_id = c.client_id 
    WHERE YEAR(o.order_create) = :year 
    GROUP BY o.client_id 
    ORDER BY total_spend DESC 
    LIMIT 50
");
$topUsers->execute(['year' => $year]);
$topUsers = $topUsers->fetchAll(PDO::FETCH_ASSOC);
if(is_array($topUsers)){
    foreach($topUsers as &$uItem){
         $uItem = array_change_key_case($uItem, CASE_LOWER);
    }
}

// 6. Provider Stats
// Only if service_api exists in services table
$providerStats = $conn->prepare("
    SELECT sa.api_name, COUNT(o.order_id) as order_count, SUM(o.order_charge) as total_charge
    FROM orders o 
    JOIN services s ON o.service_id = s.service_id
    JOIN service_api sa ON s.service_api = sa.id
    WHERE YEAR(o.order_create) = :year
    GROUP BY sa.id
    ORDER BY total_charge DESC
");
$providerStats->execute(['year' => $year]);
$providerStats = $providerStats->fetchAll(PDO::FETCH_ASSOC);
if(is_array($providerStats)){
    foreach($providerStats as &$pItem){
         $pItem = array_change_key_case($pItem, CASE_LOWER);
    }
}

// 7. Ticket Stats
// Using created_at if available, otherwise last_update, otherwise no filter (safe fallback)
try {
    // Check if column exists (or just try query)
    // 'last_update' is standard in this panel for tickets
    $ticketStats = $conn->prepare("
        SELECT status, COUNT(*) as count 
        FROM tickets 
        WHERE YEAR(last_update) = :year 
        GROUP BY status
    ");
    $ticketStats->execute(['year' => $year]);
    $ticketStats = $ticketStats->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    // Fallback: Show all tickets grouped by status
    $ticketStats = $conn->query("SELECT status, COUNT(*) as count FROM tickets GROUP BY status")->fetchAll(PDO::FETCH_ASSOC);
}

if(is_array($ticketStats)){
    foreach($ticketStats as &$tItem){
        $tItem = array_change_key_case($tItem, CASE_LOWER);
        $tItem['label'] = ucfirst($tItem['status']);
    }
} else {
    $ticketStats = [];
}

require admin_view('reports');
