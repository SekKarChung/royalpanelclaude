# /neworder (client "New Order" page) — Audit Report and Implementation Plan (for "Mini" executor)

Baseline: branch `backend-round3`, PHP 8.3, MySQL/MariaDB, Twig theme `Perfect`, vanilla JS page script.
Audit method: static code reading of every file in the order flow + running the existing test files. NOT verified: live DB, live browser, `scheduled_orders.php`, `neworder_legacy_markup.php`, `api.php`, `massorder.php` internals (only their calls into shared helpers were checked).

---

## 0. RULES FOR THE EXECUTOR (read first)

1. Locate code by the quoted **anchor text**, never by line number. Line numbers are only hints.
2. Apply steps in order (Step 1 → Step 8). After each step run its **Verification** bullets. Do not continue if a verification fails; fix the step first.
3. Every "Find" block must match EXACTLY ONCE. If it matches 0 or 2+ times, STOP and report; do not guess.
4. Do not edit any file not listed in a step. Do not reformat surrounding code. Do not rename functions.
5. `assets/js/panel/perfect/neworder-page.js` and `public/assets/js/panel/perfect/neworder-page.js` MUST stay byte-identical (Step 4 copies one onto the other). Same for the two `neworder.css` files (Step 5).
6. Files that already carry other uncommitted work and must NOT be touched: `core/module/admin/*`, `core/temp/admin/*`, `tests/admin/*`.
7. Shell: Git Bash. Run commands from the repo root `C:\Users\karch\Downloads\RoyalPanel_1462026`.
8. Already applied before this plan (do not redo): `core/lib/neworder_page.php`, function `neworderFetchVisibleService()` now selects `c.category_type` (fixes "The selected service is unavailable."). Verify with:
   `grep -n "c.category_type," core/lib/neworder_page.php` → must print 1 line.

---

## 1. AUDIT FINDINGS

Severity: **H** = wrong money/orders/blocks users, **M** = wrong behavior users notice, **L** = hygiene/latent.

| ID | Sev | File | Finding |
|----|-----|------|---------|
| N-01 | H | `core/lib/neworder_page.php` | **FIXED already.** Guard in `neworder.php` required `category_type` on a row that never contained it, so every order failed with "The selected service is unavailable." |
| N-02 | H | `core/lib/neworder_page.php` `neworderNormalizeLink()` | Regex `/[#?].*$/` deletes the whole query string, so `youtube.com/watch?v=AAA` and `...?v=BBB` look identical; with `deny_duplicates` a user is blocked from ordering a second, different video. It also lowercases and strips http/www. OWNER DECISION: compare the exact link (Step 1A + Step 10). |
| N-03 | H | `neworder_page.php` `neworderValidateInput()` + `neworder-page.js` `validateFields()` | Drip-feed rejects when `quantity * runs > service_max`. Max applies per run (each run is sent to the provider as `quantity`); total may exceed max. Legitimate drip-feed orders (e.g. 1000 × 30 runs on a max-10000 service) are refused. |
| N-04 | H | `core/module/client/neworder.php` (1062 handler) + `index.php` request key | Request key lives in `$_SESSION["neworder_request_key"]`, shared by all tabs. Tab A places order → key rotates. Tab B (still holding the old key) submits a DIFFERENT order → DB unique-key hit → code silently redirects to tab A's order page. User believes the order was placed; it was not. |
| N-05 | M | `neworder-page.js` | `.nav-prev` / `.nav-next` arrows do nothing: `public/assets/js/functioning.js` exits early when `NewOrderPage` exists, and `neworder-page.js` has no handler. |
| N-06 | M | `neworder.twig` | Platform filter buttons (Instagram, Twitter, …) are hard-coded. Buttons with no matching category show an empty "No categories available for this filter" state. |
| N-07 | M | `neworder.twig` | Mojibake text in the Favourites `<option>` (`â­ Favourite Services`). |
| N-08 | M | `ajax_data.php` `service_price` | Shown discount % is `coustm_rate% + level%` (sum) but the charge applies them multiplicatively (10% + 10% shows "20%" but is 19%). |
| N-09 | M | `neworder-page.js`, `neworder.php` | (a) `renderFields()` reads `saved.dripfeed`, but when the same service is re-rendered the preserved form data key is `"drip-feed"` → checkbox state lost. (b) Failed validation does not persist the drip-feed checkbox. (c) `dripfeed_checked` is never cleared after a successful order → next order starts with drip-feed pre-checked. |
| N-10 | M | `core/module/client/order.php` + `neworder.twig` | `order.php` writes `$_SESSION["data"]["order"]`; `neworder.twig` renders a green "Your order received" banner from it, so the banner reappears on `/` after merely viewing any order. |
| N-11 | M | `neworder_page.php` `neworderValidateInput()` | Server does not validate `delay` (UI offers only 0/300/600/900/1800/3600/5400; POST accepts any int incl. negative). `runs` and `interval` have no upper bound → `dripfeed_totalquantity` (int(11)) can overflow → generic DB error. |
| N-12 | M | `neworder_page.php` | `link` length unbounded; `orders.order_url_norm` is `varchar(768)`. Very long links produce a generic "error occurred" instead of a clear message. |
| N-13 | M | `ajax_data.php` `service_detail` | Typed field `service.description` is raw DB text; JS renders with `textContent`, so admin descriptions containing `<br>` / tags display literally. (`services_public_detail` already strips tags correctly.) |
| N-14 | M | `ajax_data.php` `toggle_favorite` | Does not check the service is visible to the client; check-then-insert race can raise a duplicate-key exception → HTTP 500. |
| N-15 | M | `ajax_data.php`, `neworder.php` | Performance: `services_list` loads every visible service of the panel then filters by category in PHP; favourites loop runs 2 level-discount queries per favourite (N+1); `news` query has no LIMIT. |
| N-16 | L | `neworder.php` | `instagram_second` is read in 3 places but no such column exists in `db/schema.sql` (dead code; only `deny_duplicates` is real). |
| N-17 | L | multiple | Many hard-coded English error strings instead of `$languageArray` keys. |
| N-18 | L | `neworder.php` | Drip-feed is accepted for non-API (manual) services; unverified that cron processes dripfeed parents with `order_api=0`. Owner decision needed (not changed by this plan). |
| N-19 | L | `neworder.php` | `last_check`/`order_create` written with `Y.m.d H:i:s` in some branches and `Y-m-d H:i:s` in others (MySQL accepts both; inconsistent). Not changed by this plan. |
| N-20 | L | `neworder-page.js` | No star/favourite toggle exists inside the /neworder service dropdown (only on `/services`), so the "Favourite Services" category cannot be populated from this page. |
| N-21 | L | `neworder.twig` | CSS links use relative `assets/Perfect/css/...` instead of `{{ site['url'] }}/assets/...`. Not changed by this plan. |

