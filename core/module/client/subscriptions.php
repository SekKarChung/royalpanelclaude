<?php

$title .= $languageArray["subscriptions.title"];

if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  Header("Location:".site_url('logout'));
  exit();
}


if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
        exit();
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail'));
        exit();
    }
    endif;

    // --- State-changing actions: require POST + CSRF ---
    if (route(1) == "pause" || route(1) == "resume" || route(1) == "stop"):
      if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
          !isset($_POST['csrf_token']) ||
          !hash_equals($_SESSION['csrf_token'] ?? '', (string) $_POST['csrf_token'])) {
          Header("Location:" . site_url('subscriptions'));
          exit();
      }
      $order_id = route(2);

      if (route(1) == "pause"):
          // Only active subscriptions are pausable; expired must not be paused
          $row = $conn->prepare("SELECT orders.*, services.api_servicetype, services.service_api, service_api.api_url, service_api.api_key
                                  FROM orders
                                  LEFT JOIN services ON services.service_id = orders.service_id
                                  LEFT JOIN service_api ON service_api.id = services.service_api
                                  WHERE orders.order_id=:id && orders.client_id=:cid && orders.subscriptions_status=:status ");
          $row->execute(array("id" => $order_id, "cid" => $user["client_id"], "status" => "active"));
          if ($row->rowCount()):
              $row = $row->fetch(PDO::FETCH_ASSOC);

              // Pause is handled LOCALLY to stop cron processing.
              // Provider API seems to reject 'pause' action, so we won't send it to avoid errors.
              // Since our cron checks for 'active' status, setting local status to 'pause' effectively stops new orders.

              $update = $conn->prepare("UPDATE orders SET subscriptions_status=:status WHERE order_id=:id  ");
              $update->execute(array("id" => $order_id, "status" => "paused"));
              $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
              $insert = $insert->execute(array("c_id" => $user["client_id"], "action" => "Subscription is stopped #" . $row["order_id"], "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
              $_SESSION["data"]["success"] = 1;
              $_SESSION["data"]["successText"] = "Subscription paused successfully.";
          endif;
          Header("Location:" . site_url('subscriptions'));
          exit();
      elseif (route(1) == "resume"):
          $row = $conn->prepare("SELECT orders.*, services.api_servicetype, services.service_api, service_api.api_url, service_api.api_key
                                  FROM orders
                                  LEFT JOIN services ON services.service_id = orders.service_id
                                  LEFT JOIN service_api ON service_api.id = services.service_api
                                  WHERE orders.order_id=:id && orders.client_id=:cid && orders.subscriptions_status=:status ");
          $row->execute(array("id" => $order_id, "cid" => $user["client_id"], "status" => "paused"));
          if ($row->rowCount()):
              $row = $row->fetch(PDO::FETCH_ASSOC);

              $update = $conn->prepare("UPDATE orders SET subscriptions_status=:status WHERE order_id=:id  ");
              $update->execute(array("id" => $order_id, "status" => "active"));
              $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
              $insert = $insert->execute(array("c_id" => $user["client_id"], "action" => "Subscription is activated #" . $row["order_id"], "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
              $_SESSION["data"]["success"] = 1;
              $_SESSION["data"]["successText"] = "Subscription resumed successfully.";
          endif;
          Header("Location:" . site_url('subscriptions'));
          exit();
      elseif (route(1) == "stop"):
          $row = $conn->prepare("SELECT orders.*, services.api_servicetype, services.service_api, service_api.api_url, service_api.api_key
                                  FROM orders
                                  LEFT JOIN services ON services.service_id = orders.service_id
                                  LEFT JOIN service_api ON service_api.id = services.service_api
                                  WHERE orders.order_id=:id && orders.client_id=:cid && ( orders.subscriptions_status=:status || orders.subscriptions_status=:status2 ) ");
          $row->execute(array("id" => $order_id, "cid" => $user["client_id"], "status" => "paused", "status2" => "active"));
          if ($row->rowCount()):
              $row = $row->fetch(PDO::FETCH_ASSOC);

              // Send API request for Subscription reselling services
              $providerFailed = false;
              if ($row['api_servicetype'] === 'Subscription reselling' && !empty($row['api_orderid'])) {
                  $smmapi = new SmmApi();
                  $apiData = [
                      'key' => $row['api_key'],
                      'action' => 'cancel',
                      'orders' => $row['api_orderid']
                  ];
                  $response = $smmapi->action($apiData, $row['api_url']);
                  // Validate provider response before changing local status
                  if (is_object($response) && !empty($response->error)) {
                      $providerFailed = true;
                  } elseif (is_array($response) && !empty($response['error'])) {
                      $providerFailed = true;
                  }
              }

              if ($providerFailed) {
                  $_SESSION["data"]["error"] = 1;
                  $_SESSION["data"]["errorText"] = "Provider cancellation failed. Please try again or contact support.";
              } else {
                  $update = $conn->prepare("UPDATE orders SET subscriptions_status=:status WHERE order_id=:id  ");
                  $update->execute(array("id" => $order_id, "status" => "canceled"));
                  $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
                  $insert = $insert->execute(array("c_id" => $user["client_id"], "action" => "Subscription is canceled #" . $row["order_id"], "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
                  $_SESSION["data"]["success"] = 1;
                  $_SESSION["data"]["successText"] = "Subscription canceled successfully.";
              }
          endif;
          Header("Location:" . site_url('subscriptions'));
          exit();
      endif;
    endif;

  $status_list = ["all", "active", "completed", "canceled", "paused", "expired"];
  $search_statu = route(1);
  if (!route(1) || !in_array($search_statu, $status_list)):
      $search_statu = "all";
  endif;

  $page = (route(2) && ctype_digit((string) route(2)) && (int) route(2) >= 1) ? (int) route(2) : 1;

  $search_where = " && orders.client_id=:c_id && orders.dripfeed=:dripfeed && orders.subscriptions_type=:subs ";
  $search_params = ["c_id" => $user["client_id"], "dripfeed" => 1, "subs" => 2];

  if ($search_statu != "all"):
      $search_where .= " && orders.subscriptions_status=:status ";
      $search_params["status"] = $search_statu;
  endif;

  if (!empty($_GET["search"])):
      $search_where .= " && ( orders.order_url LIKE :search || orders.order_id LIKE :search_id ) ";
      $search_params["search"] = "%" . $_GET["search"] . "%";
      $search_params["search_id"] = "%" . $_GET["search"] . "%";
  endif;

  $to = 25;
  $count = $conn->prepare("SELECT COUNT(*) FROM orders WHERE 1=1 $search_where ");
  $count->execute($search_params);
  $count = $count->fetchColumn();

  $pageCount = ceil($count / $to);
  if ($page > $pageCount):
      $page = 1;
  endif;
  $where = ($page * $to) - $to;
  $paginationArr = ["count" => $pageCount, "current" => $page, "next" => $page + 1, "previous" => $page - 1];

  $orders = $conn->prepare("SELECT orders.*, COALESCE(services.service_name, CONCAT('Service #', orders.service_id)) AS service_name FROM orders LEFT JOIN services ON services.service_id = orders.service_id WHERE 1=1 $search_where ORDER BY orders.order_id DESC LIMIT $where,$to ");
  $orders->execute($search_params);
  $orders = $orders->fetchAll(PDO::FETCH_ASSOC);

  // Fetch log counts for all displayed subscriptions in one query
  $orderIds = array_column($orders, 'order_id');
  $logCountsByOrder = [];
  if (!empty($orderIds)) {
      $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
      $logCountsStmt = $conn->prepare("
          SELECT
              subscription_id,
              SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) as old_count,
              SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) as new_count,
              COUNT(*) as total
          FROM subscription_logs
          WHERE subscription_id IN ($placeholders)
          GROUP BY subscription_id
      ");
      $logCountsStmt->execute($orderIds);
      $logRows = $logCountsStmt->fetchAll(PDO::FETCH_ASSOC);
      foreach ($logRows as $row) {
          $logCountsByOrder[(int) $row['subscription_id']] = $row;
      }
  }

  $ordersList = [];
  foreach ($orders as $order) {
      $o["id"] = $order["order_id"];
      $o["date"] = date("d.m.Y H:i", strtotime($order["order_create"]));
      $o["date_iso"] = date("Y-m-d H:i:s", strtotime($order["order_create"]));
      $o["date_created"] = date("d.m.Y H:i", strtotime($order["order_create"]));
      $o["date_updated"] = date("d.m.Y H:i", strtotime($order["last_check"]));
      $o["date_expiry"] = date("d.m.Y H:i", strtotime($order["subscriptions_expiry"]));
      if ($o["date_expiry"] == "01.01.1970 00:00"):
          $o["date_expiry"] = "";
      endif;
      $o["link"] = $order["order_url"];
      $o["service"] = $order["service_name"];
      $o["posts"] = $order["subscriptions_posts"];
      $o["old_posts"] = $order["subscriptions_old_posts"];
      $o["current_count"] = $order["subscriptions_delivery"];

      // Use pre-fetched log counts from grouped query
      $logCounts = $logCountsByOrder[(int) $order['order_id']] ?? [];
      $o["count_old"] = (int)($logCounts['old_count'] ?? 0);
      $o["count_new"] = (int)($logCounts['new_count'] ?? 0);
      $o["current_count"] = (int)($logCounts['total'] ?? 0);
      $o["child_orders_old"] = [];
      $o["child_orders_new"] = [];
      $o["quantity_min"] = $order["subscriptions_min"];
      $o["quantity_max"] = $order["subscriptions_max"];
      $o["delay"] = ($order["subscriptions_delay"] / 60);
      if ($o["delay"] == 0):
          $o["delay"] = "No delay";
      endif;
      $o["status_name"] = subscriptionstatutoTR($order["subscriptions_status"]);
      $o["status"] = $order["subscriptions_status"];
      array_push($ordersList, $o);
  }
