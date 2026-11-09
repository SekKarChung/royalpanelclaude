# RoyalPanel Backend Round 3 — Audit Findings and Implementation Plan (2026-11-09)

Scope: PHP backend only (`int/`, `core/lib/`, `core/module/client/`, `core/module/admin/`, cron, migrations, tests). Project root: `C:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`.
Audited state: the working tree after the earlier remediation pass (`BACKEND_REMEDIATION_PROGRESS_2026-11-09.md`). Nothing is committed since `7e8462c3`.

## Part A. Audit result

### A1. What was verified in this round
- `php -l` on all 145 changed/new PHP files under `int core tests tools`: 0 errors (PHP 8.3.32).
- 23 database-free suites (auth, massorder, affiliates, subscriptions, cron timeout, N+1, neworder, orders, services, tickets, child-panels, frontend, handler-audit, admin-audit, settings) plus `addfunds_contract`: all exit 0.
- `php tests/backend/static_contract_test.php`: 1 failure, `payment.php locks every handler` (stale threshold, see F-07). `password_verifier_test.php`: pass.
- Plan self-check: all 20 FIND/REPLACE patch commands in this file were applied to copies of the current files (0 failures, `php -l` clean afterwards), both scripted edits (Steps 1.3 and 6.1) ran on copies and linted clean, and all 10 PHP code blocks lint clean. The new database test `tests/backend/payment_settle_test.php` was NOT executed because no isolated test database was available; its table fixtures may need small adjustments on first run (Step 3.5 says how).
- NOT run: database-backed suites in `tests/backend/` (need an isolated `royalpanel_backend_test_*` DB), Playwright, real gateway sandboxes, the live database. The earlier progress note says the DB suites passed on a synthetic MariaDB; that was not re-verified here.
- NOT audited in depth (state this in any sign-off): `cron/local_auto_orders.php` (~2,400 lines, provider submission), refill/cancel flows, tickets and child-panel backends, most of `core/module/admin/ajax_handlers/*`, bank-transfer receipt end-to-end, SMS/mail adapters.

### A2. Confirmed bugs and risks (ordered by severity)

| ID | Sev | File:line | Problem and evidence |
|----|-----|-----------|----------------------|
| F-01 | HIGH | `core/lib/payment_flow.php:144,239` | `paymentComplete()` selects `payments.*, clients.balance` only, so `$payment['referral']` is undefined. `referralCommission()` in `int/scriptFunc/controller.php:1104` returns immediately when `$current_client["referral"]` is empty. Result: **no referral commission is ever paid for gateway payments**. `payments` has no `referral` column (checked in the 9 Nov dump). Same defect in `core/module/admin/payments.php` ~line 620 (the select feeding `referralCommission($payment, ...)` at ~729). Separately, the function writes an absolute balance from a stale read (`controller.php:1152`), runs outside a transaction, is not idempotent per payment, and stores the commission row under the real gateway `payment_method`, which inflates per-gateway revenue reports. |
| F-02 | HIGH | `core/module/client/billplz.php`, `toyyib.php` | Both callbacks are fail-closed stubs (HTTP 503 on POST, redirect otherwise) with the old broken code left below `exit();`. No Billplz or ToyyibPay payment can be credited. Bill id / BillCode is not stored in `payments.payment_gateway_object_id` (column exists via migration 003, unused by any code). 9 Billplz payments in the 9 Nov dump are pending and cannot be auto-reconciled. |
| F-03 | HIGH | `core/module/client/cron/expire_payments.php:96-110` | Pending payments older than `payment_expire_hours` (default 24) are expired in one bulk UPDATE without asking the gateway. A customer who paid but whose browser never returned (all certified gateways except Stripe depend on the browser return) loses the credit. |
| F-04 | MED | `core/module/client/curlec.php:41-50` | Signature check runs only when both `razorpay_payment_id` and `razorpay_signature` are present. A request with a payment id and no signature skips it. The gateway API is then asked about a payment id the caller chose, and nothing binds that payment to this payment link. The unique `(payment_method, payment_gateway_txn_id)` index limits the damage, but the check must be mandatory. |
| F-05 | MED | `senangpay.php:56-60`, `curlec.php`, `fiuu.php:18` | Payment lookup is `WHERE payments.payment_extra = :extra` with no `payment_method` filter. SenangPay passes the stored expected amount as the "verified" amount (`(float) $payment['payment_gateway_amount']`), so the amount check is a tautology (the return hash covers status, order id, transaction id and message, not the amount). Fiuu's signature formula is not covered by any fixture test. |
| F-06 | MED | `payment.php:1399` (Stripe) | Webhook handles only `checkout.session.completed`. Delayed methods finish with `checkout.session.async_payment_succeeded`, which is ignored, so those payments stay pending until expiry. Payment lookup is also not scoped to method 26. |
| F-07 | MED | `core/module/client/payment.php` (3,648 lines) | The dispatcher exits 410 for every method except Stripe (lines 6-35), yet ~3,500 lines of unreachable gateway blocks remain, including the removed-in-PHP-8 `each()` call (line 1038) and a placeholder secret `AABBCCDDEEFF`. `tests/backend/static_contract_test.php:24-27` asserts `paymentLockPending(` appears at least 21 times, so the suite fails for the wrong reason. |
| F-08 | MED | `core/lib/auth_rate_limit.php`, `auth.php:57-58`, `admin/login.php:33-34` | The per-account bucket is keyed by username only and counts every attempt (5 per 60 s). Anyone can lock a victim, including an admin, out by posting 5 bad logins a minute. One JSON file per attacker-chosen string is created in the system temp dir and never deleted (disk/inode growth). |
| F-09 | MED | `int/int.php:262-310` | The global per-IP limiter (60 burst, 2 requests/s) also throttles `/api/v2` resellers and gateway callbacks (Stripe, Billplz), and the `rate_limits` table is never pruned (`log_prune.php` prunes only `serviceapi_alert`). A throttled webhook returns 429 and relies on gateway retries. |
| F-10 | MED | `core/module/client/api.php:828-837` | An identical order (same client, service, link, quantity) whose earlier twin is still pending/processing/inprogress returns the old order id with no time limit, for every service. A reseller who legitimately orders the same thing twice gets one order and no error. The code comment says "within the retry window" but there is no window. |
| F-11 | MED | `core/module/client/transferfunds.php` | (a) `bccomp((string) $freshSender['balance'], ...)` receives PHP float strings such as `1.0E-5`, which throw `ValueError` and are reported as "not enough balance". (b) Every `Throwable` shows the insufficient-balance text. (c) No duplicate-submit guard: a double click makes two transfers. (d) No cap or velocity limit. |
| F-12 | LOW-MED | `core/module/client/cron/config.php:20` | `date_default_timezone_set('Asia/Kuala_Lumpur')` after requiring `int/config.php`, which already sets `APP_TIMEZONE`. Cron-written timestamps can differ from web-written ones. |
| F-13 | MED | schema | Money stored as `double` in `clients.balance/spent/debit_limit`, `orders.order_charge/order_profit`, `services.service_price`. `clients.apikey` is `text` with no index, so every API call scans `clients`. |
| F-14 | LOW | `paymentComplete()` | `payment_bonus_amount` is hard-coded `0.00` although a bonus is credited (as a separate row). Reports reading that column show no bonus. |
| F-15 | LOW | `int/scriptFunc/controller.php:1073` | `crypt_chip()` contains hard-coded key material and is called nowhere. Dead code. |
| F-16 | MED (process) | `core/module/admin/migrations/run_migration_cli.php` | The registry covers 6 of 47 migration files and nothing checks the live schema. A database that missed a migration fails at runtime (this already happened with `remember_token_hash`). |
| F-17 | LOW | `auth.php:156` | One remember-me token per account: logging in on a second device invalidates the first. Tokens are not rotated on use. |
| F-18 | LOW | `.htaccess` | The user-agent filter rejects `python`, `curl`, `java`, `wget` on every route except `/api/v2` and the payment callbacks. Query filters can reject legitimate searches containing quotes plus SQL words. |
| F-19 | LOW | `signup.php:118-135` | `free_balance` credits an unverified new account with a hand-written absolute `balance=:balance`. Account farming risk if the feature is enabled. |

### A3. Confirmed working (do not change)
- `paymentComplete()` locking, amount/currency check and idempotency; Stripe webhook signature verification; Curlec server-side payment fetch; SQL uses prepared statements with emulation off (no request-built SQL found by pattern scan).
- Order debit paths (`api.php`, `neworder.php`, `massorder.php`) lock the client row `FOR UPDATE`, re-check balance and have a unique request-key index.
- Cron refunds re-check status under lock (`api_orders.php`, `site_orders.php`, `scheduled_orders.php`).
- OTP: `random_int`, 5-minute expiry, 5 attempts, constant-time compare. Password verification and legacy-hash upgrade (`core/lib/passwords.php`). Auth-version bound sessions. Migration runner uses an advisory lock and isolated child processes.

### A4. Improvement suggestions that are NOT in the step list (need a business decision)
1. Transfer limits: per-transfer cap, daily cap, minimum account age before transfers.
2. Referral abuse: require verified email for both accounts, cap commission per referred account, hold commission 7 days.
3. Offer a second payment-return path: gateway server callbacks for SenangPay (`callback_url`) and Curlec (webhook) so crediting does not depend on the browser.
4. Move rate limits to Redis or the database when running more than one web server (the file-based limiter is single-host).
5. Add CI (lint + the 24 DB-free suites + DB suites against a service container) and a private git remote.
6. Add alerting: count of payments pending more than 2 hours, cron last-success age, `php_errors.log` growth.
7. Encrypt gateway secrets and SMTP/SMS passwords in `payment_methods`/`settings` (application-level encryption with a key from the environment).

---

## Part B. Instructions for the executing model

Rules (apply to every step):
1. All PHP files here use CRLF line endings. Never use the `Edit` tool with a multi-line Find string. Use `tools/plan_patch.py` (Step 0) for every edit shown as FIND/REPLACE blocks. It requires each FIND to match exactly once and aborts otherwise. If it aborts, STOP and report the file and block number. Do not improvise.
2. New files: create them with the `Write` tool exactly as shown.
3. After every file edit run `php -l <file>`; it must print `No syntax errors detected`.
4. Do not touch files that are not named in the step. Do not run `git add -A`. Never print or commit secrets. `backups/`, `.e2e_storage_state.json` and `artifacts/` are already git-ignored; keep it that way.
5. Run database tests only when `DB_NAME` matches `royalpanel_backend_test_*`. Never point tests at the production or development database.
6. Commit after each step with only that step's files (command given in each step).
7. Work in order. Steps 3 to 5 depend on Step 1. Step 6 must run before Step 6b.

Shell: use the Bash tool for every command in this plan (Git Bash on Windows). Environment variables for DB tests (replace values with your local test DB; the name must start with `royalpanel_backend_test_`):
```
export DB_HOST=127.0.0.1 DB_NAME=royalpanel_backend_test_r3 DB_USER=root DB_PASS=
```

---

## Step 0. Baseline, patch helper, schema

### 0.1 File: `tools/plan_patch.py` (NEW)
Context: Python 3 standard library only. Reads FIND/REPLACE blocks from stdin, applies them to the file given as argv[1].