### Improvement suggestions (not all are in the plan; marked ✔ if implemented below)

1. ✔ Show the user's current balance directly under "Total Charge" (Step 8).
2. Show the required amount in the "insufficient balance" error (needs language-key change; owner decision).
3. Add keyboard navigation (ArrowUp/ArrowDown/Enter) and `role="listbox"` on the custom category/service dropdowns (accessibility).
4. Remember the last-used category/service per client (DB column or localStorage).
5. For subscription packages (11–19) the charge box is blank; show text "Charged per delivered post" instead.
6. Move all hard-coded English strings (N-17) into `$languageArray` keys.
7. Add a star button inside the service dropdown items to make favourites usable on this page (N-20).
8. Per-platform link placeholder/validation (e.g. Instagram requires `instagram.com/...`).
9. Add a DB index only if `EXPLAIN` shows a scan: `orders(client_id, service_id, order_status)` for the duplicate check.
10. Add Playwright coverage for: drip-feed with large total, two-tab double submit, nav arrows (extend `tests/neworder/neworder.spec.js`).

---

## 2. STEP 1 — Shared library: `core/lib/neworder_page.php`

**Context injection**
- File starts with `declare(strict_types=1);` → all int/string types are strict; do not pass `null` to `strlen()`.
- `$input` is the array returned by `neworderNormalizeInput()`: keys used here are `link` (string), `delay` (int, defaults 0), `runs` (?int), `interval` (?int), `dripfeed` (bool).
- Error format: `$add(string $code, string $field, array $params = [])`; messages are produced by `neworderErrorMessage()` in the same file.
- `neworderNormalizeLink()` is also called by `core/module/client/api.php` and `core/module/client/massorder.php`; keep its signature `(string): string`.

**Current State:** `neworderNormalizeLink` strips queries; drip-feed total-max check exists; no delay/link-length/runs/interval bounds; `neworderFetchVisibleServices` has no category filter.

### 1A. Replace `neworderNormalizeLink` (OWNER DECISION: store the exact link)

Rule: the stored comparison value is the link exactly as the user typed it. Only surrounding whitespace and trailing "/" are ignored. No lowercasing, no query/fragment stripping, no http/https or www changes.

Find (exact):
```php
function neworderNormalizeLink(string $value): string
{
    $value = trim($value);
    $value = preg_replace("#^https?://#i", "", $value) ?? $value;
    $value = preg_replace("#^www\.#i", "", $value) ?? $value;
    $value = preg_replace('/[#?].*$/', "", $value) ?? $value;
    return strtolower(rtrim($value, "/"));
}
```
Replace with:
```php
function neworderNormalizeLink(string $value): string
{
    // Exact-link matching: ignore only surrounding whitespace and trailing slashes.
    return rtrim(trim($value), "/");
}
```

### 1B. Drip-feed: remove total-max, add bounds

Find (exact):
```php
        if (
            $quantity > 0 &&
            $input["runs"] !== null &&
            $quantity * $input["runs"] > $maximum
        ) {
            $add("dripfeed_total_max", "runs", ["max" => $maximum]);
        }
```
Replace with:
```php
        if ($input["runs"] !== null && $input["runs"] > 1000) {
            $add("runs_too_large", "runs", ["max" => 1000]);
        }
        if ($input["interval"] !== null && $input["interval"] > 44640) {
            $add("interval_too_large", "interval", ["max" => 44640]);
        }
```

### 1C. Link length

