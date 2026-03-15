

<?php

// controller.php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;



// Generate a unique API key. Uses recursion and passes $data.
function CreateApiKey($data)
{
    global $conn;
    $apikey = md5($data["email"] . $data["username"] . rand(9999, 2324332));
    $row = $conn->prepare("SELECT * FROM clients WHERE apikey = :key");
    $row->execute(["key" => $apikey]);
    if ($row->rowCount()) {
        // Pass $data to avoid infinite recursion if duplicate is generated.
        return CreateApiKey($data);
    } else {
        return $apikey;
    }
}

// Remove all roles for a client.
function guardDeleteAllRoles()
{
    global $conn, $user; // Make sure $user is available.
    $update = $conn->prepare("UPDATE clients SET access = :access WHERE client_id = :c_id");
    $update->execute([
        "c_id"   => $user["client_id"],
        "access" => "{\"admin_access\":\"0\"}"
    ]);
    header("Location:" . site_url(""));
    exit;
}

// Logout a user by unsetting session and cookies.
function guardLogout()
{
    global $user;
    unset($_SESSION["neira_userid"]);
    unset($_SESSION["neira_userpass"]);
    unset($_SESSION["neira_userlogin"]);
    setcookie("u_id", $user["client_id"], time() - 604800, "/", null, null, true);
    setcookie("u_password", $user["password"], time() - 604800, "/", null, null, true);
    setcookie("u_login", "ok", time() - 604800, "/", null, null, true);
    setcookie("a_login", "ok", time() - 604800, "/", null, null, true);
    session_destroy();
    header("Location:" . site_url(""));
    exit;
}

// Replace Turkish special characters and some punctuation.
function replace_tr($text)
{
    $text   = trim($text);
    $search = ["Ç", "ç", "Ğ", "ğ", "ı", "İ", "Ö", "ö", "Ş", "ş", "Ü", "ü", " ", ".", ",", "<", ">", "!"];
    $replace = ["c", "c", "g", "g", "i", "i", "o", "o", "s", "s", "u", "u", "-", "", "", "", "", ""];
    $new_text = str_replace($search, $replace, $text);
    return $new_text;
}

// Convert seconds to a string showing days, hours, minutes.
function convertSecToStr($secs)
{
    $output = "";
    if (3600 <= $secs) {
        $hours = floor($secs / 3600);
        $secs = $secs % 3600;
        $output = $hours . " Hours";
        if ($secs > 0) {
            $output .= " ";
        }
    }
    if (60 <= $secs) {
        $minutes = floor($secs / 60);
        $output .= $minutes . " Minutes";
    }
    return $output;
}


// Calculate the average of numeric values in an array.
function ortalama($array)
{
    $toplam = 0;
    $sayi = count($array);
    foreach ($array as $ort) {
        if (is_numeric($ort)) {
            $toplam += $ort;
        } else {
            $sayi--;
        }
    }
    if ($sayi) {
        return $toplam / $sayi;
    }
    return "NaN";
}

// Generate a referral code consisting of 5 random characters.
function createReferral()
{
    $karakterler = "1234567890abcdefghijKLMNOPQRSTuvwxyzABCDEFGHIJklmnopqrstUVWXYZ0987654321";
    $sifre = "";
    for ($i = 0; $i < 5; $i++) {
        // Append a random character from the string.
        $sifre .= $karakterler[rand(0, strlen($karakterler) - 1)];
    }
    return $sifre;
}

// Get the latest payment private code (excluding method 4).
function createPaymentCode()
{
    global $conn;
    $row = $conn->prepare("SELECT * FROM payments WHERE payment_method != :method ORDER BY payment_privatecode DESC LIMIT 1");
    $row->execute(["method" => 4]);
    $row = $row->fetch(PDO::FETCH_ASSOC);
    return $row["payment_privatecode"];
}

