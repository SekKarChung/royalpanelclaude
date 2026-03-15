<?php

  if( $user["access"]["payments"] != 1  ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  if( !route(2) ):
    $route[2] = "online";
  endif;

  // Initialize safe defaults to prevent undefined variable warnings
  $success      = 0;
  $error        = 0;
  $successText  = '';
  $errorText    = '';
  $referrer     = '';
  $search       = '';
  $search_link  = '';
  $search_word  = '';
  $search_where = 'username';

  if( isset($_SESSION["client"], $_SESSION["client"]["data"]) && is_array($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
      $$key = $value;
    }
    unset($_SESSION["client"]);
  endif;

    if( route(3) && is_numeric(route(3)) ):
      $page = route(3);
    else:
      $page = 1;
    endif;


    function searchStatu($statu){

      switch ($statu) {
        case 'completed':
          $statu  = 3;
        break;
        case 'pending':
          $statu  = 1;
        break;
        case 'canceled':
          $statu  = 2;
        break;
      }

      return $statu;
    }

    function paymentStatu($statu){

      switch ($statu) {
        case 3:
          $statu  = "done";
        break;
        case 1:
          $statu  = "waiting";
        break;
        case 2:
          $statu  = "canceled";
        break;
      }

      return $statu;
    }

    if( $_POST ):

      if( route(2) == "edit-bank" ):
        $id       = route(3);
        $payment  = $conn->prepare("SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payment_id=:id ");
        $payment -> execute(array("id"=>$id));
        $payment  = $payment->fetch(PDO::FETCH_ASSOC);
        foreach ($_POST as $key => $value) {
          $$key = $value;
        }
        if( empty($bank) ):
          $error    = 1;
          $errorText= "Bank cannot be empty";
          $icon     = "error";
        elseif( empty($status)  && $payment["payment_delivery"] == 1 ):
          $error    = 1;
          $errorText= "Payment status cannot be empty";
          $icon     = "error";
        else:
          if( $status == "3" && $payment["payment_delivery"] == 1  ):
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE payments SET payment_status=:status, payment_bank=:bank, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, client_balance=:balance WHERE payment_id=:id ");
            $update = $update->execute(array("id"=>$id,"status"=>3,"delivery"=>2,"bank"=>$bank,"note"=>$note,"date"=>date("Y-m-d H:i:s"),"balance"=>$payment["balance"] ));
            $update2= $conn->prepare("UPDATE clients SET balance=:balance WHERE client_id=:id ");
            $update2= $update2->execute(array("id"=>$payment["client_id"],"balance"=>$payment["payment_amount"]+$payment["balance"] ));
              if( $update2 && $update ):
                $conn->commit();
                $error    = 1;
                $errorText= "Transaction successful";
                $icon     = "success";
              else:
                $conn->rollBack();
                $error    = 1;
                $errorText= "Operation failed";
                $icon     = "error";
              endif;
          else:
              if( !$status ): $status = $payment["payment_status"]; endif;
            $update = $conn->prepare("UPDATE payments SET payment_status=:status, payment_bank=:bank, payment_note=:note, payment_update_date=:date WHERE payment_id=:id ");
            $update = $update->execute(array("id"=>$id,"status"=>$status,"bank"=>$bank,"note"=>$note,"date"=>date("Y-m-d H:i:s") ));
            if( $update ):
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
            else:
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
          endif;
        endif;
        echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
      elseif( route(2) == "new-bank" ):
        foreach ($_POST as $key => $value) {
          $$key = $value;
        }
        if( empty($bank) ):
          $error    = 1;
          $errorText= "Bank cannot be empty";
          $icon     = "error";
        elseif( empty($amount) ):
          $error    = 1;
          $errorText= "Amount cannot be empty";
          $icon     = "error";
        elseif( !countRow(["table"=>"clients","where"=>["username"=>$username]]) ):
          $error    = 1;
          $errorText= "User not found";
          $icon     = "error";
        else:
          $user  = $conn->prepare("SELECT * FROM clients WHERE username=:username ");
          $user -> execute(array("username"=>$username));
          $user  = $user->fetch(PDO::FETCH_ASSOC);
          $conn->beginTransaction();
          $insert = $conn->prepare("INSERT INTO payments SET payment_status=:status, payment_mode=:mode, payment_amount=:amount, payment_bank=:bank, payment_method=:method, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, payment_create_date=:date2, client_id=:client_id, client_balance=:balance ");
          $insert = $insert->execute(array("status"=>3,"delivery"=>2,"bank"=>$bank,"mode"=>"Manual","amount"=>$amount,"method"=>7,"note"=>$note,"date"=>date("Y-m-d H:i:s"),"date2"=>date("Y-m-d H:i:s"),"balance"=>$user["balance"],"client_id"=>$user["client_id"] ));
          $update2= $conn->prepare("UPDATE clients SET balance=:balance WHERE client_id=:id ");
          $update2= $update2->execute(array("id"=>$user["client_id"],"balance"=>$amount+$user["balance"] ));
            if( $update2 && $insert ):
              $conn->commit();
               // referralCommission 
                referralCommission($user,$amount,7);
              // referralCommission 
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
              $referrer = site_url("admin/payments/bank");
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
        endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
      elseif( route(2) == "new-online" ):
        foreach ($_POST as $key => $value) {
          $$key = $value;
        }
        if( !isset($method) || $method === '' ):
          $error    = 1;
          $errorText= "Payment method cannot be empty";
          $icon     = "error";
        elseif( empty($amount) ):
          $error    = 1;
          $errorText= "Amount cannot be empty";
          $icon     = "error";
        elseif( !is_numeric($amount) ):
            $error = 1;
            $errorText = "The amount must be a numeric value.";
            $icon = "error";
        elseif( !countRow(["table"=>"clients","where"=>["username"=>$username]]) ):
          $error    = 1;
          $errorText= "User not found";
          $icon     = "error";
        else:
          $user  = $conn->prepare("SELECT * FROM clients WHERE username=:username ");
          $user -> execute(array("username"=>$username));
          $user  = $user->fetch(PDO::FETCH_ASSOC);

          // Fraud detection
          $payment_ip = $user['login_ip'] ?: $_SERVER['REMOTE_ADDR'];
          $risk_check = $conn->prepare("SELECT COUNT(*) as count FROM payments WHERE payment_ip = :ip AND payment_create_date >= NOW() - INTERVAL 1 DAY");
          $risk_check->execute(['ip' => $payment_ip]);
          $payment_count = $risk_check->fetch(PDO::FETCH_ASSOC)['count'];
          $fraud_risk = ($payment_count >= 5) ? 1 : 0;

          $conn->beginTransaction();
          $insert = $conn->prepare("INSERT INTO payments SET payment_status=:status, payment_mode=:mode, payment_amount=:amount, payment_method=:method, payment_delivery=:delivery, payment_note=:note, payment_update_date=:date, payment_create_date=:date2, client_id=:client_id, client_balance=:balance, payment_ip=:ip, fraud_risk=:fraud_risk ");
          
          $insert = $insert->execute(array("status"=>3,"delivery"=>2,"mode"=>"Manuel","amount"=>$amount,"method"=>$method,"note"=>$note,"date"=>date("Y-m-d H:i:s"),"date2"=>date("Y-m-d H:i:s"),"balance"=>$user["balance"],"client_id"=>$user["client_id"], "ip" => $payment_ip, "fraud_risk" => $fraud_risk ));
          $update2= $conn->prepare("UPDATE clients SET balance=:balance WHERE client_id=:id ");
          $update2= $update2->execute(array("id"=>$user["client_id"],"balance"=>$amount+$user["balance"] ));
            if( $update2 && $insert ):
              $conn->commit();
               // referralCommission 
                if( $amount > 0 ){
                  referralCommission($user,$amount,$method);
                }
              // referralCommission 
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
              $referrer = site_url("admin/payments/online");
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
        endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
      elseif( route(2) == "edit-online" ):
        $id       = route(3);
        $payment  = $conn->prepare("SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payment_id=:id ");
        $payment -> execute(array("id"=>$id));
        $payment  = $payment->fetch(PDO::FETCH_ASSOC);
        foreach ($_POST as $key => $value) {
          $$key = $value;
        }
        if( !isset($method) || $method === '' ):
          $error    = 1;
          $errorText= "Payment method cannot be empty";
          $icon     = "error";
        else:
          $conn->beginTransaction();
          $update = $conn->prepare("UPDATE payments SET  payment_method=:method, payment_note=:note, payment_update_date=:date2 WHERE payment_id=:id ");
          $update = $update->execute(array("method"=>$method,"note"=>$note,"date2"=>date("Y-m-d H:i:s"),"id"=>$id ));
            if( $update ):
              $conn->commit();
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
              $referrer = site_url("admin/payments/online");
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
        endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
      endif;

    endif;

    if( route(2)  == "bank" ):
      $statusList = ["all","pending","canceled","completed"];
      if( route(4) && in_array(route(4),$statusList) ):
        $status   = route(4);
      elseif( !route(4) || !in_array(route(4),$statusList) ):
        $status   = "all";
      endif;

      if( isset($_GET["search_type"], $_GET["search"]) && $_GET["search_type"] == "username" && $_GET["search"] && countRow(["table"=>"clients","where"=>["username"=>$_GET["search"]]])):
        $search_where = $_GET["search_type"];
        $search_word  = urldecode($_GET["search"]);
        $clients      = $conn->prepare("SELECT client_id FROM clients WHERE username LIKE '%".$search_word."%' ");
        $clients     -> execute(array());
        $clients      = $clients->fetchAll(PDO::FETCH_ASSOC);
        $id=  "("; foreach ($clients as $client) { $id.=$client["client_id"].","; } if( substr($id,-1) == "," ):  $id = substr($id,0,-1); endif; $id.=")";
        $search       = " payments.client_id IN ".$id;
        $count        = $conn->prepare("SELECT * FROM payments INNER JOIN clients ON clients.client_id = payments.client_id WHERE {$search} && payments.payment_method='7' ");
        $count        -> execute(array());
        $count        = $count->rowCount();
        $search       = "WHERE {$search} && payments.payment_method='7' ";
        $search_link  = "?search=".$search_word."&search_type=".$search_where;
      elseif( $status != "all" ):
        $count          = $conn->prepare("SELECT * FROM payments WHERE payment_method=:method && payment_status=:status ");
        $count        ->execute(array("method"=>7,"status"=>searchStatu($status)));
        $count          = $count->rowCount();
        $search         = "WHERE payments.payment_status='".searchStatu($status)."' && payments.payment_method='7' ";
      elseif( $status == "all" ):
        $count          = $conn->prepare("SELECT * FROM payments WHERE payment_method=:method ");
        $count        ->execute(array("method"=>7));
        $count          = $count->rowCount();
        $search         = "WHERE payments.payment_method='7' ";
      endif;
      $to             = 50;
      $pageCount      = ceil($count/$to); if( $page > $pageCount ): $page = 1; endif;
      $where          = ($page*$to)-$to;
      $paginationArr  = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];
      $payments       = $conn->prepare("SELECT * FROM payments INNER JOIN bank_accounts ON bank_accounts.id=payments.payment_bank INNER JOIN clients ON clients.client_id=payments.client_id $search ORDER BY payments.payment_id DESC LIMIT $where,$to ");
      $payments       -> execute(array());
      $payments       = $payments->fetchAll(PDO::FETCH_ASSOC);
      require admin_view('payments_bank');
    elseif( route(2) == "online" ):

      // Get counts for filters
      $method_counts_raw = $conn->query("SELECT payment_method, COUNT(payment_id) as count FROM payments GROUP BY payment_method")->fetchAll(PDO::FETCH_KEY_PAIR);
      $status_counts_raw = $conn->query("SELECT payment_status, COUNT(payment_id) as count FROM payments GROUP BY payment_status")->fetchAll(PDO::FETCH_KEY_PAIR);
      $fraud_risk_counts_raw = $conn->query("SELECT fraud_risk, COUNT(payment_id) as count FROM payments GROUP BY fraud_risk")->fetchAll(PDO::FETCH_KEY_PAIR);
      $mode_counts_raw_unprocessed = $conn->query("SELECT payment_mode, COUNT(payment_id) as count FROM payments GROUP BY payment_mode")->fetchAll(PDO::FETCH_KEY_PAIR);
      
      $mode_counts_raw = ['Otomatik' => 0, 'Manuel' => 0];
      if (is_array($mode_counts_raw_unprocessed)) {
          foreach ($mode_counts_raw_unprocessed as $mode => $count) {
              if ($mode === 'Otomatik') {
                  $mode_counts_raw['Otomatik'] += $count;
              } else {
                  $mode_counts_raw['Manuel'] += $count;
              }
          }
      }

      $methods_from_db = $conn->query("SELECT id, method_name FROM payment_methods")->fetchAll(PDO::FETCH_ASSOC);
      $all_methods = [];
      foreach($methods_from_db as $m) {
          $all_methods[$m['id']] = $m['method_name'];
      }
      $all_methods['0'] = 'Bonus';
      $all_methods['-1'] = 'Free';

      $status_list = ['1' => 'Pending', '2' => 'Canceled', '3' => 'Completed'];
      $fraud_risk_list = ['0' => 'Low', '1' => 'High'];

      // Build WHERE clause
      $where_clauses = [];
      $query_params = [];

      if (isset($_GET['method']) && $_GET['method'] !== '') {
        $where_clauses[] = "payments.payment_method = :method";
        $query_params['method'] = $_GET['method'];
      }
      if (isset($_GET['status']) && $_GET['status'] !== '') {
        $where_clauses[] = "payments.payment_status = :status";
        $query_params['status'] = $_GET['status'];
      }
      if (isset($_GET['fraud']) && $_GET['fraud'] !== '') {
        $where_clauses[] = "payments.fraud_risk = :fraud";
        $query_params['fraud'] = $_GET['fraud'];
      }
      if (isset($_GET['mode']) && $_GET['mode'] !== '') {
        if ($_GET['mode'] === 'Manuel') {
            $where_clauses[] = "(payments.payment_mode IS NULL OR payments.payment_mode != 'Otomatik')";
        } else {
            $where_clauses[] = "payments.payment_mode = :mode";
            $query_params['mode'] = $_GET['mode'];
        }
      }

      // Handle search
      $search_word = urldecode($_GET['search'] ?? '');
      $search_where = $_GET['search_type'] ?? 'username';
      if (!empty($search_word)) {
          if ($search_where == 'username') {
              $clients = $conn->prepare("SELECT client_id FROM clients WHERE username LIKE :search");
              $clients->execute(['search' => '%' . $search_word . '%']);
              $client_ids = $clients->fetchAll(PDO::FETCH_COLUMN);
              $id_list = !empty($client_ids) ? implode(',', array_map('intval', $client_ids)) : '0';
              $where_clauses[] = "payments.client_id IN (" . $id_list . ")";
          } else {
              $where_clauses[] = "payments." . $search_where . " LIKE :search_word";
              $query_params['search_word'] = '%' . $search_word . '%';
          }
      }

      $search = !empty($where_clauses) ? "WHERE " . implode(' AND ', $where_clauses) : '';

      // Count total results
      $count_query = "SELECT COUNT(payments.payment_id) FROM payments INNER JOIN clients ON clients.client_id = payments.client_id $search";
      $count_stmt = $conn->prepare($count_query);
      $count_stmt->execute($query_params);
      $count = $count_stmt->fetchColumn();

      // Sorting
      $sort_by_allowed = ['payment_id', 'payment_create_date', 'payment_update_date'];
      $sort_by = in_array($_GET['sort'] ?? '', $sort_by_allowed) ? $_GET['sort'] : 'payment_id';
      $sort_dir_allowed = ['asc', 'desc'];
      $sort_dir = in_array(strtolower($_GET['dir'] ?? ''), $sort_dir_allowed) ? strtolower($_GET['dir']) : 'desc';
      $order_by = "ORDER BY $sort_by $sort_dir";

      $to             = 50;
      $pageCount      = ceil($count/$to); if( $page > $pageCount ): $page = 1; endif;
      $where_limit    = ($page*$to)-$to;
      $paginationArr  = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];
      
      $payments_query = "SELECT payments.*, payment_methods.method_name, clients.username 
                       FROM payments 
                       LEFT JOIN payment_methods ON payment_methods.id = payments.payment_method 
                       INNER JOIN clients ON clients.client_id = payments.client_id 
                       $search $order_by LIMIT $where_limit,$to";
      $payments_stmt = $conn->prepare($payments_query);
      $payments_stmt->execute($query_params);
      $payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);

      $link_params = $_GET;
      unset($link_params['url']); // A common practice to remove the routing parameter
      $search_link = '';
      if (!empty($link_params)) {
          $search_link = '?' . http_build_query($link_params);
      }

      require admin_view('payments');
    endif;
