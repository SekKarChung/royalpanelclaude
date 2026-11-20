# /admin/services — Audit Report and Implementation Plan (for "Mini" executor)

Baseline commit audited: `9ecf4170` (branch `backend-round3`). PHP 8.3, MySQL/MariaDB, jQuery + Bootstrap 3 admin theme.
Do NOT touch the three files that already have uncommitted changes (`core/module/admin/orders.php`, `core/temp/admin/orders.php`, `tests/admin/orders_bulk_actions_test.php`).

---

## 0. RULES FOR THE EXECUTOR (read first)

1. Line numbers below refer to the ORIGINAL files at `9ecf4170`. After you edit a file, numbers shift. **Locate code by the quoted anchor text, never by number.**
2. Every "Find" block must match exactly once. If it matches 0 or 2+ times, STOP and re-read the surrounding lines; do not guess.
3. Edit with search-and-replace only. Never rewrite a whole file. Never reformat untouched code.
4. After every step run the step's **Verification**. If it fails, fix before moving on.
5. All new PHP must pass `php -l <file>`. Use PHP 8.3 syntax, `declare(strict_types)` is NOT used in these files — do not add it.
6. Do not add Composer or npm packages. Use only functions already in the repo (named in each "Context Injection").
7. Output format of existing AJAX endpoints must not change except where a step says so. Two shapes exist and both must be preserved:
   - Modal-form shape: `{"t":"success|error","m":"text","s":"success|error","r":"redirect-url|null"}`
   - Action shape: `{"success":true|false,"message":"text", ...extras}`

---

## 1. AUDIT FINDINGS

Severity: **C** critical (security / data loss / feature fully broken), **H** high (wrong results), **M** medium, **L** low.

### 1.1 Bugs and errors

| ID | Sev | File : location (anchor) | Problem |
|----|-----|--------------------------|---------|
| B1 | C | `core/module/admin/services.php` — `foreach ($_POST as $key => $value) { $$key = $value; }` appears 4× (new-service, edit-description, new-subscription, edit-subscription) | **Variable injection.** Any POST field name becomes a PHP variable. An admin-session POST containing `conn`, `settings`, `user`, `action`, `api_servicetype`, `detail` overwrites the DB handle / permissions / routing. Also lets a request set `$detail`, `$api_servicetype` that are later written to DB. |
| B2 | C | `services.php` — `settingPrecision('rate', 4)` (2 places: `$pricePrecision`, `$pricePrecision2`) | `settingPrecision()` needs **3 args** (`string $key, int $default, int $maximum`) and the real key is `rate_rounding_precision`. PHP 8 throws `ArgumentCountError` → **service import (`get-service-add`, `get-services-add`) always fails** with "Server error: Too few arguments". Same bug at `core/module/admin/smmpanel_code.php:507`. |
| B3 | C | `services.php` — `elseif ($action == "del_price"):` | `$action` is normalised with `str_replace('_','-',route(2))` so it is `del-price`; the `del_price` branch is **dead code**. Row menu "Reset Discounts" (`admin/services/del_price/ID`) passes the CSRF gate then matches no branch → empty response → JS "An error occurred". |
| B4 | H | `services.php` — `edit-service` auto price block (`if ($auto_price):`) | Uses provider rate **without currency conversion** (browser JS multiplies by currency `inverse_value`; `service_row.php` also does). Also adds `$sync_rate` (not in browser formula; field is not in the modal), rounds to 2 decimals (store precision is 4), floors at 0.01. Saved price ≠ price shown in modal. Provider fetched **twice, uncached**, `foreach` over `false` when provider is down, `$api["api_type"]` on `false` when provider id invalid. |
| B5 | H | `services.php` — `new-service` INSERT | Computes `fix_amount_increment`, `percentage_increment`, `deny_duplicates`, `qty_increment`, `overflow_pct` and then **never saves them** (comment says "parity with edit-service"). `auto_price` checkbox is saved but price is not recalculated server-side. Validation uses `$mode != 1` but fetch uses `$mode == 2`. `$detail` undefined if service not found on provider. `$services`/`$balance` unguarded. Provider/category existence never checked. |
| B6 | H | `services.php` list query: `array_group_by($services, 'category_name')` | Grouped by category **name**: two categories with the same name merge into one block; the second category's id is lost (menu actions apply to first id only). |
| B7 | H | `services.php` — `$otherCount` loop (16 `LIKE` count queries) | A service whose name matches two platforms is subtracted twice → "Other" count wrong (clamped with `max(0,…)`). 16 queries per page load. |
| B8 | H | `core/temp/admin/services.php` Service-Type filter menu vs `servicePackageType()` in `int/scriptFunc/fileroute.php` | Labels disagree with import mapping (8=User Likers, 9=User Followers, 10=Media Likers, 11=Subscriptions). Menu says 8="Mentions User Followers", 9="Media Likers", 10="Subscriptions", 11="Comment Likes". Filtering "Subscriptions" returns type 10 (media likers). `servicePackageType()` renders types 5-10 as "Subscriptions" in every row. Real subscriptions are packages 11-19, filter whitelist stops at 17. |
| B9 | H | `services.php` — `multi-action` `del_service` guard branch | When Guard is enabled the branch only punishes the admin (logout / role strip) and deletes nothing, then falls to `$_SESSION[...]["success"]=1` → UI reports "Services processed" and JS **removes the rows from the DOM** although nothing was deleted. |
| B10 | H | `services.php` `delete` + bulk `del_service`; JS in `core/temp/admin/services.php` | Services referenced by orders are soft-disabled (server) but JS always **removes the row** and shows "deleted". After refresh the row reappears (disabled). |
| B11 | H | `services.php` — `edit-description`, `edit-subscription` | **No CSRF check** (`$require_csrf()` missing, route not in `$mutationRoutes`). `edit-description` also: no `Content-Type` header, undefined index on `$_POST["description"]`, `foreach` injection (B1). |
| B12 | M | `services.php` — `bulk-edit-rates-data`, `provider-capabilities` | Not in `$mutationRoutes`: no POST-only / CSRF. `provider-capabilities` triggers an outbound provider API call (unthrottled, uncached) and `foreach`es an unchecked value. |
| B13 | M | `services.php` — `category-deactive` | No `exit` after `header("Location…")`; script falls through the remaining `if` blocks. |
| B14 | M | `services.php` — bulk `active` / `service-active` | Single activate checks the provider still has the service; bulk activate does not (can enable services flagged `api_servicetype = 1` "removed by provider"). |
| B15 | M | `services.php` — `multi-action` | Bulk loops run one statement per id with **no transaction**; `bulk_edit_rates_commit` uses `$count` that is undefined when `$sids` is empty; `bulk_edit_rates` (non-commit) writes no `logServiceUpdate`; no cap on number of ids. |
| B16 | M | `services.php` — `sort-services`, `bulk_sort` | Sorts by `service_price` only (unstable ties), prepares a new UPDATE per row inside the loop, `sort-services` does not validate the `sort` value (anything but `rate-asc` = DESC). |
| B17 | M | `services.php` — category move in `edit-service`/`edit-subscription` (`service_line - 1` loop) and `assign_category` | Row-by-row renumber after commit (not atomic). Import inserts lines `MIN-1` (negative/fractional); gaps never repaired. |
| B18 | M | `services.php` — `upload-category-icon` | If `finfo` returns a non-image MIME the code **falls back to the client file extension**, so a non-image named `x.png` is accepted. Public URL built from `$_SERVER['HTTP_HOST']` (Host-header injection stored in DB). |
| B19 | M | `core/temp/admin/service_row.php` | `$api_detail["min"]`, `["max"]` (provider-supplied JSON) and `service_min`/`service_max` echoed **unescaped** → stored XSS from a hostile provider. `json_decode(null)` deprecation when `api_detail` empty. |
| B20 | M | `services.php` `new-subscription` | `error_log` of the full POST body (privacy); `$services` loop unguarded; `$detail` not reset; `empty($provider)` required even in manual mode (`edit-subscription` same). |
| B21 | M | `core/module/admin/ajax_handlers/service-sortable.php` | Never writes a response (client gets empty body); CSRF compared with `!==` (not constant time); lines stored with `(int)` cast although `service_line` is `double`; no admin-permission check beyond global gate; failed transaction silently ignored. |
| B22 | M | `core/module/admin/ajax_handlers/import_services.php` (legacy import) | Posts to `get_services_add` (legacy handler `get-services-add`, **no CSRF**, no `$mutationRoutes` entry); provider / category names echoed unescaped into `<option>`. |
| B23 | L | `services.php` — second `if ($action == "new-category")` at end of file | Unreachable duplicate (first handler always `exit`s). Dead code, stores `name_lang` as plain text (not JSON) — would corrupt data if ever reached. |
| B24 | L | `services.php` — `siraal` settings loop, duplicate `$platforms` definition, `ini_set('display_errors', 1)` inside `get-service-add`, `$titleAdmin = "Servisler"` (Turkish) | Dead / noisy code, mixed Turkish/English UI messages (`İşlem başarılı`, `Ürün adı boş olamaz`). |
| B25 | L | `service_row.php` / JS | After sort/duplicate the `{C}` placeholder is replaced in JS — if a response lacks the table class `Servicecategory-N` the fallback uses category id (works but ids differ from page-load ids). Cosmetic only. |

### 1.2 Improvement suggestions (not all are implemented below; marked ✔ if they are)

