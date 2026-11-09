# SMM Panel Admin Services Bug Fixes & Improvements

This plan contains instructions for fixing SMM Panel mass actions, resolving SQL execution errors, fixing ordering bugs when moving services between categories, preventing orphaned data when deleting services, and adding missing CSRF tokens to bulk modals.

---

## Suggestions for Improvement

1. **Transactional Integrity**: Ensure all multi-row operations use `safe_begin_transaction($conn)` and `$conn->commit()` to protect the database against partial updates.
2. **Robust Service Re-indexing**: Avoid updating `service_line` by manual offsets during moves. Instead, rebuild lines as a sequential float (e.g. `1.0`, `2.0`, `3.0`) for any impacted category.
3. **Traceable History**: Log all service actions (creation, deletion, status changes, and bulk price edits) via `logServiceUpdate` to record trace history.

---

## Step 1: Fix Global Confirmation Handler for Bulk Actions

### File: [assets/js/admin/script.js](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/assets/js/admin/script.js)

#### Context Injection
- **Context**: Admin Global JavaScript File (`script.js`).
- **Dependencies**: jQuery, Bootstrap Modal.
- **Goal**: Allow `#confirmYes` click handler to process bulk actions on all pages except the Tickets page.

#### Action: Find `handleConfirmYes` function and replace its body

##### Search Target:
```javascript
  handleConfirmYes: function (e) {
    // Let tickets-page.js own the confirm flow on the admin tickets page
    if ($('#changebulkForm input[name="bulkStatus"]').length) {
      return;
    }
    const href = $("#confirmYes").attr("href");
```

##### Replacement Code:
```javascript
  handleConfirmYes: function (e) {
    // Let tickets-page.js own the confirm flow on the admin tickets page
    if (window.location.pathname.indexOf('/admin/tickets') !== -1) {
      return;
    }
    const href = $("#confirmYes").attr("href");
```

#### Step 1 Verification:
- Go to `/admin/services` page.
- Select one or more services.
- Click the bulk option "Activate All".
- Confirm the popup dialog appears and clicking "Yes" triggers a form submit action.

---

## Step 2: Fix PDO Mixed Parameters & Move Re-indexing in Backend Controller

### File: [core/module/admin/services.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/module/admin/services.php)

#### Context Injection
- **Context**: Admin Services Controller (`services.php`).
- **Globals**: `$conn` (PDO instance), `$action`, `$services`, `$_POST`, `$_SESSION`, `$settings`, `$user`.
- **Dependencies**: `logServiceUpdate($conn, $service_id, $name, $action)` helper function.

#### Action 1: Replace `case "bulk_drip"` to use only positional parameters

##### Search Target:
```php
        case "bulk_drip":
            $val = ($_POST["drip_value"] ?? "1") === "2" ? "2" : "1";
            $ids = array_keys($services);
            $in = str_repeat("?,", count($ids) - 1) . "?";
            $stmt = $conn->prepare(
                "UPDATE services SET service_dripfeed = :v WHERE service_id IN ($in)",
            );
            $stmt->execute(array_merge([$val], $ids));
            $_SESSION["client"]["data"]["success"] = 1;
```

##### Replacement Code:
```php
        case "bulk_drip":
            $val = ($_POST["drip_value"] ?? "1") === "2" ? "2" : "1";
            $ids = array_map("intval", array_keys($services));
            $in = str_repeat("?,", count($ids) - 1) . "?";
            $stmt = $conn->prepare(
                "UPDATE services SET service_dripfeed = ? WHERE service_id IN ($in)",
            );
            $stmt->execute(array_merge([$val], $ids));
            $_SESSION["client"]["data"]["success"] = 1;
```

#### Action 2: Replace `case "assign_category"` loop to prevent re-indexing logical gaps

##### Search Target:
```php
            foreach ($services as $id => $v) {
                $sid = (int) $id;
                $cur = $currentData[$sid] ?? null;

                $updateStmt->execute([
                    ":c" => $targetCategory,
                    ":l" => $line,
                    ":id" => $sid,
                ]);
                $line += 1;

                if ($cur && (int) $cur["category_id"] !== $targetCategory) {
                    $decrementStmt->execute([
                        ":c" => (int) $cur["category_id"],
                        ":l" => (float) $cur["service_line"],
                    ]);
                }
            }
            $_SESSION["client"]["data"]["success"] = 1;
```

##### Replacement Code:
```php
            $sourceCategories = [];
            foreach ($services as $id => $v) {
                $sid = (int) $id;
                $cur = $currentData[$sid] ?? null;
                if ($cur) {
                    $sourceCategories[(int)$cur["category_id"]] = true;
                }

                $updateStmt->execute([
                    ":c" => $targetCategory,
                    ":l" => $line,
                    ":id" => $sid,
                ]);
                $line += 1;
            }

            unset($sourceCategories[$targetCategory]);
            foreach (array_keys($sourceCategories) as $srcCatId) {
                $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :c ORDER BY service_line ASC, service_id ASC");
                $stmt->execute([":c" => $srcCatId]);
                $sids = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $upd = $conn->prepare("UPDATE services SET service_line = :l WHERE service_id = :id");
                $newLine = 1.0;
                foreach ($sids as $sid) {
                    $upd->execute([":l" => $newLine, ":id" => $sid]);
                    $newLine += 1.0;
                }
            }
            $_SESSION["client"]["data"]["success"] = 1;
```

#### Action 3: Replace `case "bulk_edit_rates_commit"` to log the modifications

