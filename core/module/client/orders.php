<!-- orders.php -->
<?php
// My Code for orders.php


$title .= $languageArray["orders.title"];
 
if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  // Check if this is an AJAX request for proper response
  $isAjaxPreAuth = (
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
  ) || (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
  
  if ($isAjaxPreAuth) {
    if (function_exists('ob_get_length') && ob_get_length()) { @ob_end_clean(); }
    header('Content-Type: application/json');
    echo json_encode(['status'=>'error','title'=>'Session expired','message'=>'Please log in again.']);
    exit();
  } else {
    Header("Location:".site_url('logout'));
  }
}

if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail')); 
    }
    endif;


  $request = route(1);
  $o_id = route(2);


  if($request == 'refill' && $o_id){
     // Check if this is an AJAX request
     $isAjax = (
       isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
     ) || (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
     
     if ($isAjax) {
       // If there is already a pending/inprogress refill, treat as success for UI
       $stmt = $conn->prepare("SELECT 1 FROM refill_status WHERE order_id = :order_id AND refill_status IN ('Pending','Refilling','Inprogress') ORDER BY id DESC LIMIT 1");
       $stmt->execute([':order_id' => $o_id]);
       if ($stmt->fetchColumn()) {
         if (function_exists('ob_get_length') && ob_get_length()) { @ob_end_clean(); }
         header('Content-Type: application/json');
         echo json_encode([
           'status'  => 'success',
           'title'   => 'Already Requested',
           'message' => 'A refill request is already pending for this order.'
         ]);
         exit();
       }
     }
     
     $order  = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
        $order  = $conn->prepare("SELECT * FROM orders INNER JOIN services ON services.service_id = orders.service_id INNER JOIN service_api ON services.service_api = service_api.id WHERE orders.order_id=:id ");
        $order ->execute(array("id"=>$o_id));
        $order  = $order->fetch(PDO::FETCH_ASSOC);
        $order = json_decode(json_encode($order),true);
        
        
          $services  = $conn->prepare("SELECT * FROM services WHERE service_id=:id ");
        $services ->execute(array("id"=>$order["service_id"]));
        $services  = $services->fetch(PDO::FETCH_ASSOC);
        $services = json_decode(json_encode($services),true);
        

 
            
       $smmapi   = new SMMApi();
       
       $get_refill = $smmapi->action(array('key' => $order["api_key"],'action' =>'refill','order'=>$order["api_orderid"]),$order["api_url"]);
       
        
             
            
         
        
        $refill_id = $get_refill->refill;
        $refill_placed_status = $get_refill->status;
        $refill_error = $get_refill->error;
        
        
        
        
        
            
        if(!$refill_error){
            $refill_placed_time = date("Y-m-d H:i:s");
            $refill_end_time = strtotime($refill_placed_time) + 86400;
            $refill_end_time = date("Y-m-d H:i:s" , $refill_end_time);
            $update = $conn -> prepare("UPDATE orders SET last_check=:last_check WHERE order_id=:order_id");
            $update -> execute(array("order_id"=>$order["order_id"] , "last_check"=>$refill_placed_time));
            if(empty($refill_id)){
                $refill_id = "0";
            }
            
            $insert = $conn->prepare("INSERT INTO refill_status SET client_id=:client_id , order_id=:order_id , refill_apiid=:refill_apiid ,order_apiid=:order_apiid , refill_status=:refill_status , creation_date=:creation_date , ending_date=:ending_date ,  order_url=:order_url , service_name=:service_name ");
            $insert ->execute(array("client_id"=>$order["client_id"] , "order_id"=>$order["order_id"] , "refill_apiid"=> $refill_id , "order_apiid"=>$order["api_orderid"] , "refill_status"=>"Pending" , "creation_date"=>$refill_placed_time , "ending_date" => $refill_end_time , "order_url"=>$order['order_url'] , "service_name"=>$order['service_name']));
             
            if ($isAjax) {
                if (function_exists('ob_get_length') && ob_get_length()) { @ob_end_clean(); }
                header('Content-Type: application/json');
                if ($insert) {
                    echo json_encode([
                        'status'  => 'success',
                        'title'   => 'Successfully Placed',
                        'message' => 'Refill request submitted.'
                    ]);
                    exit();
                } else {
                    echo json_encode([
                        'status'  => 'error',
                        'title'   => 'Database Error',
                        'message' => 'Could not record refill.'
                    ]);
                    exit();
                }
            }
             
            if($insert):
                 $rd=site_url("refill");
            echo "<script>
Swal.fire({
  icon: 'success',
  title: 'Successfully Placed',
  showConfirmButton: true,
  confirmButtonText: 'Okay'
}).then(function() {
  // Restore scroll position if available
  const scrollPosition = localStorage.getItem('ordersScrollPosition');
  if (scrollPosition) {
    localStorage.removeItem('ordersScrollPosition');
    window.location.href = '$rd' + '?scroll=' + scrollPosition;
  } else {
    window.location.href = '$rd';
  }
});
</script>";
else:
             die;
            endif;
           

             
      
        }else {
            if ($isAjax) {
                if (function_exists('ob_get_length') && ob_get_length()) { @ob_end_clean(); }
                header('Content-Type: application/json');
                echo json_encode([
                    'status'  => 'warning',
                    'title'   => 'Refill Failed',
                    'message' => (string)$refill_error
                ]);
                exit();
            }
            
            $rd=site_url("orders");
  
    echo "<script>
Swal.fire({
  icon: 'warning',
  title: '$refill_error',
  showConfirmButton: true,
  confirmButtonText: 'Dismiss'
}).then(function() {
  // Restore scroll position if available
  const scrollPosition = localStorage.getItem('ordersScrollPosition');
  if (scrollPosition) {
    localStorage.removeItem('ordersScrollPosition');
    window.location.href = '$rd' + '?scroll=' + scrollPosition;
  } else {
    window.location.href = '$rd';
  }
});
</script>";

                 
                
          
           
        }
    
    
   
    
     
 

            $route[1]         = "all";

  }elseif($request == 'cancel' && $o_id && route(3) == 'status'){
    // Status check endpoint for real-time updates
    if (function_exists('ob_get_length') && ob_get_length()) { @ob_end_clean(); }
    header('Content-Type: application/json');
    
    $pending_task = countRow([
      'table' => 'tasks',
      'where' => [
        'task_type' => 1,
        'task_status' => 'pending',
        'order_id' => $o_id,
        'client_id' => $user['client_id']
      ]
    ]);
    
    if ($pending_task) {
      echo json_encode(['status' => 'pending', 'message' => 'Cancellation request is pending']);
    } else {
      echo json_encode(['status' => 'not_found', 'message' => 'No pending cancellation found']);
    }
    exit();
    
  }elseif($request == 'cancel' && $o_id){
    
    // If this is an AJAX/POST request, return JSON and DO NOT reload the page
    $isAjax = (
      isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
    ) || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

     $order = $conn->prepare("SELECT o.*, s.service_name, s.cancel_type, sa.api_key, sa.api_url FROM orders as o INNER JOIN services as s ON s.service_id = o.service_id INNER JOIN service_api as sa ON sa.id = s.service_api WHERE o.client_id=:c_id AND o.order_id=:order_id");
     $order->execute(['c_id' => $user['client_id'], 'order_id' => $o_id]);
     $order = $order->fetch(PDO::FETCH_ASSOC);
 
     if ($isAjax) {
       if (function_exists('ob_get_length') && ob_get_length()) { @ob_end_clean(); }
       header('Content-Type: application/json');
       if (countRow(['table'=>'tasks','where'=>['task_type'=>1, 'task_status'=>'pending', 'order_id'=>$o_id]])) {
         echo json_encode(['status' => 'success', 'title' => 'Already Requested', 'message' => 'A cancellation request for this order has already been submitted.']);
         exit();
       }
       $allowed_statuses = ['pending', 'processing', 'inprogress'];
       if (!$order || $order['cancel_type'] != 2 || !in_array($order['order_status'], $allowed_statuses, true) || $order['order_detail'] === 'cronpending') {
         echo json_encode(['status' => 'error', 'title' => 'Error', 'message' => 'Order not found or not eligible for cancellation.']);
         exit();
       }
       $smmapi = new SMMApi();
       $get_cancel = $smmapi->action(
         [
           'key' => $order['api_key'],
           'action' => 'cancel',
           'order' => $order['api_orderid'],
         ],
         $order['api_url']
       );
       if (isset($get_cancel->error)) {
         echo json_encode(['status' => 'warning', 'title' => 'Cancellation Failed', 'message' => (string)$get_cancel->error]);
         exit();
       }
       $insert = $conn->prepare("INSERT INTO tasks SET client_id=:c_id, order_id=:o_id, service_id=:s_id, task_type=:type, task_date=:date, res=:res, service_mode=:mode");
       $insert->execute([
         'c_id' => $order['client_id'],
         'o_id' => $order['order_id'],
         's_id' => $order['service_id'],
         'type' => 1,
         'date' => date('Y-m-d H:i:s'),
         'res' => json_encode($get_cancel, true),
         'mode' => 'automatic'
       ]);
       echo json_encode(['status' => 'success', 'title' => 'Request Submitted', 'message' => 'Your cancellation request has been submitted successfully.']);
       exit();
     }

     // Non-AJAX fallback (kept): show alert and maintain scroll
     // Check if a pending cancellation task already exists
     if(countRow(['table'=>'tasks','where'=>['task_type'=>1, 'task_status'=>'pending', 'order_id'=>$o_id]])){
         $rd = site_url("orders");
         echo "<script>
        Swal.fire({
            icon: 'info',
            title: 'Already Requested',
            text: 'A cancellation request for this order has already been submitted.'
        }).then(function() {
            const scrollPosition = localStorage.getItem('ordersScrollPosition');
            if (scrollPosition) {
              localStorage.removeItem('ordersScrollPosition');
              window.location.href = '$rd' + '?scroll=' + scrollPosition;
            } else {
              window.location.href = '$rd';
            }
        });
        </script>";
     } else {
        $allowed_statuses = ['pending', 'inprogress', 'processing'];

        if (!$order || $order['cancel_type'] != 2 || !in_array($order['order_status'], $allowed_statuses)) {
            $rd = site_url("orders");
            echo "<script>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'Order not found or not eligible for cancellation.'
            }).then(function() { window.location.href = '$rd'; });
            </script>";
        } else {
            $smmapi = new SMMApi();
            $get_cancel = $smmapi->action(
                [
                    'key' => $order['api_key'],
                    'action' => 'cancel',
                    'order' => $order['api_orderid'],
                ],
                $order['api_url']
            );

            if (isset($get_cancel->error)) {
                $error_message = $get_cancel->error;
                $rd = site_url("orders");
                echo "<script>
                Swal.fire({
                    icon: 'warning',
                    title: 'Cancellation Failed',
                    text: '".addslashes($error_message)."'
                }).then(function() { 
                    const scrollPosition = localStorage.getItem('ordersScrollPosition');
                    if (scrollPosition) {
                      localStorage.removeItem('ordersScrollPosition');
                      window.location.href = '$rd' + '?scroll=' + scrollPosition;
                    } else {
                      window.location.href = '$rd';
                    }
                });
                </script>";
            } else {
                // Insert a task to track the cancellation request
                $insert = $conn->prepare("INSERT INTO tasks SET client_id=:c_id, order_id=:o_id, service_id=:s_id, task_type=:type, task_date=:date, res=:res, service_mode=:mode");
                $insert->execute([
                    "c_id" => $order["client_id"],
                    "o_id" => $order["order_id"],
                    "s_id" => $order["service_id"],
                    "type" => 1, // 1 for cancel
                    "date" => date("Y-m-d H:i:s"),
                    "res" => json_encode($get_cancel, true),
                    "mode" => 'automatic'
                ]);

                $rd = site_url("orders");
                echo "<script>
                Swal.fire({
                    icon: 'success',
                    title: 'Request Submitted',
                    text: 'Your cancellation request has been submitted successfully.'
                }).then(function() { 
                    const scrollPosition = localStorage.getItem('ordersScrollPosition');
                    if (scrollPosition) {
                      localStorage.removeItem('ordersScrollPosition');
                      window.location.href = '$rd' + '?scroll=' + scrollPosition;
                    } else {
                      window.location.href = '$rd';
                    }
                });
                </script>";
            }
        }
    }
    $route[1] = "all";


  }

  $status_list = ["all", "pending", "inprogress", "completed", "partial", "processing", "canceled"];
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
      $search = " AND orders.order_status='" . route(1) . "'";
  else:
      $search = "";
  endif;
  if (!empty($_GET["search"])):
    $searchTerm = trim($_GET["search"]);
    // Decode URL-encoded characters so values like 591%2C590 become 591,590
    $searchTermDecoded = urldecode($searchTerm);
    $filter = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';
    // Enhanced search for single or multiple order IDs (comma-separated)
    if ($filter === 'id' && preg_match('/^[\d\s,]+$/', $searchTermDecoded)) {
        // Extract all integer tokens regardless of placement
        preg_match_all('/\d+/', $searchTermDecoded, $matches);
        $orderIds = array_map('intval', $matches[0] ?? []);
        // Ensure IDs are positive integers
        $orderIds = array_filter($orderIds, function($id) { return $id > 0; });
        if (!empty($orderIds)) {
            $inClause = implode(',', $orderIds);
            $search .= " AND orders.order_id IN ($inClause)";
            if (!empty($_GET['debug']) && $_GET['debug'] == '1') {
                echo "<!-- DEBUG ids: $inClause -->";
            }
        } else {
            // If nothing valid after parsing, force no results to avoid returning everything accidentally
            $search .= " AND 1=0";
        }
    } else {
        // Choose search field based on filter
        if ($filter === 'service_id') {
            // Match numeric service ID(s)
            if (preg_match('/^[\d\s,]+$/', $searchTermDecoded)) {
                preg_match_all('/\d+/', $searchTermDecoded, $m2);
                $sids = array_map('intval', $m2[0] ?? []);
                $sids = array_filter($sids, function($id){ return $id > 0; });
                if (!empty($sids)) {
                    $search .= " AND orders.service_id IN (" . implode(',', $sids) . ")";
                } else {
                    $search .= " AND 1=0";
                }
            } else {
                $search .= " AND 1=0";
            }
        } elseif ($filter === 'service_name') {
            $like = str_replace(["%","_"], ["\\%","\\_"], $searchTermDecoded);
            $search .= " AND services.service_name LIKE '%$like%'";
        } elseif ($filter === 'link') {
            $like = str_replace(["%","_"], ["\\%","\\_"], $searchTermDecoded);
            $search .= " AND orders.order_url LIKE '%$like%'";
        } else {
            // auto (All): broad search across link, id, and service name
            // First, check if the input is a list of IDs (comma-separated integers)
            if (preg_match('/^[\d\s,]+$/', $searchTermDecoded)) {
                 preg_match_all('/\d+/', $searchTermDecoded, $matches);
                 $orderIds = array_map('intval', $matches[0] ?? []);
                 $orderIds = array_filter($orderIds, function($id) { return $id > 0; });
                 
                 if (!empty($orderIds)) {
                     // If valid IDs found, search by ID IN (...)
                     $inClause = implode(',', $orderIds);
                     $search .= " AND orders.order_id IN ($inClause)";
                 } else {
                     // Fallback to text search if IDs are invalid, or force no result? 
                     // Let's treat it as text search if no valid IDs extracted, though regex matched digits/commas.
                     // But wait, if it's digits and commas, let's just search ID.
                     $search .= " AND 1=0";
                 }
            } else {
                // Not a strict ID list -> perform broad text search
            $like = str_replace(["%","_"], ["\\%","\\_"], $searchTermDecoded);
            if (strlen($like) >= 3) {
                $search .= " AND ( orders.order_url LIKE '%$like%' OR orders.order_id LIKE '%$like%' OR services.service_name LIKE '%$like%' )";
            } else {
                // Too short to run a broad search safely
                $search .= " AND 1=0";
                }
            }
        }
    }
  endif;
  if (!empty($_GET["subscription"])):
      $search.= " && ( subscriptions_id LIKE '%" . $_GET["subscription"] . "%'  ) ";
  endif;
  if (!empty($_GET["dripfeed"])):
      $search.= " && ( dripfeed_id LIKE '%" . $_GET["dripfeed"] . "%'  ) ";
  endif;
  $c_id = $user["client_id"];
  $to = 25;
  $count = $conn->query("SELECT orders.order_id FROM orders LEFT JOIN services ON orders.service_id = services.service_id WHERE orders.client_id='$c_id' $search ")->rowCount();
  $pageCount = ceil($count / $to);
  if ($page > $pageCount):
      $page = 1;
  endif;
  $where = ($page * $to) - $to;
  $paginationArr = ["count" => $pageCount, "current" => $page, "next" => $page + 1, "previous" => $page - 1, "totalPages" => $pageCount];
  // SUBSCRIPTION CHILD ORDER REDIRECTION LOGIC
  if (!empty($_GET["subscription_posts"]) && !empty($_GET["type"])) {
      $sub_id = (int)$_GET["subscription_posts"];
      $type = $_GET["type"]; // 'old' or 'new'

      // 1. Get Parent Order details for limits
      $parent = $conn->prepare("SELECT * FROM orders WHERE order_id = :oid AND client_id = :cid");
      $parent->execute(['oid' => $sub_id, 'cid' => $user['client_id']]);
      $parentOrder = $parent->fetch(PDO::FETCH_ASSOC);

      $ordersList = []; // Initialize empty list

      if ($parentOrder) {
          // 2. Fetch Child Orders from orders table (Sorted by api_orderid numerically)
          $childs = $conn->prepare("SELECT * FROM orders WHERE subscriptions_parentid = :parent_id ORDER BY CAST(api_orderid AS UNSIGNED) ASC");
          $childs->execute(['parent_id' => $sub_id]);
          $all_childs = $childs->fetchAll(PDO::FETCH_ASSOC);

          // FALLBACK: If no orders found in orders table, try tracking table
          if (empty($all_childs)) {
              $childs = $conn->prepare("SELECT * FROM orders_subscription_posts WHERE order_id = :oid ORDER BY CAST(remote_order_id AS UNSIGNED) ASC");
              $childs->execute(['oid' => $sub_id]);
              $all_childs = $childs->fetchAll(PDO::FETCH_ASSOC);
              $use_tracking_table = true;
          } else {
              $use_tracking_table = false;
          }

          // 3. Split into Old/New
          $limit_old = (int)$parentOrder["subscriptions_old_posts"];
          $target_childs = [];

          if ($type == 'old') {
              // First N orders are old
              $target_childs = array_slice($all_childs, 0, $limit_old);
          } elseif ($type == 'new') {
              // Remaining orders are new
              $target_childs = array_slice($all_childs, $limit_old);
          }

          // 4. Map to ordersList format
          foreach ($target_childs as $child) {
               $o = [];
               
               if ($use_tracking_table) {
                   // Using tracking table data
                   $o["id"]    = htmlentities($child["remote_order_id"]); // Show Remote ID
                   $o["date"]  = !empty($child["post_created"]) ? $child["post_created"] : $parentOrder["order_create"]; 
                   $o["link"]    = htmlentities($child["post_link"]);
                   $o["charge"]  = "0.00";
                   $o["start_count"]  = "0"; 
                   $o["quantity"]  = "1"; 
                   $o["service_id"]  = htmlentities($parentOrder["service_id"]);
                   $o["service"]  = htmlentities("Subscription Post (" . ucfirst($type) . ")");
                   $st = $child["post_status"];
               } else {
                   // Using orders table data
                   $o["id"]    = htmlentities($child["order_id"]); // Show actual Order ID
                   $o["date"]  = $child["order_create"]; 
                   $o["link"]    = htmlentities($child["order_url"]);
                   $o["charge"]  = htmlentities($child["order_charge"]);
                   $o["start_count"]  = htmlentities($child["order_start"]); 
                   $o["quantity"]  = htmlentities($child["order_quantity"]); 
                   $o["service_id"]  = htmlentities($child["service_id"]);
                   
                   // Get service name
                   $svc = $conn->prepare("SELECT service_name FROM services WHERE service_id = :sid");
                   $svc->execute(['sid' => $child["service_id"]]);
                   $svc_name = $svc->fetchColumn();
                   $o["service"]  = htmlentities($svc_name . " (" . ucfirst($type) . " Post)");
                   $st = $child["order_status"];
               }
               
               // Map status
               $o["status"]  = isset($languageArray["orders.status.".$st]) ? $languageArray["orders.status.".$st] : ucfirst($st);
               
               $o["remains"]  = isset($child["order_remains"]) ? htmlentities($child["order_remains"]) : "0";
               
               // Actions
               $o['refillState'] = 'none';
               $o['cancelButton'] = false;
               $o['cancellation_pending'] = false;
               
               $ordersList[] = $o;
          }
      }
      
      // Bypass standard query logic since we built the list manually
      $orders = []; 

  } else {
      // STANDARD ORDERS QUERY
      $orders = $conn->prepare("SELECT orders.*, services.service_name, services.cancel_type, services.refill_type, services.refill_time, services.refill_period FROM orders LEFT JOIN services ON orders.service_id = services.service_id WHERE orders.client_id=:c_id $search ORDER BY orders.order_id DESC LIMIT $where,$to ");
      $orders->execute(array("c_id" => $user["client_id"]));
      $orders = $orders->fetchAll(PDO::FETCH_ASSOC);
      
      // Initialize ordersList for standard path
      $ordersList = [];
  }

  // Process standard orders loop only if NOT in subscription redirect mode
  if (empty($_GET["subscription_posts"])) {
      foreach ($orders as $order) {
            $o = [];
            // ... (rest of standard logic)
        // Refill button states: none, requested, available, cooldown, expired
        $o['refillState'] = 'none'; 
        $o["refillTimeLeft"] = "";

        // Check if the service supports refills and the order is completed
        if ($order["order_status"] == "completed" && !empty($order["refill_type"]) && $order["refill_type"] == 2) {
            
            $refill_period_days = (int)$order['refill_period'];

            // If refill_period is set, check if the order is still within the refill period
            if ($refill_period_days > 0) {
                $completed_date = new DateTime(!empty($order["order_update"]) ? $order["order_update"] : $order["order_create"]);
                $now = new DateTime("now");
                $days_since_completion = $completed_date->diff($now)->days;

                if ($days_since_completion > $refill_period_days) {
                    $o['refillState'] = 'expired'; // Refill period has passed
                }
            }
            
            if ($o['refillState'] !== 'expired') {
                // Check for an active or recent refill request
                $refillQuery = $conn->prepare("SELECT refill_status, status_updated FROM refill_status WHERE order_id = :order_id ORDER BY id DESC LIMIT 1");
                $refillQuery->execute([':order_id' => $order['order_id']]);
                $lastRefill = $refillQuery->fetch(PDO::FETCH_ASSOC);

                if ($lastRefill) {
                    $refill_status = $lastRefill['refill_status'];
                    $status_updated = $lastRefill['status_updated'];

                    $non_final_statuses = ['Pending', 'Refilling', 'Inprogress']; // Adjust as needed
                    if (in_array($refill_status, $non_final_statuses, true)) {
                        $o['refillState'] = 'requested';
                    } else {
                        // It's a final state (Completed, Rejected, etc.), check for 24h cooldown
                        if ($status_updated) {
                            $d1 = new DateTime($status_updated);
                            $d2 = new DateTime("now");
                            $interval = $d1->diff($d2);
                            $total_minutes_passed = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;
                            $required_minutes = 24 * 60; // 24 hours

                            if ($total_minutes_passed < $required_minutes) {
                                $o['refillState'] = 'cooldown';
                                $remaining_minutes = $required_minutes - $total_minutes_passed;
                                $remaining_hours = floor($remaining_minutes / 60);
                                $remaining_mins = $remaining_minutes % 60;
                                $o["refillTimeLeft"] = "Refill will be available in {$remaining_hours}h {$remaining_mins}m";
                            } else {
                                $o['refillState'] = 'available'; // Cooldown passed
                            }
                        } else {
                             $o['refillState'] = 'available'; // No timestamp, but has a final status, so allow.
                        }
                    }
                } else {
                    // No previous refill, check 24h cooldown from order completion
                    $completed_date = new DateTime(!empty($order["order_update"]) ? $order["order_update"] : $order["order_create"]);
                    $d2 = new DateTime("now");
                    $interval = $completed_date->diff($d2);
                    $total_minutes_passed = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;
                    $required_minutes = 24 * 60; // 24 hours

                    if ($total_minutes_passed < $required_minutes) {
                        $o['refillState'] = 'cooldown';
                        $remaining_minutes = $required_minutes - $total_minutes_passed;
                        $remaining_hours = floor($remaining_minutes / 60);
                        $remaining_mins = $remaining_minutes % 60;
                        $o["refillTimeLeft"] = "Refill will be available in {$remaining_hours}h {$remaining_mins}m";
                    } else {
                        $o['refillState'] = 'available';
                    }
                }
            }
        }

       
        $o['cancelButton'] = false;
        $o['cancellation_pending'] = false;

        $isPendingCancel = countRow([
            'table' => 'tasks',
            'where' => [
                'task_type' => 1,
                'task_status' => 'pending',
                'order_id' => $order["order_id"]
            ]
        ]);

        if ($isPendingCancel) {
            $o['cancellation_pending'] = true;
        } else {
            $allowed_statuses = ['pending', 'inprogress', 'processing'];
            if ($order['cancel_type'] == 2 && in_array($order['order_status'], $allowed_statuses, true) && $order['order_detail'] !== 'cronpending') {
                $o['cancelButton'] = true;
            }
        }
 

      $o["id"]    = htmlentities($order["order_id"]);
      $o["date"]  = $order["order_create"];
      $o["link"]    = htmlentities($order["order_url"]);
      $o["charge"]  = htmlentities($order["order_charge"]);
      $o["start_count"]  = htmlentities($order["order_start"]);
      $o["quantity"]  = htmlentities($order["order_quantity"]);
      
       $o["service_id"]  = htmlentities($order["service_id"]);
      
      $o["service"]  = htmlentities($order["service_name"]);
      $o["status"]  = $languageArray["orders.status.".$order["order_status"]];
      if( $order["order_status"] == "completed" && substr($order["order_remains"], 0,1) == "-" ):
        $o["remains"]  = "+".substr($order["order_remains"], 1);
      else:
        $o["remains"]  = htmlentities($order["order_remains"]);
      endif;
      array_push($ordersList,$o);
    }
  }
