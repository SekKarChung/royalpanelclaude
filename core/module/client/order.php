<?php

$route[0]	=	"neworder";
$title .= $languageArray["neworder.title"];

// Authenticate before reading any order.
if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  header("Location:".site_url('logout'));
  exit();
}

$order	=	$conn->prepare("SELECT orders.*, services.category_id, COALESCE(services.service_name, CONCAT('Service #', orders.service_id)) AS service_name FROM orders LEFT JOIN services ON services.service_id=orders.service_id WHERE orders.client_id=:client && orders.order_id=:orderid ");
$order-> execute(array("client"=>$user["client_id"],"orderid"=>route(1) ));

if( !$order->rowCount() ):
	header("Location:".site_url());
	exit();
else:
	$order	=	$order->fetch(PDO::FETCH_ASSOC);
	$order_data = [
        'success'=>1,
        'id'=>route(1),
        "service"=>$order["service_name"],
        "link"=>$order["order_url"],
        "quantity"=>$order["order_quantity"],
        "price"=>$order["order_charge"],
        "balance"=>$user["balance"],
        // Subscription fields
        "username"=>trim($order["subscriptions_username"] ?? ''),
        "posts"=>$order["subscriptions_posts"] ?? '',
        "old_posts"=>$order["subscriptions_old_posts"] ?? '',
        "delay"=>$order["subscriptions_delay"] ?? '',
        "min"=>$order["subscriptions_min"] ?? '',
        "max"=>$order["subscriptions_max"] ?? '',
        "expiry"=>$order["subscriptions_expiry"] ?? ''
    ];
	$_SESSION["data"]["services"]   = $order["service_id"];
	$_SESSION["data"]["categories"] = $order["category_id"];
	$_SESSION["data"]["order"]      = $order_data;
endif;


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
    $news = $conn->prepare("SELECT * FROM news ORDER BY news_date DESC");
$news->execute([]);
$news = $news->fetchAll(PDO::FETCH_ASSOC);
$newsList = [];
foreach ($news as $new) {
    $t = [];
    foreach ($new as $key => $value) {
        $t[$key] = $value;
    }
    $newsList[] = $t;
}

$categoriesRows = $conn->prepare("SELECT * FROM categories WHERE category_type=:type  ORDER BY categories.category_line ASC ");
$categoriesRows->execute(array("type"=>2));
$categoriesRows = $categoriesRows->fetchAll(PDO::FETCH_ASSOC);

$categories = [];

  foreach ( $categoriesRows as $categoryRow ) {
    $catSearch = $conn->prepare("SELECT * FROM clients_category WHERE category_id=:category AND client_id=:c_id ");
    $catSearch->execute(array("category"=>$categoryRow["category_id"],"c_id"=>$user["client_id"]));
    if( $categoryRow["category_secret"] == 2 || $catSearch->rowCount() ):
      $rows     = $conn->prepare("SELECT * FROM services WHERE category_id=:id ORDER BY service_line ASC");
      $rows     ->execute(array("id"=>$categoryRow["category_id"] ));
      $rows     = $rows->fetchAll(PDO::FETCH_ASSOC);
      $services = [];
        foreach ( $rows as $row ) {
          $s["service_price"] = service_price($row["service_id"]);
          $s["service_id"]    = $row["service_id"];
	$multiName = json_decode($row["name_lang"] ?? "", true);
	if (is_array($multiName) && !empty($multiName[$user["lang"]])) {
	    $s["service_name"] = $multiName[$user["lang"]];
	} else {
	    $s["service_name"] = $row["service_name"];
	}
          $s["service_min"]   = $row["service_min"];
          $s["service_max"]   = $row["service_max"];
          $svcSearch = $conn->prepare("SELECT * FROM clients_service WHERE service_id=:service AND client_id=:c_id ");
          $svcSearch->execute(array("service"=>$row["service_id"],"c_id"=>$user["client_id"]));
          if( $row["service_secret"] == 2 || $svcSearch->rowCount() ):
            array_push($services,$s);
          endif;
        }
      $c["category_name"]          = $categoryRow["category_name"];
      $c["category_id"]            = $categoryRow["category_id"];
      $c["category_icon"]          = $categoryRow["category_icon"];
      $c["services"]               = $services;
      array_push($categories,$c);
    endif;

  }

// Get User Level System discount details for display on new order page
$levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
$levelModuleQuery->execute();
$levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);

$userLevelName = "Default";
$userDiscountPercent = 0;
$levelSystemActive = 0;

if ($levelModule && (int)$levelModule["status"] === 2) {
    $levelSystemActive = 1;
    $levelStmt = $conn->prepare("SELECT name, discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
    $levelStmt->execute(["spent" => (float)$user["spent"]]);
    $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
    if ($userLevel) {
        $userLevelName = $userLevel["name"];
        $userDiscountPercent = (float)$userLevel["discount_percent"];
    }
}

$GLOBALS["controllerData"]["levelSystemActive"] = $levelSystemActive;
$GLOBALS["controllerData"]["userLevelName"] = $userLevelName;
$GLOBALS["controllerData"]["userDiscountPercent"] = $userDiscountPercent;