Find (exact):
```php
    if (in_array($package, [1, 2, 3, 4], true) && $input["link"] === "") {
        $add("link_required", "link");
    }
```
Replace with:
```php
    if (in_array($package, [1, 2, 3, 4], true) && $input["link"] === "") {
        $add("link_required", "link");
    }

    if (
        in_array($package, [1, 2, 3, 4], true) &&
        strlen($input["link"]) > 700
    ) {
        $add("link_too_long", "link", ["max" => 700]);
    }
```

### 1D. Delay whitelist (subscription packages only)

Find (exact):
```php
    if ($package >= 11 && $package <= 19) {
        if ($input["username"] === "") {
            $add("username_required", "username");
        }
```
Replace with:
```php
    if ($package >= 11 && $package <= 19) {
        if (
            !in_array(
                $input["delay"],
                [0, 300, 600, 900, 1800, 3600, 5400],
                true,
            )
        ) {
            $add("delay_invalid", "delay");
        }
        if ($input["username"] === "") {
            $add("username_required", "username");
        }
```

### 1E. Error messages

Find (exact):
```php
        "quantity_max", "dripfeed_total_max" => str_replace(
```
Replace with:
```php
        "quantity_max" => str_replace(
```

Find (exact):
```php
        "dripfeed_not_supported"
            => "The selected service does not support drip-feed.",
```
Replace with:
```php
        "dripfeed_not_supported"
            => "The selected service does not support drip-feed.",
        "link_too_long" => "Link must be at most " .
            (string) ($params["max"] ?? 700) .
            " characters.",
        "delay_invalid" => "Choose one of the listed order delay values.",
        "runs_too_large" => "Drip-feed runs cannot exceed " .
            (string) ($params["max"] ?? 1000) .
            ".",
        "interval_too_large" => "Drip-feed interval cannot exceed " .
            (string) ($params["max"] ?? 44640) .
            " minutes.",
```

### 1F. Category filter in `neworderFetchVisibleServices`

Edit 1 — Find (exact):
```php
function neworderFetchVisibleServices($conn, int $clientId): array
{
    // Simple static cache to avoid repeated DB queries within same request
    static $cache = [];
    if (isset($cache[$clientId])) {
        return $cache[$clientId];
    }
```
Replace with:
```php
function neworderFetchVisibleServices(
    $conn,
    int $clientId,
    ?int $categoryId = null,
): array {
    // Simple static cache to avoid repeated DB queries within same request
    static $cache = [];
    $cacheKey = $clientId . ":" . ($categoryId === null ? "all" : $categoryId);
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }
    $categoryClause =
        $categoryId === null ? "" : " AND s.category_id = :category_id";
```

Edit 2 — Find (exact):
```php
           AND (c.category_secret = 2 OR cc.client_id IS NOT NULL)
         ORDER BY c.category_line ASC, s.service_line ASC",
    );
    $stmt->execute([
        "service_client_id" => $clientId,
        "category_client_id" => $clientId,
        "price_client_id" => $clientId,
    ]);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $cache[$clientId] = $result;
    return $result;
```
Replace with:
```php
           AND (c.category_secret = 2 OR cc.client_id IS NOT NULL)" .
            $categoryClause .
            "
         ORDER BY c.category_line ASC, s.service_line ASC",
    );
    $params = [
        "service_client_id" => $clientId,
        "category_client_id" => $clientId,
        "price_client_id" => $clientId,
    ];
    if ($categoryId !== null) {
        $params["category_id"] = $categoryId;
    }
    $stmt->execute($params);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $cache[$cacheKey] = $result;
    return $result;
```

**Verification (Step 1)**
- `php -l core/lib/neworder_page.php` → "No syntax errors".
- `grep -c "dripfeed_total_max" core/lib/neworder_page.php` → `0`.
- `php tests/neworder/neworder_page_test.php` → `neworder_page_test: PASS`.
- Quick check: `php -r 'require "core/lib/neworder_page.php"; echo neworderNormalizeLink(" https://youtube.com/watch?v=AbC&utm_source=x/ "), PHP_EOL;'` -> prints `https://youtube.com/watch?v=AbC&utm_source=x` (case and query untouched).

---

## 3. STEP 2 — Controller: `core/module/client/neworder.php`

**Context injection**
- Variables in scope at the POST handler: `$conn` (PDO), `$user` (array), `$serviceDetail` (array from `neworderFetchVisibleService`), `$requestKey` (string), `$normalizedLink` (string), `$quantity` (int), `$ordersHasRequestKey` (bool), `$languageArray` (array), helper `site_url(string): string`, helper `neworderPageUrl(): string`.
- `$_SESSION["data"]` holds form state between redirects.

### 2A. Request-key conflict must not hide a different order (N-04)