1. ✔ Single cached provider lookup helper (`svcFetchProviderServiceInfo`) instead of 2–3 uncached provider calls per save.
2. ✔ Replace 16 platform `COUNT` queries with 1 aggregate query.
3. ✔ Central CSRF + POST-only gate for all mutation routes.
4. ✔ One shared helper for auto-price so modal preview, new-service and edit-service agree.
5. Server-side pagination or lazy loading of categories (current page loads **every** service + provider JSON for the whole catalogue; slow above ~3 000 services). Suggested next round: paginate by category (`LIMIT`/`OFFSET` on categories) and render rows on expand.
6. Add a search box (name / id / provider-service-id) to the admin table; filters are currently dropdown-only.
7. Show provider-removed services (`api_servicetype = 1`) via a filter chip and a "disable all removed" bulk action.
8. Add audit log (`logServiceUpdate`) for create / edit / enable / disable / move / delete — only price changes and deletes are logged now.
9. Move Turkish strings to the language files; unify all messages to English.
10. Merge the two parallel implementations (modal HTML in `ajax_handlers/*.php` + controller in `services.php`) behind one validation function per entity.
11. Remove legacy import (`import_services*.php`, `get-services-add`) once confirmed unused (Step 14).
12. Add DB unique key `(service_api, api_service)` for API services to make duplicate-import race-proof (needs data clean-up first; propose only).

---

## 2. IMPLEMENTATION STEPS

### STEP 1 — Baseline

**Action:** run the existing service tests and record results.
```
php tests/services/services_contract_test.php
php tests/services/services_page_test.php
php tests/services/admin_currency_conversion_test.php
php tests/services/import_performance_test.php
php -l core/module/admin/services.php
php -l core/temp/admin/services.php
php -l core/temp/admin/service_row.php
```
**Verification:** write the PASS/FAIL list into a scratch note. Any test that fails here is *pre-existing*; do not "fix" it unless a later step says so.

---

### STEP 2 — Remove variable injection and add shared helpers

#### File: `core/module/admin/services.php` (part A: whitelist)

**Context Injection**
- Globals available: `$conn` (PDO), `$settings` (array), `$user` (array), `$_POST`, `$_SESSION`.
- Functions available: `route()`, `site_url()`, `countRow()`, `getRow()`, `settingPrecision(string,int,int)`, `logServiceUpdate()`, class `SMMApi`, `providerApiCachedAction($apiClient, array $provider, string $action, int $ttl)` and `providerServicesIndex($services)` from `core/lib/provider_api_cache.php`.
- Existing local function: `adminServiceCurrencyContext($conn, array $settings): array` (returns keys `currencies`, `currencyMap`, `defaultCurrency`, `serviceDisplayCurrency`; `currencyMap[CODE]['inverse']` is float).

**Action A1 — define the whitelist constant.**
Find (unique):
```php
$titleAdmin = "Servisler";
```
Replace with:
```php
$titleAdmin = "Services";

// Only these POST keys may become local variables in the legacy form handlers.
if (!defined('SERVICES_FORM_FIELDS')) {
    define('SERVICES_FORM_FIELDS', [
        'category', 'package', 'min', 'max', 'mode', 'provider', 'service',
        'secret', 'want_username', 'price', 'dripfeed', 'speed',
        'cancel_type', 'refill_type', 'refill_time',
        'autopost', 'autotime', 'limited_min', 'limited_price',
    ]);
}
```
(`api_servicetype` is intentionally NOT whitelisted — it must never come from the browser.)

**Action A2 — replace the 4 injection loops.** Each is the 3-line block
```php
        foreach ($_POST as $key => $value) {
            $$key = $value;
        }
```
Replace each with this single statement (same indentation):
```php
        extract(array_merge(array_fill_keys(SERVICES_FORM_FIELDS, null), array_intersect_key($_POST, array_flip(SERVICES_FORM_FIELDS))), EXTR_OVERWRITE);
```
Use these unique anchors (the line AFTER the loop) to find the right one of the four:

| # | Handler | Anchor (text that follows the loop) |
|---|---------|--------------------------------------|
| 1 | new-service | blank line, then `$cat = intval(isset($_POST["category"]) ? $_POST["category"] : 0);` then `if (!$cat) $cat = $category;` then `$name = mb_convert_encoding($_POST["name"][$language["language_code"]], "UTF-8", "UTF-8");` then `$multiName = json_encode($_POST["name"]);` then `// Pricing/auto fields` (the blank line before `$cat` distinguishes it) |
| 2 | edit-description | `$description = $_POST["description"][$language["language_code"]];` |
| 3 | new-subscription | NO blank line; next line is `$cat = intval(isset($_POST["category"]) ? $_POST["category"] : 0);` followed by `if (!$cat) $cat = $category;` and `$multiName = json_encode($_POST["name"]);` followed by `if (empty($name)):` |
| 4 | edit-subscription | `$cat = intval(@$_POST["category"]);` |

Also replace every remaining use of `$api_servicetype ?? 2` (2 places, both in subscription handlers: `"api_servicetype" => $api_servicetype ?? 2,` and `"type" => $api_servicetype ?? 2,`) with the literal `2`.

**Action A3 — normalise `$detail` for subscription handlers.** In `new-subscription` and `edit-subscription`, immediately after the `extract(...)` line add:
```php
        $detail = "";
```
(In `new-service` the `$detail` initialisation is done in Step 6.)

**Verification**
- `php -l core/module/admin/services.php` → "No syntax errors".
- `grep -n '\$\$key' core/module/admin/services.php` → **no matches**.
- `grep -n 'api_servicetype ??' core/module/admin/services.php` → no matches.

---

#### File: `core/module/admin/services.php` (part B: shared helper functions)

**Action B1 — insert helpers.** Find the end of `adminServiceCurrencyContext` (unique anchor — the comment that follows it):
```php
// =====================================================
// SORT SERVICES ACTION BLOCK (Handled immediately)
// =====================================================
```
Insert the following block **immediately above** that comment:
```php
/**
 * Look up one service on a provider using the 180 s catalogue cache.
 * Never throws. 'found' is false when the provider is unreachable or the service is absent.
 * 'rate' is in the PROVIDER's currency; 'currency' is the provider's currency code ('' if unknown).
 */
if (!function_exists('svcFetchProviderServiceInfo')) {
    function svcFetchProviderServiceInfo(array $api, string $serviceId): array
    {
        $out = ['found' => false, 'detail' => '', 'rate' => null, 'currency' => '',
                'min' => 0.0, 'max' => 0.0, 'refill' => false, 'cancel' => false];
        try {
            require_once __DIR__ . '/../../lib/provider_api_cache.php';
            $smmapi = new SMMApi();
            $index = providerServicesIndex(providerApiCachedAction($smmapi, $api, 'services', 180));
            $svc = $index[trim($serviceId)] ?? null;
            if (!$svc) {
                return $out;
            }
            $currency = '';
            try {
                $balance = providerApiCachedAction($smmapi, $api, 'balance', 180);
                if (is_object($balance) && isset($balance->currency)) {
                    $currency = strtoupper(trim((string) $balance->currency));
                }
            } catch (Throwable $e) {
                // balance is optional
            }
            $falsy = static function ($v): bool {
                return $v === false || $v === 0 || $v === '0' || $v === 'false' || $v === null;
            };
            $out['found']    = true;
            $out['rate']     = is_numeric($svc->rate ?? null) ? (float) $svc->rate : null;
            $out['currency'] = $currency;
            $out['min']      = (float) ($svc->min ?? 0);
            $out['max']      = (float) ($svc->max ?? 0);
            $out['refill']   = !$falsy($svc->refill ?? false);
            $out['cancel']   = !$falsy($svc->cancel ?? false);
            $out['detail']   = json_encode([
                'min' => $svc->min ?? 0, 'max' => $svc->max ?? 0,
                'rate' => $svc->rate ?? 0, 'currency' => $currency,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            error_log('[services] provider lookup failed: ' . $e->getMessage());
        }
        return $out;
    }
}

/** Convert a provider-currency amount into the site base currency (same maths as service_row.php and the modal JS). */
if (!function_exists('svcConvertProviderRate')) {
    function svcConvertProviderRate(float $rate, string $providerCurrency, array $currencyMap, array $defaultCurrency): float
    {
        $code = strtoupper(trim($providerCurrency));
        if ($code === '' || $code === strtoupper((string) ($defaultCurrency['name'] ?? '')) || !isset($currencyMap[$code])) {
            return $rate;
        }
        $inverse = (float) $currencyMap[$code]['inverse'];
        return $inverse > 0 ? $rate * $inverse : $rate;
    }
}

/** price = base + fixed + base * percent / 100, rounded to the store precision, never below one unit of that precision. */
if (!function_exists('svcComputeAutoPrice')) {
    function svcComputeAutoPrice(float $baseSitePrice, float $fixed, float $percent): float
    {
        $precision = settingPrecision('rate_rounding_precision', 4, 4);
        $price = $baseSitePrice + $fixed + ($baseSitePrice * $percent / 100.0);
        $floor = $precision > 0 ? 1 / (10 ** $precision) : 1.0;
        return max($floor, round($price, $precision));
    }
}

/** Existence checks used by the form handlers. */
if (!function_exists('svcCategoryExists')) {
    function svcCategoryExists($conn, $id): bool
    {
        $s = $conn->prepare("SELECT 1 FROM categories WHERE category_id = :id LIMIT 1");
        $s->execute(['id' => (int) $id]);
        return (bool) $s->fetchColumn();
    }
}
if (!function_exists('svcProviderExists')) {
    function svcProviderExists($conn, $id): bool
    {
        $s = $conn->prepare("SELECT 1 FROM service_api WHERE id = :id LIMIT 1");
        $s->execute(['id' => (int) $id]);
        return (bool) $s->fetchColumn();
    }
}

/** Write service_line = 1..n for the given ids, in the given order. Caller owns the transaction. */
if (!function_exists('svcRenumber')) {
    function svcRenumber($conn, array $orderedServiceIds): void
    {
        $upd = $conn->prepare("UPDATE services SET service_line = :l WHERE service_id = :id");
        $n = 1;
        foreach ($orderedServiceIds as $sid) {
            $upd->execute(['l' => $n, 'id' => (int) $sid]);
            $n++;
        }
    }
}

/** Close gaps / repair negative lines of one category. Caller owns the transaction. */
if (!function_exists('svcReindexCategory')) {
    function svcReindexCategory($conn, int $categoryId): void
    {
        $s = $conn->prepare("SELECT service_id FROM services WHERE category_id = :c ORDER BY service_line ASC, service_id ASC");
        $s->execute(['c' => $categoryId]);
        svcRenumber($conn, $s->fetchAll(PDO::FETCH_COLUMN));
    }
}
```
**Verification**
- `php -l core/module/admin/services.php` OK.
- `grep -c "function svc" core/module/admin/services.php` → `7`.

