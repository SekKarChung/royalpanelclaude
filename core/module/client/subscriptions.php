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

    // --- State-changing actions: POST + CSRF + shared transition rules ---
    $subs_back = 'subscriptions';
    if (isset($_POST['return_to']) && is_string($_POST['return_to'])
        && preg_match('#^subscriptions(/(all|active|paused|completed|expired|canceled|limit)(/[0-9]{1,6})?)?$#', $_POST['return_to'])) {
        $subs_back = $_POST['return_to'];
    }

    if (in_array(route(1), ["pause", "resume", "stop"], true)):
        $csrfPosted = (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) ? $_POST['csrf_token'] : '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrfPosted)) {
            Header("Location:" . site_url($subs_back));
            exit();
        }
        require_once PATH . '/core/lib/subscription_actions.php';

        $subs_actions = [
            "pause"  => ["to" => "paused",   "from" => ["active"],                    "ok" => "Subscription paused successfully.",   "log" => "Subscription is paused #"],
            "resume" => ["to" => "active",   "from" => ["paused"],                    "ok" => "Subscription resumed successfully.",  "log" => "Subscription is activated #"],
            "stop"   => ["to" => "canceled", "from" => ["active", "paused", "limit"], "ok" => "Subscription canceled successfully.", "log" => "Subscription is canceled #"],
        ];
        $cfg = $subs_actions[route(1)];
        $order_id = (int) route(2);
        $res = subs_change_status($conn, $order_id, $cfg["to"], (int) $user["client_id"], false, $cfg["from"]);

        if ($res["ok"]) {
            $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
            $insert->execute(array("c_id" => $user["client_id"], "action" => $cfg["log"] . $order_id, "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
            $_SESSION["data"]["success"] = 1;
            $_SESSION["data"]["successText"] = $cfg["ok"];
        } else {
            $_SESSION["data"]["error"] = 1;
            $_SESSION["data"]["errorText"] = $res["msg"];
        }
        Header("Location:" . site_url($subs_back));
        exit();
    endif;

  $status_list = ["all", "active", "completed", "canceled", "paused", "expired", "limit"];
  $search_statu = route(1);
  if (!route(1) || !in_array($search_statu, $status_list, true)):
      $search_statu = "all";
  endif;

  $page = (route(2) && ctype_digit((string) route(2)) && (int) route(2) >= 1) ? (int) route(2) : 1;

  $search_where = " && orders.client_id=:c_id && orders.dripfeed=:dripfeed && orders.subscriptions_type=:subs && (orders.subscriptions_parentid = 0 || orders.subscriptions_parentid IS NULL) ";
  $search_params = ["c_id" => $user["client_id"], "dripfeed" => 1, "subs" => 2];

  if ($search_statu != "all"):
      $search_where .= " && orders.subscriptions_status=:status ";
      $search_params["status"] = $search_statu;
  endif;

  $searchRaw = (isset($_GET["search"]) && is_string($_GET["search"])) ? mb_substr(trim($_GET["search"]), 0, 100) : "";
  if ($searchRaw !== ""):
      $like = "%" . addcslashes($searchRaw, "\\%_") . "%";
      $search_where .= " && ( orders.order_url LIKE :search || orders.order_id LIKE :search_id || orders.subscriptions_username LIKE :search_user ) ";
      $search_params["search"] = $like;
      $search_params["search_id"] = $like;
      $search_params["search_user"] = $like;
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

  $fmtDateTime = function ($v) {
      $v = (string) $v;
      if ($v === '' || strpos($v, '0000-00-00') === 0 || strpos($v, '1970-01-01') === 0) { return ''; }
      $ts = strtotime($v);
      return $ts ? date("d.m.Y H:i", $ts) : '';
  };
  $fmtDate = function ($v) {
      $v = (string) $v;
      if ($v === '' || strpos($v, '0000-00-00') === 0 || strpos($v, '1970-01-01') === 0) { return ''; }
      $ts = strtotime($v);
      return $ts ? date("d.m.Y", $ts) : '';
  };

  $ordersList = [];
  foreach ($orders as $order) {
      $o = [];
      $o["id"] = $order["order_id"];
      $o["date"] = $fmtDateTime($order["order_create"]);
      $o["date_iso"] = date("Y-m-d H:i:s", strtotime($order["order_create"]));
      $o["date_created"] = $o["date"];
      $o["date_updated"] = $fmtDateTime($order["last_check"]);
      $o["date_expiry"] = $fmtDate($order["subscriptions_expiry"]);
      // Username-based subscriptions store no URL; show the username instead of an empty cell.
      $o["link"] = trim((string) ($order["order_url"] ?? "")) !== ""
          ? $order["order_url"]
          : (string) ($order["subscriptions_username"] ?? "");
      $o["username"] = (string) ($order["subscriptions_username"] ?? "");
      $o["service"] = $order["service_name"];
      $o["posts"] = $order["subscriptions_posts"];
      $o["old_posts"] = $order["subscriptions_old_posts"];

      $logCounts = $logCountsByOrder[(int) $order['order_id']] ?? [];
      $o["count_old"] = (int)($logCounts['old_count'] ?? 0);
      $o["count_new"] = (int)($logCounts['new_count'] ?? 0);
      $o["current_count"] = (int)($logCounts['total'] ?? 0);
      $o["quantity_min"] = $order["subscriptions_min"];
      $o["quantity_max"] = $order["subscriptions_max"];

      $delayMin = round(((int) $order["subscriptions_delay"]) / 60, 2);
      $o["delay"] = ($delayMin == 0)
          ? ($languageArray["subscriptions.nodelay"] ?? "No delay")
          : $delayMin . " " . ($languageArray["subscriptions.minutes"] ?? "min");

      $o["status"] = $order["subscriptions_status"];
      $o["status_name"] = $languageArray["subscriptions.status." . $order["subscriptions_status"]]
          ?? subscriptionstatutoTR($order["subscriptions_status"]);
      array_push($ordersList, $o);
  }
