<?php
 
 
if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  header("Location:".site_url('logout'));
}

if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
    }elseif($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail')); 
    }
endif;
  
$status_list  = ["all","Pending","Refilling","Completed","Rejected","Error","canceled"];
$search_statu = route(1); if( !route(1) ):  $route[1] = "all";  endif;

  if( !in_array($search_statu,$status_list) ):
    $route[1]         = "all";
  endif;

$status_list  = ["all","Pending","Refilling","Completed","Rejected","Error","canceled"];
$search_statu = route(1); if( !route(1) ):  $route[1] = "all";  endif;

  if( !in_array($search_statu,$status_list) ):
    $route[1]         = "all";
  endif;

  if( route(2) ):
    $page         = route(2);
  else:
    $page         = 1;
  endif;
    if( route(1) != "all" ): $search  = " AND refill_status='".route(1)."'"; else: $search = ""; endif;
    // Search with filter
    if( isset($_GET["search"]) && strlen(trim($_GET["search"])) ):
      $searchTerm = urldecode(trim($_GET["search"]));
      $filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';
      // Helper to parse comma-separated integers
      $extractIds = function($text){ preg_match_all('/\d+/', $text, $m); $ids = array_map('intval', $m[0] ?? []); return array_filter($ids, function($v){ return $v > 0; }); };
      
      if ($filter === 'refill_id') {
        $ids = $extractIds($searchTerm);
        $search .= $ids ? " AND refill_status.id IN (".implode(',', $ids).")" : " AND 1=0";
      } elseif ($filter === 'order_id') {
        $ids = $extractIds($searchTerm);
        $search .= $ids ? " AND refill_status.order_id IN (".implode(',', $ids).")" : " AND 1=0";
      } elseif ($filter === 'service_id') {
        $ids = $extractIds($searchTerm);
        $search .= $ids ? " AND orders.service_id IN (".implode(',', $ids).")" : " AND 1=0";
      } elseif ($filter === 'service_name') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $search .= " AND COALESCE(services.service_name, refill_status.service_name) LIKE '%$like%'";
      } elseif ($filter === 'link') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $search .= " AND refill_status.order_url LIKE '%$like%'";
      } else {
        // all: broad search (auto)
        // First check if input is purely digits/commas for multi-ID search
        if (preg_match('/^[\d\s,]+$/', $searchTerm)) {
             $ids = $extractIds($searchTerm);
             if (!empty($ids)) {
                 // If it looks like IDs, search against Refill ID and Order ID
                 $idList = implode(',', $ids);
                 $search .= " AND (refill_status.id IN ($idList) OR refill_status.order_id IN ($idList))";
             } else {
                 $search .= " AND 1=0";
             }
        } else {
            // Broad text search
        if (strlen($searchTerm) >= 3) {
          $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
          $search .= " AND ( refill_status.order_url LIKE '%$like%' OR refill_status.order_id LIKE '%$like%' OR COALESCE(services.service_name, refill_status.service_name) LIKE '%$like%' )";
        } else {
          $search .= " AND 1=0";
            }
        }
      }
    endif;
    if( !empty($_GET["subscription"]) ): $search.= " && ( subscriptions_id LIKE '%".$_GET["subscription"]."%'  ) "; endif;
    if( !empty($_GET["dripfeed"]) ): $search.= " && ( dripfeed_id LIKE '%".$_GET["dripfeed"]."%'  ) "; endif;
    $c_id       = $user["client_id"];
    $to         = 25;
    $count      = $conn->query("SELECT refill_status.id FROM refill_status LEFT JOIN orders ON orders.order_id = refill_status.order_id LEFT JOIN services ON services.service_id = orders.service_id WHERE refill_status.client_id='$c_id' $search ")->rowCount();
    $pageCount  = ceil($count/$to);
      if( $page > $pageCount ): $page = 1; endif;
    $where      = ($page*$to)-$to;
    $paginationArr = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];

    $orders = $conn->prepare("SELECT refill_status.*, orders.service_id, COALESCE(services.service_name, refill_status.service_name) AS service_name
                               FROM refill_status
                               LEFT JOIN orders ON orders.order_id = refill_status.order_id
                               LEFT JOIN services ON services.service_id = orders.service_id
                               WHERE refill_status.client_id=:c_id $search
                               ORDER BY refill_status.id DESC LIMIT $where,$to ");
    $orders-> execute(array("c_id"=>$user["client_id"]));
    $orders = $orders->fetchAll(PDO::FETCH_ASSOC);

  $ordersList = [];

    foreach ($orders as $order) {
      $o["id"]    = $order["order_id"];
      $o["date"]  = $order["creation_date"];
      $o["link"]    = $order["order_url"];
      $o["service_id"]  = isset($order["service_id"]) ? $order["service_id"] : null;
      $o["service"]  = $order["service_name"];
      $o["status"]  = $languageArray["orders.status.".$order["order_status"]];
      $o["refill_id"]  = $order["id"];
$o["refill_status"]  = $order["refill_status"];
$o["show_refill"] = $order["show_refill"];
      if( $order["order_status"] == "completed" && substr($order["order_remains"], 0,1) == "-" ):
        $o["remains"]  = "+".substr($order["order_remains"], 1);
      else:
        $o["remains"]  = $order["order_remains"];
      endif;
      array_push($ordersList,$o);
    }
