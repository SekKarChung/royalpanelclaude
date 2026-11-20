# Subscriptions Page — Audit Findings & Implementation Plan

Scope: client page `/subscriptions` and admin page `/admin/subscriptions`, plus their ajax handlers, cron scripts and templates.
Executor: "Mini" model. Follow the **Execution Rules** exactly.

## Execution Rules (read first)

1. Work in the repo root `C:\Users\karch\Downloads\RoyalPanel_1462026`. All paths below are relative to it.
2. Do the Steps **in numeric order**. Do not start a Step until the previous Step's **Verification** passes.
3. Inside one file, apply edits **bottom-to-top** (highest line number first) so earlier line numbers stay valid. Line numbers are those of the file *before* Step edits; always confirm the "Find" text before editing. If the Find text is not found, STOP and report; do not guess.
4. Never reformat, rename or re-indent code that is not named in a step.
5. After each PHP file edit run `php -l <file>`. After each Twig edit there is no linter; use the Verification bullet.
6. `PATH` is an existing PHP constant (project root). `route(n)`, `site_url()`, `GetIP()`, `$conn` (PDO), `$user`, `$languageArray` already exist in controller scope.
7. Do not add new composer/npm dependencies.

---

## Part A — Bug Register (what is wrong today)

### Client `/subscriptions`

| ID | Sev | Where | Problem |
|----|-----|-------|---------|
| C1 | High | `core/module/client/subscriptions.php:128` | List query has no `subscriptions_parentid` filter. Child orders created by `check_subs_status.php:523-547` inherit `subscriptions_type=2, dripfeed=1`, so every child order is listed as its own "subscription" with working Pause/Cancel buttons. |
| C2 | High | `temp/client/Perfect/subscriptions.twig:226-242, 304-318` | **Active** subscriptions can only be paused; Cancel is shown only when `paused`. Backend `stop` accepts active, UI never offers it. |
| C3 | Med | twig `:69-137`, `int/scriptFunc/controller.php:614` | Badge `if` compares *translated* `lang[...]` text to the *hard-coded English* `status_name`. Any non-English language shows **no badge**. Status `limit` (returned as "In Progress") matches nothing → no badge, and it has no filter tab. |
| C4 | Med | `index.php:1258` | `status` passed to Twig is raw `$route[1]` (`""` on the default page). "All" tab is never highlighted; pagination links become `subscriptions//2`. |
| C5 | Med | `subscriptions.php:94-101` | Provider cancel: a `null` response (network failure) or non-JSON is treated as success → local status becomes `canceled` while provider keeps delivering. |
| C6 | Med | `subscriptions.php:47,66,107` | `UPDATE ... WHERE order_id=:id` has no `AND subscriptions_status=<expected>`; race with cron/admin. |
| C7 | Low | `subscriptions.php:34-39,57-62,76-81` | Action queries lack `subscriptions_type=2` and parent check → client can POST pause/cancel for own child orders. |
| C8 | Low | `subscriptions.php:54,73,115` | After an action the redirect goes to `subscriptions` (filter and page lost). |
| C9 | Low | `subscriptions.php:186-190` | `strtotime(null)` → 1970 date; comparison with `"01.01.1970 00:00"` only works when PHP timezone is UTC. `last_check` zero-date shows 1970. Expiry is a DATE column but is shown with `H:i`. |
| C10 | Low | `subscriptions.php:136-140`, `index.php:1083,1240` | `LIKE` wildcards `%`/`_` unescaped; `?search[]=x` gives array-to-string warning; `search` is `urldecode`d twice (breaks `+`, `%`); pagination `?search=` not URL-encoded; cannot search by target username. |
| C11 | Low | `core/language/en.php:215`, `subscriptions.php:50` | Button text "Stop" actually pauses; log text says "stopped". |
| C12 | Low | `subscriptions.php:182-213`, twig `:193,297` | `$o` array not reset per loop; dead `current_count` assignment; delay shown as bare number without unit. |
| C13 | Low | twig `:228,234,238,305,310,314` | `confirm('{{ text }}')` breaks if translation contains `'`. |
| C14 | Info | design | Client pause is local only. For "Subscription reselling" services the provider keeps delivering while the panel stops polling/billing (financial exposure). Decision in Part C. |

### Admin `/admin/subscriptions`

| ID | Sev | Where | Problem |
|----|-----|-------|---------|
| A0 | **Critical** | `core/temp/admin/subscriptions.php:313-541` | Per-row action `<form>`s (pause/complete/activate/cancel/force-refetch) are **nested inside** `<form id="changebulkForm">`. Browsers discard nested `<form>` tags, so `#form-pause-N` etc. do not exist; row actions (Stop, Complete, Activate, Cancel, Force Refetch) do nothing/throw. |
| A1 | **Critical** | template `:570-608`, `assets/js/admin/script.js:124,981-991` | Bulk actions broken: the page's own `#confirmChange` modal has no `#confirmYes`; "Yes" submits `#confirmForm` (action `""`, only csrf) instead of `#changebulkForm`. |
| A2 | High | `module/admin/subscriptions.php:109,244` | Count query has no join to `clients`, list query uses `INNER JOIN clients` → pagination totals wrong and subscriptions of deleted users invisible. |
| A3 | High | `:572-586` | Admin cancel sends provider param `order` (standard API uses `orders`), ignores response body, treats any HTTP 2xx as "Provider subscription canceled". |
| A4 | High | `:420-437`, `cron/check_subs_status.php:655-656` | Admin "Stop" sends provider action `pause` (not in the standard API, and client side deliberately does not). "Activate" never resumes provider; `check_subs_status` mirrors remote `paused` back into local status → Activate flips back to paused. |
| A5 | High | `:987-1013` | Force-refetch forces `subscriptions_status='active'` for **any** status (revives canceled/completed/expired/paused) and writes `order_detail=NULL` into a `NOT NULL` column (`db/schema.sql:511`) → SQL error under strict mode for local services. |
| A6 | High | `:350-379, 395-605` | No transition rules (bulk can set completed→active, canceled→expired, etc.). Success message counts executed statements, not changed rows; single handlers say "paused/canceled" even when 0 rows changed (missing order, or status `limit`). |
| A7 | High | `:106-107,398,...`, `orderStatu():294`, `cron/check_subs_status.php:671` | Status `limit` is set by cron for **unpaid deliveries (insufficient balance)** but admin labels it "Timed Package", excludes it from every action (`!= 'limit'`), and `check_subs_status.php:137` never polls `limit` rows again, so reselling subs in `limit` can never complete. |
| A8 | Med | `cron/local_auto_orders.php:1786,1805,1908` | `subscriptions_expiry` is a DATE; comparison `< NOW()` expires the subscription at **00:00 of the end date**, i.e. the chosen end day is not served. |
| A9 | Med | `module/admin/subscriptions.php:58-62` | `is_numeric(route(2))` accepts `-5`, `1e3`, `1.5` → negative/garbage `LIMIT` → SQL error 500. |
| A10 | Med | `:36-51`, template `:164,167` | `unset($_SESSION["client"])` wipes the whole key (collides with other uses); flash text printed without escaping. |
| A11 | Med | `:80-292` vs `:311+` | List/count queries execute **before** POST/diagnostic handlers (wasted work on every action); `$_POST['csrf_token']` or `$_POST['id']` sent as an array → `TypeError` in `hash_equals`/`explode`. |
| A12 | Med | `:706,721` | Diagnostic reads `core/module/debug_*.log`; crons write to `<root>/logs/debug_cron_subscriptions.log` and `<root>/logs/debug_cron_subs_status.log`. Also `file()` loads whole log into memory. `order-check` accepts unlimited ids. |
| A13 | Low | template `:610-650`, `ajax_handlers/subscriptions_expiry.php` | Duplicate `#subsDiv` (template + `temp/admin/footer.php:32`); ajax result is discarded; ajax input has `required` though text says "leave empty to remove"; empty expiry stored as sentinel `1970-01-01`; `set_expiry` has no parent filter; ajax handler does not check `subscriptions_type`. Past dates accepted (instantly expires). |
| A14 | Low | `:106,128,158,180` | Status filter is ignored for the `processing` tab combined with search, and for `?subscription=`/`?dripfeed=` links; `$status` concatenated into SQL (whitelisted, but fragile); `urldecode` applied to already-decoded GET. |
| A15 | Low | template `:461-466,470-473` | `+ $site_timezone_offset` is added to dates although `int/config.php:163` and `int/int.php:204` already align PHP and MySQL time zones → double shift when setting ≠ 0. |
| A16 | Low | template `:259-270,348` | "Stopped" wording vs client "Paused"; bulk menu empty on `limit`/`processing` tabs; "Updated" turns red for completed/canceled rows. |
| A17 | Low | `:244` | `SELECT *` over orders+clients+services: duplicate column names overwrite each other. |

