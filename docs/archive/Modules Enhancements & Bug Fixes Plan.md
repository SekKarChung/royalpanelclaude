# SMM Panel Modules Enhancements & Bug Fixes Plan

This document outlines a detailed step-by-step implementation plan for fixing critical logic/security errors in the modules page and adding the missing Reference System payout request feature.

---

## Step 1: CSRF Security Fix in Admin Modules Controller

### Context Injection
- **Target File**: `core/module/admin/settings.php`
- **Imports/Types**: Database connection `$conn` (PDO), session data `$_SESSION`

### Action: Find POST actions in `route(2) == 'modules'` block and add CSRF token checks
We must secure all module action update blocks. Modify the `settings.php` file under `elseif (route(2) == "modules"):` to validate the CSRF token.

#### [MODIFY] [settings.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/admin/settings.php)

Find lines 1809-1811:
```php
        if (route(3) == "module_child" && $_POST):
            // Validate and sanitize inputs
```

Replace with:
```php
        if (route(3) == "module_child" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            // Validate and sanitize inputs
```

Find lines 1859-1860:
```php
        elseif (route(3) == "module_balance" && $_POST):
            foreach ($_POST as $key => $value)
```

Replace with:
```php
        elseif (route(3) == "module_balance" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
```

Find lines 1897-1898:
```php
        elseif (route(3) == "module_cache" && $_POST):
            foreach ($_POST as $key => $value)
```

Replace with:
```php
        elseif (route(3) == "module_cache" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
```

Find lines 1935-1936:
```php
        elseif (route(3) == "ref" && $_POST):
            foreach ($_POST as $key => $value)
```

Replace with:
```php
        elseif (route(3) == "ref" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
```