Action: create the file with exactly this content:
```python
#!/usr/bin/env python3
"""Apply FIND/REPLACE blocks to one file. Usage: python tools/plan_patch.py FILE < blocks.txt

Block format (each FIND must match exactly once; an empty REPLACE needs one blank line):
<<<<<<< FIND
old text
=======
new text
>>>>>>> REPLACE
"""
import re
import sys

if len(sys.argv) != 2:
    sys.exit("usage: plan_patch.py FILE")
path = sys.argv[1]
spec = sys.stdin.read().replace("\r\n", "\n")
raw = open(path, "rb").read().decode("utf-8")
crlf = "\r\n" in raw
text = raw.replace("\r\n", "\n")
blocks = re.findall(r"<<<<<<< FIND\n(.*?)\n=======\n(.*?)\n>>>>>>> REPLACE", spec, re.S)
if not blocks:
    sys.exit("no FIND/REPLACE blocks found on stdin")
for number, (find, repl) in enumerate(blocks, 1):
    count = text.count(find)
    if count != 1:
        sys.exit("block %d: expected exactly 1 match in %s, found %d. STOP." % (number, path, count))
    text = text.replace(find, repl)
if crlf:
    text = text.replace("\n", "\r\n")
open(path, "wb").write(text.encode("utf-8"))
print("%s: %d block(s) applied" % (path, len(blocks)))
```
Verification: `python tools/plan_patch.py nonexistent.php < NUL` prints an error (file not found) and does not crash silently; `python -c "import ast,sys;ast.parse(open('tools/plan_patch.py').read())"` prints nothing.

### 0.2 Checkpoint commit
Run:
```
git checkout -b backend-round3
git add -- int core tests tools .htaccess public/.htaccess .gitignore package.json *.md
git commit -m "checkpoint: backend remediation state before round 3"
```
Verification: `git status --short -- int core tests tools` prints nothing.

### 0.3 Apply registered migrations on the DEVELOPMENT database (not production yet)
Run (PowerShell, with the dev DB variables set):
```
php core/module/admin/migrations/run_migration_cli.php --check
php core/module/admin/migrations/run_migration_cli.php --apply
php core/module/admin/migrations/run_migration_cli.php --check
```
Verification: the last command prints `recorded, schema satisfied` for all 6 files and exits 0.

---

## Step 1. Referral commission and `paymentComplete` fixes (F-01, F-14)

### 1.1 File: `core/lib/referral.php` (NEW)
Context: functions available at call time: none from the app. Uses only `PDO $conn`, the settings row array, `error_log`. Tables: `clients(client_id, balance, referral_code, client_type)`, `payments`, `referral_awards(source_payment_id PK, referrer_id, referred_id, amount)` created by migration `20261109_backend_outbox_007`.

Action: create the file with exactly this content:
```php
<?php
/**
 * Credit a referral commission to the referrer of $client.
 *
 * $client must contain client_id and referral (the referrer's referral_code).
 * $sourcePaymentId > 0 makes the award idempotent: referral_awards.source_payment_id is the primary key,
 * so one source payment can award at most once. 0 is used for manual admin credits that have no payment row.
 * Returns true only when a commission was credited.
 */
function referralAward($conn, array $settings, array $client, $amount, int $sourcePaymentId = 0): bool
{
    $referralCode = trim((string) ($client['referral'] ?? ''));
    $referredId = (int) ($client['client_id'] ?? 0);
    if ($referralCode === '' || $referredId < 1 || (int) ($settings['referral'] ?? 0) !== 2) {
        return false;
    }

    $percent = (float) ($settings['ref_bonus'] ?? 0);
    $commission = round((float) $amount * $percent / 100, 2);
    if ($percent <= 0 || $percent > 100 || $commission <= 0) {
        return false;
    }

    $ownTransaction = !$conn->inTransaction();
    try {
        if ($ownTransaction) {
            $conn->beginTransaction();
        }

        $find = $conn->prepare(
            'SELECT client_id, balance FROM clients
              WHERE referral_code = :code AND client_type != 1
              LIMIT 1 FOR UPDATE'
        );
        $find->execute(['code' => $referralCode]);
        $referrer = $find->fetch(PDO::FETCH_ASSOC);
        if (!$referrer || (int) $referrer['client_id'] === $referredId) {
            if ($ownTransaction) {
                $conn->rollBack();
            }
            return false;
        }

        if ($sourcePaymentId > 0) {
            $claim = $conn->prepare(
                'INSERT IGNORE INTO referral_awards (source_payment_id, referrer_id, referred_id, amount)
                 VALUES (:source, :referrer, :referred, :amount)'
            );
            $claim->execute([
                'source' => $sourcePaymentId,
                'referrer' => (int) $referrer['client_id'],
                'referred' => $referredId,
                'amount' => number_format($commission, 2, '.', ''),
            ]);
            if ($claim->rowCount() !== 1) {
                if ($ownTransaction) {
                    $conn->rollBack();
                }
                return false;
            }
        }

        $credit = $conn->prepare('UPDATE clients SET balance = balance + :amount WHERE client_id = :id');
        $credit->execute(['amount' => $commission, 'id' => (int) $referrer['client_id']]);

        $note = 'Referral Amount of Referred Client id : ' . $referredId;
        $now = date('Y-m-d H:i:s');
        $insert = $conn->prepare(
            'INSERT INTO payments SET
             client_id=:client_id, client_balance=:client_balance, payment_amount=:amount,
             payment_method=0, payment_status=3, payment_delivery=2, payment_mode="Manuel",
             payment_note=:note, payment_extra=:note2, payment_bank=0,
             payment_create_date=:created, payment_update_date=:updated, payment_ip=:ip'
        );
        $insert->execute([
            'client_id' => (int) $referrer['client_id'],
            'client_balance' => (float) $referrer['balance'] + $commission,
            'amount' => number_format($commission, 2, '.', ''),
            'note' => $note,
            'note2' => $note,
            'created' => $now,
            'updated' => $now,
            'ip' => function_exists('GetIP') ? (string) GetIP() : 'cron',
        ]);

        if ($ownTransaction) {
            $conn->commit();
        }
        return true;
    } catch (Throwable $e) {
        if ($ownTransaction && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('[referral] award failed for referred client ' . $referredId . ': ' . $e->getMessage());
        return false;
    }
}
```
Verification: `php -l core/lib/referral.php`.

### 1.2 File: `core/lib/payment_flow.php`
Context: functions defined here: `paymentComplete`, `paymentFail`, `paymentCreatePending`. Variables inside `paymentComplete`: `$conn` (PDO), `$paymentId` (int), `$payment` (assoc row), `$bonus` (`['amount'=>float,'row'=>...]`), `$creditAmount` (float), `$balanceBefore` (float), `$settings` (array). It uses `referralCommission()` from the web bootstrap, which is NOT loaded in standalone cron scripts.

Action: run
```
python tools/plan_patch.py core/lib/payment_flow.php <<'PATCH'
<<<<<<< FIND
require_once __DIR__ . '/currency.php';
=======
require_once __DIR__ . '/currency.php';
require_once __DIR__ . '/referral.php';

/** Client IP for audit rows; cron scripts do not load the web helper GetIP(). */
function paymentClientIp(): string
{
    return function_exists('GetIP') ? (string) GetIP() : 'cron';
}
>>>>>>> REPLACE
<<<<<<< FIND
        'payment_ip' => GetIP(),
=======
        'payment_ip' => paymentClientIp(),
>>>>>>> REPLACE
<<<<<<< FIND
            'SELECT payments.*, clients.balance, payment_methods.method_name
=======
            'SELECT payments.*, clients.balance, clients.referral, payment_methods.method_name
>>>>>>> REPLACE
<<<<<<< FIND
payment_bonus_amount=0.00,
=======
payment_bonus_amount=:bonus_amount,
>>>>>>> REPLACE
<<<<<<< FIND
            'gateway_txn_id' => $gatewayTransactionId,
=======
            'gateway_txn_id' => $gatewayTransactionId,
            'bonus_amount' => number_format((float) $bonus['amount'], 2, '.', ''),
>>>>>>> REPLACE
<<<<<<< FIND
            'ip' => GetIP(),
=======
            'ip' => paymentClientIp(),
>>>>>>> REPLACE
<<<<<<< FIND
        $payment['balance'] = $balanceBefore;
        referralCommission($payment, $creditAmount, (int) $payment['payment_method']);
=======
        $payment['balance'] = $balanceBefore;
        try {
            referralAward($conn, $settings, $payment, $creditAmount, $paymentId);
        } catch (Throwable $referralError) {
            error_log('[referral] payment ' . $paymentId . ' not awarded: ' . $referralError->getMessage());
        }
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/lib/payment_flow.php`; `grep -c "GetIP()" core/lib/payment_flow.php` prints `2` (one comment line and the call inside `paymentClientIp`); `grep -c "referralCommission" core/lib/payment_flow.php` prints `0`.

### 1.3 File: `int/scriptFunc/controller.php`
Context: contains `crypt_chip()` (unused, F-15) at about line 1073 immediately followed by `referralCommission()` and then the comment `// Send an email containing the OTP code.`. `PATH` is defined in the web bootstrap. Callers of `referralCommission` pass 3 arguments (admin and legacy code), so the 3-argument call must keep working.

Action: run this script from the project root. It replaces everything from the line starting `function crypt_chip(` up to (not including) the line `// Send an email containing the OTP code.` with one wrapper function:
```
python - <<'PY'
import re
p = "int/scriptFunc/controller.php"
raw = open(p, "rb").read().decode("utf-8")
text = raw.replace("\r\n", "\n")
lines = text.split("\n")
start = next(i for i, l in enumerate(lines) if l.startswith("function crypt_chip("))
end = next(i for i, l in enumerate(lines) if l.strip() == "// Send an email containing the OTP code.")
assert start < end, "marker order"
wrapper = '''/**
 * Backwards-compatible wrapper. New code calls referralAward() from core/lib/referral.php.
 * Pass the source payment id (4th argument) to make the award idempotent per payment.
 */
function referralCommission($current_client, $amount, $payment_method_id = 0, $source_payment_id = 0)
{
    global $conn, $settings;
    require_once PATH . '/core/lib/referral.php';
    return referralAward($conn, is_array($settings) ? $settings : [], (array) $current_client, $amount, (int) $source_payment_id);
}
'''.split("\n")
lines[start:end] = wrapper
out = "\n".join(lines).replace("\n", "\r\n")
open(p, "wb").write(out.encode("utf-8"))
print("controller.php patched")
PY
```
Verification: `php -l int/scriptFunc/controller.php`; `grep -c "function crypt_chip" int/scriptFunc/controller.php` prints `0`; `grep -c "function referralCommission" int/scriptFunc/controller.php` prints `1`; `grep -n "balance = :balance" int/scriptFunc/controller.php` prints nothing.

### 1.4 File: `core/module/admin/payments.php`
Context: `$payment` rows built by `SELECT payments.*, clients.balance AS current_balance, payment_methods.method_name ...` (about line 620) feed `referralCommission($payment, $amountToCredit, (int) $payment["payment_method"])` (about line 729). The `edit-bank` select at line 143 already uses `SELECT * FROM payments INNER JOIN clients` and contains `referral`. Manual credits at about lines 432 and 589 pass a `clients` row and keep working.