---

## Part B — Improvement Suggestions (not all implemented)

Implemented in this plan: shared transition/provider helper, fixed bulk and row actions, return-to-same-page, status counts text, searches by target username.
Not implemented (recommend next): (1) admin audit trail table for status changes (who/when/from/to); (2) per-status counts on tabs; (3) CSV export; (4) created-date range filter and sort; (5) drawer showing the `subscription_logs` post list per subscription; (6) notify client by email when status becomes `limit`/`expired`; (7) client "extend end date" action; (8) rate-limit client actions; (9) auto-expire `paused` subs after N days.

## Part C — Decisions Locked In (do not change)

- **Pause = provider `cancel` + local `paused`; Resume = fresh provider order** (for "Subscription reselling" services with a non-zero `api_orderid`). Pause is fail-closed for everyone (client and admin): if the provider cancel fails, status stays unchanged. On Resume the helper sets `api_orderid=0, order_detail='cronpending', order_error='-', last_error=0` so `api_subscriptions.php` submits a new provider order. Non-reselling (local) services: pause/resume stay local-only. Provider `pause` is never called. Risk C14 is solved by this.
- **Cancel** calls provider `cancel` with param `orders` and validates the JSON response. Client: fail-closed (local status unchanged on provider failure). Admin: fail-open with an explicit warning (local cancel still happens), so an admin can always cancel.
- **Transition matrix** (single source of truth, Step 1):
  `active → paused|completed|canceled`; `paused → active|completed|canceled`; `limit → active|paused|completed|canceled`; `expired → active`; `canceled → active` (only if not a provider-created subscription); `completed → (none)`.
- `limit` is displayed as **"Low Balance"** (admin) / **"Awaiting balance"** (client).
- Expiry date is **inclusive**: a subscription is served through its end date; cron expires it when `subscriptions_expiry < CURDATE()`.
- "No end date" is stored as **NULL** (old `1970-01-01` still read as "none").

---

## Part D — Implementation Steps

### Step 0 — Baseline

- Run: `php -l core/module/client/subscriptions.php core/module/admin/subscriptions.php core/temp/admin/subscriptions.php core/module/admin/ajax_handlers/subscriptions_expiry.php` (one file per command).
- Run: `git status --short > scratch_before.txt` (do not commit the file; delete at Step 12).
- **Verification:** all `php -l` print `No syntax errors detected`.

---

### Step 1 — Create shared helper

**File: `core/lib/subscription_actions.php` (NEW)**
Current State: does not exist.
Context: PDO `$conn`; no other imports. Functions are guarded by `function_exists` so the file can be `require_once`d from multiple controllers.

Action: create the file with exactly this content:

```php
<?php
/**
 * Shared subscription status rules + provider cancel call.
 * Used by: core/module/client/subscriptions.php, core/lib/admin_subscriptions_actions.php
 */

if (!function_exists('subs_allowed_transitions')) {

    function subs_allowed_transitions(): array
    {
        return [
            'active'    => ['paused', 'completed', 'canceled'],
            'paused'    => ['active', 'completed', 'canceled'],
            'limit'     => ['active', 'paused', 'completed', 'canceled'],
            'expired'   => ['active'],
            'canceled'  => ['active'],
            'completed' => [],
        ];
    }

    function subs_can_transition(string $from, string $to): bool
    {
        $map = subs_allowed_transitions();
        return isset($map[$from]) && in_array($to, $map[$from], true);
    }

    function subs_status_label(string $status): string
    {
        $labels = [
            'active'    => 'Active',
            'paused'    => 'Paused',
            'completed' => 'Completed',
            'canceled'  => 'Canceled',
            'expired'   => 'Expired',
            'limit'     => 'Low Balance',
            'processing' => 'Processing',
        ];
        return $labels[$status] ?? ucfirst($status);
    }

    /**
     * Calls provider "cancel" (standard SMM API v2: action=cancel, orders=<id>).
     * Returns ['ok'=>bool, 'called'=>bool, 'msg'=>string].
     */
    function subs_provider_cancel(array $row): array
    {
        $isReselling = (($row['api_servicetype'] ?? '') === 'Subscription reselling');
        $apiOrderId  = (int) ($row['api_orderid'] ?? 0);
        if (!$isReselling || $apiOrderId === 0) {
            return ['ok' => true, 'called' => false, 'msg' => ''];
        }
        if (empty($row['api_url']) || empty($row['api_key'])) {
            return ['ok' => false, 'called' => false, 'msg' => 'Provider credentials are missing.'];
        }

        $ch = curl_init($row['api_url']);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'key'    => $row['api_key'],
                'action' => 'cancel',
                'orders' => $apiOrderId,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider unreachable (' . $err . ').'];
        }
        if ($http < 200 || $http >= 300) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider returned HTTP ' . $http . '.'];
        }
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider returned an unreadable response.'];
        }
        // Accepted error shapes: {"error":"..."} | [{"order":1,"cancel":{"error":"..."}}] | [{"error":"..."}]
        $errText = null;
        if (!empty($json['error'])) {
            $errText = $json['error'];
        } else {
            foreach ($json as $item) {
                if (!is_array($item)) { continue; }
                if (!empty($item['error'])) { $errText = $item['error']; break; }
                if (isset($item['cancel']) && is_array($item['cancel']) && !empty($item['cancel']['error'])) {
                    $errText = $item['cancel']['error'];
                    break;
                }
            }
        }
        if ($errText !== null) {
            return ['ok' => false, 'called' => true, 'msg' => 'Provider error: ' . (is_scalar($errText) ? (string) $errText : 'unknown')];
        }
        return ['ok' => true, 'called' => true, 'msg' => ''];
    }

    /**
     * Atomic, rule-checked status change for a PARENT subscription.
     *
     * @param int|null $clientId   non-null = restrict to this client (client area)
     * @param bool     $forceLocal true = cancel locally even if the provider call fails (admin)
     * @param array    $onlyFrom   non-empty = current status must be in this list
     * @return array ['ok'=>bool, 'msg'=>string]
     */
    function subs_change_status(PDO $conn, int $id, string $to, ?int $clientId = null, bool $forceLocal = false, array $onlyFrom = []): array
    {
        $sql = "SELECT o.order_id, o.client_id, o.subscriptions_status, o.api_orderid, o.subscriptions_expiry,
                       s.api_servicetype, sa.api_url, sa.api_key
                FROM orders o
                LEFT JOIN services s ON s.service_id = o.service_id
                LEFT JOIN service_api sa ON sa.id = s.service_api
                WHERE o.order_id = :id
                  AND o.subscriptions_type = '2'
                  AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)";
        $params = ['id' => $id];
        if ($clientId !== null) {
            $sql .= " AND o.client_id = :cid";
            $params['cid'] = $clientId;
        }
        $st = $conn->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' not found.'];
        }

        $from = (string) $row['subscriptions_status'];
        if ($from === $to) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' is already ' . subs_status_label($to) . '.'];
        }
        if ($onlyFrom && !in_array($from, $onlyFrom, true)) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' cannot be changed from ' . subs_status_label($from) . '.'];
        }
        if (!subs_can_transition($from, $to)) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ': ' . subs_status_label($from) . ' → ' . subs_status_label($to) . ' is not allowed.'];
        }

        $isReselling = (($row['api_servicetype'] ?? '') === 'Subscription reselling');
        $hasProviderId = ((int) $row['api_orderid']) !== 0;

        if ($to === 'active' && $from === 'canceled' && $isReselling && $hasProviderId) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' was canceled at the provider and cannot be re-activated. Create a new order.'];
        }
        if ($to === 'active' && $from === 'expired') {
            $exp = (string) ($row['subscriptions_expiry'] ?? '');
            $hasExpiry = ($exp !== '' && strpos($exp, '0000-00-00') !== 0 && strpos($exp, '1970-01-01') !== 0);
            if ($hasExpiry && strtotime($exp) < strtotime('today')) {
                return ['ok' => false, 'msg' => 'Subscription #' . $id . ' is expired. Set a new end date (or clear it) first.'];
            }
        }

        $note = '';
        // Cancel AND Pause both stop the provider order (provider has no pause action).
        // Only an explicit forceLocal on CANCEL may bypass a provider failure; pause never may.
        if ($to === 'canceled' || $to === 'paused') {
            $r = subs_provider_cancel($row);
            if (!$r['ok']) {
                if (!($forceLocal && $to === 'canceled')) {
                    return ['ok' => false, 'msg' => 'Provider stop failed: ' . $r['msg'] . ' Nothing was changed.'];
                }
                $note = ' WARNING: provider cancel failed (' . $r['msg'] . ') — canceled locally only.';
            } elseif ($r['called']) {
                $note = ($to === 'paused') ? ' Provider order stopped; a new one is placed on resume.' : ' Provider subscription canceled.';
            }
        }

        // Resume of a provider-backed sub: detach the dead provider order so the cron submits a fresh one.
        $resubmit = ($to === 'active' && $from === 'paused' && $isReselling && $hasProviderId);
        $sql = "UPDATE orders SET subscriptions_status = :to";
        if ($resubmit) {
            $sql .= ", api_orderid = 0, order_detail = 'cronpending', order_error = '-', order_extras = '', last_error = 0,
                       last_check = DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
            $note = ' A new provider order will be placed on the next cron run.';
        }
        $sql .= " WHERE order_id = :id AND subscriptions_status = :from AND subscriptions_type = '2'";
        $u = $conn->prepare($sql);
        $u->execute(['to' => $to, 'id' => $id, 'from' => $from]);
        if ($u->rowCount() === 0) {
            return ['ok' => false, 'msg' => 'Subscription #' . $id . ' was changed by another process. Reload and retry.'];
        }
        return ['ok' => true, 'msg' => $note];
    }
}
```

