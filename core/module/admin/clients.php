<?php

  if( $user["access"]["users"] != 1  ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  // Initialize safe defaults to avoid undefined variable warnings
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

  if( !route(2) ):
    $page   = 1;
  elseif( is_numeric(route(2)) ):
    $page   = route(2);
  elseif( !is_numeric(route(2)) ):
    $action = route(2);
  endif;

  // CSRF token validation for state-changing POST requests
  if ($_SERVER["REQUEST_METHOD"] === "POST" && !empty($action)) {
      if (
          !isset($_POST["csrf_token"]) ||
          $_POST["csrf_token"] !== ($_SESSION["csrf_token"] ?? "")
      ) {
          echo json_encode([
              "t" => "error",
              "m" => "Invalid security token. Please refresh the page.",
              "s" => "error",
          ]);
          exit();
      }
  }

  if( empty($action) ):
      $statusMap = [
          'active'      => 2,
          'suspended'   => 1,
          'unconfirmed' => 0,
          'malicious'   => 3,
      ];
      $statusLabels = [
          2 => 'Active',
          1 => 'Suspended',
          0 => 'Unconfirmed',
          3 => 'Malicious',
      ];

      $whereConditions = [];
      $executeParams = [];
      $search_word = isset($search_word) ? $search_word : '';
      $search_where = isset($search_where) ? $search_where : 'username';

      if( isset($_GET["search"]) && $_GET["search"] !== '' ):
        $search_where = isset($_GET["search_type"]) ? $_GET["search_type"] : 'username';
        if( $search_where === 'name' ) { $search_where = 'first_name'; }
        $allowedSearchFields = [ 'username', 'email', 'telephone', 'first_name' ];
        if( !in_array($search_where, $allowedSearchFields, true) ) { $search_where = 'username'; }
        $search_word  = $_GET["search"];  // Already decoded by index.php (Task 1)
        $whereConditions[] = "{$search_where} LIKE :search_term";
        $executeParams["search_term"] = "%" . $search_word . "%";
      endif;

      $selectedStatusKeys = [];
      if( isset($_GET['status']) && is_array($_GET['status']) && !empty(array_filter($_GET['status'])) ):
          foreach( $_GET['status'] as $statusKey ):
              if( isset($statusMap[$statusKey]) ):
                  $selectedStatusKeys[] = $statusKey;
              endif;
          endforeach;
      elseif( !isset($_GET['status']) ):
          // Default: show Active, Suspended, Unconfirmed
          $selectedStatusKeys = ['active', 'suspended', 'unconfirmed'];
      endif;

      if( !empty($selectedStatusKeys) ):
          $statusPlaceholders = [];
          $sIdx = 0;
          foreach( $selectedStatusKeys as $statusKey ):
              $phKey = ":status_{$sIdx}";
              $statusPlaceholders[] = $phKey;
              $executeParams[$phKey] = $statusMap[$statusKey];
              $sIdx++;
          endforeach;
          $whereConditions[] = "client_type IN (" . implode(',', $statusPlaceholders) . ")";
      endif;

      if( !empty($whereConditions) ):
          $search = "WHERE " . implode(" AND ", $whereConditions);
      else:
          $search = "";
      endif;

      $count = $conn->prepare("SELECT COUNT(*) FROM clients {$search}");
      $count->execute($executeParams);
      $count = $count->fetchColumn();

      $search_link = "";
      $linkParts = [];
      if( $search_word !== '' ):
          $linkParts[] = "search=" . urlencode($search_word);
          $linkParts[] = "search_type=" . urlencode($search_where);
      endif;
      if( !empty($selectedStatusKeys) ):
          foreach( $selectedStatusKeys as $sk ):
              $linkParts[] = "status[]=" . urlencode($sk);
          endforeach;
      endif;

      $allowedSortBy = ['client_id', 'balance', 'spent', 'client_type', 'register_date', 'login_date', 'coustm_rate', 'discount_count'];
      $allowedSortDir = ['asc', 'desc'];
      $sort_by = 'client_id';
      $sort_dir = 'desc';

      if( isset($_GET['sort_by']) && in_array($_GET['sort_by'], $allowedSortBy, true) && isset($_GET['sort_dir']) && in_array(strtolower($_GET['sort_dir']), $allowedSortDir, true) ):
          $sort_by = $_GET['sort_by'];
          $sort_dir = strtolower($_GET['sort_dir']);
          $linkParts[] = "sort_by=" . urlencode($sort_by);
          $linkParts[] = "sort_dir=" . urlencode($sort_dir);
      endif;

      if( !empty($linkParts) ):
          $search_link = "?" . implode("&", $linkParts);
      endif;

      $to             = 100;
      $pageCount      = ceil($count/$to); if( $page > $pageCount ): $page = 1; endif;
      $where          = ($page*$to)-$to;
      $paginationArr  = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];

      $orderColumn = $sort_by;
      if( $sort_by === 'discount_count' ):
          $orderColumn = "(SELECT COUNT(*) FROM clients_price WHERE clients_price.client_id = clients.client_id)";
      endif;
      $orderBy = "{$orderColumn} " . strtoupper($sort_dir);

      $clients = $conn->prepare("SELECT * FROM clients {$search} ORDER BY {$orderBy} LIMIT {$where},{$to}");
      $clients->execute($executeParams);
      $clients = $clients->fetchAll(PDO::FETCH_ASSOC);

      // Eager-load discount counts for all displayed clients in a single query (prevents N+1)
      $clientIds = array_column($clients, 'client_id');
      $discountCounts = [];
      if (!empty($clientIds)) {
          $placeholders = implode(',', array_fill(0, count($clientIds), '?'));
          $dcStmt = $conn->prepare("SELECT client_id, COUNT(*) as cnt FROM clients_price WHERE client_id IN ({$placeholders}) GROUP BY client_id");
          $dcStmt->execute(array_values($clientIds));
          foreach ($dcStmt->fetchAll(PDO::FETCH_ASSOC) as $dcRow) {
              $discountCounts[(int)$dcRow['client_id']] = (int)$dcRow['cnt'];
          }
      }

      $statusCounts = [];
      $statusCountsRaw = $conn->query("SELECT client_type, COUNT(*) as cnt FROM clients GROUP BY client_type")->fetchAll(PDO::FETCH_KEY_PAIR);
      foreach( $statusMap as $key => $val ):
          $statusCounts[$key] = isset($statusCountsRaw[$val]) ? $statusCountsRaw[$val] : 0;
      endforeach;

      require admin_view('clients');



  elseif( $action == "new" ):
      if( $_POST ):

        $isim       = $_POST["first_name"];
        $soyisim    = $_POST["last_name"];
        $email      = $_POST["email"];
        $username   = $_POST["username"];
        $pass       = $_POST["password"];
        $tel        = $_POST["telephone"];
        if( empty($tel) && isset($_POST["country_code"], $_POST["phone_number"]) ){
            $tel = $_POST["country_code"] . preg_replace('/\D/', '', $_POST["phone_number"]);
        }

        // Initialize access array to prevent undefined variable
        $access = [];

    if($settings["guard_roles_status"] == 2 && $settings["guard_system_status"] == 2){

        if($settings["guard_roles_type"] == 2 ){
                 guardDeleteAllRoles();

        $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
        $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> All authorizations have been taken for the transaction.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));

        }elseif($settings["guard_roles_type"] == 1){
                 guardLogout();
        $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
        $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> Member session has been terminated because the transaction has been completed.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));

             }

    }else{

        if($user["access"]["admins"]):
          $access     = $_POST["access"];
          $admin      = $_POST["access"]["admin_access"];
        endif;

    }
        $access["allowed_payment_methods"] = isset($_POST["allowed_payment_methods"]) ? array_map('intval', $_POST["allowed_payment_methods"]) : [];

        $debit      = $_POST["balance_type"];
        $debit_limit= $_POST["debit_limit"];

        if( !email_check($email) ){
          $error      = 1;
          $errorText  = "Please enter valid email format.";
          $icon     = "error";
        }elseif( userdata_check("email",$email) ){
          $error      = 1;
          $errorText  = "The email address you entered is being used.";
          $icon     = "error";
        }elseif( !username_check($username) ){
          $error      = 1;
          $errorText  = "Username must contain at least 4 and maximum 32 characters including letters and numbers.";
          $icon     = "error";
        }elseif( userdata_check("username",$username) ){
          $error      = 1;
          $errorText  = "The username you specified is in use.";
          $icon     = "error";
        }elseif( $settings["skype_area"] == 2 && empty($tel)){
            $error      = 1;
            $errorText  = "Phone number cannot be empty";
            $icon     = "error";
        }elseif( strlen($pass) < 8 ){
          $error      = 1;
          $errorText  = "Password must be at least 8 characters.";
          $icon     = "error";
        }else{
          $apikey = CreateApiKey($_POST);
          $conn->beginTransaction();
          $insert = $conn->prepare("INSERT INTO clients SET first_name=:name, last_name=:lname, balance_type=:balance_type, debit_limit=:debit_limit,  username=:username, email=:email, password=:pass, telephone=:phone, register_date=:date, apikey=:key, access=:access ");
          $insert = $insert-> execute(array("name"=>$isim,"lname"=>$soyisim,"debit_limit"=>$debit_limit,"balance_type"=>$debit,"username"=>$username,"email"=>$email,"pass"=>password_hash($pass, PASSWORD_BCRYPT),"phone"=>$tel,"date"=>date("Y.m.d H:i:s"),'key'=>$apikey,'access'=>json_encode($access) ));
          if( $insert ):
            $conn->commit();
            $referrer   = site_url("admin/clients");
            $success    = 1;
            $successText= "User created successfully.";
            $icon       = "success";
          else:
            $conn->rollBack();
            $error    = 1;
            $errorText= "Operation failed";
            $icon     = "error";
          endif;
        }
        $outMsg = ($success ?? 0) ? ($successText ?? '') : ($errorText ?? '');
        echo json_encode(["t"=>"error","m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
      endif;
  elseif( $action == "edit" ):
    $username  = route(3);
    if( !countRow(["table"=>"clients","where"=>["username"=>$username]]) ): header("Location:".site_url("admin/clients")); exit(); endif;
    $client_detail  = getRow(["table"=>"clients","where"=>["username"=>$username]]);
    $client_access  = json_decode($client_detail["access"],true);
        if( $_POST ):
          $isim       = $_POST["first_name"] ?? '';
          $soyisim    = $_POST["last_name"] ?? '';
          $new_username  = $_POST["username"] ?? '';
          $email      = $_POST["email"] ?? '';
          $tel        = $_POST["telephone"] ?? '';
          if( empty($tel) && isset($_POST["country_code"], $_POST["phone_number"]) ){
              $tel = $_POST["country_code"] . preg_replace('/\D/', '', $_POST["phone_number"]);
          }
          // Initialize $access from existing client data to prevent undefined variable
          $access     = $client_access;

      if($settings["guard_roles_status"] == 2 && $settings["guard_system_status"] == 2){

        if($settings["guard_roles_type"] == 2 ){
                 guardDeleteAllRoles();

        $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
        $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> All authorizations have been taken for the transaction.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));

        }elseif($settings["guard_roles_type"] == 1){
                 guardLogout();
        $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
        $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> Member session has been terminated because the transaction has been completed.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));

             }

    }else{

        if($user["access"]["admins"]):
          $access     = $_POST["access"];
          $admin      = $_POST["access"]["admin_access"];
        endif;

    }
        $access["allowed_payment_methods"] = isset($_POST["allowed_payment_methods"]) ? array_map('intval', $_POST["allowed_payment_methods"]) : [];


          $debit      = $_POST["balance_type"];
          $debit_limit= $_POST["debit_limit"];

          $stmtEmailCheck = $conn->prepare("SELECT client_id FROM clients WHERE username != :username AND email = :email");
          $stmtEmailCheck->execute(['username' => $username, 'email' => $email]);

          // Check if new username is taken by a DIFFERENT user (allow keeping same username)
          $stmtUsernameCheck = $conn->prepare("SELECT client_id FROM clients WHERE username = :new_username AND username != :old_username");
          $stmtUsernameCheck->execute(['new_username' => $new_username, 'old_username' => $username]);

          if( !email_check($email) ){
            $error      = 1;
            $errorText  = "Please enter valid email format.";
            $icon     = "error";
          }elseif( $stmtEmailCheck->rowCount() ){
            $error      = 1;
            $errorText  = "The email address you entered is being used.";
            $icon     = "error";
          }elseif( !username_check($new_username) ){
            $error      = 1;
            $errorText  = "Username must contain at least 4 and maximum 32 characters including letters and numbers.";
            $icon     = "error";
          }elseif( $stmtUsernameCheck->rowCount() ){
            $error      = 1;
            $errorText  = "That username is already taken by another user.";
            $icon     = "error";
          }elseif( $settings["skype_area"] == 2 && empty($tel) ){
            $error      = 1;
            $errorText  = "Phone number cannot be empty";
            $icon     = "error";
          }else{
            $apikey = CreateApiKey($_POST);
            $conn->beginTransaction();
            $insert = $conn->prepare("UPDATE clients SET first_name=:name, last_name=:lname, username=:username, balance_type=:balance_type, debit_limit=:debit_limit, email=:email, telephone=:phone, access=:access WHERE username=:id ");
            $insert = $insert-> execute(array("id"=>route(3),"name"=>$isim,"lname"=>$soyisim,"username"=>$new_username,"balance_type"=>$debit,"debit_limit"=>$debit_limit,"email"=>$email,"phone"=>$tel,'access'=>json_encode($access) ));
            if( $insert ):
              $conn->commit();
              $referrer    = site_url("admin/clients");
              $success     = 1;
              $successText = "User updated successfully.";
              $icon        = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
          }
          $outMsg = ($success ?? 0) ? ($successText ?? '') : ($errorText ?? '');
          echo json_encode(["t"=>"error","m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
        endif;
  elseif( $action == "pass" ):
    $username  = route(3);
    if( !countRow(["table"=>"clients","where"=>["username"=>$username]]) ): header("Location:".site_url("admin/clients")); exit(); endif;
    $client_detail  = getRow(["table"=>"clients","where"=>["username"=>$username]]);
    $client_access  = json_decode($client_detail["access"],true);
        if( $_POST ):
          $password = $_POST["password"];

          if( strlen($password) < 8 ){
            $error      = 1;
            $errorText  = "Password must be at least 8 characters.";
            $icon       = "error";
          }else{
            $conn->beginTransaction();
            $insert = $conn->prepare("UPDATE clients SET password=:pass WHERE username=:id ");
            $insert = $insert-> execute(array("id"=>route(3),"pass"=>password_hash($password, PASSWORD_BCRYPT) ));
            if( $insert ):
              $conn->commit();
              $referrer = site_url("admin/clients");
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
          }
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
        endif;
  elseif( $action == "export" ):
      if( $_POST ):
        $format        = $_POST["format"] ?? 'json'; // json, csv, xml
        $export_status = $_POST["client_status"] ?? '-1';
        $email_status  = $_POST["email_status"] ?? 'all';
        $export_cols   = $_POST["exportcolumn"] ?? [];

        // Build WHERE clause for export filters
        $conditions = [];
        $exportParams = [];

        // client_status now maps directly: 0=Passive (client_type=1), 1=Active (client_type=2)
        if ($export_status === '0') {
            $conditions[] = "client_type = :ct";
            $exportParams['ct'] = 1;
        } elseif ($export_status === '1') {
            $conditions[] = "client_type = :ct";
            $exportParams['ct'] = 2;
        }

        // Email status: maps to email_approved column (1=approved, 0=unapproved)
        // Note: The DB column mapping depends on actual schema — using field existence pattern
        if ($email_status === '1') {
            $conditions[] = "email_approved = 0";
        } elseif ($email_status === '2') {
            $conditions[] = "email_approved = 1";
        }

        $exportWhere = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

        // Build column list respecting exportcolumn checkboxes
        $allColumns = [
            'client_id' => 'client_id',
            'email' => 'email',
            'name' => "CONCAT(first_name, ' ', last_name) AS name",
            'username' => 'username',
            'telephone' => 'telephone',
            'balance' => 'balance',
            'spent' => 'spent',
            'register_date' => 'register_date',
            'login_date' => 'login_date',
        ];

        if (!empty($export_cols)) {
            $selectedCols = [];
            foreach ($allColumns as $key => $col) {
                if (isset($export_cols[$key]) && $export_cols[$key] == '1') {
                    $selectedCols[] = $col;
                }
            }
            // Always include client_id as fallback
            if (empty($selectedCols)) {
                $selectedCols = array_values($allColumns);
            }
        } else {
            $selectedCols = array_values($allColumns);
        }
        $colStr = implode(", ", $selectedCols);

        $row = $conn->prepare("SELECT {$colStr} FROM clients {$exportWhere} ORDER BY client_id DESC");
        $row->execute($exportParams);
        $rows = $row->fetchAll(PDO::FETCH_ASSOC);

        if ($format == "json") {
            $fp = fopen('users.json', 'w');
            fwrite($fp, json_encode($rows, JSON_PRETTY_PRINT));
            fclose($fp);
            force_download('users.json');
            unlink('users.json');
            exit();
        } elseif ($format == "csv") {
            $fp = fopen('users.csv', 'w');
            if (!empty($rows)) {
                fputcsv($fp, array_keys($rows[0]));
                foreach ($rows as $r) { fputcsv($fp, $r); }
            }
            fclose($fp);
            force_download('users.csv');
            unlink('users.csv');
            exit();
        }
      endif;
      elseif( $action == "set_discount" ):
$id = route(3);
        if( $_POST ):
          $coustm_rate = $_POST["coustm_rate"];

            $conn->beginTransaction();
            $insert = $conn->prepare("UPDATE clients SET coustm_rate=:coustm_rate WHERE client_id=:id ");
            $insert = $insert-> execute(array("coustm_rate"=>$coustm_rate ,"id"=>$id));
            // $conn->commit();
            if( $insert ):
              $conn->commit();
              $referrer = site_url("admin/clients");
              $error    = 1;
              $errorText= "Success";
              $icon     = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Failed";
              $icon     = "error";
            endif;

          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
        endif;

  elseif( $action == "price" ):
    if( $_POST ):
      $client = route(3);
      foreach( $_POST["price"] as $id => $price ):
        if( $price == null ):
          $delete = $conn->prepare("DELETE FROM clients_price WHERE client_id=:client AND service_id=:service");
          $delete->execute(array("service"=>$id,"client"=>$client));
        elseif( getRow(["table"=>"clients_price","where"=>["client_id"=>$client,"service_id"=>$id] ]) ):
          $update = $conn->prepare("UPDATE clients_price SET service_price=:price WHERE service_id=:service AND client_id=:client");
          $update->execute(["service" => $id, "client" => $client, "price" => $price]);
        else:
          $insert = $conn->prepare("INSERT INTO clients_price SET client_id=:client, service_price=:price, service_id=:service ");
          $insert->execute(array("service"=>$id,"client"=>$client,"price"=>$price));
        endif;
      endforeach;
      $error    = 1;
      $errorText= "Transaction successful";
      $icon     = "success";
      echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
      exit();
    endif;
    $username  = route(3);
    if( !countRow(["table"=>"clients","where"=>["username"=>$username]]) ): header("Location:".site_url("admin/clients")); exit(); endif;
    $client_detail  = getRow(["table"=>"clients","where"=>["username"=>$username]]);
    $client_access  = json_decode($client_detail["access"],true);
    $services       = $conn->prepare("SELECT * FROM services ORDER BY service_id ASC ");
    $services->execute(array());
    $services       = $services->fetchAll(PDO::FETCH_ASSOC);
    $serviceList    = [];
      foreach ($services as $service) {
        $price  = getRow(["table"=>"clients_price","where"=>["service_id"=>$service["service_id"],"client_id"=>$client_detail["client_id"]]]);
        $service["client_price"]  = $price["service_price"];
        array_push($serviceList,$service);
      }
  elseif( $action == "active" ):
    // Require POST for state-changing action
    if ($_SERVER["REQUEST_METHOD"] !== "POST") { header("Location:".site_url("admin/clients")); exit(); }
    $client_id  = route(3);
    if( countRow(["table"=>"clients","where"=>["client_id"=>$client_id,"client_type"=>2]]) ): header("Location:".site_url("admin/clients")); exit(); endif;
    $update = $conn->prepare("UPDATE clients SET client_type=:type WHERE client_id=:id ");
    $update->execute(array("type"=>2,"id"=>$client_id));
      if( $update ):
        $_SESSION["client"]["data"]["success"]    = 1;
        $_SESSION["client"]["data"]["successText"]= "Transaction successful";
      else:
        $_SESSION["client"]["data"]["error"]    = 1;
        $_SESSION["client"]["data"]["errorText"]= "Operation failed";
      endif;
    header("Location:".site_url("admin/clients"));
  elseif( $action == "deactive" ):
    // Require POST for state-changing action
    if ($_SERVER["REQUEST_METHOD"] !== "POST") { header("Location:".site_url("admin/clients")); exit(); }
    $client_id  = route(3);
    if( countRow(["table"=>"clients","where"=>["client_id"=>$client_id,"client_type"=>1]]) ): header("Location:".site_url("admin/clients")); exit(); endif;
    $update = $conn->prepare("UPDATE clients SET client_type=:type WHERE client_id=:id ");
    $update->execute(array("type"=>1,"id"=>$client_id));
      if( $update ):
        $_SESSION["client"]["data"]["success"]    = 1;
        $_SESSION["client"]["data"]["successText"]= "Transaction successful";
      else:
        $_SESSION["client"]["data"]["error"]    = 1;
        $_SESSION["client"]["data"]["errorText"]= "Operation failed";
      endif;
      header("Location:".site_url("admin/clients"));
  elseif( $action == "del_price" ):
    // Require POST for state-changing action
    if ($_SERVER["REQUEST_METHOD"] !== "POST") { header("Location:".site_url("admin/clients")); exit(); }
    $client_id  = route(3);
    if( !countRow(["table"=>"clients_price","where"=>["client_id"=>$client_id]]) ): $_SESSION["client"]["data"]["error"]    = 1; $_SESSION["client"]["data"]["errorText"]= "Member pricing not found."; header("Location:".site_url("admin/clients")); exit(); endif;
    $delete = $conn->prepare("DELETE FROM clients_price  WHERE client_id=:id ");
    $delete->execute(array("id"=>$client_id));
      if( $delete ):
        $_SESSION["client"]["data"]["success"]    = 1;
        $_SESSION["client"]["data"]["successText"]= "Transaction successful";
      else:
        $_SESSION["client"]["data"]["error"]    = 1;
        $_SESSION["client"]["data"]["errorText"]= "Operation failed";
      endif;
    header("Location:".site_url("admin/clients"));
  elseif( $action == "change_apikey" ):
    // Require POST for state-changing action
    if ($_SERVER["REQUEST_METHOD"] !== "POST") { header("Location:".site_url("admin/clients")); exit(); }
    $client_id  = (int)route(3);
    // Guard: redirect if client does not exist
    if( !countRow(["table"=>"clients","where"=>["client_id"=>$client_id]]) ):
        header("Location:".site_url("admin/clients")); exit();
    endif;
    $client_detail  = getRow(["table"=>"clients","where"=>["client_id"=>$client_id]]);
    $apikey     = CreateApiKey(["email"=>$client_detail["email"],"username"=>$client_detail["username"]]);
    $update = $conn->prepare("UPDATE clients SET apikey=:key WHERE client_id=:id ");
    $update->execute(array("key"=>$apikey,"id"=>$client_id));
      if( $update ):
        $_SESSION["client"]["data"]["success"]    = 1;
        $_SESSION["client"]["data"]["successText"]= "Transaction successful";
      else:
        $_SESSION["client"]["data"]["error"]    = 1;
        $_SESSION["client"]["data"]["errorText"]= "Operation failed";
      endif;
      header("Location:".site_url("admin/clients"));

  elseif( $action == "login" ):
    // Require POST for state-changing action (impersonation)
    if ($_SERVER["REQUEST_METHOD"] !== "POST") { header("Location:".site_url("admin/clients")); exit(); }
    $client_id  = route(3);

    $client_detail  = getRow(["table"=>"clients","where"=>["client_id"=>$client_id]]);

    // Clear current admin session data
    unset($_SESSION["neira_userid"]);
    unset($_SESSION["neira_userlogin"]);

    // Expire old cookies
    royalpanel_setcookie("u_id", "", time()-(60*60*24*7));
    royalpanel_setcookie("u_login", "", time()-(60*60*24*7));
    // SECURITY: Clear stale u_password cookie if it exists
    if (isset($_COOKIE['u_password'])) {
        royalpanel_setcookie('u_password', '', time() - 3600);
    }

    // Set new cookies for the target client
    royalpanel_setcookie("u_id", (string)$client_detail["client_id"], strtotime('+7 days'));
    royalpanel_setcookie("u_login", "ok", strtotime('+7 days'));

    // Set session for the target client
    $_SESSION["neira_userlogin"]      = 1;
    $_SESSION["neira_userid"]         = $client_detail["client_id"];

    header("Location:".site_url(""));
    exit();
  elseif( $action == "secret_category" ):
    // Require POST with CSRF for state-changing toggle
    $client = (int)route(3);
    $type   = $_POST["type"] ?? '';
    $id     = (int)($_POST["id"] ?? 0);
      if( $type == "on" ):
        $search = $conn->prepare("SELECT COUNT(*) FROM clients_category WHERE client_id = :client AND category_id = :c_id");
        $search->execute(["client" => $client, "c_id" => $id]);
        if( !$search->fetchColumn() ):
          $insert = $conn->prepare("INSERT INTO clients_category SET client_id = :client, category_id = :c_id");
          $insert->execute(["client" => $client, "c_id" => $id]);
            if( $insert ):
              header('Content-Type: application/json'); echo json_encode(1);
            else:
              header('Content-Type: application/json'); echo json_encode(0);
            endif;
        else:
          header('Content-Type: application/json');
          echo json_encode(0);
        endif;
      elseif( $type == "off" ):
        $search = $conn->prepare("SELECT COUNT(*) FROM clients_category WHERE client_id = :client AND category_id = :c_id");
        $search->execute(["client" => $client, "c_id" => $id]);
        if( $search->fetchColumn() ):
          $delete = $conn->prepare("DELETE FROM clients_category WHERE client_id = :client AND category_id = :c_id");
          $delete->execute(["client" => $client, "c_id" => $id]);
            if( $delete ):
              header('Content-Type: application/json'); echo json_encode(1);
            else:
              header('Content-Type: application/json'); echo json_encode(0);
            endif;
          else:
            header('Content-Type: application/json');
            echo json_encode(0);
          endif;
      endif;
  elseif( $action == "secret_service" ):
    // Require POST with CSRF for state-changing toggle
    $client = (int)route(3);
    $type   = $_POST["type"] ?? '';
    $id     = (int)($_POST["id"] ?? 0);
      if( $type == "on" ):
        $search = $conn->prepare("SELECT COUNT(*) FROM clients_service WHERE client_id = :client AND service_id = :c_id");
        $search->execute(["client" => $client, "c_id" => $id]);
        if( !$search->fetchColumn() ):
          $insert = $conn->prepare("INSERT INTO clients_service SET client_id = :client, service_id = :c_id");
          $insert->execute(["client" => $client, "c_id" => $id]);
            if( $insert ):
              header('Content-Type: application/json'); echo json_encode(1);
            else:
              header('Content-Type: application/json'); echo json_encode(0);
            endif;
          else:
            header('Content-Type: application/json');
            echo json_encode(0);
        endif;
      elseif( $type == "off" ):
        $search = $conn->prepare("SELECT COUNT(*) FROM clients_service WHERE client_id = :client AND service_id = :c_id");
        $search->execute(["client" => $client, "c_id" => $id]);
        if( $search->fetchColumn() ):
          $delete = $conn->prepare("DELETE FROM clients_service WHERE client_id = :client AND service_id = :c_id");
          $delete->execute(["client" => $client, "c_id" => $id]);
            if( $delete ):
              header('Content-Type: application/json'); echo json_encode(1);
            else:
              header('Content-Type: application/json'); echo json_encode(0);
            endif;
        else:
          header('Content-Type: application/json');
          echo json_encode(0);
        endif;
      endif;
  elseif( $action == "alert" ):
          if($settings["guard_notify_status"] == 2 && $settings["guard_system_status"] == 2){

        if($settings["guard_notify_type"] == 2 ){
                 guardDeleteAllRoles();

        $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
        $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> All authorizations have been taken for the transaction.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));

        }elseif($settings["guard_notify_type"] == 1){
                 guardLogout();
        $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
        $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> Member session has been terminated because the transaction has been completed.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));

             }

    }else{

    $subject  = $_POST["subject"];
    $type     = $_POST["alert_type"];
    $message  = $_POST["message"];
    $targetUser   = $_POST["user_type"]; // Renamed to avoid shadowing global $user
    $username     = $_POST["username"];
      if( $targetUser == "secret" && !getRow(["table"=>"clients","where"=>["username"=>$username]]) ):
        $error    = 1;
        $errorText= "User not found";
        $icon     = "error";
      elseif( empty($message) ):
        $error    = 1;
        $errorText= "Notification Message cannot be empty";
        $icon     = "error";
      elseif( $type == "email" && $targetUser == "all" ):

    ## tüm üyelerin bilgilerini aldık başla ##


        $users  = $conn->prepare("SELECT * FROM clients ");
        $users->execute(array());
        $users  = $users->fetchAll(PDO::FETCH_ASSOC);
        $email= array();

        foreach ($users as $clientUser):
          $email[]  = $clientUser["email"];
        endforeach;


    ## tüm üyelerin bilgilerini aldık bitiş ##

    ## mail gönder başla ##
       sendMail(["subject"=>$subject,"body"=>$message,"mail"=>$email]);
    ## mail gönder bitiş ##

    ## başarılı sonuç başla ##
        $error    = 1;
        $errorText= "Transaction successful";
        $icon     = "success";
    ## başarılı sonuç bitiş ##

      elseif( $type == "email" && $targetUser == "secret" ):
        $targetClient = getRow(["table"=>"clients","where"=>["username"=>$username]]);
        if( sendMail(["subject"=>$subject,"body"=>$message,"mail"=>$targetClient["email"]]) ):
          $error    = 1;
          $errorText= "Transaction successful";
          $icon     = "success";
        else:
          $error    = 1;
          $errorText= "Operation failed";
          $icon     = "error";
        endif;
      elseif( $type == "sms" && $targetUser == "secret" ):
          $targetClient = getRow(["table"=>"clients","where"=>["username"=>$username]]);
          $sms = SMSUser($targetClient["telephone"],$message);
            if( $sms ):
              $error    = 1;
              $errorText= "Transaction successful";
              $icon     = "success";
            else:
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            endif;
      elseif( $type == "sms" && $targetUser == "all" ):
        $users  = $conn->prepare("SELECT * FROM clients ");
        $users->execute(array());
        $users  = $users->fetchAll(PDO::FETCH_ASSOC);
        $tel    = "";
        foreach ($users as $clientUser):
          $tel .= "<no>".$clientUser["telephone"]."</no>";
        endforeach;
        $sms = SMSToplu($tel,$message);
          if( $sms ):
            $error    = 1;
            $errorText= "Transaction successful";
            $icon     = "success";
          else:
            $error    = 1;
            $errorText= "Operation failed";
            $icon     = "error";
          endif;
      endif;
      echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);


    }

  elseif( $action == "multi-action" ):
    $selectedClients = $_POST["client"] ?? [];
    $bulk = $_POST["bulkStatus"] ?? "";

    if (empty($selectedClients)) {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Please select at least one client.";
        header("Location:" . site_url("admin/clients"));
        exit();
    }

    $clientIds = array_keys($selectedClients);

    switch ($bulk) {
        case "active":
            $update = $conn->prepare("UPDATE clients SET client_type = 2 WHERE client_id = :id");
            foreach ($clientIds as $id) {
                $update->execute(["id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = count($clientIds) . " client(s) activated.";
            break;

        case "deactive":
            $update = $conn->prepare("UPDATE clients SET client_type = 1 WHERE client_id = :id");
            foreach ($clientIds as $id) {
                $update->execute(["id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = count($clientIds) . " client(s) suspended.";
            break;

        case "del_price":
            $delete = $conn->prepare("DELETE FROM clients_price WHERE client_id = :id");
            foreach ($clientIds as $id) {
                $delete->execute(["id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Discounts reset for " . count($clientIds) . " client(s).";
            break;

        case "delete":
            // Transactional bulk delete: all-or-nothing
            try {
                $conn->beginTransaction();
                $deletePrices = $conn->prepare("DELETE FROM clients_price WHERE client_id = :id");
                $deleteClient = $conn->prepare("DELETE FROM clients WHERE client_id = :id");
                foreach ($clientIds as $id) {
                    $deletePrices->execute(["id" => (int)$id]);
                    $deleteClient->execute(["id" => (int)$id]);
                }
                $conn->commit();
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = count($clientIds) . " client(s) deleted.";
            } catch (Exception $e) {
                $conn->rollBack();
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Bulk delete failed: some clients have dependent records.";
                error_log("[AUDIT] Bulk delete rollback: " . $e->getMessage());
            }
            break;

        default:
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Unknown bulk action.";
            break;
    }

    header("Location:" . site_url("admin/clients"));
    exit();

  endif;
