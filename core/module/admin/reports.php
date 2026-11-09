<?php

$titleAdmin = "Reports";

if( empty($user["access"]["reports"]) || !$user["access"]["reports"] ):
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

    // Status Filter (Secured)
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        $orParts = [];
        $allowed = ['pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if (in_array($statu, $allowed)) {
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

    $query = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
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
        $allowed = ['pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if (in_array($statu, $allowed)) {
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
    $last_month_day = date('t', strtotime($first));
    $last  = $year . "-" . $month . "-" . $last_month_day . " 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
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
        $allowed = ['pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if (in_array($statu, $allowed)) {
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
    $last_month_day = date('t', strtotime($first));
    $last  = $year . "-" . $month . "-" . $last_month_day . " 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    $query1 = "SELECT SUM(order_profit) FROM orders WHERE order_create <= :last AND order_create >= :first AND order_api != '0'" . $where;
    $stmt1  = $conn->prepare($query1);
    $stmt1->execute($params);
    $row1   = $stmt1->fetch(PDO::FETCH_ASSOC);

    $query2 = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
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

    // S-ADM-02: internal credit ledger rows (payment_method <= 0: signup free balance,
    // bonuses, refunds) are not money received and must not count as income.
    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_method > 0 AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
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
    $last_month_day = date('t', strtotime($first));
    $last  = $year . "-" . $ay . "-" . $last_month_day . " 23:59:59";
    $params['first'] = $first;
    $params['last'] = $last;

    // S-ADM-02: exclude internal credit ledger rows (payment_method <= 0) from income.
    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_method > 0 AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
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
        $allowed = ['pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if (in_array($statu, $allowed)) {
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
        $allowed = ['pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
        if (in_array("cron", $extra["status"])) $orParts[] = "order_detail = 'cronpending'";
        if (in_array("fail", $extra["status"])) $orParts[] = "order_error != '-'";
        foreach ($extra["status"] as $statu) {
            if (in_array($statu, $allowed)) {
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
    $last_month_day = date('t', strtotime($first));
    $last  = $year . "-" . $month . "-" . $last_month_day . " 23:59:59";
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
    $year = (int)$_GET["year"];
    // Validate: must be within reasonable range
    $currentYear = (int)date("Y");
    if ($year < 2000 || $year > $currentYear + 1):
        $year = $currentYear;
    endif;
else:
    $year = date("Y");
endif;

// --- Extended Analytics Data Fetching ---

// Build shared filter WHERE clause from submitted POST filters
$filterWhere = "";
$filterParams = [];

$submittedServices = $_POST["services"] ?? [];
$submittedStatuses = $_POST["statuses"] ?? [];
$submittedUserFilter = $_POST["user_filter"] ?? [];
$submittedMethods = $_POST["methods"] ?? [];

// Replace YEAR() with date-range for index-friendly queries
$dateStart = $year . "-01-01 00:00:00";
$dateEnd   = $year . "-12-31 23:59:59";
$filterParams['date_start'] = $dateStart;
$filterParams['date_end']   = $dateEnd;

if (!empty($submittedServices) && is_array($submittedServices)) {
    $filterWhere .= " AND o.service_id IN (" . implode(',', array_map('intval', $submittedServices)) . ")";
}
if (!empty($submittedStatuses) && is_array($submittedStatuses)) {
    $allowed = ['pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
    $orParts = [];
    // Handle cron and fail same as the helpers do
    if (in_array("cron", $submittedStatuses)) $orParts[] = "order_detail = 'cronpending'";
    if (in_array("fail", $submittedStatuses)) $orParts[] = "order_error != '-'";
    foreach ($submittedStatuses as $statu) {
        if (in_array($statu, $allowed)) {
            $orParts[] = "order_status = '" . $statu . "'";
        }
    }
    if (!empty($orParts)) {
        $filterWhere .= " AND (" . implode(" OR ", $orParts) . ")";
    }
}
if (!empty($submittedUserFilter)) {
    if (is_array($submittedUserFilter)) {
        $filterWhere .= " AND o.client_id IN (" . implode(',', array_map('intval', $submittedUserFilter)) . ")";
    } else {
        $filterWhere .= " AND o.client_id = :user_filter";
        $filterParams['user_filter'] = (int)$submittedUserFilter;
    }
}

// Date-range predicate (used for orders queries)
$orderDateClause = "order_create >= :date_start AND order_create <= :date_end";

// 1. Top 5 Services by Order Volume (for Widget) - using JOIN to avoid N+1
$topServicesOrders = $conn->prepare("
    SELECT o.service_id, s.service_name, COUNT(*) as count
    FROM orders o
    LEFT JOIN services s ON o.service_id = s.service_id
    WHERE $orderDateClause $filterWhere
    GROUP BY o.service_id
    ORDER BY count DESC
    LIMIT 5
");
$topServicesOrders->execute($filterParams);
$topServicesOrders = $topServicesOrders->fetchAll(PDO::FETCH_ASSOC);

if(is_array($topServicesOrders)){
    foreach($topServicesOrders as &$item){
        $item = array_change_key_case($item, CASE_LOWER);
        if (empty($item['service_name'])) {
            $item['service_name'] = 'Deleted/Unknown Service';
        }
    }
} else {
    $topServicesOrders = [];
}

// 2. Order Status Distribution
$orderStatusDist = $conn->prepare("
    SELECT order_status, COUNT(*) as count
    FROM orders o
    WHERE $orderDateClause $filterWhere
    GROUP BY order_status
");
$orderStatusDist->execute($filterParams);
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

// 3. Payment Method Distribution - using JOIN to avoid N+1
// Build payment-specific filter (methods, user_filter)
$payFilterWhere = "";
$payFilterParams = ['date_start' => $dateStart, 'date_end' => $dateEnd];
if (!empty($submittedMethods) && is_array($submittedMethods)) {
    $payFilterWhere .= " AND p.payment_method IN (" . implode(',', array_map('intval', $submittedMethods)) . ")";
}
if (!empty($submittedUserFilter)) {
    if (is_array($submittedUserFilter)) {
        $payFilterWhere .= " AND p.client_id IN (" . implode(',', array_map('intval', $submittedUserFilter)) . ")";
    } else {
        $payFilterWhere .= " AND p.client_id = :user_filter";
        $payFilterParams['user_filter'] = (int)$submittedUserFilter;
    }
}
$paymentDist = $conn->prepare("
    SELECT p.payment_method, pm.method_name, SUM(p.payment_amount) as total
    FROM payments p
    LEFT JOIN payment_methods pm ON p.payment_method = pm.id
    WHERE p.payment_create_date >= :date_start AND p.payment_create_date <= :date_end
    AND p.payment_status = 3
    AND p.payment_method > 0
    $payFilterWhere
    GROUP BY p.payment_method
");
$paymentDist->execute($payFilterParams);
$paymentDist = $paymentDist->fetchAll(PDO::FETCH_ASSOC);

if(is_array($paymentDist)){
    foreach($paymentDist as &$pItem){
        $pItem = array_change_key_case($pItem, CASE_LOWER);
        if (empty($pItem['method_name'])) {
            $pItem['method_name'] = 'Method #'.$pItem['payment_method'];
        }
    }
} else {
    $paymentDist = [];
}

// 4. All Services Performance (for Table) - using JOIN to avoid N+1
$allServicesStats = $conn->prepare("
    SELECT o.service_id, s.service_name, COUNT(*) as count, SUM(o.order_charge) as total_earnings
    FROM orders o
    LEFT JOIN services s ON o.service_id = s.service_id
    WHERE $orderDateClause $filterWhere
    GROUP BY o.service_id
    ORDER BY total_earnings DESC
    LIMIT 200
");
$allServicesStats->execute($filterParams);
$allServicesStats = $allServicesStats->fetchAll(PDO::FETCH_ASSOC);
if(is_array($allServicesStats)){
    foreach($allServicesStats as &$item){
         $item = array_change_key_case($item, CASE_LOWER);
         if (empty($item['service_name'])) {
             $item['service_name'] = 'Unknown Service';
         }
    }
} else {
    $allServicesStats = [];
}

// 5. Top Users
$topUsers = $conn->prepare("
    SELECT o.client_id, c.username, COUNT(*) as order_count, SUM(o.order_charge) as total_spend
    FROM orders o
    LEFT JOIN clients c ON o.client_id = c.client_id
    WHERE $orderDateClause $filterWhere
    GROUP BY o.client_id
    ORDER BY total_spend DESC
    LIMIT 50
");
$topUsers->execute($filterParams);
$topUsers = $topUsers->fetchAll(PDO::FETCH_ASSOC);
if(is_array($topUsers)){
    foreach($topUsers as &$uItem){
         $uItem = array_change_key_case($uItem, CASE_LOWER);
    }
}

// 6. Provider Stats
$providerStats = $conn->prepare("
    SELECT sa.api_name, COUNT(o.order_id) as order_count, SUM(o.order_charge) as total_charge
    FROM orders o
    JOIN services s ON o.service_id = s.service_id
    JOIN service_api sa ON s.service_api = sa.id
    WHERE $orderDateClause $filterWhere
    GROUP BY sa.id
    ORDER BY total_charge DESC
");
$providerStats->execute($filterParams);
$providerStats = $providerStats->fetchAll(PDO::FETCH_ASSOC);
if(is_array($providerStats)){
    foreach($providerStats as &$pItem){
         $pItem = array_change_key_case($pItem, CASE_LOWER);
    }
}

// 7. Ticket Stats
// Ticket rows expose `lastupdate_time` (there is no `last_update` column in this schema).
try {
    $ticketStats = $conn->prepare("
        SELECT status, COUNT(*) as count
        FROM tickets
        WHERE YEAR(lastupdate_time) = :year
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