---

### STEP 3 — Routing / CSRF fixes in the controller

#### File: `core/module/admin/services.php`

**Context Injection:** `$mutationRoutes` array near top; `$require_csrf` closure; `$action` already normalised (underscores→hyphens).

**Action 3.1 (B3 — dead `del_price`).** Find (unique):
```php
elseif ($action == "del_price"):
```
Replace with:
```php
elseif ($action == "del-price"):
```
(Do NOT change `case 'del_price':` inside `multi-action`; that is a `bulkStatus` value, not a route.)

**Action 3.2 (B11/B12 — extend CSRF gate).** Find:
```php
    "delete", "del-cate", "upload-category-icon", "get-service-add"
];
```
Replace with:
```php
    "delete", "del-cate", "upload-category-icon", "get-service-add", "get-services-add",
    "edit-description", "edit-subscription", "bulk-edit-rates-data", "provider-capabilities"
];
```
**Action 3.3 (B13).** Find (the end of the `category-deactive` branch, directly followed by the `multi-action` branch):
```php
    header("Location:" . site_url("admin/services"));

elseif ($action == "multi-action"):
```
Replace with:
```php
    header("Location:" . site_url("admin/services"));
    exit();

elseif ($action == "multi-action"):
```
**Action 3.4 (B11 — `edit-description` rewrite).** Find the whole branch, from
```php
elseif ($action == "edit-description"):
```
down to and including its `exit;` and `endif;` just before `elseif ($action == "new-category"):`. Replace with:
```php
elseif ($action == "edit-description"):
    $service_id = (int) route(3);
    if (!countRow(["table" => "services", "where" => ["service_id" => $service_id]])): header("Location:" . site_url("admin/services")); exit(); endif;
    if ($_POST):
        $require_csrf();
        header('Content-Type: application/json; charset=utf-8');
        $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
        $language->execute(array("default" => 1));
        $language = $language->fetch(PDO::FETCH_ASSOC);
        $descInput = $_POST["description"] ?? [];
        if (!is_array($descInput)) {
            $descInput = [$language["language_code"] => (string) $descInput];
        }
        $descInput = array_map('strval', $descInput);
        $description = $descInput[$language["language_code"]] ?? '';
        $multiDesc = json_encode($descInput, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $update = $conn->prepare("UPDATE services SET service_description=:description, description_lang=:multi WHERE service_id=:id ");
            $ok = $update->execute(array("id" => $service_id, "multi" => $multiDesc, "description" => $description));
            $errorText = $ok ? "Description saved" : "Save failed";
            $icon = $ok ? "success" : "error";
        } catch (Throwable $e) {
            error_log("[services] edit-description failed: " . $e->getMessage());
            $errorText = "A database error occurred."; $icon = "error";
        }
        echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon]);
        exit;
    endif;
```
**Action 3.5 (B11 — `edit-subscription` CSRF).** Find:
```php
elseif ($action == "edit-subscription"):
    if ($_POST):
        debug_subscription_log("[EDIT-SUBSCRIPTION] Request received", $_POST);
```
Replace with:
```php
elseif ($action == "edit-subscription"):
    if ($_POST):
        $require_csrf();
        header('Content-Type: application/json; charset=utf-8');
        debug_subscription_log("[EDIT-SUBSCRIPTION] Request received", $_POST);
```
**Action 3.6 (B20 — privacy log).** In `new-subscription`, delete the single line
```php
        error_log("[NEW-SUBSCRIPTION] Request received. POST data: " . json_encode($_POST, JSON_UNESCAPED_UNICODE));
```
**Action 3.7 (B23 — dead code).** Delete the whole second `if ($action == "new-category"): … endif;` block at the very end of the file (it starts with `if ($action == "new-category"):\n    if ($_POST):\n        $name = $_POST["name"];` and has `"name_lang" => $name,`). Keep everything above it.

**Verification**
- `php -l core/module/admin/services.php` OK.
- `grep -n 'action == "del_price"' core/module/admin/services.php` → none; `grep -n 'action == "del-price"'` → 1 match.
- `grep -c 'if (\$action == "new-category")' core/module/admin/services.php` → `0` (the surviving one is `elseif ($action == "new-category")`).
- Manual: POST to `/admin/services/del_price/<id>` with valid CSRF + `ajax=1` returns JSON `{"success":true,...}` or "Servise ait fiyatlandırma bulunamadı." JSON (never empty).

---

### STEP 4 — Fix the import fatal error (`settingPrecision`)

#### Files: `core/module/admin/services.php`, `core/module/admin/smmpanel_code.php`

**Context Injection:** signature `settingPrecision(string $key, int $default, int $maximum): int` in `int/scriptFunc/controller.php`; the settings key for rate rounding is `rate_rounding_precision` (same call used by `rateFormat()`).

**Action 4.1** In `services.php` Find (unique):
```php
            $pricePrecision = settingPrecision('rate', 4);
```
Replace:
```php
            $pricePrecision = settingPrecision('rate_rounding_precision', 4, 4);
```
**Action 4.2** In `services.php` Find (unique):
```php
$pricePrecision2 = settingPrecision('rate', 4);
```
Replace:
```php
$pricePrecision2 = settingPrecision('rate_rounding_precision', 4, 4);
```
**Action 4.3** In `smmpanel_code.php` Find:
```php
settingPrecision('rate', 4)
```
Replace:
```php
settingPrecision('rate_rounding_precision', 4, 4)
```
**Verification**
- `grep -rn "settingPrecision('rate'" core int` → no matches.
- `php -l` on both files OK.
- Manual: Import 1 service from a provider in the UI (`Import services` → select → submit); response JSON `t":"success"`; new row appears in the chosen category.

---

### STEP 5 — `edit-service`: server-side price/currency, provider validation (B4)

#### File: `core/module/admin/services.php` (branch `elseif ($action == "edit-service"):`)

**Context Injection:** helpers from Step 2B; local variables in this branch: `$mode, $provider, $service, $price, $min, $max, $auto_min, $auto_max, $auto_price, $refill_type, $cancel_type, $fix_amount_increment (string), $percentage_increment (int), $price_api, $sync_rate, $serviceInfo, $category`.

**Action 5.1 — replace provider checks (lines ≈ 697–775).** Find the start anchor:
```php
        else:
            // Check provider capabilities for refill and cancel and enforce lockout
            $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
```
and the end anchor (the last lines of the second provider block, followed by the category-line code):
```php
                else:
                    $detail = "";
                    $providerRate = null;
                endif;

                if ($serviceInfo["category_id"] != $category):
```
Replace **everything from the start anchor through (and including) the line `endif;` that follows `$providerRate = null;`** with the block below. Keep the `if ($serviceInfo["category_id"] != $category):` line that follows (it is NOT replaced).
```php
        else:
            $detail = "";
            $providerRate = null;
            $providerCurrencyCode = '';
            $api = false;

            if ($mode == 2) {
                $stmtApi = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
                $stmtApi->execute(["id" => $provider]);
                $api = $stmtApi->fetch(PDO::FETCH_ASSOC);
                if (!$api) {
                    $error = 1; $errorText = "Selected provider does not exist."; $icon = "error";
                } elseif ((int) $api["api_type"] === 1) {
                    $info = svcFetchProviderServiceInfo($api, (string) $service);
                    if ($info['found']) {
                        $detail = $info['detail'];
                        $providerRate = $info['rate'];
                        $providerCurrencyCode = $info['currency'];
                        if ($auto_min == 0 && (float) $min < $info['min']) {
                            $error = 1; $errorText = "Minimum value cannot be less than provider's minimum ({$info['min']})."; $icon = "error";
                        } elseif ($auto_max == 0 && (float) $max > $info['max']) {
                            $error = 1; $errorText = "Maximum value cannot exceed provider's maximum ({$info['max']})."; $icon = "error";
                        }
                        if (!$info['refill'] && $refill_type == 2) { $refill_type = 1; }
                        if (!$info['cancel'] && $cancel_type == 2) { $cancel_type = 1; }
                    }
                }
            }
            if (!svcCategoryExists($conn, $category)) {
                $error = 1; $errorText = "Selected category does not exist."; $icon = "error";
            }

            if (!$error):
                if ($mode == 1): $provider = 0; $service = 0; endif;

```
The replacement deliberately ends after the `if ($mode == 1) …` line. The original `if ($serviceInfo["category_id"] != $category):` line that follows the replaced region stays in place, and the original closing `endif;` for `if (!$error):` further down is reused as-is.