Action: run
```
python tools/plan_patch.py core/module/admin/payments.php <<'PATCH'
<<<<<<< FIND
                "SELECT payments.*, clients.balance AS current_balance, payment_methods.method_name
=======
                "SELECT payments.*, clients.balance AS current_balance, clients.referral, payment_methods.method_name
>>>>>>> REPLACE
<<<<<<< FIND
                    referralCommission(
                        $payment,
                        $amountToCredit,
                        (int) $payment["payment_method"],
                    );
=======
                    referralCommission(
                        $payment,
                        $amountToCredit,
                        (int) $payment["payment_method"],
                        (int) $payment["payment_id"],
                    );
>>>>>>> REPLACE
<<<<<<< FIND
                        referralCommission($payment, $payment["payment_amount"], 7);
=======
                        referralCommission($payment, $payment["payment_amount"], 7, (int) $payment["payment_id"]);
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/admin/payments.php`. If the first block aborts with "found 0", run `grep -n "clients.balance AS current_balance" core/module/admin/payments.php`, report the lines, and STOP.

### 1.5 Step 1 check and commit
Verification: `php tests/backend/static_contract_test.php` still shows exactly one FAIL (`payment.php locks every handler`, fixed in Step 6). The behavior test for referral is created in Step 3.4.
Commit: `git add core/lib/referral.php core/lib/payment_flow.php int/scriptFunc/controller.php core/module/admin/payments.php tools/plan_patch.py && git commit -m "fix: pay referral commissions atomically and idempotently"`

---

## Step 2. Shared gateway verification library (F-02 foundation)

### 2.1 File: `core/lib/payment_gateway_verify.php` (NEW)
Context: requires `core/lib/payment_flow.php` (provides `paymentComplete`, `paymentFail`). PHP cURL extension. Billplz API: `GET https://www.billplz.com/api/v3/bills/{id}` with HTTP Basic auth (API key as user, empty password), JSON fields `id, collection_id, paid (bool), state, amount (cents), paid_amount (cents), reference_1, paid_at`. ToyyibPay API: `POST {base}/index.php/api/getBillTransactions` with `userSecretKey`, `billCode`; returns a JSON list of rows with `billCode, billpaymentStatus ('1' = paid), billExternalReferenceNo, billpaymentAmount, billpaymentInvoiceNo`. The result strings returned by the settle functions are: `completed`, `duplicate`, `unpaid`, `unknown_bill`, `error`.

Action: create the file with exactly this content:
```php
<?php
require_once __DIR__ . '/payment_flow.php';

/** Fetch one Billplz bill. Returns the decoded bill or null on any transport/HTTP failure. */
function billplzFetchBill(string $apiKey, string $billId): ?array
{
    $ch = curl_init('https://www.billplz.com/api/v3/bills/' . rawurlencode($billId));
    curl_setopt_array($ch, [
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $apiKey . ':',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        return null;
    }
    $json = json_decode((string) $body, true);
    return is_array($json) ? $json : null;
}

/** Fetch ToyyibPay transactions for one bill code. Returns the decoded list or null on failure. */
function toyyibFetchTransactions(string $secret, string $billCode, bool $sandbox): ?array
{
    $base = $sandbox ? 'https://dev.toyyibpay.com' : 'https://toyyibpay.com';
    $ch = curl_init($base . '/index.php/api/getBillTransactions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['userSecretKey' => $secret, 'billCode' => $billCode]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        return null;
    }
    $json = json_decode((string) $body, true);
    return is_array($json) ? $json : null;
}

/**
 * Settle one Billplz bill. Authority is the server-side bill fetch, never the callback fields.
 * $fetch is injectable for tests: callable(string $apiKey, string $billId): ?array
 */
function paymentSettleBillplz($conn, string $billId, array $settings, ?callable $fetch = null): string
{
    $stmt = $conn->prepare(
        'SELECT p.payment_id, p.payment_status, p.payment_extra, m.method_extras
           FROM payments p INNER JOIN payment_methods m ON m.id = p.payment_method
          WHERE p.payment_method = 44 AND p.payment_gateway_object_id = :bill
          LIMIT 1'
    );
    $stmt->execute(['bill' => $billId]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$payment) {
        return 'unknown_bill';
    }
    if ((int) $payment['payment_status'] === 3) {
        return 'duplicate';
    }

    $extras = json_decode((string) $payment['method_extras'], true);
    $apiKey = is_array($extras) ? trim((string) ($extras['api_key'] ?? '')) : '';
    $collectionId = is_array($extras) ? trim((string) ($extras['collection_id'] ?? '')) : '';
    if ($apiKey === '' || $collectionId === '') {
        return 'error';
    }

    $bill = ($fetch ?? 'billplzFetchBill')($apiKey, $billId);
    if (!is_array($bill)) {
        return 'error';
    }
    if ((string) ($bill['id'] ?? '') !== $billId
        || (string) ($bill['collection_id'] ?? '') !== $collectionId
        || (string) ($bill['reference_1'] ?? '') !== (string) $payment['payment_extra']) {
        error_log('[billplz] bill ' . $billId . ' does not match payment ' . (int) $payment['payment_id']);
        return 'error';
    }
    if (($bill['paid'] ?? false) !== true || (string) ($bill['state'] ?? '') !== 'paid') {
        return 'unpaid';
    }

    try {
        $result = paymentComplete(
            $conn,
            (int) $payment['payment_id'],
            $billId,
            ((int) ($bill['paid_amount'] ?? 0)) / 100,
            'MYR',
            ['gateway' => 'billplz', 'bill_id' => $billId, 'paid_at' => (string) ($bill['paid_at'] ?? '')],
            $settings
        );
    } catch (Throwable $e) {
        error_log('[billplz] settlement failed for bill ' . $billId . ': ' . $e->getMessage());
        return 'error';
    }
    return !empty($result['duplicate']) ? 'duplicate' : 'completed';
}

/**
 * Settle one ToyyibPay bill. $orderRef is billExternalReferenceNo (stored in payments.payment_extra).
 * $fetch is injectable for tests: callable(string $secret, string $billCode, bool $sandbox): ?array
 */
function paymentSettleToyyib($conn, string $orderRef, string $billCode, array $settings, ?callable $fetch = null): string
{
    if ($orderRef === '' || $billCode === '') {
        return 'unknown_bill';
    }
    $stmt = $conn->prepare(
        'SELECT p.payment_id, p.payment_status, p.payment_gateway_object_id, m.method_extras
           FROM payments p INNER JOIN payment_methods m ON m.id = p.payment_method
          WHERE p.payment_method = 40 AND p.payment_extra = :ref
          LIMIT 1'
    );
    $stmt->execute(['ref' => $orderRef]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$payment) {
        return 'unknown_bill';
    }
    if ((int) $payment['payment_status'] === 3) {
        return 'duplicate';
    }
    $bound = (string) ($payment['payment_gateway_object_id'] ?? '');
    if ($bound !== '' && $bound !== $billCode) {
        return 'error';
    }

    $extras = json_decode((string) $payment['method_extras'], true);
    $secret = is_array($extras) ? trim((string) ($extras['secret_key'] ?? '')) : '';
    $sandbox = is_array($extras) && !empty($extras['sandbox_mode']) && (int) $extras['sandbox_mode'] === 1;
    if ($secret === '') {
        return 'error';
    }

    $rows = ($fetch ?? 'toyyibFetchTransactions')($secret, $billCode, $sandbox);
    if (!is_array($rows)) {
        return 'error';
    }
    $paidRow = null;
    foreach ($rows as $row) {
        if (is_array($row)
            && (string) ($row['billpaymentStatus'] ?? '') === '1'
            && (string) ($row['billExternalReferenceNo'] ?? '') === $orderRef) {
            $paidRow = $row;
            break;
        }
    }
    if ($paidRow === null) {
        return 'unpaid';
    }

    $transactionId = (string) ($paidRow['billpaymentInvoiceNo'] ?? $paidRow['billpaymentTransactionId'] ?? '');
    if ($transactionId === '') {
        error_log('[toyyibpay] paid row without transaction id for ' . $orderRef);
        return 'error';
    }

    try {
        $result = paymentComplete(
            $conn,
            (int) $payment['payment_id'],
            $transactionId,
            (float) ($paidRow['billpaymentAmount'] ?? 0),
            'MYR',
            ['gateway' => 'toyyibpay', 'bill_code' => $billCode, 'order_id' => $orderRef],
            $settings
        );
    } catch (Throwable $e) {
        error_log('[toyyibpay] settlement failed for ' . $orderRef . ': ' . $e->getMessage());
        return 'error';
    }
    return !empty($result['duplicate']) ? 'duplicate' : 'completed';
}
```
Verification: `php -l core/lib/payment_gateway_verify.php`.

SANDBOX CHECK (record the answer in the commit message): in the ToyyibPay sandbox, confirm that `billpaymentAmount` is in ringgit (for example `10.00`). If it is in sen (`1000`), change `(float) ($paidRow['billpaymentAmount'] ?? 0)` to `((float) ($paidRow['billpaymentAmount'] ?? 0)) / 100`.

---

## Step 3. Billplz and ToyyibPay callbacks and initiators (F-02)

### 3.1 File: `core/module/client/payment_handlers/billplz.php` (initiator)
Context: variables in scope: `$conn`, `$pending` (`['payment_id'=>int,'private_code'=>string,'gateway_reference'=>string,'gateway_amount'=>string]`), `$json` (decoded Billplz create-bill response with `id` and `url`), `$httpcode`. Column `payments.payment_gateway_object_id` and unique index `(payment_method, payment_gateway_object_id)` exist after migration 003.

Current state: the success branch redirects to `$json["url"]` without storing the bill id.

Action: run
```
python tools/plan_patch.py core/module/client/payment_handlers/billplz.php <<'PATCH'
<<<<<<< FIND
        if ($httpcode === 200 && is_array($json) && !empty($json["url"])) {
            header("Location: " . $json["url"]);
            exit();
=======
        if ($httpcode === 200 && is_array($json) && !empty($json["url"]) && !empty($json["id"])) {
            $bind = $conn->prepare(
                "UPDATE payments SET payment_gateway_object_id = :bill WHERE payment_id = :id AND payment_gateway_object_id IS NULL",
            );
            $bind->execute([
                "bill" => (string) $json["id"],
                "id" => (int) $pending["payment_id"],
            ]);
            header("Location: " . $json["url"]);
            exit();
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/payment_handlers/billplz.php`; `grep -c "payment_gateway_object_id" core/module/client/payment_handlers/billplz.php` prints `1`.

### 3.2 File: `core/module/client/payment_handlers/toyyibpay.php` (initiator)
Context: in the success branch `$billCode = $result[0]["BillCode"];` and `$pending["payment_id"]` exist.

Action: run
```
python tools/plan_patch.py core/module/client/payment_handlers/toyyibpay.php <<'PATCH'
<<<<<<< FIND
                $billCode = $result[0]["BillCode"];
=======
                $billCode = $result[0]["BillCode"];

                $bind = $conn->prepare(
                    "UPDATE payments SET payment_gateway_object_id = :bill WHERE payment_id = :id AND payment_gateway_object_id IS NULL",
                );
                $bind->execute([
                    "bill" => (string) $billCode,
                    "id" => (int) $pending["payment_id"],
                ]);
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/payment_handlers/toyyibpay.php`.