// Generate the shopier payment form with hidden inputs.
function generate_shopier_form($data)
{
    $api_key = $data->apikey;
    $secret = $data->apisecret;
    $user_registered = date("Y.m.d");
    $time_elapsed = time() - strtotime($user_registered);
    $buyer_account_age = (int) ($time_elapsed / 86400);
    $currency = 0;
    $dataArray = $data;
    $productinfo = str_replace("\"", "", $data->item_name);
    $producttype = 1;
    $current_language = 0;
    $current_lan = 0;
    $modul_version = "1.0.4";
    srand(time(NULL));
    $random_number = rand(1000000, 9999999);
    $args = [
        "API_key"           => $api_key,
        "website_index"     => $data->website_index,
        "platform_order_id" => $data->order_id,
        "product_name"      => $productinfo,
        "product_type"      => $producttype,
        "buyer_name"        => $data->buyer_name,
        "buyer_surname"     => $data->buyer_surname,
        "buyer_email"       => $data->buyer_email,
        "buyer_account_age" => $buyer_account_age,
        "buyer_id_nr"       => 0,
        "buyer_phone"       => $data->buyer_phone,
        "billing_address"   => $data->billing_address,
        "billing_city"      => $data->city,
        "billing_country"   => "TR",
        "billing_postcode"  => "",
        "shipping_address"  => $data->billing_address,
        "shipping_city"     => $data->city,
        "shipping_country"  => "TR",
        "shipping_postcode" => "",
        "total_order_value" => $data->ucret,
        "currency"          => $currency,
        "platform"          => 0,
        "is_in_frame"       => 1,
        "current_language"  => $current_lan,
        "modul_version"     => $modul_version,
        "random_nr"         => $random_number
    ];
    $signatureData = $args["random_nr"] . $args["platform_order_id"] . $args["total_order_value"] . $args["currency"];
    $signature = base64_encode(hash_hmac("SHA256", $signatureData, $secret, true));
    $args["signature"] = $signature;
    $args_array = [];
    foreach ($args as $key => $value) {
        $args_array[] = "<input type='hidden' name='" . $key . "' value='" . $value . "'/>";
    }
    if (!empty($dataArray->apikey) && !empty($dataArray->apisecret) && !empty($dataArray->website_index)) {
        $_SESSION["data"]["payment_shopier"] = true;
        return "<html>
                <!doctype html>
                <head>
                    <meta charset=\"UTF-8\">
                    <meta content=\"True\" name=\"HandheldFriendly\">
                    <meta http-equiv=\"X-UA-Compatible\" content=\"IE=edge\">
                    <meta name=\"robots\" content=\"noindex, nofollow, noarchive\" />
                    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1, user-scalable=0\" />
                    <title lang=\"en\">Secure Payment Page</title>
                </head>
                <body>
                    <form action=\"https://www.shopier.com/ShowProduct/api_pay4.php\" method=\"post\" id=\"shopier_payment_form\" style=\"display: none\">
                        " . implode("", $args_array) . "
                        <script>
                            setInterval(function(){
                                document.getElementById(\"shopier_payment_form\").submit();
                            }, 2000)
                        </script>
                    </form>
                </body>
                </html>";
    }
}

// Detect if the current user agent is a mobile device.
function weePayMobile()
{
    $mobile = false;
    $useragent = $_SERVER["HTTP_USER_AGENT"];
    if (preg_match("/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows (ce|phone)|xda|xiino/i", $useragent)
        || preg_match("/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i", substr($useragent, 0, 4))) {
        $mobile = true;
    }
    return $mobile;
}

// Check if a username is valid (4-32 characters: letters, digits, underscores).
function username_check($username)
{
    return (bool) preg_match("/^[a-z\d_]{4,32}$/i", $username);
}

// Validate an email address.
function email_check($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Check if user data exists based on a given condition.
function userdata_check($where, $data)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM clients WHERE " . $where . " = :data");
    $stmt->execute(["data" => $data]);
    return $stmt->rowCount() > 0;
}

// Check login credentials.
function userlogin_check($username, $pass)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM clients WHERE username = :username AND password = :password");
    $stmt->execute([
        "username" => $username,
        "password" => md5(sha1(md5($pass)))
    ]);
    return $stmt->rowCount() > 0;
}

