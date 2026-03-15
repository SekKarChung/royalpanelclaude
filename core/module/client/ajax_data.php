<?php 

//My code for ajax_data.php

// Custom debug log function
function ajax_debug_log($message) {
    $logFile = __DIR__ . '/../../neworder_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] [AJAX] $message\n", FILE_APPEND | LOCK_EX);
}

$symbol = $currency['symbol'];
$currency_value = $currency['value'];
$action = $_POST["action"];
$percent = $user["coustm_rate"] / 100;

if ($action == "services_list"):
    $category = $_POST["category"];
    
    $services = $conn->prepare("SELECT * FROM services WHERE category_id=:c_id && service_type=:type ORDER BY service_line ");
    $services->execute(array('c_id' => $category, 'type' => 2));
    $services = $services->fetchAll(PDO::FETCH_ASSOC);
    if ($services):
        $serviceList = "";
    else:
        $serviceList = "<option value='0'>Service not found in this category</option>";
    endif;
    foreach ($services as $service) {
        $search = $conn->prepare("SELECT * FROM clients_service WHERE service_id=:service && client_id=:c_id ");
        $search->execute(array("service" => $service["service_id"], "c_id" => $user["client_id"]));
        
        if ($service["service_secret"] == 2 || $search->rowCount()):
            $multiName = json_decode($service["name_lang"], true);
            if ($multiName[$user["lang"]]):
                $name = $multiName[$user["lang"]];
            else:
                $name = $service["service_name"];
            endif;
            $serviceList .= "<option value='" . $service['service_id'] . "'";
            if ($_SESSION["data"]["services"] == $service['service_id']):
                $serviceList .= " selected";
            endif;
            $serviceList .= ">";
            $roundedPrice = round(service_price($service["service_id"]) * $currency['value'], 8);
            // In the services_list branch we want to display currency symbol first:
            $serviceList .= $service["service_id"] . " - " . $name . " - " . $currency['symbol'] . " " . priceFormat($roundedPrice) . "</option>";
        
        endif;
    }
    
    echo json_encode(['services' => $serviceList]);