**Action 5.2 — replace auto-price block.** Find:
```php
                if ($auto_price):
                    // Recalculate server-side: use provider rate if available, never trust browser-submitted values
```
through the closing `endif;` of that `if` (the line `$price = max(0.01, round($price, 2));` then `endif;`). Replace the whole block with:
```php
                if ($auto_price):
                    // Recalculate server-side, in site currency, with the same formula as the modal JS:
                    // price = base + fixed + base * percent / 100   (no sync_rate term)
                    $ctx = adminServiceCurrencyContext($conn, $settings);
                    if ($providerRate !== null) {
                        $basePrice = svcConvertProviderRate((float) $providerRate, $providerCurrencyCode, $ctx['currencyMap'], $ctx['defaultCurrency']);
                    } elseif (is_numeric($price_api) && (float) $price_api > 0) {
                        $basePrice = (float) $price_api; // modal already converts to site currency
                    } else {
                        $basePrice = 0.0;
                    }
                    if ($basePrice > 0) {
                        $price = svcComputeAutoPrice($basePrice, (float) $fix_amount_increment, (float) $percentage_increment);
                    }
                    // else: provider unreachable → keep the price submitted by the form
                endif;
```
**Action 5.3 — validate `secret`.** Find:
```php
                $secret = $_POST["secret"] ?? 2;
```
Replace:
```php
                $secret = in_array((string) ($_POST["secret"] ?? '2'), ['1', '2'], true) ? (string) $_POST["secret"] : '2';
```
**Action 5.4 — atomic old-category re-index.** Find the block after `if ($updateResult):\n                    $conn->commit();` that starts with
```php
                    // Update service line ordering if category changed
                    if ($serviceInfo["category_id"] != $category):
                        $rowsStmt = $conn->prepare("SELECT * FROM services WHERE category_id = :c_id AND service_line >= :line");
```
and ends with the matching `endif;` (after the `foreach … endforeach;`). Replace the whole block with:
```php
                    // Close the gap left in the previous category
                    if ($serviceInfo["category_id"] != $category):
                        try {
                            $conn->beginTransaction();
                            svcReindexCategory($conn, (int) $last_category);
                            $conn->commit();
                        } catch (Throwable $e) {
                            if ($conn->inTransaction()) { $conn->rollBack(); }
                            error_log("[services] reindex failed: " . $e->getMessage());
                        }
                    endif;
```
**Action 5.5 — wrap the UPDATE for exceptions.** Find `$updateResult = $update->execute([` (unique) and change it so a PDO exception is caught: replace the line with
```php
                try {
                $updateResult = $update->execute([
```
and after the closing `]);` of that array add
```php
                } catch (Throwable $e) {
                    if ($conn->inTransaction()) { $conn->rollBack(); }
                    error_log("[services] edit-service update failed: " . $e->getMessage());
                    $updateResult = false;
                    $error = 1; $errorText = "A database error occurred."; $icon = "error";
                }
```
Then change the `else:` branch below (`$conn->rollBack(); $error = 1; $errorText = "Update failed"; …`) to guard the rollback: replace `$conn->rollBack();` there with `if ($conn->inTransaction()) { $conn->rollBack(); }`.

**Verification**
- `php -l core/module/admin/services.php` OK.
- Manual (needs a provider whose currency ≠ site currency, or a unit test in Step 15): edit an API service, tick Auto price, fixed 0, percent 10, provider rate 1.0 EUR with `inverse_value` 1.1 → saved `service_price` = `1.2100`.
- Manual: POST edit-service with `provider=99999&mode=2` → JSON `"m":"Selected provider does not exist."`.
- Manual: unplug network / bad provider URL → edit still saves, keeps submitted price, no PHP warning in `logs/`.

---

### STEP 6 — `new-service`: persist all fields, validate provider/category (B5)

#### File: `core/module/admin/services.php` (branch `elseif ($action == "new-service"):`)

**Context Injection:** same helpers; variables: `$cat` (int category), `$mode`, `$provider`, `$service`, `$price`, `$auto_price`, `$fix_amount_increment`, `$percentage_increment`, `$sync_rate`, `$deny_duplicates`, `$qty_increment`, `$overflow_pct`.

**Action 6.1 — extra validation.** Find (unique, contains the "unrealistically high" message and the `else:` that follows):
```php
        elseif ((float) $price > 1000000):
            $error = 1; $errorText = "Product price is unrealistically high (maximum 1,000,000)."; $icon = "error";
        else:
            $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
```
Replace with:
```php
        elseif ((float) $price > 1000000):
            $error = 1; $errorText = "Product price is unrealistically high (maximum 1,000,000)."; $icon = "error";
        elseif ((float) $min > (float) $max):
            $error = 1; $errorText = "Minimum order quantity cannot exceed the maximum."; $icon = "error";
        elseif (!svcCategoryExists($conn, $cat)):
            $error = 1; $errorText = "Selected category does not exist."; $icon = "error";
        elseif ($mode != 1 && !svcProviderExists($conn, $provider)):
            $error = 1; $errorText = "Selected provider does not exist."; $icon = "error";
        else:
            $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
```
**Action 6.2 — replace the provider block.** Find (this block is textually identical to part of edit-subscription, so INCLUDE the trailing anchor lines to make it unique):
```php
            if ($mode == 1): $provider = 0; $service = 0; endif;
            if ($mode == 2 && $api["api_type"] == 1):
                $smmapi = new SMMApi();
                $services = $smmapi->action(array('key' => $api["api_key"], 'action' => 'services'), $api["api_url"]);
                $balance = $smmapi->action(array('key' => $api["api_key"], 'action' => 'balance'), $api["api_url"]);
                foreach ($services as $apiService):
                    if ($service == $apiService->service):
                        $detail["min"] = $apiService->min;
                        $detail["max"] = $apiService->max;
                        $detail["rate"] = $apiService->rate;
                        $detail["currency"] = $balance->currency;
                        $detail = json_encode($detail);
                    endif;
                endforeach;
            else:
                $detail = "";
            endif;
            $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
```
Replace with:
```php
            $detail = "";
            $providerRate = null;
            $providerCurrencyCode = '';
            if ($mode == 2 && $api && (int) $api["api_type"] === 1):
                $info = svcFetchProviderServiceInfo($api, (string) $service);
                if ($info['found']) {
                    $detail = $info['detail'];
                    $providerRate = $info['rate'];
                    $providerCurrencyCode = $info['currency'];
                    if (!$info['refill'] && ($_POST['refill_type'] ?? '1') === '2') { $_POST['refill_type'] = '1'; $refill_type = '1'; }
                    if (!$info['cancel'] && ($_POST['cancel_type'] ?? '1') === '2') { $_POST['cancel_type'] = '1'; $cancel_type = '1'; }
                }
            endif;
            if ($mode == 1): $provider = 0; $service = 0; endif;

            // Server-side auto price (same formula as the modal JS and edit-service)
            if ($auto_price && $providerRate !== null):
                $ctx = adminServiceCurrencyContext($conn, $settings);
                $basePrice = svcConvertProviderRate((float) $providerRate, $providerCurrencyCode, $ctx['currencyMap'], $ctx['defaultCurrency']);
                if ($basePrice > 0) {
                    $price = svcComputeAutoPrice($basePrice, (float) $fix_amount_increment, (float) $percentage_increment);
                }
            endif;
            $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
```
**Action 6.3 — INSERT columns.** Find (unique because there is no trailing comma after `:instagram_private`):
```php
                start_count=:start_count,
                instagram_private=:instagram_private
            ");
```
Replace:
```php
                start_count=:start_count,
                instagram_private=:instagram_private,
                fix_amount_increment=:fix_amount,
                percentage_increment=:percentage,
                deny_duplicates=:deny_duplicates,
                qty_increment=:qty_increment,
                overflow_pct=:overflow_pct
            ");
```
**Action 6.4 — INSERT params.** Find (unique: no comma after `'2'`):
```php
                "start_count" => 'none',
                "instagram_private" => '2'
            );
```
Replace:
```php
                "start_count" => 'none',
                "instagram_private" => '2',
                "fix_amount" => $fix_amount_increment,
                "percentage" => $percentage_increment,
                "deny_duplicates" => $deny_duplicates,
                "qty_increment" => $qty_increment,
                "overflow_pct" => $overflow_pct
            );
```
**Action 6.5 — unify the success message.** In this branch replace `$errorText = "İşlem başarılı";` with `$errorText = "Service created successfully";` and `"İşlem başarısız"` with `"Service could not be created"`. Replace the Turkish validation texts in this branch: `"Ürün adı boş olamaz"`→`"Service name is required."`, `"Ürün paketi boş olamaz"`→`"Service type is required."`, `"Ürün kategori boş olamaz"`→`"Category is required."`, `"Minimum sipariş miktarı boş olamaz"`→`"Minimum order must be a number."`, `"Maksimum sipariş miktarı boş olamaz"`→`"Maximum order must be a number."`, `"Minimum sipariş miktarı maksimum sipariş miktarından fazla olamaz"`→`"Minimum order cannot exceed maximum order."`, `"Servis sağlayıcı boş olamaz"`→`"Provider is required."`, `"Servis sağlayıcı servis bilgisi boş olamaz"`→`"Provider service is required."`, `"Servis gizliliği boş olamaz"`→`"Visibility is required."`, `"Sipariş bağlantısı boş olamaz"`→`"Order link type is required."`. (Only inside the `new-service` branch; the `Ürün…` strings in subscription branches are handled in Step 6.6.)

**Action 6.6 — same wording in subscription branches.** Apply the identical Turkish→English mapping inside `new-subscription` and `edit-subscription` branches, plus `"Ürün fiyatı rakamlardan oluşmalı"`→`"Price must be a number."`, `"Gönderi miktarı boş olamaz"`→`"Post quantity is required."`, `"Sipariş tutarı boş olamaz"`→`"Order amount is required."`, `"Paket süresi boş olamaz"`→`"Package duration is required."`, `"İşlem başarılı"`→`"Saved successfully"`, `"İşlem başarısız"`→`"Save failed"`. Also in `new-subscription` and `edit-subscription` change `elseif (empty($provider)):` to `elseif (($mode ?? 2) != 1 && empty($provider)):` and `elseif (empty($service)):` to `elseif (($mode ?? 2) != 1 && empty($service)):` — NOTE `$mode` is not whitelisted-null-safe; it IS in `SERVICES_FORM_FIELDS`, so it is defined (null if absent) — use `($mode ?? 2) != 1`.

**Verification**
- `php -l core/module/admin/services.php` OK.
- `grep -n "boş olamaz\|İşlem başar" core/module/admin/services.php` → only strings inside `del_price` ("Servise ait fiyatlandırma bulunamadı.") and `new-category`/`edit-category`/`delete-category` handlers may remain; list them and replace `Kategori adı boş olamaz`→`Category name is required.` and remaining `İşlem başarılı/başarısız` → English equivalents.
- Manual: create an API service with fixed 0.5, percent 20, deny_duplicates, qty_increment 100, overflow 5 → open the row in DB: `fix_amount_increment=0.5`, `percentage_increment=20`, `deny_duplicates=1`, `qty_increment=100`, `overflow_pct=5`.

---

### STEP 7 — List query, grouping and filter counts (B6, B7, B8)

