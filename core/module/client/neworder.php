<?php
// Ensure $title exists to avoid warnings
$title = $title ?? '';
// Debugging toggle (remove or set to false in production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(0);
$debugNewOrder = true;

// Custom debug log function that writes to a file in the project root
function debug_log($message) {
    $logFile = __DIR__ . '/../../../neworder_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND | LOCK_EX);
}

debug_log("Page accessed. Method: " . $_SERVER['REQUEST_METHOD']);
error_log("[NEWORDER-DEBUG] Page accessed. Method: " . $_SERVER['REQUEST_METHOD']);

// Skip order IDs strictly by a random amount in [min, max] relative to the last inserted id
if (!function_exists('skipOrderAutoIncrementByLastId')) {
function skipOrderAutoIncrementByLastId(PDO $conn, int $lastId, int $min, int $max): void {
    if ($max <= $min || $min < 0) { return; }
    try {
        $skipBy = function_exists('random_int') ? random_int($min, $max) : mt_rand($min, $max);
        $newVal = $lastId + (int)$skipBy + 1; // next id becomes lastId + skip + 1
        $conn->exec("ALTER TABLE orders AUTO_INCREMENT = {$newVal}");
    } catch (Throwable $e) {
        error_log('skipOrderAutoIncrementByLastId failed: ' . $e->getMessage());
    }
}}

// Normalize links for consistent comparison/storage
function normalize_link($url) {
    $u = trim((string)$url);
    if ($u === '') return '';

    // remove protocol
    $u = preg_replace('#^https?://#i', '', $u);

    // remove www.
    $u = preg_replace('#^www\.#i', '', $u);

    // drop fragment and query entirely
    // anything after '#' or '?' should not affect identity
    $u = preg_replace('/[#?].*$/', '', $u);

    // remove trailing slashes
    $u = rtrim($u, '/');

    // lowercase for ci-compare
    $u = strtolower($u);

    return $u;
}

// Check if we need to clear form data from session
if (isset($_GET['clear_form']) && $_GET['clear_form'] == 1) {
    // Clear specific session data related to form
    if (isset($_SESSION["data"])) {
        unset($_SESSION["data"]["services"]);
        unset($_SESSION["data"]["categories"]);
        unset($_SESSION["data"]["link"]);
        unset($_SESSION["data"]["quantity"]);
        unset($_SESSION["data"]["username"]);
        unset($_SESSION["data"]["posts"]);
        unset($_SESSION["data"]["comments"]);
        unset($_SESSION["data"]["min"]);
        unset($_SESSION["data"]["max"]);
        unset($_SESSION["data"]["delay"]);
        unset($_SESSION["data"]["expiry"]);
        unset($_SESSION["data"]["runs"]);
        unset($_SESSION["data"]["interval"]);
        unset($_SESSION["data"]["name"]);
        
        // Keep the order success data if present
        $order_data = isset($_SESSION["data"]["order"]) ? $_SESSION["data"]["order"] : null;
        
        // Clear all other form data
        $_SESSION["data"] = array();
        
        // Restore order success data if it existed
        if ($order_data) {
            $_SESSION["data"]["order"] = $order_data;
        }
    }
    
    // If this is an AJAX request, we can stop here
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        exit;
    }
    
    // If not AJAX, redirect to remove the query parameter
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}


$title .= $languageArray["neworder.title"];

// show any neworder error stored in session (set during POST validation)
// Instead of printing it at the top, render it into a hidden container so
// the frontend JS can place it above the "Select Category" label.
if (!empty($_SESSION["data"]["neworder_error"])) {
    $errHtml = '<div class="alert alert-danger alert-dismissible fade show" style="margin:10px 0;" role="alert">' .
               htmlspecialchars($_SESSION["data"]["neworder_error"]) .
               '<button type="button" class="close" data-dismiss="alert" aria-label="Close" style="font-size: 1.2em;">' .
               '<span aria-hidden="true">&times;</span>' .
               '</button>' .
               '</div>';
    echo '<div id="neworder_error_html" style="display:none">' . $errHtml . '</div>';
    // keep it in session if other handlers rely on it, but optionally unset
    unset($_SESSION["data"]["neworder_error"]);
}

$smmapi   = new SMMApi();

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


   
if(0 > $user["spent"]):
    header("Location:".site_url('logout'));
    die;
endif;

if(isset($_GET['select_service_id'])){
    $_SESSION["data"]["services"] = $_GET['select_service_id']; 
    $_SESSION["data"]["categories"] = $_GET['category_id']; 
}


  $news = $conn->prepare("SELECT * FROM news ORDER BY news_date DESC");
  $news-> execute(array());
  $news = $news->fetchAll(PDO::FETCH_ASSOC);
  $newsList = [];
    foreach ($news as $new) {
      foreach ($new as $key => $value) {
          $t[$key] = $value;
      }
      array_push($newsList,$t);
    }


$allServicesInfo = [];
$categoriesRows = $conn->prepare("SELECT * FROM categories WHERE category_type=:type  ORDER BY categories.category_line ASC ");
$categoriesRows->execute(array("type"=>2));
$categoriesRows = $categoriesRows->fetchAll(PDO::FETCH_ASSOC);

