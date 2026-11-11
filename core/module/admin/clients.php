<?php

  // While impersonating, $user is the client, so only the hand-back endpoint may run.
  $impersonating = !empty($_SESSION["admin_impersonation"]["admin_id"]);

  if (
      empty($user["access"]["users"]) &&
      !($impersonating && (string)route(2) === "exit_impersonation")
  ) {
    header("Location:".site_url("admin"));
    exit();
  }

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
  $page         = 1;
  $action       = '';
  $icon         = '';
  $prunedKeys   = [];

  if (isset($_SESSION["client"]["data"]) && is_array($_SESSION["client"]["data"])) {
    $flash = $_SESSION["client"]["data"];
    foreach (["success", "error", "successText", "errorText"] as $flashKey) {
      if (array_key_exists($flashKey, $flash)) {
        $$flashKey = $flash[$flashKey];
      }
    }
    unset($_SESSION["client"]);
  }

  $actorId      = (int)($user["client_id"] ?? 0);
  $isSuperAdmin = !empty($user["access"]["admins"]);

  if (!function_exists("clientsAccessArray")) {
    function clientsAccessArray($row)
    {
      if (!is_array($row)) {
        return [];
      }
      $access = $row["access"] ?? [];
      if (is_string($access)) {
        $access = json_decode($access, true);
      }
      return is_array($access) ? $access : [];
    }
  }

  if (!function_exists("clientsTargetIsAdmin")) {
    function clientsTargetIsAdmin($row)
    {
      return !empty(clientsAccessArray($row)["admin_access"]);
    }
  }

  if (!function_exists("clientsSanitizeAccess")) {
    // Keep in sync with $knownAccessKeys in ajax_handlers/edit_user.php.
    function clientsSanitizeAccess($posted, $allowAdmin, &$pruned = null, $stored = [])
    {
      if (!is_array($posted)) {
        $posted = [];
      }
      if (!is_array($stored)) {
        $stored = [];
      }
      $allowed = [
        "users", "orders", "subscriptions", "dripfeed", "tasks", "services",
        "payments", "payments_settings", "bank_accounts", "payments_bonus",
        "currency_settings", "tickets", "pages", "blog", "menu",
        "subject", "general_settings", "providers", "modules", "themes",
        "language", "alert_settings", "logs", "provider_logs", "guard_logs",
        "admins", "fake_order_settings", "reports", "child_panels",
        "update-prices", "kuponlar", "refill", "broadcasts",
      ];
      $clean = [];
      foreach ($allowed as $key) {
        if (!$allowAdmin && $key === "admins") {
          continue;
        }
        if (!empty($posted[$key])) {
          $clean[$key] = 1;
        }
      }
      if ($allowAdmin) {
        $clean["admin_access"] = !empty($posted["admin_access"]) ? 1 : 0;
      }
      // Keys the account already had or that were submitted, but which no code
      // reads, are dropped. Report them so the change is not silent.
      $protected = array_merge($allowed, ["admin_access", "allowed_payment_methods"]);
      $pruned = [];
      foreach (array_unique(array_merge(array_keys($posted), array_keys($stored))) as $key) {
        if (!in_array($key, $protected, true)) {
          $pruned[] = (string)$key;
        }
      }
      return $clean;
    }
  }

  if (!function_exists("clientsAudit")) {
    function clientsAudit($conn, $clientId, $actionText, $ip = null)
    {
      try {
        $stmt = $conn->prepare(
          "INSERT INTO client_report SET client_id=:client_id, action=:action, report_ip=:ip, report_date=:date",
        );
        $stmt->execute([
          "client_id" => (int)$clientId,
          "action" => (string)$actionText,
          "ip" => $ip ?: GetIP(),
          "date" => date("Y-m-d H:i:s"),
        ]);
      } catch (Throwable $e) {
        error_log("clients audit failed: " . $e->getMessage());
      }
    }
  }

  $route2 = route(2);
  if ($route2 === false || $route2 === null || $route2 === "") {
    $page = 1;
  } elseif (is_numeric($route2)) {
    $page = max(1, (int)$route2);
  } else {
    $action = (string)$route2;
  }

  // Every controller action on this page changes state and must be submitted by POST.
  if ($action !== "" && $_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location:".site_url("admin/clients"));
    exit();
  }

  // CSRF token validation for state-changing POST requests
  if ($action !== "" && $_SERVER["REQUEST_METHOD"] === "POST") {
      $postedToken  = $_POST["csrf_token"] ?? "";
      $sessionToken = $_SESSION["csrf_token"] ?? "";
      if (
          !is_string($postedToken) ||
          !is_string($sessionToken) ||
          $postedToken === "" ||
          $sessionToken === "" ||
          !hash_equals($sessionToken, $postedToken)
      ) {
          echo json_encode([
              "t" => "error",
              "m" => "Invalid security token. Please refresh the page.",
              "s" => "error",
              "status" => "error",
          ]);
          exit();
      }
  }

  if( empty($action) ):
      // clients.client_type is an enum of '1' (suspended) and '2' (active).
      $statusMap = [
          'active'      => 2,
          'suspended'   => 1,
      ];
      $statusLabels = [
          2 => 'Active',
          1 => 'Suspended',
      ];

      $whereConditions = [];
      $executeParams = [];

      if( isset($_GET["search"]) && trim((string)$_GET["search"]) !== '' ):
        $search_where = isset($_GET["search_type"]) ? (string)$_GET["search_type"] : 'username';
        $allowedSearchFields = [ 'username', 'name', 'email', 'telephone' ];
        if( !in_array($search_where, $allowedSearchFields, true) ) { $search_where = 'username'; }
        $search_word  = trim((string)$_GET["search"]);
        $searchColumn = $search_where === 'name'
            ? "CONCAT(first_name, ' ', last_name)"
            : $search_where;
        $whereConditions[] = "{$searchColumn} LIKE :search_term";
        $executeParams["search_term"] = "%" . $search_word . "%";
      endif;

      $selectedStatusKeys = [];
      if( isset($_GET['status']) && is_array($_GET['status']) && !empty(array_filter($_GET['status'])) ):
          foreach( $_GET['status'] as $statusKey ):
              if( is_string($statusKey) && isset($statusMap[$statusKey]) && !in_array($statusKey, $selectedStatusKeys, true) ):
                  $selectedStatusKeys[] = $statusKey;
              endif;
          endforeach;
      elseif( !isset($_GET['status']) || !is_array($_GET['status']) ):
          // Default: no status restriction (both active and suspended)
          $selectedStatusKeys = ['active', 'suspended'];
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
      $pageCount      = max(1, (int)ceil($count / $to));
      if( $page > $pageCount ): $page = $pageCount; endif;
      $where          = ($page - 1) * $to;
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

      $totalsStmt = $conn->query("SELECT COALESCE(SUM(balance), 0) AS total_balance, COALESCE(SUM(spent), 0) AS total_spent FROM clients");
      $totalsRow = $totalsStmt ? $totalsStmt->fetch(PDO::FETCH_ASSOC) : [];
      $totalUserBalance = (float)($totalsRow["total_balance"] ?? 0);
      $totalUserSpent = (float)($totalsRow["total_spent"] ?? 0);

      if (!function_exists("formatTotalNumber")) {
          function formatTotalNumber($val)
          {
              $floatVal = (float)$val;
              if ($floatVal == 0) {
                  return "0.00";
              }
              $str = number_format($floatVal, 4, ".", "");
              $str = rtrim($str, "0");
              $str = rtrim($str, ".");
              if (strpos($str, ".") === false) {
                  $str .= ".00";
              } elseif (strlen(substr(strrchr($str, "."), 1)) === 1) {
                  $str .= "0";
              }
              return $str;
          }
      }
      $displayTotalBalance = formatTotalNumber($totalUserBalance);
      $displayTotalSpent = formatTotalNumber($totalUserSpent);

      require admin_view('clients');



  elseif( $action == "new" ):
      if( $_POST ):

        $isim       = trim((string)($_POST["first_name"] ?? ''));
        $soyisim    = trim((string)($_POST["last_name"] ?? ''));
        $email      = trim((string)($_POST["email"] ?? ''));
        $username   = trim((string)($_POST["username"] ?? ''));
        $pass       = (string)($_POST["password"] ?? '');
        $tel        = trim((string)($_POST["telephone"] ?? ''));
        if( $tel === '' && isset($_POST["country_code"], $_POST["phone_number"]) ){
            $cc  = preg_replace('/[^0-9+]/', '', (string)$_POST["country_code"]);
            $num = preg_replace('/\D/', '', (string)$_POST["phone_number"]);
            $tel = $cc . $num;
        }
        $tel = preg_replace('/[\s\-\(\)]/', '', $tel);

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

    }elseif( $isSuperAdmin ){
        // Only administrators with the "admins" permission may grant admin access.
        $access = clientsSanitizeAccess($_POST["access"] ?? [], true);
    }

        $allowedPm = $_POST["allowed_payment_methods"] ?? [];
        $access["allowed_payment_methods"] = [];
        if( is_array($allowedPm) ){
          foreach( $allowedPm as $pmId ){
            $pmId = (int)$pmId;
            if( $pmId > 0 && !in_array($pmId, $access["allowed_payment_methods"], true) ){
              $access["allowed_payment_methods"][] = $pmId;
            }
          }
        }

        $debit       = (string)($_POST["balance_type"] ?? '2');
        $debit_limit = $_POST["debit_limit"] ?? 0;
        $debit       = $debit === '1' ? 1 : 2;
        if( !is_numeric($debit_limit) || (float)$debit_limit < 0 ){
          $debit_limit = 0;
        }
        $debit_limit = (float)$debit_limit;
        $validPhone  = !empty($tel) && preg_match('/^\+?[0-9]{7,15}$/', $tel);

        if( !email_check($email) ){
          $error      = 1;
          $errorText  = "Please enter valid email format.";
          $icon     = "error";
        }elseif( strlen($email) > 225 ){
          $error      = 1;
          $errorText  = "E-mail address is too long.";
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
        }elseif( $settings["skype_area"] == 2 && !$validPhone ){
            $error      = 1;
            $errorText  = "Please enter a valid phone number (7-15 digits, optional leading +).";
            $icon     = "error";
        }elseif( strlen($pass) < 8 ){
          $error      = 1;
          $errorText  = "Password must be at least 8 characters.";
          $icon     = "error";
        }else{
          try {
            $apikey        = CreateApiKey(["email" => $email, "username" => $username]);
            $referral_code = substr(md5(uniqid((string)mt_rand(), true)), 0, 5);
            $conn->beginTransaction();
            $insert = $conn->prepare("INSERT INTO clients SET first_name=:name, last_name=:lname, balance_type=:balance_type, debit_limit=:debit_limit, username=:username, email=:email, password=:pass, telephone=:phone, register_date=:date, apikey=:key, access=:access, lang=:lang, timezone=:timezone, referral_code=:referral_code, register_ip=:register_ip, login_ip=:login_ip, coustm_rate=0");
            $insert->execute(array(
              "name" => $isim,
              "lname" => $soyisim,
              "debit_limit" => $debit_limit,
              "balance_type" => $debit,
              "username" => $username,
              "email" => $email,
              "pass" => password_hash($pass, PASSWORD_BCRYPT),
              "phone" => $tel,
              "date" => date("Y-m-d H:i:s"),
              "key" => $apikey,
              "access" => json_encode($access),
              "lang" => $settings["site_language"] ?? "tr",
              "timezone" => $settings["site_timezone"] ?? 0,
              "referral_code" => $referral_code,
              "register_ip" => GetIP(),
              "login_ip" => GetIP(),
            ));
            $newClientId = (int)$conn->lastInsertId();
            $conn->commit();
            clientsAudit($conn, $newClientId, "Admin created this user (by #" . $actorId . ").");
            $referrer   = site_url("admin/clients");
            $success    = 1;
            $successText= "User created successfully.";
            $icon       = "success";
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = $successText;
          } catch (Throwable $e) {
            if( $conn->inTransaction() ){ $conn->rollBack(); }
            error_log("[AUDIT] clients/new failed: " . $e->getMessage());
            $error    = 1;
            $errorText= "Operation failed. The username or e-mail may already be in use.";
            $icon     = "error";
          }
        }
        $outMsg = $success ? $successText : $errorText;
        echo json_encode(["t"=>$icon,"status"=>$icon,"m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
      endif;
  elseif( $action == "edit" ):
    $username       = (string)route(3);
    $client_detail  = getRow(["table"=>"clients","where"=>["username"=>$username]]);
    if( !$client_detail ){ header("Location:".site_url("admin/clients")); exit(); }
    $client_access  = clientsAccessArray($client_detail);
    $clientId       = (int)$client_detail["client_id"];
    $isSelf         = $clientId === $actorId;

        if( $_POST ):
          if( clientsTargetIsAdmin($client_detail) && !$isSuperAdmin ){
            echo json_encode(["status"=>"error","s"=>"error","m"=>"You do not have permission to modify an administrator account.","r"=>""]);
            exit();
          }

          // Preserve fields that are not rendered when the corresponding setting is disabled.
          $isim = $settings["name_secret"] == 2
            ? trim((string)($_POST["first_name"] ?? ""))
            : (string)($client_detail["first_name"] ?? "");
          $soyisim = $settings["name_secret"] == 2
            ? trim((string)($_POST["last_name"] ?? ""))
            : (string)($client_detail["last_name"] ?? "");
          $new_username  = trim((string)($_POST["username"] ?? ''));
          $email         = trim((string)($_POST["email"] ?? ''));
          $tel           = (string)($client_detail["telephone"] ?? '');
          if( $settings["skype_area"] == 2 ){
              if( array_key_exists("telephone", $_POST) ){
                  $tel = trim((string)$_POST["telephone"]);
              }elseif( isset($_POST["country_code"], $_POST["phone_number"]) ){
                  $cc  = preg_replace('/[^0-9+]/', '', (string)$_POST["country_code"]);
                  $num = preg_replace('/\D/', '', (string)$_POST["phone_number"]);
                  $tel = $num === '' ? '' : $cc . $num;
              }
          }
          $tel = preg_replace('/[\s\-\(\)]/', '', $tel);
          $access = $client_access;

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

    }elseif( $isSuperAdmin && isset($_POST["access"]) && is_array($_POST["access"]) ){

        $postedAccess = $_POST["access"];
        $access       = clientsSanitizeAccess($postedAccess, true, $prunedKeys, $client_access);

        // Keep the existing admin flags if the submitted payload omitted them.
        if( !array_key_exists("admin_access", $postedAccess) ){
          $access["admin_access"] = !empty($client_access["admin_access"]) ? 1 : 0;
        }
        if( !array_key_exists("admins", $postedAccess) ){
          $access["admins"] = !empty($client_access["admins"]) ? 1 : 0;
        }
        // Do not let an administrator lock themselves out of the admin panel.
        if( $isSelf ){
          if( !empty($client_access["admin_access"]) ){ $access["admin_access"] = 1; }
          if( !empty($client_access["admins"]) ){ $access["admins"] = 1; }
        }

    }
        $allowedPm = $_POST["allowed_payment_methods"] ?? [];
        $access["allowed_payment_methods"] = [];
        if( is_array($allowedPm) ){
          foreach( $allowedPm as $pmId ){
            $pmId = (int)$pmId;
            if( $pmId > 0 && !in_array($pmId, $access["allowed_payment_methods"], true) ){
              $access["allowed_payment_methods"][] = $pmId;
            }
          }
        }

          $debit       = (string)($_POST["balance_type"] ?? '2');
          $debit       = $debit === '1' ? 1 : 2;
          $debit_limit = $_POST["debit_limit"] ?? 0;
          if( !is_numeric($debit_limit) || (float)$debit_limit < 0 ){
            $debit_limit = 0;
          }
          $debit_limit = (float)$debit_limit;

          $stmtEmailCheck = $conn->prepare("SELECT client_id FROM clients WHERE client_id != :client_id AND email = :email");
          $stmtEmailCheck->execute(['client_id' => $clientId, 'email' => $email]);

          // Check if new username is taken by a DIFFERENT user (allow keeping same username)
          $stmtUsernameCheck = $conn->prepare("SELECT client_id FROM clients WHERE client_id != :client_id AND username = :new_username");
          $stmtUsernameCheck->execute(['client_id' => $clientId, 'new_username' => $new_username]);

          if( !email_check($email) ){
            $error      = 1;
            $errorText  = "Please enter valid email format.";
            $icon     = "error";
          }elseif( strlen($email) > 225 ){
            $error      = 1;
            $errorText  = "E-mail address is too long.";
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
          }elseif( $settings["skype_area"] == 2 && $tel !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $tel) ){
            $error      = 1;
            $errorText  = "Please enter a valid phone number (7-15 digits, optional leading +).";
            $icon     = "error";
          }else{
            try {
              $conn->beginTransaction();
              $insert = $conn->prepare("UPDATE clients SET first_name=:name, last_name=:lname, username=:username, balance_type=:balance_type, debit_limit=:debit_limit, email=:email, telephone=:phone, access=:access WHERE client_id=:id ");
              $insert->execute(array("id"=>$clientId,"name"=>$isim,"lname"=>$soyisim,"username"=>$new_username,"balance_type"=>$debit,"debit_limit"=>$debit_limit,"email"=>$email,"phone"=>$tel,'access'=>json_encode($access) ));
              $conn->commit();
              $accessNote = empty($prunedKeys)
                  ? ""
                  : " Pruned unenforced permission keys: " . implode(", ", $prunedKeys) . ".";
              clientsAudit($conn, $clientId, "Admin updated this account (by #" . $actorId . ")." . $accessNote);
              $referrer    = site_url("admin/clients");
              $success     = 1;
              $successText = "User updated successfully.";
              $icon        = "success";
              $_SESSION["client"]["data"]["success"] = 1;
              $_SESSION["client"]["data"]["successText"] = $successText;
            } catch (Throwable $e) {
              if( $conn->inTransaction() ){ $conn->rollBack(); }
              error_log("[AUDIT] clients/edit failed: " . $e->getMessage());
              $error    = 1;
              $errorText= "Operation failed. The username or e-mail may already be in use.";
              $icon     = "error";
            }
          }
          $outMsg = $success ? $successText : $errorText;
          echo json_encode(["t"=>$icon,"status"=>$icon,"m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
        endif;
  elseif( $action == "pass" ):
    $username       = (string)route(3);
    $client_detail  = getRow(["table"=>"clients","where"=>["username"=>$username]]);
    if( !$client_detail ){ header("Location:".site_url("admin/clients")); exit(); }
    $clientId = (int)$client_detail["client_id"];
        if( $_POST ):
          if( clientsTargetIsAdmin($client_detail) && !$isSuperAdmin ){
            echo json_encode(["status"=>"error","s"=>"error","m"=>"You do not have permission to change an administrator's password.","r"=>""]);
            exit();
          }

          $password = (string)($_POST["password"] ?? "");

          if( strlen($password) < 8 ){
            $error      = 1;
            $errorText  = "Password must be at least 8 characters.";
            $icon       = "error";
          }else{
            try {
              $conn->beginTransaction();
              $insert = $conn->prepare("UPDATE clients SET password=:pass WHERE client_id=:id ");
              $insert->execute(array("id"=>$clientId,"pass"=>password_hash($password, PASSWORD_BCRYPT) ));
              $conn->commit();
              clientsAudit($conn, $clientId, "Admin changed this account's password (by #" . $actorId . ").");
              $referrer = site_url("admin/clients");
              $success  = 1;
              $successText = "Password updated successfully.";
              $icon     = "success";
              $_SESSION["client"]["data"]["success"] = 1;
              $_SESSION["client"]["data"]["successText"] = $successText;
            } catch (Throwable $e) {
              if( $conn->inTransaction() ){ $conn->rollBack(); }
              error_log("[AUDIT] clients/pass failed: " . $e->getMessage());
              $error    = 1;
              $errorText= "Operation failed";
              $icon     = "error";
            }
          }
          $outMsg = $success ? $successText : $errorText;
          echo json_encode(["t"=>$icon,"status"=>$icon,"m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
        endif;
  elseif( $action == "export" ):
      if( $_POST ):
        $format        = strtolower((string)($_POST["format"] ?? 'json'));
        if( !in_array($format, ['json', 'csv'], true) ){ $format = 'json'; }
        $export_status = (string)($_POST["client_status"] ?? 'all');
        $email_status  = (string)($_POST["email_status"] ?? 'all');
        $export_cols   = $_POST["exportcolumn"] ?? [];

        // Build WHERE clause for export filters
        $conditions = [];
        $exportParams = [];

        // Status: 0 = Suspended (client_type=1), 1 = Active (client_type=2)
        if ($export_status === '0') {
            $conditions[] = "client_type = :ct";
            $exportParams['ct'] = 1;
        } elseif ($export_status === '1') {
            $conditions[] = "client_type = :ct";
            $exportParams['ct'] = 2;
        }

        // Email verification: clients.mail_verify = 2 means verified.
        if ($email_status === '1') {
            $conditions[] = "(mail_verify IS NULL OR mail_verify <> 2)";
        } elseif ($email_status === '2') {
            $conditions[] = "mail_verify = 2";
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

        $selectedCols = [];
        if (is_array($export_cols) && !empty($export_cols)) {
            foreach ($allColumns as $key => $col) {
                if (isset($export_cols[$key]) && (string)$export_cols[$key] === '1') {
                    $selectedCols[] = $col;
                }
            }
        }
        if (empty($selectedCols)) {
            $selectedCols = array_values($allColumns);
        }
        $colStr = implode(", ", $selectedCols);

        $row = $conn->prepare("SELECT {$colStr} FROM clients {$exportWhere} ORDER BY client_id DESC");
        $row->execute($exportParams);
        $rows = $row->fetchAll(PDO::FETCH_ASSOC);

        clientsAudit($conn, $actorId, "Exported " . count($rows) . " user record(s) as " . strtoupper($format) . ".");

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $filename = "users-" . date("Ymd-His") . "." . $format;
        header("X-Content-Type-Options: nosniff");
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header("Cache-Control: no-store, no-cache, must-revalidate");

        if ($format === "json") {
            header("Content-Type: application/json; charset=utf-8");
            echo json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } else {
            header("Content-Type: text/csv; charset=utf-8");
            $fp = fopen("php://output", "w");
            $csvCell = static function ($value) {
                if (!is_string($value) || $value === '' || is_numeric($value)) {
                    return $value;
                }
                // Neutralise spreadsheet formulas without altering real numbers or phones.
                return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
            };
            if (!empty($rows)) {
                fputcsv($fp, array_keys($rows[0]));
                foreach ($rows as $r) { fputcsv($fp, array_map($csvCell, $r)); }
            } else {
                $headers = [];
                foreach ($selectedCols as $col) {
                    $headers[] = preg_match('/\s+AS\s+([a-zA-Z0-9_]+)/i', $col, $m) ? $m[1] : $col;
                }
                fputcsv($fp, $headers);
            }
            fclose($fp);
        }
        exit();
      endif;
      elseif( $action == "set_discount" ):
        $clientId = (int)route(3);
        if( $_POST ):
          $client = getRow(["table"=>"clients","where"=>["client_id"=>$clientId]]);
          $rate   = $_POST["coustm_rate"] ?? '';

          if( !$client ){
            $error    = 1;
            $errorText= "User not found.";
            $icon     = "error";
          }elseif( clientsTargetIsAdmin($client) && !$isSuperAdmin ){
            $error    = 1;
            $errorText= "You do not have permission to change an administrator account.";
            $icon     = "error";
          }elseif( !is_numeric($rate) || (float)$rate < 0 || (float)$rate > 100 ){
            $error    = 1;
            $errorText= "Discount must be a number between 0 and 100.";
            $icon     = "error";
          }else{
            try {
              $rate = round((float)$rate, 2);
              $conn->beginTransaction();
              $insert = $conn->prepare("UPDATE clients SET coustm_rate=:coustm_rate WHERE client_id=:id ");
              $insert->execute(array("coustm_rate"=>$rate,"id"=>$clientId));
              $conn->commit();
              clientsAudit($conn, $clientId, "Admin set discount to " . $rate . "% (by #" . $actorId . ").");
              $referrer = site_url("admin/clients");
              $success  = 1;
              $successText = "Discount updated successfully.";
              $icon     = "success";
              $_SESSION["client"]["data"]["success"] = 1;
              $_SESSION["client"]["data"]["successText"] = $successText;
            } catch (Throwable $e) {
              if( $conn->inTransaction() ){ $conn->rollBack(); }
              error_log("[AUDIT] clients/set_discount failed: " . $e->getMessage());
              $error    = 1;
              $errorText= "Operation failed.";
              $icon     = "error";
            }
          }

          $outMsg = $success ? $successText : $errorText;
          echo json_encode(["t"=>$icon,"status"=>$icon,"m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
        endif;

  elseif( $action == "price" ):
    $clientId = (int)route(3);
    $client   = getRow(["table"=>"clients","where"=>["client_id"=>$clientId]]);
    if( !$client ){
      echo json_encode(["status"=>"error","s"=>"error","m"=>"User not found.","r"=>""]);
      exit();
    }
    if( clientsTargetIsAdmin($client) && !$isSuperAdmin ){
      echo json_encode(["status"=>"error","s"=>"error","m"=>"You do not have permission to change an administrator account.","r"=>""]);
      exit();
    }
    $submittedPrices = $_POST["price"] ?? null;
    if( !is_array($submittedPrices) ){
      echo json_encode(["status"=>"error","s"=>"error","m"=>"No prices were submitted.","r"=>""]);
      exit();
    }

    $validServices = array_flip(array_map('intval', $conn->query("SELECT service_id FROM services")->fetchAll(PDO::FETCH_COLUMN)));
    $existingStmt  = $conn->prepare("SELECT service_id, service_price FROM clients_price WHERE client_id=:client_id");
    $existingStmt->execute(["client_id" => $clientId]);
    $existing = [];
    foreach( $existingStmt->fetchAll(PDO::FETCH_ASSOC) as $existingRow ){
      $existing[(int)$existingRow["service_id"]] = (float)$existingRow["service_price"];
    }

    $changes = [];
    $deletes = [];
    $validationError = '';
    foreach( $submittedPrices as $serviceId => $rawPrice ){
      $serviceId = (int)$serviceId;
      if( $serviceId <= 0 || !isset($validServices[$serviceId]) ){
        $validationError = "Unknown service #" . $serviceId . ".";
        break;
      }
      if( is_array($rawPrice) || is_object($rawPrice) ){
        $validationError = "Invalid price for service #" . $serviceId . ".";
        break;
      }
      $rawPrice = trim((string)$rawPrice);
      if( $rawPrice === '' ){
        if( array_key_exists($serviceId, $existing) ){ $deletes[] = $serviceId; }
        continue;
      }
      if( !is_numeric($rawPrice) || (float)$rawPrice < 0 || (float)$rawPrice > 1000000000 ){
        $validationError = "Invalid price for service #" . $serviceId . ". Enter a number of 0 or greater.";
        break;
      }
      $value = round((float)$rawPrice, 4);
      if( !array_key_exists($serviceId, $existing) || abs($existing[$serviceId] - $value) > 0.00001 ){
        $changes[$serviceId] = $value;
      }
    }

    if( $validationError !== '' ){
      echo json_encode(["status"=>"error","s"=>"error","m"=>$validationError,"r"=>""]);
      exit();
    }

    try {
      $conn->beginTransaction();
      if( !empty($deletes) ){
        $delete = $conn->prepare("DELETE FROM clients_price WHERE client_id=:client_id AND service_id=:service_id");
        foreach( $deletes as $serviceId ){
          $delete->execute(["client_id" => $clientId, "service_id" => $serviceId]);
        }
      }
      if( !empty($changes) ){
        $upsert = $conn->prepare("INSERT INTO clients_price SET client_id=:client_id, service_id=:service_id, service_price=:price ON DUPLICATE KEY UPDATE service_price=VALUES(service_price)");
        foreach( $changes as $serviceId => $value ){
          $upsert->execute(["client_id" => $clientId, "service_id" => $serviceId, "price" => $value]);
        }
      }
      $conn->commit();
      clientsAudit($conn, $clientId, "Admin updated special pricing (" . count($changes) . " set, " . count($deletes) . " removed, by #" . $actorId . ").");
      $success = 1;
      $successText = "Pricing updated successfully.";
      $icon = "success";
      $referrer = "";
      $_SESSION["client"]["data"]["success"] = 1;
      $_SESSION["client"]["data"]["successText"] = $successText;
    } catch (Throwable $e) {
      if( $conn->inTransaction() ){ $conn->rollBack(); }
      error_log("[AUDIT] clients/price failed: " . $e->getMessage());
      $error = 1;
      $errorText = "Operation failed while saving prices.";
      $icon = "error";
    }

    $outMsg = $success ? $successText : $errorText;
    echo json_encode(["t"=>$icon,"status"=>$icon,"m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
    exit();
  elseif( $action == "active" || $action == "deactive" ):
    $client_id = (int)route(3);
    $target    = getRow(["table"=>"clients","where"=>["client_id"=>$client_id]]);
    $newType   = $action === "active" ? 2 : 1;

    if( !$target ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "User not found.";
    }elseif( $action === "deactive" && $client_id === $actorId ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "You cannot suspend your own account.";
    }elseif( clientsTargetIsAdmin($target) && !$isSuperAdmin ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "You do not have permission to change an administrator account.";
    }elseif( (int)$target["client_type"] === $newType ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = $newType === 2 ? "This account is already active." : "This account is already suspended.";
    }else{
      try {
        $update = $conn->prepare("UPDATE clients SET client_type=:type WHERE client_id=:id ");
        $update->execute(array("type"=>$newType,"id"=>$client_id));
        clientsAudit($conn, $client_id, ($newType === 2 ? "Admin activated this account" : "Admin suspended this account") . " (by #" . $actorId . ").");
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = $newType === 2 ? "Account activated." : "Account suspended.";
      } catch (Throwable $e) {
        error_log("[AUDIT] clients/" . $action . " failed: " . $e->getMessage());
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Operation failed";
      }
    }
    header("Location:".site_url("admin/clients"));
    exit();
  elseif( $action == "del_price" ):
    $client_id = (int)route(3);
    $target    = getRow(["table"=>"clients","where"=>["client_id"=>$client_id]]);
    if( !$target ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "User not found.";
    }elseif( clientsTargetIsAdmin($target) && !$isSuperAdmin ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "You do not have permission to change an administrator account.";
    }elseif( !countRow(["table"=>"clients_price","where"=>["client_id"=>$client_id]]) ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "No custom pricing found for this user.";
    }else{
      try {
        $delete = $conn->prepare("DELETE FROM clients_price WHERE client_id=:id ");
        $delete->execute(array("id"=>$client_id));
        clientsAudit($conn, $client_id, "Admin removed all special prices (by #" . $actorId . ").");
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Custom pricing removed.";
      } catch (Throwable $e) {
        error_log("[AUDIT] clients/del_price failed: " . $e->getMessage());
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Operation failed";
      }
    }
    header("Location:".site_url("admin/clients"));
    exit();
  elseif( $action == "copy_price" ):
    $isAjax = (!empty($_SERVER["HTTP_X_REQUESTED_WITH"]) && strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) === "xmlhttprequest")
           || (!empty($_POST["ajax"]) || !empty($_GET["ajax"]))
           || (isset($_SERVER["HTTP_ACCEPT"]) && strpos($_SERVER["HTTP_ACCEPT"], "application/json") !== false);

    $fromUserId = (int)($_POST["from_user_id"] ?? 0);
    $toUserIds  = $_POST["to_user_ids"] ?? [];

    if (!is_array($toUserIds)) {
      $toUserIds = [];
    }

    $cleanToIds = [];
    foreach ($toUserIds as $tid) {
      $tid = (int)$tid;
      if ($tid > 0 && !in_array($tid, $cleanToIds, true)) {
        $cleanToIds[] = $tid;
      }
    }

    if ($fromUserId <= 0) {
      $errorText = "Please select a user to copy rates from.";
      if ($isAjax) {
        echo json_encode(["status" => "error", "s" => "error", "m" => $errorText]);
        exit();
      }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = $errorText;
      header("Location:" . site_url("admin/clients"));
      exit();
    }

    if (empty($cleanToIds)) {
      $errorText = "Please select at least one target user.";
      if ($isAjax) {
        echo json_encode(["status" => "error", "s" => "error", "m" => $errorText]);
        exit();
      }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = $errorText;
      header("Location:" . site_url("admin/clients"));
      exit();
    }

    $sourceUser = getRow(["table" => "clients", "where" => ["client_id" => $fromUserId]]);
    if (!$sourceUser) {
      $errorText = "Source user not found.";
      if ($isAjax) {
        echo json_encode(["status" => "error", "s" => "error", "m" => $errorText]);
        exit();
      }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = $errorText;
      header("Location:" . site_url("admin/clients"));
      exit();
    }

    // Target permission check: ensure non-superadmin cannot alter admin targets
    foreach ($cleanToIds as $tid) {
      $targetRow = getRow(["table" => "clients", "where" => ["client_id" => $tid]]);
      if ($targetRow && clientsTargetIsAdmin($targetRow) && !$isSuperAdmin) {
        $errorText = "You do not have permission to modify an administrator account (" . $targetRow["username"] . ").";
        if ($isAjax) {
          echo json_encode(["status" => "error", "s" => "error", "m" => $errorText]);
          exit();
        }
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = $errorText;
        header("Location:" . site_url("admin/clients"));
        exit();
      }
    }

    // Fetch source custom prices
    $sourcePricesStmt = $conn->prepare("SELECT service_id, service_price FROM clients_price WHERE client_id = :id");
    $sourcePricesStmt->execute(["id" => $fromUserId]);
    $sourcePrices = $sourcePricesStmt->fetchAll(PDO::FETCH_ASSOC);

    $sourceCoustmRate = (float)($sourceUser["coustm_rate"] ?? 0);

    if (empty($sourcePrices) && $sourceCoustmRate <= 0) {
      $errorText = "Selected user (" . $sourceUser["username"] . ") has no custom rates or discounts to copy.";
      if ($isAjax) {
        echo json_encode(["status" => "error", "s" => "error", "m" => $errorText]);
        exit();
      }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = $errorText;
      header("Location:" . site_url("admin/clients"));
      exit();
    }

    try {
      $conn->beginTransaction();

      $delStmt = $conn->prepare("DELETE FROM clients_price WHERE client_id = :id");
      $insStmt = $conn->prepare("INSERT INTO clients_price (client_id, service_id, service_price) VALUES (:client_id, :service_id, :service_price)");
      $updStmt = $conn->prepare("UPDATE clients SET coustm_rate = :rate WHERE client_id = :id");

      $copiedCount = 0;
      foreach ($cleanToIds as $tid) {
        if ($tid === $fromUserId) {
          continue; // Don't copy onto itself
        }
        $delStmt->execute(["id" => $tid]);
        foreach ($sourcePrices as $sp) {
          $insStmt->execute([
            "client_id" => $tid,
            "service_id" => (int)$sp["service_id"],
            "service_price" => $sp["service_price"],
          ]);
        }
        $updStmt->execute([
          "rate" => $sourceCoustmRate,
          "id" => $tid,
        ]);
        $copiedCount++;
      }

      $conn->commit();

      clientsAudit(
        $conn,
        $fromUserId,
        "Copied custom rates from " . $sourceUser["username"] . " (#" . $fromUserId . ") to " . $copiedCount . " client(s): " . implode(",", $cleanToIds) . " (by #" . $actorId . ")."
      );

      $msg = "Custom rates successfully copied to " . $copiedCount . " user(s).";
      $_SESSION["client"]["data"]["success"] = 1;
      $_SESSION["client"]["data"]["successText"] = $msg;

      if ($isAjax) {
        echo json_encode([
          "status" => "success",
          "s" => "success",
          "m" => $msg,
          "r" => site_url("admin/clients"),
        ]);
        exit();
      }

      header("Location:" . site_url("admin/clients"));
      exit();

    } catch (Throwable $e) {
      if ($conn->inTransaction()) {
        $conn->rollBack();
      }
      error_log("[AUDIT] clients/copy_price failed: " . $e->getMessage());
      $errorText = "Failed to copy rates. Operation rolled back.";
      if ($isAjax) {
        echo json_encode(["status" => "error", "s" => "error", "m" => $errorText]);
        exit();
      }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = $errorText;
      header("Location:" . site_url("admin/clients"));
      exit();
    }
  elseif( $action == "change_apikey" ):
    $client_id = (int)route(3);
    $target    = getRow(["table"=>"clients","where"=>["client_id"=>$client_id]]);
    $isAjax    = !empty($_POST["ajax"]) || strtolower($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "xmlhttprequest";

    if( !$target ){
      if( $isAjax ){ echo json_encode(["status"=>"error","s"=>"error","m"=>"User not found."]); exit(); }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "User not found.";
    }elseif( clientsTargetIsAdmin($target) && !$isSuperAdmin ){
      if( $isAjax ){ echo json_encode(["status"=>"error","s"=>"error","m"=>"You do not have permission to change an administrator's API key."]); exit(); }
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "You do not have permission to change an administrator's API key.";
    }else{
      try {
        $apikey = CreateApiKey(["email"=>$target["email"],"username"=>$target["username"]]);
        $update = $conn->prepare("UPDATE clients SET apikey=:key WHERE client_id=:id ");
        $update->execute(array("key"=>$apikey,"id"=>$client_id));
        clientsAudit($conn, $client_id, "Admin regenerated the API key (by #" . $actorId . ").");
        if( $isAjax ){
          echo json_encode(["status"=>"success","s"=>"success","m"=>"API key regenerated.","apikey"=>$apikey]);
          exit();
        }
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "API key regenerated.";
      } catch (Throwable $e) {
        error_log("[AUDIT] clients/change_apikey failed: " . $e->getMessage());
        if( $isAjax ){ echo json_encode(["status"=>"error","s"=>"error","m"=>"Operation failed."]); exit(); }
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Operation failed";
      }
    }
    header("Location:".site_url("admin/clients"));
    exit();

  elseif( $action == "login" ):
    $client_id = (int)route(3);
    $target    = getRow(["table"=>"clients","where"=>["client_id"=>$client_id]]);

    if( !$target ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "User not found.";
      header("Location:".site_url("admin/clients"));
      exit();
    }
    if( (int)$target["client_type"] !== 2 ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "Suspended accounts cannot be opened.";
      header("Location:".site_url("admin/clients"));
      exit();
    }
    if( clientsTargetIsAdmin($target) && !$isSuperAdmin ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "You do not have permission to open an administrator account.";
      header("Location:".site_url("admin/clients"));
      exit();
    }

    // Record the impersonation before switching the session identity.
    clientsAudit($conn, $client_id, "Admin #" . $actorId . " opened this account via impersonation.");

    // Keep the operator identity so the session can be handed back after impersonation.
    $_SESSION["admin_impersonation"] = [
      "admin_id"    => $actorId,
      "auth_version" => (int) ($user["auth_version"] ?? 0),
      "admin_name"  => (string)($user["username"] ?? ""),
      "client_id"   => (int)$target["client_id"],
      "client_name" => (string)$target["username"],
      "started"     => time(),
    ];

    // Clear current user session data; the admin session flag is intentionally kept.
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
    royalpanel_setcookie("u_id", (string)$target["client_id"], strtotime('+7 days'));
    royalpanel_setcookie("u_login", "ok", strtotime('+7 days'));

    // Prevent session fixation when the identity changes
    session_regenerate_id(true);

    // Set session for the target client
    $_SESSION["neira_userlogin"] = 1;
    $_SESSION["neira_userid"]    = $target["client_id"];
    $_SESSION["auth_version"] = (int) $target["auth_version"];

    header("Location:".site_url(""));
    exit();
  elseif( $action == "exit_impersonation" ):
    $imp     = is_array($_SESSION["admin_impersonation"] ?? null) ? $_SESSION["admin_impersonation"] : [];
    $adminId = (int)($imp["admin_id"] ?? 0);
    unset($_SESSION["admin_impersonation"]);

    $operator = $adminId > 0 ? getRow(["table"=>"clients","where"=>["client_id"=>$adminId]]) : null;
    if( !$operator || (int) $operator["client_type"] === 1 || empty(clientsAccessArray($operator)["admin_access"]) || (int) ($imp["auth_version"] ?? 0) < 1 || (int) $imp["auth_version"] !== (int) $operator["auth_version"] ){
      $_SESSION["client"]["data"]["error"] = 1;
      $_SESSION["client"]["data"]["errorText"] = "The administrator session behind this impersonation has expired. Sign in again.";
      header("Location:".site_url("admin/login"));
      exit();
    }

    clientsAudit($conn, (int)($imp["client_id"] ?? 0), "Admin #" . $adminId . " ended impersonation.");

    $_SESSION["neira_userlogin"] = 1;
    $_SESSION["neira_userid"]    = $operator["client_id"];
    $_SESSION["auth_version"] = (int) $operator["auth_version"];
    $_SESSION["neira_adminlogin"] = 1;
    session_regenerate_id(true);
    royalpanel_setcookie("u_id", (string)$operator["client_id"], strtotime("+7 days"));
    royalpanel_setcookie("u_login", "ok", strtotime("+7 days"));

    $_SESSION["client"]["data"]["success"] = 1;
    $_SESSION["client"]["data"]["successText"] = "Impersonation ended — back in the administrator account.";
    header("Location:".site_url("admin/clients"));
    exit();
  elseif( $action == "secret_category" || $action == "secret_service" ):
    header("Content-Type: application/json; charset=utf-8");
    $isCategory = $action === "secret_category";
    $client     = (int)route(3);
    $type       = (string)($_POST["type"] ?? "");
    $id         = (int)($_POST["id"] ?? 0);

    if( $client <= 0 || !countRow(["table"=>"clients","where"=>["client_id"=>$client]]) ){
      echo json_encode(0);
      exit();
    }
    if( $id <= 0 || ( $isCategory
        ? !countRow(["table"=>"categories","where"=>["category_id"=>$id]])
        : !countRow(["table"=>"services","where"=>["service_id"=>$id]]) ) ){
      echo json_encode(0);
      exit();
    }
    if( !in_array($type, ["on", "off"], true) ){
      echo json_encode(0);
      exit();
    }

    // Only items actually flagged secret may be granted; removing a stale link stays allowed.
    if( $type === "on" ){
      $flag = $isCategory ? "category_secret" : "service_secret";
      $flagStmt = $conn->prepare("SELECT {$flag} FROM " . ($isCategory ? "categories" : "services") .
        " WHERE " . ($isCategory ? "category_id" : "service_id") . "=:id LIMIT 1");
      $flagStmt->execute(["id" => $id]);
      if( (int)$flagStmt->fetchColumn() !== 1 ){
        echo json_encode(0);
        exit();
      }
    }

    $linkTable = $isCategory ? "clients_category" : "clients_service";
    $linkColumn = $isCategory ? "category_id" : "service_id";
    try {
      if( $type === "on" ){
        $stmt = $conn->prepare("INSERT IGNORE INTO {$linkTable} SET client_id=:client_id, {$linkColumn}=:item_id");
        $stmt->execute(["client_id" => $client, "item_id" => $id]);
      } else {
        $stmt = $conn->prepare("DELETE FROM {$linkTable} WHERE client_id=:client_id AND {$linkColumn}=:item_id");
        $stmt->execute(["client_id" => $client, "item_id" => $id]);
      }
      clientsAudit($conn, $client, "Admin " . ($type === "on" ? "granted" : "revoked") . " secret " . ($isCategory ? "category" : "service") . " #" . $id . " (by #" . $actorId . ").");
      error_log("[AUDIT] clients/{$action} client={$client} {$linkColumn}={$id} type={$type} by=admin:" . (int)($user["client_id"] ?? 0));
      echo json_encode(1);
    } catch (Throwable $e) {
      error_log("[AUDIT] clients/" . $action . " failed: " . $e->getMessage());
      echo json_encode(0);
    }
    exit();
  elseif( $action == "alert" ):
    if($settings["guard_notify_status"] == 2 && $settings["guard_system_status"] == 2){
        if($settings["guard_notify_type"] == 2 ){
          guardDeleteAllRoles();
          $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
          $insert->execute(array("c_id"=>$user["client_id"],"action"=>"<strong>Delegation</strong> All authorizations have been taken for the transaction.","date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));
          $success = 1;
          $successText = "Notification authorization completed.";
          $icon = "success";
        }elseif($settings["guard_notify_type"] == 1){
          guardLogout();
        }else{
          $error = 1;
          $errorText = "Notification delegation is not configured correctly.";
          $icon = "error";
        }
    }else{
      $subject    = trim((string)($_POST["subject"] ?? ""));
      $type       = (string)($_POST["alert_type"] ?? "email");
      $message    = trim((string)($_POST["message"] ?? ""));
      $targetUser = (string)($_POST["user_type"] ?? "all");
      $username   = trim((string)($_POST["username"] ?? ""));

      if( !in_array($type, ["email", "sms"], true) ){
        $error    = 1;
        $errorText= "Invalid notification type.";
        $icon     = "error";
      }elseif( !in_array($targetUser, ["all", "secret"], true) ){
        $error    = 1;
        $errorText= "Invalid recipient selection.";
        $icon     = "error";
      }elseif( $targetUser === "secret" && $username === "" ){
        $error    = 1;
        $errorText= "Please enter a username.";
        $icon     = "error";
      }elseif( $targetUser === "secret" && !getRow(["table"=>"clients","where"=>["username"=>$username]]) ){
        $error    = 1;
        $errorText= "User not found";
        $icon     = "error";
      }elseif( $targetUser === "all" && (string)($_POST["confirm_broadcast"] ?? "") !== "1" ){
        $error    = 1;
        $errorText= "Tick the confirmation box before notifying every member.";
        $icon     = "error";
      }elseif( $targetUser === "all" && time() - (int)($_SESSION["client_broadcast"]["at"] ?? 0) < 60 ){
        $error    = 1;
        $errorText= "A bulk notification went out less than a minute ago. Please wait before sending another.";
        $icon     = "error";
      }elseif( $message === "" ){
        $error    = 1;
        $errorText= "Notification Message cannot be empty";
        $icon     = "error";
      }elseif( $type === "email" && $subject === "" ){
        $error    = 1;
        $errorText= "E-mail subject cannot be empty.";
        $icon     = "error";
      }else{
        try {
          if( $type === "email" && $targetUser === "all" ){
            $users  = $conn->prepare("SELECT email FROM clients WHERE email IS NOT NULL AND email <> ''");
            $users->execute();
            $emails = [];
            foreach ($users->fetchAll(PDO::FETCH_COLUMN) as $emailAddress) {
              if (filter_var($emailAddress, FILTER_VALIDATE_EMAIL) && !in_array($emailAddress, $emails, true)) {
                $emails[] = $emailAddress;
              }
            }
            if (empty($emails)) {
              $error = 1;
              $errorText = "No valid e-mail addresses were found.";
              $icon = "error";
            } elseif (sendMail(["subject"=>$subject,"body"=>$message,"mail"=>$emails])) {
              $success = 1;
              $successText = "Notification sent to " . count($emails) . " member(s).";
              $icon = "success";
            } else {
              $error = 1;
              $errorText = "E-mail delivery failed.";
              $icon = "error";
            }
          } elseif( $type === "email" && $targetUser === "secret" ){
            $targetClient = getRow(["table"=>"clients","where"=>["username"=>$username]]);
            if( sendMail(["subject"=>$subject,"body"=>$message,"mail"=>$targetClient["email"]]) ){
              $success = 1;
              $successText = "Notification sent successfully.";
              $icon = "success";
            } else {
              $error = 1;
              $errorText = "E-mail delivery failed.";
              $icon = "error";
            }
          } elseif( $type === "sms" && $targetUser === "secret" ){
            $targetClient = getRow(["table"=>"clients","where"=>["username"=>$username]]);
            if( empty($targetClient["telephone"]) ){
              $error = 1;
              $errorText = "This user has no phone number.";
              $icon = "error";
            } elseif( !function_exists("SMSUser") ){
              $error = 1;
              $errorText = "SMS provider is not configured.";
              $icon = "error";
            } else {
              $sms = SMSUser($targetClient["telephone"],$message);
              if( $sms ){
                $success = 1;
                $successText = "SMS sent successfully.";
                $icon = "success";
              } else {
                $error = 1;
                $errorText = "SMS delivery failed.";
                $icon = "error";
              }
            }
          } elseif( $type === "sms" && $targetUser === "all" ){
            $users  = $conn->prepare("SELECT telephone FROM clients WHERE telephone IS NOT NULL AND telephone <> ''");
            $users->execute();
            $tel = "";
            $phoneCount = 0;
            foreach ($users->fetchAll(PDO::FETCH_COLUMN) as $phoneNumber) {
              $phoneNumber = preg_replace('/[^0-9+]/', '', (string)$phoneNumber);
              if ($phoneNumber !== "") {
                $tel .= "<no>" . $phoneNumber . "</no>";
                $phoneCount++;
              }
            }
            if( $phoneCount === 0 ){
              $error = 1;
              $errorText = "No phone numbers were found.";
              $icon = "error";
            } elseif( !function_exists("SMSToplu") ){
              $error = 1;
              $errorText = "SMS provider is not configured.";
              $icon = "error";
            } else {
              $sms = SMSToplu($tel,$message);
              if( $sms ){
                $success = 1;
                $successText = "SMS sent to " . $phoneCount . " member(s).";
                $icon = "success";
              } else {
                $error = 1;
                $errorText = "SMS delivery failed.";
                $icon = "error";
              }
            }
          }
        } catch (Throwable $e) {
          error_log("[AUDIT] clients/alert failed: " . $e->getMessage());
          $error = 1;
          $errorText = "Notification could not be sent.";
          $icon = "error";
        }
      }
    }
    if( $success ){
      $_SESSION["client"]["data"]["success"] = 1;
      $_SESSION["client"]["data"]["successText"] = $successText;
      if( ($targetUser ?? "") === "all" ){
        $_SESSION["client_broadcast"] = ["at" => time(), "type" => (string)($type ?? "")];
        clientsAudit($conn, $actorId, "Bulk " . strtoupper((string)($type ?? "")) . " notification sent to all members (by #" . $actorId . ").");
      }
    }
    $outMsg = $success ? $successText : $errorText;
    echo json_encode(["t"=>$icon,"status"=>$icon,"m"=>$outMsg,"s"=>$icon,"r"=>$referrer]);
  elseif( $action == "multi-action" ):
    $selectedClients = $_POST["client"] ?? [];
    $bulk            = (string)($_POST["bulkStatus"] ?? "");

    if ( !is_array($selectedClients) || empty($selectedClients) ) {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Please select at least one client.";
        header("Location:" . site_url("admin/clients"));
        exit();
    }

    $clientIds = [];
    foreach (array_keys($selectedClients) as $selectedId) {
        $selectedId = (int)$selectedId;
        if ($selectedId > 0 && !in_array($selectedId, $clientIds, true)) {
            $clientIds[] = $selectedId;
        }
    }
    if (empty($clientIds)) {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Invalid client selection.";
        header("Location:" . site_url("admin/clients"));
        exit();
    }

    $targets = [];
    foreach ($clientIds as $id) {
        $row = getRow(["table" => "clients", "where" => ["client_id" => $id]]);
        if (!$row) {
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "One or more selected users no longer exist. Refresh and try again.";
            header("Location:" . site_url("admin/clients"));
            exit();
        }
        $targets[$id] = $row;
    }

    $blockReason = "";
    foreach ($targets as $id => $row) {
        if ($id === $actorId && in_array($bulk, ["deactive", "delete"], true)) {
            $blockReason = "You cannot " . ($bulk === "delete" ? "delete" : "suspend") . " your own account.";
            break;
        }
        if (clientsTargetIsAdmin($row) && !$isSuperAdmin) {
            $blockReason = "You do not have permission to modify an administrator account (" . $row["username"] . ").";
            break;
        }
    }

    // Hard deletion is only allowed when there is no financial or support history.
    if ($blockReason === "" && $bulk === "delete") {
        $dependencyTables = ["orders", "payments", "tickets", "ticket_reply", "child_panels", "referral_payouts", "scheduled_orders", "tasks", "refill_status"];
        foreach ($targets as $id => $row) {
            foreach ($dependencyTables as $table) {
                if (countRow(["table" => $table, "where" => ["client_id" => $id]])) {
                    $blockReason = "User " . $row["username"] . " has existing orders, payments, tickets or other operational history. Suspend the account instead of deleting it.";
                    break 2;
                }
            }
        }
    }

    if ($blockReason !== "") {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = $blockReason;
        header("Location:" . site_url("admin/clients"));
        exit();
    }

    try {
        switch ($bulk) {
            case "active":
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE clients SET client_type = 2 WHERE client_id = :id");
                foreach ($clientIds as $id) {
                    $update->execute(["id" => $id]);
                }
                $conn->commit();
                clientsAudit($conn, $actorId, "Bulk activated " . count($clientIds) . " client(s): " . implode(",", $clientIds) . ".");
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = count($clientIds) . " client(s) activated.";
                break;

            case "deactive":
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE clients SET client_type = 1 WHERE client_id = :id");
                foreach ($clientIds as $id) {
                    $update->execute(["id" => $id]);
                }
                $conn->commit();
                clientsAudit($conn, $actorId, "Bulk suspended " . count($clientIds) . " client(s): " . implode(",", $clientIds) . ".");
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = count($clientIds) . " client(s) suspended.";
                break;

            case "del_price":
                $conn->beginTransaction();
                $delete = $conn->prepare("DELETE FROM clients_price WHERE client_id = :id");
                foreach ($clientIds as $id) {
                    $delete->execute(["id" => $id]);
                }
                $conn->commit();
                clientsAudit($conn, $actorId, "Bulk reset discounts for " . count($clientIds) . " client(s): " . implode(",", $clientIds) . ".");
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = "Custom rates deleted for " . count($clientIds) . " client(s).";
                break;

            case "delete":
                $cascadeTables = ["clients_price", "clients_category", "clients_service", "client_favorites", "notifications", "guard_log", "client_report", "reset_log", "verify_log", "referral"];
                $conn->beginTransaction();
                $cascadeStmts = [];
                foreach ($cascadeTables as $table) {
                    $cascadeStmts[$table] = $conn->prepare("DELETE FROM {$table} WHERE client_id = :id");
                }
                $deleteClient = $conn->prepare("DELETE FROM clients WHERE client_id = :id");
                foreach ($clientIds as $id) {
                    foreach ($cascadeStmts as $stmt) {
                        $stmt->execute(["id" => $id]);
                    }
                    $deleteClient->execute(["id" => $id]);
                }
                $conn->commit();
                clientsAudit($conn, $actorId, "Bulk deleted " . count($clientIds) . " client(s): " . implode(",", $clientIds) . ".");
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = count($clientIds) . " client(s) deleted.";
                break;

            default:
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Unknown bulk action.";
                break;
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Bulk operation failed and was rolled back.";
        error_log("[AUDIT] Bulk action " . $bulk . " rollback: " . $e->getMessage());
    }

    header("Location:" . site_url("admin/clients"));
    exit();

  else:
    header("Location:" . site_url("admin/clients"));
    exit();
  endif;