- **Verification:** `php -l core/lib/subscription_actions.php` passes. Then run
  `php -r "require 'core/lib/subscription_actions.php'; var_dump(subs_can_transition('active','paused'), subs_can_transition('completed','active'), subs_can_transition('limit','canceled'));"`
  Expected output: `bool(true) bool(false) bool(true)`.

---

### Step 2 — Client controller

**File: `core/module/client/subscriptions.php`**
Current State: 213 lines; actions block 22-118, list logic 120-213.
Context needed: `$conn`, `$user`, `$languageArray`, `$_SESSION["data"]` (client flash), `client_report` table (columns `client_id, action, report_ip, report_date`), `GetIP()`, `subscriptionstatutoTR()` (`int/scriptFunc/controller.php:614`). Apply edits **bottom-to-top**.

**Edit 2.1 — status mapping, dates, delay, array reset (replace lines 180-213).**
Find: the block starting `  $ordersList = [];` through the final `  }` closing the `foreach` (ends with `array_push($ordersList, $o);` + `  }`).
Replace with:

```php
  $fmtDateTime = function ($v) {
      $v = (string) $v;
      if ($v === '' || strpos($v, '0000-00-00') === 0 || strpos($v, '1970-01-01') === 0) { return ''; }
      $ts = strtotime($v);
      return $ts ? date("d.m.Y H:i", $ts) : '';
  };
  $fmtDate = function ($v) {
      $v = (string) $v;
      if ($v === '' || strpos($v, '0000-00-00') === 0 || strpos($v, '1970-01-01') === 0) { return ''; }
      $ts = strtotime($v);
      return $ts ? date("d.m.Y", $ts) : '';
  };

  $ordersList = [];
  foreach ($orders as $order) {
      $o = [];
      $o["id"] = $order["order_id"];
      $o["date"] = $fmtDateTime($order["order_create"]);
      $o["date_iso"] = date("Y-m-d H:i:s", strtotime($order["order_create"]));
      $o["date_created"] = $o["date"];
      $o["date_updated"] = $fmtDateTime($order["last_check"]);
      $o["date_expiry"] = $fmtDate($order["subscriptions_expiry"]);
      $o["link"] = $order["order_url"];
      $o["service"] = $order["service_name"];
      $o["posts"] = $order["subscriptions_posts"];
      $o["old_posts"] = $order["subscriptions_old_posts"];

      $logCounts = $logCountsByOrder[(int) $order['order_id']] ?? [];
      $o["count_old"] = (int)($logCounts['old_count'] ?? 0);
      $o["count_new"] = (int)($logCounts['new_count'] ?? 0);
      $o["current_count"] = (int)($logCounts['total'] ?? 0);
      $o["quantity_min"] = $order["subscriptions_min"];
      $o["quantity_max"] = $order["subscriptions_max"];

      $delayMin = round(((int) $order["subscriptions_delay"]) / 60, 2);
      $o["delay"] = ($delayMin == 0)
          ? ($languageArray["subscriptions.nodelay"] ?? "No delay")
          : $delayMin . " " . ($languageArray["subscriptions.minutes"] ?? "min");

      $o["status"] = $order["subscriptions_status"];
      $o["status_name"] = $languageArray["subscriptions.status." . $order["subscriptions_status"]]
          ?? subscriptionstatutoTR($order["subscriptions_status"]);
      array_push($ordersList, $o);
  }
```

**Edit 2.2 — search, parent filter, status list (replace lines 120-140).**
Find: from `  $status_list = ["all", "active", "completed", "canceled", "paused", "expired"];` through the closing `  endif;` of the `if (!empty($_GET["search"])):` block.
Replace with:

```php
  $status_list = ["all", "active", "completed", "canceled", "paused", "expired", "limit"];
  $search_statu = route(1);
  if (!route(1) || !in_array($search_statu, $status_list, true)):
      $search_statu = "all";
  endif;

  $page = (route(2) && ctype_digit((string) route(2)) && (int) route(2) >= 1) ? (int) route(2) : 1;

  $search_where = " && orders.client_id=:c_id && orders.dripfeed=:dripfeed && orders.subscriptions_type=:subs && (orders.subscriptions_parentid = 0 || orders.subscriptions_parentid IS NULL) ";
  $search_params = ["c_id" => $user["client_id"], "dripfeed" => 1, "subs" => 2];

  if ($search_statu != "all"):
      $search_where .= " && orders.subscriptions_status=:status ";
      $search_params["status"] = $search_statu;
  endif;

  $searchRaw = (isset($_GET["search"]) && is_string($_GET["search"])) ? mb_substr(trim($_GET["search"]), 0, 100) : "";
  if ($searchRaw !== ""):
      $like = "%" . addcslashes($searchRaw, "\\%_") . "%";
      $search_where .= " && ( orders.order_url LIKE :search || orders.order_id LIKE :search_id || orders.subscriptions_username LIKE :search_user ) ";
      $search_params["search"] = $like;
      $search_params["search_id"] = $like;
      $search_params["search_user"] = $like;
  endif;
```

**Edit 2.3 — replace the whole actions block (lines 22-118).**
Find: starts `    // --- State-changing actions: require POST + CSRF ---` and ends with the `    endif;` on line 118 (the `endif;` that closes `if (route(1) == "pause" || ...)`).
Replace with:

```php
    // --- State-changing actions: POST + CSRF + shared transition rules ---
    $subs_back = 'subscriptions';
    if (isset($_POST['return_to']) && is_string($_POST['return_to'])
        && preg_match('#^subscriptions(/(all|active|paused|completed|expired|canceled|limit)(/[0-9]{1,6})?)?$#', $_POST['return_to'])) {
        $subs_back = $_POST['return_to'];
    }

    if (in_array(route(1), ["pause", "resume", "stop"], true)):
        $csrfPosted = (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) ? $_POST['csrf_token'] : '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrfPosted)) {
            Header("Location:" . site_url($subs_back));
            exit();
        }
        require_once PATH . '/core/lib/subscription_actions.php';

        $subs_actions = [
            "pause"  => ["to" => "paused",   "from" => ["active"],                    "ok" => "Subscription paused successfully.",   "log" => "Subscription is paused #"],
            "resume" => ["to" => "active",   "from" => ["paused"],                    "ok" => "Subscription resumed successfully.",  "log" => "Subscription is activated #"],
            "stop"   => ["to" => "canceled", "from" => ["active", "paused", "limit"], "ok" => "Subscription canceled successfully.", "log" => "Subscription is canceled #"],
        ];
        $cfg = $subs_actions[route(1)];
        $order_id = (int) route(2);
        $res = subs_change_status($conn, $order_id, $cfg["to"], (int) $user["client_id"], false, $cfg["from"]);

        if ($res["ok"]) {
            $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
            $insert->execute(array("c_id" => $user["client_id"], "action" => $cfg["log"] . $order_id, "ip" => GetIP(), "date" => date("Y-m-d H:i:s")));
            $_SESSION["data"]["success"] = 1;
            $_SESSION["data"]["successText"] = $cfg["ok"];
        } else {
            $_SESSION["data"]["error"] = 1;
            $_SESSION["data"]["errorText"] = $res["msg"];
        }
        Header("Location:" . site_url($subs_back));
        exit();
    endif;
```