// Get service price for a client.
function service_price($service)
{
    global $conn, $user;
    $client_id = $user["client_id"];
    $price = null;

    // Check for client-specific price first
    $stmt = $conn->prepare("SELECT service_price FROM clients_price WHERE service_id = :s_id AND client_id = :c_id");
    $stmt->execute(["s_id" => $service, "c_id" => $client_id]);
    if ($stmt->rowCount()) {
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $client_price = $row["service_price"];
        if (is_numeric($client_price)) {
            $price = (float)$client_price;
        }
    }

    // Fall back to default service price if needed
    if ($price === null) {
        $stmt = $conn->prepare("SELECT service_price FROM services WHERE service_id = :id");
        $stmt->execute(["id" => $service]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $service_price = $row["service_price"];
        $price = is_numeric($service_price) ? (float)$service_price : 0.0;
    }

    return round($price, 4);
}

// Get service price for a specific client.
function client_price($service, $userid)
{
    global $conn;
    $price = null;

    // Check for client-specific price first
    $stmt = $conn->prepare("SELECT service_price FROM clients_price WHERE service_id = :s_id AND client_id = :c_id");
    $stmt->execute(["s_id" => $service, "c_id" => $userid]);
    if ($stmt->rowCount()) {
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $client_price = $row["service_price"];
        if (is_numeric($client_price)) {
            $price = (float)$client_price;
        }
    }

    // Fall back to default service price if needed
    if ($price === null) {
        $stmt = $conn->prepare("SELECT service_price FROM services WHERE service_id = :id");
        $stmt->execute(["id" => $service]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $service_price = $row["service_price"];
        $price = is_numeric($service_price) ? (float)$service_price : 0.0;
    }

    return round($price, 4);
}

// Return count of tickets with status pending.
function open_ticket($user)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM tickets WHERE client_id = :client AND status = :status");
    $stmt->execute(["client" => $user, "status" => "pending"]);
    return $stmt->rowCount();
}

// Return count of bank payments (payment_method 6) with payment_status 1.
function open_bankpayment($user)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM payments WHERE client_id = :client AND payment_status = :status AND payment_method = :method");
    $stmt->execute(["client" => $user, "status" => 1, "method" => 6]);
    return $stmt->rowCount();
}

// Return count of new tickets (support_new = 2).
function new_ticket($user)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM tickets WHERE client_id = :client AND support_new = :new");
    $stmt->execute(["client" => $user, "new" => 2]);
    return $stmt->rowCount();
}

// Count rows in a table based on optional "where" conditions.
function countRow($data)
{
    global $conn;
    $where = "";
    $execute = [];
    if (isset($data["where"]) && !empty($data["where"])) {
        $where = "WHERE ";
        foreach ($data["where"] as $key => $value) {
            $where   .= " " . $key . " = :" . $key . " AND ";
            $execute[$key] = $value;
        }
        $where = substr($where, 0, -5);
    }
    $stmt = $conn->prepare("SELECT * FROM " . $data["table"] . " " . $where);
    $stmt->execute($execute);
    return $stmt->rowCount();
}