##### Search Target:
```php
        case "bulk_edit_rates_commit":
            $rates = $_POST["rates"] ?? [];
            if (empty($rates) || !is_array($rates)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] =
                    "No prices to update.";
                break;
            }

            $upd = $conn->prepare(
                "UPDATE services SET service_price = :p WHERE service_id = :id",
            );
            $count = 0;
            foreach ($rates as $id => $p) {
                $sid = (int) $id;
                if ($sid <= 0) {
                    continue;
                }

                $price = (float) str_replace(",", ".", (string) $p);
                if (!is_finite($price)) {
                    continue;
                }

                if ($price < 0.01) {
                    $price = 0.01;
                }

                $upd->execute([":p" => $price, ":id" => $sid]);
                $count++;
            }
            if ($count > 0) {
```

##### Replacement Code:
```php
        case "bulk_edit_rates_commit":
            $rates = $_POST["rates"] ?? [];
            if (empty($rates) || !is_array($rates)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] =
                    "No prices to update.";
                break;
            }

            $sids = array_map("intval", array_keys($rates));
            if (!empty($sids)) {
                $inClause = implode(',', array_fill(0, count($sids), '?'));
                $origStmt = $conn->prepare("SELECT service_id, service_name, service_price FROM services WHERE service_id IN ($inClause)");
                $origStmt->execute($sids);
                $origServices = [];
                while ($row = $origStmt->fetch(PDO::FETCH_ASSOC)) {
                    $origServices[(int)$row["service_id"]] = $row;
                }

                $upd = $conn->prepare(
                    "UPDATE services SET service_price = :p WHERE service_id = :id",
                );
                $count = 0;
                foreach ($rates as $id => $p) {
                    $sid = (int) $id;
                    if ($sid <= 0 || !isset($origServices[$sid])) {
                        continue;
                    }

                    $price = (float) str_replace(",", ".", (string) $p);
                    if (!is_finite($price)) {
                        continue;
                    }

                    if ($price < 0.01) {
                        $price = 0.01;
                    }

                    $oldPrice = (float)$origServices[$sid]["service_price"];
                    if (abs($price - $oldPrice) > 1e-6) {
                        $upd->execute([":p" => $price, ":id" => $sid]);
                        $action = $price > $oldPrice ? "price_increased" : "price_decreased";
                        logServiceUpdate($conn, $sid, $origServices[$sid]["service_name"], $action, $oldPrice, $price);
                        $count++;
                    }
                }
            }
            if ($count > 0) {
```

#### Action 4: Replace `case "del_service"` to clean up tables and log deletion

##### Search Target:
```php
            $ids = array_keys($services);
            $in = str_repeat("?,", count($ids) - 1) . "?";
            $stmt = $conn->prepare(
                "DELETE FROM services WHERE service_id IN ($in)",
            );
            $stmt->execute($ids);

            $_SESSION["client"]["data"]["success"] = 1;
```

##### Replacement Code:
```php
            $ids = array_map("intval", array_keys($services));
            if (!empty($ids)) {
                $inClause = implode(',', array_fill(0, count($ids), '?'));
                $fetchStmt = $conn->prepare("SELECT service_id, service_name FROM services WHERE service_id IN ($inClause)");
                $fetchStmt->execute($ids);
                $servicesToLog = $fetchStmt->fetchAll(PDO::FETCH_ASSOC);

                $in = str_repeat("?,", count($ids) - 1) . "?";

                $stmtDelPrice = $conn->prepare("DELETE FROM clients_price WHERE service_id IN ($in)");
                $stmtDelPrice->execute($ids);

                $stmtDelFav = $conn->prepare("DELETE FROM clients_service WHERE service_id IN ($in)");
                $stmtDelFav->execute($ids);

                $stmt = $conn->prepare(
                    "DELETE FROM services WHERE service_id IN ($in)",
                );
                $stmt->execute($ids);

                foreach ($servicesToLog as $sLog) {
                    logServiceUpdate($conn, $sLog["service_id"], $sLog["service_name"], "deleted");
                }
            }

            $_SESSION["client"]["data"]["success"] = 1;
```

#### Step 2 Verification:
- Enable/disable dripfeed bulk action on selected services. Verify no SQL syntax error is thrown.
- Move services from Category A to Category B. Verify `service_line` fields in Category A are cleanly re-indexed and sequence has no logical gaps or duplicates.
- Bulk Edit rates using modal, modify prices, and verify the changes are correctly written to the DB and logged inside the `service_updates` table.
- Perform a bulk service delete. Verify records are removed from `services`, `clients_price` and `clients_service` tables, and deletion action is logged inside the `service_updates` table.

---

## Step 3: Insert CSRF Input to Bulk Edit Modal Form

### File: [core/temp/admin/services.php](file:///c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026/core/temp/admin/services.php)

#### Context Injection
- **Context**: HTML template file for admin services page (`services.php`).
- **Dependencies**: PHP Session data containing security token `$_SESSION["csrf_token"]`.

#### Action: Find `id="bulkRatesSaveForm"` and add the CSRF hidden input

##### Search Target:
```html
      <form id="bulkRatesSaveForm" action="<?php echo site_url(
          "admin/services/multi-action",
      ); ?>" method="post" style="display:block; margin:0;">
        <input type="hidden" name="bulkStatus" value="bulk_edit_rates_commit">
```

##### Replacement Code:
```html
      <form id="bulkRatesSaveForm" action="<?php echo site_url(
          "admin/services/multi-action",
      ); ?>" method="post" style="display:block; margin:0;">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ""; ?>">
        <input type="hidden" name="bulkStatus" value="bulk_edit_rates_commit">
```

#### Step 3 Verification:
- Perform bulk rates edit.
- Save the form. Verify the submission redirects back successfully instead of outputting an "Invalid security token" JSON error.