### 3.3 File: `core/module/client/billplz.php` (callback, REPLACE WHOLE FILE)
Context: `$conn` and `$settings` come from the web bootstrap; `site_url()` builds absolute URLs. Billplz sends a server POST with field `id`, and redirects the browser with `billplz[id]`. Rule: the fields only locate the bill; `paymentSettleBillplz()` fetches the bill from Billplz and decides.

Action: overwrite the file with exactly:
```php
<?php
require_once __DIR__ . '/../../lib/payment_gateway_verify.php';

$isServerCallback = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

$billId = '';
if (isset($_POST['id']) && is_scalar($_POST['id'])) {
    $billId = (string) $_POST['id'];
} elseif (isset($_GET['billplz']) && is_array($_GET['billplz']) && isset($_GET['billplz']['id']) && is_scalar($_GET['billplz']['id'])) {
    $billId = (string) $_GET['billplz']['id'];
} elseif (isset($_GET['id']) && is_scalar($_GET['id'])) {
    $billId = (string) $_GET['id'];
}
$billId = preg_match('/\A[A-Za-z0-9_-]{4,64}\z/', $billId) ? $billId : '';

$outcome = $billId === '' ? 'unknown_bill' : paymentSettleBillplz($conn, $billId, is_array($settings ?? null) ? $settings : []);

if ($isServerCallback) {
    if ($outcome === 'error') {
        http_response_code(503);
        header('Retry-After: 300');
        exit('retry');
    }
    http_response_code(200);
    exit('OK');
}

header('Location: ' . site_url('addfunds'));
exit();
```
Verification: `php -l core/module/client/billplz.php`; `grep -c "exit();" core/module/client/billplz.php` prints `1`; the file contains no `reference_1` and no `x_signature`.

### 3.4 File: `core/module/client/toyyib.php` (callback, REPLACE WHOLE FILE)
Context: server callback (POST) fields: `billcode`, `order_id`, `status`; browser return (GET) fields: `billcode`, `order_id`, `status_id`. Neither is trusted; they only locate the bill.

Action: overwrite the file with exactly:
```php
<?php
require_once __DIR__ . '/../../lib/payment_gateway_verify.php';

$isServerCallback = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $_POST + $_GET;

$orderId = isset($input['order_id']) && is_scalar($input['order_id']) ? trim((string) $input['order_id']) : '';
$billCode = isset($input['billcode']) && is_scalar($input['billcode']) ? trim((string) $input['billcode']) : '';
$orderId = preg_match('/\A[A-Za-z0-9-]{4,80}\z/', $orderId) ? $orderId : '';
$billCode = preg_match('/\A[A-Za-z0-9_-]{4,64}\z/', $billCode) ? $billCode : '';

$outcome = paymentSettleToyyib($conn, $orderId, $billCode, is_array($settings ?? null) ? $settings : []);

if ($isServerCallback) {
    if ($outcome === 'error') {
        http_response_code(503);
        header('Retry-After: 300');
        exit('retry');
    }
    http_response_code(200);
    exit('OK');
}

header('Location: ' . site_url('addfunds'));
exit();
```
Verification: `php -l core/module/client/toyyib.php`; the file contains no `paymentFail` and no `status_id`.

### 3.5 File: `tests/backend/payment_settle_test.php` (NEW, database test)
Context: uses `tests/backend/bootstrap.php::backend_test_connection()` (aborts unless `DB_NAME` matches `royalpanel_backend_test_*`). `define('PATH', ...)` is required by nothing here but kept for parity. Same currency code on both sides (`MYR`) means `currencyConvertCodes` returns the amount without a `currency` table.

Action: create the file with exactly:
```php
<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../core/lib/payment_gateway_verify.php';

$db = backend_test_connection();
foreach (['referral_awards', 'client_report', 'payments_bonus', 'payments', 'payment_methods', 'clients'] as $t) {
    $db->exec("DROP TABLE IF EXISTS $t");
}
$db->exec('CREATE TABLE clients (client_id INT AUTO_INCREMENT PRIMARY KEY, balance DECIMAL(20,8) NOT NULL DEFAULT 0, referral VARCHAR(32) NULL, referral_code VARCHAR(32) NULL, client_type INT NOT NULL DEFAULT 2) ENGINE=InnoDB');
$db->exec('CREATE TABLE payment_methods (id INT PRIMARY KEY, method_name VARCHAR(64) NOT NULL, method_extras TEXT NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE payments (payment_id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, client_balance DECIMAL(20,8) NOT NULL DEFAULT 0,
  payment_gateway_txn_id VARCHAR(255) NULL, payment_amount DECIMAL(20,8) NOT NULL DEFAULT 0, payment_requested_amount DECIMAL(20,8) NULL,
  payment_fee_amount DECIMAL(20,8) NULL, payment_charged_amount DECIMAL(20,8) NULL, payment_gateway_amount DECIMAL(20,8) NULL,
  payment_currency CHAR(3) NULL, payment_gateway_currency CHAR(3) NULL, payment_exchange_rate DECIMAL(20,8) NULL,
  payment_bonus_amount DECIMAL(20,8) NOT NULL DEFAULT 0, payment_privatecode VARCHAR(64) NULL, payment_method INT NOT NULL,
  payment_status INT NOT NULL DEFAULT 1, payment_delivery INT NOT NULL DEFAULT 1, payment_note TEXT NULL, payment_mode VARCHAR(16) NULL,
  payment_create_date DATETIME NULL, payment_update_date DATETIME NULL, payment_ip VARCHAR(64) NULL, payment_extra VARCHAR(255) NULL,
  payment_bank INT NOT NULL DEFAULT 0, payment_gateway_object_id VARCHAR(255) NULL,
  UNIQUE KEY uq_obj (payment_method, payment_gateway_object_id), UNIQUE KEY uq_txn (payment_method, payment_gateway_txn_id)) ENGINE=InnoDB');
$db->exec('CREATE TABLE payments_bonus (id INT AUTO_INCREMENT PRIMARY KEY, bonus_method INT NOT NULL, bonus_from DECIMAL(20,8) NOT NULL, bonus_amount DECIMAL(20,8) NOT NULL, bonus_type INT NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE client_report (id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, action VARCHAR(255) NOT NULL, report_ip VARCHAR(64) NOT NULL, report_date DATETIME NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE referral_awards (source_payment_id INT NOT NULL PRIMARY KEY, referrer_id INT NOT NULL, referred_id INT NOT NULL, amount DECIMAL(20,8) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');

$db->exec("INSERT INTO clients (client_id, balance, referral_code) VALUES (1, 0, 'REFCODE1')");
$db->exec("INSERT INTO clients (client_id, balance, referral) VALUES (2, 0, 'REFCODE1')");
$db->exec("INSERT INTO payment_methods VALUES (44, 'Billplz', '{\"api_key\":\"k\",\"collection_id\":\"c1\"}')");
$db->exec("INSERT INTO payment_methods VALUES (40, 'ToyyibPay', '{\"secret_key\":\"s\",\"sandbox_mode\":1}')");
$settings = ['currency' => 'MYR', 'referral' => 2, 'ref_bonus' => 10];

function newPayment(PDO $db, int $method, string $extra, string $object): int
{
    $q = $db->prepare("INSERT INTO payments SET client_id=2, payment_amount=10, payment_requested_amount=10, payment_fee_amount=0,
        payment_charged_amount=10, payment_gateway_amount=10, payment_currency='MYR', payment_gateway_currency='MYR',
        payment_exchange_rate=1, payment_method=:m, payment_status=1, payment_delivery=1, payment_extra=:e, payment_gateway_object_id=:o");
    $q->execute(['m' => $method, 'e' => $extra, 'o' => $object]);
    return (int) $db->lastInsertId();
}
function balance(PDO $db, int $id): float
{
    $q = $db->prepare('SELECT balance FROM clients WHERE client_id=:id');
    $q->execute(['id' => $id]);
    return (float) $q->fetchColumn();
}
function expect($cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    echo "PASS: $label\n";
}

$paidBill = static fn($key, $id) => ['id' => 'bill1', 'collection_id' => 'c1', 'reference_1' => 'BP-abc', 'paid' => true, 'state' => 'paid', 'paid_amount' => 1000, 'paid_at' => 'now'];
$p1 = newPayment($db, 44, 'BP-abc', 'bill1');
expect(paymentSettleBillplz($db, 'bill1', $settings, $paidBill) === 'completed', 'billplz paid bill completes');
expect(abs(balance($db, 2) - 10.0) < 0.0001, 'payer credited 10.00');
expect(abs(balance($db, 1) - 1.0) < 0.0001, 'referrer credited 10 percent');
expect(paymentSettleBillplz($db, 'bill1', $settings, $paidBill) === 'duplicate', 'second settlement is a duplicate');
expect(abs(balance($db, 2) - 10.0) < 0.0001 && abs(balance($db, 1) - 1.0) < 0.0001, 'balances unchanged by duplicate');
expect((int) $db->query('SELECT COUNT(*) FROM referral_awards')->fetchColumn() === 1, 'one referral award row');

newPayment($db, 44, 'BP-def', 'bill2');
$wrongCollection = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'OTHER', 'reference_1' => 'BP-def', 'paid' => true, 'state' => 'paid', 'paid_amount' => 1000];
expect(paymentSettleBillplz($db, 'bill2', $settings, $wrongCollection) === 'error', 'wrong collection is rejected');
$unpaid = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'c1', 'reference_1' => 'BP-def', 'paid' => false, 'state' => 'due', 'paid_amount' => 0];
expect(paymentSettleBillplz($db, 'bill2', $settings, $unpaid) === 'unpaid', 'unpaid bill stays pending');
$wrongAmount = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'c1', 'reference_1' => 'BP-def', 'paid' => true, 'state' => 'paid', 'paid_amount' => 500];
expect(paymentSettleBillplz($db, 'bill2', $settings, $wrongAmount) === 'error', 'underpaid bill is rejected');
expect(abs(balance($db, 2) - 10.0) < 0.0001, 'payer balance unchanged after rejections');
expect(paymentSettleBillplz($db, 'nope1234', $settings, $paidBill) === 'unknown_bill', 'unknown bill id');

newPayment($db, 40, 'TYP-1', 'CODE1');
$toyyibPaid = static fn($s, $c, $sb) => [['billCode' => 'CODE1', 'billpaymentStatus' => '1', 'billExternalReferenceNo' => 'TYP-1', 'billpaymentAmount' => '10.00', 'billpaymentInvoiceNo' => 'INV1']];
expect(paymentSettleToyyib($db, 'TYP-1', 'CODE1', $settings, $toyyibPaid) === 'completed', 'toyyib paid bill completes');
expect(paymentSettleToyyib($db, 'TYP-1', 'CODE1', $settings, $toyyibPaid) === 'duplicate', 'toyyib second settlement is a duplicate');
newPayment($db, 40, 'TYP-2', 'CODE2');
expect(paymentSettleToyyib($db, 'TYP-2', 'CODE9', $settings, $toyyibPaid) === 'error', 'toyyib bill code bound to another bill is rejected');
$toyyibOther = static fn($s, $c, $sb) => [['billCode' => 'CODE2', 'billpaymentStatus' => '1', 'billExternalReferenceNo' => 'TYP-OTHER', 'billpaymentAmount' => '10.00', 'billpaymentInvoiceNo' => 'INV2']];
expect(paymentSettleToyyib($db, 'TYP-2', 'CODE2', $settings, $toyyibOther) === 'unpaid', 'toyyib row for a different order reference is ignored');
echo "payment_settle_test: all checks passed\n";
```
Verification: with the test DB variables set, run `php tests/backend/payment_settle_test.php`; the last line must be `payment_settle_test: all checks passed` and the exit code 0. If a `PASS` line is missing because `paymentComplete` fails on a missing function or column, read the error, fix only the test fixture (table columns), and re-run. Do not change production code to satisfy the fixture.