$categories = [];
  foreach ( $categoriesRows as $categoryRow ) {
    $search = $conn->prepare("SELECT * FROM clients_category WHERE category_id=:category && client_id=:c_id ");
    $search->execute(array("category"=>$categoryRow["category_id"],"c_id"=>$user["client_id"]));
    if( $categoryRow["category_secret"] == 2 || $search->rowCount() ):
      $rows     = $conn->prepare("SELECT * FROM services WHERE category_id=:id AND service_type=:type ORDER BY service_line ASC");
      $rows     ->execute(array("id"=>$categoryRow["category_id"], "type"=>2));
      $rows     = $rows->fetchAll(PDO::FETCH_ASSOC);
      $services = [];
        foreach ( $rows as $row ) {
          $s["service_price"] = service_price($row["service_id"]);
          $s["service_id"]    = $row["service_id"];
		  $multiName   =  json_decode($row["name_lang"],true);
			if( !empty($multiName[$user["lang"]]) ):
				$s["service_name"] = $multiName[$user["lang"]];
			else:
				$s["service_name"] = $row["service_name"];
			endif;
          $s["service_min"]   = $row["service_min"];
          $s["service_max"]   = $row["service_max"];
          $search = $conn->prepare("SELECT * FROM clients_service WHERE service_id=:service && client_id=:c_id ");
          $search->execute(array("service"=>$row["service_id"],"c_id"=>$user["client_id"]));
          if( $row["service_secret"] == 2 || $search->rowCount() ):
            array_push($services,$s);
            $allServicesInfo[$row["service_id"]] = [
              "dripfeed" => $row["service_dripfeed"] == '2',
              "refill"   => !in_array((int)$row["refill_type"], [0,1], true),
              "cancel"   => !in_array((int)$row["cancel_type"], [0,1], true)
            ];
          endif;
        }
      // Only add category if it has at least one service
      if (!empty($services)):
        $c = [];
        $c["category_name"]          = $categoryRow["category_name"];
        $c["category_id"]            = $categoryRow["category_id"];
        $c["category_icon"]          = $categoryRow["category_icon"];
        $c["services"]               = $services;
        array_push($categories,$c);
      endif;
    endif;

  }

// Ensure $data is an array if it's not already set.
if (!isset($data) || !is_array($data)) {
    $data = [];
}
// Add service features to both $data and $_SESSION['data'] for maximum compatibility
$data['service_features'] = $allServicesInfo;
$_SESSION['data']['service_features'] = $allServicesInfo;