Find (exact):
```php
            $existing = $conn->prepare(
                "SELECT order_id
                 FROM orders
                 WHERE client_id = :client_id
                   AND order_request_key = :request_key
                 LIMIT 1",
            );
            $existing->execute([
                "client_id" => (int) $user["client_id"],
                "request_key" => $requestKey,
            ]);
            $existingId = (int) $existing->fetchColumn();
            if ($existingId > 0) {
                header("Location: " . site_url("order/" . $existingId));
                exit();
            }
```
Replace with:
```php
            $existing = $conn->prepare(
                "SELECT order_id, service_id, order_url_norm, order_quantity
                 FROM orders
                 WHERE client_id = :client_id
                   AND order_request_key = :request_key
                 LIMIT 1",
            );
            $existing->execute([
                "client_id" => (int) $user["client_id"],
                "request_key" => $requestKey,
            ]);
            $existingRow = $existing->fetch(PDO::FETCH_ASSOC);
            if ($existingRow) {
                $sameOrder =
                    (int) $existingRow["service_id"] ===
                        (int) $serviceDetail["service_id"] &&
                    (string) $existingRow["order_url_norm"] === $normalizedLink &&
                    (int) $existingRow["order_quantity"] === $quantity;
                if ($sameOrder) {
                    // Genuine double-submit of the same form: show the original order.
                    header(
                        "Location: " .
                            site_url("order/" . (int) $existingRow["order_id"]),
                    );
                    exit();
                }
                // Same key, different order (e.g. second browser tab): do NOT pretend success.
                $_SESSION["data"]["neworder_error"] =
                    "This order form was already used. Reload the page and submit again.";
                header("Location: " . neworderPageUrl());
                exit();
            }
```

### 2B. Persist / clear the drip-feed checkbox (N-09b, N-09c)

Find (exact):
```php
        foreach ($persistKeys as $key) {
            if (array_key_exists($key, $_POST)) {
                $_SESSION["data"][$key] = $_POST[$key];
            }
        }
```
Replace with:
```php
        foreach ($persistKeys as $key) {
            if (array_key_exists($key, $_POST)) {
                $_SESSION["data"][$key] = $_POST[$key];
            }
        }
        $_SESSION["data"]["dripfeed_checked"] = isset($_POST["drip-feed"])
            ? 1
            : 0;
```

Find (exact):
```php
            "interval",
            "neworder_error",
        ]
        as $key
    ) {
```
Replace with:
```php
            "interval",
            "neworder_error",
            "dripfeed_checked",
        ]
        as $key
    ) {
```

### 2C. Stop the stale "Your order received" banner (N-10)

Find (exact):
```php
if (empty($_POST)):
    // Ensure CSRF token exists for the form
```
Replace with:
```php
if (empty($_POST)):
    // The success banner is only meaningful right after placing an order; successful orders
    // redirect to /order/{id}, so any leftover value here came from viewing an order page.
    unset($_SESSION["data"]["order"]);

    // Ensure CSRF token exists for the form
```

### 2D. Favourites: resolve level discount once (N-15)

Find (exact):
```php
        foreach ($favRows as $row) {
```
Replace with:
```php
        $favLevelDiscount = neworderResolveLevelDiscount(
            $conn,
            (float) ($user["spent"] ?? 0),
        );
        foreach ($favRows as $row) {
```

Find (exact):
```php
            $discounts = neworderApplyClientDiscounts(
                $conn,
                (float) $row["effective_price"],
                $user,
            );
```
Replace with:
```php
            $discounts = neworderApplyClientDiscounts(
                $conn,
                (float) $row["effective_price"],
                $user,
                $favLevelDiscount,
            );
```

### 2E. Bound the news query (N-15)

Find (exact):
```php
    $news = $conn->prepare("SELECT * FROM news ORDER BY news_date DESC");
```
Replace with:
```php
    $news = $conn->prepare("SELECT * FROM news ORDER BY news_date DESC LIMIT 20");
```

**Verification (Step 2)**
- `php -l core/module/client/neworder.php` → no syntax errors.
- `grep -c 'unset($_SESSION\["data"\]\["order"\])' core/module/client/neworder.php` → `1`.
- `grep -c "dripfeed_checked" core/module/client/neworder.php` → `3` or more (formKeys list already had one; plus the two added).
- `php tests/neworder/neworder_contract_test.php` → if it fails because it string-matches the OLD 1062 block, update only that assertion's expected substring to `"SELECT order_id, service_id, order_url_norm, order_quantity"`; report any other failure unchanged.

---

## 4. STEP 3 — AJAX handler: `core/module/client/ajax_data.php`

**Context injection**
- Helper `neworderJson(array $payload, int $status = 200): never` already defined at top of file.
- `neworderFetchVisibleService($conn, int $clientId, int $serviceId): ?array` and `neworderFetchVisibleServices($conn, int $clientId, ?int $categoryId = null): array` (after Step 1) come from `core/lib/neworder_page.php`.
- Variables available: `$conn`, `$user`, `$clientId` (int), `$currency` (array with `symbol`, `value`).

### 3A. `services_list`: SQL category filter + discounted per-1000 price (N-08 latent, N-15)

Find (exact):
```php
    $rows = neworderFetchVisibleServices($conn, (int) $user["client_id"]);
    $services = [];
    $serviceListHtml = "";
```
Replace with:
```php
    $rows = neworderFetchVisibleServices(
        $conn,
        (int) $user["client_id"],
        $categoryId,
    );
    $services = [];
    $serviceListHtml = "";
```

Find (exact):
```php
            "price_per_1000" => $baseRate,
            "price_formatted" => $priceFormatted,
```
Replace with:
```php
            "price_per_1000" => $finalRate,
            "price_per_1000_base" => $baseRate,
            "price_formatted" => $priceFormatted,
```