### 3.6 Commit
`git add core/module/client/billplz.php core/module/client/toyyib.php core/module/client/payment_handlers/billplz.php core/module/client/payment_handlers/toyyibpay.php core/lib/payment_gateway_verify.php tests/backend/payment_settle_test.php && git commit -m "feat: settle Billplz and ToyyibPay payments through server-side verification"`

### 3.7 Enablement (manual, do last, after sandbox acceptance)
Do NOT execute until both gateways pass a sandbox payment end to end (create top-up, pay, confirm credit exactly once, repeat the callback, confirm no second credit). Then edit `core/module/client/addfunds.php`:
```
python tools/plan_patch.py core/module/client/addfunds.php <<'PATCH'
<<<<<<< FIND
$certifiedGatewayIds = [26, 43, 45, 46];
=======
$certifiedGatewayIds = [26, 40, 43, 44, 45, 46];
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/addfunds.php`; `php tests/addfunds/addfunds_contract_test.php` ends with `All contract tests passed.`
Existing pending Billplz rows (9 in the 9 Nov dump) have no stored bill id. Reconcile them by hand: for each, find the bill in the Billplz dashboard by its reference (`payment_extra`, format `BP-...`), and approve through the admin payments page only if the dashboard shows it paid.

---

## Step 4. SenangPay, Curlec and Fiuu hardening (F-04, F-05)

### 4.1 File: `core/module/client/curlec.php`
Context: variables `$razorpayPaymentId`, `$razorpaySignature`, `$referenceId`, `$linkId`, `$linkStatus`, `$keySecret`, `$ref`, `$log_file`; the lookup query string is identical in `senangpay.php`, `curlec.php`, `fiuu.php`.

Action: run
```
python tools/plan_patch.py core/module/client/curlec.php <<'PATCH'
<<<<<<< FIND
WHERE payments.payment_extra = :extra LIMIT 1');
=======
WHERE payments.payment_method = 45 AND payments.payment_extra = :extra LIMIT 1');
>>>>>>> REPLACE
<<<<<<< FIND
// Verify the Razorpay payment-link signature when the redirect supplies one.
if ($razorpayPaymentId !== '' && $razorpaySignature !== '') {
    $data = $linkId . '|' . $referenceId . '|' . $linkStatus . '|' . $razorpayPaymentId;
    $computed = hash_hmac('sha256', $data, $keySecret);
    if (!hash_equals($computed, $razorpaySignature)) {
        error_log(date('[Y-m-d H:i:s]') . " Curlec Signature Mismatch for ref=" . $ref . "\n", 3, $log_file);
        http_response_code(403);
        exit('Invalid signature');
    }
}
=======
// The payment-link callback always carries a signature; a request without one is never settled.
if ($razorpayPaymentId === '' || $razorpaySignature === '') {
    header('location:' . site_url('addfunds'));
    exit();
}
$data = $linkId . '|' . $referenceId . '|' . $linkStatus . '|' . $razorpayPaymentId;
$computed = hash_hmac('sha256', $data, $keySecret);
if (!hash_equals($computed, $razorpaySignature)) {
    error_log(date('[Y-m-d H:i:s]') . " Curlec Signature Mismatch for ref=" . $ref . "\n", 3, $log_file);
    http_response_code(403);
    exit('Invalid signature');
}
>>>>>>> REPLACE
<<<<<<< FIND
urlencode($razorpayPaymentId ?: $ref));
=======
urlencode($razorpayPaymentId));
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/curlec.php`; `grep -c "razorpayPaymentId ?: \$ref" core/module/client/curlec.php` prints `0`.

### 4.2 File: `core/module/client/senangpay.php`
Context: same lookup string; method id 43. The return hash is `md5(secret . status_id . order_id . transaction_id . msg)`. The amount is fixed by the initiator's signed request, so the stored amount is the intended amount, but it is not independently verified.

Action: run
```
python tools/plan_patch.py core/module/client/senangpay.php <<'PATCH'
<<<<<<< FIND
WHERE payments.payment_extra = :extra LIMIT 1');
=======
WHERE payments.payment_method = 43 AND payments.payment_extra = :extra LIMIT 1');
>>>>>>> REPLACE
<<<<<<< FIND
        (float) $payment['payment_gateway_amount'],
=======
        // The return URL carries no amount; the amount was fixed by the signed request at initiation.
        // Replace with the amount from SenangPay's order-status API once that endpoint is confirmed
        // in the SenangPay documentation and a sandbox fixture exists.
        (float) $payment['payment_gateway_amount'],
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/senangpay.php`.

### 4.3 File: `core/module/client/fiuu.php`
Action: run
```
python tools/plan_patch.py core/module/client/fiuu.php <<'PATCH'
<<<<<<< FIND
WHERE payments.payment_extra = :extra LIMIT 1');
=======
WHERE payments.payment_method = 46 AND payments.payment_extra = :extra LIMIT 1');
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/fiuu.php`. SANDBOX CHECK before relying on Fiuu in production: run one sandbox payment and confirm the callback signature `base64(sha256(MerchantKey + MerchantCode + PaymentId + RefNo + Amount + Currency + Status))` matches Fiuu's documentation for the integration type you use. If the signature check rejects a genuine sandbox callback, keep Fiuu out of `$certifiedGatewayIds` (Step 3.7 list already includes 46, so remove it there).

### 4.4 Commit
`git add core/module/client/curlec.php core/module/client/senangpay.php core/module/client/fiuu.php && git commit -m "fix: scope gateway lookups by method and require Curlec signature"`

---

## Step 5. Reconcile pending payments before expiring them (F-03)

### 5.1 File: `core/lib/payment_reconcile.php` (NEW)
Context: requires `payment_gateway_verify.php` (Step 2) which provides `paymentSettleBillplz`, `paymentSettleToyyib`, and via `payment_flow.php` `paymentComplete`. Stripe PHP SDK path from this file: `core/lib/stripe/stripe-php/init.php`. Return values of `paymentReconcile`: `completed` (credited now or already credited), `unpaid` (gateway says not paid), `unsupported` (no gateway lookup possible for this row), `error` (gateway unreachable or mismatch; retry later).

Action: create the file with exactly this content:
```php
<?php
require_once __DIR__ . '/payment_gateway_verify.php';

/** Convert Stripe minor units to a decimal amount; zero-decimal currencies are not divided. */
function paymentStripeVerifiedAmount(string $currency, int $minor): float
{
    $zeroDecimal = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    return in_array(strtoupper($currency), $zeroDecimal, true) ? (float) $minor : $minor / 100;
}

/** $retrieve is injectable for tests: callable(string $sessionId): object with payment_status/currency/amount_total/payment_intent */
function paymentReconcileStripe($conn, array $payment, array $settings, ?callable $retrieve = null): string
{
    $sessionId = (string) ($payment['payment_extra'] ?? '');
    $stmt = $conn->prepare('SELECT method_extras FROM payment_methods WHERE id = 26');
    $stmt->execute();
    $extras = json_decode((string) $stmt->fetchColumn(), true);
    $secret = is_array($extras) ? trim((string) ($extras['stripe_secret_key'] ?? '')) : '';
    if ($secret === '' || strpos($sessionId, 'cs_') !== 0) {
        return 'unsupported';
    }

    try {
        if ($retrieve === null) {
            require_once __DIR__ . '/stripe/stripe-php/init.php';
            \Stripe\Stripe::setApiKey($secret);
            $retrieve = static function (string $id) {
                return \Stripe\Checkout\Session::retrieve($id);
            };
        }
        $session = $retrieve($sessionId);
    } catch (Throwable $e) {
        error_log('[stripe-reconcile] lookup failed for ' . $sessionId . ': ' . $e->getMessage());
        return 'error';
    }

    if ((string) ($session->payment_status ?? '') !== 'paid') {
        return 'unpaid';
    }
    $currency = strtoupper((string) ($session->currency ?? ''));
    $amount = paymentStripeVerifiedAmount($currency, (int) ($session->amount_total ?? 0));
    $transactionId = (string) ($session->payment_intent ?? $sessionId);

    try {
        paymentComplete(
            $conn,
            (int) $payment['payment_id'],
            $transactionId,
            $amount,
            $currency,
            ['gateway' => 'stripe', 'session_id' => $sessionId, 'source' => 'reconcile'],
            $settings
        );
    } catch (Throwable $e) {
        error_log('[stripe-reconcile] settlement failed for ' . $sessionId . ': ' . $e->getMessage());
        return 'error';
    }
    return 'completed';
}

/** Ask the gateway whether a pending payment was paid, crediting it when it was. */
function paymentReconcile($conn, array $payment, array $settings): string
{
    $method = (int) ($payment['payment_method'] ?? 0);
    $objectId = (string) ($payment['payment_gateway_object_id'] ?? '');
    $reference = (string) ($payment['payment_extra'] ?? '');

    if ($method === 26) {
        return paymentReconcileStripe($conn, $payment, $settings);
    }
    if ($method === 44) {
        if ($objectId === '') {
            return 'unsupported';
        }
        $outcome = paymentSettleBillplz($conn, $objectId, $settings);
    } elseif ($method === 40) {
        if ($objectId === '') {
            $note = json_decode((string) ($payment['payment_note'] ?? ''), true);
            $objectId = is_array($note) ? (string) ($note['bill_code'] ?? '') : '';
        }
        if ($objectId === '' || $reference === '') {
            return 'unsupported';
        }
        $outcome = paymentSettleToyyib($conn, $reference, $objectId, $settings);
    } else {
        return 'unsupported';
    }

    if ($outcome === 'completed' || $outcome === 'duplicate') {
        return 'completed';
    }
    if ($outcome === 'unpaid' || $outcome === 'unknown_bill') {
        return 'unpaid';
    }
    return 'error';
}
```
Verification: `php -l core/lib/payment_reconcile.php`.

### 5.2 File: `core/module/client/cron/expire_payments.php`
Context: variables at the edit point: `$conn` (PDO), `$settings` (array), `$now` (string), `$expireHours` (int), `$expiringPayments` (rows). The script runs standalone or through `cron_manager.php`; it must not load `int/int.php`.