#### File: `core/module/admin/services.php` (the `if (empty($action)):` list branch)

**Context Injection:** variables consumed by the view: `$serviceList`, `$platformCounts`, `$providerCounts`, `$statusCounts`, `$serviceTypeCounts`, `$totalServices`, `$providers`, `$currencies*`.

**Action 7.1 — service-type filter (accept groups).** Find:
```php
    if ($service_type !== 'all' && in_array($service_type, ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17'])) {
        $where_extra .= ' AND services.service_package = :service_package';
        $where_params[':service_package'] = $service_type;
    }
```
Replace:
```php
    if ($service_type === 'subs') {
        $where_extra .= ' AND services.service_package BETWEEN 11 AND 19';
    } elseif ($service_type !== 'all' && in_array($service_type, ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'], true)) {
        $where_extra .= ' AND services.service_package = :service_package';
        $where_params[':service_package'] = $service_type;
    }
```
**Action 7.2 — escape LIKE wildcards for the platform filter and bind "Other".** Find:
```php
    if ($service_name_filter !== 'all') {
        if ($service_name_filter === 'Other') {
            $notLikeClauses = [];
            foreach ($platforms as $platform) {
                $notLikeClauses[] = "services.service_name NOT LIKE '%" . $platform . "%'";
            }
            if (!empty($notLikeClauses)) {
                $where_extra .= ' AND (' . implode(' AND ', $notLikeClauses) . ')';
            }
        } else {
            $where_extra .= ' AND services.service_name LIKE :service_name';
            $where_params[':service_name'] = '%' . $service_name_filter . '%';
        }
    }
```
Replace:
```php
    if ($service_name_filter !== 'all') {
        if ($service_name_filter === 'Other') {
            $notLikeClauses = [];
            foreach ($platforms as $i => $platform) {
                $notLikeClauses[] = "services.service_name NOT LIKE :other_platform_{$i}";
                $where_params[":other_platform_{$i}"] = '%' . $platform . '%';
            }
            $where_extra .= ' AND (' . implode(' AND ', $notLikeClauses) . ')';
        } elseif (in_array($service_name_filter, $platforms, true)) {
            $where_extra .= ' AND services.service_name LIKE :service_name';
            $where_params[':service_name'] = '%' . $service_name_filter . '%';
        }
    }
```
**Action 7.3 — one aggregate query for platform counts.** Find the whole block starting with the comment `// --- Service Name Filter Counts ---` and ending at `$platformCounts['Other'] = max(0, $otherCount); // Ensure 'Other' is not negative`. Replace with:
```php
    // --- Service Name Filter Counts (single query) ---
    $selectParts = [];
    $countParams = [];
    $anyParts = [];
    foreach ($platforms as $i => $platform) {
        $selectParts[] = "COALESCE(SUM(service_name LIKE :cp{$i}), 0) AS p{$i}";
        $countParams[":cp{$i}"] = '%' . $platform . '%';
        $anyParts[] = "service_name LIKE :cq{$i}";
        $countParams[":cq{$i}"] = '%' . $platform . '%';
    }
    $selectParts[] = "COALESCE(SUM(NOT (" . implode(' OR ', $anyParts) . ")), 0) AS other_count";
    $countStmt = $conn->prepare("SELECT " . implode(', ', $selectParts) . " FROM services");
    $countStmt->execute($countParams);
    $countRow = $countStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $platformCounts = [];
    foreach ($platforms as $i => $platform) {
        $platformCounts[$platform] = (int) ($countRow["p{$i}"] ?? 0);
    }
    $platformCounts['Other'] = (int) ($countRow['other_count'] ?? 0);
```
Also delete the second, duplicate `$platforms = [ … ];` array (the one located right under the `// --- Service Name Filter Counts ---` comment, before it was replaced) and delete the useless `$query = $conn->query("SELECT * FROM settings"…)` / `$siraal` loop (from `$query = $conn->query("SELECT * FROM settings", PDO::FETCH_ASSOC);` through the closing `endif;` of `if ($query->rowCount()):`). Confirm `grep -n siraal core/temp/admin/services.php` is empty before deleting (it was empty at audit time).

**Action 7.4 — subscription count for the filter.** After the line `$serviceTypeCounts = $conn->query("SELECT service_package, COUNT(*) …` add:
```php
    $serviceTypeCounts['subs'] = 0;
    foreach ($serviceTypeCounts as $pkg => $cnt) {
        if (is_numeric($pkg) && (int) $pkg >= 11 && (int) $pkg <= 19) {
            $serviceTypeCounts['subs'] += (int) $cnt;
        }
    }
```
**Action 7.5 — deterministic order + group by id.** Find:
```php
                       ORDER BY categories.category_line, services.service_line";
```
Replace:
```php
                       ORDER BY categories.category_line, categories.category_id, services.service_line, services.service_id";
```
Find:
```php
    $serviceList = array_group_by($services, 'category_name');
```
Replace:
```php
    $serviceList = [];
    foreach ($services as $svcRow) {
        $serviceList[(int) $svcRow['category_id']][] = $svcRow;
    }
```
**Verification**
- `php -l` OK.
- Create two categories with identical names → admin page shows **two** blocks.
- Total of all platform counts + Other ≥ total services and `Other` ≥ 0 and equals number of services whose name matches none of the 16 platforms (cross-check with SQL).
- Visiting `/admin/services?service_name=%25` shows no filter applied (not in `$platforms`).

#### File: `core/temp/admin/services.php` (view, grouping + service-type filter)

**Context Injection:** the loop variable `$category` is used everywhere inside the loop (name for `data-category`, `htmlspecialchars($category)`), `$services[0]` is the first row of the category, `$c` counter.

**Action 7.6** Find (unique):
```php
foreach($serviceList as $category => $services):
    $c++;
```
Replace:
```php
foreach($serviceList as $categoryId => $services):
    $category = (string) ($services[0]["category_name"] ?? "");
    $c++;
```
**Action 7.7 — fix Service-Type menu (lines ≈ 1013-1026).** Replace the labels/values so they match the importer: in the `<ul>` for `data-filter="service_type"` make these exact items (keep `class="filter-option"` and the `All` item and the `role="separator"` item as-is):
- value 8 → label `Mentions User Likers`, count `$serviceTypeCounts[8]`
- value 9 → label `Mentions User Followers`, count `$serviceTypeCounts[9]`
- value 10 → label `Mentions Media Likers`, count `$serviceTypeCounts[10]`
- the item that currently reads `data-value="11">Comment Likes` → change to `data-value="subs">Subscriptions (<?php echo $serviceTypeCounts['subs'] ?? 0; ?>)`
- delete the old item `data-value="10">Subscriptions`.

#### File: `int/scriptFunc/fileroute.php`

**Action 7.8 — labels for packages 5-10.** Find:
```php
    case '11':
      return "Subscriptions";
    case '12':
      return "Subscriptions";
```
Replace by (adds cases above 11):
```php
    case '5':
      return "Mentions";
    case '6':
      return "Mentions with hashtags";
    case '7':
      return "Mentions custom list";
    case '8':
      return "Mentions user likers";
    case '9':
      return "Mentions user followers";
    case '10':
      return "Mentions media likers";
    case '11':
      return "Subscriptions";
    case '12':
      return "Subscriptions";
```
**Verification:** `php -l int/scriptFunc/fileroute.php`; filter "Subscriptions" returns only packages 11-19; row of package 5 shows "Mentions". Check the client-facing pages that call `servicePackageType()` (`grep -rn servicePackageType core int`) still render.

---

### STEP 8 — `multi-action`, sort, activate: transactions and correctness (B9, B14, B15, B16, B17)

#### File: `core/module/admin/services.php`

**Context Injection:** `$services = $selectedServices;` (array keyed by service_id), `$bulk`, `$_SESSION["client"]["data"]` flash keys `success/successText/error/errorText/updates`.

**Action 8.1 — cap + sanitise ids.** Find (unique):
```php
    // keep backward-compatibility for existing loops below
    $services = $selectedServices;
```
Replace:
```php
    // keep backward-compatibility for existing loops below
    $services = [];
    foreach ((array) $selectedServices as $rawId => $_unused) {
        $sidClean = (int) $rawId;
        if ($sidClean > 0) {
            $services[$sidClean] = 1;
        }
    }
    if (count($services) > 2000) {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Too many services selected (maximum 2000).";
        $bulk = '__blocked__';
    }
    $bulkWritesData = in_array($bulk, ['active','deactive','secret','desecret','del_price','del_service','assign_category','bulk_drip','bulk_sort','bulk_edit_rates','bulk_edit_rates_commit'], true);
    if ($bulkWritesData) { $conn->beginTransaction(); }
```
**Action 8.2 — commit at the end.** Find (end of the switch, unique):
```php
        default:
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Unknown bulk action.";
            break;
    }
```
Replace:
```php
        default:
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Unknown bulk action.";
            break;
    }
    if (!empty($bulkWritesData) && $conn->inTransaction()) {
        if (!empty($_SESSION["client"]["data"]["error"]) && empty($_SESSION["client"]["data"]["success"])) {
            $conn->rollBack();
        } else {
            $conn->commit();
        }
    }
```
and wrap the whole `switch ($bulk) { … }` in `try { … } catch (Throwable $bulkErr) { if ($conn->inTransaction()) { $conn->rollBack(); } error_log("[services] bulk failed: " . $bulkErr->getMessage()); $_SESSION["client"]["data"]["error"] = 1; $_SESSION["client"]["data"]["errorText"] = "Bulk action failed; no changes were saved."; unset($_SESSION["client"]["data"]["success"]); }` — i.e. insert `try {` on the line before `switch ($bulk) {` and put the commit block from this action **inside** the `try`, before its closing brace.

