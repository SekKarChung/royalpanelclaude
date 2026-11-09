<?php

  if( empty($user["access"]["dripfeed"]) || !$user["access"]["dripfeed"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  // Initialize variables to prevent undefined variable warnings
  $success      = 0;
  $error        = 0;
  $successText  = '';
  $errorText    = '';
  $search_word  = '';
  $search_where = '';
  $search_link  = '';
  $search       = '';
  $count        = 0;

  if( isset($_SESSION["client"], $_SESSION["client"]["data"]) && is_array($_SESSION["client"]["data"]) ):
    $allowed_keys = ['success', 'error', 'successText', 'errorText'];
    foreach ($allowed_keys as $akey) {
      if( isset($_SESSION["client"]["data"][$akey]) ) {
        $$akey = $_SESSION["client"]["data"][$akey];
      }
    }
    unset($_SESSION["client"]);
  endif;

    if( route(2) && is_numeric(route(2)) ):
      $page = route(2);
    else:
      $page = 1;
    endif;

$titleAdmin = "Drip-feed";

    $statusList = ["all","active","paused","completed","canceled","expired","limit"];
    if( route(3) && in_array(route(3),$statusList) ):
      $status   = route(3);
    elseif( !route(3) || !in_array(route(3),$statusList) ):
      $status   = "all";
    endif;

    if( isset($_GET["search_type"], $_GET["search"]) && $_GET["search_type"] == "username" && $_GET["search"] ):
      $search_where = $_GET["search_type"];
      $search_word  = urldecode($_GET["search"]);
      $clients      = $conn->prepare("SELECT client_id FROM clients WHERE username LIKE :search");
      $clients     -> execute(['search' => "%$search_word%"]);
      $clients      = $clients->fetchAll(PDO::FETCH_ASSOC);
      if( empty($clients) ):
        $count  = 0;
        $search = "WHERE 1=0 ";
      else:
        $clientIds = array_column($clients, 'client_id');
        $id = "(" . implode(",", array_map('intval', $clientIds)) . ")";
        $search       = " orders.client_id IN ".$id;
        $count        = $conn->prepare("SELECT COUNT(order_id) FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE {$search} && orders.dripfeed='2' && orders.subscriptions_type='1' ");
        $count        -> execute(array());
        $count        = $count->fetchColumn();
        $search       = "WHERE {$search} && orders.dripfeed='2' && orders.subscriptions_type='1' ";
      endif;
      $search_link  = "?search=".urlencode($search_word)."&search_type=".urlencode($search_where);
    elseif( isset($_GET["search_type"], $_GET["search"]) && $_GET["search_type"] == "order_id" && $_GET["search"] ):
      $search_where = $_GET["search_type"];
      $search_word  = $_GET["search"];  // Already decoded by index.php (Task 1)
      // Support comma-separated IDs
      $rawIds = preg_split('/\s*,\s*/', trim($search_word), -1, PREG_SPLIT_NO_EMPTY);
      $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function($v){ return $v > 0; })));
      if( count($ids) > 0 ):
        $ph = [];
        $dripfeedSearchParams = [];
        foreach( $ids as $i => $v ):
          $k = ":dfoid_$i";
          $ph[] = $k;
          $dripfeedSearchParams[$k] = $v;
        endforeach;
        $inClause = implode(",", $ph);
        $count        = $conn->prepare("SELECT COUNT(order_id) FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id IN ($inClause) AND orders.dripfeed='2' AND orders.subscriptions_type='1' ");
        $count        -> execute($dripfeedSearchParams);
        $count        = $count->fetchColumn();
        $search       = "WHERE orders.order_id IN ($inClause) AND orders.dripfeed='2' AND orders.subscriptions_type='1' ";
      else:
        $count = 0;
        $search = "WHERE 1=0 ";
        $dripfeedSearchParams = [];
      endif;
      $search_link  = "?search=".urlencode($search_word)."&search_type=".urlencode($search_where);
    elseif( isset($_GET["search_type"], $_GET["search"]) && $_GET["search_type"] == "order_url" && $_GET["search"] ):
      $search_where = $_GET["search_type"];
      $search_word  = $_GET["search"];  // Already decoded by index.php (Task 1)
      $count        = $conn->prepare("SELECT COUNT(order_id) FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_url LIKE :search && orders.dripfeed='2' && orders.subscriptions_type='1' ");
      $count        -> execute(['search' => "%$search_word%"]);
      $count        = $count->fetchColumn();
      $search       = "WHERE orders.order_url LIKE :search  && orders.dripfeed='2' && orders.subscriptions_type='1' ";
      $search_link  = "?search=".urlencode($search_word)."&search_type=".urlencode($search_where);
    elseif( $status != "all" ):
      $count          = $conn->prepare("SELECT COUNT(order_id) FROM orders WHERE dripfeed_status=:status && dripfeed=:dripfeed && subscriptions_type=:sub ");
      $count        ->execute(array("dripfeed"=>2,"sub"=>1,"status"=>$status));
      $count          = $count->fetchColumn();
      $search         = "WHERE orders.dripfeed_status=:dripfeed_status && orders.dripfeed='2' && orders.subscriptions_type='1' ";
    elseif( $status == "all" ):
      $count          = $conn->prepare("SELECT COUNT(order_id) FROM orders WHERE dripfeed=:dripfeed && subscriptions_type=:sub ");
      $count        ->execute(array("dripfeed"=>2,"sub"=>1));
      $count          = $count->fetchColumn();
      $search         = "WHERE orders.dripfeed='2' && orders.subscriptions_type='1' ";
    endif;
    $to             = 50;
    $pageCount      = ceil($count/$to); if( $page > $pageCount ): $page = 1; endif;
    $where          = ($page*$to)-$to;
    $paginationArr  = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];
    $orders         = $conn->prepare("SELECT * FROM orders INNER JOIN clients ON clients.client_id=orders.client_id LEFT JOIN services ON services.service_id=orders.service_id $search ORDER BY orders.order_id DESC LIMIT $where,$to ");
    $search_params  = array();
    if( isset($_GET["search_type"], $_GET["search"]) && $_GET["search_type"] == "order_url" && $_GET["search"] ):
      $search_params["search"] = "%".$_GET["search"]."%";
    elseif( isset($dripfeedSearchParams) && is_array($dripfeedSearchParams) ):
      $search_params = array_merge($search_params, $dripfeedSearchParams);
    endif;
    if( $status != "all" && !isset($_GET["search"]) ):
      $search_params["dripfeed_status"] = $status;
    endif;
    $orders         -> execute($search_params);
    $orders         = $orders->fetchAll(PDO::FETCH_ASSOC);
    function orderStatu($statu){

      switch ($statu) {
        case 'active':
          $statu  = "Active";
        break;
        case 'completed':
          $statu  = "Completed";
        break;
        case 'canceled':
          $statu  = "Cancel";
        break;
      }

      return $statu;
    }



  if( route(2) ==  "dripfeed_canceled" || route(2) ==  "dripfeed_completed" ):
    // S-ADM-01: this action refunds client balance, so it must be a CSRF-protected POST.
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
        || empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
      header("Location:" . site_url("admin/dripfeeds"));
      exit();
    }
    $id = (int) route(3);
    $status_to_set = (route(2) == "dripfeed_canceled") ? "canceled" : "completed";
    if( $id <= 0 ):
      header("Location:".site_url("admin/dripfeeds"));
      exit();
    endif;

    // S-ADM-01: lock the row and verify it is still active inside the transaction,
    // so two concurrent requests cannot both refund the same remaining runs.
    $conn->beginTransaction();
    $orderStmt = $conn->prepare(
        "SELECT * FROM orders WHERE order_id = :id AND dripfeed_status = 'active' FOR UPDATE"
    );
    $orderStmt->execute(["id" => $id]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if( !$order || (int)$order["dripfeed_runs"] === 0 ):
      $conn->rollBack();
      header("Location:".site_url("admin/dripfeeds"));
      exit();
    endif;

    $remaining_runs = (int)$order["dripfeed_runs"] - (int)$order["dripfeed_delivery"];
    $per_run_price  = (float)$order["dripfeed_totalcharges"] / (float)$order["dripfeed_runs"];
    $refund_amount  = $per_run_price * $remaining_runs;

    $update = $conn->prepare(
        "UPDATE orders SET dripfeed_status=:status
          WHERE order_id=:id AND dripfeed_status='active'"
    );
    $update->execute(["status" => $status_to_set, "id" => $id]);
    if( $update->rowCount() !== 1 ):
      $conn->rollBack();
      header("Location:".site_url("admin/dripfeeds"));
      exit();
    endif;

    if ($refund_amount > 0) {
        $update2= $conn->prepare("UPDATE clients SET balance=balance+:refund1, spent=spent-:refund2 WHERE client_id=:id ");
        $update2->execute(array("id"=>$order["client_id"],"refund1"=>$refund_amount,"refund2"=>$refund_amount));
    }

    $conn->prepare("INSERT INTO client_report (client_id, action, report_ip, report_date) VALUES (:c,:a,:ip,NOW())")
         ->execute(array(
             "c"  => $order["client_id"],
             "a"  => "Dripfeed #" . $id . " " . $status_to_set . "; refund " . $refund_amount,
             "ip" => GetIP(),
         ));

    $conn->commit();
    $_SESSION["client"]["data"]["success"] = 1;
    $_SESSION["client"]["data"]["successText"] = "Order status updated successfully.";
    header("Location:".site_url("admin/dripfeeds"));
    exit();

  elseif( route(2) == "multi-action" ):
    // S-ADM-01: replace the loose token comparison with the standard POST + hash_equals guard.
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
        || empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
       header("Location:".site_url("admin/dripfeeds"));
       exit();
    }
    $orders   = (isset($_POST["order"]) && is_array($_POST["order"])) ? $_POST["order"] : array();
    $action   = (string) ($_POST["bulkStatus"] ?? "");
    if( $action == "canceled" || $action == "completed" ):
      $status_to_set = $action;
      if (!empty($orders)):
        foreach ($orders as $id => $value):
          $id = (int) $id;
          if( $id <= 0 ) continue;
          // S-ADM-01: same lock/guard as the single-order path to prevent double refunds.
          $conn->beginTransaction();
          $order  = $conn->prepare("SELECT * FROM orders WHERE order_id=:id AND dripfeed_status='active' FOR UPDATE");
          $order ->execute(array("id"=>$id));
          $order  = $order->fetch(PDO::FETCH_ASSOC);
          if( !$order || (int)$order["dripfeed_runs"] === 0 ):
            $conn->rollBack();
            continue;
          endif;

          $remaining_runs = (int)$order["dripfeed_runs"] - (int)$order["dripfeed_delivery"];
          $per_run_price  = (float)$order["dripfeed_totalcharges"] / (float)$order["dripfeed_runs"];
          $refund_amount  = $per_run_price * $remaining_runs;

          $update = $conn->prepare("UPDATE orders SET dripfeed_status=:status WHERE order_id=:id AND dripfeed_status='active'");
          $update->execute(array("status"=>$status_to_set,"id"=>$id));
          if( $update->rowCount() !== 1 ):
            $conn->rollBack();
            continue;
          endif;

          if ($refund_amount > 0) {
              $update2= $conn->prepare("UPDATE clients SET balance=balance+:refund1, spent=spent-:refund2 WHERE client_id=:id ");
              $update2->execute(array("id"=>$order["client_id"],"refund1"=>$refund_amount,"refund2"=>$refund_amount));
          }

          $conn->prepare("INSERT INTO client_report (client_id, action, report_ip, report_date) VALUES (:c,:a,:ip,NOW())")
               ->execute(array(
                   "c"  => $order["client_id"],
                   "a"  => "Dripfeed #" . $id . " " . $status_to_set . " (bulk); refund " . $refund_amount,
                   "ip" => GetIP(),
               ));

          $conn->commit();
        endforeach;
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Bulk action completed successfully.";
      endif;
    endif;
    header("Location:".site_url("admin/dripfeeds"));
    exit();
  endif;

  require admin_view('dripfeeds');