elseif ($action == "service_detail"):
    $s_id = $_POST["service"];
    $service = $conn->prepare("SELECT * FROM services WHERE service_id=:s_id");
    $service->execute(array('s_id' => $s_id));
    $service = $service->fetch(PDO::FETCH_ASSOC);
    ajax_debug_log("Service Detail Request - ID: " . $s_id . ", Package: " . $service["service_package"] . ", Name: " . $service["service_name"]);
    $service["service_price"] = service_price($service["service_id"]);
    $serviceDetails = "";
    if ($service["service_description"]):
        $description = str_replace("\n", "<br />", $service["service_description"]);
        $serviceDetails .= '<div class="form-group fields" id="description">
              <label for="service_description" class="control-label">Description</label>
              <div class="panel-body border-solid border-rounded" id="service_description">
              ' . $description . '
              </div>
            </div>';
    endif;
    
    // Reload service data (and multi-language description)
    $s_id = $_POST["service"];
    $service = $conn->prepare("SELECT * FROM services WHERE service_id=:s_id");
    $service->execute(array('s_id' => $s_id));
    $service = $service->fetch(PDO::FETCH_ASSOC);
    $service["service_price"] = service_price($service["service_id"]);
    
    $multiDesc = json_decode($service["description_lang"], true);
    if ($multiDesc[$user["lang"]]):
        $desc = $multiDesc[$user["lang"]];
    else:
        $desc = $service["service_description"];
    endif;
    
    // Calculate average time from orders
    $avarageTime = true;
    $orders = $conn->prepare("SELECT * FROM orders WHERE service_id='$s_id' && order_status='completed' ORDER BY order_id DESC LIMIT 10");
    $orders->execute(array());
    if ($orders->rowCount() < 9) { 
        $callback = 'Not Enough Data';
    }
    foreach ($orders as $order) {
        $basla = strtotime($order["order_create"]);
        $bitis = strtotime($order["last_check"]);
        $bitissil = $bitis - 900;
        $ortalama = ($bitissil - $basla);
        $orta = $ortalama / 60;
        $ortalama1 = round(abs($basla - $bitissil));
        $callback = $ortalama1 . ",";
    }
    
    $parcala = explode(",", $callback);
    $dizi = array($parcala["0"], $parcala["2"], $parcala["3"], $parcala["4"], $parcala["5"], $parcala["6"], $parcala["7"], $parcala["8"], $parcala["9"], $parcala["1"]);
    $ortalamamiz = explode(".", ortalama($dizi));
    
    if ($ortalamamiz[0] == "NaN") {
        $veri = 'Not Enough Data';
    } else {
        $veri = convertSecToStr($ortalamamiz[0]); 
    }
    
    $s["service_speed"] = $veri;
    
    $description = str_replace("\n", "<br />", $service["service_description"]);
    $fsptime = str_replace("\n", "<br />", $s["service_speed"]);
    $serviceDetails .= '<div class="form-group fields" id="description">
              <label class="control-label" for="service_description"><span>Average time</span>
              <span class="ml-1 mr-1 fa fa-exclamation-circle" data-toggle="tooltip" data-placement="top" title="The average time is based on 10 latest completed orders per 1000 quantity."></span>
              </label>
              <div class="panel-body border-solid border-rounded" id="service_description">
              ' . $fsptime . '
              </div>
            </div>
            </div>';
    
    if ($service["service_package"] == 1 || $service["service_package"] == 2 || $service["service_package"] == 3 || $service["service_package"] == 4):
        if ($service["want_username"] == 2):
            $link_type = 'Username';
        else:
            $link_type = 'Link';
        endif;
        $serviceDetails .= '<div class="form-group fields" id="order_link">
                <label class="control-label" for="field-orderform-fields-link">' . $link_type . '</label>
                <input class="form-control" name="link" value="' . $_SESSION["data"]["link"] . '" type="text" id="field-orderform-fields-link">
              </div>';
    endif;
    if ($service["service_package"] == 1):
        $serviceDetails .= '<div class="form-group fields" id="order_quantity">
                  <label class="control-label" for="field-orderform-fields-quantity">Quantity</label>
                  <input class="form-control" name="quantity" value="' . $_SESSION["data"]["quantity"] . '" type="text" id="neworder_quantity">
              </div>
              <small class="help-block min-max">Min: ' . $service["service_min"] . ' - Max: ' . $service["service_max"] . '</small>';
    endif;
    if ($service["service_package"] >= 11 && $service["service_package"] <= 18):
        $serviceDetails .= '<div class="form-group fields" id="order_link">
                <label class="control-label" for="field-orderform-fields-link">Username</label>
                <input class="form-control" name="username" value="' . $_SESSION["data"]["username"] . '" type="text" id="field-orderform-fields-link">
              </div>';
    endif;
    if ($service["service_package"] == 3):
        $serviceDetails .= '<div class="form-group fields" id="order_quantity">
              <label class="control-label" for="field-orderform-fields-quantity">Quantity</label>
              <input class="form-control" name="quantity" value="" type="text" id="neworder_quantity" disabled="">
          </div>
          <small class="help-block min-max">Min: ' . $service["service_min"] . ' - Max: ' . $service["service_max"] . '</small>';
    endif;
    if ($service["service_package"] >= 11 && $service["service_package"] <= 18):
        $serviceDetails .= '<div class="row">
            <div class="col-md-6">
                <div class="form-group fields" id="order_posts">
                    <label class="control-label" for="field-orderform-fields-posts">New Posts</label>
                    <input class="form-control" name="posts" value="' . $_SESSION["data"]["posts"] . '" type="number" id="field-orderform-fields-posts" placeholder="Future posts">
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group fields" id="order_old_posts">
                    <label class="control-label" for="field-orderform-fields-old-posts">Old Posts</label>
                    <input class="form-control" name="old_posts" value="' . $_SESSION["data"]["old_posts"] . '" type="number" id="field-orderform-fields-old-posts" placeholder="Existing posts">
                </div>
            </div>
        </div>';
        $serviceDetails .= '<div class="form-group fields" id="order_min">
              <label class="control-label" for="order_count">Quantity</label>
              <div class="row">
                  <div class="col-md-6 col-xs-6 mb-2">
                      <input type="text" class="form-control" id="order_count_min" name="min" value="' . $_SESSION["data"]["min"] . '" placeholder="Minimum">
                  </div>
                  <div class="col-md-6 col-xs-6 mb-2">
                      <input type="text" class="form-control" id="order_count_max" name="max" value="' . $_SESSION["data"]["max"] . '" placeholder="Maximum">
                  </div>
              </div>
              <small class="help-block min-max">Min: ' . $service["service_min"] . ' - Max: ' . $service["service_max"] . '</small>
          </div>
          <div class="form-group fields" id="order_delay">
              <div class="row">
                  <div class="col-md-6 col-xs-6 mb-2">
                      <label class="control-label" for="field-orderform-fields-delay">Order Delay</label>
                      <select class="form-control" name="delay" id="field-orderform-fields-delay">
                          <option value="0" ';
        if ($_SESSION["data"]["delay"] == 0):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>No delay</option>
                          <option value="300" ';
        if ($_SESSION["data"]["delay"] == 300):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>5 minutes</option>
                          <option value="600" ';
        if ($_SESSION["data"]["delay"] == 600):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>10 minutes</option>
                          <option value="900" ';
        if ($_SESSION["data"]["delay"] == 900):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>15 minutes</option>
                          <option value="1800" ';
        if ($_SESSION["data"]["delay"] == 1800):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>30 minutes</option>
                          <option value="3600" ';
        if ($_SESSION["data"]["delay"] == 3600):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>60 minutes</option>
                          <option value="5400" ';
        if ($_SESSION["data"]["delay"] == 5400):
            $serviceDetails .= ' selected';
        endif;
        $serviceDetails .= '>90 minutes</option>
                      </select>
                  </div>
                  <div class="col-md-6 col-xs-6 mb-2">
                      <label class="control-label" for="expiryDate">Expiry Date</label>
                      <div class="input-group">
                          <input class="form-control datepicker-input" name="expiry" id="expiryDate" value="' . $_SESSION["data"]["expiry"] . '" type="text" placeholder="DD/MM/YY" autocomplete="off">
                          <div class="input-group-append">
                              <button class="btn btn-outline-secondary" type="button" id="clearExpiry">Clear</button>
                          </div>
                      </div>
                  </div>
              </div>
          </div>';
    endif;
    if ($service["service_package"] == 3 || $service["service_package"] == 4):
        $serviceDetails .= '<div class="form-group fields" id="order_comment">
              <label class="control-label">Comments</label>
              <textarea class="form-control counter" name="comments" id="neworder_comment" cols="30" rows="10" data-related="quantity">' . $_SESSION["data"]["comments"] . '</textarea>
          </div>';
    endif;
    if ($service["service_dripfeed"] == 2):
        if ($_SESSION["data"]["check"]):
            $check = "checked";
        endif;
        $serviceDetails .= '<div id="dripfeed">
                <div class="form-group fields" id="order_check">
                    <label class="control-label has-depends " for="dripfeedcheckbox">
                        <div class="checkbox-container">
                        <input class="form-check-input" type="checkbox" id="dripfeedcheckbox" name="drip-feed">
                        <label class="form-check-label" for="dripfeedcheckbox">
                          Drip-feed
                        </label>
                      </div>
                    </label>
                    <div class="hidden" id="dripfeed-options">
                        <div class="form-group">
                            <label class="control-label" for="dripfeed-runs">How many times should the process be repeated?</label>
                            <input class="form-control" name="runs" value="' . $_SESSION["data"]["runs"] . '" type="text" id="dripfeed-runs">
                        </div>
                        <div class="form-group">
                            <label class="control-label" for="dripfeed-interval">How many minutes interval? (60*24 = 1440 for daily shipping)</label>
                            <input class="form-control" name="interval" value="' . $_SESSION["data"]["interval"] . '" type="text" id="dripfeed-interval">
                        </div>
                        <div class="form-group">
                            <label class="control-label" for="dripfeed-totalquantity">Total Quantity to be Sent</label>
                            <input class="form-control" name="total_quantity" value="' . $_SESSION["data"]["total_quantity"] . '" type="text" id="dripfeed-totalquantity" readonly="">
                        </div>
                    </div>
                </div>
            </div>';
    endif;
    $runs = $_POST["runs"];
    if (!$runs):
        $runs = 1;
    endif;
    $dripfeed = $_POST["dripfeed"];
    $quantity = $_POST["quantity"];
    if ($s_id != 0 && $dripfeed == "bos"):
        $price = $quantity * $service["service_price"] / 1000;
        $data = [
            'details' => $serviceDetails, 
            'price' => $currency['symbol'] . ' ' . priceFormat($price * $currency_value)
        ];
    elseif ($s_id != 0 && $dripfeed == "var"):
        $price = $runs * $quantity * $service["service_price"] / 1000;
        $data = [
            'details' => $serviceDetails, 
            'price' => $currency['symbol'] . ' ' . priceFormat($price * $currency_value)
        ];
    elseif ($s_id != 0 && !isset($dripfeed)):
        $price = $service["service_price"];
        $price1 = $price * $percent;
        $price = $price - $price1;
        $data = [
            'details' => $serviceDetails, 
            'price' => $currency['symbol'] . ' ' . priceFormat($price * $currency_value)
        ];
    else:
        $data = ['empty' => 1];
    endif;
    if ($service["service_package"] >= 11 && $service["service_package"] <= 18):
        $data["sub"] = 1;
    endif;
    echo json_encode($data);
    unset($_SESSION["data"]);