Action: run
```
python tools/plan_patch.py core/module/client/cron/expire_payments.php <<'PATCH'
<<<<<<< FIND
        "SELECT payment_id, payment_method, payment_gateway_txn_id, payment_amount
           FROM payments
=======
        "SELECT payment_id, payment_method, payment_gateway_txn_id, payment_amount,
                payment_extra, payment_note, payment_gateway_object_id, payment_create_date
           FROM payments
>>>>>>> REPLACE
<<<<<<< FIND
    $stmt = $conn->prepare(
        "UPDATE payments
         SET payment_status = 4,
             payment_delivery = 2,
             payment_update_date = :now
         WHERE payment_status = 1
           AND payment_delivery = 1
           AND payment_create_date < DATE_SUB(:now2, INTERVAL :hours HOUR)",
    );
    $stmt->execute([
        "now" => $now,
        "now2" => $now,
        "hours" => $expireHours,
    ]);
    $count = $stmt->rowCount();
=======
    // Ask the gateway first: a customer may have paid while the browser never returned.
    // 'completed' => credited now, never expire. 'error' => gateway unreachable, retry next run
    // (but expire anyway once the row is older than 7 days). 'unpaid'/'unsupported' => expire.
    require_once __DIR__ . "/../../../lib/payment_reconcile.php";
    $expireOne = $conn->prepare(
        "UPDATE payments
         SET payment_status = 4,
             payment_delivery = 2,
             payment_update_date = :now
         WHERE payment_id = :id
           AND payment_status = 1
           AND payment_delivery = 1",
    );
    $count = 0;
    $deferred = 0;
    $credited = 0;
    $expiredRows = [];
    foreach ($expiringPayments as $candidate) {
        $outcome = paymentReconcile($conn, $candidate, is_array($settings ?? null) ? $settings : []);
        if ($outcome === "completed") {
            $credited++;
            continue;
        }
        $olderThanSevenDays = strtotime((string) $candidate["payment_create_date"]) < time() - 7 * 86400;
        if ($outcome === "error" && !$olderThanSevenDays) {
            $deferred++;
            continue;
        }
        $expireOne->execute(["now" => $now, "id" => (int) $candidate["payment_id"]]);
        if ($expireOne->rowCount() === 1) {
            $count++;
            $expiredRows[] = $candidate;
        }
    }
    $expiringPayments = $expiredRows;
    expire_payments_log("Reconcile: credited={$credited} deferred={$deferred}");
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/cron/expire_payments.php`. Then, with the TEST database variables set and a test `payment_methods` row `id=44` having `method_extras` `{"api_key":"fake","collection_id":"c"}`: insert one pending payment (`payment_method=44`, `payment_status=1`, `payment_delivery=1`, `payment_gateway_object_id='bill_x'`, `payment_create_date` 3 days ago), run `php core/module/client/cron/expire_payments.php`. Expect JSON with `"processed":0` and the row still `payment_status=1` (the fake key makes Billplz return 401, which maps to `error` and is deferred). Update `payment_create_date` to 8 days ago and run again: expect `"processed":1` and `payment_status=4`.

### 5.3 Commit
`git add core/lib/payment_reconcile.php core/module/client/cron/expire_payments.php && git commit -m "fix: reconcile with the gateway before expiring pending payments"`

---

## Step 6. Remove dead gateway code from `payment.php`, harden Stripe webhook (F-06, F-07, F-15 test)

### 6.1 File: `core/module/client/payment.php` (strip unreachable blocks)
Context: the file begins with guards that already exit 410 for every method except `stripe` (lines 6-35), then a chain `if ($method_name == "shopier"): ... elseif ... "stripe" ... elseif ... "webmoney" ... elseif ... "weepay" ... endif;` (lines 46-3647). Only the `stripe` block (starts `elseif ($method_name == "stripe"):`, ends just before `elseif ($method_name == "webmoney"):`) is reachable.

Action: take a backup copy outside the repo, then run the script:
```
cp core/module/client/payment.php "${TEMP:-/tmp}/payment.php.before_strip"
python - <<'PY'
p = "core/module/client/payment.php"
text = open(p, "rb").read().decode("utf-8").replace("\r\n", "\n")
lines = text.split("\n")
first = next(i for i, l in enumerate(lines) if l.startswith('if ($method_name == "shopier"):'))
stripe = next(i for i, l in enumerate(lines) if l.startswith('elseif ($method_name == "stripe"):'))
web = next(i for i, l in enumerate(lines) if l.startswith('elseif ($method_name == "webmoney"):'))
end = max(i for i, l in enumerate(lines) if l == "endif;")
assert first < stripe < web < end, "marker order"
new = lines[:first] + ['if ($method_name == "stripe"):'] + lines[stripe + 1:web] + ["endif;", ""]
open(p, "wb").write("\r\n".join(new).encode("utf-8"))
print("payment.php reduced from", len(lines), "to", len(new), "lines")
PY
```
Verification: `php -l core/module/client/payment.php`; `wc -l core/module/client/payment.php` prints a number below 400; `grep -c "each(" core/module/client/payment.php` prints `0`; `grep -c "AABBCCDDEEFF" core/module/client/payment.php` prints `0`; `grep -c "paymentComplete(" core/module/client/payment.php` prints `1`.

### 6.2 File: `core/module/client/payment.php` (Stripe webhook)
Context: after 6.1 the Stripe block contains the lookup `WHERE payment_extra=:extra` and the condition `if ($event->type === "checkout.session.completed") {`. Delayed payment methods finish with `checkout.session.async_payment_succeeded`.

Action: run
```
python tools/plan_patch.py core/module/client/payment.php <<'PATCH'
<<<<<<< FIND
WHERE payment_extra=:extra
=======
WHERE payment_method=26 AND payment_extra=:extra
>>>>>>> REPLACE
<<<<<<< FIND
    if ($event->type === "checkout.session.completed") {
=======
    if (in_array($event->type, ["checkout.session.completed", "checkout.session.async_payment_succeeded"], true)) {
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/payment.php`. In the Stripe dashboard, enable both events on the webhook endpoint (`checkout.session.completed`, `checkout.session.async_payment_succeeded`) before production use.

### 6.3 File: `tests/backend/static_contract_test.php`
Context: the helper functions `check(string $label, bool $ok)` and `src(string $relativePath): string` are defined at the top of the file.

Action: run
```
python tools/plan_patch.py tests/backend/static_contract_test.php <<'PATCH'
<<<<<<< FIND
check(
    "payment.php locks every handler",
    substr_count(src("core/module/client/payment.php"), "paymentLockPending(") >= 21
);
=======
check(
    "payment.php contains only the reviewed Stripe handler",
    !str_contains(src("core/module/client/payment.php"), "each(")
        && !str_contains(src("core/module/client/payment.php"), "AABBCCDDEEFF")
        && substr_count(src("core/module/client/payment.php"), "paymentComplete(") === 1
        && substr_count(src("core/module/client/payment.php"), "\n") < 400
);
>>>>>>> REPLACE
PATCH
```
Verification: `php tests/backend/static_contract_test.php` prints no `FAIL` line and exits 0.

### 6.4 Commit
`git add core/module/client/payment.php tests/backend/static_contract_test.php && git commit -m "refactor: drop unreachable gateway handlers; accept Stripe async success"`

---

## Step 7. Rate limiting (F-08, F-09)

### 7.1 File: `core/lib/auth_rate_limit.php`
Context: function `auth_rate_limit(string $scope, string $identity, int $maximum = 5, int $window = 60): bool`. Callers: `auth.php`, `admin/login.php`, `resetpassword.php`. Longest window used is 600 seconds.

Action: run
```
python tools/plan_patch.py core/lib/auth_rate_limit.php <<'PATCH'
<<<<<<< FIND
    $path = sys_get_temp_dir() . '/royalpanel_auth_' . hash('sha256', $scope . "\0" . $identity) . '.json';
=======
    // Remove stale bucket files (about 1 in 200 calls). Buckets older than one hour can no longer matter.
    if (random_int(1, 200) === 1) {
        foreach (glob(sys_get_temp_dir() . '/royalpanel_auth_*.json') ?: [] as $stale) {
            if (@filemtime($stale) < time() - 3600) {
                @unlink($stale);
            }
        }
    }
    $path = sys_get_temp_dir() . '/royalpanel_auth_' . hash('sha256', $scope . "\0" . $identity) . '.json';
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/lib/auth_rate_limit.php`.

### 7.2 File: `core/module/client/auth.php`
Context: the account bucket is currently keyed by username only, so a third party can lock the account owner out.

Action: run
```
python tools/plan_patch.py core/module/client/auth.php <<'PATCH'
<<<<<<< FIND
                && auth_rate_limit('client:account', strtolower(trim((string) ($_POST['username'] ?? ''))));
=======
                && auth_rate_limit('client:account', strtolower(trim((string) ($_POST['username'] ?? ''))) . '|' . (string) GetIP());
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/auth.php`; `php tests/auth/auth_contract_test.php` (or `npm run -s test:auth`) ends with `All auth contract tests passed.`

### 7.3 File: `core/module/admin/login.php`
Action: run
```
python tools/plan_patch.py core/module/admin/login.php <<'PATCH'
<<<<<<< FIND
                && auth_rate_limit('admin:account', strtolower(trim((string) ($_POST['username'] ?? ''))));
=======
                && auth_rate_limit('admin:account', strtolower(trim((string) ($_POST['username'] ?? ''))) . '|' . (string) GetIP());
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/admin/login.php`.

### 7.4 File: `int/int.php`
Context: variables at the edit point: `$isAdmin` (bool), `$clientIp` (string), `$driver` (string), `$newCount` (int). The first path segment of the request decides the policy: payment callbacks (authenticated by signature or server-side verification) are exempt; `api` gets a burst of 600; everything else keeps 60.

Action: run
```
python tools/plan_patch.py int/int.php <<'PATCH'
<<<<<<< FIND
if (!$isAdmin && $clientIp !== "unknown" && $driver !== 'none' && $driver !== 'proxy') {
=======
$rateLimitPath = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$rateLimitSegment = strtolower((string) strtok($rateLimitPath, '/'));
$rateLimitExempt = in_array($rateLimitSegment, ['payment', 'toyyib', 'billplz', 'senangpay', 'curlec', 'fiuu'], true);
$rateLimitBurst = $rateLimitSegment === 'api' ? 600 : 60;
if (!$isAdmin && !$rateLimitExempt && $clientIp !== "unknown" && $driver !== 'none' && $driver !== 'proxy') {
>>>>>>> REPLACE
<<<<<<< FIND
                $newCount = (int)$current + 1;
                if ($newCount > 60) {
=======
                $newCount = (int)$current + 1;
                if ($newCount > $rateLimitBurst) {
>>>>>>> REPLACE
<<<<<<< FIND
                    if ($newCount > 60) { // Limit burst capacity to 60 requests
=======
                    if ($newCount > $rateLimitBurst) { // Burst capacity: 60 (600 for /api)
>>>>>>> REPLACE
PATCH
```
Verification: `php -l int/int.php`; `grep -c "rateLimitBurst" int/int.php` prints `3`.

### 7.5 File: `core/module/client/cron/log_prune.php`
Context: `$alertConn` (PDO) is created in the `serviceapi_alert` prune block above; the script ends with `echo "OK\n";`. Column `rate_limits.last_request` is a timestamp.

Action: run
```
python tools/plan_patch.py core/module/client/cron/log_prune.php <<'PATCH'
<<<<<<< FIND
echo "OK\n";
=======
// Bound rate_limits growth: rows idle for a day no longer affect any decision.
try {
    $alertConn->exec("DELETE FROM rate_limits WHERE last_request < DATE_SUB(NOW(), INTERVAL 1 DAY) LIMIT 50000");
} catch (Throwable $e) {
    fwrite(STDERR, "log_prune: rate_limits prune failed: " . $e->getMessage() . "\n");
}

echo "OK\n";
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/cron/log_prune.php`.