### 3B. `service_detail`: plain-text description (N-13)

Find (exact):
```php
    $timeStmt = $conn->prepare(
        "SELECT
            order_quantity,
```
Replace with:
```php
    $descriptionText =
        preg_replace("/<br\s*\/?>/i", "\n", $description) ?? $description;
    $descriptionText = trim(
        html_entity_decode(
            strip_tags($descriptionText),
            ENT_QUOTES | ENT_HTML5,
            "UTF-8",
        ),
    );

    $timeStmt = $conn->prepare(
        "SELECT
            order_quantity,
```

Find (exact):
```php
            "description" => $description,
            "average_time" =>
```
Replace with:
```php
            "description" => $descriptionText,
            "average_time" =>
```

### 3C. `service_price`: cap runs and show the REAL combined discount (N-08, N-11)

Find (exact):
```php
    $runs = $dripfeed ? max(1, (int) ($_POST["runs"] ?? 1)) : 1;
```
Replace with:
```php
    $runs = $dripfeed ? min(1000, max(1, (int) ($_POST["runs"] ?? 1))) : 1;
```

Find (exact):
```php
    $totalDiscountPct = $discounts["coustmRatePct"] + $discounts["levelDiscountPct"];
```
Replace with:
```php
    $totalDiscountPct =
        $originalCharge > 0
            ? round((1 - $charge / $originalCharge) * 100, 2)
            : 0.0;
```

### 3D. `toggle_favorite`: visibility check + race-safe insert (N-14)

Find (exact):
```php
        } else {
            $ins = $conn->prepare("INSERT INTO client_favorites (client_id, service_id) VALUES (:cid, :sid)");
```
Replace with:
```php
        } else {
            if (neworderFetchVisibleService($conn, $clientId, $serviceId) === null) {
                neworderJson(["ok" => false, "error" => "service_not_found"], 404);
            }
            $ins = $conn->prepare("INSERT IGNORE INTO client_favorites (client_id, service_id) VALUES (:cid, :sid)");
```

**Verification (Step 3)**
- `php -l core/module/client/ajax_data.php` → no syntax errors.
- `grep -c "price_per_1000_base" core/module/client/ajax_data.php` → `1`.
- `grep -c "INSERT IGNORE INTO client_favorites" core/module/client/ajax_data.php` → `1`.
- `php tests/neworder/neworder_queue_contract_test.php && php tests/neworder/neworder_contract_test.php` → both PASS (apply the same "update only string-matched assertion" rule as Step 2 if one matches replaced text).

---

## 5. STEP 4 — Page script: `assets/js/panel/perfect/neworder-page.js`

**Context injection**
- UMD module exporting `{ firstValidQuantity, calculateCharge, validateFields, commentLines, localIsoDate, init }`; tested by Node via `tests/neworder/neworder_page_js_test.js`.
- Inside `init()`: `categorySelect`, `serviceSelect`, `fields`, `form`, `state` are `const`s already defined. `state.categoryFilter` is a string.
- `validateFields(service, values, options)` pushes `{field, message}` into `errors`.

### 4A. Remove total-max rule, add bounds (N-03, N-11)

Find (exact):
```js
      } else if (quantity * runs > max) {
        add("runs", `Maximum total quantity is ${max}.`);
      }
```
Replace with:
```js
      } else if (runs > 1000) {
        add("runs", "Drip-feed runs cannot exceed 1000.");
      } else if (interval > 44640) {
        add("interval", "Drip-feed interval cannot exceed 44640 minutes.");
      }
```

### 4B. Link length (N-12)

Find (exact):
```js
    if ([1, 2, 3, 4].includes(packageId) && !String(values.link || "").trim()) {
      add("link", "Link is required.");
    }
```
Replace with:
```js
    if ([1, 2, 3, 4].includes(packageId) && !String(values.link || "").trim()) {
      add("link", "Link is required.");
    } else if (
      [1, 2, 3, 4].includes(packageId) &&
      String(values.link || "").trim().length > 700
    ) {
      add("link", "Link must be at most 700 characters.");
    }
```

### 4C. Keep drip-feed checkbox state when form is preserved (N-09a)

Find (exact):
```js
        if (saved.dripfeed) checkbox.checked = true;
```
Replace with:
```js
        if (saved.dripfeed || saved["drip-feed"] === "on") checkbox.checked = true;
```

### 4D. Working nav arrows + hide unusable platform buttons (N-05, N-06)

Find (exact):
```js
    function resetSubmitState() {
      state.submitted = false;
```
Replace with:
```js
    const navContainer = document.getElementById("categories-container");
    document.querySelector(".nav-prev")?.addEventListener("click", function () {
      navContainer?.scrollBy({ left: -200, behavior: "smooth" });
    });
    document.querySelector(".nav-next")?.addEventListener("click", function () {
      navContainer?.scrollBy({ left: 200, behavior: "smooth" });
    });

    document
      .querySelectorAll(".category-btn.services-list-filter")
      .forEach(function (btn) {
        const platform = (btn.dataset.category || "").trim().toLowerCase();
        if (!platform) return;
        let hasMatch = false;
        for (let i = 0; i < categorySelect.options.length; i++) {
          const opt = categorySelect.options[i];
          if (
            opt.value &&
            opt.value !== "__favorites__" &&
            opt.textContent.trim().toLowerCase().indexOf(platform) !== -1
          ) {
            hasMatch = true;
            break;
          }
        }
        btn.hidden = !hasMatch;
      });

    function resetSubmitState() {
      state.submitted = false;
```