elseif ($action == "service_search"):
    $query = isset($_POST["query"]) ? trim($_POST["query"]) : '';
    $results = [];

    if ($query !== '') {
        $whereClauses = ["s.service_type = 2"]; // match services_list scope
        $params = [];

        // Build dynamic search conditions
        if (ctype_digit($query)) {
            // Numeric: match exact id or prefix, and also allow name like
            $whereClauses[] = "(s.service_id = :sid OR s.service_id LIKE :sidprefix OR s.service_name LIKE :sname)";
            $params['sid'] = (int)$query;
            $params['sidprefix'] = $query . '%';
            $params['sname'] = '%' . $query . '%';
        } else {
            // Text: match by name (case-insensitive)
            $whereClauses[] = "(s.service_name LIKE :sname)";
            $params['sname'] = '%' . $query . '%';
        }

        $sql = "SELECT s.*, c.category_name FROM services s 
                LEFT JOIN categories c ON c.category_id = s.category_id
                WHERE " . implode(' AND ', $whereClauses) . "
                ORDER BY s.service_line LIMIT 25";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $service) {
            // Visibility: service_secret == 2 (public) OR allowed in clients_service
            $visible = false;
            if ($service['service_secret'] == 2) {
                $visible = true;
            } else {
                $chk = $conn->prepare("SELECT 1 FROM clients_service WHERE service_id=:sid AND client_id=:cid LIMIT 1");
                $chk->execute(['sid' => $service['service_id'], 'cid' => $user['client_id']]);
                $visible = $chk->rowCount() > 0;
            }

            if (!$visible) { continue; }

            // Resolve localized name
            $name = $service['service_name'];
            $multiName = json_decode($service['name_lang'], true);
            if (is_array($multiName) && !empty($multiName[$user['lang']])) {
                $name = $multiName[$user['lang']];
            }

            // Price in current currency
            $roundedPrice = round(service_price($service['service_id']) * $currency_value, 8);
            $priceFormatted = $currency['symbol'] . ' ' . priceFormat($roundedPrice);

            $results[] = [
                'service_id' => (int)$service['service_id'],
                'name' => $name,
                'category_id' => (int)$service['category_id'],
                'price' => $priceFormatted
            ];
        }
    }

    echo json_encode(['results' => $results]);