if( $_POST ):
  debug_log("POST request received. Data: " . json_encode($_POST));
  error_log("[NEWORDER-DEBUG] POST request received. Data: " . json_encode($_POST));
  foreach ($_POST as $key => $value) {
    $_SESSION["data"][$key]  = $value;
  }

    if(!empty($_POST["password"])):
      header("Location:".site_url());
      die;
    endif;  

  $ip               = GetIP(); // Uye ıp
  $service          = htmlspecialchars($_POST["services"] ?? ''); // Ürün id
  $quantity         = htmlspecialchars($_POST["quantity"] ?? 0); // Sipariş miktarı
  if( !$quantity ): $quantity = 0; endif;

  if ($quantity < 1) {
      $quantity = 1;
  }

  $link             = htmlspecialchars($_POST["link"] ?? ''); // Sipariş link
  if ($link !== '' && substr($link, -1) == "/") { $link = substr($link, 0, -1); }

  $username         = htmlspecialchars($_POST["username"] ?? ''); // abonelik, hangi kullanıcıya olacak
  // Strict capture of posts/old_posts: NULL if empty string, otherwise integer (including 0)
  $posts_val        = isset($_POST["posts"]) && $_POST["posts"] !== '' ? (int)$_POST["posts"] : null;
  $old_posts_val    = isset($_POST["old_posts"]) && $_POST["old_posts"] !== '' ? (int)$_POST["old_posts"] : null;
  // For compatibility with rest of code, keep $posts/$old_posts as int 0 if null, BUT use separate checks for validation
  $posts            = $posts_val ?? 0;
  $old_posts        = $old_posts_val ?? 0;
  $delay            = htmlspecialchars($_POST["delay"] ?? ''); // Abonelik, gecikme süresi
  $otoMin           = htmlspecialchars($_POST["min"] ?? ''); // abonelik, minimum miktar
  $otoMax           = htmlspecialchars($_POST["max"] ?? ''); // abonelik, maksimum tutar
  $comments         = htmlspecialchars($_POST["comments"] ?? ''); //custom comments

  $runs             = htmlspecialchars($_POST["runs"] ?? 1); // dripfeed kaç kez gitsin
  if( !$runs ): $runs = 1; endif;

  $interval         = htmlspecialchars($_POST["interval"] ?? ''); // dripfeed gecikme süresi
  $dripfeedon       = isset($_POST['drip-feed']) ? 2 : 1; // dripfeed aktif (2: ON, 1: OFF)
  // --- DRIPFEED DEBUG ---
  error_log("[DRIPFEED-DEBUG] neworder.php: drip-feed checkbox value is " . ($_POST['drip-feed'] ?? 'not set') . ", so \$dripfeedon is set to: " . $dripfeedon);
  // --- END DRIPFEED DEBUG ---
  $expiry_raw       = $_POST["expiry"] ?? '';
  $expiry_raw       = $_POST["expiry"] ?? '';
  $expiry = null;
  if ($expiry_raw) {
      if (strpos($expiry_raw, '/') !== false) {
          // Input is likely DD/MM/YYYY or DD/MM/YY
          $expiry_raw = str_replace('-', '/', $expiry_raw); // normalize separators
          // Try DD/MM/YYYY first
          $d = DateTime::createFromFormat('d/m/Y', $expiry_raw);
          // If strict matching failed, try DD/MM/y (2 digit year)
          if (!$d || $d->format('d/m/Y') !== $expiry_raw) {
              $d = DateTime::createFromFormat('d/m/y', $expiry_raw);
          }
          
          if ($d) {
              $expiry = $d->format('Y-m-d');
          } else {
              // Fallback to strtotime if custom parsing fails
              $expiry = date("Y-m-d", strtotime(str_replace('/', '-', $expiry_raw)));
          }
      } else {
          // Already Y-M-D or other format
          $expiry = date("Y-m-d", strtotime($expiry_raw));
      }
  }
  $subscriptions    = 1;
  
  if($dripfeedon == 2){
      if($runs < 1){
          $runs = 1;
      }
      
      if($interval < 1){
         $interval = 1;
      }
  }
  
  $service_detail   = $conn->prepare("SELECT * FROM services WHERE service_id=:id");
  $service_detail-> execute(array("id"=>$service));
  $service_detail   = $service_detail->fetch(PDO::FETCH_ASSOC);
  
  if (!$service_detail) {
      debug_log("Service not found for ID: " . $service);
      error_log("[NEWORDER-DEBUG] Service not found for ID: " . $service);
  } else {
      debug_log("Service found: " . $service_detail['service_name'] . " (ID: " . $service_detail['service_id'] . ", Type: " . $service_detail['service_type'] . ", Package: " . $service_detail['service_package'] . ")");
      debug_log("Username from POST: '" . $username . "'");
      debug_log("Link from POST: '" . $link . "'");
      error_log("[NEWORDER-DEBUG] Service found: " . $service_detail['service_name'] . " (Type: " . $service_detail['service_type'] . ", Package: " . $service_detail['service_package'] . ")");
  }

    $price = 0; $extras = ""; $dripfeed_totalcharges = 0; $dripfeed_totalquantity = 0;
    if ($service_detail):
    if( $service_detail["service_api"] != 0 ):
      $api_detail       = $conn->prepare("SELECT * FROM service_api WHERE id=:id");
      $api_detail       -> execute(array("id"=>$service_detail["service_api"] ));
      $api_detail       = $api_detail->fetch(PDO::FETCH_ASSOC);
    endif;

    if( $service_detail["service_package"] == 2 ):
      $quantity = $service_detail["service_min"];
      $price    = service_price($service_detail["service_id"]);
      $extras   = "";
    elseif( $service_detail["service_package"] == 3 || $service_detail["service_package"] == 4 ):
      $quantity = count(explode("\n",$comments));// count custom comments
      $extras   = json_encode(["comments"=>$comments]);
    elseif( $service_detail["service_package"] == 11 || $service_detail["service_package"] == 12 || $service_detail["service_package"] == 13 || $service_detail["service_package"] == 16 || $service_detail["service_package"] == 17 ):
      debug_log("*** SUBSCRIPTION BLOCK ENTERED *** Package: " . $service_detail["service_package"]);
      error_log("[NEWORDER-DEBUG] Subscription block entered for package: " . $service_detail["service_package"]);
      $extras           = "";
      $quantity         = $otoMin."-".$otoMax; // Sipariş miktarı
      $link             = $username; // Sipariş link
      $subscriptions    = 2;
      $price            = 0;
      $ordername        = mb_strtolower(trim($username));
      // Suppress warning and handle failure gracefully
      $get_id           = @file_get_contents("https://search.glycon.xyz/glycon.php?glycon=$ordername");
      $get_id           = ($get_id === false) ? 0 : $get_id;
              
    elseif( $service_detail["service_package"] == 14 ||  $service_detail["service_package"] == 15 ):
      $extras           = "";
      $link             = $username; // Sipariş link
      $subscriptions    = 2;
      $quantity         = $service_detail["service_min"];
      $price            = service_price($service_detail["service_id"]);
      $posts            = $service_detail["service_autopost"];
      $delay            = 0;
      $time             = '+'.$service_detail["service_autotime"].' days';
      $expiry           = date('Y-m-d H:i:s', strtotime($time));
      $otoMin           = $service_detail["service_min"];
      $otoMax           = $service_detail["service_min"];
      $ordername        = mb_strtolower(trim($username));
      $get_id           = @file_get_contents("https://search.glycon.xyz/glycon.php?glycon=$ordername");
      $get_id           = ($get_id === false) ? 0 : $get_id;
    else:
      $extras   = "";
    endif;

    // ---- INCREMENT VALIDATION: Check if quantity matches step requirements ----
    if (!empty($service_detail["qty_increment"]) && $service_detail["qty_increment"] > 0) {
        $step = (int)$service_detail["qty_increment"];
        $min = (int)$service_detail["service_min"];

        // Multiple-of model: quantity must be k * step within [min, max]
        $valid_quantity = ceil($min / $step) * $step; // First valid quantity

        if ($quantity < $valid_quantity) {
            $error = 1;
            $errorText = "Please enter a quantity in multiples of " . $step . " (e.g. " . ($valid_quantity) . ", " . ($valid_quantity + $step) . ", " . ($valid_quantity + 2 * $step) . ").";
        } elseif (($quantity - $min) % $step !== 0) {
            // Find the next valid quantity
            $next_valid = $min + ceil(($quantity - $min) / $step) * $step;
            $error = 1;
            $errorText = "Please enter a quantity in multiples of " . $step . " (e.g. " . ($next_valid - $step) . ", " . $next_valid . ", " . ($next_valid + $step) . ").";
        }
    }

    // ---- OVERFLOW CALCULATION: Calculate quantity to send to provider ----
    // Default: send exactly what was requested; this is only used to compute
    // provider-side quantity. The client-visible quantity ($quantity) and
    // pricing remain unchanged and are stored in the DB.
    $quantity_to_send = $quantity;

    if (!empty($service_detail["overflow_pct"]) && $service_detail["overflow_pct"] > 0) {
        $overflow_pct = (float)$service_detail["overflow_pct"];
        $overflow_quantity = ceil($quantity * (1 + $overflow_pct / 100));

        // If there's an increment step, snap overflow to valid step
        if (!empty($service_detail["qty_increment"]) && $service_detail["qty_increment"] > 0) {
            $step = (int)$service_detail["qty_increment"];
            $min = (int)$service_detail["service_min"];

            // Find the next valid quantity that's >= overflow_quantity
            $next_valid = $min + ceil(($overflow_quantity - $min) / $step) * $step;

            // Ensure we don't exceed max
            if ($next_valid <= $service_detail["service_max"]) {
                $quantity_to_send = $next_valid;
            } else {
                $quantity_to_send = $service_detail["service_max"];
            }
        } else {
            // No increment step, just use the calculated overflow
            $quantity_to_send = min($overflow_quantity, $service_detail["service_max"]);
        }

        // Debug logging for overflow calculation
        if (!empty($debugNewOrder)) {
            error_log("[neworder debug] Overflow calculation - requested: {$quantity}, overflow%: {$overflow_pct}, calculated: {$overflow_quantity}, to_send: {$quantity_to_send}");
        }
    }

    // --------- PROVIDER QUANTITY: compute what we will send to provider ---------
    // Keep $quantity (user-visible) unchanged for UI, DB and pricing.
    // $provider_quantity is used only when calling external provider APIs.
    $provider_quantity = (int)$quantity;
    $overflowPct = isset($service_detail['overflow_pct']) ? (float)$service_detail['overflow_pct'] : 0.0;
    if ($service_detail['service_api'] != 0 && $overflowPct > 0 && in_array((int)$service_detail['service_package'], [1])) {
        $provider_quantity = (int)ceil($quantity * (1 + ($overflowPct / 100)));
        if (!empty($service_detail['service_max'])) {
            $provider_quantity = min($provider_quantity, (int)$service_detail['service_max']);
        }
        if (!empty($debugNewOrder)) {
            error_log("[neworder debug] overflow applied: user_qty={$quantity} overflow_pct={$overflowPct}% provider_qty={$provider_quantity}");
        }
    }

    if( $service_detail["service_package"] == 14 || $service_detail["service_package"] == 15 ){
      $subscriptions_status = "limit";
      $expiry               = date("Y-m-d", strtotime('+'.$service_detail["service_autotime"].' days'));
    }else{
      $subscriptions_status = "active";
    }

		if( $service_detail["service_package"] == 14 || $service_detail["service_package"] == 15 ):
      $price    = service_price($service_detail["service_id"]);
		elseif( $service_detail["service_package"] != 2 && $service_detail["service_package"] != 11 && $service_detail["service_package"] != 12 && $service_detail["service_package"] != 13 ):
      $price    = (service_price($service_detail["service_id"])/1000)*$quantity;
    endif;

    if( $dripfeedon == 2 && $service_detail["service_dripfeed"] == 2):
      $dripfeedon             = 2;
      $dripfeed_totalquantity = $quantity*$runs; //dripfeed toplam gönderim miktarı
      $dripfeed_totalcharges  = service_price($service_detail["service_id"])*$dripfeed_totalquantity/1000; //dripfeed toplam gönderim ücreti
      $price                  = service_price($service_detail["service_id"])*$dripfeed_totalquantity/1000; //dripfeed toplam gönderim ücreti
    else:
      $dripfeedon             = 1;
      $dripfeed_totalcharges  = "";
      $dripfeed_totalquantity = "";
    endif;
    endif; // End if ($service_detail)

    if( !$service_detail ):
      error_log("[NEWORDER-DEBUG] Validation failed: Service not found");
      $error    = 1;
      $errorText= $languageArray["error.neworder.service.not_found"] ?? "Service not found";
    elseif( $service_detail["service_type"] == 1 ):
      error_log("[NEWORDER-DEBUG] Validation failed: Service deactive");
      $error    = 1;
      $errorText= $languageArray["error.neworder.service.deactive"];
    elseif( $service_detail["service_package"] == 1 && ( empty($link) || empty($quantity) ) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( $settings["neworder_terms"] == 2 && $_POST["neworder_check"] != "on" ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.check"];
    elseif( $service_detail["service_package"] == 2 && empty($link) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( $service_detail["service_package"] == 3 && ( empty($link) || empty($comments) ) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( ($service_detail["service_package"] == 14 || $service_detail["service_package"] == 15) && empty($username)  ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( $service_detail["service_package"] == 4 && ( empty($link) || empty($comments) ) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( ( $service_detail["service_package"] == 1 || $service_detail["service_package"] == 2 || $service_detail["service_package"] == 3 || $service_detail["service_package"] == 4 ) && $quantity < $service_detail["service_min"] ):
      $error    = 1;
      $errorText= str_replace("{min}",$service_detail["service_min"],$languageArray["error.neworder.min"]);
    elseif( ( $service_detail["service_package"] == 1 || $service_detail["service_package"] == 2 || $service_detail["service_package"] == 3 || $service_detail["service_package"] == 4 ) && $quantity > $service_detail["service_max"] ):
      $error    = 1;
      $errorText= str_replace("{max}",$service_detail["service_max"],$languageArray["error.neworder.max"]);
    elseif( $dripfeedon == 2 && ( empty($runs) || empty($interval) ) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( $dripfeedon == 2 && $dripfeed_totalquantity > $service_detail["service_max"] ):
      $error    = 1;
      $errorText= str_replace("{max}",$service_detail["service_max"],$languageArray["error.neworder.max"]);
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && empty($username) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && empty($otoMin) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && empty($otoMax) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.empty"];
    // Strict validation for subscriptions:
    // 1. Neither can be empty (must be numeric, even 0)
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && (is_null($posts_val) || is_null($old_posts_val)) ):
         $error = 1;
         $errorText = "New Posts and Old Posts cannot be empty. Enter 0 if not needed.";
    // 2. Both cannot be 0 simultaneously
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && ($posts_val === 0 && $old_posts_val === 0) ):
         $error = 1;
         $errorText = "New Posts and Old Posts cannot both be 0.";
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && $otoMax < $otoMin ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.min.largest.max"];
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && $otoMin < $service_detail["service_min"] ):
      $error    = 1;
      $errorText= str_replace("{min}",$service_detail["service_min"],$languageArray["error.neworder.min"]);
    elseif( ($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) && $otoMax > $service_detail["service_max"] ):
      $error    = 1;
      $errorText= str_replace("{max}",$service_detail["service_max"],$languageArray["error.neworder.max"]);
    elseif( isset($service_detail["instagram_second"]) && $service_detail["instagram_second"] == 1 && !empty($countRow) && !($service_detail["service_package"] >= 11 && $service_detail["service_package"] <= 18) ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.there.order"];
    elseif( ( $price > $user["u_balance"] ) && $user["balance_type"] == 2 ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.balance.notenough"];
    elseif( ( $user["u_balance"] - $price < "-".$user["debit_limit"] ) && $user["balance_type"] == 1 ):
      $error    = 1;
      $errorText= $languageArray["error.neworder.balance.notenough"];
    
    else:

      // Debug: log validation result before attempting insert
      if (!empty($debugNewOrder)) {
        error_log("[NEWORDER-DEBUG] Validation passed. Proceeding to order creation.");
        error_log("[neworder debug] validation result - error=" . (isset($error) ? $error : 'NULL') . " msg=" . (isset($errorText) ? $errorText : '') . " service=" . $service . " link=" . $link . " qty=" . $quantity);
      }

      // --- Centralized validation error return (prevent silent failures) ---
      if (isset($error) && $error == 1) {
          // surface the error to UI via session
          $_SESSION["data"]["neworder_error"] = $errorText ?? 'Unknown error';

          // Detect AJAX/XHR
          $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

          if ($isAjax) {
              header('Content-Type: application/json');
              echo json_encode(['success' => 0, 'message' => $_SESSION["data"]["neworder_error"]]);
              exit;
          } else {
              header('Location: ' . site_url('neworder'));
              exit;
          }
      }

      /* Sipariş ver - başla */
        // ---- Deny duplicates: run only after all other validations passed ----
        if (!empty($service_detail['deny_duplicates']) && !empty($link)) {
            $norm_link = normalize_link($link);
            $q = $conn->prepare("
              SELECT 1
              FROM orders
              WHERE service_id = :sid
                AND LOWER(
                      REPLACE(
                        REPLACE(
                          REPLACE(
                            TRIM(TRAILING '/' FROM
                              SUBSTRING_INDEX(SUBSTRING_INDEX(order_url, '#', 1), '?', 1)
                            ),
                            'http://',''
                          ),
                          'https://',''
                        ),
                        'www.',''
                      )
                    ) = :link_norm
                AND order_status IN ('pending','processing','inprogress')
              LIMIT 1
            ");
            $q->execute([':sid' => $service_detail['service_id'], ':link_norm' => $norm_link]);
            $found = (bool)$q->fetchColumn();

            if (!empty($debugNewOrder)) {
              error_log("[neworder debug] duplicates check inside ELSE - service_id={$service_detail['service_id']} link={$link} norm={$norm_link} quantity_to_send={$quantity_to_send} found=" . ($found ? '1' : '0'));
            }

            if ($found) {
                $_SESSION["data"]["neworder_error"] = 'An active order already exists for this link.';

                $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
                          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

                if ($isAjax) {
                    header('Content-Type: application/json');
                    $alertHtml = '<div class="alert alert-danger alert-dismissible fade show" style="margin:10px 0;" role="alert">' .
                                htmlspecialchars($_SESSION["data"]["neworder_error"]) .
                                '<button type="button" class="close" data-dismiss="alert" aria-label="Close" style="font-size: 1.2em;">' .
                                '<span aria-hidden="true">&times;</span>' .
                                '</button>' .
                                '</div>';
                    echo json_encode(['success' => 0, 'message' => $_SESSION["data"]["neworder_error"], 'message_html' => $alertHtml]);
                } else {
                    header('Location: ' . site_url('neworder'));
                }
                exit;
            }
        }

        if( $service_detail["service_api"] == 0 ):
          error_log("[NEWORDER-DEBUG] Processing MANUAL order.");
          /* manuel sipariş - başla */
          $conn->beginTransaction();
          $insert = $conn->prepare("INSERT INTO orders SET order_start=:count, order_profit=:profit, order_error=:error,client_id=:c_id, service_id=:s_id, order_quantity=:quantity, order_charge=:price, order_url=:url, order_create=:create, order_extras=:extra, last_check=:last ");
          // Store the client-visible quantity in the DB; provider may receive an overflow quantity
          $insert = $insert-> execute(array("count"=>"0","c_id"=>$user["client_id"],"error"=>"-","s_id"=>$service_detail["service_id"],"quantity"=>$quantity,"price"=>$price,"profit"=>$price,"url"=>$link,"create"=>date("Y.m.d H:i:s"),"last"=>date("Y.m.d H:i:s"),"extra"=>$extras));
            if( $insert ): $last_id = $conn->lastInsertId(); endif;
          if (!empty($debugNewOrder)) {
            error_log("[neworder debug] manual insert result=" . ($insert ? '1' : '0') . " last_id=" . ($last_id ?? 'NULL'));
          }
          $update = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:id");
          $update = $update-> execute(array("balance"=>$user["u_balance"]-$price,"spent"=>$user["spent"]+$price,"id"=>$user["client_id"]));
          $insert2= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
          $insert2= $insert2->execute(array("c_id"=>$user["client_id"],"action"=>$price." A new order amounting to Balance has been placed #".$last_id.".","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
            if ( $insert && $update && $insert2 ):
              $conn->commit();
              // Skip order ids strictly within configured bounds
              if (!empty($settings["fake_order_service_enabled"]) && $settings["fake_order_service_enabled"] == 2) {
                  $minSkip = (int)($settings["min"] ?? 0);
                  $maxSkip = (int)($settings["fake_order_max"] ?? 0);
                  skipOrderAutoIncrementByLastId($conn, (int)$last_id, $minSkip, $maxSkip);
              }
              
              $user = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
              $user->execute(array("id"=>$_SESSION["neira_userid"] ));
              $user = $user->fetch(PDO::FETCH_ASSOC);
              $user['auth']                   = $_SESSION["neira_userlogin"];
              $order_data = [
                    'success'=>1,
                    'id'=>$last_id,
                    'service_id'=>$service_detail["service_id"],
                    'service'=>$service_detail["service_name"],
                    'link'=>$link,
                    'quantity'=>$quantity,
                    'price'=>$price,
                    'balance'=>$user["u_balance"],
                    // Subscription details for manual orders
                    'username' => $username,
                    'posts' => $posts,
                    'old_posts' => $old_posts ?? '',
                    'delay' => $delay,
                    'min' => $otoMin,
                    'max' => $otoMax,
                    'expiry' => $expiry
              ];
              
              // DEBUG LOGGING
              debug_log("=== MANUAL ORDER SUCCESS ===");
              debug_log("Service Package: " . $service_detail["service_package"]);
              debug_log("Username variable: '" . $username . "'");
              debug_log("Order Data: " . json_encode($order_data));
              error_log("[NEWORDER-DEBUG-MANUAL] Service Package: " . $service_detail["service_package"]);
              error_log("[NEWORDER-DEBUG-MANUAL] Username variable: '" . $username . "'");
              error_log("[NEWORDER-DEBUG-MANUAL] Order Data: " . print_r($order_data, true));

              $_SESSION["data"]["services"]   = $_POST["services"];
              $_SESSION["data"]["categories"] = $_POST["categories"];
              $_SESSION["data"]["order"]      = $order_data;
              unset($_SESSION["data"]["link"]);
unset($_SESSION["data"]["quantity"]);
				        header("Location:".site_url("order/".$last_id));
				       
                if( $settings["alert_newmanuelservice"] == 2 ):
                  if( $settings["alert_type"] == 3 ):   $sendmail = 1; $sendsms  = 1; elseif( $settings["alert_type"] == 2 ): $sendmail = 1; $sendsms=0; elseif( $settings["alert_type"] == 1 ): $sendmail=0; $sendsms  = 1; endif;
                  if( $sendsms ):
                    SMSUser($settings["admin_telephone"],"New manual order created. Order ID #".$last_id.".");
                  endif;
                  if( $sendmail ):
                    sendMail(["subject"=>"New Manual Order","body"=>"A new manual order has been created. Order ID #".$last_id.".","mail"=>$settings["admin_mail"]]);
                  endif;
                endif;
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= $languageArray["error.neworder.fail"];
            endif;
          /* manuel sipariş - bitir */
        else:
          error_log("[NEWORDER-DEBUG] Processing API order.");

          /* api ile sipariş - başla */
          $conn->beginTransaction();

          /* API SİPARİŞİ GEÇ BAŞLA (ASYNC QUEUE) */
            // Check if this is a Subscription reselling service - submit immediately
            $isSubscriptionReselling = ($service_detail["api_servicetype"] === 'Subscription reselling');
            
            if ($isSubscriptionReselling && $subscriptions == 2) {
              // IMMEDIATE SUBMISSION for Subscription reselling
              debug_log("[NEWORDER-DEBUG] Subscription reselling detected - submitting immediately to API");
              
              // Build API data according to provider documentation
              $apiData = [
                'key'      => $api_detail["api_key"],
                'action'   => 'add',
                'service'  => $service_detail["api_service"],
                'username' => $username,
                'min'      => $otoMin,
                'max'      => $otoMax,
                'delay'    => $delay
              ];
              
              // Send EXACT values from user input (validated above to be numeric)
              // If user entered 0, we send 0. If user entered 5, we send 5.
              // Note: $posts and $old_posts here assume the int values (0 if null), 
              // but validation ensured they were not null if we reached here for this package type.
              
              $apiData['posts']     = $posts;
              $apiData['old_posts'] = $old_posts;
              
              // Add expiry if set (format: DD/MM/YYYY or YYYY-MM-DD)
              if (!empty($expiry)) {
                // Convert YYYY-MM-DD to DD/MM/YYYY if needed
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
                  $parts = explode('-', $expiry);
                  $apiData['expiry'] = $parts[2] . '/' . $parts[1] . '/' . $parts[0];
                } else {
                  $apiData['expiry'] = $expiry;
                }
              }
              
              debug_log("[NEWORDER-DEBUG] API Data: " . json_encode($apiData));
              
              try {
                $get_order = $smmapi->action($apiData, $api_detail["api_url"]);
                debug_log("[NEWORDER-DEBUG] API Response: " . json_encode($get_order));
                
                if (is_object($get_order)) $get_order = json_decode(json_encode($get_order), true);
                
                if (!isset($get_order['order'])) {
                  $error    = json_encode($get_order, JSON_UNESCAPED_UNICODE);
                  $order_id = 0;
                  debug_log("[NEWORDER-ERROR] API submission failed: " . $error);
                } else {
                  $error    = "-";
                  $order_id = (string)$get_order['order'];
                  debug_log("[NEWORDER-SUCCESS] API Order ID: " . $order_id);
                }
                $order = (object)$get_order;
              } catch (Exception $e) {
                debug_log("[NEWORDER-ERROR] Exception during API submission: " . $e->getMessage());
                $error = "API Error: " . $e->getMessage();
                $order_id = 0;
                $order = (object)["error" => $error];
              }
              
              $api_charge = 0;
              $currencycharge = 1;
            } else {
              // Queue for cron: do not call provider here
              $order      = (object)["queued"=>true];
              $error      = "-";
              $order_id   = 0;
              $api_charge = 0;
              $currencycharge = 1;
            }
            ## Standart api bitti ##
          /* API SİPARİŞ GEÇ BİTTİ */
            if( $dripfeedon == 2 ):
              // --- DRIPFEED DEBUG ---
              error_log("[DRIPFEED-DEBUG] neworder.php: Creating PARENT drip-feed order. Runs: $runs, Interval: $interval");
              // --- END DRIPFEED DEBUG ---
              $insert = $conn->prepare("INSERT INTO orders SET order_start=:count, order_error=:error, client_id=:c_id, api_orderid=:order_id, service_id=:s_id, order_quantity=:quantity, order_charge=:price,
                order_url=:url,
                order_create=:create, order_extras=:extra, last_check=:last_check, order_api=:api, api_serviceid=:api_serviceid, dripfeed=:drip, dripfeed_totalcharges=:totalcharges, dripfeed_runs=:runs,
                dripfeed_interval=:interval, dripfeed_totalquantity=:totalquantity, dripfeed_delivery=:delivery
                ");
              // Save client-visible quantity; provider quantity was sent to API above
              $insert = $insert-> execute(array("count"=>"0","c_id"=>$user["client_id"],"error"=>"-","s_id"=>$service_detail["service_id"],"quantity"=>$quantity,"price"=>$price,"url"=>$link,
                "create"=>date("Y.m.d H:i:s"),"extra"=>$extras,"order_id"=>0,"last_check"=>date("Y.m.d H:i:s"),"api"=>$api_detail["id"],
                "api_serviceid"=>$service_detail["api_service"],"drip"=>$dripfeedon,"totalcharges"=>$dripfeed_totalcharges,"runs"=>$runs,
                "interval"=>$interval,"totalquantity"=>$dripfeed_totalquantity,"delivery"=>0
              ));
                if( $insert ): $dripfeed_id = $conn->lastInsertId(); endif;
                // --- DRIPFEED DEBUG ---
                error_log("[DRIPFEED-DEBUG] neworder.php: Parent drip-feed INSERT result: " . ($insert ? 'Success' : 'Fail') . ". Parent Order ID (dripfeed_id): " . $dripfeed_id);
                // --- END DRIPFEED DEBUG ---
            else:
              $dripfeed_id  = 0;
            endif;

            if( $dripfeedon != 2 ){
              $insert = $conn->prepare("INSERT INTO orders SET order_start=:count, order_error=:error, order_detail=:detail, client_id=:c_id, api_orderid=:order_id, service_id=:s_id, order_quantity=:quantity, order_charge=:price, order_url=:url,
                order_create=:create, order_extras=:extra, last_check=:last_check, order_api=:api, api_serviceid=:api_serviceid, subscriptions_status=:s_status,
                subscriptions_type=:subscriptions, subscriptions_username=:username, subscriptions_posts=:posts, subscriptions_old_posts=:old_posts, subscriptions_delay=:delay, subscriptions_min=:min,
                subscriptions_max=:max, subscriptions_expiry=:expiry, dripfeed_id=:dripfeed_id, api_charge=:api_charge, api_currencycharge=:api_currencycharge, order_profit=:profit
                ");
              // For Subscription reselling: order is already submitted, use actual order_id and empty detail
              // For others: Queue for cron with 'cronpending' marker and no order_id yet
              $order_detail_value = $isSubscriptionReselling ? "" : "cronpending";
              $order_id_value = $isSubscriptionReselling ? $order_id : 0;
              
              $insert = $insert-> execute(array("count"=>"0","c_id"=>$user["client_id"],"detail"=>$order_detail_value,"error"=>$error,"s_id"=>$service_detail["service_id"],"quantity"=>$quantity,"price"=>$price / $runs,"url"=>$link,
                "create"=>date("Y.m.d H:i:s"),"extra"=>$extras,"order_id"=>$order_id_value,"last_check"=>date("Y.m.d H:i:s"),"api"=>$api_detail["id"],
                "api_serviceid"=>$service_detail["api_service"],"s_status"=>$subscriptions_status,"subscriptions"=>$subscriptions,"username"=>$username,
                'posts'=>$posts, 'old_posts'=>$old_posts,
                "delay"=>$delay,"min"=>$otoMin,"max"=>$otoMax,"expiry"=>$expiry,"dripfeed_id"=>$dripfeed_id,"profit"=>$api_charge*$currencycharge,"api_charge"=>$api_charge,"api_currencycharge"=>$currencycharge
              ));
                if( $insert ): $last_id = $conn->lastInsertId(); endif;
            } else {
              // For dripfeed, let cron perform ALL runs; do not create first child here
              $insert = true; // keep transaction flow
              $last_id = $dripfeed_id; // redirect to parent dripfeed order
            }
              if (!empty($debugNewOrder)) {
                error_log("[neworder debug] api insert result=" . ($insert ? '1' : '0') . " last_id=" . ($last_id ?? 'NULL'));
              }

              if(is_numeric($get_id) && isset($get_id)) {
                  try {
                    $update   = $conn->prepare("UPDATE orders SET instagram_id=:igid WHERE order_id=:id ");
                    $update  -> execute(array("id"=>$last_id,"igid"=>$get_id ));
                  } catch (PDOException $e) {
                    error_log("[NEWORDER-WARNING] Failed to update instagram_id (column might be missing): " . $e->getMessage());
                  }
              }

            $update = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:id");
            $update = $update-> execute(array("balance"=>$user["u_balance"]-$price,"spent"=>$user["spent"]+$price,"id"=>$user["client_id"]));
            $insert2= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
            $insert2= $insert2->execute(array("c_id"=>$user["client_id"],"action"=>$price." A new order amounting to Balance has been placed #".$last_id.".","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));

              if ( $insert && $update && ( $order_id || $error ) && $insert2 ):
                error_log("[NEWORDER-DEBUG] Order successfully created in DB. Last ID: " . $last_id);
                $error  = 0;
                $conn->commit();
                // Skip order ids strictly within configured bounds
                if (!empty($settings["fake_order_service_enabled"]) && $settings["fake_order_service_enabled"] == 2) {
                    $minSkip = (int)($settings["min"] ?? 0);
                    $maxSkip = (int)($settings["fake_order_max"] ?? 0);
                    skipOrderAutoIncrementByLastId($conn, (int)$last_id, $minSkip, $maxSkip);
                }
                $user = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
                $user->execute(array("id"=>$_SESSION["neira_userid"] ));
                $user = $user->fetch(PDO::FETCH_ASSOC);
                $user['auth']                   = $_SESSION["neira_userlogin"];
                $order_data = [
                    'success'=>1,
                    'id'=>$last_id,
                    'service_id'=>$service_detail["service_id"],
                    'service'=>$service_detail["service_name"],
                    'link'=>$link,
                    'quantity'=>$quantity,
                    'price'=>$price,
                    'balance'=>$user["u_balance"],
                    // Subscription details
                    'username' => $username,
                    'posts' => $posts,
                    'old_posts' => $old_posts ?? '',
                    'delay' => $delay,
                    'min' => $otoMin,
                    'max' => $otoMax,
                    'expiry' => $expiry
                ];

                // DEBUG LOGGING
                debug_log("=== API ORDER SUCCESS ===");
                debug_log("Service Package: " . $service_detail["service_package"]);
                debug_log("Username variable: '" . $username . "'");
                debug_log("Order Data: " . json_encode($order_data));
                error_log("[NEWORDER-DEBUG-API] Service Package: " . $service_detail["service_package"]);
                error_log("[NEWORDER-DEBUG-API] Username variable: '" . $username . "'");
                error_log("[NEWORDER-DEBUG-API] Order Data: " . print_r($order_data, true));

                $_SESSION["data"]["services"]   = $_POST["services"];
                $_SESSION["data"]["categories"] = $_POST["categories"];
                $_SESSION["data"]["order"]      = $order_data;
                
                // Clear all form fields from session to prevent re-population
                unset($_SESSION["data"]["link"]);
                unset($_SESSION["data"]["quantity"]);
                unset($_SESSION["data"]["username"]);
                unset($_SESSION["data"]["posts"]);
                unset($_SESSION["data"]["old_posts"]);
                unset($_SESSION["data"]["delay"]);
                unset($_SESSION["data"]["min"]);
                unset($_SESSION["data"]["max"]);
                unset($_SESSION["data"]["expiry"]);
                unset($_SESSION["data"]["comments"]);
                unset($_SESSION["data"]["runs"]);
                unset($_SESSION["data"]["interval"]);
                
                 header("Location:".site_url("order/".$last_id));
              else:
                error_log("[NEWORDER-DEBUG] DB Transaction failed. Rolling back. Insert: " . ($insert ? 'OK' : 'FAIL') . ", Update: " . ($update ? 'OK' : 'FAIL') . ", Report: " . ($insert2 ? 'OK' : 'FAIL'));
                $conn->rollBack();
                $error    = 1;
                $errorText= $languageArray["error.neworder.fail"];
              endif;
          /* api ile sipariş - bitir */
        endif;
      /* Sipariş ver - bitir */
    endif;
endif;