- **Verification:** `php -l core/module/client/subscriptions.php` passes; `grep -n "subscriptions_parentid" core/module/client/subscriptions.php` shows the new line in `$search_where`; `grep -c "new SmmApi" core/module/client/subscriptions.php` prints `0`.

---

### Step 3 — Client language strings

**File: `core/language/en.php`**
Current State: line 215 `"subscriptions.button.pause" => "Stop",`.
Action (two edits, bottom-to-top):

1. Find `    "subscriptions.button.cancel" => "Cancel",` and replace with:
```php
    "subscriptions.button.cancel" => "Cancel",
    "subscriptions.status.limit" => "Awaiting balance",
    "subscriptions.minutes" => "min",
    "subscriptions.nodelay" => "No delay",
    "subscriptions.confirm.pause" => "Pause this subscription?",
    "subscriptions.confirm.resume" => "Resume this subscription?",
    "subscriptions.confirm.cancel" => "Cancel this subscription? This cannot be undone.",
```
   (Before inserting, run `grep -n "subscriptions.confirm\|subscriptions.status.limit" core/language/en.php`; if a key already exists, do not duplicate it.)
2. Find `"subscriptions.button.pause" => "Stop",` replace with `"subscriptions.button.pause" => "Pause",`.

- **Verification:** `php -l core/language/en.php`; `grep -c "subscriptions.status.limit" core/language/en.php` prints `1`.

---

### Step 4 — Client Twig template

**File: `core/temp/client/Perfect/subscriptions.twig`**
Current State: 384 lines. Variables available: `orders`, `status` (raw route, see C4), `search`, `pagination`, `csrf_token`, `lang`.
Apply in this order.

**Edit 4.1 — pagination links (position independent; replace all).**
- Find (3 occurrences) `subscriptions/{{ status }}/` → replace with `subscriptions/{{ cur_status }}/`.
- Find (3 occurrences) `{% if search %}?search={{ search }}{% endif %}` → replace with `{% if search %}?search={{ search|url_encode }}{% endif %}`.

**Edit 4.2 — table actions (lines 304-318).** Find the `<div class="table-actions">` … `</div>` block's inner content `{% if order['status'] == 'active' %}` … `{% endif %}` (lines 304-318). Replace the inner content with:

```twig
                  {% if order['status'] == 'active' or order['status'] == 'paused' %}
                    {% if order['status'] == 'active' %}
                    <form method="post" action="subscriptions/pause/{{ order['id'] }}" onsubmit="return confirm('{{ lang['subscriptions.confirm.pause']|default('Pause this subscription?')|e('js') }}')">
                      <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                      <input type="hidden" name="return_to" value="{{ return_to }}">
                      <button type="submit" class="table-action">{{ lang['subscriptions.button.pause'] }}</button>
                    </form>
                    {% else %}
                    <form method="post" action="subscriptions/resume/{{ order['id'] }}" onsubmit="return confirm('{{ lang['subscriptions.confirm.resume']|default('Resume this subscription?')|e('js') }}')">
                      <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                      <input type="hidden" name="return_to" value="{{ return_to }}">
                      <button type="submit" class="table-action">{{ lang['subscriptions.button.unpause'] }}</button>
                    </form>
                    {% endif %}
                  {% endif %}
                  {% if order['status'] in ['active', 'paused', 'limit'] %}
                    <form method="post" action="subscriptions/stop/{{ order['id'] }}" onsubmit="return confirm('{{ lang['subscriptions.confirm.cancel']|default('Cancel this subscription? This cannot be undone.')|e('js') }}')">
                      <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                      <input type="hidden" name="return_to" value="{{ return_to }}">
                      <button type="submit" class="table-action">{{ lang['subscriptions.button.cancel'] }}</button>
                    </form>
                  {% endif %}
```

**Edit 4.3 — card actions (lines 226-243, the content of `<span data-bld-node="subscriptions.action-buttons" class="order-actions">`).** Replace the inner content (lines 227-242) with the same structure as Edit 4.2 but with the card classes:
- pause button: `<button type="submit" class="op-stats op-stats-btn me-2" style="border:none;cursor:pointer"><i class="ri-restart-line me-2"></i> <span>{{ lang['subscriptions.button.pause'] }}</span></button>`
- resume button: `<button type="submit" class="btn btn-xs btn-default" style="border:none;cursor:pointer">{{ lang['subscriptions.button.unpause'] }}</button>`
- cancel button: `<button type="submit" class="btn btn-xs btn-default" style="border:none;cursor:pointer">{{ lang['subscriptions.button.cancel'] }}</button>`
- every `<form>` keeps `style="display:inline"`, has the `csrf_token` and `return_to` hidden inputs and the `|e('js')` confirm text exactly as in Edit 4.2. Cancel form is rendered when `order['status'] in ['active','paused','limit']`.

**Edit 4.4 — status badge (lines 123-137).** Replace the five `{% if order['status_name'] == ... %}` blocks inside `<div class="col-lg-auto">` with:
```twig
                      <div class="op-stats {{ badge_map[order['status']]|default('info') }}">{{ order['status_name'] }}</div>
```

**Edit 4.5 — ID badge (lines 69-93).** Replace the five `{% if order['status_name'] == ... %}` blocks inside the first `<div class="col-lg-auto col-md-auto mb-3 mb-lg-0">` with:
```twig
                <div class="op-stats op-stats-sm {{ badge_map[order['status']]|default('info') }}">
                  ID {{ order['id'] }}
                </div>
```

**Edit 4.6 — filter tab "All" and add "limit" tab.**
- Find `{% if 'all' == status %}active{% endif %}` … replace `status` with `cur_status` in all six `class="filter-tab {% if '<x>' == status %}active{% endif %}"` occurrences (`'all'`, `'active'`, `'paused'`, `'completed'`, `'expired'`, `'canceled'`).
- After the `canceled` `<a>` (line 38) add:
```twig
                                        <a href="subscriptions/limit" class="filter-tab {% if 'limit' == cur_status %}active{% endif %}">
                                            <i class="ri-wallet-line"></i>
                                            <span>{{ lang['subscriptions.status.limit']|default('Awaiting balance') }}</span>
                                        </a>
```

**Edit 4.7 — define variables (insert after line 1 `{% include 'header.twig' %}`).**
```twig
{% set cur_status = (status in ['active', 'paused', 'completed', 'expired', 'canceled', 'limit']) ? status : 'all' %}
{% set badge_map = {'active': 'warning', 'paused': 'info', 'completed': 'primary', 'expired': 'primary', 'canceled': 'danger', 'limit': 'info'} %}
{% set return_to = 'subscriptions/' ~ cur_status ~ '/' ~ (pagination['current']|default(1)) %}
```

- **Verification:** Open `http://localhost:<port>/subscriptions` logged in as a client having subscriptions. (a) "All" tab highlighted; (b) page 2 link is `subscriptions/all/2`; (c) an `active` row shows **Pause** and **Cancel**; a `paused` row shows **Unpause** and **Cancel**; (d) Pause then check you land on the same filter/page with a success message; (e) `grep -n "status_name ==" core/temp/client/Perfect/subscriptions.twig` returns nothing.

---

### Step 5 — Stop double URL-decoding of `search`

**File: `index.php`**
Current State: lines 1083 and 1240 contain `"search" => urldecode($_GET["search"] ?? ""),`.
Action: Find (both occurrences) `"search" => urldecode($_GET["search"] ?? ""),` and replace each with
`"search" => (isset($_GET["search"]) && is_string($_GET["search"])) ? $_GET["search"] : "",`
(`$_GET` is already decoded by PHP; Twig auto-escapes output.)
- **Verification:** `php -l index.php`; visiting `/subscriptions?search=a%2Bb` shows `a+b` in the search box (not `a b`).

---

### Step 6 — Admin actions library (NEW) + log-tail helper

**File: `core/lib/admin_subscriptions_actions.php` (NEW)**
Current State: does not exist. Included from `core/module/admin/subscriptions.php` (Step 7) **before** any list query, in controller scope: variables `$conn`, `$user`, `$_SESSION`.