elseif ($action == "service_price"):
    $service = $_POST["service"];
    $quantity = $_POST["quantity"];
    $comments = $_POST["comments"];
    $dripfeed = $_POST["dripfeed"];
    $runs = $_POST["runs"];
    if (!$runs):
        $runs = 1;
    endif; 
    $price = round((service_price($service) / 1000), 8);
    
    if ($comments):
        $quantity = count(explode("\n", $comments));
    endif;

if ($quantity == 0) {
    $totalPrice = "";
} elseif ($dripfeed == "var") {
    $totalPriNum = ($price * $quantity * $runs) * $currency_value;
    $totalPric = $totalPriNum * $percent;
    $totalPriceNum = $totalPriNum - $totalPric;
    $formattedNumber = rtrim(rtrim(number_format($totalPriceNum, 8, '.', ''), '0'), '.');
    $totalPrice = $currency['symbol'] . ' ' . $formattedNumber;
} else {
    $totalPriNum = ($price * $quantity) * $currency_value;
    $totalPric = $totalPriNum * $percent;
    $totalPriceNum = $totalPriNum - $totalPric;
    $formattedNumber = rtrim(rtrim(number_format($totalPriceNum, 8, '.', ''), '0'), '.');
    $totalPrice = $currency["symbol"] . ' ' . $formattedNumber;
}


    echo json_encode(['price' => $totalPrice, 'commentsCount' => $quantity, 'totalQuantity' => $runs * $quantity]);
 
endif;