### 7.6 Commit
`git add core/lib/auth_rate_limit.php core/module/client/auth.php core/module/admin/login.php int/int.php core/module/client/cron/log_prune.php && git commit -m "fix: scope login throttles by IP, exempt payment callbacks from global limiter, prune buckets"`

---

## Step 8. API duplicate suppression window (F-10)

### 8.1 File: `core/module/client/api.php`
Context: `apiExistingOrderRow($conn, $clientId, $requestKey): ?array` returns `['order_id','order_status']` for the newest order with the same request key. The caller at about line 828 returns that order id whenever its status is `pending`, `processing` or `inprogress`, with no age limit. New rule: only treat it as a retry when the earlier order was created within the last 120 seconds. Older identical orders in those statuses fall into the existing `else` branch, which creates a distinct request key per 10-minute bucket.

Action: run
```
python tools/plan_patch.py core/module/client/api.php <<'PATCH'
<<<<<<< FIND
            "SELECT order_id, order_status FROM orders
=======
            "SELECT order_id, order_status, order_create FROM orders
>>>>>>> REPLACE
<<<<<<< FIND
                        if (in_array((string) $existingApiOrder["order_status"], ["pending", "processing", "inprogress"], true)):
                            $existingApiOrderId = (int) $existingApiOrder["order_id"];
=======
                        $existingAgeSeconds = time() - (int) strtotime((string) ($existingApiOrder["order_create"] ?? ""));
                        if (in_array((string) $existingApiOrder["order_status"], ["pending", "processing", "inprogress"], true)
                            && $existingAgeSeconds >= 0 && $existingAgeSeconds <= 120):
                            $existingApiOrderId = (int) $existingApiOrder["order_id"];
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/api.php`; `grep -c "existingAgeSeconds" core/module/client/api.php` prints `2`. Manual check on a test DB: place the same API order twice within 10 seconds (second call returns the first order id), then set the first order's `order_create` to 5 minutes ago and place it again (a new order id is returned and the balance is charged once more).

### 8.2 Commit
`git add core/module/client/api.php && git commit -m "fix: limit API retry de-duplication to a 120 second window"`

---

## Step 9. Transfer funds (F-11)

### 9.1 File: `core/module/client/transferfunds.php`
Context: variables at the edit points: `$amount` (validated decimal string), `$client` (sender row), `$freshSender` and `$freshReceiver` (rows locked `FOR UPDATE`), `$receiver_username`, `$conn`, `$e` in the catch. Payment rows for transfers use `payment_method = 17`, negative amount for the sender, note `"Transfer funds to " . $receiver_username`.

Action: run
```
python tools/plan_patch.py core/module/client/transferfunds.php <<'PATCH'
<<<<<<< FIND
|| bccomp((string) $freshSender['balance'], $amount, 8) < 0) {
=======
|| bccomp(number_format((float) $freshSender['balance'], 8, '.', ''), $amount, 8) < 0) {
>>>>>>> REPLACE
<<<<<<< FIND
// Deduct from sender
=======
// Reject an identical transfer repeated within 15 seconds (double click or retry).
                    $recent = $conn->prepare(
                        "SELECT 1 FROM payments
                          WHERE client_id = :cid AND payment_method = 17 AND payment_amount = :neg
                            AND payment_note = :note AND payment_create_date > :since
                          LIMIT 1",
                    );
                    $recent->execute([
                        "cid" => (int) $client["client_id"],
                        "neg" => "-" . $amount,
                        "note" => "Transfer funds to " . $receiver_username,
                        "since" => date("Y-m-d H:i:s", time() - 15),
                    ]);
                    if ($recent->fetchColumn()) {
                        throw new RuntimeException("Duplicate transfer.");
                    }

                    // Deduct from sender
>>>>>>> REPLACE
<<<<<<< FIND
                    $error = 1;
                    $errorText =
                        $languageArray["transferfunds.bank.enoughBalance"] ??
                        "Transaction failed. Please try again.";
=======
                    $error = 1;
                    if ($e instanceof RuntimeException && $e->getMessage() === "Duplicate transfer.") {
                        $errorText = "This transfer was already submitted. Check your payment history before trying again.";
                    } elseif ($e instanceof RuntimeException && $e->getMessage() === "Transfer is unavailable.") {
                        $errorText =
                            $languageArray["transferfunds.bank.enoughBalance"] ??
                            "Transaction failed. Please try again.";
                    } else {
                        error_log("[transferfunds] unexpected failure: " . $e->getMessage());
                        $errorText = "Transaction failed. Please try again later.";
                    }
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/transferfunds.php`. Manual check on a test DB: give sender a balance of `0.00001`; a transfer of `1.00` now shows the insufficient-balance text (before: a generic failure from `ValueError`), and two identical transfers submitted within 15 seconds create exactly one pair of `payments` rows.

### 9.2 Commit
`git add core/module/client/transferfunds.php && git commit -m "fix: transfer funds balance comparison, duplicate guard and error messages"`

---

## Step 10. One timezone source (F-12)

### 10.1 File: `core/module/client/cron/config.php`
Context: line 3 requires `int/config.php`, which already calls `date_default_timezone_set($appTimezone)` from `APP_TIMEZONE`. Line 20 then overrides it.

Action: run
```
python tools/plan_patch.py core/module/client/cron/config.php <<'PATCH'
<<<<<<< FIND
date_default_timezone_set('Asia/Kuala_Lumpur');
=======
// Timezone comes from APP_TIMEZONE via int/config.php (single source of truth for web and cron).
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/client/cron/config.php`; `grep -rn "Kuala_Lumpur" core/module/client/cron int core/lib` prints nothing. Confirm that the cron process has the same `APP_TIMEZONE` as the web server: from the cron environment run `php -r "require 'int/config.php'; echo date_default_timezone_get();"` and compare with the web value (`https://<site>/` page footer time, or `php -r` with the web environment). They must be identical.

### 10.2 Commit
`git add core/module/client/cron/config.php && git commit -m "fix: cron uses APP_TIMEZONE instead of a hard-coded zone"`

---

## Step 11. Schema: DECIMAL money, API-key index, drift check (F-13, F-16)

Do this step only after a verified backup. Back up with (note `--result-file`; PowerShell `>` writes UTF-16 and breaks restore):
```
mysqldump --single-transaction --routines --default-character-set=utf8mb4 --result-file=backups\pre_round3.sql -h <HOST> -u <USER> -p <DBNAME>
```
Restore test: import `backups\pre_round3.sql` into a throwaway database `royalpanel_backend_test_restore` and confirm `SELECT COUNT(*) FROM clients` matches.

### 11.1 File: `core/module/admin/migrations/20261110_money_decimal_008.php` (NEW)
Context: function name must be `migration_` + file name without `.php`. The runner passes a PDO. Only columns that are currently `double` or `float` are changed, so re-running is safe. A maintenance window is required: `ALTER TABLE` on `orders` and `clients` locks writes while it runs.

Action: create the file with exactly this content:
```php
<?php
/** Convert floating-point money columns to DECIMAL(20,8). Idempotent: skips columns that are already DECIMAL. */
function migration_20261110_money_decimal_008(PDO $conn): void
{
    $targets = [
        ['clients', 'balance'], ['clients', 'spent'], ['clients', 'debit_limit'],
        ['orders', 'order_charge'], ['orders', 'order_profit'],
        ['services', 'service_price'],
    ];
    $info = $conn->prepare(
        'SELECT DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    foreach ($targets as [$table, $column]) {
        $info->execute(['t' => $table, 'c' => $column]);
        $row = $info->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException("Missing column {$table}.{$column}");
        }
        if (!in_array(strtolower((string) $row['DATA_TYPE']), ['double', 'float'], true)) {
            continue;
        }
        $max = $conn->query("SELECT MAX(ABS(`{$column}`)) FROM `{$table}`")->fetchColumn();
        if ($max !== null && (float) $max >= 1.0e11) {
            throw new RuntimeException("{$table}.{$column} holds a value too large for DECIMAL(20,8)");
        }
        $nullable = $row['IS_NULLABLE'] === 'YES';
        $default = $row['COLUMN_DEFAULT'];
        if ($default === null || strtoupper((string) $default) === 'NULL') {
            $defaultSql = $nullable ? ' DEFAULT NULL' : '';
        } else {
            $defaultSql = ' DEFAULT ' . (is_numeric($default) ? $default : '0');
        }
        $conn->exec("ALTER TABLE `{$table}` MODIFY `{$column}` DECIMAL(20,8) " . ($nullable ? 'NULL' : 'NOT NULL') . $defaultSql);
        echo "Converted {$table}.{$column} to DECIMAL(20,8)\n";
    }

    // Report (do not drop) CHECK constraints on clients: a balance >= 0 check blocks debit-limit accounts.
    $checks = $conn->query(
        "SELECT cc.CONSTRAINT_NAME, cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc
           JOIN information_schema.CHECK_CONSTRAINTS cc
             ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
          WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'clients' AND tc.CONSTRAINT_TYPE = 'CHECK'"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($checks as $check) {
        echo "NOTICE: clients CHECK {$check['CONSTRAINT_NAME']}: {$check['CHECK_CLAUSE']}\n";
    }
}
```
Verification: `php -l core/module/admin/migrations/20261110_money_decimal_008.php`.

### 11.2 File: `core/module/admin/migrations/20261110_clients_apikey_index_009.php` (NEW)
Action: create the file with exactly this content:
```php
<?php
/** Index clients.apikey (a TEXT column) with a 40-character prefix so API calls stop scanning clients. */
function migration_20261110_clients_apikey_index_009(PDO $conn): void
{
    $exists = (int) $conn->query(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND INDEX_NAME = 'idx_clients_apikey'"
    )->fetchColumn();
    if (!$exists) {
        $conn->exec('ALTER TABLE clients ADD KEY idx_clients_apikey (apikey(40))');
    }
}
```
Verification: `php -l core/module/admin/migrations/20261110_clients_apikey_index_009.php`.

### 11.3 File: `core/module/admin/migrations/run_migration_cli.php` (register)
Action: run
```
python tools/plan_patch.py core/module/admin/migrations/run_migration_cli.php <<'PATCH'
<<<<<<< FIND
    '20261109_disable_2checkout_004.php' => ['mode' => 'function', 'columns' => []],
=======
    '20261109_disable_2checkout_004.php' => ['mode' => 'function', 'columns' => []],
    '20261110_money_decimal_008.php' => ['mode' => 'function', 'columns' => []],
    '20261110_clients_apikey_index_009.php' => ['mode' => 'function', 'columns' => []],
>>>>>>> REPLACE
PATCH
```
Verification: `php -l core/module/admin/migrations/run_migration_cli.php`. On the TEST database (created from a copy of the 9 Nov dump). That dump is UTF-16, so convert it first: `python -c "d=open('backups/pre_fix_20261109.sql',encoding='utf-16').read();open('backups/pre_fix_20261109_utf8.sql','w',encoding='utf-8',newline='').write(d)"`, then load it with `mysql --default-character-set=utf8mb4 -h $DB_HOST -u $DB_USER $DB_NAME < backups/pre_fix_20261109_utf8.sql`. Then run: run `--check`, `--apply`, `--check`. Then run `SHOW COLUMNS FROM clients LIKE 'balance'` (type must be `decimal(20,8)`) and `SHOW INDEX FROM clients WHERE Key_name='idx_clients_apikey'` (one row). Re-run `--apply`; it must print `Already applied` for both files.