### 4E. Mirror to public copy and bump cache version

Run:
```bash
cp assets/js/panel/perfect/neworder-page.js public/assets/js/panel/perfect/neworder-page.js
grep -rn "neworder-page.js" core/temp/client/Perfect/*.twig
```
In the file printed by grep (expected `footer.twig`), if the script tag contains `?v=...`, replace the value with `20261111-1`. If it has no `?v=`, append `?v=20261111-1`.

**Verification (Step 4)**
- `node --check assets/js/panel/perfect/neworder-page.js` → no output.
- `node tests/neworder/neworder_page_js_test.js` → `PASS`.
- `diff -q assets/js/panel/perfect/neworder-page.js public/assets/js/panel/perfect/neworder-page.js` → no output.

---

## 6. STEP 5 — Template and CSS

**Context injection**
- Template: `core/temp/client/Perfect/neworder.twig` (Twig 3). Only ONE line is changed.
- CSS files (identical copies): `core/temp/client/Perfect/css/neworder.css` and `public/assets/Perfect/css/neworder.css`.

### 5A. Fix mojibake option text (N-07)

The corrupted bytes make a plain Find unreliable, so use a regex replace. Run:
```bash
python - <<'EOF'
import re, io
p = "core/temp/client/Perfect/neworder.twig"
s = io.open(p, encoding="utf-8").read()
new, n = re.subn(r'(<option value="__favorites__" data-icon="fa fa-star text-warning">)[^\n<]*?(</option>)', r'\1Favourite Services\2', s)
assert n == 1, n
io.open(p, "w", encoding="utf-8", newline="").write(new)
print("replaced", n)
EOF
```

### 5B. Make `[hidden]` platform buttons actually hidden (needed by 4D)

Append to the END of BOTH CSS files (use `cat >>`; add one leading newline):
```css

.category-btn[hidden] {
  display: none !important;
}
```
Then run `diff -q core/temp/client/Perfect/css/neworder.css public/assets/Perfect/css/neworder.css` → no output. Bump `?v=20260610-4` to `?v=20261111-1` on the `neworder.css` `<link>` in `neworder.twig` (Find exact: `neworder.css?v=20260610-4`).

**Verification (Step 5)**
- `grep -n "__favorites__" core/temp/client/Perfect/neworder.twig` → shows `>Favourite Services</option>` with no `â` characters.
- `grep -c "â" core/temp/client/Perfect/neworder.twig` → `0`.
- `php tests/frontend/frontend_contract_test.php` → ends with `frontend_contract_test: PASS`.

---

## 7. STEP 6 — Tests

**Context injection**
- `tests/neworder/neworder_page_test.php` uses helper `assertSameValue($expected, $actual, string $message)` and already defines `$baseService`, `$validKey`, `$shortDripfeed`, `$validDripfeed` (normalized input with `interval` = 30) before the `$resellingService` block.
- `tests/neworder/neworder_page_js_test.js` uses `assert` from `node:assert/strict` and `NewOrderPage`.

### 6A. PHP tests

Find (exact, in `tests/neworder/neworder_page_test.php`):
```php
$resellingService = [
```
Replace with (insert the new block BEFORE that line, keeping the line itself):
```php
$manyRuns = $validDripfeed;
$manyRuns["runs"] = 50;
assertSameValue(
    [],
    neworderValidateInput($manyRuns, $baseService, false, 30),
    "drip-feed total (quantity x runs) may exceed the per-run maximum",
);

$tooManyRuns = $validDripfeed;
$tooManyRuns["runs"] = 1001;
assertSameValue(
    "runs_too_large",
    neworderValidateInput($tooManyRuns, $baseService, false, 30)[0]["code"],
    "runs above 1000 are rejected",
);

$longLink = $validDripfeed;
$longLink["dripfeed"] = false;
$longLink["link"] = "https://example.com/" . str_repeat("a", 800);
assertSameValue(
    "link_too_long",
    neworderValidateInput($longLink, $baseService, false, 30)[0]["code"],
    "links longer than 700 characters are rejected",
);

assertSameValue(
    "https://youtube.com/watch?v=AbC&utm_source=x",
    neworderNormalizeLink(" https://youtube.com/watch?v=AbC&utm_source=x/ "),
    "normalized link keeps the exact link (case, query) and ignores only spaces and trailing slash",
);
assertSameValue(
    true,
    neworderNormalizeLink("https://youtube.com/watch?v=AAA") !==
        neworderNormalizeLink("https://youtube.com/watch?v=BBB"),
    "different videos never normalize to the same link",
);
assertSameValue(
    neworderNormalizeLink("https://instagram.com/user"),
    neworderNormalizeLink("https://instagram.com/user/"),
    "trailing slash is ignored",
);

$resellingService = [
```