**Action 8.3 — bulk activate must not enable provider-removed services (B14).** Find:
```php
        case 'active':
            $stmt = $conn->prepare("UPDATE services SET service_type = :type WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $stmt->execute([":type" => 2, ":id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services activated.";
            break;
```
Replace:
```php
        case 'active':
            $stmt = $conn->prepare("UPDATE services SET service_type = 2 WHERE service_id = :id AND NOT (service_api <> 0 AND api_servicetype = 1)");
            $activated = 0;
            foreach ($services as $id => $_) {
                $stmt->execute([":id" => (int)$id]);
                $activated += $stmt->rowCount();
            }
            $skipped = count($services) - $activated;
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services activated: {$activated}." . ($skipped > 0 ? " Skipped {$skipped} (already active or removed by provider)." : "");
            break;
```
**Action 8.4 — guard branch must not report success (B9).** Find (inside `case 'del_service':`):
```php
                    $insert->execute(["c_id" => $user["client_id"], "action" => "<strong>Servis silme</strong> İşlemi yapıldığı için oturumu sonlandırıldı.", "date" => date("Y-m-d H:i:s"), "ip" => GetIP()]);
                }
            } else {
```
Replace:
```php
                    $insert->execute(["c_id" => $user["client_id"], "action" => "<strong>Servis silme</strong> İşlemi yapıldığı için oturumu sonlandırıldı.", "date" => date("Y-m-d H:i:s"), "ip" => GetIP()]);
                }
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Deletion blocked by the Guard security module.";
                break;
            } else {
```
(`break` inside `case` exits the switch, so the later `success = 1` lines are skipped.)

**Action 8.5 — report soft-disabled ids (B10).** In `case 'del_service':` inside the `foreach ($ids as $sid)` loop, the soft-disable branch: after `$softDisableStmt->execute(["id" => $sid]);` add `$disabledIds[] = $sid;`, and initialise `$disabledIds = [];` on the line before `$deleteIds = [];`. After the final `$_SESSION["client"]["data"]["success"] = 1;` of this case set:
```php
            $_SESSION["client"]["data"]["disabled_ids"] = $disabledIds ?? [];
```
Then in the AJAX response block at the end of `multi-action` (the `if (isset($_REQUEST['ajax'])) {` block) change
```php
        $updates = $_SESSION["client"]["data"]["updates"] ?? null;
```
to
```php
        $updates = $_SESSION["client"]["data"]["updates"] ?? null;
        $disabledIdsOut = $_SESSION["client"]["data"]["disabled_ids"] ?? [];
```
add `, "disabled_ids", ` handling in the `unset(...)` list (append `, $_SESSION["client"]["data"]["disabled_ids"]`) and change the echo to
```php
        echo json_encode(['success' => ($success == 1), 'message' => $msg, 'updates' => $updates, 'disabled_ids' => $disabledIdsOut]);
```
**Action 8.6 — `bulk_edit_rates_commit`: init `$count`.** Find `            $sids = array_map("intval", array_keys($rates));\n            if (!empty($sids)) {` and insert `$count = 0;` on the line before `$sids = …`. Remove the later `$count = 0;` inside the block (the line `$count = 0;` directly after `$upd = $conn->prepare("UPDATE services SET service_price = :p WHERE service_id = :id");`).

**Action 8.7 — `bulk_edit_rates` (non-commit) logging + validation.** In the `foreach ($selectedServices as $id => $_)` loop of `case 'bulk_edit_rates':` (a) change `foreach ($selectedServices as $id => $_)` to `foreach ($services as $id => $_)`; (b) validate op: before the loop add `if (!in_array($op, ['set','inc_percent','dec_percent','inc_amount','dec_amount'], true)) { $_SESSION["client"]["data"]["error"] = 1; $_SESSION["client"]["data"]["errorText"] = "Unknown rate operation."; break; }`; (c) fetch `service_name` too: change `SELECT service_price FROM services` to `SELECT service_name, service_price FROM services`; (d) after `$updStmt->execute([":p" => $price, ":id" => $sid]);` add `logServiceUpdate($conn, $sid, $row["service_name"], ((float)$row["service_price"] < $price) ? "price_increased" : "price_decreased", $row["service_price"], $price);`.

**Action 8.8 — `assign_category`: atomic renumber (B17).** Find the block starting `unset($sourceCategories[$targetCategory]);` and ending with the closing `}` of `foreach (array_keys($sourceCategories) as $srcCatId) { … }`. Replace with:
```php
            unset($sourceCategories[$targetCategory]);
            foreach (array_keys($sourceCategories) as $srcCatId) {
                svcReindexCategory($conn, (int) $srcCatId);
            }
            svcReindexCategory($conn, (int) $targetCategory);
```
Also add before `$rowStmt = …` of this case: `if (!svcCategoryExists($conn, $targetCategory)) { $_SESSION["client"]["data"]["error"] = 1; $_SESSION["client"]["data"]["errorText"] = "Target category does not exist."; break; }`.

**Action 8.9 — `sort-services`: whitelist + one prepared UPDATE (B16).** Find:
```php
    $order = ($sort === "rate-asc") ? "ASC" : "DESC";
```
Replace:
```php
    if (!in_array($sort, ['rate-asc', 'rate-desc'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid sort option']);
        exit();
    }
    $order = ($sort === "rate-asc") ? "ASC" : "DESC";
```
Find:
```php
        $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :category ORDER BY service_price $order");
        $stmt->execute(['category' => $categoryId]);
        $servicesSorted = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $line = 1;
        foreach ($servicesSorted as $service) {
            $updateStmt = $conn->prepare("UPDATE services SET service_line = :line WHERE service_id = :service_id");
            $updateStmt->execute([
                'line'       => $line,
                'service_id' => $service['service_id']
            ]);
            $line++;
        }
```
Replace:
```php
        $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :category ORDER BY service_price $order, service_id ASC");
        $stmt->execute(['category' => $categoryId]);
        svcRenumber($conn, $stmt->fetchAll(PDO::FETCH_COLUMN));
```
(`$order` is whitelisted to `ASC`/`DESC` above, so interpolation is safe.)

**Action 8.10 — `bulk_sort`: same renumber.** Find:
```php
                    $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :c ORDER BY service_price $order, service_id ASC");
                    $stmt->execute([":c" => (int)$catId]);
                    $rank = 1;
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $conn->prepare("UPDATE services SET service_line = :line WHERE service_id = :sid")
                             ->execute([":line" => $rank, ":sid" => (int)$row["service_id"]]);
                        $rank++;
                    }
```
Replace:
```php
                    $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :c ORDER BY service_price $order, service_id ASC");
                    $stmt->execute([":c" => (int)$catId]);
                    svcRenumber($conn, $stmt->fetchAll(PDO::FETCH_COLUMN));
```
**Action 8.11 — `service-active` / `service-deactive` / `del-price` / category toggles: honour DB failure.** In `service-active`, `service-deactive` and `del-price` the code tests `if ($update)` / `if ($delete)` on a `PDOStatement` (always truthy). Change each `$update->execute(…);` to `$okExec = $update->execute(…);` and the following `if ($update)` / `if ($delete)` checks to `if ($okExec)` (for `del-price` use `$okExec = $delete->execute(…)` and `if ($okExec)`). Apply to both the AJAX and the session-flash branches of each. Do the same for `category-active` and `category-deactive`.

**Verification**
- `php -l` OK.
- Manual: select 3 services → Activate: toast "Services activated: 3." If one is flagged removed-by-provider the message shows "Skipped 1".
- Manual: Guard enabled (Settings → Security) → bulk delete shows red "Deletion blocked…" and rows stay.
- Manual: sort category by rate low→high twice → identical order both times (ties by id).
- DB: after `assign_category`, `SELECT category_id, MIN(service_line), MAX(service_line), COUNT(*) FROM services GROUP BY category_id` → `MIN=1` and `MAX=COUNT` for the touched categories.

---

### STEP 9 — Single delete: report soft-disable to UI (B10)

#### File: `core/module/admin/services.php` (route `delete`)

**Action 9.1** Find:
```php
            if (isset($_REQUEST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => $disabledMessage]);
                exit();
            }
```
Replace:
```php
            if (isset($_REQUEST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => $disabledMessage, 'disabled' => true]);
                exit();
            }
```
**Action 9.2 — guard branch must answer.** Find:
```php
if (route(2) == "delete"):
    if ($settings["guard_services_status"] == 2 && $settings["guard_system_status"] == 2) {
        if ($settings["guard_services_type"] == 2) {
            guardDeleteAllRoles();
        } elseif ($settings["guard_services_type"] == 1) {
            guardLogout();
        }
    } else {
```
Replace:
```php
if (route(2) == "delete"):
    if ($settings["guard_services_status"] == 2 && $settings["guard_system_status"] == 2) {
        if ($settings["guard_services_type"] == 2) {
            guardDeleteAllRoles();
        } elseif ($settings["guard_services_type"] == 1) {
            guardLogout();
        }
        if (isset($_REQUEST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Deletion blocked by the Guard security module.']);
        } else {
            header("Location:" . site_url("admin/services"));
        }
        exit();
    } else {
```
**Action 9.3 — log single delete.** After the transaction `$conn->commit();` in the same route (the one preceded by `$delete->execute(array("id" => $id));`) add: `logServiceUpdate($conn, $id, "", "deleted");`.

**Verification:** `php -l`; deleting a service that has orders returns JSON with `"disabled":true`.

---

### STEP 10 — Icon upload hardening (B18)

#### File: `core/module/admin/services.php` (route `upload-category-icon`)

**Context Injection:** `$allowed` map `['image/png'=>'png','image/jpeg'=>'jpg','image/gif'=>'gif']`; variable `$f` = `$_FILES['file']`.

