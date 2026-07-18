<?php

if (empty($user["access"]["update-prices"]) || !$user["access"]["update-prices"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

$success = false;
$error = false;
$successText = "";
$errorText = "";

  if( isset($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
      $$key = $value;
    }
    unset($_SESSION["client"]);
  endif;
if( $_POST ) {
    // Validate CSRF token
    if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], (string)$_POST["csrf_token"])) {
        header("Location:".site_url("admin/update-prices"));
        exit();
    }

    $new_profit = (float)$_POST["new_profit"];
    $type       = (int)$_POST["type"];
    $action_type = (route(2) == "decrease") ? "decrease" : "increase";

    // Validate: positive percentage within reasonable range
    if ($new_profit <= 0 || $new_profit > 1000) {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Percentage must be between 0.01 and 1000.";
        header("Location:".site_url("admin/update-prices"));
        exit();
    }

    $conn->beginTransaction();
    try {
        $services_stmt = $conn->prepare("SELECT * FROM services");
        $services_stmt->execute(array());
        $services_list = $services_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach($services_list as $service) {
            $service_id  = $service["service_id"];
            $service_api = $service["service_api"];

            // Match service filters
            // type 1 = All, type 2 = Manual (api == 0), type 3 = API (api != 0)
            if ($type == 2 && $service_api != 0) continue;
            if ($type == 3 && $service_api == 0) continue;

            // Always use current sell price (service_price) as the base.
            // This is the price the admin sees and intends to modify.
            $base_price = (float)$service["service_price"];

            // Apply mathematical formula for percentage increase/decrease
            $difference = $base_price * ($new_profit / 100);

            if ($action_type == "decrease") {
                $final_price = $base_price - $difference;
                // Prevent negative pricing
                if ($final_price < 0) $final_price = 0;
            } else {
                $final_price = $base_price + $difference;
            }

            // Round to 4 decimal places for consistency
            $final_price = round($final_price, 4);

            // Database update
            $update = $conn->prepare("UPDATE services SET service_price=:service_price WHERE service_id=:service_id");
            $update->execute(array("service_id" => $service_id, "service_price" => $final_price));
        }

        $conn->commit();
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Prices " . ucfirst($action_type) . "d Successfully";
    } catch (\Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Price update failed. All changes have been rolled back.";
    }

    header("Location:".site_url("admin/update-prices"));
    exit();
}

  require admin_view('update-prices');