**6.1 — Create the file.** First extract the diagnostic code verbatim:

```
sed -n '660,945p' core/module/admin/subscriptions.php > scratch_diag.txt
```
(That range is the `// --- DIAGNOSTIC ENDPOINT` block through the `endif;` of `order-check`.) Then create `core/lib/admin_subscriptions_actions.php` with this header, then paste `scratch_diag.txt` contents **at the marker `/*__DIAG__*/`**, then the footer:

```php
<?php
/**
 * Admin subscriptions: POST actions + text diagnostics. Included by core/module/admin/subscriptions.php.
 * Scope vars: $conn (PDO), $user (array), route(). Every branch ends with exit().
 */
require_once PATH . '/core/lib/subscription_actions.php';

if (!function_exists('subs_admin_flash')) {
    function subs_admin_flash(bool $ok, string $text): void
    {
        $_SESSION['admin_flash']['subscriptions'] = $ok
            ? ['success' => true, 'successText' => $text]
            : ['error' => true, 'errorText' => $text];
    }
    function subs_admin_redirect(): void
    {
        $back = 'admin/subscriptions';
        if (isset($_POST['return_to']) && is_string($_POST['return_to'])
            && preg_match('#^admin/subscriptions(/[0-9]{1,6})?(/[a-z]+)?(\?[A-Za-z0-9_=&%.+\-]*)?$#', $_POST['return_to'])) {
            $back = $_POST['return_to'];
        }
        header('Location:' . site_url($back));
        exit();
    }
    function subs_tail_lines(string $file, int $maxBytes = 65536): array
    {
        $size = @filesize($file);
        if ($size === false || $size === 0) { return []; }
        $fh = @fopen($file, 'rb');
        if (!$fh) { return []; }
        if ($size > $maxBytes) { fseek($fh, -$maxBytes, SEEK_END); }
        $chunk = stream_get_contents($fh);
        fclose($fh);
        return preg_split('/\r\n|\r|\n/', (string) $chunk, -1, PREG_SPLIT_NO_EMPTY);
    }
}

$subsAccess = !empty($user['access']['subscriptions']);
if (!$subsAccess) { return; }

$subsAct = route(2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPosted = (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) ? $_POST['csrf_token'] : '';
    if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrfPosted)) {
        subs_admin_flash(false, 'Invalid security token. Please try again.');
        subs_admin_redirect();
    }

    // ---- single status change ----
    $singleMap = [
        'subscriptions_pause'    => 'paused',
        'subscriptions_complete' => 'completed',
        'subscriptions_active'   => 'active',
        'subscriptions_canceled' => 'canceled',
    ];
    if (isset($singleMap[$subsAct])) {
        $id = (int) route(3);
        $res = subs_change_status($conn, $id, $singleMap[$subsAct], null, $singleMap[$subsAct] === 'canceled');
        subs_admin_flash($res['ok'], $res['ok']
            ? 'Subscription #' . $id . ' is now ' . subs_status_label($singleMap[$subsAct]) . '.' . $res['msg']
            : $res['msg']);
        subs_admin_redirect();
    }

    // ---- bulk status change ----
    if ($subsAct === 'multi-action') {
        $bulk = (isset($_POST['bulkStatus']) && is_string($_POST['bulkStatus'])) ? $_POST['bulkStatus'] : '';
        if (!in_array($bulk, ['active', 'paused', 'completed', 'canceled'], true)) {
            subs_admin_flash(false, 'Invalid status value for bulk operation.');
            subs_admin_redirect();
        }
        $picked = (isset($_POST['order']) && is_array($_POST['order'])) ? $_POST['order'] : [];
        $ids = [];
        foreach ($picked as $oid => $flag) {
            if ((string) $flag === '1' && (int) $oid > 0) { $ids[(int) $oid] = true; }
        }
        $ids = array_slice(array_keys($ids), 0, 200);
        $okCount = 0;
        $skipped = [];
        foreach ($ids as $oid) {
            $res = subs_change_status($conn, $oid, $bulk, null, $bulk === 'canceled');
            if ($res['ok']) { $okCount++; } else { $skipped[] = $res['msg']; }
        }
        $text = 'Updated ' . $okCount . ' subscription(s) to ' . subs_status_label($bulk) . '.';
        if ($skipped) {
            $text .= ' Skipped ' . count($skipped) . ': ' . implode(' ', array_slice($skipped, 0, 5));
        }
        subs_admin_flash($okCount > 0 || !$skipped, $text);
        subs_admin_redirect();
    }

    // ---- set end date ----
    if ($subsAct === 'set_expiry') {
        $id  = (int) route(3);
        $raw = (isset($_POST['expiry']) && is_string($_POST['expiry'])) ? trim($_POST['expiry']) : '';
        $expiry = null; // NULL = no end date
        if ($raw !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $raw);
            if (!$d || $d->format('Y-m-d') !== $raw) {
                subs_admin_flash(false, 'Invalid date format. Use YYYY-MM-DD (e.g. 2026-12-31).');
                subs_admin_redirect();
            }
            if ($raw < date('Y-m-d')) {
                subs_admin_flash(false, 'End date must be today or later.');
                subs_admin_redirect();
            }
            $expiry = $raw;
        }
        $st = $conn->prepare("SELECT o.subscriptions_status, o.api_orderid, s.api_servicetype
                              FROM orders o LEFT JOIN services s ON s.service_id = o.service_id
                              WHERE o.order_id = :id AND o.subscriptions_type = '2'
                                AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)");
        $st->execute(['id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            subs_admin_flash(false, 'Subscription #' . $id . ' not found.');
            subs_admin_redirect();
        }
        $reviveExpired = ($row['subscriptions_status'] === 'expired')
            && !($row['api_servicetype'] === 'Subscription reselling' && (int) $row['api_orderid'] !== 0);
        $upd = $conn->prepare("UPDATE orders
                               SET subscriptions_expiry = :expiry,
                                   subscriptions_status = CASE WHEN :revive = 1 THEN 'active' ELSE subscriptions_status END
                               WHERE order_id = :id AND subscriptions_type = '2'
                                 AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)");
        $upd->bindValue(':expiry', $expiry, $expiry === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $upd->bindValue(':revive', $reviveExpired ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':id', $id, PDO::PARAM_INT);
        $upd->execute();
        subs_admin_flash(true, 'End date for #' . $id . ' ' . ($expiry === null ? 'removed.' : 'set to ' . $expiry . '.')
            . ($reviveExpired ? ' Subscription re-activated.' : ''));
        subs_admin_redirect();
    }

    // ---- force refetch (unstick) ----
    if ($subsAct === 'force-refetch') {
        $rawIds = (isset($_POST['id']) && is_string($_POST['id'])) ? $_POST['id'] : (string) route(3);
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)), function ($v) { return $v > 0; }))), 0, 100);
        $resetCount = 0;
        foreach ($ids as $sid) {
            $svc = $conn->prepare("SELECT s.api_servicetype, o.api_orderid, o.subscriptions_status
                                   FROM orders o JOIN services s ON s.service_id = o.service_id
                                   WHERE o.order_id = :id AND o.subscriptions_type = 2
                                     AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)");
            $svc->execute(['id' => $sid]);
            $r = $svc->fetch(PDO::FETCH_ASSOC);
            if (!$r || !in_array($r['subscriptions_status'], ['active', 'limit'], true)) { continue; } // never revive canceled/paused/completed/expired
            $isReselling = ($r['api_servicetype'] === 'Subscription reselling');
            $detail = ($isReselling && (int) $r['api_orderid'] === 0) ? 'cronpending' : ''; // column is NOT NULL
            $upd = $conn->prepare("UPDATE orders
                                   SET order_error = '-', order_detail = :detail, order_extras = '', last_error = 0,
                                       last_check = DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                                   WHERE order_id = :id AND subscriptions_type = 2
                                     AND subscriptions_status IN ('active','limit')
                                     AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)");
            $upd->execute(['id' => $sid, 'detail' => $detail]);
            $resetCount += $upd->rowCount();
        }
        subs_admin_flash(true, 'Force-refetched ' . $resetCount . ' order(s). They will be picked up on the next cron run.');
        subs_admin_redirect();
    }
}

/*__DIAG__*/
```

Footer (after the pasted diagnostics, end of file): nothing (no closing `?>`).

