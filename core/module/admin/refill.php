<?php

if ((empty($user["access"]["refill"]) || !$user["access"]["refill"]) && empty($user["access"]["admins"])):
    header("Location:" . site_url("admin"));
    exit();
endif;

// Initialize CSRF token
if (empty($_SESSION["csrf_token"])):
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
endif;
$csrf_token = $_SESSION["csrf_token"];

// Initialize safe defaults to avoid undefined warnings
$success      = 0;
$error        = 0;
$successText  = '';
$errorText    = '';
$referrer     = '';
$search_where = '';
$search_word  = '';
$status       = 'all';

 if( isset($_SESSION["client"], $_SESSION["client"]["data"]) && is_array($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
      $$key = $value;
    }
    unset($_SESSION["client"]);
  endif;

  if( route(2) && is_numeric(route(2)) ):
    $page = route(2);
  else:
    $page = 1;
  endif;

  $statusList = ["all", "pending", "awaiting", "refilling", "completed", "rejected", "error"];
  if( route(3) && in_array(route(3), $statusList) ):
    $status = route(3);
  endif;

  $where = " WHERE 1=1 ";
  $params = [];

  if( $status != "all" ):
    if( $status == "awaiting" ):
      $where .= " AND refill_status.refill_status = 'Pending' ";
    elseif( $status == "pending" ):
      $where .= " AND refill_status.refill_status = 'Pending' ";
    elseif( $status == "error" ):
      $where .= " AND refill_status.refill_status = 'Error' ";
    else:
      $where .= " AND refill_status.refill_status = :status ";
      $params[":status"] = ucfirst($status);
    endif;
  endif;

  if( isset($_GET["search_type"], $_GET["search"]) && $_GET["search"] ):
    $search_where = $_GET["search_type"];
    $search_word  = $_GET["search"];  // Already decoded by index.php (Task 1)
    $allowedSearchFields = ["refill_apiid", "refill_id", "order_id", "username"];
    if( !in_array($search_where, $allowedSearchFields, true) ):
        $search_where = "order_id";
    endif;
    if( $search_where == "refill_apiid" ):
      $where .= " AND refill_status.refill_apiid = :search ";
      $params[":search"] = $search_word;
    elseif( $search_where == "refill_id" ):
      if( preg_match('/^\d+$/', trim($search_word)) ):
        $where .= " AND refill_status.id = :search ";
        $params[":search"] = (int)trim($search_word);
      else:
        $where .= " AND 1=0 ";
      endif;
    elseif( $search_where == "order_id" ):
      // Support comma-separated IDs
      $rawIds = preg_split('/\s*,\s*/', trim($search_word), -1, PREG_SPLIT_NO_EMPTY);
      $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function($v){ return $v > 0; })));
      if( count($ids) > 0 ):
        $ph = [];
        foreach( $ids as $i => $v ):
          $k = ":rid_$i";
          $ph[] = $k;
          $params[$k] = $v;
        endforeach;
        $where .= " AND refill_status.order_id IN (" . implode(",", $ph) . ") ";
      else:
        $where .= " AND 1=0 ";
      endif;
    elseif( $search_where == "username" ):
      $where .= " AND clients.username LIKE :search ";
      $params[":search"] = "%".$search_word."%";
    endif;
  endif;

  $count = $conn->prepare("SELECT COUNT(refill_status.id) FROM refill_status INNER JOIN clients ON clients.client_id = refill_status.client_id $where");
  $count->execute($params);
  $count = $count->fetchColumn();

  $to             = 25;
  $pageCount      = ceil($count/$to);
  if( $page > $pageCount && $pageCount > 0 ): $page = 1; endif;
  $offset          = ($page-1)*$to;
  $paginationArr  = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];

  $refills = $conn->prepare("SELECT refill_status.*, clients.username, orders.service_id, orders.order_start, orders.order_quantity FROM refill_status INNER JOIN clients ON clients.client_id = refill_status.client_id LEFT JOIN orders ON orders.order_id = refill_status.order_id $where ORDER BY refill_status.id DESC LIMIT $offset, $to");
  $refills->execute($params);
  $refills = $refills->fetchAll(PDO::FETCH_ASSOC);

  $query_string = $_GET;
  unset($query_string["page"]);
  $search_link = !empty($query_string) ? "?" . http_build_query($query_string) : "";



// ── CSRF helper for mutation endpoints ──
$csrf_ok = function () use ($csrf_token): bool {
    $submitted = (string) ($_POST["csrf_token"] ?? "");
    return $submitted !== "" && hash_equals($csrf_token, $submitted);
};

// ── Allowed refill state transitions (current => [allowed next]) ──
$refillTransitions = [
    "Pending"   => ["Refilling", "Error", "Rejected"],
    "Refilling" => ["Completed", "Rejected", "Error"],
    "Error"     => ["Pending", "Refilling", "Completed", "Rejected"],
    "Completed" => [],
    "Rejected"  => [],
];

$isMutationRequest = route(2) === "multi-action" || array_key_exists(route(2), [
    "refill_Pending"   => true,
    "refill_Error"     => true,
    "refill_refilling" => true,
    "refill_complete"  => true,
    "refill_reject"    => true,
]);

if ($isMutationRequest):
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"):
        header("Location:" . site_url("admin/refill" . $search_link));
        exit();
    endif;

    if (!$csrf_ok()):
        $error = 1;
        $errorText = "Security token invalid or expired. Please reload and try again.";
    else:
        if (route(2) == "multi-action"):
            $orders = $_POST["order"] ?? [];
            $action = $_POST["bulkStatus"] ?? "";
            if (!empty($orders) && in_array($action, ["Pending", "Refilling", "Completed", "Rejected", "Error"], true)):
                $ids = array_map("intval", array_keys($orders));
                if ($ids):
                    $in = str_repeat('?,', count($ids) - 1) . '?';
                    $update = $conn->prepare("UPDATE refill_status SET refill_status=? WHERE id IN ($in)");
                    $update->execute(array_merge([$action], $ids));
                endif;
            endif;
            header("Location:" . site_url("admin/refill" . $search_link));
            exit();
        endif;

        $routes = [
            "refill_Pending"   => "Pending",
            "refill_Error"     => "Error",
            "refill_refilling" => "Refilling",
            "refill_complete"  => "Completed",
            "refill_reject"    => "Rejected",
        ];

        if (array_key_exists(route(2), $routes)):
            $id = (int) route(3);
            $newStatus = $routes[route(2)];

            // Fetch current status for transition validation
            $curStmt = $conn->prepare("SELECT refill_status FROM refill_status WHERE id = :id");
            $curStmt->execute(["id" => $id]);
            $curRow = $curStmt->fetch(PDO::FETCH_ASSOC);

            if ($curRow):
                $currentStatus = $curRow["refill_status"];
                $allowed = $refillTransitions[$currentStatus] ?? [];
                if (in_array($newStatus, $allowed, true) || $currentStatus === $newStatus):
                    $update = $conn->prepare("UPDATE refill_status SET refill_status=:status, status_updated=NOW() WHERE id=:id");
                    $update->execute(["status" => $newStatus, "id" => $id]);
                else:
                    $error = 1;
                    $errorText = "Invalid status transition: '" . htmlspecialchars($currentStatus) . "' cannot be changed to '" . htmlspecialchars($newStatus) . "'.";
                endif;
            else:
                $error = 1;
                $errorText = "Refill record not found.";
            endif;

            header("Location:" . site_url("admin/refill" . $search_link));
            exit();
        endif;
    endif;
endif;


 require admin_view('refill');