### 11.4 File: `tools/schema_check.php` (NEW)
Context: CLI only. Reads `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` from the environment. Exit code 1 when any required column, table or index is missing.

Action: create the file with exactly this content:
```php
<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$required = [
    'clients' => ['remember_token_hash', 'remember_token_expires', 'auth_version', 'referral', 'referral_code', 'apikey', 'balance', 'spent', 'debit_limit', 'balance_type', 'client_type'],
    'reset_log' => ['created_at'],
    'verify_log' => ['created_at'],
    'payments' => ['payment_gateway_txn_id', 'payment_requested_amount', 'payment_fee_amount', 'payment_charged_amount', 'payment_gateway_amount', 'payment_currency', 'payment_gateway_currency', 'payment_exchange_rate', 'payment_bonus_amount', 'payment_gateway_object_id', 'payment_credit_base', 'payment_bonus_base', 'payment_base_currency', 'payment_expected_minor'],
    'orders' => ['order_request_key', 'order_url_norm', 'order_create', 'order_status', 'order_charge'],
    'settings' => ['ser_sync_request', 'referral', 'ref_bonus', 'otp'],
    'backend_outbox' => ['event_key'],
    'referral_awards' => ['source_payment_id'],
    'schema_migrations' => ['migration_name'],
    'rate_limits' => ['ip_address', 'request_count', 'last_request'],
];
foreach (['DB_HOST', 'DB_NAME', 'DB_USER'] as $field) {
    if (getenv($field) === false || getenv($field) === '') {
        fwrite(STDERR, "$field must be set\n");
        exit(2);
    }
}
$conn = new PDO(
    'mysql:host=' . getenv('DB_HOST') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
    (string) getenv('DB_USER'),
    (string) (getenv('DB_PASS') === false ? '' : getenv('DB_PASS')),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$problems = [];
$columns = $conn->prepare('SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
foreach ($required as $table => $names) {
    $columns->execute(['t' => $table]);
    $have = [];
    foreach ($columns->fetchAll() as $row) {
        $have[$row['COLUMN_NAME']] = strtolower((string) $row['DATA_TYPE']);
    }
    if (!$have) {
        $problems[] = "missing table $table";
        continue;
    }
    foreach ($names as $name) {
        if (!isset($have[$name])) {
            $problems[] = "missing column $table.$name";
        }
    }
    if ($table === 'clients' && isset($have['balance']) && in_array($have['balance'], ['double', 'float'], true)) {
        $problems[] = 'clients.balance is still floating point (run 20261110_money_decimal_008)';
    }
}
$indexes = ['payments' => 'uq_payment_gateway_object', 'backend_outbox' => 'uq_outbox_event', 'clients' => 'idx_clients_apikey'];
$statement = $conn->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i');
foreach ($indexes as $table => $index) {
    $statement->execute(['t' => $table, 'i' => $index]);
    if (!(int) $statement->fetchColumn()) {
        $problems[] = "missing index $table.$index";
    }
}
if ($problems) {
    fwrite(STDERR, "SCHEMA CHECK FAILED:\n - " . implode("\n - ", $problems) . "\n");
    exit(1);
}
echo "Schema check passed\n";
```
Verification: `php -l tools/schema_check.php`; on the migrated TEST database `php tools/schema_check.php` prints `Schema check passed`; on a database that lacks migration 008 it exits 1 and names `clients.balance`.

### 11.5 Commit
`git add core/module/admin/migrations/20261110_money_decimal_008.php core/module/admin/migrations/20261110_clients_apikey_index_009.php core/module/admin/migrations/run_migration_cli.php tools/schema_check.php && git commit -m "feat: DECIMAL money columns, API-key index and schema drift check"`

---

## Step 12. Regression guard, full verification, rollout

### 12.1 File: `tests/backend/round3_static_test.php` (NEW)
Context: source-text contract checks only (they do not prove behavior; the behavior proofs are `payment_settle_test.php` and the manual scenarios in each step). Run from the project root.

Action: create the file with exactly this content:
```php
<?php
$root = dirname(__DIR__, 2);
$failed = 0;
function src(string $rel): string
{
    global $root;
    return (string) file_get_contents($root . '/' . $rel);
}
function check(string $label, bool $ok): void
{
    global $failed;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $label . "\n";
    if (!$ok) {
        $failed++;
    }
}

check('payment_flow awards referrals through referralAward', str_contains(src('core/lib/payment_flow.php'), 'referralAward(') && !str_contains(src('core/lib/payment_flow.php'), 'referralCommission'));
check('payment_flow selects clients.referral', str_contains(src('core/lib/payment_flow.php'), 'clients.referral'));
check('payment_flow stores the bonus amount', str_contains(src('core/lib/payment_flow.php'), 'payment_bonus_amount=:bonus_amount'));
check('controller has no absolute referral balance write', !str_contains(src('int/scriptFunc/controller.php'), 'balance = :balance'));
check('controller dropped crypt_chip', !str_contains(src('int/scriptFunc/controller.php'), 'crypt_chip'));
check('billplz callback settles server-side', str_contains(src('core/module/client/billplz.php'), 'paymentSettleBillplz(') && !str_contains(src('core/module/client/billplz.php'), 'reference_1'));
check('toyyib callback settles server-side', str_contains(src('core/module/client/toyyib.php'), 'paymentSettleToyyib(') && !str_contains(src('core/module/client/toyyib.php'), 'paymentFail'));
check('billplz initiator stores bill id', str_contains(src('core/module/client/payment_handlers/billplz.php'), 'payment_gateway_object_id'));
check('toyyib initiator stores bill code', str_contains(src('core/module/client/payment_handlers/toyyibpay.php'), 'payment_gateway_object_id'));
check('curlec requires a signature and scopes by method', str_contains(src('core/module/client/curlec.php'), 'payments.payment_method = 45') && !str_contains(src('core/module/client/curlec.php'), '?: $ref'));
check('senangpay and fiuu scope by method', str_contains(src('core/module/client/senangpay.php'), 'payment_method = 43') && str_contains(src('core/module/client/fiuu.php'), 'payment_method = 46'));
check('expire cron reconciles first', str_contains(src('core/module/client/cron/expire_payments.php'), 'paymentReconcile('));
check('payment.php reduced to Stripe', substr_count(src('core/module/client/payment.php'), "\n") < 400);
check('stripe handles async success', str_contains(src('core/module/client/payment.php'), 'checkout.session.async_payment_succeeded'));
check('login account throttle includes IP', str_contains(src('core/module/client/auth.php'), "'|' . (string) GetIP()") && str_contains(src('core/module/admin/login.php'), "'|' . (string) GetIP()"));
check('global limiter exempts payment callbacks', str_contains(src('int/int.php'), '$rateLimitExempt'));
check('api retry window exists', str_contains(src('core/module/client/api.php'), '$existingAgeSeconds'));
check('transfer duplicate guard exists', str_contains(src('core/module/client/transferfunds.php'), 'Duplicate transfer.'));
check('cron has no hard-coded timezone', !str_contains(src('core/module/client/cron/config.php'), 'Kuala_Lumpur'));
check('money migration registered', str_contains(src('core/module/admin/migrations/run_migration_cli.php'), '20261110_money_decimal_008.php'));

exit($failed === 0 ? 0 : 1);
```
Verification: `php tests/backend/round3_static_test.php` prints only `PASS` lines and exits 0.

### 12.2 Full verification sequence (run in this order, stop at the first failure)
1. Lint every changed PHP file: `git diff --name-only 7e8462c3 -- '*.php'` and `git ls-files --others --exclude-standard -- '*.php'`; run `php -l` on each; zero errors.
2. `php tests/backend/static_contract_test.php`, `php tests/backend/round3_static_test.php`, `php tests/backend/password_verifier_test.php`, `php tests/addfunds/addfunds_contract_test.php`: all exit 0.
3. Database-free suites: `npm run test:auth`, `test:massorder:php`, `test:affiliates`, `test:subscriptions`, `test:cron:timeout`, `test:performance:nplus1`, `test:neworder:php`, `test:orders:php`, `test:services:php`, `test:tickets:php`, `test:child-panels:php`, `test:handler-audit`, `test:admin-audit`, `test:settings:general`: all exit 0.
4. Database suites against `royalpanel_backend_test_*` only: `php tests/backend/migrations_integration_test.php`, `php tests/backend/migration_failure_test.php`, `php tests/backend/reset_concurrency_test.php`, `php tests/backend/receipt_access_test.php`, `php tests/backend/payment_settle_test.php`: all exit 0.
5. `php tools/schema_check.php` on the migrated test database: `Schema check passed`.

### 12.3 Sandbox acceptance (manual; required before enabling Billplz and ToyyibPay)
For each of Stripe (test mode), Billplz (sandbox host and sandbox API key; if the initiator is still hard-wired to `www.billplz.com`, use a small real payment instead), ToyyibPay (`sandbox_mode=1`), SenangPay, Curlec, Fiuu:
1. Top up the minimum amount; pay; confirm exactly one credit and one `client_report` row.
2. Replay the callback URL or webhook; confirm the balance does not change.
3. Close the browser right after paying (no return to the site); within one expire-cron run (or by running `php core/module/client/cron/expire_payments.php`) the payment must still be credited for Stripe, Billplz and ToyyibPay.
4. Pay with a referred customer; confirm one referral row for the referrer and one `referral_awards` row.
5. Check `logs/php_errors.log` for new errors after the run.

### 12.4 Rollout order (production)
1. `mysqldump --single-transaction --routines --default-character-set=utf8mb4 --result-file=backups\pre_round3.sql ...`, then test-restore it.
2. Put the panel in maintenance mode.
3. Apply migrations: `php core/module/admin/migrations/run_migration_cli.php --check`, then `--apply`, then `--check` (all `recorded, schema satisfied`).
4. Deploy the code from branch `backend-round3`. Run `php tools/schema_check.php`.
5. Leave maintenance mode. Watch `logs/php_errors.log` and the cron log for 30 minutes.
6. Only then run Step 3.7 (add 40 and 44 to `$certifiedGatewayIds`) after the sandbox acceptance in 12.3.

Rollback: code rollback is `git checkout 7e8462c3 -- <files>` or reverting the commits. The DECIMAL migration is not reversible in place; the rollback for it is restoring `backups\pre_round3.sql`. Do not restore if customers have already topped up since the migration without exporting those payments first.

### 12.5 Final commit
`git add tests/backend/round3_static_test.php BACKEND_ROUND3_IMPLEMENTATION_PLAN_2026-11-09.md && git commit -m "test: round 3 regression guards"`

---

## Done criteria
- All checks in 12.2 pass; sandbox acceptance 12.3 recorded for each enabled gateway.
- F-01 to F-16 closed or explicitly deferred in writing. F-17, F-18 and F-19 are low-risk and stay open; A4 items need owner decisions.
- Honest limits of this plan: SenangPay amount is still not independently verified (Step 4.2), Fiuu's signature formula needs a sandbox confirmation (Step 4.3), ToyyibPay's `billpaymentAmount` unit needs a sandbox confirmation (Step 2.1), and provider order submission (`local_auto_orders.php`) was not audited.