**6.2 — Edit the pasted diagnostics block** (use the pasted text, not the old file):
1. Find `$apiSubLog = __DIR__ . '/../client/cron/../../debug_cron_subscriptions.log';` → replace `$apiSubLog = PATH . '/logs/debug_cron_subscriptions.log';`
2. Find `$checkSubLog = __DIR__ . '/../client/cron/../../debug_cron_subs_status.log';` → replace `$checkSubLog = PATH . '/logs/debug_cron_subs_status.log';`
3. Find `$lines = file($apiSubLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);` → replace `$lines = subs_tail_lines($apiSubLog);`
4. Find `$lines2 = file($checkSubLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);` → replace `$lines2 = subs_tail_lines($checkSubLog);`
5. Find `(o.subscriptions_expiry IS NULL OR o.subscriptions_expiry > NOW() OR o.subscriptions_expiry = '1970-01-01')` → replace `(o.subscriptions_expiry IS NULL OR o.subscriptions_expiry >= CURDATE() OR o.subscriptions_expiry = '1970-01-01')`
6. In the `order-check` branch find `$ids = array_map("intval", explode(",", $_GET["ids"]));` → replace with:
```php
    $ids = array_slice(array_values(array_filter(array_map("intval", explode(",", (string) (is_string($_GET["ids"]) ? $_GET["ids"] : ""))), function ($v) { return $v > 0; })), 0, 50);
    if (!$ids) { echo "No valid ids.\n"; exit(); }
```
7. Directly after each `header("Content-Type: text/plain");` add `header("X-Content-Type-Options: nosniff");`.
8. Delete scratch file: `rm scratch_diag.txt`.

- **Verification:** `php -l core/lib/admin_subscriptions_actions.php`; `grep -c "debug_cron_subscriptions.log" core/lib/admin_subscriptions_actions.php` prints `1`; `grep -n "NOW() OR" core/lib/admin_subscriptions_actions.php` prints nothing; `grep -n "file(" core/lib/admin_subscriptions_actions.php` prints nothing.

---

### Step 7 — Admin controller

**File: `core/module/admin/subscriptions.php`**
Current State: 1025 lines. Context: `route(n)`, `$conn`, `$user`, `site_url()`, `admin_view()`; template reads `$orders, $paginationArr, $pageCount, $status, $search_word, $search_where, $search_link, $csrf_token, $success/$error/$successText/$errorText, $site_timezone_offset`.
Apply **bottom-to-top**.

**Edit 7.1 — delete old handlers (lines 311-1023).** Find the comment `// Handle individual and batch subscription status changes` (line 311) through the end of the force-refetch `endif;` (line 1023). Delete all of it. The file must then end with:
```php
require admin_view("subscriptions");
```
(The `orderStatu()` block at 294-309 stays; edit it in 7.2.)

**Edit 7.2 — status labels (lines 297-305).** Replace the `$statusMap` array body with:
```php
        $statusMap = [
            "limit" => "Low Balance",
            "active" => "Active",
            "completed" => "Completed",
            "paused" => "Paused",
            "canceled" => "Canceled",
            "processing" => "Processing",
            "expired" => "Expired",
        ];
```

**Edit 7.3 — count, pagination, list query (replace lines 230-247).** Find from `$to = 50;` through `$rawOrders = $orders->fetchAll(PDO::FETCH_ASSOC);`. Replace with:

```php
$to = 50;
$countStmt = $conn->prepare("SELECT COUNT(*) FROM orders LEFT JOIN clients ON clients.client_id = orders.client_id $search");
$countStmt->execute($search_params);
$count = (int) $countStmt->fetchColumn();
$pageCount = max(1, (int) ceil($count / $to));
if ($page > $pageCount):
    $page = $pageCount;
endif;
$where = ($page - 1) * $to;
$paginationArr = [
    "count" => $pageCount,
    "current" => $page,
    "next" => $page + 1,
    "previous" => $page - 1,
];
$returnTo = "admin/subscriptions/" . $page . "/" . $status . $search_link;

$queryStr = "SELECT orders.*, clients.username, services.service_name, services.service_package, services.api_servicetype
             FROM orders
             LEFT JOIN clients ON clients.client_id = orders.client_id
             LEFT JOIN services ON services.service_id = orders.service_id
             $search ORDER BY orders.order_id DESC LIMIT $where,$to ";
$orders = $conn->prepare($queryStr);
$orders->execute($search_params);
$rawOrders = $orders->fetchAll(PDO::FETCH_ASSOC);
```

**Edit 7.4 — page, status, search (replace lines 58-229).** Find from `if (route(2) && is_numeric(route(2))):` through the final `endif;` of the `elseif ($status == "all"):` branch (line 229). Replace with:

```php
$page = (route(2) !== null && ctype_digit((string) route(2)) && (int) route(2) >= 1 && (int) route(2) <= 1000000) ? (int) route(2) : 1;

$statusList = ["all", "active", "paused", "completed", "canceled", "expired", "limit", "processing"];
$status = (route(3) && in_array(route(3), $statusList, true)) ? route(3) : "all";

$baseWhere = [
    "orders.dripfeed='1'",
    "orders.subscriptions_type='2'",
    "(orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL)",
];
$search_params = [];
$search_link = "";
$searchType = (isset($_GET["search_type"]) && is_string($_GET["search_type"])) ? $_GET["search_type"] : "";
$searchRaw = (isset($_GET["search"]) && is_string($_GET["search"])) ? mb_substr(trim($_GET["search"]), 0, 100) : "";
$likeValue = function ($s) { return "%" . addcslashes($s, "\\%_") . "%"; };

if ($searchRaw !== "" && in_array($searchType, ["username", "subs_username", "order_id", "order_url"], true)):
    $search_where = $searchType;
    $search_word = $searchRaw;
    if ($searchType === "username"):
        $baseWhere[] = "orders.client_id IN (SELECT client_id FROM clients WHERE username LIKE :s_user)";
        $search_params["s_user"] = $likeValue($searchRaw);
    elseif ($searchType === "subs_username"):
        $baseWhere[] = "orders.subscriptions_username LIKE :s_subs";
        $search_params["s_subs"] = $likeValue($searchRaw);
    elseif ($searchType === "order_url"):
        $baseWhere[] = "orders.order_url LIKE :s_url";
        $search_params["s_url"] = $likeValue($searchRaw);
    else: // order_id, comma separated
        $rawIds = preg_split('/\s*,\s*/', $searchRaw, -1, PREG_SPLIT_NO_EMPTY);
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function ($v) { return $v > 0; })));
        $ids = array_slice($ids, 0, 100);
        if ($ids):
            $ph = [];
            foreach ($ids as $i => $v) {
                $ph[] = ":sid" . $i;
                $search_params["sid" . $i] = $v;
            }
            $baseWhere[] = "orders.order_id IN (" . implode(",", $ph) . ")";
        else:
            $baseWhere[] = "1=0";
        endif;
    endif;
    $search_link = "?search=" . rawurlencode($searchRaw) . "&search_type=" . rawurlencode($searchType);
elseif (!empty($_GET["subscription"]) && is_string($_GET["subscription"])):
    $baseWhere[] = "orders.order_id = :subs_id";
    $search_params["subs_id"] = (int) $_GET["subscription"];
    $search_link = "?subscription=" . (int) $_GET["subscription"];
elseif (!empty($_GET["dripfeed"]) && is_string($_GET["dripfeed"])):
    $baseWhere[] = "orders.dripfeed_id = :drip_id";
    $search_params["drip_id"] = (int) $_GET["dripfeed"];
    $search_link = "?dripfeed=" . (int) $_GET["dripfeed"];
endif;

if ($status === "processing"):
    $baseWhere[] = "orders.subscriptions_status='active'";
    $baseWhere[] = "orders.order_detail='cronprocessing'";
elseif ($status !== "all"):
    $baseWhere[] = "orders.subscriptions_status = :status";
    $search_params["status"] = $status;
endif;
$search = "WHERE " . implode(" AND ", $baseWhere) . " ";
```

**Edit 7.5 — early dispatch (insert after line 56 `$csrf_token = $_SESSION["csrf_token"];`).**
```php

// Handle POST actions + text diagnostics BEFORE any list query (each branch exits).
require_once PATH . '/core/lib/subscription_actions.php';
if (
    $_SERVER["REQUEST_METHOD"] === "POST" ||
    in_array(route(2), ["diagnostic", "order-check"], true)
):
    require PATH . '/core/lib/admin_subscriptions_actions.php';
endif;
```

