<?php

$title .= $languageArray["dripfeed.title"];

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

    $status_list = ["all", "active", "completed", "canceled"];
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
        $search = "&& dripfeed_status='" . route(1) . "'";
    else:
        $search = "";
    endif;
    if( isset($_GET["search"]) && strlen(trim($_GET["search"])) ):
      $searchTerm = urldecode(trim($_GET["search"]));
      $filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';
      
      $extractIds = function($text){ preg_match_all('/\d+/', $text, $m); $ids = array_map('intval', $m[0] ?? []); return array_filter($ids, function($v){ return $v > 0; }); };
      
      if ($filter === 'dripfeed_id') {
        $ids = $extractIds($searchTerm);
        $search .= $ids ? " && orders.order_id IN (".implode(',', $ids).")" : " && 1=0";
      } elseif ($filter === 'service_id') {
        $ids = $extractIds($searchTerm);
        $search .= $ids ? " && orders.service_id IN (".implode(',', $ids).")" : " && 1=0";
      } elseif ($filter === 'service_name') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $search .= " && services.service_name LIKE '%$like%'";
      } elseif ($filter === 'link') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $search .= " && orders.order_url LIKE '%$like%'";
      } else {
        // all
        if (preg_match('/^[\d\s,]+$/', $searchTerm)) {
             $ids = $extractIds($searchTerm);
             if (!empty($ids)) {
                 $idList = implode(',', $ids);
                 $search .= " && orders.order_id IN ($idList)";
             } else {
                 $search .= " && 1=0";
             }
        } else {
            if (strlen($searchTerm) >= 3) {
              $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
              $search .= " && ( orders.order_url LIKE '%$like%' || orders.order_id LIKE '%$like%' || services.service_name LIKE '%$like%' )";
            } else {
              $search .= " && 1=0";
            }
        }
      }
    endif;
    $c_id = $user["client_id"];
    $to = 25;
    $count = $conn->query("SELECT * FROM orders WHERE client_id='$c_id' && dripfeed='2' && subscriptions_type='1' $search ")->rowCount();
    $pageCount = ceil($count / $to);
    if ($page > $pageCount):
        $page = 1;
    endif;
    $where = ($page * $to) - $to;
    $paginationArr = ["count" => $pageCount, "current" => $page, "next" => $page + 1, "previous" => $page - 1];
    $orders = $conn->prepare("SELECT orders.*, services.service_name, services.service_id AS sid FROM orders INNER JOIN services WHERE services.service_id = orders.service_id && orders.dripfeed=:dripfeed && orders.subscriptions_type=:subs && orders.client_id=:c_id $search ORDER BY orders.order_id DESC LIMIT $where,$to ");
    $orders->execute(array("c_id" => $user["client_id"], "dripfeed" => 2, "subs" => 1));
    $orders = $orders->fetchAll(PDO::FETCH_ASSOC);
    $ordersList = [];
    foreach ($orders as $order) {
        $o["id"] = $order["order_id"];
        $o["date"] = $order["order_create"];
        $o["runs"] = $order["dripfeed_runs"];
        $o["link"] = $order["order_url"];
        $o["total_charges"] = $order["dripfeed_totalcharges"];
        $o["delivery"] = $order["dripfeed_delivery"];
        $o["total_quantity"] = $order["dripfeed_totalquantity"];
        $o["service"] = $order["service_name"];
        $o["service_id"] = $order["sid"]; // Pass service_id to template
        $o["quantity"] = $order["order_quantity"];
        $o["status"] = dripfeedstatutoTR($order["dripfeed_status"]);
        $o["interval"] = $order["dripfeed_interval"];
        array_push($ordersList, $o);
    }
    