// Get multiple rows from a table with optional where, order, and limit clauses.
function getRows($data)
{
    global $conn;
    $where   = "";
    $order   = "";
    $limit   = "";
    $execute = [];
    if (isset($data["where"]) && !empty($data["where"])) {
        $where = "WHERE ";
        foreach ($data["where"] as $key => $value) {
            $where   .= " " . $key . " = :" . $key . " AND ";
            $execute[$key] = $value;
        }
        $where = substr($where, 0, -5);
    }
    if (isset($data["order"]) && !empty($data["order"])) {
        $order = "ORDER BY " . $data["order"] . " " . (isset($data["order_type"]) ? $data["order_type"] : "");
    }
    if (isset($data["limit"]) && !empty($data["limit"])) {
        $limit = "LIMIT " . $data["limit"];
    }
    $query = "SELECT * FROM " . $data["table"] . " " . $where . " " . $order . " " . $limit;
    $stmt = $conn->prepare($query);
    $stmt->execute($execute);
    return $stmt->rowCount() ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

// Get a single row based on where conditions.
function getRow($data)
{
    global $conn;
    $where   = "WHERE ";
    $execute = [];
    foreach ($data["where"] as $key => $value) {
        $where   .= " " . $key . " = :" . $key . " AND ";
        $execute[$key] = $value;
    }
    $where = substr($where, 0, -5);
    $stmt = $conn->prepare("SELECT * FROM " . $data["table"] . " " . $where);
    $stmt->execute($execute);
    if ($stmt->rowCount()) {
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    return [];
}

// Return the Turkish status string for orders.
function statutoTR($status)
{
    switch ($status) {
        case "pending":
            return "Pending";
        case "inprogress":
            return "In Progress";
        case "completed":
            return "Completed";
        case "partial":
            return "Partial";
        case "processing":
            return "Processing";
        case "canceled":
            return "Canceled";
        default:
            return $status;
    }
}

// Return the Turkish status for dripfeed orders.
function dripfeedstatutoTR($status)
{
    switch ($status) {
        case "active":
            return "Active";
        case "canceled":
            return "Canceled";
        case "completed":
            return "Completed";
        default:
            return $status;
    }
}

// Return the ticket status string.
function ticketStatu($status)
{
    switch ($status) {
        case "closed":
            return "Closed";
        case "answered":
            return "Answered";
        case "pending":
            return "Pending";
        default:
            return $status;
    }
}

// Return the subscription status string.
function subscriptionstatutoTR($status)
{
    switch ($status) {
        case "active":
            return "Active";
        case "canceled":
            return "Canceled";
        case "completed":
            return "Completed";
        case "paused":
            return "Paused";
        case "expired":
            return "Expired";
        case "limit":
            return "In Progress";
        default:
            return $status;
    }
}

// Map service types to numeric values.
function serviceTypeGetList($type)
{
    switch ($type) {
        case "Default":
            return 1;
        case "Package":
            return 2;
        case "Custom Comments":
            return 3;
        case "Custom Comments Package":
            return 4;
        case "Mentions":
            return 5;
        case "Mentions with hashtags":
            return 6;
        case "Mentions custom list":
            return 7;
        // Duplicate key in original code. If needed, adjust accordingly.
        case "Mentions custom list":
            return 8;
        case "Mentions user followers":
            return 9;
        case "Mentions media likers":
            return 10;
        case "Subscriptions":
            return 11;
        default:
            return null;
    }
}

// Group an array by a specific key or callback.
function array_group_by($arr, $key)
{
    if (!is_string($key) && !is_int($key) && !is_float($key) && !is_callable($key)) {
        trigger_error("array_group_by(): The key should be a string, an integer, a float, or a function", E_USER_WARNING);
    }
    $isFunction = !is_string($key) && is_callable($key);
    $grouped = [];
    foreach ($arr as $value) {
        $groupKey = null;
        if ($isFunction) {
            $groupKey = $key($value);
        } else {
            if (is_object($value)) {
                $groupKey = $value->{$key};
            } else {
                $groupKey = $value[$key];
            }
        }
        $grouped[$groupKey][] = $value;
    }
    if (func_num_args() > 2) {
        $args = func_get_args();
        foreach ($grouped as $groupKey => $value) {
            $params = array_merge([$value], array_slice($args, 2));
            $grouped[$groupKey] = call_user_func_array("array_group_by", $params);
        }
    }
    return $grouped;
}

// Force a file download.
function force_download($file)
{
    if (isset($file) && file_exists($file)) {
        header("Content-length: " . filesize($file));
        header("Content-Type: application/octet-stream");
        header("Content-Disposition: attachment; filename=\"" . basename($file) . "\"");
        readfile($file);
    } else {
        echo "No file selected";
    }
}

// Calculate total payment amount for a given day.
function dayPayments($day, $ay, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["methods"]) && is_array($extra["methods"])) {
        $where .= " AND (";
        foreach ($extra["methods"] as $method) {
            $where .= " payment_method = '" . $method . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $ay . "-" . $day . " 00:00:00";
    $last  = $year . "-" . $ay . "-" . $day . " 23:59:59";
    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute(["first" => $first, "last" => $last]);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    $charge = $row["SUM(payment_amount)"];
    return number_format($charge, 2, ".", ",");
}

// Calculate total payment amount for a given month.
function monthPayments($ay, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["methods"]) && is_array($extra["methods"])) {
        $where .= " AND (";
        foreach ($extra["methods"] as $method) {
            $where .= " payment_method = '" . $method . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $ay . "-1 00:00:00";
    $last  = $year . "-" . $ay . "-31 23:59:59";
    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute(["first" => $first, "last" => $last]);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    $charge = $row["SUM(payment_amount)"];
    return number_format($charge, 2, ".", ",");
}

// Calculate the charge amount for a given day.
function dayCharge($day, $ay, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        if (in_array("cron", $extra["status"])) {
            $where .= " order_detail = 'cronpending' OR";
        }
        if (in_array("fail", $extra["status"])) {
            $where .= " order_error != '-' OR";
        }
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $where .= " order_status = '" . $statu . "' OR";
            }
        }
        $where = rtrim($where, "OR") . ")";
    }
    if (!empty($_POST["services"]) && is_array($_POST["services"]) && !empty($extra["services"])) {
        $where .= " AND (";
        foreach ($extra["services"] as $service) {
            $where .= " service_id = '" . $service . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $ay . "-" . $day . " 00:00:00";
    $last  = $year . "-" . $ay . "-" . $day . " 23:59:59";
    $query = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1'" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute(["first" => $first, "last" => $last]);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    $charge = $row["SUM(order_charge)"];
    return number_format($charge, 2, ".", ",");
}

// Calculate the charge amount for a given month.
function monthCharge($month, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        if (in_array("cron", $extra["status"])) {
            $where .= " order_detail = 'cronpending' OR";
        }
        if (in_array("fail", $extra["status"])) {
            $where .= " order_error != '-' OR";
        }
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $where .= " order_status = '" . $statu . "' OR";
            }
        }
        $where = rtrim($where, "OR") . ")";
    }
    if (!empty($_POST["services"]) && is_array($_POST["services"]) && !empty($extra["services"])) {
        $where .= " AND (";
        foreach ($extra["services"] as $service) {
            $where .= " service_id = '" . $service . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $month . "-1 00:00:00";
    $last  = $year . "-" . $month . "-31 23:59:59";
    $query = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1'" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute(["first" => $first, "last" => $last]);
    $row    = $stmt->fetch(PDO::FETCH_ASSOC);
    $charge = $row["SUM(order_charge)"];
    return number_format($charge, 2, ".", ",");
}

// Calculate net charge (order_charge minus order_profit) for a given month.
function monthChargeNet($month, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        if (in_array("cron", $extra["status"])) {
            $where .= " order_detail = 'cronpending' OR";
        }
        if (in_array("fail", $extra["status"])) {
            $where .= " order_error != '-' OR";
        }
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $where .= " order_status = '" . $statu . "' OR";
            }
        }
        $where = rtrim($where, "OR") . ")";
    }
    if (!empty($_POST["services"]) && is_array($_POST["services"]) && !empty($extra["services"])) {
        $where .= " AND (";
        foreach ($extra["services"] as $service) {
            $where .= " service_id = '" . $service . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $month . "-1 00:00:00";
    $last  = $year . "-" . $month . "-31 23:59:59";
    $query1 = "SELECT SUM(order_profit) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1' AND order_api != '0'" . $where;
    $stmt1  = $conn->prepare($query1);
    $stmt1->execute(["first" => $first, "last" => $last]);
    $row1   = $stmt1->fetch(PDO::FETCH_ASSOC);

    $query2 = "SELECT SUM(order_charge) FROM orders WHERE order_create <= :last AND order_create >= :first AND dripfeed = '1' AND subscriptions_type = '1'" . $where;
    $stmt2  = $conn->prepare($query2);
    $stmt2->execute(["first" => $first, "last" => $last]);
    $row2   = $stmt2->fetch(PDO::FETCH_ASSOC);

    $charge = $row2["SUM(order_charge)"] - $row1["SUM(order_profit)"];
    return number_format($charge, 2, ".", ",");
}

// Return count of orders for a given day.
function dayOrders($day, $month, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        if (in_array("cron", $extra["status"])) {
            $where .= " order_detail = 'cronpending' OR";
        }
        if (in_array("fail", $extra["status"])) {
            $where .= " order_error != '-' OR";
        }
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $where .= " order_status = '" . $statu . "' OR";
            }
        }
        $where = rtrim($where, "OR") . ")";
    }
    if (!empty($extra["services"]) && !empty($_POST["services"]) && is_array($_POST["services"])) {
        $where .= " AND (";
        foreach ($extra["services"] as $service) {
            $where .= " service_id = '" . $service . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $month . "-" . $day . " 00:00:00";
    $last  = $year . "-" . $month . "-" . $day . " 23:59:59";
    $query = "SELECT order_id FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute(["first" => $first, "last" => $last]);
    return $stmt->rowCount();
}

// Return count of orders for a given month.
function monthOrders($month, $year, $extra = null)
{
    global $conn;
    $where = "";
    if (!empty($extra["status"]) && is_array($extra["status"])) {
        $where .= " AND (";
        if (in_array("cron", $extra["status"])) {
            $where .= " order_detail = 'cronpending' OR";
        }
        if (in_array("fail", $extra["status"])) {
            $where .= " order_error != '-' OR";
        }
        foreach ($extra["status"] as $statu) {
            if ($statu != "cron" && $statu != "fail") {
                $where .= " order_status = '" . $statu . "' OR";
            }
        }
        $where = rtrim($where, "OR") . ")";
    }
    if (!empty($extra["services"]) && !empty($_POST["services"]) && is_array($_POST["services"])) {
        $where .= " AND (";
        foreach ($extra["services"] as $service) {
            $where .= " service_id = '" . $service . "' OR";
        }
        $where = rtrim($where, "OR") . ")";
    }
    $first = $year . "-" . $month . "-1 00:00:00";
    $last  = $year . "-" . $month . "-31 23:59:59";
    $query = "SELECT order_id FROM orders WHERE order_create <= :last AND order_create >= :first" . $where;
    $stmt  = $conn->prepare($query);
    $stmt->execute(["first" => $first, "last" => $last]);
    return $stmt->rowCount();
}

// Format a price string to include two decimal places.
function priceFormat($price)
{
    $priceExplode = explode(".", $price);
    if (isset($priceExplode[1])) {
        if (strlen($priceExplode[1]) == 1) {
            return $price . "0";
        }
        return $price;
    }
    return $price . ".00";
}



// Return a title string based on language and key.
function title2($lang = "tr", $key, $key2 = "")
{
    $convertLang = [
        "tr" => [
            "index"       => "Homepage",
            "clients"     => "Users",
            "orders"      => "Orders",
            "dripfeeds"   => "Drip-feeds",
            "tasks"       => "Tasks",
            "subscriptions"=> "Subscriptions",
            "services"    => "Services",
            "payments"    => ["online" => "Payments", "bank" => "Bank Payments"],
            "tickets"     => "Support",
            "reports"     => "Reports",
            "appearance"  => [
                "pages"   => "Pages",
                "blog"    => "Blog",
                "menu"    => "Menu",
                "themes"  => "Theme Settings",
                "language"=> "Language Settings"
            ],
            "settings"    => [
                "general"         => "General",
                "providers"       => "Providers",
                "payment-methods" => "Payment Methods",
                "bank-accounts"   => "Bank Accounts",
                "modules"         => "Modules",
                "integrations"    => "Integrations",
                "subject"         => "Support Module",
                "alert"           => "Notifications",
                "payment-bonuses" => "Bonuses"
            ],
            "child-panels"=> "Child Panels",
            "logs"        => "Logs",
            "provider_logs"=> "Provider Logs",
            "guard_logs"  => "Guard Logs",
            "account"     => "My Account"
        ],
        "en" => [
            "index" => "Home"
        ]
    ];
    if ($key2 != "") {
        return $convertLang[$lang][$key][$key2];
    }
    return $convertLang[$lang][$key];
}

// Calculate a commission by syncing a rate.
function rateSync($sayi, $yuzde)
{
    return $sayi * $yuzde / 100;
}

// Calculate the difference in days between two dates.
function diff_day($start = "", $end = "")
{
    $dStart = new DateTime($start);
    $dEnd   = new DateTime($end);
    $dDiff  = $dStart->diff($dEnd);
    return $dDiff->days;
}

// Encrypt or decrypt a string with AES-256-CBC.
function crypt_chip($action, $string, $salt = "")
{
    if ($salt != "RjBZOXhxL3dOc3Fqc2k1SjE3RUgxdzdlR2ZCNjVESno1V0JBa1J4TStwaDV3ZTc0Q012NSsySVczbjMrUzhSaA==") {
        return false;
    }
    $key = "0|.%J.MF4AMT\$(.VU1J" . $salt . "O1SbFd\$|N83JG" . str_replace("www.", "", $_SERVER["SERVER_NAME"]) . ".~&/-_f?fge&";
    $output = false;
    $encrypt_method = "AES-256-CBC";
    $secret_key = ($key === null) ? "NULL" : $key;
    $secret_iv = "dOc3Fqc2k1SjE3RU";
    $key = hash("sha256", $secret_key);
    $iv  = substr(hash("sha256", $secret_iv), 0, 16);
    if ($action === "encrypt") {
        $output = openssl_encrypt($string, $encrypt_method, $key, 0, $iv);
        $output = base64_encode($output);
    } else if ($action === "decrypt") {
        $output = openssl_decrypt(base64_decode($string), $encrypt_method, $key, 0, $iv);
    }
    return $output;
}
 
// referralCommission: Grant commission to the referrer if applicable.
function referralCommission($current_client, $amount, $payment_method_id = 0)
{
    global $conn, $settings;
    if ($current_client['referral'] && !empty($current_client['referral']) && isset($settings['referral']) && $settings['referral'] == 2) {
        try {
            $clientStmt = $conn->prepare("SELECT * FROM clients WHERE referral_code = :referral_code");
            $clientStmt->execute(["referral_code" => $current_client['referral']]);
            $client = $clientStmt->fetch(PDO::FETCH_ASSOC);
            if ($client && $client['client_id']) {
                $commission = $amount * ($settings["ref_bonus"] / 100);
                $insertStmt = $conn->prepare("INSERT INTO payments SET client_id = :client_id, client_balance = :client_balance, 
                    payment_amount = :payment_amount, payment_method = :payment_method,
                    payment_status = :payment_status, payment_delivery = :payment_delivery, payment_note = :payment_note,
                    payment_create_date = :payment_create_date,
                    payment_update_date = :payment_update_date, payment_ip = :payment_ip,
                    payment_extra = :payment_extra");
                $insertStmt->execute([
                    "client_id"         => $client["client_id"],
                    "client_balance"    => $client["balance"] + $commission,
                    "payment_amount"    => $commission,
                    "payment_method"    => $payment_method_id,
                    "payment_status"    => 3,
                    "payment_delivery"  => 2,
                    "payment_note"      => "Referral Amount of Referred Client id : " . $current_client["client_id"],
                    "payment_create_date" => date("Y-m-d H:i:s"),
                    "payment_update_date" => date("Y-m-d H:i:s"),
                    "payment_ip"        => GetIP(),
                    "payment_extra"     => "Referral Amount of Referred Client id : " . $current_client["client_id"]
                ]);
                $updateStmt = $conn->prepare("UPDATE clients SET balance = :balance WHERE client_id = :id");
                $updateStmt->execute([
                    "id"      => $client["client_id"],
                    "balance" => $client["balance"] + $commission
                ]);
            }
        } catch (Exception $e) {
            // Handle exception if needed.
        }
    }
}

// Send an email containing the OTP code.
function send_email($email, $otp)
{
    $smtp_host     = 'premium232.web-hosting.com'; // Your SMTP host
    $smtp_port     = 587;                          // Your SMTP port
    $smtp_username = 'rahul@hostclouda.top';         // Your SMTP username
    $smtp_password = 'REDACTED-ROTATED-SECRET';                 // Your SMTP password

    $mail = new PHPMailer(true);
    try {
        // SMTP configuration
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_username;
        $mail->Password   = $smtp_password;
        $mail->SMTPSecure = 'tls';
        $mail->Port       = $smtp_port;

        // Sender and recipient settings
        $mail->setFrom($smtp_username, 'Otp Verifier');
        $mail->addAddress($email);

        // Email content
        $mail->isHTML(true);
        $mail->Subject = 'OTP code';
        $mail->Body    = 'Your OTP code is: ' . $otp;

        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// Fetch currency information.
function abcus($paramete, $id, $get)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM currency WHERE $paramete = :$paramete");
    $stmt->execute([$paramete => $id]);
    $currencys = $stmt->fetch(PDO::FETCH_ASSOC);
    return $currencys[$get];
}

// Convert a value to a formatted currency string.
function conrate($value)
{
    global $currency;
    $return = $currency['symbol'] . ($value * $currency['value']);
    return $return;
}

// Fetch URL content without POST.
function fspcurlwithoutpost($url)
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    $output = curl_exec($ch);
    curl_close($ch);
    return $output;
}

// Retrieve live currency rate.
function liverate($cur)
{
    global $settings;
    $cur = strtolower($cur);
    $siteCurrencyName = abcus("id", $settings["site_currency"], "name");
    $url = "http://www.floatrates.com/daily/" . strtolower($siteCurrencyName) . ".json";
    $response = fspcurlwithoutpost($url);
    $data = json_decode($response, true);
    $rate = isset($data[$cur]['rate']) ? $data[$cur]['rate'] : 1;
    $rate = number_format($rate, 3, '.', '');
    if ($rate == "0.000") {
        $rate = 1;
    }
    return $rate;
}

// Get API name from service_api table.
function funwithai($id)
{
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
    $stmt->execute(["id" => $id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result === false) {
        return null;
    }
    return $result['api_name'];
}
?>