**Edit 7.6 — flash namespace (replace lines 36-51).** Find `if (isset($_SESSION["client"]["data"])):` … `unset($_SESSION["client"]);` `endif;`. Replace with:
```php
if (isset($_SESSION["admin_flash"]["subscriptions"]) && is_array($_SESSION["admin_flash"]["subscriptions"])):
    $sessData = $_SESSION["admin_flash"]["subscriptions"];
    $success = !empty($sessData["success"]);
    $error = !empty($sessData["error"]);
    $successText = (string) ($sessData["successText"] ?? "");
    $errorText = (string) ($sessData["errorText"] ?? "");
    unset($_SESSION["admin_flash"]["subscriptions"]);
endif;
```

**Edit 7.7 — remove timezone offset (lines 22-33).** Delete the `try { ... } catch` block that sets `$site_timezone_offset` and replace with `$site_timezone_offset = 0; // PHP and MySQL zones are already aligned (int/config.php:163, int/int.php:204)`.

- **Verification:** `php -l core/module/admin/subscriptions.php`; `grep -c "INNER JOIN clients" core/module/admin/subscriptions.php` prints `0`; `grep -n "unset(\$_SESSION\[\"client\"\])" core/module/admin/subscriptions.php` prints nothing; `wc -l core/module/admin/subscriptions.php` is < 330.

---

### Step 8 — Admin template

**File: `core/temp/admin/subscriptions.php`**
Current State: 652 lines. Context: variables from Step 7 plus `$returnTo`; `subs_can_transition()` (helper loaded in Step 7.5 only on POST — so add `require_once` in Edit 8.0). `script.js` binds `.bulkorder`, `#checkAll`, `.selectOrder`; Bootstrap 3 modal + jQuery are loaded by `header.php`.
Apply **bottom-to-top**.

**Edit 8.1 — modals + scripts (replace lines 570-650).** Find from `<div class="modal modal-center fade" id="confirmChange"` through the end of the script that sets `$('#expiryForm')` action (line 650 `</script>`). **Keep** the `<script>` block that defines `updateBulkActions` (lines 634-643). Replace everything else with:

```php
<div class="modal modal-center fade" id="confirmChange" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" data-backdrop="static">
   <div class="modal-dialog modal-dialog-center" role="document">
      <div class="modal-content">
         <div class="modal-body text-center">
            <h4 id="confirmText">Do you approve the transaction?</h4>
            <div align="center">
               <form id="confirmForm" method="post" action="" style="display:inline;">
                 <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                 <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($returnTo ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                 <button type="submit" class="btn btn-primary">Yes</button>
               </form>
               <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
            </div>
         </div>
      </div>
   </div>
</div>
<script>
$('#confirmChange').on('show.bs.modal', function (e) {
    var $t = e.relatedTarget ? $(e.relatedTarget) : $();
    var url = $t.data('post') || '';
    $('#confirmForm').attr('action', url).data('mode', url ? 'row' : 'bulk');
    $('#confirmText').text($t.data('confirm') || 'Do you approve the transaction?');
});
$('#confirmForm').on('submit', function (ev) {
    if ($(this).data('mode') === 'bulk') {
        ev.preventDefault();
        if ($('.selectOrder:checked').length) {
            document.getElementById('changebulkForm').submit();
        } else {
            $('#confirmChange').modal('hide');
        }
    }
});
</script>
```
(The page's duplicate `#subsDiv` modal and its two scripts are removed; the footer's `#subsDiv` + `assets/js/admin/script.js handleSubsShow` load the end-date form via ajax.)

**Edit 8.2 — expiry cell (line 485).** Replace the whole `<td>…N/A…</td>` with:
```php
                 <td><?php $exp = (string) ($order["subscriptions_expiry"] ?? ""); if ($exp !== "" && strpos($exp, "0000-00-00") !== 0 && strpos($exp, "1970-01-01") !== 0): echo htmlspecialchars(date("Y-m-d", strtotime($exp)), ENT_QUOTES, 'UTF-8'); else: echo "N/A"; endif; ?></td>
```

**Edit 8.3 — actions column (lines 486-534).** Replace the whole `<td class="service-block__action">…</td>` with:

```php
                 <td class="service-block__action">
                   <?php $st = (string) ($order["subscriptions_status"] ?? ''); $oid = intval($order["order_id"]); ?>
                   <div class="dropdown pull-right">
                     <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
                     <ul class="dropdown-menu">
                       <?php if (in_array($st, ['active', 'limit'], true)): ?>
                         <li><a href="#" data-toggle="modal" data-target="#confirmChange"
                                data-post="<?= htmlspecialchars(site_url("admin/subscriptions/force-refetch/" . $oid), ENT_QUOTES, 'UTF-8') ?>"
                                data-confirm="Force refetch order #<?= $oid ?>?">Force Refetch</a></li>
                       <?php endif; ?>
                       <?php if (in_array($st, ['active', 'paused', 'limit', 'expired'], true)): ?>
                         <li><a href="#" data-toggle="modal" data-target="#subsDiv" data-action="subscriptions_expiry" data-subs="1" data-id="<?= $oid ?>">Set End Date</a></li>
                       <?php endif; ?>
                       <?php
                         $rowActions = [
                           'paused'    => ['subscriptions_pause',    'Pause'],
                           'completed' => ['subscriptions_complete', 'Complete'],
                           'active'    => ['subscriptions_active',   'Activate'],
                           'canceled'  => ['subscriptions_canceled', 'Cancel'],
                         ];
                         foreach ($rowActions as $toStatus => $def):
                           if (!subs_can_transition($st, $toStatus)) { continue; } ?>
                         <li><a href="#" data-toggle="modal" data-target="#confirmChange"
                                data-post="<?= htmlspecialchars(site_url("admin/subscriptions/" . $def[0] . "/" . $oid), ENT_QUOTES, 'UTF-8') ?>"
                                data-confirm="<?= htmlspecialchars($def[1] . ' subscription #' . $oid . '?', ENT_QUOTES, 'UTF-8') ?>"><?= $def[1] ?></a></li>
                       <?php endforeach; ?>
                     </ul>
                   </div>
                 </td>
```

**Edit 8.4 — last-updated cell colouring (lines 475-478).** Replace the `$ageMinutes`/`$checkClass` lines with:
```php
                     $ageMinutes = (time() - $lastCheckRaw) / 60;
                     $checkClass = '';
                     if (in_array(($order["subscriptions_status"] ?? ''), ['active', 'limit'], true)) {
                         if ($ageMinutes > 30) $checkClass = 'style="color:#e74c3c"';
                         elseif ($ageMinutes > 5) $checkClass = 'style="color:#f39c12"';
                     }
```

**Edit 8.5 — remove tz offset (lines 462-464 and 472-474).** Delete the two `if (isset($site_timezone_offset) …) { … += (int) $site_timezone_offset; }` blocks (the `$oc_timestamp` one and the `$lastCheck` one).

**Edit 8.6 — bulk menu (lines 346-359).** Replace the single `<li>…</li>` content with four always-visible links (backend validates each row and reports skipped ones):
```php
                      <li>
                        <a class="bulkorder" data-type="paused">Pause</a>
                        <a class="bulkorder" data-type="completed">Complete</a>
                        <a class="bulkorder" data-type="canceled">Cancel</a>
                        <a class="bulkorder" data-type="active">Activate</a>
                      </li>
```

**Edit 8.7 — tab labels (lines 264, 268).** Replace `"paused" => "Stopped",` with `"paused" => "Paused",` and `"limit" => "Timed Packages",` with `"limit" => "Low Balance",`.

**Edit 8.8 — escape flash (lines 164, 167).** Replace `<?php echo $successText; ?>` with `<?php echo htmlspecialchars($successText, ENT_QUOTES, 'UTF-8'); ?>` and `<?php echo $errorText; ?>` with `<?php echo htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8'); ?>`.

**Edit 8.9 — bulk form hidden input (line 540).** After `<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">` (inside `#changebulkForm`) add:
`<input type="hidden" name="return_to" value="<?php echo htmlspecialchars($returnTo ?? '', ENT_QUOTES, 'UTF-8'); ?>">`

**Edit 8.0 — load helper (insert after line 1 `<?php ob_start(); ?>`).** Add a new line: `<?php require_once PATH . '/core/lib/subscription_actions.php'; ?>`