### 6B. JS tests

Append to the END of `tests/neworder/neworder_page_js_test.js` (add a blank line first):
```js
const bigDripfeedErrors = NewOrderPage.validateFields(
  { package: 1, min: 10, max: 1000, qty_increment: 0, dripfeed: true },
  {
    link: "https://example.com/p",
    quantity: "500",
    "drip-feed": "on",
    runs: "30",
    interval: "30",
  },
  { minimumInterval: 1 }
);
assert.deepEqual(bigDripfeedErrors, [], "drip-feed total may exceed per-run max");

const tooManyRunsErrors = NewOrderPage.validateFields(
  { package: 1, min: 10, max: 1000, qty_increment: 0, dripfeed: true },
  {
    link: "https://example.com/p",
    quantity: "500",
    "drip-feed": "on",
    runs: "1001",
    interval: "30",
  },
  { minimumInterval: 1 }
);
assert.equal(tooManyRunsErrors[0].field, "runs");
```

**Verification (Step 6)**
- `php tests/neworder/neworder_page_test.php` → `neworder_page_test: PASS`.
- `node tests/neworder/neworder_page_js_test.js` → `neworder_page_js_test: PASS`.
- Temporarily revert Step 1B (`git stash` is NOT allowed; instead just reason): the `$manyRuns` test must fail against the old code. Skip this check if unsure.

---

## 8. STEP 7 — Whole-flow regression run

Run each command; every one must exit 0:
```bash
for f in core/lib/neworder_page.php core/module/client/neworder.php core/module/client/ajax_data.php; do php -l "$f" || exit 1; done
node --check assets/js/panel/perfect/neworder-page.js
php tests/neworder/neworder_page_test.php
php tests/neworder/neworder_contract_test.php
php tests/neworder/neworder_queue_contract_test.php
php tests/neworder/neworder_schema_test.php
node tests/neworder/neworder_page_js_test.js
php tests/frontend/frontend_contract_test.php
git status --short
```
`neworder_schema_test.php` may need a DB; if it errors with a connection failure, record it as "needs DB" and continue.
`git status --short` must show ONLY these changed paths (plus pre-existing admin changes): `core/lib/neworder_page.php`, `core/module/client/neworder.php`, `core/module/client/ajax_data.php`, `assets/js/panel/perfect/neworder-page.js`, `public/assets/js/panel/perfect/neworder-page.js`, `core/temp/client/Perfect/neworder.twig`, `core/temp/client/Perfect/css/neworder.css`, `public/assets/Perfect/css/neworder.css`, the footer twig edited in 4E, `tests/neworder/neworder_page_test.php`, `tests/neworder/neworder_page_js_test.js`, this plan file.