Find lines 1975-1976:
```php
        elseif (route(3) == "module_level" && $_POST):
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Replace with:
```php
        elseif (route(3) == "module_level" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Find lines 2010-2011:
```php
        elseif (route(3) == "module_updates" && $_POST):
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Replace with:
```php
        elseif (route(3) == "module_updates" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Find lines 2026-2027:
```php
        elseif (route(3) == "module_google_signin" && $_POST):
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Replace with:
```php
        elseif (route(3) == "module_google_signin" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Find lines 2047-2048:
```php
        elseif (route(3) == "module_invoices" && $_POST):
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

Replace with:
```php
        elseif (route(3) == "module_invoices" && $_POST):
            if (!isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token']) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
```

### Verification
- Try executing a POST request to `/admin/settings/modules/module_cache` without `csrf_token` and verify that the response returns `{"t":"error","m":"Invalid security token.","s":"error"}`.

---

## Step 2: Canned Auto-Reply Robustness Check in Support System

### Context Injection
- **Target File**: `core/module/client/tickets.php`
- **Imports/Types**: Database connection `$conn` (PDO), `$user` (array), `$subjectRow` (array)

### Action: Avoid sending empty array auto-replies
Ensure that we check if the auto reply array is not empty before attempting to send the message.

#### [MODIFY] [tickets.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/client/tickets.php)

Find lines 357-359:
```php
                $hasAutoReply =
                    (string) ($subjectRow["auto_reply"] ?? "0") === "1" &&
                    trim((string) ($subjectRow["content"] ?? "")) !== "";
```

Replace with:
```php
                $rawAutoReply = trim((string) ($subjectRow["content"] ?? ""));
                $decodedAutoReply = json_decode($rawAutoReply, true);
                $hasAutoReply =
                    (string) ($subjectRow["auto_reply"] ?? "0") === "1" &&
                    $rawAutoReply !== "" &&
                    $rawAutoReply !== "[]" &&
                    $rawAutoReply !== '[""]' &&
                    (!is_array($decodedAutoReply) || count($decodedAutoReply) > 0);
```

### Verification
- Configure a ticket title with Auto Reply turned ON but no messages in the message list (saving `[]`). Open a ticket under that title as a client and verify no empty auto-reply message is sent.

---

## Step 3: Apply Custom Rates and Level System Discounts to Subscriptions

For both local subscriptions scraped in `local_auto_orders.php` and resold API subscriptions in `check_subs_status.php`, we must query the client's custom rate (`clients_price` table) and apply the User Level System discount (`user_levels` table) if enabled.

### Sub-step 3.1: Resold API Subscriptions Cron
- **Target File**: `core/module/client/cron/check_subs_status.php`
- **Imports/Types**: Database connection `$conn` (PDO)

#### [MODIFY] [check_subs_status.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/client/cron/check_subs_status.php)

Find lines 346-353:
```php
                    $svc_stmt = $conn->prepare(
                        "SELECT service_price, api_detail FROM services WHERE service_id = :sid",
                    );
                    $svc_stmt->execute(["sid" => $order["service_id"]]);
                    $service_info = $svc_stmt->fetch(PDO::FETCH_ASSOC);

                    $service_price =
                        (float) ($service_info["service_price"] ?? 0);
```

Replace with:
```php
                    $svc_stmt = $conn->prepare(
                        "SELECT service_price, api_detail FROM services WHERE service_id = :sid",
                    );
                    $svc_stmt->execute(["sid" => $order["service_id"]]);
                    $service_info = $svc_stmt->fetch(PDO::FETCH_ASSOC);

                    // Retrieve custom client price if it exists, otherwise fall back to default service price
                    $priceStmt = $conn->prepare("SELECT service_price FROM clients_price WHERE service_id = :s_id AND client_id = :c_id");
                    $priceStmt->execute(["s_id" => $order["service_id"], "c_id" => $order["client_id"]]);
                    $customPrice = $priceStmt->fetchColumn();

                    $service_price = ($customPrice !== false && is_numeric($customPrice)) ? (float)$customPrice : (float)($service_info["service_price"] ?? 0);
```

Find lines 373-375:
```php
                    ) {
                        $user_charge = ($service_price / 1000) * $quantity;
                    } elseif ($parent_charge > 0) {
```

Replace with:
```php
                    ) {
                        $user_charge = ($service_price / 1000) * $quantity;

                        // Apply User Level System Discount if active
                        $levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
                        $levelModuleQuery->execute();
                        $levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);
                        if ($levelModule && (int)$levelModule["status"] === 2) {
                            $clientSpentQuery = $conn->prepare("SELECT spent FROM clients WHERE client_id = :cid LIMIT 1");
                            $clientSpentQuery->execute(["cid" => $order["client_id"]]);
                            $clientSpent = (float)$clientSpentQuery->fetchColumn();

                            $levelStmt = $conn->prepare("SELECT discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
                            $levelStmt->execute(["spent" => $clientSpent]);
                            $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
                            if ($userLevel && (float)$userLevel["discount_percent"] > 0) {
                                $user_charge = $user_charge * (1 - ((float)$userLevel["discount_percent"] / 100));
                            }
                        }
                    } elseif ($parent_charge > 0) {
```

### Sub-step 3.2: Local Scraped Subscriptions Cron
- **Target File**: `core/module/client/cron/local_auto_orders.php`
- **Imports/Types**: Database connection `$conn` (PDO)

#### [MODIFY] [local_auto_orders.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/client/cron/local_auto_orders.php)

Find lines 2564-2573:
```php
        // Calculate charge: (service_price / 1000) * quantity
        // Ensure minimum charge of 0.01 to prevent zero-charge orders
        $service_price_per_1000 = (float) $svcInfo["service_price"];
        $charge = ($service_price_per_1000 / 1000) * $qty;
        if ($charge < 0.01) {
            $charge = 0.01;
            debug_cron_log(
                "Charge floored to 0.01 for order (price_per_1000=$service_price_per_1000, qty=$qty)",
            );
        }
```

Replace with:
```php
        // Calculate charge: (service_price / 1000) * quantity
        // Retrieve custom client price if it exists, otherwise fall back to default service price
        $priceStmt = $conn->prepare("SELECT service_price FROM clients_price WHERE service_id = :s_id AND client_id = :c_id");
        $priceStmt->execute(["s_id" => $sub["service_id"], "c_id" => $sub["client_id"]]);
        $customPrice = $priceStmt->fetchColumn();

        $service_price_per_1000 = ($customPrice !== false && is_numeric($customPrice)) ? (float)$customPrice : (float)$svcInfo["service_price"];
        $charge = ($service_price_per_1000 / 1000) * $qty;

        // Apply User Level System Discount if active
        $levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
        $levelModuleQuery->execute();
        $levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);
        if ($levelModule && (int)$levelModule["status"] === 2) {
            $clientSpentQuery = $conn->prepare("SELECT spent FROM clients WHERE client_id = :cid LIMIT 1");
            $clientSpentQuery->execute(["cid" => $sub["client_id"]]);
            $clientSpent = (float)$clientSpentQuery->fetchColumn();

            $levelStmt = $conn->prepare("SELECT discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
            $levelStmt->execute(["spent" => $clientSpent]);
            $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
            if ($userLevel && (float)$userLevel["discount_percent"] > 0) {
                $charge = $charge * (1 - ((float)$userLevel["discount_percent"] / 100));
            }
        }

        // Ensure minimum charge of 0.01 to prevent zero-charge orders
        if ($charge < 0.01) {
            $charge = 0.01;
            debug_cron_log(
                "Charge floored to 0.01 for order (price_per_1000=$service_price_per_1000, qty=$qty)",
            );
        }
```

### Verification
- Create a user level tier offering 10% discount. Set a client's spent amount to meet this tier. Set a custom price for a subscription service for the same client.
- Create a subscription order for this client and trigger the cron scraper scripts.
- Verify that the child order cost matches: `(custom_price / 1000) * quantity * 0.90` (and is not billed at the base service price without a discount).

---

## Step 4: Database Migration for Reference System

### Context Injection
- **Target File**: `core/module/admin/migrations/add_referral_payout_details_001.php` [NEW]
- **Imports/Types**: Database connection `$conn` (PDO)

### Action: Create database migration script to add payment details to `referral_payouts` and `ref_min` to `settings`

#### [NEW] [add_referral_payout_details_001.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/admin/migrations/add_referral_payout_details_001.php)

```php
<?php
/**
 * Migration to add payment_details column to referral_payouts table,
 * and ref_min column to settings table.
 */
header('Content-Type: text/plain');

echo "Starting referral payouts columns migration...\n";

try {
    $conn->exec("ALTER TABLE referral_payouts ADD COLUMN IF NOT EXISTS payment_details TEXT DEFAULT NULL");
    echo "[OK] referral_payouts.payment_details added.\n";
} catch (Exception $e) {
    echo "[WARN] referral_payouts.payment_details: " . $e->getMessage() . "\n";
}

try {
    $conn->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS ref_min DECIMAL(15,4) NOT NULL DEFAULT 10.0000");
    echo "[OK] settings.ref_min added.\n";
} catch (Exception $e) {
    echo "[WARN] settings.ref_min: " . $e->getMessage() . "\n";
}

echo "\n[MIGRATION COMPLETE]\n";
```

### Verification
- Run the migration script in CLI or browser (`/admin/settings/run-migration/add_referral_payout_details_001`) and verify both columns are created in the database.

---

## Step 5: Admin Referral Payout Config & Settings

### Sub-step 5.1: Modal Configuration Fields
- **Target File**: `core/module/admin/ajax_handlers/module_ref.php`
- **Imports/Types**: `$settings` (array)

#### [MODIFY] [module_ref.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/admin/ajax_handlers/module_ref.php)

Find lines 18:
```php
$return .= ">Passive</option>\r\n              </select>\r\n            </div>\r\n              <hr />\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Referral Bonus %</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_bonus\" value=\"" . $settings["ref_bonus"] . "\">\r\n            </div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Max Loading Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_max\" value=\"" . $settings["ref_max"] . "\">\r\n\t\t\t  <p class=\"help-block\">\r\n                <small>You can get a reference bonus for loading up to a maximum of Amount.</small>\r\n\t\t\t  </p>\r\n\t\t\t</div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Reference Type</label>\r\n              <select class=\"form-control\" name=\"ref_type\">\r\n                <option value=\"1\" ";
```

Replace with:
```php
$return .= ">Passive</option>\r\n              </select>\r\n            </div>\r\n              <hr />\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Referral Bonus %</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_bonus\" value=\"" . $settings["ref_bonus"] . "\">\r\n            </div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Max Loading Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_max\" value=\"" . $settings["ref_max"] . "\">\r\n\t\t\t  <p class=\"help-block\">\r\n                <small>You can get a reference bonus for loading up to a maximum of Amount.</small>\r\n\t\t\t  </p>\r\n\t\t\t</div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Minimum Payout Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_min\" value=\"" . $settings["ref_min"] . "\">\r\n\t\t\t</div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Reference Type</label>\r\n              <select class=\"form-control\" name=\"ref_type\">\r\n                <option value=\"1\" ";
```

### Sub-step 5.2: Save Config in Settings Controller
- **Target File**: `core/module/admin/settings.php`
- **Imports/Types**: Database connection `$conn` (PDO)

#### [MODIFY] [settings.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/admin/settings.php)

Find lines 1941-1949:
```php
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET referral=:referral, ref_bonus=:ref_bonus, ref_max=:ref_max, ref_type=:ref_type WHERE id=:id ");
            $update = $update->execute(array(
                "referral" => $referral,
                "ref_bonus" => $ref_bonus,
                "ref_max" => $ref_max,
                "ref_type" => $ref_type,
                "id" => 1
            ));
```

Replace with:
```php
            $ref_min = isset($_POST["ref_min"]) ? (float)$_POST["ref_min"] : 10.00;
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET referral=:referral, ref_bonus=:ref_bonus, ref_max=:ref_max, ref_type=:ref_type, ref_min=:ref_min WHERE id=:id ");
            $update = $update->execute(array(
                "referral" => $referral,
                "ref_bonus" => $ref_bonus,
                "ref_max" => $ref_max,
                "ref_type" => $ref_type,
                "ref_min" => $ref_min,
                "id" => 1
            ));
```

### Verification
- Go to `/admin/settings/modules` and click Edit on Reference System.
- Set the Minimum Payout Amount to `25` and click save.
- Verify that the database column `settings.ref_min` is updated to `25.0000`.

---

## Step 6: Client affiliates page (Controller & View)

### Sub-step 6.1: Load and Process Payouts in affiliates.php Controller
- **Target File**: `core/module/client/affiliates.php`
- **Imports/Types**: Database connection `$conn` (PDO), `$user` (array), `$settings` (array)

#### [MODIFY] [affiliates.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/client/affiliates.php)

Find lines 20-24:
```php
if( $settings["referral"] == 1  ){
  include 'themes/404.php';
  die();
}
```

Replace with:
```php
if( $settings["referral"] == 1  ){
  include 'themes/404.php';
  die();
}

$uye_id = $user["client_id"] ?? 0;

// Fetch payout requests history
$payoutsQuery = $conn->prepare("SELECT * FROM referral_payouts WHERE client_id = :cid ORDER BY created_at DESC");
$payoutsQuery->execute(["cid" => $uye_id]);
$payoutsList = $payoutsQuery->fetchAll(PDO::FETCH_ASSOC);

// Calculate total payout requested/completed
$sumQuery = $conn->prepare("SELECT SUM(amount) FROM referral_payouts WHERE client_id = :cid AND status IN ('pending', 'completed')");
$sumQuery->execute(["cid" => $uye_id]);
$totalRequested = (float)$sumQuery->fetchColumn();

// Available unpaid commission is refchar (total earned) - totalRequested
$availableCommission = (float)$user["refchar"] - $totalRequested;
if ($availableCommission < 0) {
    $availableCommission = 0;
}

$error = false;
$success = false;
$errorText = "";
$successText = "";

if ($_POST) {
    if (!isset($_POST["csrf_token"]) || $_SESSION["csrf_token"] !== $_POST["csrf_token"]) {
        $error = true;
        $errorText = "Invalid security token.";
    } else {
        $paymentDetails = trim($_POST["payment_details"] ?? '');
        $requestedAmount = $availableCommission; // Withdraw all available commission

        if ($requestedAmount < (float)$settings["ref_min"]) {
            $error = true;
            $errorText = "You must reach the minimum payout amount of " . $settings["ref_min"] . " to request payout.";
        } elseif (empty($paymentDetails)) {
            $error = true;
            $errorText = "Please enter your payment method details.";
        } elseif ((float)$user["balance"] < $requestedAmount) {
            $error = true;
            $errorText = "Insufficient account balance to request payout. The commission was already credited to your panel balance, so your current balance must be at least " . $requestedAmount . " to withdraw it.";
        } else {
            $conn->beginTransaction();
            try {
                $insert = $conn->prepare("INSERT INTO referral_payouts (client_id, amount, status, payment_details) VALUES (:cid, :amount, 'pending', :details)");
                $insert->execute([
                    "cid" => $uye_id,
                    "amount" => $requestedAmount,
                    "details" => $paymentDetails
                ]);
                $conn->commit();
                $success = true;
                $successText = "Payout request submitted successfully.";

                // Refresh list & stats
                $payoutsQuery->execute(["cid" => $uye_id]);
                $payoutsList = $payoutsQuery->fetchAll(PDO::FETCH_ASSOC);
                $sumQuery->execute(["cid" => $uye_id]);
                $totalRequested = (float)$sumQuery->fetchColumn();
                $availableCommission = (float)$user["refchar"] - $totalRequested;
            } catch (Exception $e) {
                $conn->rollBack();
                $error = true;
                $errorText = "Failed to submit payout request: " . $e->getMessage();
            }
        }
    }
}

// Pass variables to Twig via global controller data
$GLOBALS['controllerData'] = [
    "payoutsList" => $payoutsList,
    "availableCommission" => $availableCommission,
    "error" => $error ? 1 : 0,
    "errorText" => $errorText,
    "success" => $success ? 1 : 0,
    "successText" => $successText
];
```

### Sub-step 6.2: Display Payout Form & History in affiliates.twig
- **Target File**: `core/temp/client/Perfect/affiliates.twig`
- **Imports/Types**: Twig global variables `$user`, `$settings`, `$payoutsList`, `$availableCommission`, `$error`, `$errorText`, `$success`, `$successText`

#### [MODIFY] [affiliates.twig](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/temp/client/Perfect/affiliates.twig)

Find lines 67-68:
```html
		</div>

		<div class="row mt-3">
```

Replace with:
```html
		</div>

		<!-- Payout Request & History -->
		<div class="row mt-4">
			<div class="col-lg-6 col-12 mb-3 mb-lg-0">
				<div class="d-card">
					<div class="d-card-body">
						<h3 class="card-title">{{ lang['affiliates.request.title']|default('Request Payout') }}</h3>

						{% if success %}
							<div class="alert alert-success">{{ successText }}</div>
						{% endif %}
						{% if error %}
							<div class="alert alert-danger">{{ errorText }}</div>
						{% endif %}

						<p>{{ lang['affiliates.request.available']|default('Available commission for payout:') }} <strong>{{ availableCommission }}{{ site['currency'] }}</strong></p>

						<form action="{{ site['url'] }}/affiliates" method="post">
							<input type="hidden" name="csrf_token" value="{{ csrf_token }}">

							<div class="form-group">
								<label for="payment_details" class="control-label">{{ lang['affiliates.request.details']|default('Payment Method Details (e.g. PayPal Email or Bank details)') }}</label>
								<textarea class="form-control" id="payment_details" name="payment_details" rows="3" required placeholder="Enter details..."></textarea>
							</div>

							<button type="submit" class="btn btn-primary btn-block" {% if availableCommission < settings['ref_min'] %}disabled{% endif %}>
								{{ lang['affiliates.request.submit']|default('Submit Request') }}
							</button>

							{% if availableCommission < settings['ref_min'] %}
								<p class="text-danger mt-2"><small>You need a minimum of {{ settings['ref_min'] }}{{ site['currency'] }} to request payout.</small></p>
							{% endif %}
						</form>
					</div>
				</div>
			</div>

			<div class="col-lg-6 col-12">
				<div class="d-card">
					<div class="d-card-body">
						<h3 class="card-title">{{ lang['affiliates.history.title']|default('Payout Requests History') }}</h3>
						<div class="table-responsive">
							<table class="table">
								<thead>
									<tr>
										<th>Amount</th>
										<th>Status</th>
										<th>Details</th>
										<th>Requested</th>
									</tr>
								</thead>
								<tbody>
									{% if payoutsList is not empty %}
										{% for payout in payoutsList %}
											<tr>
												<td>{{ payout.amount }}{{ site['currency'] }}</td>
												<td>
													{% if payout.status == 'pending' %}
														<span class="badge bg-warning text-dark">Pending</span>
													{% elseif payout.status == 'completed' %}
														<span class="badge bg-success">Completed</span>
													{% else %}
														<span class="badge bg-danger">Rejected</span>
													{% endif %}
												</td>
												<td>{{ payout.payment_details|e }}</td>
												<td>{{ payout.created_at|date("Y-m-d H:i") }}</td>
											</tr>
										{% endfor %}
									{% else %}
										<tr>
											<td colspan="4" class="text-center">No payout requests found.</td>
										</tr>
									{% endif %}
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="row mt-3">
```

### Verification
- Log in to a client account that has `$50` total commission earned (`refchar` = 50.00). Ensure the account balance is also at least `$50`.
- Go to `/affiliates`. Fill in PayPal details and submit the request.
- Verify that a request is successfully inserted in the `referral_payouts` table, is visible under the history table as "Pending", and that the available amount is reduced to `0`.

---

## Step 7: Admin Referral Payout Management

We will register `/admin/payments/referral` sub-route in `payments.php` controller to manage pending payouts.

### Sub-step 7.1: Payout Actions & Fetching
- **Target File**: `core/module/admin/payments.php`
- **Imports/Types**: Database connection `$conn` (PDO)

#### [MODIFY] [payments.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/admin/payments.php)

Find lines 8-10:
```php
if (!route(2)):
    $route[2] = "online";
endif;
```

Replace with:
```php
if (!route(2)):
    $route[2] = "online";
endif;
```

Find lines 832-835:
```php
elseif (route(2) == "online"):
    $titleAdmin = "Online Payments";
    $access = $user["access"]["payments"];
```

Replace with:
```php
elseif (route(2) == "referral"):
    $titleAdmin = "Referral Payouts";
    $access = $user["access"]["payments"];
    if ($access):
        // Payout Approval
        if (route(3) == "approve" && isset($_GET["id"])):
            $payoutId = (int)$_GET["id"];

            // CSRF validation
            if (!isset($_GET['csrf_token']) || !isset($_SESSION['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF security token.";
                header("Location:" . site_url("admin/payments/referral"));
                exit();
            }

            $conn->beginTransaction();
            try {
                // Fetch payout
                $payoutStmt = $conn->prepare("SELECT * FROM referral_payouts WHERE id = :id AND status = 'pending' FOR UPDATE");
                $payoutStmt->execute(["id" => $payoutId]);
                $payout = $payoutStmt->fetch(PDO::FETCH_ASSOC);

                if ($payout) {
                    // Check if client has sufficient balance to deduct
                    $clientStmt = $conn->prepare("SELECT balance FROM clients WHERE client_id = :cid FOR UPDATE");
                    $clientStmt->execute(["cid" => $payout["client_id"]]);
                    $client = $clientStmt->fetch(PDO::FETCH_ASSOC);

                    if ($client && (float)$client["balance"] >= (float)$payout["amount"]) {
                        // Deduct from client balance
                        $deduct = $conn->prepare("UPDATE clients SET balance = balance - :amount WHERE client_id = :cid");
                        $deduct->execute(["amount" => $payout["amount"], "cid" => $payout["client_id"]]);

                        // Mark payout as completed
                        $complete = $conn->prepare("UPDATE referral_payouts SET status = 'completed', paid_at = NOW() WHERE id = :id");
                        $complete->execute(["id" => $payoutId]);

                        $conn->commit();
                        $_SESSION["client"]["data"]["success"] = 1;
                        $_SESSION["client"]["data"]["successText"] = "Payout approved and funds deducted from client balance.";
                    } else {
                        $conn->rollBack();
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Client has insufficient account balance to complete this payout.";
                    }
                } else {
                    $conn->rollBack();
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Payout request not found or already processed.";
                }
            } catch (Exception $e) {
                $conn->rollBack();
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Error processing payout: " . $e->getMessage();
            }
            header("Location:" . site_url("admin/payments/referral"));
            exit();
        endif;

        // Payout Rejection
        if (route(3) == "reject" && isset($_GET["id"])):
            $payoutId = (int)$_GET["id"];

            // CSRF validation
            if (!isset($_GET['csrf_token']) || !isset($_SESSION['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF security token.";
                header("Location:" . site_url("admin/payments/referral"));
                exit();
            }

            $update = $conn->prepare("UPDATE referral_payouts SET status = 'rejected' WHERE id = :id AND status = 'pending'");
            $update->execute(["id" => $payoutId]);

            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Payout request rejected.";
            header("Location:" . site_url("admin/payments/referral"));
            exit();
        endif;

        // Fetch payouts list
        $payoutsList = $conn->query("
            SELECT rp.*, c.username
            FROM referral_payouts rp
            INNER JOIN clients c ON c.client_id = rp.client_id
            ORDER BY rp.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    endif;
    require admin_view("payments_referral");
    exit();

elseif (route(2) == "online"):
    $titleAdmin = "Online Payments";
    $access = $user["access"]["payments"];
```

### Sub-step 7.2: Create Payout Management View
- **Target File**: `core/temp/admin/payments_referral.php` [NEW]
- **Imports/Types**: `$payoutsList` (array), `$success`, `$successText`, `$error`, `$errorText`

#### [NEW] [payments_referral.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/temp/admin/payments_referral.php)

```php
<?php include "header.php"; ?>

<div class="container-fluid">
    <?php if (isset($success) && $success): ?>
        <div class="alert alert-success alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <?php echo htmlspecialchars($successText, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error) && $error): ?>
        <div class="alert alert-danger alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <?php echo htmlspecialchars($errorText, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <div style="margin-bottom: 20px; display: flex; gap: 8px;">
        <a href="/admin/payments/online" class="btn btn-outline-primary">Online Payments</a>
        <a href="/admin/payments/bank" class="btn btn-outline-primary">Bank Payments</a>
        <a href="/admin/payments/referral" class="btn btn-primary">Referral Payouts</a>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading">Referral Payout Requests</div>
        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>User</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Details</th>
                            <th>Requested At</th>
                            <th>Paid At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($payoutsList)): ?>
                            <?php foreach ($payoutsList as $payout): ?>
                                <tr>
                                    <td><?php echo $payout["id"]; ?></td>
                                    <td><?php echo htmlspecialchars($payout["username"]); ?></td>
                                    <td><?php echo number_format($payout["amount"], 2); ?></td>
                                    <td>
                                        <?php if ($payout["status"] == 'pending'): ?>
                                            <span class="label label-warning">Pending</span>
                                        <?php elseif ($payout["status"] == 'completed'): ?>
                                            <span class="label label-success">Completed</span>
                                        <?php else: ?>
                                            <span class="label label-danger">Rejected</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($payout["payment_details"] ?? ''); ?></td>
                                    <td><?php echo $payout["created_at"]; ?></td>
                                    <td><?php echo $payout["paid_at"] ?: '-'; ?></td>
                                    <td>
                                        <?php if ($payout["status"] == 'pending'): ?>
                                            <a href="/admin/payments/referral/approve?id=<?php echo $payout["id"]; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; ?>" class="btn btn-success btn-xs" onclick="return confirm('Approve this request and deduct funds from client account?');">Approve</a>
                                            <a href="/admin/payments/referral/reject?id=<?php echo $payout["id"]; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; ?>" class="btn btn-danger btn-xs" onclick="return confirm('Reject this request?');">Reject</a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center">No payout requests found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include "footer.php"; ?>
```

### Sub-step 7.3: Add Referral Payout Button in online/bank views
- **Target File**: `core/temp/admin/payments.php`
- **Target File**: `core/temp/admin/payments_bank.php`

#### [MODIFY] [payments.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/temp/admin/payments.php)

Find lines 249-258:
```php
            <a href="/admin/payments/bank" class="btn btn-outline-primary" aria-label="View bank payments" style="margin-right:5px">
                Bank Payments
                <?php $bankPend = countRow([
                    "table" => "payments",
                    "where" => ["payment_method" => 7, "payment_status" => 1],
                ]); ?>
                <?php if ($bankPend): ?>
                    <span class="badge"><?php echo (int) $bankPend; ?></span>
                <?php endif; ?>
            </a>
```

Replace with:
```php
            <a href="/admin/payments/bank" class="btn btn-outline-primary" aria-label="View bank payments" style="margin-right:5px">
                Bank Payments
                <?php $bankPend = countRow([
                    "table" => "payments",
                    "where" => ["payment_method" => 7, "payment_status" => 1],
                ]); ?>
                <?php if ($bankPend): ?>
                    <span class="badge"><?php echo (int) $bankPend; ?></span>
                <?php endif; ?>
            </a>
            <a href="/admin/payments/referral" class="btn btn-outline-primary" aria-label="View referral payouts" style="margin-right:5px">
                Referral Payouts
            </a>
```

#### [MODIFY] [payments_bank.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/temp/admin/payments_bank.php)

Find lines 259-261:
```php
            <a href="/admin/payments/online" class="btn btn-outline-primary" style="margin-right:5px">
                Online Payments
            </a>
```

Replace with:
```php
            <a href="/admin/payments/online" class="btn btn-outline-primary" style="margin-right:5px">
                Online Payments
            </a>
            <a href="/admin/payments/referral" class="btn btn-outline-primary" style="margin-right:5px">
                Referral Payouts
            </a>
```

### Verification
- Go to `/admin/payments/referral` in the browser as admin. Verify that the table correctly loads all payout requests.
- Click "Approve" on a request. Verify that the client balance is successfully reduced by the payout amount, the status changes to "Completed" with the paid date populated, and the database shows status `'completed'`.