**Action 10.1** Find:
```php
        $ext = null;
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($f['tmp_name']);
            if (isset($allowed[$mime])) $ext = $allowed[$mime];
        }
        if ($ext === null) {
            $name = strtolower($f['name'] ?? '');
            if (preg_match('/\.(png|jpe?g|gif)$/', $name, $m)) {
                $ext = ($m[1] === 'jpeg') ? 'jpg' : $m[1];
            }
        }
        if ($ext === null) {
            throw new RuntimeException('Only PNG/JPG/GIF allowed.');
        }
```
Replace:
```php
        if (!class_exists('finfo')) {
            throw new RuntimeException('Server cannot verify image type (fileinfo extension missing).');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($f['tmp_name']);
        $ext = $allowed[$mime] ?? null;
        if ($ext === null || @getimagesize($f['tmp_name']) === false) {
            throw new RuntimeException('Only PNG/JPG/GIF images are allowed.');
        }
```
**Action 10.2 — root-relative URL (no Host header).** Find:
```php
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host === '') {
            throw new RuntimeException('Cannot determine host.');
        }
        $url = $scheme . '://' . $host . '/uploads/category-icons/' . rawurlencode($filename);
```
Replace:
```php
        $url = rtrim(site_url(), '/') . '/uploads/category-icons/' . rawurlencode($filename);
```
**Action 10.3 — don't leak paths.** In the `catch (Throwable $e)` of this route replace `echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);` with `echo json_encode(['ok' => false, 'msg' => ($e instanceof RuntimeException) ? 'Upload failed: ' . preg_replace('~\(.*?\)~', '', $e->getMessage()) : 'Upload failed.']);`. Also remove the `htmlspecialchars($parentDir)` / `$targetDir` text from the two `RuntimeException` messages ("Cannot create upload directory." / "Failed to create upload directory.").

**Verification:** upload a real PNG → `{"ok":true,"url":"…/uploads/category-icons/xxxx.png"}`; upload `evil.php` renamed `evil.png` → `{"ok":false,...}`. `php -l`.

---

### STEP 11 — CSRF/token plumbing in modal forms and callers (B11, B12)

**Context Injection:** `$_SESSION["csrf_token"]` is always set in `ajax_data.php`; the meta tag `<meta name="csrf-token">` exists in `core/temp/admin/header.php`; modal forms are produced as PHP strings by `core/module/admin/ajax_handlers/*.php`.

#### File: `core/module/admin/ajax_handlers/edit_description.php`
**Action 11.1** Find the `<form class=\"form\" action=\"" . site_url("admin/services/edit-description/" . $serviceInfo["service_id"]) . "\" method=\"post\" data-xhr=\"true\">` start (line 28) and **inside the same string, directly after the opening `<form …>` tag**, insert `<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, 'UTF-8') . "\">`. (Keep the string quoting identical to the existing lines in `new_subscriptions.php` line ~58.)

#### File: `core/module/admin/ajax_handlers/edit_subscriptions.php`
**Action 11.2** After `<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" id=\"editSubscriptionForm\" novalidate>` insert the same hidden input line as in `new_subscriptions.php` line 58:
```php
    <input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, 'UTF-8') . "\">
```
(Verify first with `grep -n csrf_token core/module/admin/ajax_handlers/edit_service.php` that `edit_service.php` already contains one — if it does not, add it after its `<form …>` tag the same way.)

#### Files: `new_service.php`, `edit_service.php`, `new_subscriptions.php`, `edit_subscriptions.php`
**Action 11.3 — provider-capabilities calls.** Run `grep -n "capsUrl" core/module/admin/ajax_handlers/*.php`. For each JavaScript call that posts to `capsUrl`, add the field `csrf_token: $('meta[name="csrf-token"]').attr('content') || ''` to its data object. Example transformation:
`data: { provider: p, api_service: s }` → `data: { provider: p, api_service: s, csrf_token: $('meta[name="csrf-token"]').attr('content') || '' }`.

#### File: `core/temp/admin/services.php`
**Action 11.4 — bulk-edit-rates-data call (≈ line 1749).** In the `$.ajax({ url: "…bulk-edit-rates-data" …` call, ensure `data` includes `csrf_token: $('meta[name="csrf-token"]').attr('content') || ''` (add if missing; keep `ids`).
**Action 11.5 — bulk rates modal hidden token.** Find `<input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">` (≈ line 1217) and replace with `<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">`.

**Verification**
- `grep -c "csrf_token" core/module/admin/ajax_handlers/edit_description.php core/module/admin/ajax_handlers/edit_subscriptions.php` → each ≥ 1.
- Browser: edit a description → saves; edit a subscription → saves; open "New Service", pick a provider/service → min/max/refill/cancel hints appear (no `Security token invalid` toast in the Network tab for `provider-capabilities`); open Bulk "Edit rates" → table populates.
- Replay without token (`curl -X POST …/admin/services/edit-description/1 -b <admin cookie> -d 'description[en]=x'`) → JSON `Security token invalid or expired` (HTTP 200) — no DB change.

---

### STEP 12 — Row template escaping (B19)

#### File: `core/temp/admin/service_row.php`

**Context Injection:** `$service` array; `$api_detail` array decoded from `api_detail` JSON (provider supplied).

**Action 12.1** Find:
```php
$api_detail = json_decode($service["api_detail"], true) ?? []; ?>
```
Replace:
```php
$api_detail = json_decode((string) ($service["api_detail"] ?? ""), true);
if (!is_array($api_detail)) {
    $api_detail = [];
} ?>
```
**Action 12.2** Find both occurrences of `<span><?= $service[\n    "service_min"\n] ?></span>` and `<span><?= $service[\n    "service_max"\n] ?></span>` (multi-line form) and replace the expressions with `<?= (int) $service["service_min"] ?>` / `<?= (int) $service["service_max"] ?>` respectively (values are integers in the schema).
**Action 12.3** Find `($api_detail["min"] ?? "") .` and `($api_detail["max"] ?? "") .` (two lines) and replace with
`htmlspecialchars((string) ($api_detail["min"] ?? ""), ENT_QUOTES, "UTF-8") .` and `htmlspecialchars((string) ($api_detail["max"] ?? ""), ENT_QUOTES, "UTF-8") .`.
**Action 12.4** Find `data-api-service="<?php echo $service[\n    "api_service"\n]; ?>"` and replace the PHP part with `<?php echo htmlspecialchars((string) $service["api_service"], ENT_QUOTES, "UTF-8"); ?>`. Also replace `<td class="service-block__id"><?php echo $service["service_id"]; ?></td>` with `<?php echo (int) $service["service_id"]; ?>`. Replace `htmlspecialchars($service["service_name"],)` (the `data-service` attribute, default flags) with `htmlspecialchars($service["service_name"], ENT_QUOTES, "UTF-8")`, and `htmlspecialchars($category)` with `htmlspecialchars((string) $category, ENT_QUOTES, "UTF-8")`.

**Verification:** `php -l`; set a service's `api_detail` to `{"min":"<script>alert(1)</script>"}` in DB (non-production DB) → page shows literal text, no alert; revert the row afterwards.

---

### STEP 13 — Drag-sort endpoint (B21)

#### File: `core/module/admin/ajax_handlers/service-sortable.php`

**Context Injection:** invoked from `ajax_data.php` (`action=service-sortable`), `$conn` PDO, admin session + CSRF already enforced by `ajax_data.php` (non-exempt action). Payload: `services[i][id] = "service-123"`, `services[i][line] = number`.

**Action 13.1** Replace the **whole file** content (this file is 30 lines; whole-file replacement is allowed here) with:
```php
<?php
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "POST required"]);
    exit();
}
$postedToken = (string) ($_POST["csrf_token"] ?? ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? ""));
if ($postedToken === "" || !hash_equals((string) ($_SESSION["csrf_token"] ?? ""), $postedToken)) {
    echo json_encode(["success" => false, "message" => "Invalid security token. Please refresh the page."]);
    exit();
}
if (empty($user["access"]["services"]) || (int) $user["access"]["services"] !== 1) {
    echo json_encode(["success" => false, "message" => "Permission denied"]);
    exit();
}

$list = $_POST["services"] ?? null;
if (!is_array($list) || count($list) > 5000) {
    echo json_encode(["success" => false, "message" => "Invalid payload"]);
    exit();
}

try {
    $conn->beginTransaction();
    $update = $conn->prepare("UPDATE services SET service_line = :line WHERE service_id = :id");
    $count = 0;
    foreach ($list as $service) {
        if (!isset($service["id"], $service["line"]) || !is_numeric($service["line"])) {
            continue;
        }
        $parts = explode("-", (string) $service["id"]);
        if (count($parts) >= 2 && ctype_digit($parts[1])) {
            $update->execute(["id" => (int) $parts[1], "line" => (float) $service["line"]]);
            $count++;
        }
    }
    $conn->commit();
    echo json_encode(["success" => true, "updated" => $count]);
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("[service-sortable] " . $e->getMessage());
    echo json_encode(["success" => false, "message" => "Could not save the new order."]);
}
exit();
```
(Before replacing, run `grep -n "service-sortable" assets/js/admin/*.js core/temp/admin/services.php` and confirm the JS sends `csrf_token` in the same request; if the sender uses `$.post` with `csrf_token` from the meta tag it already works. If it does not, add `csrf_token: $('meta[name="csrf-token"]').attr('content')` to its data.)

**Verification:** drag a service to a new position, reload → order persists; `php -l`; response body is JSON.

---

### STEP 14 — Legacy import modal (B22)

#### File: `core/module/admin/ajax_handlers/import_services.php`

**Context Injection:** legacy wizard; the live UI button uses `data-action="import_service"` (see `core/temp/admin/services.php` line ≈ 921), so `import_services` is only reachable by crafted requests or `assets/js/admin/script.js:263-265` fallback.

**Action 14.1 — decide.** Run `grep -rn "import_services\b\|get_services_add" assets core --include=*.js --include=*.php --include=*.twig | grep -v "ajax_handlers/import_services"`.
- If the only hits are `ajax_data.php` and `script.js` lines 263-265 (URL chooser), do **14.2**.
- Otherwise do nothing and note it in the final report.