### Manual browser checklist (requires running panel + DB; do after the commands pass)
1. Log in as a client with balance. Open `/`. Pick a normal package-1 service, link + quantity, submit → lands on `/order/{id}`; balance decreased by the displayed charge.
2. Pick a drip-feed service. Tick Drip-feed, quantity 500, runs 30, interval 30 (service max 1000) → order accepted; charge = rate/1000 × 500 × 30.
3. Open `/` in two tabs. Place an order in tab A. In tab B change the link and submit → red error "This order form was already used…" (NOT a redirect to tab A's order).
4. With a service that has `deny_duplicates=1`: order two different YouTube `watch?v=` links → both accepted; same link twice → second rejected.
5. Click `>` / `<` arrows above the form → category buttons scroll. Platform buttons with no matching category are hidden.
6. Open Favourites category (needs a favourited service) → option text reads "Favourite Services" with a star icon, no garbled characters.
7. Validation error (e.g. quantity below min) with drip-feed ticked → after redirect the drip-feed box is still ticked.
8. View any order at `/order/{id}`, then click New Order → no green "Your order received" banner.
9. Set `coustm_rate` 10 and level discount 10 for a user → price box shows "-19%" style total, matching the charge.

---

## 9. STEP 8 (optional improvement) — Show balance under Total Charge

**File:** `core/temp/client/Perfect/neworder.twig`
**Context injection:** `currency['symbol']` and `user['balance_display']` are already used in this template (success banner). `levelDiscountFeedback` div follows the charge input group.

Find (exact):
```twig
                <!-- Dynamic level discount feedback -->
```
Replace with:
```twig
                {% if not builder_preview|default(false) %}
                  <small class="form-help neworder-balance-hint">
                    Your balance: {{ currency['symbol'] }}{{ user['balance_display']|default('0.00') }}
                  </small>
                {% endif %}
                <!-- Dynamic level discount feedback -->
```
**Verification:** reload `/` → "Your balance: …" line appears below the Total Charge box; builder preview unaffected. `php tests/frontend/frontend_contract_test.php` still PASS.

---

## 9b. STEP 9 — Remove dead `instagram_second` (owner approved)

**Context injection:** column `instagram_second` does not exist in `db/schema.sql`; `!empty($row['instagram_second'])` is always false. Removing it changes no behavior.

**File `core/module/client/neworder.php`** — three edits.

Find (exact):
```php
            'deny_duplicates' => !empty($serviceDetail['deny_duplicates']) || !empty($serviceDetail['instagram_second']),
```
Replace with:
```php
            'deny_duplicates' => !empty($serviceDetail['deny_duplicates']),
```

Find (exact):
```php
        if (
            !empty($serviceDetail["deny_duplicates"]) ||
            !empty($serviceDetail["instagram_second"])
        ) {
```
Replace with:
```php
        if (!empty($serviceDetail["deny_duplicates"])) {
```

**File `core/lib/scheduled_orders.php`** — run `grep -n instagram_second core/lib/scheduled_orders.php` (expect 2 lines, ~100 and ~101).
- Line ~100: delete ` || !empty($service['instagram_second'])` from the `if (...)` condition.
- Line ~101 (the `error_log` call): replace the whole statement with `error_log('[SCHEDULED-LIB] Create - duplicate check enabled (deny_duplicates=true)');`

**Verification:** `grep -rn instagram_second core/lib core/module/client` → no output; `php -l` on both files; `php tests/neworder/neworder_contract_test.php` PASS (if it string-matches the old text, update only that expected string).

---

## 9c. STEP 10 — Duplicate rule: same service + same exact link, 90 days (owner approved)

Rule (service setting "Deny link duplicates = Yes"): a client cannot place a new order if, within the last 90 days, that same client already has an order with the same Service ID and the same link whose status is still open.

Status mapping: the `orders.order_status` enum in `db/schema.sql` is `pending, inprogress, completed, partial, processing, canceled`; there is no "awaiting" or "fail" value. Used: Awaiting = `pending`, Pending = `pending`, In progress = `inprogress`, Processing = `processing`. Orders whose provider submission failed keep status `pending` with `order_error` set, so they are covered. `canceled`, `completed`, `partial` do NOT block.

Comparison column: `TRIM(TRAILING '/' FROM order_url) = :link`. This is the original link, so old orders need no migration. The 90-day filter is `order_create >= (NOW() - INTERVAL 90 DAY)`.

### 10A. `core/module/client/neworder.php`
Context: inside the transaction; `$link` (string, trimmed, no trailing slash), `$user`, `$serviceDetail` in scope; `neworderExecute()` requires every named placeholder exactly once and no extras.

Find (exact):
```php
                   AND order_url_norm = :normalized_link
                   AND order_status IN ('pending','processing','inprogress')
                   AND (dripfeed_status IS NULL OR dripfeed_status = 'active')
                 LIMIT 1"
            );
            neworderExecute($duplicate, [
                "client_id" => (int) $user["client_id"],
                "service_id" => (int) $serviceDetail["service_id"],
                "normalized_link" => $normalizedLink,
            ]);
```
Replace with:
```php
                   AND TRIM(TRAILING '/' FROM order_url) = :link
                   AND order_status IN ('pending','processing','inprogress')
                   AND order_create >= (NOW() - INTERVAL 90 DAY)
                 LIMIT 1"
            );
            neworderExecute($duplicate, [
                "client_id" => (int) $user["client_id"],
                "service_id" => (int) $serviceDetail["service_id"],
                "link" => $link,
            ]);
```

### 10B. `core/module/client/api.php`
Find (exact):
```php
                       AND order_url_norm = :url
                       AND order_status IN ('pending','processing','inprogress')
                     LIMIT 1",
```
Replace with:
```php
                       AND TRIM(TRAILING '/' FROM order_url) = :url
                       AND order_status IN ('pending','processing','inprogress')
                       AND order_create >= (NOW() - INTERVAL 90 DAY)
                     LIMIT 1",
```
(`$normalizedLink` bound to `:url` is now the exact link minus trailing slash, so no PHP change is needed.)

### 10C. `core/lib/scheduled_orders.php` and `core/module/client/cron/scheduled_orders.php`
In EACH file the line `AND order_url_norm = :dup_url_a` (exactly one per file, in the `FROM orders` half of the UNION) becomes:
`AND TRIM(TRAILING '/' FROM order_url) = :dup_url_a AND order_create >= (NOW() - INTERVAL 90 DAY)`
Leave the `scheduled_orders` half (`:dup_url_b`) unchanged. Locate with `grep -n "dup_url_a" <file>`.

### 10D. Mass order
Run `grep -n "deny_duplicates" core/module/client/massorder.php`. If a duplicate query exists, apply the 10A pattern; if no match, do nothing.

**Verification (Step 10)**
- `php -l` on all edited files.
- `grep -n "order_url_norm = :normalized_link\|order_url_norm = :url" core/module/client/neworder.php core/module/client/api.php` -> no output.
- Manual: service with deny_duplicates=1. Order link X; order link X again -> blocked. Order link X?v=2 -> allowed. Set the first order to `completed` -> link X allowed again. Set an open order's `order_create` to 91 days ago -> allowed.

---

## 10. OWNER DECISIONS (resolved) / NOTES

1. N-18 — DECIDED: drip-feed stays allowed for BOTH manual and API services. No code change. (Still worth one manual test: place a manual drip-feed order and confirm the cron creates its runs.)
2. N-16 — DECIDED: remove `instagram_second`. See Step 9 below.
3. N-02 - DECIDED: exact link, 90-day duplicate window (Step 10). No migration needed because the duplicate check now reads the original `orders.order_url` column.
