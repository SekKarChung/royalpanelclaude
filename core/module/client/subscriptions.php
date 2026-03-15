<?php

$title .= $languageArray["subscriptions.title"];

if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  Header("Location:".site_url('logout'));
}


if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail')); 
    }
    endif;

    if (route(1) == "pause"):
      $order_id = route(2);
      $row = $conn->prepare("SELECT orders.*, services.api_servicetype, services.service_api, service_api.api_url, service_api.api_key 
                              FROM orders 
                              INNER JOIN services ON services.service_id = orders.service_id
                              INNER JOIN service_api ON service_api.id = services.service_api
                              WHERE orders.order_id=:id && orders.client_id=:cid && ( orders.subscriptions_status=:status || orders.subscriptions_status=:status2 ) ");
      $row->execute(array("id" => $order_id, "cid" => $user["client_id"], "status" => "active", "status2" => "expired"));
      if ($row->rowCount()):
          $row = $row->fetch(PDO::FETCH_ASSOC);
          
          // Pause is handled LOCALLY to stop cron processing.
          // Provider API seems to reject 'pause' action, so we won't send it to avoid errors.
          // Since our cron checks for 'active' status, setting local status to 'pause' effectively stops new orders.
          
          /* API Call Disabled for Pause
          if ($row['api_servicetype'] === 'Subscription reselling' && !empty($row['api_orderid'])) {
               // API calls for pause failing with "Incorrect request"
          }
          */
          
          $update = $conn->prepare("UPDATE orders SET subscriptions_status=:status WHERE order_id=:id  ");
          $update->execute(array("id" => $order_id, "status" => "paused"));
          $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
          $insert = $insert->execute(array("c_id" => $user["client_id"], "action" => "Subscription is stopped #" . $row["order_id"], "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
      endif;
      Header("Location:" . site_url('subscriptions'));
      exit();
  elseif (route(1) == "resume"):
      $order_id = route(2);
      $row = $conn->prepare("SELECT orders.*, services.api_servicetype, services.service_api, service_api.api_url, service_api.api_key 
                              FROM orders 
                              INNER JOIN services ON services.service_id = orders.service_id
                              INNER JOIN service_api ON service_api.id = services.service_api
                              WHERE orders.order_id=:id && orders.client_id=:cid && orders.subscriptions_status=:status ");
      $row->execute(array("id" => $order_id, "cid" => $user["client_id"], "status" => "paused"));
      if ($row->rowCount()):
          $row = $row->fetch(PDO::FETCH_ASSOC);
          
          // Resume handled LOCALLY.
          /*
          if ($row['api_servicetype'] === 'Subscription reselling' && !empty($row['api_orderid'])) {
              // API Resuming disabled as Pause is local-only
          }
          */
          
          $update = $conn->prepare("UPDATE orders SET subscriptions_status=:status WHERE order_id=:id  ");
          $update->execute(array("id" => $order_id, "status" => "active"));
          $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
          $insert = $insert->execute(array("c_id" => $user["client_id"], "action" => "Subscription is activated #" . $row["order_id"], "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
      endif;
      Header("Location:" . site_url('subscriptions'));
      exit();
  elseif (route(1) == "stop"):
      $order_id = route(2);
      $row = $conn->prepare("SELECT orders.*, services.api_servicetype, services.service_api, service_api.api_url, service_api.api_key 
                              FROM orders 
                              INNER JOIN services ON services.service_id = orders.service_id
                              INNER JOIN service_api ON service_api.id = services.service_api
                              WHERE orders.order_id=:id && orders.client_id=:cid && ( orders.subscriptions_status=:status || orders.subscriptions_status=:status2 ) ");
      $row->execute(array("id" => $order_id, "cid" => $user["client_id"], "status" => "paused", "status2" => "active"));
      if ($row->rowCount()):
          $row = $row->fetch(PDO::FETCH_ASSOC);
          
          // Send API request for Subscription reselling services
          if ($row['api_servicetype'] === 'Subscription reselling' && !empty($row['api_orderid'])) {
              $smmapi = new SmmApi();
              // Use flat 'cancel' action which is standard/confirmed
              $apiData = [
                  'key' => $row['api_key'],
                  'action' => 'cancel', 
                  'orders' => $row['api_orderid']
              ];
              
              $response = $smmapi->action($apiData, $row['api_url']);
              file_put_contents('debug_subs_action.log', date('Y-m-d H:i:s') . " - STOP Request: " . json_encode($apiData) . " | Response: " . json_encode($response) . "\n", FILE_APPEND);
          }
          
          $update = $conn->prepare("UPDATE orders SET subscriptions_status=:status WHERE order_id=:id  ");
          $update->execute(array("id" => $order_id, "status" => "canceled"));
          $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
          $insert = $insert->execute(array("c_id" => $user["client_id"], "action" => "Subscription is canceled #" . $row["order_id"], "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
      endif;
      Header("Location:" . site_url('subscriptions'));
      exit();
  endif;
  $status_list = ["all", "active", "completed", "canceled", "paused", "expired"];
  $search_statu = route(1);
  if (!route(1)):
      $route[1] = "all";
  endif;
  if (!in_array($search_statu, $status_list)):
      $route[1] = "all";
  endif;
  if (route(2)):
      $page = route(2);
  else:
      $page = 1;
  endif;
  if (route(1) != "all"):
      $search = "&& subscriptions_status='" . route(1) . "'";
  else:
      $search = "";
  endif;
  if (!empty($_GET["search"])):
      $search.= " && ( order_url LIKE '%" . $_GET["search"] . "%' ||  order_id LIKE '%" . $_GET["search"] . "%' ) ";
  endif;
  $c_id = $user["client_id"];
  $to = 25;
  $count = $conn->query("SELECT * FROM orders WHERE client_id='$c_id' && dripfeed='1' && subscriptions_type='2' $search ")->rowCount();
  $pageCount = ceil($count / $to);
  if ($page > $pageCount):
      $page = 1;
  endif;
  $where = ($page * $to) - $to;
  $paginationArr = ["count" => $pageCount, "current" => $page, "next" => $page + 1, "previous" => $page - 1];
  $orders = $conn->prepare("SELECT * FROM orders INNER JOIN services WHERE services.service_id = orders.service_id && orders.dripfeed=:dripfeed && orders.subscriptions_type=:subs && orders.client_id=:c_id $search ORDER BY orders.order_id DESC LIMIT $where,$to ");
  $orders->execute(array("c_id" => $user["client_id"], "dripfeed" => 1, "subs" => 2));
  $orders = $orders->fetchAll(PDO::FETCH_ASSOC);
  $ordersList = [];
  foreach ($orders as $order) {
      $o["id"] = $order["order_id"];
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

      // Fetch Child Orders
      // Sort by remote_order_id (cast as unsigned) to strictly follow "smaller ID = older" logic
      $childs = $conn->prepare("SELECT * FROM orders_subscription_posts WHERE order_id = :oid ORDER BY CAST(remote_order_id AS UNSIGNED) ASC");
      $childs->execute(['oid' => $order['order_id']]);
      $all_childs = $childs->fetchAll(PDO::FETCH_ASSOC);

      $limit_old = (int)$order["subscriptions_old_posts"];
      $limit_new = (int)$order["subscriptions_posts"];

      $old_child_orders = [];
      $new_child_orders = [];

      // Logic: First N orders correspond to 'Old Posts', remaining are 'New Posts'
      // This assumes provider creates Old Post orders *first* (which is standard behavior)
      foreach ($all_childs as $index => $child) {
          if ($index < $limit_old) {
              $old_child_orders[] = $child;
          } else {
              $new_child_orders[] = $child;
          }
      }

      $o["child_orders_old"] = $old_child_orders;
      $o["child_orders_new"] = $new_child_orders;
      
      $o["count_old"] = count($old_child_orders);
      $o["count_new"] = count($new_child_orders);
      
      $o["current_count"] = count($all_childs); // Total count kept for reference if needed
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
  