**Action 14.2 — escape + token.**
Find `$return .= "<option value=\"" . $provider["id"] . "\">" . $provider["api_name"] . "</option>";` → replace with `$return .= "<option value=\"" . (int) $provider["id"] . "\">" . htmlspecialchars((string) $provider["api_name"], ENT_QUOTES, "UTF-8") . "</option>";`.
Find `$return .= "<option value=\"" . $cat["category_id"] . "\">" . $cat["category_name"] . "</option>";` → replace with `$return .= "<option value=\"" . (int) $cat["category_id"] . "\">" . htmlspecialchars((string) $cat["category_name"], ENT_QUOTES, "UTF-8") . "</option>";`.
Find `method=\"post\" data-xhr=\"true\">\r\n    \r\n        <div class=\"modal-body\">` (inside the long string at the first `$return = "…` assignment) and insert `<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, "UTF-8") . "\">` right after `data-xhr=\"true\">` (close and reopen the PHP string with `" . … . "`).

#### File: `core/module/admin/services.php` (route `get-services-add`)
**Action 14.3** Find (start of the legacy handler):
```php
if ($action == "get-services-add"):
    $services     = $_POST["servicesList"];
```
Replace:
```php
if ($action == "get-services-add"):
    $services     = $_POST["servicesList"] ?? [];
    if (!is_array($services)) { $services = []; }
    header('Content-Type: application/json; charset=utf-8');
```
(CSRF is now enforced centrally by Step 3.2.)

**Verification:** `php -l` both; open legacy modal (if reachable) — dropdowns show names; submit without token via curl → JSON "Security token invalid".

---

### STEP 15 — Automated regression tests

#### File (new): `tests/services/services_round4_contract_test.php`

**Context Injection:** follow the style of `tests/services/services_contract_test.php` (functions `runContractTest`, `assertContract`, `assertFileContains`, `assertFileNotContains`; `$failures` counter; exit code 1 on failure). Do not import anything else. Root = `dirname(__DIR__, 2)`.

**Action 15.1** Create the file with this content:
```php
<?php
declare(strict_types=1);

/**
 * Round 4 regression guards for /admin/services.
 * Usage: php tests/services/services_round4_contract_test.php
 */

$root = dirname(__DIR__, 2);
$controller = (string) file_get_contents($root . '/core/module/admin/services.php');
$row        = (string) file_get_contents($root . '/core/temp/admin/service_row.php');
$view       = (string) file_get_contents($root . '/core/temp/admin/services.php');
$sortable   = (string) file_get_contents($root . '/core/module/admin/ajax_handlers/service-sortable.php');
$failures = 0;

function t(string $name, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . ": $name\n";
    if (!$ok) { $failures++; }
}

// B1 – no variable injection
t('no $$key injection', strpos($controller, '$$key') === false);
t('whitelist constant defined', strpos($controller, "define('SERVICES_FORM_FIELDS'") !== false);
t('api_servicetype never from POST', strpos($controller, 'api_servicetype ??') === false);

// B2 – settingPrecision arity
t('settingPrecision has 3 args', !preg_match("/settingPrecision\('rate',\s*4\)/", $controller));

// B3 – route name
t('del-price route handled', strpos($controller, 'elseif ($action == "del-price")') !== false);
t('dead del_price route removed', strpos($controller, 'elseif ($action == "del_price")') === false);

// B11/B12 – CSRF gate list
foreach (['edit-description', 'edit-subscription', 'bulk-edit-rates-data', 'provider-capabilities', 'get-services-add'] as $r) {
    t("mutation route gated: $r", (bool) preg_match('/\$mutationRoutes\s*=\s*\[[^\]]*"' . preg_quote($r, '/') . '"/s', $controller));
}

// B4/B5 – shared helpers and persisted columns
foreach (['svcConvertProviderRate', 'svcComputeAutoPrice', 'svcFetchProviderServiceInfo', 'svcRenumber', 'svcReindexCategory'] as $fn) {
    t("helper $fn exists", strpos($controller, "function $fn(") !== false);
}
t('new-service persists fix_amount_increment', (bool) preg_match('/instagram_private=:instagram_private,\s*fix_amount_increment=:fix_amount/', $controller));

// B6 – grouping by id
t('grouped by category_id', strpos($controller, "array_group_by(\$services, 'category_name')") === false);
t('view uses category id loop', strpos($view, 'foreach($serviceList as $categoryId => $services)') !== false);

// B9/B10 – guard + soft-disable reporting
t('guard branch reports error', strpos($controller, 'Deletion blocked by the Guard security module.') !== false);
t('soft-disable flag in JSON', strpos($controller, "'disabled' => true") !== false);

// B13
t('category-deactive exits', (bool) preg_match('/header\("Location:" \. site_url\("admin\/services"\)\);\s*exit\(\);\s*elseif \(\$action == "multi-action"\)/', $controller));

// B18 – upload
t('upload no extension fallback', strpos($controller, "preg_match('/\\.(png|jpe?g|gif)\$/'") === false);
t('upload no HTTP_HOST url', strpos($controller, "\$_SERVER['HTTP_HOST'] ?? ''") === false);

// B19 – row escaping
t('row escapes api_detail min', strpos($row, 'htmlspecialchars((string) ($api_detail["min"]') !== false);

// B21 – sortable endpoint
t('sortable emits JSON', strpos($sortable, 'json_encode') !== false);
t('sortable uses hash_equals', strpos($sortable, 'hash_equals') !== false);

// Pure-function behaviour (extracted, no DB)
if (preg_match('/function svcConvertProviderRate\(.*?\n    \}\n/s', $controller, $m1)) {
    eval(str_replace('if (!function_exists', 'if (false && !function_exists', '') . $m1[0]);
    t('convert: EUR 1.0 * inverse 1.1', abs(svcConvertProviderRate(1.0, 'EUR', ['EUR' => ['inverse' => 1.1]], ['name' => 'USD']) - 1.1) < 1e-9);
    t('convert: same currency unchanged', svcConvertProviderRate(2.5, 'USD', [], ['name' => 'USD']) === 2.5);
    t('convert: unknown currency unchanged', svcConvertProviderRate(2.5, 'XXX', [], ['name' => 'USD']) === 2.5);
} else {
    t('extract svcConvertProviderRate', false);
}

exit($failures > 0 ? 1 : 0);
```
> If `eval` of the extracted function fails because the function is wrapped in `if (!function_exists(...)) { … }`, change the regex to `'/if \(!function_exists\(\'svcConvertProviderRate\'\)\) \{.*?\n\}\n/s'` and `eval($m1[0]);`. Keep the three `t('convert: …')` assertions unchanged.

#### Existing tests to keep green
**Action 15.2** Re-run the 4 tests from Step 1; update an existing assertion **only** if it greps for text that this plan intentionally removed (`array_group_by`, `settingPrecision('rate', 4)`, `Servisler`). In that case change the expected string, do not delete the test.

**Verification**
- `php tests/services/services_round4_contract_test.php` → all `PASS`, exit code 0.
- All four Step-1 tests still pass.

---

### STEP 16 — Final end-to-end verification (manual checklist)

Open `/admin/services` as an admin with `access.services = 1`, with the browser Network + Console panels open. Every item must pass with **no PHP warning in `logs/`** and **no red console error**:

1. Page loads; filter counts shown; "Other" count + 16 platform counts consistent.
2. Filter by Platform, Service Type (incl. Subscriptions), Provider (Manual + each), Status; filters combine; reload keeps selection.
3. Add Service (manual mode), Add Service (API mode with auto price), Add Subscription, Create Category (with uploaded icon + FontAwesome class + emoji).
4. Edit Service: change category (old category lines renumbered 1..n), change price, toggle auto price (price matches modal preview), edit description, edit subscription.
5. Row actions: Activate / Disable (activate on provider-removed service shows warning modal), Reset Discounts, Duplicate, Delete (unreferenced → row removed; referenced → row stays, greyed, toast says disabled).
6. Category menu: Edit, Activate/Disable, Sort low→high / high→low, Select all, Delete (empty category only).
7. Bulk: Activate, Disable, Secret, Un-secret, Reset discounts, Move to category, Drip-feed on/off, Sort by price, Edit rates (both preview-table and commit), Delete (with Guard on and off).
8. Drag a service and a category; reload; order persists.
9. Import: Import services wizard end to end (step 1 provider/category → step 2 pick → step 3 prices → submit) creates services; re-import shows "Already exists (Skipped)".
10. Security replay: each of `edit-description`, `edit-subscription`, `bulk-edit-rates-data`, `provider-capabilities`, `del_price`, `service-sortable` with a missing/incorrect `csrf_token` is rejected.

Finish with:
```
php -l core/module/admin/services.php
php -l core/temp/admin/services.php
php -l core/temp/admin/service_row.php
php -l core/module/admin/ajax_handlers/service-sortable.php
php tests/services/services_round4_contract_test.php
git status --short
```
Report to the user: list of changed files, any step skipped and why, and the result of every Verification bullet.

---

## 3. FILE → STEP INDEX (for quick routing)

| File | Steps |
|------|-------|
| `core/module/admin/services.php` | 2, 3, 4, 5, 6, 7, 8, 9, 10, 14 |
| `core/module/admin/smmpanel_code.php` | 4 |
| `core/temp/admin/services.php` | 7 (6, 7), 11 (4, 5) |
| `core/temp/admin/service_row.php` | 12 |
| `int/scriptFunc/fileroute.php` | 7 (8) |
| `core/module/admin/ajax_handlers/service-sortable.php` | 13 |
| `core/module/admin/ajax_handlers/edit_description.php` | 11 |
| `core/module/admin/ajax_handlers/edit_subscriptions.php` | 11 |
| `core/module/admin/ajax_handlers/new_service.php`, `edit_service.php`, `new_subscriptions.php` | 11 |
| `core/module/admin/ajax_handlers/import_services.php` | 14 |
| `tests/services/services_round4_contract_test.php` (new) | 15 |

## 4. KNOWN OUT-OF-SCOPE (record only, do not implement now)

- Pagination / lazy rendering of the catalogue (suggestion 5).
- DB unique key `(service_api, api_service)` (suggestion 12) — needs a data clean-up migration first.
- JS-side `service_row` placeholder `{C}` redesign (B25).
- Merging the duplicate validation code in `ajax_handlers/*.php` and `services.php` (suggestion 10).