- **Verification (browser, admin logged in):** (1) `php -l core/temp/admin/subscriptions.php`. (2) Open `/admin/subscriptions`; in DevTools run `document.querySelectorAll('form form').length` → `0`. (3) Row menu → Pause → confirm text shows the order id → Yes → green flash "is now Paused", same tab/page retained. (4) Tick 2 rows → Actions → Cancel → Yes → flash "Updated 2 subscription(s) to Canceled." (5) Cancel an already canceled row via bulk → flash contains "Skipped 1". (6) Set End Date: dialog shows existing date; submit empty → "removed". (7) A `limit` row shows Pause/Complete/Activate/Cancel and Force Refetch.

---

### Step 9 — Expiry ajax handler

**File: `core/module/admin/ajax_handlers/subscriptions_expiry.php`**
Current State: 57 lines; selects any order by id.
Action:
1. Find `$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");` → replace with
   `$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)");`
2. Find `if( ($row["subscriptions_expiry"] ?? "1970-01-01") != "1970-01-01" ):` → replace with
   `$expRaw = (string) ($row["subscriptions_expiry"] ?? ""); if( $expRaw !== "" && strpos($expRaw, "0000-00-00") !== 0 && strpos($expRaw, "1970-01-01") !== 0 ):`
3. Find ` name=\"expiry\" onclick=\"if(typeof this.showPicker === 'function') this.showPicker();\" required>` → replace with ` name=\"expiry\" min=\"" . date('Y-m-d') . "\" onclick=\"if(typeof this.showPicker === 'function') this.showPicker();\">`
4. Find `Leave empty to remove expiry date` → replace with `Leave empty to remove the end date. The subscription is served through the chosen day.`
5. Delete the unused line `$detail = json_decode($row["order_detail"] ?? '{}', true);`.
- **Verification:** `php -l` passes; open Set End Date on an expired row and save a future date → flash "Subscription re-activated." and row shows Active.

---

### Step 10 — Cron semantics

**File: `core/module/client/cron/local_auto_orders.php`**
Run `grep -n "subscriptions_expiry" core/module/client/cron/local_auto_orders.php` first. Then:
1. Line ~1786 find `subscriptions_expiry < NOW() AND subscriptions_expiry != '1970-01-01'` → replace `subscriptions_expiry < CURDATE() AND subscriptions_expiry != '1970-01-01'`.
2. Lines ~1805 and ~1908 find `o.subscriptions_expiry > NOW()` (2 occurrences) → replace `o.subscriptions_expiry >= CURDATE()`.

**File: `core/module/client/cron/check_subs_status.php`**
1. Line 137 find `      AND orders.subscriptions_status = 'active'` → replace `      AND orders.subscriptions_status IN ('active','limit')`.
   (Line 666 already keeps `paused` and otherwise returns `active`, so a `limit` row recovers to `active` when the provider is active and balance is sufficient, and stays/returns `limit` via the `$insufficientFlagged` branch at 670-672.)

- **Verification:** `php -l` on both files; `grep -n "CURDATE" core/module/client/cron/local_auto_orders.php` shows 3 lines; `grep -n "IN ('active','limit')" core/module/client/cron/check_subs_status.php` shows ≥1 line.

---

### Step 11 — Regression test

**File: `tests/subscriptions_audit_test.php` (NEW)** — same style as `tests/alerting_test.php` (`declare(strict_types=1); $root = dirname(__DIR__);` plus `pass()/fail()` counters, exit code 1 on failure). Required assertions:

1. `require $root.'/core/lib/subscription_actions.php';` then:
   - `subs_can_transition('active','paused') === true`
   - `subs_can_transition('completed','active') === false`
   - `subs_can_transition('limit','canceled') === true`
   - `subs_can_transition('expired','paused') === false`
   - `subs_status_label('limit') === 'Low Balance'`
   - `core/lib/subscription_actions.php` source contains `$to === 'canceled' || $to === 'paused'` and `api_orderid = 0`
2. Source-grep guards (`file_get_contents` + `str_contains`):
   - `core/module/client/subscriptions.php` contains `subscriptions_parentid` and does **not** contain `new SmmApi`.
   - `core/temp/client/Perfect/subscriptions.twig` does **not** contain `status_name ==`.
   - `core/temp/admin/subscriptions.php` does **not** contain `id="form-pause-` and does **not** contain `confirmFormHidden`.
   - `core/module/admin/subscriptions.php` does **not** contain `INNER JOIN clients` or `is_numeric(route(2))`.
   - `core/lib/admin_subscriptions_actions.php` contains `'orders' => $apiOrderId` **or** (check `core/lib/subscription_actions.php` for `'orders' => $apiOrderId`) and does **not** contain `"action" => "pause"`.
   - `core/lib/admin_subscriptions_actions.php` does **not** contain `order_detail = :detail` with `null` (assert it contains `'cronpending' : ''`).
- **Verification:** `php tests/subscriptions_audit_test.php` prints no failures and exits 0.

---

### Step 12 — Final checks & cleanup

1. Run `php -l` on every file touched: `core/lib/subscription_actions.php`, `core/lib/admin_subscriptions_actions.php`, `core/module/client/subscriptions.php`, `core/module/admin/subscriptions.php`, `core/temp/admin/subscriptions.php`, `core/module/admin/ajax_handlers/subscriptions_expiry.php`, `core/module/client/cron/local_auto_orders.php`, `core/module/client/cron/check_subs_status.php`, `core/language/en.php`, `index.php`.
2. Run the project's PHP static check if present: `vendor/bin/phpstan analyse -c phpstan.neon core/lib/subscription_actions.php core/lib/admin_subscriptions_actions.php` (skip if `vendor/bin/phpstan` does not exist; report that it was skipped).
3. Delete `scratch_before.txt` and `scratch_diag.txt` if present.
4. Manual regression matrix (record pass/fail for each):

| # | Scenario | Expected |
|---|----------|----------|
| 1 | Client lists subscriptions after a reselling sub has delivered children | Only parent rows appear (C1) |
| 2 | Client cancels an **active** sub | Allowed; row becomes Canceled; same tab retained |
| 3 | Client cancels reselling sub, provider returns `{"error":"x"}` | Error flash, status unchanged |
| 4 | Client language ≠ English | Badges still coloured |
| 5 | Client opens `/subscriptions/limit` | Tab exists, `limit` rows show "Awaiting balance" + Cancel |
| 6 | Client searches `a_b%` | Literal match only; no 500 |
| 7 | Admin row actions (Pause/Complete/Activate/Cancel/Force Refetch) | Work (A0) |
| 8 | Admin bulk Cancel with 3 rows incl. one completed | "Updated 2 … Skipped 1" |
| 9 | Admin Activate on canceled reselling sub with provider id | Error "cannot be re-activated" |
| 10 | Admin `/admin/subscriptions/-5/all`, `/1e3/all`, `/1.5/all` | Page 1 renders, no 500 |
| 11 | Deleted client's subscription | Listed with empty username; pagination total correct |
| 12 | Admin end date = today | Sub still served today; expires tomorrow 00:00 cron run |
| 13 | `/admin/subscriptions/diagnostic` | Shows last cron lines from `<root>/logs/` |
| 14 | Force Refetch on a canceled row | Not offered in menu; direct POST resets 0 rows |
| 15 | Pause a reselling sub (provider returns OK) | Provider `cancel` called with `orders=<id>`; status `paused` |
| 16 | Pause a reselling sub (provider returns error / unreachable) | Error flash; status stays `active` (client and admin) |
| 17 | Resume that paused reselling sub | `api_orderid=0`, `order_detail='cronpending'`; after `api_subscriptions.php` runs, a new `api_orderid` is stored and the sub is polled again |
| 18 | Pause/resume a local (non-reselling) sub | No provider call; status only |

**Resume quantity check (mandatory before finishing Step 10):** open `core/module/client/cron/api_subscriptions.php` and find where the `add` payload sets `old_posts` (and `posts`). Confirm what the resubmitted order will request. If it re-sends the original `subscriptions_old_posts`, change it to `max(0, subscriptions_old_posts - <count of subscription_logs rows with post_type='old'>)` so already-delivered old posts are not delivered and billed again. Report what you found and changed.

5. Report to the user: list of files changed, result of the `php -l` runs, the test-script output, and the matrix results. Do **not** commit unless asked.

---

## Part E — Out of Scope (observed, not changed)

- `ajax_handlers/new_subscriptions.php` and `edit_subscriptions.php` are the *service-definition* modals of the Services page (subscription service type), not the `/admin/subscriptions` list; they were only skimmed (CSRF present, `ini_set('display_errors',0)` already set).
- Provider-side pause (C14), an admin audit-log table, and the other Part B items are left for a follow-up.
