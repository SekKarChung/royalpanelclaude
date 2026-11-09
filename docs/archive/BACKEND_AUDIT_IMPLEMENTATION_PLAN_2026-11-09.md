# RoyalPanel — Backend Audit & Detailed Implementation Plan

**Document ID:** RP-BACKEND-AUDIT-2026-11-09
**Date:** 2026-11-09 (Asia/Kuala_Lumpur)
**Repository:** `RoyalPanel_1462026` (git branch `backend-hardening`, working tree dirty)
**Audited code:** `C:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026`
**Runtime audited:** PHP 8.3.32 CLI/CGI, MariaDB 10.4.32, PHP built-in server + `dev_router.php`
**Database snapshot:** `chung_royalpanel` (68 tables, 971 clients, 2,746 orders, 1,455 services) — **treat as production**
**Writable test DB:** `royalpanel_audit_1109` (byte copy made for this audit)
**Audience:** an implementing model/engineer that follows instructions literally (no design decisions required)

> This plan is the **deliverable**. Sections 0–4 must be read before touching code. Section 5 is the
> findings register; Section 6 is the step-by-step implementation (grouped by file, exact snippets);
> Section 7 reconciles the live data; Section 8 lists non-bug improvements; Section 9 is the regression
> and acceptance gate. Every step ends with a **Verification** block — a step is not done until that
> block passes exactly as written.

---

## 0. How to execute this plan (rules for the implementing model)

1. **Read Section 4 (context map) completely first.** It tells you which globals (`$conn`, `$settings`,
   `$user`, `$currency`, `$route`, `$twig`, `$languageArray`), helpers (`getRow()`, `getRows()`,
   `countRow()`, `client_price()`, `balanceFormat()`, `rateFormat()`, `Logger::*`) and files are available
   in each context. Never introduce a framework, Composer package, autoloader or new service layer.
2. **Execute steps in numeric order.** Steps are ordered by dependency and risk: security → data integrity
   → order lifecycle → payments → crons → admin → client features → performance. A step may depend on an
   earlier step (stated inline as `Depends on: Step N`). Do not skip forward; later steps assume earlier
   ones are applied.
3. **One step = one commit.** Commit message format: `fix(backend): <STEP-ID> <short summary>`.
   After each step run its Verification block. If any command fails, **stop**, keep the change uncommitted,
   and report the exact failing command and output. Do not "fix forward" across steps.
4. **Edit precisely.** Each file section gives `CURRENT STATE`, `ACTION` (find/replace or insert location),
   `REPLACEMENT CODE` and `VERIFICATION`. When a replacement block is shown, replace exactly the quoted
   block; do not reformat surrounding code. Preserve the existing comment style and 4-space indentation.
5. **PHP safety rules for every edit:** run `php -l <file>` after each file. Never use `eval`, `extract`,
   `unserialize` on request data, `md5()`/`rand()` for security values, or string-interpolated SQL.
   All SQL values go through PDO prepared parameters; identifiers are validated against an allowlist.
6. **Database safety rules for every DB edit:** take a backup first (`mysqldump` command in Section 3),
   change schema only through the migration files created in the relevant step, run the provided SQL in a
   transaction where the step allows it, and verify the provided `SELECT` counts before/after.
   Never run `UPDATE`/`DELETE` on `chung_royalpanel` directly from this plan — the production migrations
   must be applied through the deployment path.
7. **Do not add dependencies, do not rename public routes, do not change DB enum values in place.**
   New status values require a migration that runs `ALTER TABLE ... MODIFY` preserving all rows (example in
   Step 20). Keep old values readable in every UI/report mapping.
8. **Feature flags:** where a behavior change can break existing deployments, the step says which
   `settings` column to add/use and the exact default. Ship code that is safe when the flag row is absent
   (`?? 1` style defaults).
9. **No secret values in code or logs.** Provider keys, SMTP passwords, cron secret and API keys must come
   from environment / DB, never literals. If a step requires a config value, it must be read from
   `getenv()` or the `settings` table.
10. **Definition of done for the whole plan:** all of Section 9 passes, the data reconciliation queries in
    Section 7 return the expected zero/normal values, and `git diff --stat` contains only files listed in
    the steps.

---

## 1. Executive summary

**Verdict: NOT production-ready.** The audit found **2 P0, 19 P1, 40 P2 and 14 P3 (75 unique) backend
defects**, of which several are active money/feature failures, not theoretical issues:

1. **P0 — the SMM API cannot place any order.** `action=add` reuses the `:price` named placeholder while PDO
   runs native prepares (`ATTR_EMULATE_PREPARES=false`), so every attempt throws `SQLSTATE[HY093]`, rolls back
   and returns status 114. Verified over HTTP 3/3. One-line-class fix (S-API-01) restores the entire reseller
   API.
2. **P0 — free balance via the Cardlink callback.** The callback verifies a bill that is decoupled from the
   credited payment row and never compares the verified amount; a pending row can be minted through the
   legacy `/funds-load-history` POST (no CSRF, any method id, predictable `time()` reference), then credited
   repeatedly with one paid bill (S-PAY-01, contain with S-PAY-00/S-PAY-02 first).
3. **P1 — active gateways lose money.** SenangPay (43) and Curlec (45) callbacks can never verify/credit in
   their current form (wrong amount source / wrong payment-link parameters), so clients are charged without
   being credited; Weepay is forgeable; Stripe webhooks read the wrong extras key. Only Billplz verifies
   soundly.
4. **P1 — provider sync can silently delete a provider's whole catalogue.** `cron/sync.php` treats an error
   response as an empty catalogue and sets every service of that provider to inactive; `providers.php`'s
   service-ID remap is dead code, so renamed provider services are "removed" instead. Combined with
   71.5% of orders already pointing at deleted services, historical orders/refills break.
5. **P1 — several core flows are simply broken at runtime:** `/admin/provider_logs` OOMs on a 407k-row/93.6 MB
   log table; `/admin/cron-sync` fatals at the 30 s limit; login brute-force limiting never engages; the
   `expire_payments` cron fatals so 58 pending payments never expire; paused subscriptions keep delivering and
   charging; drip-feed auto-cancel keeps the prepaid money; mass-order can overdraw. The existing test suite is
   mostly shallow pattern checks and passes the very code that fails at runtime.

The plan below fixes every P0/P1 first (containment path included), then P2/P3 by file with exact replacement
code and per-step verification, then reconciles the production data (93.6 MB log bloat, 58 stale payments,
1,963 orphaned orders, 503 loss-making services, 17 absurd prices), then defines the full acceptance matrix,
rollout and rollback. Executed in the given order, it closes all findings; no finding requires a new framework,
package or service.

---

## 2. Audit scope, coverage & evidence

### 2.1 Scope

In scope — every first-party PHP backend file that serves HTTP, AJAX, cron or CLI for the SMM panel,
plus the DB schema/migrations and process/scripts that run it:

| Area | Representative files | Count |
|---|---|---|
| Bootstrap / routing / security core | `index.php`, `int/int.php`, `int/config.php`, `int/scriptFunc/*`, `.htaccess`, `dev_router.php` | 40+ |
| Client controllers | `core/module/client/*.php` | ~90 |
| Admin pages | `core/module/admin/*.php` | ~40 |
| Admin AJAX handlers | `core/module/admin/ajax_handlers/*.php` | ~100 |
| Cron jobs & scheduler | `core/module/client/cron/*.php` | ~21 |
| Shared libraries | `core/lib/*.php` (DB, logging, payment flow, currency, page helpers, theme-builder backend) | ~50 |
| DB schema & migrations | `core/module/admin/migrations/*.php`, live `chung_royalpanel` schema | 38 |

Out of scope (deliberately, and why):
- Vendored third-party code: `core/lib/{stripe,paypal,mollie,coinbase,twig,phpmailer,…}`, `core/google/**`,
  `vendors/**`, `node_modules/**` — not first-party; upgrade separately.
- Front-end JS/CSS/Twig markup except where the backend contract is the defect (documented in the step).
- Theme-builder **editor UI** behaviour (already covered by the dedicated builder audits in this repo);
  its **backend PHP** is in scope (Steps 34–36).
- Infrastructure outside the repo (Apache/nginx tuning, PHP-FPM pool config) — recommendations only.

### 2.2 Method

1. **Static deep read** of every first-party backend file (8 parallel audit courses: auth-core, orders,
   payments, admin, crons, client-API, theme-builder backend, cross-cutting verification).
2. **Live runtime verification** against a byte-copy of the production snapshot: PHP 8.3 dev server through
   `dev_router.php`, authenticated client and admin walks, SMM API v2 calls, every cron CLI job, and
   DB-integrity SQL against the frozen snapshot.
3. **Evidence rules:** a defect is reported only if reachable from a real route/cron/CLI entry point and
   reproduced or proven from current code. Each finding carries the verbatim snippet and file:line.
4. **Existing test suites** were run to separate real defects from stale assumptions. Note: most historical
   suites are *pattern checks* (`grep`-style string assertions), so a green suite does **not** prove the
   feature works. Section 9 adds behavioral acceptance checks for every fixed step.

### 2.3 What was verified as working (do not regress)

- All 305 first-party PHP files pass `php -l` (PHP 8.3.32). No parse errors.
- Public routes render: `/`, `/services`, `/api`, `/login`, `/faq`, `/admin` (login), `/health`.
- Security headers present (CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy).
- `chung_royalpanel` has all 68 expected tables and every table has a primary key.
- Payment status enum already includes `'4'` (expiry) and the migration record exists.
- `child_panels.panel_domain` is already `VARCHAR(253)` in the live schema.
- Cron manager state file shows all 15 jobs completing HTTP 200 with no consecutive failures on the last
  supervised run (Oct 24) — the failures found in this audit are logic/robustness defects, not a dead cron.

## 3. Verification environment (reproducible harness)

The audit was performed on a **copy** of the production database so that live data was never mutated.
The implementing model must reproduce the same harness to validate every step.

### 3.1 Host prerequisites

| Component | Version used | Notes |
|---|---|---|
| PHP CLI/CGI | 8.3.32 (ZTS, `pdo_mysql`, `mbstring`, `curl`, `gd`, `openssl`) | PHP ≥ 8.2 is the code's declared minimum; production must be ≥ 8.2 |
| MariaDB / MySQL | MariaDB 10.4.32 | DB name `chung_royalpanel`, user `root`, empty password on the audit host |
| MySQL client binaries | `C:\xampp\mysql\bin\mysql.exe`, `mysqldump.exe` | Adjust paths for the target host |
| OS | Windows 11 (audit host) | Scripts below are PowerShell 7 |

### 3.2 One-time DB copy (safe, repeatable)

```powershell
# 1. Freeze a copy. chung_royalpanel is READ-ONLY from this point.
& C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -e "DROP DATABASE IF EXISTS royalpanel_audit_1109; CREATE DATABASE royalpanel_audit_1109 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
& C:\xampp\mysql\bin\mysqldump.exe -u root -h 127.0.0.1 --single-transaction --routines --triggers --events `
    --default-character-set=utf8mb4 --skip-add-locks --no-tablespaces chung_royalpanel `
  | & C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 --default-character-set=utf8mb4 royalpanel_audit_1109
& C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -N -e "SELECT COUNT(*) FROM royalpanel_audit_1109.orders;"   # expect 2746
```

**Rollback rule:** any step that changes the DB schema is first tested on `royalpanel_audit_1109`; production
rollback is a `mysqldump` taken immediately before applying the migration (Section 10).

### 3.3 Test accounts for authenticated flows (audit DB only)

The fresh dump has no usable password for the existing admin account, so the verifier created disposable
test credentials **in `royalpanel_audit_1109` only** (`artifacts/audit-2026-11-09/verify/setup_audit_db.sql`):

```sql
-- Run only against royalpanel_audit_1109
UPDATE settings SET recaptcha = 1, otp = 1, google = 1, site_maintenance = 2 WHERE id = 1;
-- existing admin (client_id 27): set a known bcrypt password, guarantee admin_access
UPDATE clients SET password = '<bcrypt hash of AuditPass123!>',
                   access = JSON_SET(COALESCE(NULLIF(access,''),'{}'), '$.admin_access', '1')
 WHERE client_id = 27;
-- disposable client accounts
INSERT INTO clients (first_name,last_name,email,username,password,balance,register_date,client_type,access,mail_verify,sms_verify)
VALUES ('Audit','Client','audit.client@example.test','auditclient','<bcrypt hash>',100.000000,NOW(),2,'{"admin_access":"0"}',2,2);
```

Login sequence used by the harness (both areas use a CSRF token rendered into the page):
1. `GET /auth` (client) or `GET /admin/login` (admin) with a cookie jar → scrape `name="csrf_token"` (client
   uses `csrf_token`; admin login uses `login_csrf_token`).
2. `POST /auth/login` with `username/password/csrf_token`; on success the response redirects to `/` and sets
   `PHPSESSID` (client). `POST /admin/login` sets `PHPSESSID` and redirects to `/admin/clients`.
3. The admin session additionally requires a client row whose `access` JSON contains `"admin_access"`.

### 3.4 Run the app locally (for behavioral verification of steps)

```powershell
$app = "C:\path\to\RoyalPanel_1462026"   # a COPY of the repo used for runtime tests
$env:APP_ENV        = "development"      # disables production env-var hard failures
$env:APP_DEBUG      = "true"             # display/log errors while testing
$env:DB_HOST        = "127.0.0.1"
$env:DB_NAME        = "royalpanel_audit_1109"
$env:DB_USER        = "root"
$env:DB_PASS        = ""
$env:APP_TIMEZONE   = "UTC"
$env:CRON_SECRET_KEY= "audit-cron-key-1109"
$env:ALLOWED_HOSTS  = "127.0.0.1:8011,localhost:8011"
php -d session.save_path="C:\temp\rp-sessions" -S 127.0.0.1:8011 dev_router.php   # cwd = $app
```

Notes:
- `int/config.php` requires `ALLOWED_HOSTS`, `DB_*`, `APP_TIMEZONE`, `CRON_SECRET_KEY` unless `APP_ENV=development`.
- The Twig compile cache directory (`core/temp/cache`) **must be writable by the PHP user** in production; if it
  is not, client pages die with a blank 200 response (see Step 2). On the sandboxed audit host `is_writable()`
  reports false, so the runtime copy used `cache => false`/a patched Twig cache guard — that is an
  environment limitation, not a production change.
- `php -S` does not read `.htaccess`; use `dev_router.php` so `/core/...` stays private and routes work.

### 3.5 Cron verification (against the audit DB only)

```powershell
$env:APP_ENV="development"; $env:DB_HOST="127.0.0.1"; $env:DB_NAME="royalpanel_audit_1109";
$env:DB_USER="root"; $env:DB_PASS=""; $env:APP_TIMEZONE="UTC"; $env:CRON_SECRET_KEY="audit-cron-key-1109"
cd core/module/client/cron
php api_orders.php ; php site_orders.php ; php check_subs_status.php ; php dripfeed.php
# expected: exit code 0 and a JSON/OK line; failures must be captured with `2>&1`
```

Never run `cron_manager.php` (it is an infinite loop) during verification; run individual jobs instead.

### 3.6 Existing test suites (green does not mean correct)

```powershell
php tests/run_all_tests.php                     # 6 code-review suites (pattern checks)
php tests/financial_race_conditions_test.php    # financial assertions
php tests/admin/admin_audit_test.php
php tests/payment_handlers/handler_audit_test.php
php tests/orders/orders_page_test.php
php tests/services/services_page_test.php
```

These suites are mostly string/pattern assertions over source files; they do **not** exercise HTTP, the DB or
concurrency. Section 9 therefore defines behavioral acceptance checks that must be run in addition.

### 3.7 Stop / clean up

```powershell
# stop the dev server (Ctrl+C in its console), then optionally drop the audit DB
& C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -e "DROP DATABASE IF EXISTS royalpanel_audit_1109;"
```

Do not delete `chung_royalpanel`; it is the production snapshot used for the integrity queries in Section 7.

---

## 4. Architecture & runtime context map (read before editing)

### 4.1 HTTP request lifecycle (client area)

```
Apache/mod_php ──RewriteRule──▶ index.php
  index.php
   1. ob_start + preview branch (builder preview only)                    index.php:1-160
   2. require core/lib/autoload.php, int/int.php, google/autoload,
      core/lib/menu_registry.php                                          index.php:74-78
   3. Logger::info("Frontend request started", …)                         index.php:169-179
   4. Parse $_SERVER["REQUEST_URI"] into $route[] (route[0]=page slug)    index.php:214-233
   5. Language selection ($_SESSION["lang"] / languages table)            index.php:242-300
   6. Route type + default route: guests → "auth", logged-in → "neworder" index.php:305-315
   7. Admin base-currency override when route[0]==="admin"                index.php:319-333
   8. "select-theme", "ref" redirect handlers                             index.php:338-387
   9. Menu resolution + maintenance-mode gate                             index.php:392-471
  10. require controller($route[0])  → core/module/client/<slug>.php      index.php:482
  11. Build menu/permission booleans, extra page data ($indexData)        index.php:493-1237
  12. Admin? → client/admin.php dispatches core/module/admin/<sub>.php    index.php:620-1000
      Else  → Twig render of core/temp/client/<theme>/<slug>.twig        index.php:1011-1105
  13. Global integrations / footer output                                 index.php:1300-1374
```

Practical rules:
- A client controller (`core/module/client/<slug>.php`) may only prepare data in `$GLOBALS["controllerData"]`
  or local variables consumed by the view; it must not `echo` (output is captured/discarded by the renderer).
  Several legacy controllers still echo — that is why some pages return 2-byte bodies (see Step 33).
- Anything reachable in a controller has these globals: `$conn` (LoggedPDO), `$settings` (settings row id=1),
  `$user` (clients row + `auth` + decoded `access`; `false` for guests), `$currency`, `$currencies`,
  `$twig`, `$route`, `$languageArray`, `$timezones`.
- `site_url($path)` builds URLs; `admin/...` paths are rewritten to `URL/ADMIN_URL/...` (`int/scriptFunc/fileroute.php:31`).
- `controller()`, `admin_controller()`, `view()`, `admin_view()` map slugs to files (same file).
- Unknown routes → 404 controller (`core/module/client/404.php`); custom pages table (`pages`) and custom menu
  items → `custom.twig`.

### 4.2 Admin request lifecycle

```
/admin[/<section>[/<action>[/<id>]]]
  → index.php → controller("admin") = core/module/client/admin.php
     • OTP gate (settings.otp==2 && user is admin && !otp_verified)      core/module/client/admin.php:13-36
     • Theme-builder JSON endpoints get 401 JSON instead of HTML redirect  admin.php:37-87
     • Valid admin session = access.admin_access && $_SESSION["neira_adminlogin"]  admin.php:71-95
     • require core/module/admin/<section>.php  (fallback index)          admin.php:96-116
  → section file either renders core/temp/admin/<section>.php view or
    handles POST / includes core/module/admin/ajax_handlers/<action>.php
```

- Standalone admin AJAX is routed through `/admin/ajax_data` → `core/module/admin/ajax_data.php`; it
  **centralizes** the admin auth check (no public actions), a per-action permission map, and a CSRF check
  (`core/module/admin/ajax_data.php:71-236`). Individual `ajax_handlers/*.php` files assume those checks
  already ran and must never be reachable directly (`.htaccess` line 84 denies `/core/*`).
- Admin menu/module visibility is controlled by the `modules` table (`status=2` means enabled) and by the
  per-admin `access` JSON permissions (`providers`, `payments`, `users`, …).
- Admin impersonation: `$_SESSION["admin_impersonation"]` + `/admin/clients/exit_impersonation`.

### 4.3 Cron architecture

```
start_royalpanel.ps1 / setup_cron_service.ps1 / start_cron_manager.bat
   → php core/module/client/cron/cron_manager.php   (long-running loop; CLI only for production)
        every second: for each due job, HTTP GET <BASE_URL>/core/module/client/cron/<file>?key=<CRON_SECRET_KEY>
        records last_run/last_status/last_duration/consecutive_failures in .cron_manager_state.json
        retries transient HTTP errors; logs to logs/cron_manager.log
   → each job: requires int/config.php (cron key check) + cron_lock.php (single instance) + own DB logic
```

| Job file | Interval | Responsibility |
|---|---|---|
| `scheduled_orders.php` | 60 s | dispatch scheduled orders whose time has come |
| `api_orders.php` | 60 s | submit paid API orders to providers (claim → send → status) |
| `site_orders.php` | 60 s | submit paid panel orders to providers |
| `dripfeed.php` | 60 s | run dripfeed batches |
| `local_auto_orders.php` | 120 s | local (scraped) provider auto orders / subscription child dispatch |
| `check_subs_status.php` | 300 s | poll subscription provider status, update posts/expiry/limit |
| `site_subscriptions.php` | 300 s | create renewal child orders for local subscriptions |
| `api_subscriptions.php` | 300 s | create renewal child orders for API subscriptions |
| `refill.php` | 300 s | submit refill requests |
| `cancelOrders_cron.php` | 300 s | cancel provider orders, refund partials |
| `balance_alert.php` | 600 s | low provider balance alerts |
| `expire_payments.php` | 1800 s | mark stale pending payments expired (`payment_status=4`) |
| `providers.php` | 1800 s | pull provider service lists, update services, insert `serviceapi_alert` rows |
| `sync.php` | 1800 s | price/min/max sync from provider API |
| `currency_update.php` | 3600 s | FX rates |
| `log_prune.php` | 86400 s | rotate/prune *file* logs (does **not** prune `serviceapi_alert`) |

Critical shared code: `cron_lock.php` (flock + PID file, stale takeover after 300 s),
`cron/config.php` (loads app config in CLI), `int/config.php:111-125` (cron key auth: all CLI executions get
`$_GET["key"]=$cronSecretKey`; HTTP `/cron/` requests must send `Authorization: Bearer <CRON_SECRET_KEY>`).

### 4.4 Data model map (money and state)

| Table | Key columns | Meaning / rules |
|---|---|---|
| `clients` | `client_id`, `balance` **DOUBLE**, `spent` double, `debit_limit` double, `client_type` ENUM('1','2') (1=suspended/deactivated, 2=active), `access` JSON (admin flags + permissions), `apikey`, `remember_token_hash`, `remember_token_expires`, `timezone` double offset | One row per customer/admin. `balance` is the authoritative wallet (float!). |
| `orders` | `order_status` ENUM('pending','inprogress','completed','partial','processing','canceled'), `order_charge` double, `order_profit` double, `api_charge`, `order_quantity` double, `order_remains`, `order_start`, `order_finish`, `order_extras`, `service_id`, `api_serviceid`, `order_request_key`, `subs/drip` columns | SMM order + optional dripfeed/subscription payload. `order_where` = site/api. |
| `services` | `service_id`, `service_price` double, `service_min/max`, `service_type` (1=active?), `service_package` (1,2,3,4,11-19), `service_api` (provider id), `api_service`, `api_detail` JSON, `sync_*` flags | Sellable catalog; `service_package>=11` = subscription family. |
| `service_api` | `id`, `api_name`, `api_url`, `api_key`, `balance` | External SMM provider credentials. |
| `payments` | `payment_status` ENUM('1','2','3','4') (1=pending, 2=? canceled/rejected, 3=completed, 4=expired), `payment_amount` DECIMAL(15,2), `payment_charged_amount`, `payment_bonus_amount`, `payment_gateway_txn_id` UNIQUE, `payment_privatecode` UNIQUE | Deposit records; completion credits `clients.balance`. |
| `payment_methods` | `id`, `method`, `status`, `type`, gateway credential columns | Gateway config; `status` controls visibility/enable. |
| `client_report` | `client_id, action, report_ip, report_date` | Human-readable audit trail shown as "funds load history". |
| `admin_logs`, `module_audit`, `payment_method_audit`, `guard_log`, `client_report` | audit rows | Audit logging targets; financial mutations must write one. |
| `tickets`, `ticket_reply`, `ticket_attachments`, `ticket_subjects` | status enum ('pending','answered','closed'), `canmessage` 1/2 | Support system. |
| `subscriptions` data lives **inside orders** (`subscriptions_id>0` rows + `subscriptions_parentid` child rows), plus `subscription_logs`. | | |
| `scheduled_orders` | `status` ENUM('scheduled','processing','submitted','canceled','failed'), `request_key`, `expected_charge` | Durable queue for the Scheduled Orders module. |
| `serviceapi_alert` | `id, service_id, serviceapi_alert, servicealert_extra, servicealert_date` | Provider-change log. **407,314 rows / 93.6 MB in production — no pruning.** |
| `settings` | one row id=1: site config, feature toggles (`*_verify`, `otp`, `recaptcha`, `site_maintenance`, `cache`), precision settings (`user_balance_precision`, `rate_rounding_precision`), `site_currency`, `site_theme`, `secret_key` | Global config read at boot. |
| `modules` | `id`, `status` (2=enabled, 1=disabled) | Feature switches: 8 Updates, 12 Completed Orders, 13 Scheduled Orders, 14 Mass Order Formatter. |
| `currency` | `id, name, symbol, value, inverse_value, status, nouse, default, sort_order` | `value` = USD→display multiplier; `nouse=2` means selectable. |
| `theme_layouts` / `theme_layout_versions` / `theme_builder_*` | builder drafts, versions, snapshots, preview links | Theme-builder backend state. |

**Money precision policy (target state, see Steps 18/19):** every stored amount is `DECIMAL(18,8)` or
`DECIMAL(15,2)`; in PHP compute with integers of minor units or with `round($x, 4)` at every step, never rely
on double accumulation. `clients.balance`/`orders.order_charge`/`order_profit`/`services.service_price` are
currently `DOUBLE` — that is the root cause of slow drift and is fixed by migration in Step 19; until then every
new write must go through `rateFormat()` / `balanceFormat()`-style rounding (4 decimals) and reconcile inside
the same transaction.

### 4.5 Auth & session model

- Session cookie `PHPSESSID`, 3 h inactivity timeout, `HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS
  (`int/int.php:79-118`). Session keys: `neira_userlogin` (1), `neira_userid`, `neira_adminlogin` (admin only),
  `csrf_token`, `lang`, `curid`, `otp_verified`, `admin_impersonation`.
- Client passwords: bcrypt (`$2y$…`); legacy fallback `md5(sha1(md5($pass)))` auto-upgrades to bcrypt on next
  login (`core/module/client/auth.php`, `core/module/admin/login.php:114-127`).
- Remember-me: random 32-byte token stored `sha256`-hashed in `clients.remember_token_hash` with
  `remember_token_expires`; cookies `u_id`, `u_remember`, `u_login`; validated in `int/int.php:203-225`.
  Admin accounts are explicitly excluded from remember-me auto-login. The `a_login` cookie is written but
  **never read** (dead code; see Step 8).
- Admin 2FA: `settings.otp==2` → 6-digit OTP e-mailed, 5-minute expiry, 5 attempts max (session
  `admin_otp`); **bypassed when the current IP equals `clients.login_ip`** (`admin/login.php:147-152`) — a
  weakness, see Step 8.
- CSRF: one global token `$_SESSION["csrf_token"]` (client) / `login_csrf_token` (admin login form). Admin AJAX
  enforces the token centrally in `ajax_data.php`; client-side forms must include
  `<input type="hidden" name="csrf_token" value="{{ csrf_token }}">` (Twig) or `$_SESSION["csrf_token"]`.
- External calls: `robot($url)` in `int/scriptFunc/grobot.php` performs cURL **with SSL verification disabled**
  and returns body; `SMMApi::action()` in `int/classes/smmapi.php` calls provider APIs.

### 4.6 Reusable patterns the implementing model must follow

```php
// 1. Transaction + row lock (financial mutation)
$conn->beginTransaction();
try {
    $stmt = $conn->prepare("SELECT balance FROM clients WHERE client_id=:id FOR UPDATE");
    $stmt->execute(["id" => $clientId]);
    $balance = (float)$stmt->fetchColumn();
    // validate, then:
    $upd = $conn->prepare("UPDATE clients SET balance = balance - :amount WHERE client_id = :id");
    $upd->execute(["amount" => $amount, "id" => $clientId]);
    if ($upd->rowCount() !== 1) { throw new RuntimeException("debit failed"); }
    $conn->commit();
} catch (Throwable $e) { if ($conn->inTransaction()) $conn->rollBack(); throw $e; }
```

```php
// 2. Admin guard (standalone admin script; prefer central ajax_data.php gate)
if (empty($_SESSION["neira_adminlogin"]) || (int)$_SESSION["neira_adminlogin"] !== 1
    || empty($user["access"]["admin_access"])) {
    http_response_code(403); exit("Forbidden");
}
```

```php
// 3. CSRF check (POST)
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    if (empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals($_SESSION["csrf_token"], (string)$_POST["csrf_token"])) {
        http_response_code(403); exit("Invalid CSRF token");
    }
}
```

```php
// 4. Structured logging (never echo errors to the response)
Logger::error("Payment credit failed", ["payment_id" => $paymentId, "error" => $e->getMessage()], "payment");
```

```php
// 5. Audit trail row (human-readable, shown in client/admin history)
$conn->prepare("INSERT INTO client_report (client_id, action, report_ip, report_date) VALUES (:c,:a,:ip,NOW())")
     ->execute(["c" => $clientId, "a" => "Refund order #" . $orderId . " amount " . $amount, "ip" => GetIP()]);
```

- DB access: procedural modules use `$conn->prepare(...)->execute([...])`; only use `getRow()/getRows()/countRow()`
  when the `where` keys are **literal strings**, never request input.
- Views: Twig templates with autoescape enabled; output escaping is `{{ value }}`, raw is `|raw` (avoid for user data).
- Feature toggles read from `$settings`: `2` = enabled, `1` = disabled for most settings columns; `modules.status`
  is `2` = enabled. Always default with `?? 1` so a missing row means "feature off".

### 4.7 Logging / observability

- `core/lib/debug.php` `Logger` writes JSON lines to `logs/errors.log` (+ `logs/cron.log` for category `cron`).
  Levels: `info|warn|error|fatal`; `Logger::cron()` for jobs; request id per request.
- `error_log()` calls with `[AUDIT]` prefixes also land in `logs/php_errors.log` (legacy; acceptable).
- Errors must never be displayed in production: `display_errors=0`, `error_reporting(0)` unless `APP_DEBUG=true`.
  A caught exception must be logged **and** surface a generic user-facing error — never a blank 200 page.
- Admin AJAX must return JSON with an HTTP status (`400/403/409/500`) and a `message`; never fatal.

### 4.8 Configuration & environment

`int/config.php` reads env vars: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `CRON_SECRET_KEY`,
`APP_TIMEZONE`, `ALLOWED_HOSTS`, `TRUSTED_PROXIES`, `RAPIDAPI_KEY`, `APP_ENV`, `APP_DEBUG`, `APP_LOG_LEVEL`,
`RATE_LIMIT_DRIVER`. Production refuses to boot when required variables are missing. `URL` is derived from
`HTTP_HOST`; `ADMIN_URL` = `admin`. `APP_ENV=development` supplies dev fallbacks and must never be set in
production.

## 5. Findings register (severity-ranked summary)

| ID | Sev | Area | File:line | One-line |
|---|---|---|---|---|
| F-CLIENTAPI-01 | **P0** | SMM API | `core/module/client/api.php:741-760, 904-922` | API `action=add` always fails (repeated `:price` placeholder + native prepares) → no API order can ever be placed |
| F-PAY-01 | **P0** | Payments | `core/module/client/payment.php:1094-1224` | Cardlink callback credits a caller-chosen pending row; verified bill/amount never bound → free balance |
| F-AUTH-01 | P1 | Auth | `core/module/client/auth.php:189-191`, `core/module/admin/login.php:301-303` | Login brute-force limiter erased every request (lockout never fires) |
| F-AUTH-03 | P1 | Auth | `auth.php:54-55` + `resetpassword.php:98` + `account.php:173` | Login hashes `htmlentities(password)` but reset/change hashes raw → permanent lockout |
| F-ORDERS-01 | P1 | Provider sync | `cron/sync.php:163-202` | Provider failure parsed as empty catalog → deactivates/hides all its services permanently |
| F-ORDERS-02 | P1 | Provider sync | `cron/providers.php:265-273,335-368` | `$remoteByName` never built → ID-remap dead; renamed provider service gets deactivated |
| F-ORDERS-03 | P1 | Orders | `core/module/client/massorder.php:270-334,444-445` | Mass-order debit has no `FOR UPDATE`/balance guard → concurrent overdraft |
| F-ADMIN-01 | P1 | Admin | `core/module/admin/dripfeeds.php:142-228` | Dripfeed cancel/complete refunds balance from unauthenticated GET (no CSRF) |
| F-PAY-02 | P1 | Payments | `core/module/client/funds-load-history.php:149-187` | Legacy POST creates pending payments for any method, no CSRF, predictable reference |
| F-PAY-03 | P1 | Payments | `core/module/client/curlec.php:9-47` | Curlec/Razorpay payment-link callback can never verify → paid clients stay uncredited |
| F-PAY-04 | P1 | Payments | `core/module/client/senangpay.php:6-73` | SenangPay callback reads amount the gateway never sends → amount mismatch, no credit |
| F-PAY-05 | P1 | Payments | `core/module/client/payment.php:3453-3466` | Weepay callback uses request-supplied secret + assignment typo → forgeable credit |
| F-BLD-01 | P1 | Builder | `core/lib/theme_builder_html_sanitizer.php:258-280` | Control-byte sanitizer bypass → stored XSS in published pages |
| F-BLD-02 | P1 | Builder | `core/module/admin/appearance.php:965-992` | Blog sanitizer allows unquoted `javascript:` → stored XSS on public blog |
| F-AUTH-02 | P2 | Auth | `core/module/client/verify.php:91-130` | Email/phone change without CSRF/current password → ATO chain |
| F-AUTH-04 | P2 | Auth | `core/module/client/google.php:3-6,56-98` | Google login runs when disabled; no OAuth state → login CSRF |
| F-AUTH-05 | P2 | Auth | `resetpassword.php:25-54` | Reset/verify tokens never expire; no throttle; CAPTCHA bypass |
| F-AUTH-06 | P2 | Auth | `int/int.php:4-8,57-77` | Client IP spoofable via blanket localhost proxy trust |
| F-AUTH-07 | P2 | Auth | `core/module/admin/manager.php:11-24,82-107` | `/admin/manager/*` no role check, `$$key` injection, undefined license key |
| F-AUTH-08 | P2 | Auth | `core/module/client/broadcast.php:11-16` | `instanceof PDO` vs `LoggedPDO` → broadcast popups permanently dead |
| F-CLIENTAPI-02 | P2 | API | `api.php:448-457,719-735,870-898` | API drip-feed charged for N runs but persisted as one-shot |
| F-CLIENTAPI-03 | P2 | API | `api.php:157-163,203-207` | Dripfeed status endpoint returns subscription status → always "Active" |
| F-CLIENTAPI-04 | P2 | API | `api.php:637-659` | `deny_duplicates` bypass + no idempotency key → double debit on retry |
| F-CLIENTAPI-05 | P2 | API | `api.php:674-681,890` | `$subscriptions_status` undefined → NULL into NOT NULL enum (strict-mode failure) |
| F-ORDERS-04 | P2 | Orders | `cron/api_orders.php:328-343,497-524` | Ambiguous provider timeout auto-retried → duplicate provider orders |
| F-ORDERS-05 | P2 | Orders | `cron/api_orders.php:162-171` | Stale-claim recovery skips rows with prior provider error → stuck `cronprocessing` |
| F-ORDERS-06 | P2 | Orders | `cron/providers.php:265-273,404-478` | Price/limit alerts + loss detection never fire (old value overwritten, price not selected) |
| F-ORDERS-07 | P2 | Orders | `cron/providers.php:479-496` | Already-passive services re-alerted every run → 407k-row/93 MB table |
| F-ORDERS-08 | P2 | Orders | `core/lib/neworder_page.php:315-321` | Drip-feed accepted for services that don't support it; money lost on cancel |
| F-ORDERS-09 | P2 | Orders | `massorder.php:298-327,405-440` | Mass-order rows omit `order_url_norm` → duplicate guard bypass |
| F-ORDERS-10 | P2 | Orders | `cron/local_auto_orders.php:2596-2603,2720-2727` | Undefined `$newBal` zeroes balance → one subscription child per run |
| F-ADMIN-02 | P2 | Admin | `core/module/admin/guard_logs.php:12-27` | Guard-log audit rows deleted over GET without CSRF |
| F-ADMIN-03 | P2 | Admin | `ajax_handlers/module_{balance,cache,child,ref}.php` | 4 module modals never save (missing csrf_token) |
| F-ADMIN-04 | P2 | Admin | `core/module/admin/manager.php:199-225` | Proxy add/delete without role check or CSRF; login fatals on undefined constant |
| F-ADMIN-05 | P2 | Admin | `core/module/admin/login.php:31-48,301-303` | Admin login limiter wiped every attempt (duplicate of F-AUTH-01 admin half) |
| F-ADMIN-06 | P2 | Admin | `core/module/admin/services.php:474-475` | Add-Service accepts price ≤ 0 → negative-price service mints balance |
| F-ADMIN-07 | P2 | Admin | `core/module/admin/dripfeeds.php:149-211` | Dripfeed refund TOCTOU → double refund |
| F-ADMIN-08 | P2 | Admin | `reports.php:193,224,494`, `manager.php:136` | Internal credit ledger counted as income → +21.1% revenue overstatement |
| F-PAY-06 | P2 | Payments | `core/lib/payment_flow.php:158-161,254-270` | A failed notification permanently discards a later genuine success |
| F-PAY-07 | P2 | Payments | `transferfunds.php:3-6` | Transfer-funds switch inverted (enabled=2 redirects home) |
| F-PAY-08 | P2 | Payments | `core/module/admin/payments.php:112-162` | Bank-payment confirm double-credit race (no row lock) |
| F-PAY-09 | P2 | Payments | `payment.php:1400-1406` | Stripe webhook reads wrong extras key → every webhook 500 |
| F-PAY-L1 | P2 | Payments | `payment.php:446-466` | Paywant HMAC computed but never compared, undefined `$apiKey` (latent; trimmed from findings file) |
| F-BLD-03 | P2 | Builder | `appearance.php:5206-5259` | Announcement sanitizer allows unquoted handlers → stored XSS on /neworder |
| F-BLD-04 | P2 | Builder | `appearance.php:5157` | Theme file editor always empty; Update can wipe template |
| F-BLD-05 | P2 | Builder | `appearance.php:1889-1918` | `faq-accordion` queries non-existent table; published block always empty |
| F-ADMIN-09 | P3 | Admin | `admin/orders.php:2096-2118`, `settings.php:2183,2306` | CSRF tokens accepted from URL query (leaks session-wide token) |
| F-CLIENTAPI-06 | P3 | API | `api.php:423-427` | Package services dispatched with quantity 1 |
| F-CLIENTAPI-07 | P3 | API | `core/module/client/ajax_data.php:36-100` | `/ajax_data` unauthenticated → fatal/empty body |
| F-CLIENTAPI-08 | P3 | API | `ajax_data.php:100` | N+1 discount queries per service row |
| F-CLIENTAPI-09 | P3 | API | `api.php:564-600,892` | Subscription min/max/posts not validated; `old_posts` dropped |
| F-CLIENTAPI-10 | P3 | API | `api.php:432-438,664-671` | Comment billing counts blank lines not delivered |
| F-BLD-06 | P3 | Builder | `core/lib/layout_renderer.php:887-918` | Base-node overrides double-escaped |
| F-BLD-07 | P3 | Builder | `core/lib/theme_builder_pages.php:296-324` | `pages` query repeated (N+1) |
| F-BLD-08 | P3 | Builder | `appearance.php:86-97` | Page delete leaves builder version history |

Runtime/data findings (verifier + Lead): see Section 6.8 and Section 7; they are numbered `F-VER-*`/`F-DATA-*`.

---

### 5.2 Additional findings — cron/scheduler, runtime verification, data integrity

| ID | Sev | Area | File:line | One-line |
|---|---|---|---|---|
| F-CRONS-01 | P1 | Subscriptions | `cron/check_subs_status.php:119-125,607-623` | Paused "Subscription reselling" keeps delivering + charging and is silently re-activated |
| F-CRONS-02 | P1 | Dripfeed | `cron/dripfeed.php:210-232` | Auto-cancel after 3 failures loses the prepaid undelivered runs (no refund) |
| F-CRONS-03 | P1 | Scheduler | `cron/cron_manager.php:191,228-294` | Proc I/O deadlock (stderr pipe), unused timeout, failed jobs recorded as OK |
| F-CRONS-04 | P2 | Scheduler | `cron/scheduled_orders.php:154-162`, `cron/api_subscriptions.php` | PHP-timezone timestamps compared with MySQL `NOW()` → orders fire hours early/late |
| F-CRONS-05 | P2 | Scheduler | `cron/cron_lock.php:62-105` | CronLock kills a live job after 5 min; stale PID after reboot can kill an unrelated process; fails open |
| F-CRONS-06 | P2 | Subscriptions | `cron/api_subscriptions.php:146-180,491-503` | No stale-claim recovery → paid subscription stuck in `cronprocessing` forever; retry can duplicate provider subscription |
| F-CRONS-07 | P2 | Subscriptions | `cron/check_subs_status.php:409-438` | Delivered posts dropped for free when balance < charge (no ledger/alert, retried forever) |
| F-CRONS-08 | P2 | Subscriptions | `cron/check_subs_status.php:278-282` | Raw provider status written into `order_status` enum → error 1265, delivered posts never recorded |
| F-CRONS-09 | P3 | Subscriptions | `cron/api_subscriptions.php:164-273` | Disabled-service guard unreachable → subscriptions on removed services stay active forever |
| F-CRONS-10 | P3 | Ledger | `cron/check_subs_status.php:425-433`, `cron/site_subscriptions.php:165-183` | Cron balance mutations bypass `client_report` → reconciliation cannot match balance vs ledger |
| F-CRONS-11 | P3 | Scheduler | `cron/log_prune.php:37-71` | Auth skipped when config missing; silent success when `shell_exec` disabled/failed |
| F-VER-01 | **P0** | API (dup F-CLIENTAPI-01) | `api.php:904-920,741-757` | API add_order 100% fails on HY093 (same root cause as S-API-01) |
| F-VER-02 | P1 | Admin | `admin/provider_logs.php:13-15` | `/admin/provider_logs` OOM on 407k-row/93.6 MB table (no LIMIT) |
| F-VER-03 | P1 | Admin | `admin/cron-sync.php:8-25,110-121` | `/admin/cron-sync` runs 20 synchronous provider syncs in a web request → 30 s fatal, `die` on malformed data |
| F-VER-04 | P1 | Orders | `client/order.php:5-12`, `api.php:228-240` | 71.5% of orders orphaned by deleted services → order detail redirects, API refill fails |
| F-VER-05 | P2 | Auth (dup F-AUTH-01) | `auth.php:189-191`, `admin/login.php:301-303` | Login limiter erased every attempt (same as S-AUTH-01) |
| F-VER-06 | P2 | Client | `client/funds-load-history.php:31-37` | `json_decode()` on JSON-column array → TypeError → 2-byte blank page |
| F-VER-07 | P2 | Admin | `admin/reports.php:570-586` | Ticket stats query uses non-existent `last_update` column, silently falls back |
| F-VER-08 | P2 | Cron | `cron/expire_payments.php:43` | Requires web bootstrap → Twig class fatal; 58 pending payments never expire |
| F-LEAD-07 | P3 | Admin | `admin/fetch.php:8-19` | Undefined `SCRIPTAPI` constant fatal; no input/CSRF guard |
| F-LEAD-08 | P3 | Auth | `auth.php:56-71`, `scriptFunc/grobot.php` | reCAPTCHA called on every login even when disabled; no timeout; TLS verify off |
| F-LEAD-01 | P2 | Bootstrap | `int/int.php:250-258` | Unwritable Twig cache dir → blank HTTP 200 storefront with only a log fatal |
| F-LEAD-02 | P3 | Bootstrap | `index.php:454-471` | Hard-coded maintenance-mode username bypass (`medyabenim`) |
| F-LEAD-03 | P1 | Data/DB | DB-wide | 503 services priced below provider cost, 17 absurd prices (1e13), 1 zero price; no guard on order placement |
| F-LEAD-04 | P2 | Data/DB | DB-wide | `serviceapi_alert` 407,314 rows/93.6 MB with no DB pruning (file-only `log_prune`) |
| F-LEAD-05 | P3 | Data/DB | `schema_migrations` | Three CLI-only migrations are not recorded (`scheduled_orders_001`, `child_panels_integrity_002`, `neworder_integrity_003`) — effects already present, records missing |
| F-LEAD-06 | P2 | Data/DB | DB-wide | Money stored as `DOUBLE` (`clients.balance`, `orders.order_charge`, `services.service_price`); 26 indexes on `orders` (2.8 MB index vs 1.5 MB data); `clients.apikey` is TEXT with no index (full scan per API call) |

**Totals after de-duplication:** **2 × P0, 19 × P1, 40 × P2, 14 × P3 = 75 unique defects**, plus 17 improvement items
(Section 8) and 10 data-reconciliation workstreams (Section 7). A few IDs were re-numbered or trimmed late in the audit (Paywant = F-PAY-L1; cron cleanup/ledger and the two verifier P3s keep their earlier IDs) — every fix still appears verbatim in Section 6 and the evidence files.

---

## 6. Implementation steps (execute in the order listed)

### 6.0 Execution order

1. **Containment (do first, 30 min):** S-PAY-01, S-PAY-02 (stop free money), then disable passive gateways at DB level via Step S-PAY-00.
2. **Broken core features:** S-API-01, S-AUTH-01, S-ORD-01, S-ORD-02, S-ORD-03.
3. **Financial correctness:** S-ADM-01, S-PAY-03, S-PAY-04, S-PAY-05, S-ADM-02, S-ADM-03.
4. **Security hardening:** S-AUTH-02..07, S-ADM-04, S-ADM-05, S-BLD-01, S-BLD-02, S-BLD-03.
5. **Feature correctness / data integrity:** S-API-02..05, S-ORD-04..10, S-ADM-06..09, S-PAY-06..10, S-BLD-04, S-BLD-05.
6. **Runtime defects & performance:** Section 6.8 (provider_logs OOM, cron-sync timeout, empty pages, N+1, payload size, index hygiene, log bloat).
7. **Data reconciliation:** Section 7 (run after code steps, before go-live).
8. **Full acceptance:** Section 9.

Every step below is one commit. `Depends on` lists steps that must already be applied.

### 6.1 Bootstrap, auth & security core

#### S-PAY-00 — Disable all non-certified gateways before deploying (config step, no code)
**Severity:** P0 containment · **Findings:** F-PAY-01..07, F-PAY-10 · **Depends on:** none
**File:** database `payment_methods` (production, via admin UI or SQL after backup)
**Current state:** Only SenangPay(43), Billplz(44), Curlec(45) are `method_type=2 AND method_visible=1`; passive/hidden gateways still expose *callback endpoints* that credit balances (Cardlink, Weepay, Paywant, 2checkout, Paytr…) because `payment.php:15-29` only checks that the `method_get` row exists.
**Action:** Before any code deploy, set every gateway that is not in the certified set `{26,40,43,44,45,46}` to disabled and keep it disabled until its step is applied. Certified set = Stripe, ToyyibPay, SenangPay, Billplz, Curlec, Fiuu. Also make `funds-load-history` unusable via S-PAY-02 in the same release.
**Replacement code (SQL, run on a backup first; this only flips config rows):**
```sql
-- Containment only. Reversible. Run on production AFTER mysqldump and BEFORE code deploy.
UPDATE payment_methods SET method_type = 1, method_visible = 0
 WHERE id NOT IN (43,44,45);           -- 26/40/46 stay passive too until S-PAY-06/10
SELECT id, method_name, method_type, method_visible FROM payment_methods ORDER BY id;
```
**Verification:**
- `SELECT COUNT(*) FROM payment_methods WHERE method_type=2 AND method_visible=1;` → `3` (43,44,45).
- As a client, `/addfunds` shows only those three methods (`grep -o 'payment/[a-z0-9_]*'` on the HTML).
- `GET /payment/cardlink` still returns a page (route existence is not method config) — containment must come from S-PAY-02; do not skip it.

#### S-AUTH-01 — Fix login rate limiter (client + admin)
**Severity:** P1 · **Findings:** F-AUTH-01, F-ADMIN-05 · **Depends on:** none
**File:** `core/module/client/auth.php`, `core/module/admin/login.php`
**Current state:** In both handlers the attempt file is written at the top of the POST branch, but `@unlink($rateLimitFile)` sits *outside* the success/failure branches, so every failed attempt deletes its own counter. The `>=5` lockout can never trigger.
**Context injection:** Files are included by `index.php:482` (client, route `auth`) / `core/module/client/admin.php:104` (admin). They already have `$_SESSION`, `GetIP()`, `Logger`, `$conn`, `$settings`, `site_url()`. `$rateLimitFile` is defined in the same POST branch (`sys_get_temp_dir().'/login_ratelimit_'.md5(GetIP()).'.lock'`).
**Action 1 — client (`core/module/client/auth.php`):** find
```php
            header("Location:" . site_url(""));
            $insert = $conn->prepare(
```
replace with
```php
            @unlink($rateLimitFile); // successful login: clear attempt counter
            header("Location:" . site_url(""));
            $insert = $conn->prepare(
```
then find (end of file)
```php
            exit;
        }
        // Clear rate limit file on successful login
        }
        @unlink($rateLimitFile);
    } // end non-CSRF-error block
```
replace with
```php
            exit;
        }
    } // end non-CSRF-error block
```
**Action 2 — admin (`core/module/admin/login.php`):** find
```php
                        header("Location: " . site_url("admin"));
                        exit();
```
replace with
```php
                        @unlink($rateLimitFile); // successful admin login: clear attempt counter
                        header("Location: " . site_url("admin"));
                        exit();
```
then find
```php
        // Clear rate limit file on successful login
        }
        @unlink($rateLimitFile);
```
replace with
```php
        }
```
**Action 3 — make CAPTCHA unconditional after the first failure (both files).** Client `auth.php` find
```php
        if (
            $settings["recaptcha"] == 2 &&
            $captcha_control->success == false &&
            $_SESSION["recaptcha"]
        ) {
```
replace with
```php
        if (
            $settings["recaptcha"] == 2 &&
            (empty($captcha_control) || empty($captcha_control->success))
        ) {
```
(Admin `login.php:58` already checks `!$captchaValid` inside `!empty($_SESSION["recaptcha"])`; remove the `&& !empty($_SESSION["recaptcha"])` condition on line 76 so a fresh session also needs CAPTCHA when `recaptcha==2`.)
**Verification:**
- `php -l core/module/client/auth.php && php -l core/module/admin/login.php`
- Start dev server, keep one cookie jar: `GET /auth` (scrape `csrf_token`), then `POST /auth/login` with a wrong password 6×. Attempts 1–5 give "information does not match"; attempt 6 gives **"Too many login attempts. Please try again later."**
- Same for `GET /admin/login` (`login_csrf_token`) with 6 wrong POSTs → 6th says "Too many login attempts…".
- Delete the temp lock file between tests (`Remove-Item $env:TEMP\login_ratelimit_*.lock -Force`).

#### S-AUTH-02 — Stop HTML-encoding passwords (login/signup/reset/account must hash the same bytes)
**Severity:** P1 · **Findings:** F-AUTH-03 · **Depends on:** S-AUTH-01 (same handler file, rebase carefully)
**File:** `core/module/client/auth.php:54-55`, `core/module/client/signup.php:37-38`, `core/module/client/resetpassword.php:82,98`, `core/module/client/account.php:149,173`
**Current state:** login+signup apply `htmlentities()` before bcrypt; reset/account hash the raw POST value. Any password containing `& < > " '` or non-ASCII set at reset/change becomes unloginable (and `&&&&` passes the 8-char rule as 4 chars after encoding).
**Context injection:** All four files already include `$languageArray`, `$conn`, `$user`, `$settings`; `password_hash(..., PASSWORD_BCRYPT)` is used everywhere. Do not change stored hash format.
**Action — normalize to "raw bytes everywhere".**
1. `auth.php`:
```php
-        $username = htmlentities($_POST["username"]);
-        $pass = htmlentities($_POST["password"]);
+        $username = trim((string) ($_POST["username"] ?? ""));
+        $pass = (string) ($_POST["password"] ?? "");
```
2. `signup.php`:
```php
-  $pass           = htmlentities($_POST["password"]);
-  $pass_again     = htmlentities($_POST["password_again"]);
+  $pass           = (string) $_POST["password"];
+  $pass_again     = (string) $_POST["password_again"];
```
   (Leave `first_name/last_name/email/username/phone` HTML-encoding untouched in this step — they are output-escaped elsewhere and changing them would alter stored identifiers.)
3. `resetpassword.php` (new password + confirm):
```php
-  $new_pass     = htmlentities($_POST["new_password"]);
-  $new_pass_2   = htmlentities($_POST["new_password_again"]);
+  $new_pass     = (string) ($_POST["new_password"] ?? "");
+  $new_pass_2   = (string) ($_POST["new_password_again"] ?? "");
```
   and at the UPDATE keep `password_hash($new_pass, PASSWORD_BCRYPT)`.
4. `account.php` change-password branch:
```php
-        $new_pass  = htmlentities($_POST["new_password"]);
-        $new_pass2 = htmlentities($_POST["new_password_again"]);
-        $current   = htmlentities($_POST["current_password"]);
+        $new_pass  = (string) ($_POST["new_password"] ?? "");
+        $new_pass2 = (string) ($_POST["new_password_again"] ?? "");
+        $current   = (string) ($_POST["current_password"] ?? "");
```
**Legacy compatibility:** users whose stored bcrypt hash was created from an HTML-encoded value can still sign in only with the encoded form; therefore add a one-time-login fallback in `auth.php` **after** the normal `password_verify` fails:
```php
            if (!$passwordOk && strpos($row["password"] ?? '', '$2y$') === 0) {
                // Legacy rows created when signup HTML-encoded the password.
                $encoded = htmlentities($pass, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                if ($passwordOk = password_verify($encoded, $row["password"])) {
                    $conn->prepare("UPDATE clients SET password=:pw WHERE client_id=:id")
                         ->execute(["pw" => password_hash($pass, PASSWORD_BCRYPT), "id" => $row["client_id"]]);
                }
            }
```
(Do not log either candidate password.)
**Verification:**
- `php -l` all four files.
- Audit DB: register a user with password `Abc&1234`; `SELECT password FROM clients WHERE username='<u>';` is a `$2y$` hash; login with `Abc&1234` succeeds; reset that user's password to `Xy&5678`, log in with the new one succeeds (before fix: reset reported success but login failed).
- `php -r "var_dump(htmlentities('Abc&1234') === 'Abc&1234');"` → `bool(false)` (documents the old failure mode).

#### S-AUTH-03 — Require CSRF + current password to change email/phone (`/verify/edit`)
**Severity:** P2 · **Findings:** F-AUTH-02 · **Depends on:** none
**File:** `core/module/client/verify.php` (branch at line 91) + `core/temp/client/Perfect/verify.twig` (two forms) + any other active theme copy under `core/temp/client/<theme>/verify.twig`
**Current state:** `POST /verify/edit` updates `clients.email`/`telephone` with no CSRF token and no password confirmation. Because password reset mails the token to the account e-mail, this chains into account takeover.
**Context injection:** `$user` is the logged-in client row (includes `password`); `$_SESSION['csrf_token']` is global; `$languageArray` provides messages; Twig has autoescape.
**Action — replace the branch opener:**
```php
-elseif(route(1) == "edit" && $_POST):
+elseif(route(1) == "edit" && $_POST):
+    if (empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
+        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
+        $error = 1;
+        $errorText = "Invalid security token. Please refresh and try again.";
+    } elseif (empty($_POST["current_password"])
+        || !password_verify((string) $_POST["current_password"], (string) ($user["password"] ?? ""))) {
+        $error = 1;
+        $errorText = "Enter your current password to change your e-mail or phone.";
+    } else {
```
(close the extra `}` at the end of the `route(1)=="edit"` branch — the branch currently ends before the next `elseif`; the added `} else {` requires no further change because the update code is already inside that branch.)
**Twig edits:** in both forms in `verify.twig` add
```twig
<input type="hidden" name="csrf_token" value="{{ csrf_token }}">
<input type="password" name="current_password" class="form-control" placeholder="Current password" required>
```
**Verification:**
- `php -l core/module/client/verify.php`.
- Logged-in as client: `POST /verify/edit` with `email=x@y.z` and **no** token → response contains "Invalid security token" and `SELECT email FROM clients WHERE client_id=<id>` unchanged.
- With token but no `current_password` → "Enter your current password…"; with correct password → email updates.

#### S-AUTH-04 — Google login: honor the disabled switch, add OAuth `state`, regenerate session
**Severity:** P2 · **Findings:** F-AUTH-04 · **Depends on:** none
**File:** `core/module/client/google.php` (lines 3-6, 56-64, 75-98)
**Current state:** `require PATH.'/core/temp/404.php'` does not exit, so Google OAuth starts even with `settings.google=1`; no `state` is set/validated; no `session_regenerate_id`; suspended accounts accepted.
**Context injection:** `$settings`, `Google\Client` instance (`$client`), `$conn`, `$user`, `royalpanel_setcookie()`. The file is routed from `index.php:482`.
**Action:**
1. Replace the disabled branch (top of file) with:
```php
if ((int) ($settings["google"] ?? 1) !== 2) {
    require PATH . '/core/temp/404.php';
    exit;
}
```
2. In the authorize-URL branch (before `header('Location: '.$authUrl)`), add:
```php
$_SESSION["google_oauth_state"] = bin2hex(random_bytes(16));
$client->setState($_SESSION["google_oauth_state"]);
```
3. In the callback branch (before exchanging the code at `$client->fetchAccessTokenWithAuthCode(...)`), add:
```php
$returnedState = (string) ($_GET["state"] ?? "");
if (empty($_SESSION["google_oauth_state"])
    || !hash_equals((string) $_SESSION["google_oauth_state"], $returnedState)) {
    unset($_SESSION["google_oauth_state"]);
    header("Location:" . site_url(""));
    exit();
}
unset($_SESSION["google_oauth_state"]);
```
4. Immediately before setting `$_SESSION["neira_userlogin"]` in the callback, add:
```php
session_regenerate_id(true);
if ((int) ($row["client_type"] ?? 0) === 1) {
    header("Location:" . site_url("logout"));
    exit();
}
```
**Verification:**
- `php -l core/module/client/google.php`.
- With `settings.google=1` (disabled): `GET /google` → **404**, no redirect to accounts.google.com.
- With `google=2`: first `GET /google` → 302 with non-empty `state=`; direct `GET /google?code=x&state=y` (without prior session state) → redirect to `/`, no token exchange.

#### S-AUTH-05 — Expire reset/verify tokens, throttle requests, enforce CAPTCHA
**Severity:** P2 · **Findings:** F-AUTH-05 · **Depends on:** none
**File:** `core/module/client/resetpassword.php`, `core/module/client/verify.php`, migration file `core/module/admin/migrations/20261109_auth_token_expiry_001.php` (new)
**Current state:** `reset_log` / `verify_log` have no timestamp, so links work forever; unlimited requests each send SMS/e-mail; CAPTCHA is only checked when a response is submitted.
**Action 1 — create migration** (follow the pattern of `core/module/admin/migrations/20260713_currency_catalogue_001.php`: `declare(strict_types=1);` then use `$conn->exec()` in a try/catch, and the runner records it in `schema_migrations`):
```php
<?php
declare(strict_types=1);
$cols = $conn->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reset_log' AND COLUMN_NAME='created_at'")->fetchColumn();
if ($cols === false) {
    $conn->exec("ALTER TABLE reset_log ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
}
$cols = $conn->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='verify_log' AND COLUMN_NAME='created_at'")->fetchColumn();
if ($cols === false) {
    $conn->exec("ALTER TABLE verify_log ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
}
echo "[OK] auth token timestamps available\n";
```
**Action 2 — `resetpassword.php` token validation** (line ~25):
```php
-   $search = $conn->prepare("SELECT * FROM reset_log WHERE token=:token && type=:type");
-   $search->execute(array("token"=>route(1),"type"=>1 ));
+   $search = $conn->prepare(
+       "SELECT * FROM reset_log WHERE token=:token AND type=1
+          AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE)"
+   );
+   $search->execute(array("token"=>route(1)));
```
**Action 3 — CAPTCHA** (line ~47): replace the `elseif( $captcha && ... )` condition with
```php
} elseif ($settings["recaptcha"] == 2 && (empty($captcha_control) || empty($captcha_control->success))) {
```
**Action 4 — request throttle:** before sending the mail/SMS in the request branch, add
```php
$rlKey = sys_get_temp_dir() . '/reset_req_' . md5((string) ($row["client_id"] ?? "0"));
$recent = is_file($rlKey) ? (int) @file_get_contents($rlKey) : 0;
if ($recent > 0 && time() - $recent < 600) {
    // generic response, no mail/SMS
    $successText = $languageArray["error.resetpassword.success"];
} else {
    @file_put_contents($rlKey, (string) time(), LOCK_EX);
    // existing sendMail()/SMSUser() + INSERT reset_log code
}
```
**Verification:**
- Apply migration on audit DB; `SHOW COLUMNS FROM reset_log LIKE 'created_at';` → one row.
- Insert a token with `created_at = NOW() - INTERVAL 2 HOUR`; `GET /resetpassword/<token>` → invalid-token branch (no step 2 page).
- Submit 3 reset requests for the same user within a minute → only the first writes `reset_log`/sends mail.

#### S-AUTH-06 — Restrict proxy trust to configured proxies and validate headers
**Severity:** P2 · **Findings:** F-AUTH-06 · **Depends on:** none
**File:** `int/int.php` (function `royalpanel_is_trusted_proxy()`, lines 4-33; `royalpanel_get_client_ip()` lines 57-77)
**Current state:** `REMOTE_ADDR=127.0.0.1/::1` is always trusted; `CF-Connecting-IP`/`X-Forwarded-For`/`X-Real-IP` then decide the client IP. Behind same-host nginx/Cloudflare every request is `127.0.0.1`, so any user can spoof IP → rate-limit bypass, forged payment IPs, and the admin-OTP "same IP" shortcut.
**Action — replace the two functions:**
```php
function royalpanel_is_trusted_proxy(): bool {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $remoteAddr = $_SERVER["REMOTE_ADDR"] ?? "";
    if ($remoteAddr === "") {
        return $cache = false;
    }
    $trusted = getenv("TRUSTED_PROXIES");
    if ($trusted === false || $trusted === "") {
        return $cache = false; // explicit opt-in only
    }
    foreach (explode(",", $trusted) as $cidr) {
        $cidr = trim($cidr);
        if ($cidr === "") continue;
        if (strpos($cidr, "/") === false) {
            if ($remoteAddr === $cidr) return $cache = true;
            continue;
        }
        [$subnet, $bits] = explode("/", $cidr);
        $bits = (int) $bits;
        $remoteLong = ip2long($remoteAddr);
        $subnetLong = ip2long($subnet);
        if ($bits > 0 && $bits <= 32 && $remoteLong !== false && $subnetLong !== false) {
            $mask = -1 << (32 - $bits);
            if (($remoteLong & $mask) === ($subnetLong & $mask)) {
                return $cache = true;
            }
        }
    }
    return $cache = false;
}

function royalpanel_get_client_ip(): string {
    if (royalpanel_is_trusted_proxy()) {
        if (!empty($_SERVER["HTTP_CF_CONNECTING_IP"])
            && filter_var($_SERVER["HTTP_CF_CONNECTING_IP"], FILTER_VALIDATE_IP) !== false) {
            return $_SERVER["HTTP_CF_CONNECTING_IP"];
        }
        if (!empty($_SERVER["HTTP_X_FORWARDED_FOR"])) {
            $ips = array_values(array_filter(array_map("trim", explode(",", $_SERVER["HTTP_X_FORWARDED_FOR"]))));
            // right-most address is the one appended by our proxy
            $candidate = $ips ? end($ips) : "";
            if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }
        if (!empty($_SERVER["HTTP_X_REAL_IP"])
            && filter_var($_SERVER["HTTP_X_REAL_IP"], FILTER_VALIDATE_IP) !== false) {
            return $_SERVER["HTTP_X_REAL_IP"];
        }
    }
    return $_SERVER["REMOTE_ADDR"] ?? "unknown";
}
```
**Action 2 — document the env var:** add `TRUSTED_PROXIES=127.0.0.1` to the production runbook (`PRODUCTION_DEPLOYMENT.md`) only when an actual reverse proxy is used. Never set `TRUSTED_PROXIES` when PHP is exposed directly.
**Verification:**
- `php -l int/int.php`.
- Direct dev server (127.0.0.1): `curl -H "X-Forwarded-For: 198.51.100.42" http://127.0.0.1:8011/services` → `SELECT * FROM rate_limits` must contain only `127.0.0.1` (before fix it inserts 198.51.100.42).
- With `TRUSTED_PROXIES=127.0.0.1` set on the test server, the same curl must insert 198.51.100.42 (proves explicit opt-in works).
- Admin OTP: with spoofable headers removed, the "same IP" shortcut can only be reached by a genuinely matching stored `login_ip`.

#### S-AUTH-07 — `/admin/manager/*`: role guard, CSRF, remove `$$` loop and undefined constants
**Severity:** P2 · **Findings:** F-AUTH-07, F-ADMIN-04 · **Depends on:** S-AUTH-06 (IP trust) for full effect
**File:** `core/module/admin/manager.php` (top; login/update branches at 11-36, guard branch at 82-107, proxy at 199-225)
**Current state:** Only the generic admin gate in `core/module/client/admin.php:91-104` protects it → any `admin_access` account can update guard settings, flush caches, and add/delete proxy credentials. `foreach ($_POST as $key => $value) { $$key = $value; }` allows request variables to overwrite locals. `$keys_key_moto` and `DINAMICLISANCE` are undefined.
**Action 1 — top-of-file guard:**
```php
<?php
if (empty($user["access"]["general_settings"]) && empty($user["access"]["modules"])) {
    header("Location:" . site_url("admin"));
    exit();
}
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
```
**Action 2 — replace the `guard` POST branch body:**
```php
}elseif($e_route == "guard" && $_POST):
    if (empty($_POST["csrf_token"]) || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
        header("Location:" . site_url("admin"));
        exit();
    }
    $allowedGuard = ["guard_system_status","guard_services_status","guard_services_type","guard_notify_status","guard_notify_type","guard_roles_type","guard_roles_status","guard_apikey_type"];
    $guardValues = [];
    foreach ($allowedGuard as $guardKey) {
        $guardValues[$guardKey] = (string) ($_POST[$guardKey] ?? "1");
    }
    $update = $conn->prepare(
        "UPDATE settings SET guard_system_status=:guard_system_status, guard_services_status=:guard_services_status,
            guard_services_type=:guard_services_type, guard_notify_status=:guard_notify_status,
            guard_notify_type=:guard_notify_type, guard_roles_type=:guard_roles_type,
            guard_roles_status=:guard_roles_status, guard_apikey_type=:guard_apikey_type WHERE id=1"
    );
    $update->execute($guardValues);
```
(If the existing branch reads/writes additional known columns, add them to both lists — do not use `$$`.)
**Action 3 — replace the undefined license login check:** find the line containing `$keys_key_moto` and the comparison `if($keys_key_moto == $key){` and replace with
```php
if (defined("DINAMICLISANCE") && (string) DINAMICLISANCE !== "" && hash_equals((string) DINAMICLISANCE, (string) ($_POST["key"] ?? ""))) {
```
If `DINAMICLISANCE` is not defined anywhere in this deployment, replace the whole branch body with a 403 `exit("Manager login is disabled.");` — do not leave a `null == ''` bypass.
**Action 4 — proxy branch: require POST+CSRF and restrict:**
```php
}elseif($e_route == "proxy"):
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
        || empty($_POST["csrf_token"]) || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
        header("Location:" . site_url("admin"));
        exit();
    }
```
and change the delete guard from `if(route(3) == "delete" && route(4)):` to `if(($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST" && route(3) == "delete" && route(4)):`, taking the id from `$_POST["id"]` instead of `route(4)`.
**Verification:**
- `php -l core/module/admin/manager.php`.
- As an admin **without** `general_settings`/`modules` (create a test role in audit DB): `POST /admin/manager/guard` → 302 to `/admin`, `SELECT guard_system_status FROM settings` unchanged.
- As full admin: GET `/admin/manager/proxy/delete/1` → 302, row unchanged; POST with token → deleted.
- `POST /admin/manager/login` with empty/other key → 403/redirect, not a PHP fatal (check `logs/errors.log`).

#### S-AUTH-08 — Fix `LoggedPDO` instanceof checks (broadcast popups dead, account.php language fallback)
**Severity:** P2 · **Findings:** F-AUTH-08 · **Depends on:** none
**File:** `core/module/client/broadcast.php:11-16`, `core/module/client/account.php:21`
**Current state:** `LoggedPDO` wraps a `PDO` and does not extend it (`core/lib/Database.php:13`), so `if (!isset($conn) || !($conn instanceof PDO))` is always true for `/broadcast` and part of `/account`.
**Action — broadcast.php:**
```php
-    if (!isset($conn) || !($conn instanceof PDO)) {
+    if (!is_object($conn) || !method_exists($conn, "prepare")) {
```
**Action — account.php line ~21:**
```php
-    if (isset($conn) && $conn instanceof PDO) {
+    if (isset($conn) && is_object($conn) && method_exists($conn, "prepare")) {
```
**Verification:**
- `php -l core/module/client/broadcast.php && php -l core/module/client/account.php`.
- `curl -s http://127.0.0.1:8011/broadcast` → JSON array (`[]` or rows), **never** `{"error":"Database not available"}`.
- Create a notification row in `notifications` for the test client; `GET /broadcast` returns it and the popup shows on the next client page load.

### 6.2 SMM API v2 (`core/module/client/api.php`, `/ajax_data`)

#### S-API-01 — Fix the repeated named placeholder so API order placement works (P0)
**Severity:** P0 · **Findings:** F-CLIENTAPI-01 · **Depends on:** none
**File:** `core/module/client/api.php` (first copy 741-760, provider copy 904-923)
**Current state:** Both INSERT-then-debit blocks run on `LoggedPDO` with `PDO::ATTR_EMULATE_PREPARES => false` (`int/int.php:186`). The balance UPDATE reuses `:price` twice, and PDO_MySQL native prepares reject repeated named parameters with `SQLSTATE[HY093]` → exception → rollback → every `action=add` returns `{"status":114}`. Confirmed live 2026-11-09: no order row, no balance change, `API_ORDER external error: SQLSTATE[HY093]` in logs.
**Context injection:** file is the `/api/v2` route controller; available: `$conn` (LoggedPDO), `$clientDetail` (clients row), `$price` (float), `GetIP()`, `Logger`, `rateFormat()`. `PDO::ATTR_EMULATE_PREPARES=false` means **each named parameter must appear exactly once** in a statement. Do not add a third duplicate.
**Action 1 — replace the first copy (line 741-760):**
```php
$update = $conn->prepare(
    "UPDATE clients
        SET balance = balance - :balance_price,
            spent = spent + :spent_price
      WHERE client_id = :id" .
        ($clientDetail["balance_type"] == 2 ? " AND balance >= :min_balance" : ""),
);
$params = [
    "balance_price" => $price,
    "spent_price" => $price,
    "id" => $clientDetail["client_id"],
];
if ($clientDetail["balance_type"] == 2) {
    $params["min_balance"] = $price;
}
$update->execute($params);
if ($update->rowCount() !== 1) {
    throw new RuntimeException("Balance debit failed — possible race.");
}
```
**Action 2 — same replacement for the provider copy (line 904-923)**, keeping the variable name `$update_client`:
```php
$update_client = $conn->prepare(
    "UPDATE clients
        SET balance = balance - :balance_price,
            spent = spent + :spent_price
      WHERE client_id = :id" .
        ($clientDetail["balance_type"] == 2 ? " AND balance >= :min_balance" : ""),
);
$params = [
    "balance_price" => $price,
    "spent_price" => $price,
    "id" => $clientDetail["client_id"],
];
if ($clientDetail["balance_type"] == 2) {
    $params["min_balance"] = $price;
}
$update_client->execute($params);
if ($update_client->rowCount() !== 1) {
    throw new RuntimeException("Balance debit failed — possible race.");
}
```
**Verification:**
- `php -l core/module/client/api.php`.
- Get a test client key: `SELECT apikey FROM clients WHERE client_id=28;` (audit DB).
- `POST /api/v2` with `key=<key>&action=add&service=<active service>&link=https://example.com/x&quantity=<min>`:
  - before fix: `{"error":"An error occurred while placing your order.","status":114}`;
  - after: `{"status":100,"order":<id>}`, `SELECT order_id, order_charge FROM orders WHERE order_id=<id>;` shows one row, `SELECT balance FROM clients WHERE client_id=28;` decreased by exactly `order_charge`.
- Then repeat the same order link → duplicate/idempotency behavior governed by S-API-04; a second row is expected until S-API-04 is applied.

#### S-API-02 — Persist drip-feed columns for API orders
**Severity:** P2 · **Findings:** F-CLIENTAPI-02 · **Depends on:** S-API-01
**File:** `core/module/client/api.php` (manual INSERT around 719-735, provider INSERT around 870-898)
**Current state:** `$dripfeed=2`, `$totalcharges=$price*$runs`, `$totalquantity=$quantity*$runs` are computed (448-457) and the client is debited `price*runs`, but the INSERT never writes `dripfeed*` columns → schema default `dripfeed='1'`; `cron/dripfeed.php` only processes `dripfeed=2` parents, so only one run is delivered.
**Action:** add to **both** INSERTs (column list and execute array):
```php
    dripfeed = :dripfeed,
    dripfeed_runs = :runs,
    dripfeed_interval = :interval,
    dripfeed_totalcharges = :totalcharges,
    dripfeed_totalquantity = :totalquantity,
    dripfeed_delivery = 0,
```
and in the execute array:
```php
    "dripfeed" => $dripfeed,
    "runs" => max(1, (int) $runs),
    "interval" => (int) $interval,
    "totalcharges" => $totalcharges,
    "totalquantity" => $totalquantity,
```
(`$totalcharges`/`$totalquantity` already exist in the drip branch; initialise them to `$price`/`$quantity` in the non-drip branch.)
**Verification:**
- `php -l core/module/client/api.php`.
- `POST /api/v2 ...&runs=5&interval=60` on a `service_dripfeed=2` service → `SELECT dripfeed, dripfeed_runs, dripfeed_totalcharges FROM orders WHERE order_id=<id>;` = `2, 5, <price*5>`.
- `cron/dripfeed.php` processes the parent (run on audit copy): `SELECT dripfeed_status, order_quantity FROM orders ...`.

#### S-API-03 — Correct API status mapping for drip-feed and subscription orders
**Severity:** P2 · **Findings:** F-CLIENTAPI-03 · **Depends on:** none
**File:** `core/module/client/api.php:157-163` (single), `189-207` (multi)
**Current state:** for `dripfeed != 1` the API returns `subscriptions_status`, which is `active` for every drip-feed row; a completed drip-feed always answers `{"status":"Active"}` and omits charge/remains. Confirmed live: order 593 (`dripfeed_status='completed'`) → "Active".
**Action — replace the dripfeed branch with:**
```php
elseif ($orderDetail["dripfeed"] != 1):
    $dripfeedStatus = strtolower((string) ($orderDetail["dripfeed_status"] ?? "active"));
    $output = [
        "charge" => (float) rateFormat($orderDetail["order_charge"]),
        "start_count" => $orderDetail["order_start"],
        "status" => $dripfeedStatus === "completed"
            ? "Completed"
            : ($dripfeedStatus === "canceled"
                ? "Canceled"
                : apiOrderStatusLabel($orderDetail["order_status"] === "pending"
                    ? "inprogress" : $orderDetail["order_status"])),
        "remains" => $orderDetail["order_remains"],
        "currency" => abcus("id", $settings["site_currency"], "name"),
    ];
```
Add `dripfeed_status` to the multi-row `SELECT` at 189-191 and reuse the same mapping with `$row` in the multi branch.
**Verification:**
- `php -l core/module/client/api.php`.
- `POST /api/v2 action=status&key=<key>&order=593` → `{"...":"Completed",...}` (not `Active`), and `SELECT dripfeed_status FROM orders WHERE order_id=593;` = `completed`.

#### S-API-04 — Normalized duplicate guard + request idempotency for API orders
**Severity:** P2 · **Findings:** F-CLIENTAPI-04 · **Depends on:** S-API-01
**File:** `core/module/client/api.php:637-659` and both INSERTs
**Current state:** duplicate check compares raw `order_url`, while web/scheduled paths use `order_url_norm` (`neworderNormalizeLink()`), and API rows never store `order_url_norm`/`order_request_key` → duplicate rule bypass and double debit on client retry.
**Action:** add `require_once __DIR__ . "/../../lib/neworder_page.php";` near the top, then:
```php
$normalizedLink = neworderNormalizeLink($link);
$dupCheck = $conn->prepare(
    "SELECT order_id FROM orders
      WHERE client_id = :cid AND service_id = :sid
        AND order_url_norm = :url
        AND order_status IN ('pending','processing','inprogress')
      LIMIT 1");
$dupCheck->execute(["cid" => $clientDetail["client_id"], "sid" => $serviceid, "url" => $normalizedLink]);
```
and add `order_url_norm=:url_norm` plus `order_request_key=:request_key` to both INSERTs with
```php
"url_norm" => $normalizedLink,
"request_key" => hash("sha256", $clientDetail["client_id"] . "|" . $serviceid . "|" . $normalizedLink . "|" . $quantity),
```
Wrap the INSERT in a `try/catch (PDOException $e)` that treats `23000` (unique `uq_orders_client_request_key`) as "order already submitted" and returns the existing order id (query by `client_id + order_request_key`).
**Verification:**
- `php -l core/module/client/api.php`.
- Create `deny_duplicates=1` service order with link `https://example.com/p/x`, then POST again with `https://example.com/p/x?z=1` → second must be rejected (status 116); `SELECT order_url_norm FROM orders WHERE order_id=<id>;` populated.
- Same payload twice (same request key) → one order row, one debit, second response returns the same order id.

#### S-API-05 — Define `$subscriptions_status` for packages 11-19
**Severity:** P2 · **Findings:** F-CLIENTAPI-05 · **Depends on:** S-API-01
**File:** `core/module/client/api.php:674-681` and bind at `890`
**Current state:** packages 11-19 never assign `$subscriptions_status`; NULL is bound into `orders.subscriptions_status` (NOT NULL enum) and only succeeds because MariaDB is non-strict. On MySQL 8 defaults every subscription API order fails.
**Action:** inside the package 11-19 branch add `$subscriptions_status = "active";`, and change the bind to `"s_status" => $subscriptions_status ?? "active"`.
**Verification:** `php -l`; run the same add under `SET SESSION sql_mode='STRICT_TRANS_TABLES';` on the audit DB → order is inserted with `subscriptions_status='active'` (before fix: 114).

#### S-API-06 — Auth guard for `/ajax_data`
**Severity:** P3 · **Findings:** F-CLIENTAPI-07 · **Depends on:** none
**File:** `core/module/client/ajax_data.php` (after `$action` resolution, line ~36)
**Current state:** no session check; guest `POST action=services_list` reaches `neworderApplyClientDiscounts($conn, $baseRate, false)` → uncaught `TypeError`, empty 200 body, one FATAL log line per request (log spam/DoS surface).
**Action — insert after the `$action` validation block:**
```php
if (!is_array($user) || empty($user["client_id"])) {
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["ok" => false, "error" => "unauthenticated"]);
    exit();
}
```
**Verification:** `php -l`; `curl -s -o NUL -w "%{http_code}" -X POST -d "action=services_list&category=386" http://127.0.0.1:8011/ajax_data` → `401` (before: 200 + FATAL line).

#### S-API-07 — Remaining API contract fixes (P3, batch in one commit)
**Severity:** P3 · **Findings:** F-CLIENTAPI-06, -08, -09, -10 · **Depends on:** S-API-01
**Files/actions (all in `core/module/client/api.php` unless noted):**
1. `api.php:423-427` package services: keep real quantity —
```php
if ($serviceDetail["service_package"] == 2):
    $price = apiClientRate($serviceDetail["service_id"], $clientDetail);
    $quantity = (int) $serviceDetail["service_min"];
    $serviceDetail["service_min"] = $quantity;
    $serviceDetail["service_max"] = $quantity;
```
2. `api.php:564-600,892` subscription numeric validation + `old_posts`:
```php
$oldPosts = trim((string) ($_POST["old_posts"] ?? ""));
foreach (["min" => $otoMin, "max" => $otoMax, "posts" => $posts, "old_posts" => $oldPosts] as $f => $v) {
    if ($v !== "" && !preg_match('/^\d{1,9}$/', $v)) {
        $output = ["error" => "Invalid value for field: " . $f, "status" => 107];
        break;
    }
}
```
   add `subscriptions_old_posts=:old_posts` to the subscription INSERT with `"old_posts" => $oldPosts === "" ? 0 : (int) $oldPosts`.
3. `api.php:432-438,664-671` comment billing:
```php
$commentLines = neworderCommentLines($comments); // filters blank/CRLF lines
$comments = implode("\n", $commentLines);
$quantity = count($commentLines);
$price = (apiClientRate($serviceDetail["service_id"], $clientDetail) / 1000) * $quantity;
```
   (`neworderCommentLines()` is defined in `core/lib/neworder_page.php:64-72`; add the `require_once` from S-API-04 if not already.)
4. `core/module/client/ajax_data.php:100` N+1: add an optional pre-computed level discount argument to `neworderApplyClientDiscounts()` in `core/lib/neworder_page.php` (skip its two SELECTs when provided) and compute it once before the category loop.
**Verification:** `php -l` all touched files; API calls for package/min/max/comment cases return the documented status codes; a `services_list` request logs ≤ a constant number of discount queries (enable `APP_DEBUG` query logging to count).

---

### 6.3 Orders, provider sync & services

#### S-ORD-01 — Never deactivate services on a failed provider call (`sync.php`)
**Severity:** P1 · **Findings:** F-ORDERS-01 · **Depends on:** S-ORD-05 (first fix the alert dedupe so the catastrophe stays observable)
**File:** `core/module/client/cron/sync.php:158-202`
**Current state:** `smm_call_safe()` returns `["error"=>"Curl error: …","_http_code"=>0]` on failure and `["_http_code"=>500]` on error responses — both are non-empty arrays, so the guard `if (!is_array($catalog) || empty($catalog))` never fires; `$remoteIds` stays empty and every local service of that provider with `api_servicetype=2` is set to `api_servicetype=1, service_type=1` (hidden from storefront/neworder). Nothing ever restores `service_type` to 2.
**Context injection:** cron file, runs from `cron_manager.php`; `$conn` is plain PDO connected in-file; `$smmapi = new SMMApi()` from `cron/smmapi.php`; `smm_call_safe()` defined in the same file.
**Action — replace the guard and add an empty-catalog guard:**
```php
    if (
        !is_array($catalog)
        || isset($catalog["error"])
        || (int) ($catalog["_http_code"] ?? 200) >= 400
    ) {
        Logger::cron("Sync skipped provider after failed catalogue call", ["provider" => $providerId]);
        continue;
    }

    // Build a fast lookup set of provider service IDs
    $remoteIds = [];
```
and **after** the `$remoteIds` loop (before the local-service walking loop):
```php
    if ($remoteIds === []) {
        // An outage or an empty catalogue is not a removal signal.
        continue;
    }
```
**Verification:**
- `php -l core/module/client/cron/sync.php`.
- Audit DB: `UPDATE service_api SET api_url='http://127.0.0.1:9/api/v2' WHERE id=1;` then run `php core/module/client/cron/sync.php` with `CRON_SECRET_KEY` + `$_GET['key']` set (or the HTTP cron URL with Bearer key).
- `SELECT api_servicetype, service_type, COUNT(*) FROM services WHERE service_api=1 GROUP BY 1,2;` → unchanged (before fix: all flip to `1,1`).
- Restore `api_url` afterwards.

#### S-ORD-02 — Build the provider name index so service-ID remapping actually works
**Severity:** P1 · **Findings:** F-ORDERS-02 · **Depends on:** S-ORD-01
**File:** `core/module/client/cron/providers.php` (build map after line 321; consume at 335-368)
**Current state:** `$remoteByName` is only read; never populated → `isset($remoteByName)` always false → provider-side service-ID changes fall into the "removed" branch (hides the service, emits a wrong removal alert).
**Action — after the `$remote` loop (~line 321) add:**
```php
    $remoteByName = [];
    foreach ($remote as $row) {
        $name = trim((string) ($row["name"] ?? ""));
        if ($name !== "") {
            $remoteByName[$name] = $row;
        }
    }
```
The existing remap block then works unchanged; also ensure the branch is only taken when the cached name matches uniquely (`count(array_filter($remote, fn($r) => trim((string)($r["name"] ?? "")) === $svcName)) === 1`) to avoid mapping to the wrong service when providers reuse names.
**Verification:**
- `php -l core/module/client/cron/providers.php`.
- Audit DB: `UPDATE services SET api_service = api_service + 1000000 WHERE service_id=<id>;`, run `providers.php` once.
- `SELECT api_service, api_servicetype, service_type FROM services WHERE service_id=<id>;` → ID remapped and type preserved (before: `api_servicetype=1, service_type=1`).
- `SELECT serviceapi_alert FROM serviceapi_alert WHERE service_id=<id> ORDER BY id DESC LIMIT 1;` → "auto-remapped", not "Removed".

#### S-ORD-03 — Lock the client balance before mass-order debit
**Severity:** P1 · **Findings:** F-ORDERS-03 · **Depends on:** none
**File:** `core/module/client/massorder.php` (local branch around 293-295 and API branch around 380; verify by `grep -n "beginTransaction"`)
**Current state:** funds check uses the stale `$user` snapshot loaded at request start; the debit is unconditional (`balance = balance - :price1` with no `WHERE balance >= ...`, no `FOR UPDATE`, no rowCount check) → two parallel sessions overdraw.
**Action — immediately after each `$conn->beginTransaction();` inside the per-line order loop, before the INSERT:**
```php
                    $lockStmt = $conn->prepare(
                        "SELECT balance, debit_limit, balance_type FROM clients WHERE client_id = :cid FOR UPDATE"
                    );
                    $lockStmt->execute(["cid" => $user["client_id"]]);
                    $locked = $lockStmt->fetch(PDO::FETCH_ASSOC);
                    $insufficient = !$locked
                        || ((int) $locked["balance_type"] === 2 && $price > (float) $locked["balance"])
                        || ((int) $locked["balance_type"] === 1 && (float) $locked["balance"] - $price < -1 * (float) $locked["debit_limit"]);
                    if ($insufficient) {
                        $conn->rollBack();
                        $order_details[] = [
                            'service_id' => $service_id,
                            'url' => $url,
                            'quantity' => $quantity,
                            'message' => "Not enough fund for '" . htmlspecialchars($service_detail["service_name"]) . "' order."
                        ];
                        continue 2;
                    }
```
(Use `continue 2` to skip to the next line of the outer loop; if the loop is not nested, use `continue`. Keep the existing pre-check as a fast path.)
**Verification:**
- `php -l core/module/client/massorder.php`; `grep -n "FOR UPDATE" core/module/client/massorder.php` → at least 2 matches.
- Race test on audit DB: client balance = price of one order; open two authenticated sessions; POST both mass-orders in parallel; expect exactly one order and balance 0 (before fix: negative balance and two orders).
- `SELECT balance FROM clients WHERE client_id=<id>;` must never be `< -debit_limit`.

#### S-ORD-04 — Do not auto-retry ambiguous provider submissions
**Severity:** P2 · **Findings:** F-ORDERS-04 · **Depends on:** S-ORD-06 (queue recovery), S-ORD-05
**File:** `core/module/client/cron/api_orders.php:497-524` (result handling; also `431-441` for the queued state)
**Current state:** on a cURL timeout/5xx the provider may have created the order, but the code resets `order_detail` to `cronpending`, so the next run submits `add` again → duplicate paid provider orders.
**Action — replace the `$newDetail` assignment:**
```php
        $httpCode = is_array($get_order ?? null) ? (int) ($get_order["_http_code"] ?? 0) : 0;
        $errorText = is_array($get_order ?? null) ? (string) ($get_order["error"] ?? "") : "";
        $ambiguousFailure = $order_id === "" && (
            $httpCode === 0 || $httpCode >= 500 || stripos($errorText, "curl error") !== false
        );
        $newDetail = $order_id !== ""
            ? ""
            : ($ambiguousFailure ? "submission_uncertain" : "cronpending");
```
Add an alert/log when `submission_uncertain` is set:
```php
        if ($newDetail === "submission_uncertain") {
            Logger::error("Provider submission outcome unknown — manual reconcile", [
                "order_id" => (int) $order["order_id"],
                "provider" => (int) ($order["service_api"] ?? 0),
            ], "orders");
        }
```
Also change the stale-claim recovery `UPDATE orders SET ...` (`162-171`) to clear `order_error` (see S-ORD-05) so a crashed process cannot leave a row stuck.
**Verification:**
- `php -l core/module/client/cron/api_orders.php`; `grep -n "submission_uncertain"` → ≥2 (queue query must not include it; verify the queue SELECT lists only `('cronpending','rate_limited')`).
- On audit DB set a pending API order's provider URL to a mock that sleeps > cURL timeout after accepting; run api_orders twice → exactly one provider-side `add` call, local row `order_detail='submission_uncertain'`, `order_error` retains the error.

#### S-ORD-05 — Recover stale claims even when a previous provider error exists
**Severity:** P2 · **Findings:** F-ORDERS-05 · **Depends on:** none
**File:** `core/module/client/cron/api_orders.php:162-171`
**Current state:** recovery only resets `cronprocessing` rows with `order_error = '-'`; after an earlier provider rejection `order_error` holds provider JSON, so a crash mid-attempt leaves the paid order permanently stuck (`cronprocessing` is not in the queue SELECT and site_orders requires `order_error='-'`).
**Action — replace the recovery SQL with:**
```php
$conn->exec("
  UPDATE orders
     SET order_detail = 'cronpending',
         order_error  = '-'
   WHERE order_detail = 'cronprocessing'
     AND last_check < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
     AND subscriptions_type = '1'
     AND dripfeed = '1'
");
```
(Clearing `order_error` is safe here: the row is being re-queued; keep the old error in `order_extras` or log it first if forensic value is needed.)
**Verification:**
- `php -l`; on audit DB: `UPDATE orders SET order_detail='cronprocessing', order_error='{"error":"Bad link"}', last_check=NOW()-INTERVAL 10 MINUTE WHERE order_id=<pending api order>;` run `api_orders.php` twice → row becomes `cronpending` and is attempted (before fix: stuck forever).

#### S-ORD-06 — Fix provider price/limit alerts and selling-at-loss detection
**Severity:** P2 · **Findings:** F-ORDERS-06 · **Depends on:** S-ORD-02
**File:** `core/module/client/cron/providers.php` (SELECT 265-273; alert loop 404-478)
**Current state:** `$extras` is overwritten with the new rate/min/max before the alert loop, so `$old === $new`; and the service SELECT omits `service_price`, so `$sellingPrice` is always 0 and the loss alert can never fire.
**Action:**
1. In the `$svcSql` SELECT add `s.service_price` (line ~266).
2. Capture the previous values before overwriting, at line ~404:
```php
            $extras = json_decode($svc["api_detail"], true) ?: [];
            $oldProviderValues = $extras; // snapshot before auto-update
```
3. In the alert loop (line ~438) compare against the snapshot:
```php
                if (isset($r[$k])) {
                    $old = $oldProviderValues[$k] ?? null;
                    $new = $r[$k];
                    if ($old !== null && (string) $old !== (string) $new) {
```
**Verification:**
- `php -l`; `grep -n "service_price" core/module/client/cron/providers.php` → appears in the SELECT and in the loss check.
- Audit DB: change one provider's `api_detail.rate` for a service to a value above `service_price`, run `providers.php`, then `SELECT serviceapi_alert FROM serviceapi_alert ORDER BY id DESC LIMIT 2;` → "price has been changed" + "SELLING AT A LOSS" both present.

#### S-ORD-07 — Stop re-deactivating/re-alerting already-passive services (stops 93 MB table growth)
**Severity:** P2 · **Findings:** F-ORDERS-07 · **Depends on:** S-ORD-01 (sync can no longer mass-deactivate)
**File:** `core/module/client/cron/providers.php:479-496`
**Current state:** the deactivate branch runs for every service not in the provider catalog, including the 277 already `api_servicetype=1` → re-updates and re-alerts every 30 min (407,314 rows / 93.6 MB, duplicate "Removed" rows).
**Action — wrap the branch:**
```php
        } else {
            if ((int) ($svc["api_servicetype"] ?? 0) !== 1) {
                $setPassive->execute(["sid" => $svc["service_id"], "sync" => $serSync]);
                $msg = "#{$svc["service_id"]} {$svc["service_name"]} Removed by the service provider.";
                $insAlert->execute([
                    "sid" => $svc["service_id"], "msg" => $msg, "dt" => $now,
                    "extra" => json_encode(["old" => "Active on Provider", "new" => "Passive at Provider"]),
                ]);
                $changes++;
            }
        }
```
**Verification:**
- `php -l`; on audit DB run `providers.php` twice, then `SELECT COUNT(*) FROM serviceapi_alert WHERE servicealert_date > NOW() - INTERVAL 1 MINUTE;` → 0 on the second run (before: hundreds).
- `ALTER TABLE serviceapi_alert` cleanup is done in Section 7.

#### S-ORD-08 — Reject drip-feed for services that do not support it (site path)
**Severity:** P2 · **Findings:** F-ORDERS-08 · **Depends on:** none
**File:** `core/lib/neworder_page.php:315-321`
**Current state:** validation only checks `service_package === 1`; a crafted POST creates a dripfeed parent charged up front, then the cron fails 3× and cancels it without refunding `dripfeed_totalcharges` (11 such rows exist, service 12874).
**Action — replace the validation:**
```php
    if ($input["dripfeed"]) {
        if ($package !== 1 || (int) ($service["service_dripfeed"] ?? 1) !== 2) {
            $add("dripfeed_not_supported", "drip-feed");
        }
```
**Verification:**
- `php -l core/lib/neworder_page.php`.
- `SELECT COUNT(*) FROM orders o JOIN services s ON s.service_id=o.service_id WHERE o.dripfeed=2 AND s.service_dripfeed=1;` → 11 old rows (data repair in Section 7); POST a new dripfeed for such a service → rejected with the drip-feed error.
- Refund rule: for historical rows, Section 7 cancels/refunds them.

#### S-ORD-09 — Persist `order_url_norm`/`order_request_key` for mass orders
**Severity:** P2 · **Findings:** F-ORDERS-09 · **Depends on:** none
**File:** `core/module/client/massorder.php` (manual INSERT ~298-327, API INSERT ~405-440)
**Current state:** both INSERTs omit `order_url_norm` and `order_request_key` → they are invisible to the normalized duplicate guard and the idempotency unique key.
**Action — add to both INSERTs:**
```php
                        order_url_norm = :url_norm,
                        order_request_key = :request_key,
```
and to the execute arrays:
```php
                        "url_norm" => neworderNormalizeLink($url),
                        "request_key" => hash("sha256", ($_SESSION["massorder_request_key"] ?? ($_SESSION["csrf_token"] ?? "")) . "|" . $lineNumber),
```
If `neworderNormalizeLink()` is not yet available in this controller, add `require_once __DIR__ . "/../../lib/neworder_page.php";` at the top (it is already required indirectly by the pricing helpers — verify with `grep`).
**Verification:**
- `php -l core/module/client/massorder.php`; `grep -n "order_url_norm" core/module/client/massorder.php` → 2 matches.
- Create a massorder row, then place a web order for the same link spelled `http://` vs `https://` and with `?x=1` → second is blocked by the normalized duplicate guard.
- Same massorder submission twice → second rejected/no second debit (unique `uq_orders_client_request_key`).

#### S-ORD-10 — Fix subscription child dispatch balance tracking
**Severity:** P2 · **Findings:** F-ORDERS-10 · **Depends on:** none
**File:** `core/module/client/cron/local_auto_orders.php:2596-2603,2720-2727`
**Current state:** `$newBal`/`$newSpent` are never defined (fresh values are `$freshBal["balance"]`); after the first successful child order `$sub["balance"]` becomes `null`, so every remaining paid post logs "Insufficient balance" and is skipped → one child order per subscription per 2-minute run.
**Action — replace:**
```php
            $sub["balance"] = $newBal;
            $sub["spent"] = $newSpent;
```
with
```php
            $sub["balance"] = (float) $freshBal["balance"] - $charge;
            $sub["spent"] = (float) $freshBal["spent"] + $charge;
```
(Verify the surrounding code names the fresh row `$freshBal`; if it is `$fresh`, use that variable. `$charge` is the child order price already computed in the same scope.)
**Verification:**
- `php -l core/module/client/cron/local_auto_orders.php`; `grep -n "newBal\|newSpent"` → no matches.
- Staging: create an active package-11 subscription with posts=3, run the cron twice, `SELECT COUNT(*) FROM orders WHERE subscriptions_parentid=<id>;` → 3 child orders per run-window instead of 1, and `logs/debug_cron_local_subs.log` has no false "Insufficient balance".

### 6.4 Payments, gateways & billing

#### S-PAY-01 — Cardlink: bind the verified bill to the credited row and verify amount (P0)
**Severity:** P0 · **Findings:** F-PAY-01 · **Depends on:** S-PAY-02 (must land in the same release to prevent pending-row creation), S-PAY-00
**File:** `core/module/client/payment.php:1094-1225` (callback branch)
**Current state:** the callback verifies `bill/status?id=<TrsId>` for a caller-supplied bill, then credits whatever pending payment row matches a *separately supplied* `InvId` (`payment_extra`), and never compares the verified amount; the same paid `TrsId` can be replayed against many pending rows → unbounded free balance.
**Context injection:** `$conn` (LoggedPDO), `$extra` = decoded `payment_methods.method_extras` for id 10, `paymentLockPending($conn,$id)` from `core/lib/payment_flow.php`, `paymentComplete()`/`paymentFail()` helpers in `payment_flow.php`. Cardlink status response fields must be validated against cardlink docs; the invariant below is what matters.
**Action — replace the section starting at `$_POST["ORDERID"] = $_REQUEST["InvId"];` through the success credit block with:**
```php
    $invId = (string) ($_REQUEST["InvId"] ?? "");
    if ($invId === "" || !is_array($result) || ($result["status"] ?? "") !== "SUCCESS") {
        http_response_code(403);
        exit("Cardlink payment not verified");
    }
    // Bind the verified bill to the local pending row before reading any amount.
    $billId    = (string) ($result["bill_id"] ?? $result["id"] ?? "");
    $billOrder = (string) ($result["order_id"] ?? "");
    $billAmount = (float) ($result["amount"] ?? $result["paid_amount"] ?? 0);
    $payStmt = $conn->prepare(
        "SELECT * FROM payments WHERE payment_method = 10 AND payment_extra = :extra LIMIT 1"
    );
    $payStmt->execute(["extra" => $invId]);
    $pendingPayment = $payStmt->fetch(PDO::FETCH_ASSOC);
    if (!$pendingPayment
        || $billOrder === "" || !hash_equals($billOrder, (string) $pendingPayment["payment_privatecode"])
        || abs($billAmount - (float) $pendingPayment["payment_amount"]) > 0.01
    ) {
        http_response_code(403);
        exit("Cardlink order/amount mismatch");
    }
    if ((int) $pendingPayment["payment_status"] !== 1 || (int) $pendingPayment["payment_delivery"] !== 1) {
        http_response_code(200);
        exit("OK");
    }
    $completed = paymentComplete(
        $conn,
        (int) $pendingPayment["payment_id"],
        "cardlink:" . $billId,
        $billAmount,
        (string) ($pendingPayment["payment_currency"] ?? siteCurrencyCode())
    );
    if (empty($completed["completed"])) {
        http_response_code(409);
        exit("Cardlink could not be completed");
    }
    header("location:" . site_url());
    exit("OK");
```
If the Cardlink API does not expose `order_id`/`amount`, then the only safe behavior is to reject (`403`) and keep the gateway disabled until its API contract is implemented.
**Verification:**
- `php -l core/module/client/payment.php`.
- Audit DB: create a pending Cardlink row (`funds-load-history` variant disabled by S-PAY-02 → insert directly for the test), then call `GET /payment/cardlink?TrsId=<paid>&InvId=<ref>` with mismatched order/amount → `403`, `SELECT payment_status FROM payments WHERE payment_id=<id>;` stays `1`; with matching values → `3` and exactly one balance credit. Replay the same request → `200 OK` but no second credit.

#### S-PAY-02 — Disable the legacy `/funds-load-history` POST handler (pending-row factory)
**Severity:** P1 · **Findings:** F-PAY-02 · **Depends on:** none (same release as S-PAY-01)
**File:** `core/module/client/funds-load-history.php:5-18,149-187` (also 1181-1182, 1274-1275)
**Current state:** the legacy page is still routed (`index.php:482` generic controller) and its POST handler has no CSRF, accepts any `payment_type` (including hidden/passive methods), writes a pending row with attacker-chosen `payment_amount`, and uses `time()` for `payment_privatecode`/`payment_extra` (predictable, collides). It is the prerequisite for F-PAY-01/05/07.
**Action — replace the top guard (lines 5-18) with:**
```php
$title .= $languageArray["addfunds.title"];

if (empty($_SESSION["neira_userlogin"]) || (int) ($user["client_type"] ?? 0) === 1) {
    header("Location:" . site_url("logout"));
    exit();
}
// addfunds.php supersedes this legacy page. Never let it create payments.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    http_response_code(410);
    exit("This endpoint has been retired. Use /addfunds.");
}
```
Also add `<?php // deprecated legacy page` and a link from the old route to `/addfunds` in the template if one exists; do not delete the file (menu/links may reference it).
**Verification:**
- `php -l core/module/client/funds-load-history.php`.
- As a logged-in client: `POST /funds-load-history` with `payment_type=10&payment_amount=1000` → `410` and `SELECT COUNT(*) FROM payments WHERE payment_method=10 AND payment_status=1;` unchanged.
- `GET /funds-load-history` still returns a page (or redirects to `/addfunds`) — no blank 200 body.

#### S-PAY-03 — Curlec/Razorpay payment-link callback: correct parameter names + signature payload
**Severity:** P1 · **Findings:** F-PAY-03 · **Depends on:** none
**File:** `core/module/client/curlec.php:9-47`
**Current state:** the handler reads `reference_id` and `razorpay_order_id`, which payment-link redirects never send; it exits before verification/credit, so active method 45 charges clients without crediting them (payment #72 stayed pending; #73 was manually completed).
**Context injection:** Razorpay payment-link redirect params: `razorpay_payment_id, razorpay_payment_link_id, razorpay_payment_link_reference_id, razorpay_payment_link_status, razorpay_signature`; `$keySecret` loaded above from method extras.
**Action — replace the reference extraction and signature check:**
```php
$referenceId = (string) ($params['razorpay_payment_link_reference_id'] ?? '');
$linkId      = (string) ($params['razorpay_payment_link_id'] ?? '');
$linkStatus  = (string) ($params['razorpay_payment_link_status'] ?? '');
$razorpayPaymentId = (string) ($params['razorpay_payment_id'] ?? '');
$razorpaySignature = (string) ($params['razorpay_signature'] ?? '');
if ($referenceId === '' || $linkId === '') {
    header('location:' . site_url('addfunds'));
    exit();
}
...
if ($razorpayPaymentId !== '' && $razorpaySignature !== '') {
    $data = $linkId . '|' . $referenceId . '|' . $linkStatus . '|' . $razorpayPaymentId;
    $computed = hash_hmac('sha256', $data, $keySecret);
    if (!hash_equals($computed, $razorpaySignature)) {
        http_response_code(403);
        exit('Invalid signature');
    }
```
Keep the rest of the completion path (status checks, `paymentComplete`, amount/currency comparison) unchanged; only accept when `strtolower($linkStatus) === 'paid'`.
**Verification:**
- `php -l core/module/client/curlec.php`.
- Create a pending row for method 45 (audit DB), simulate callback with the documented param names and a signature computed from the method secret → `payment_status=3` and balance credited; tamper signature → 403 and no credit.
- After a real/sandbox payment: `SELECT payment_status FROM payments WHERE payment_method=45 ORDER BY payment_id DESC LIMIT 1;` → `3`.

#### S-PAY-04 — SenangPay callback: use the stored gateway amount (gateway sends no amount)
**Severity:** P1 · **Findings:** F-PAY-04 · **Depends on:** none
**File:** `core/module/client/senangpay.php:6-11,55-73`; admin help text `core/module/admin/ajax_handlers/edit_paymentmethod/senangpay.php:46`
**Current state:** SenangPay return params are `status_id, order_id, msg, transaction_id, hash` (no amount); code passes `(float) $amountParam` = 0.0 → `paymentComplete()` throws "Gateway amount mismatch", swallowed and logged → payment stays pending forever (payments #70/#125 manually completed).
**Action 1 — amount source:** replace `(float) $amountParam,` in the `paymentComplete()` call with
```php
        (float) $payment['payment_gateway_amount'],
```
(`payment_gateway_amount` is persisted at initiation by `paymentCreatePending(); verify with `SELECT payment_gateway_amount FROM payments WHERE payment_id=<id>;`).
**Action 2 — callback URL text:** change `site_url('payment/senangpay')` to `site_url('senangpay')` in the admin handler help text.
**Action 3 — log failures:** in `catch (Throwable $e)` replace the silent swallow with `Logger::error("SenangPay completion failed", ["payment_id" => ..., "error" => $e->getMessage()], "payment");` (no change to client response).
**Verification:**
- `php -l` both files.
- Sandbox SenangPay payment (or simulated callback with a valid hash): `SELECT payment_status FROM payments WHERE payment_id=<id>;` → `3`, balance credited once; replay callback → idempotent `OK`, no second credit.

#### S-PAY-05 — Weepay: fix assignment typo and require a configured secret
**Severity:** P1 · **Findings:** F-PAY-05 · **Depends on:** S-PAY-02
**File:** `core/module/client/payment.php:3453-3466`
**Current state:** `($status2 = true && $status == true && $secret == $apiSecret)` uses assignment and a request-supplied `secretKey`; the DB has an empty `secret_key` for method 13, so any caller passes and credits any pending row whose predictable `payment_extra` matches `?token=`.
**Action — replace the block:**
```php
    $apiSecret = (string) ($extras["secret_key"] ?? "");
    $status    = (string) ($_POST["paymentStatus"] ?? "");
    $status2   = (string) ($_POST["isSuccessful"] ?? "");
    $code      = (string) ($_POST["errorCode"] ?? "");
    $secret    = (string) ($_POST["secretKey"] ?? "");
    $order_id  = (string) ($_GET["token"] ?? "");
    ...
    if ($code === "" && $status === "1" && $status2 === "1"
        && $apiSecret !== "" && hash_equals($apiSecret, $secret)
        && $order_id !== ""):
```
Additionally, before crediting, re-query Weepay server-side by `orderId` (`outSourceId`) and compare `paidPrice` with `payments.payment_amount` (otherwise fetch the payment link order status from the Weepay API); if the API cannot be queried, keep Weepay disabled (S-PAY-00).
**Verification:**
- `php -l core/module/client/payment.php`.
- As a client with a pending row, `POST /payment/weepay?token=<ref>` with empty `secretKey` → no balance change (before fix: credited).
- With the configured secret and matching amount → credited once; replay → no second credit.

#### S-PAY-06 — Paywant: define `$apiKey` and compare the HMAC
**Severity:** P2 · **Findings:** F-PAY-L1 · **Depends on:** S-PAY-00
**File:** `core/module/client/payment.php:446-466`
**Current state:** `$apiKey` undefined → wrong signature string; `$hashKontrol` never compared → when credentials are filled in, any `Status=100` request credits the pending amount.
**Action:**
```php
    $apiKey = (string) ($extras["apiKey"] ?? "");
    $hashKontrol = base64_encode(
        hash_hmac("sha256",
            "$SiparisID|$ExtraData|$UserID|$ReturnData|$Status|$OdemeKanali|$OdemeTutari|$NetKazanc" . $apiKey,
            (string) $apiSecret, true),
    );
    if ($apiKey === "" || !hash_equals($hashKontrol, (string) ($Hash ?? ""))) {
        http_response_code(403);
        exit("bad hash");
    }
    if ($Status == 100):
```
**Verification:** `php -l`; POST `/payment/paywant` with `Hash=xyz` → 403, no credit; with correctly computed hash and matching amount → credited once.

#### S-PAY-07 — A failed gateway notification must not block a later success
**Severity:** P2 · **Findings:** F-PAY-06 · **Depends on:** none
**File:** `core/lib/payment_flow.php:254-270` (`paymentFail()`)
**Current state:** `paymentFail()` sets `payment_delivery=2`; `paymentComplete()` treats `delivery=2` as processed, so Fiuu/Billplz/SenangPay "attempt failed then paid" sequences are discarded while the money is captured.
**Action — remove `payment_delivery=2` from the fail update:**
```php
    $stmt = $conn->prepare(
        'UPDATE payments
         SET payment_status=2, payment_note=:note,
             payment_update_date=:updated_at
         WHERE payment_id=:id AND payment_status NOT IN (3, 4)'
    );
```
Also update `expire_payments.php:81-98` (Step S-CRON-XX) so an expired row can be revived by a late verified success if the gateway captured the money: when a success callback arrives for status 4, log a reconciliation row instead of silently ignoring it.
**Verification:** `php -l core/lib/payment_flow.php`; unit test on audit DB: create pending row → call `paymentFail()` → then `paymentComplete()` with correct amount → `payment_status=3`, exactly one balance credit; before fix the complete call returns duplicate/does not credit.

#### S-PAY-08 — Fix inverted transfer-funds switch
**Severity:** P2 · **Findings:** F-PAY-07 · **Depends on:** none
**File:** `core/module/client/transferfunds.php:3-6`
**Current state:** `settings.enable_transfer_funds` uses the panel-wide `2 = enabled` convention, but the guard redirects when `== 2`, so the feature is unreachable when enabled and works when "disabled".
**Action:**
```php
-if ($settings["enable_transfer_funds"] == 2) {
+if ((int) ($settings["enable_transfer_funds"] ?? 1) !== 2) {
    header("Location: " . site_url(""));
    exit();
}
```
**Verification:** `php -l`; `SELECT enable_transfer_funds FROM settings;` = 2 → `GET /transferfunds` renders the form (before: 302 to `/`); set to 1 → redirects; also verify the POST path transfers funds once and logs a `client_report` row for both sides.

#### S-PAY-09 — Lock the payment row when an admin confirms a bank payment
**Severity:** P2 · **Findings:** F-PAY-08 · **Depends on:** none
**File:** `core/module/admin/payments.php:112-162` (edit-bank, status=3 branch)
**Current state:** the `payment_delivery == 1` pre-check happens outside the transaction; the UPDATE does not lock the row or re-assert status, and `rowCount()` is not checked → two concurrent confirms credit twice.
**Action — replace the branch guard with a locking claim:**
```php
            if ($status == "3" && $payment["payment_delivery"] == 1):
                $conn->beginTransaction();
                $claim = $conn->prepare(
                    "SELECT payment_id FROM payments
                      WHERE payment_id=:id AND payment_status=1 AND payment_delivery=1
                      FOR UPDATE"
                );
                $claim->execute(["id" => $id]);
                if (!$claim->fetchColumn()) {
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Payment was already processed.";
                } else {
                    // ... existing updates (payments + clients + client_report) unchanged ...
                    $conn->commit();
                }
```
Keep the existing `UPDATE ... WHERE payment_id=:id` but add `AND payment_status=1 AND payment_delivery=1` and check `rowCount()===1` before the balance credit (defense in depth).
**Verification:** `php -l`; two parallel POSTs to the confirm URL with the same admin session/CSRF token → exactly one balance credit and one `payment_status=3` row; a third replay returns the "already processed" error.

#### S-PAY-10 — Stripe webhook secret key + gateway enablement
**Severity:** P2 · **Findings:** F-PAY-09 · **Depends on:** S-PAY-00
**File:** `core/module/client/payment.php:1400-1406`
**Current state:** code reads `$extra["webhook_secret"]`, but the DB stores `stripe_webhooks_secret` → every webhook returns 500 without processing; enabling Stripe charges customers and never credits.
**Action:**
```php
-    $endpoint_secret = $extra["webhook_secret"] ?? "";
+    $endpoint_secret = (string) ($extra["stripe_webhooks_secret"] ?? "");
```
Also require `payment_methods.id=26.method_type=2` AND non-empty publishable/secret/webhook keys before offering Stripe in `addfunds.php` (the certified-handler gate already exists at `addfunds.php:74`).
**Verification:** `php -l`; `SELECT JSON_KEYS(method_extras) FROM payment_methods WHERE id=26;` includes `stripe_webhooks_secret`; replay a Stripe test webhook (`Stripe-Signature` computed with the test secret) → HTTP 200, `payments.payment_status=3`, balance credited once.

---

### 6.5 Admin backend

#### S-ADM-01 — Drip-feed cancel/complete: POST + CSRF + row lock + no double refund
**Severity:** P1 · **Findings:** F-ADMIN-01, F-ADMIN-07 · **Depends on:** none
**File:** `core/module/admin/dripfeeds.php:142-167` (single) and `184-228` (bulk); views `core/temp/admin/dripfeeds.php:434-435,479`; JS `assets/js/admin/script.js:958-985`
**Current state:** the single cancel/complete path refunds `per_run_price * remaining_runs` from a plain GET (no POST/CSRF), reads `dripfeed_status='active'` outside a transaction, and the status UPDATE has no status guard/rowCount check → CSRF-triggerable refund and double refund on concurrency.
**Context injection:** admin page controller (already behind admin gate); `$conn`, `site_url()`, `$_SESSION["csrf_token"]`; order row has `dripfeed_totalcharges`, `dripfeed_runs`, `dripfeed_delivery`, `order_charge`.
**Action 1 — controller guard (insert at the start of the branch, before `$id = route(3);`):**
```php
  if( route(2) ==  "dripfeed_canceled" || route(2) ==  "dripfeed_completed" ):
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
        || empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
        header("Location:" . site_url("admin/dripfeeds"));
        exit();
    }
    $id = (int) route(3);
```
(Apply the same prelude to the `multi-action` bulk branch, replacing its weaker check.)
**Action 2 — transaction/lock (replace the read + update + refund section):**
```php
    $conn->beginTransaction();
    $orderStmt = $conn->prepare(
        "SELECT * FROM orders WHERE order_id = :id AND dripfeed_status = 'active' FOR UPDATE"
    );
    $orderStmt->execute(["id" => $id]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        $conn->rollBack();
        header("Location:" . site_url("admin/dripfeeds"));
        exit();
    }
    $status_to_set = (route(2) == "dripfeed_canceled") ? "canceled" : "completed";
    $update = $conn->prepare(
        "UPDATE orders SET dripfeed_status=:status
          WHERE order_id=:id AND dripfeed_status='active'"
    );
    $update->execute(["status" => $status_to_set, "id" => $id]);
    if ($update->rowCount() !== 1) {
        $conn->rollBack();
        header("Location:" . site_url("admin/dripfeeds"));
        exit();
    }
    // ... existing refund_amount computation from the locked $order ...
    if ($refund_amount > 0) {
        $update2 = $conn->prepare(
            "UPDATE clients SET balance=balance+:refund1, spent=spent-:refund2 WHERE client_id=:id"
        );
        $update2->execute(["id" => $order["client_id"], "refund1" => $refund_amount, "refund2" => $refund_amount]);
        $conn->prepare("INSERT INTO client_report (client_id, action, report_ip, report_date) VALUES (:c,:a,:ip,NOW())")
             ->execute(["c" => $order["client_id"], "a" => "Dripfeed #{$id} {$status_to_set}; refund {$refund_amount}", "ip" => GetIP()]);
    }
    $conn->commit();
```
**Action 3 — view/JS:** replace the anchor in `core/temp/admin/dripfeeds.php` with a POST form (same pattern as `core/temp/admin/tasks.php:461-464`):
```php
<form method="post" action="<?= site_url('admin/dripfeeds/dripfeed_canceled/' . (int) $dripfeed['order_id']) ?>" class="d-inline">
  <?= csrf_field() /* or: */ ?>
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
  <button type="submit" class="btn btn-xs btn-danger">Cancel</button>
</form>
```
If there is no `csrf_field()` helper, use the `<input type="hidden">` line only. Delete the `data-href` handling for these two actions from `script.js:958-985` (it is only used for navigation confirmations; keep it for other links if needed).
**Verification:**
- `php -l core/module/admin/dripfeeds.php` and the view.
- `GET /admin/dripfeeds/dripfeed_canceled/<active-id>` as admin → 302 with no change (`SELECT dripfeed_status`).
- POST form with token → status changes, balance credited exactly once; two parallel POSTs → one refund only.
- Cross-site simulation: `<img src=".../dripfeed_canceled/<id>">` → no refund.

#### S-ADM-02 — Reports/dashboard: exclude internal credit ledger rows from income
**Severity:** P2 · **Findings:** F-ADMIN-08 · **Depends on:** none
**File:** `core/module/admin/reports.php:193,224,494`; `core/module/admin/manager.php:136`
**Current state:** aggregates filter `payment_status=3 AND payment_delivery=2` only; signup free balance (`payment_method=-1`), bonuses/refunds (`payment_method=0`) are counted as income → snapshot 3,407.35 vs 2,686.96 external = +21.1% overstatement.
**Action:** append `AND payment_method > 0` to each of the four aggregates, e.g.
```php
    $query = "SELECT SUM(payment_amount) FROM payments WHERE payment_delivery = '2' AND payment_status = '3' AND payment_method > 0 AND payment_create_date <= :last AND payment_create_date >= :first" . $where;
```
and in the pie/query variant use `AND p.payment_method > 0`. In `manager.php:136` use the same condition.
**Verification:** `php -l` both files; `SELECT ROUND(SUM(payment_amount),2) FROM payments WHERE payment_status='3' AND payment_delivery='2' AND payment_method>0;` = 2686.96 (external only); the Reports income total equals that value, not 3407.35.

#### S-ADM-03 — Restore the four module-settings modals
**Severity:** P2 · **Findings:** F-ADMIN-03 · **Depends on:** none
**File:** `assets/js/admin/script-2.js:14-52` (generic data-xhr submit); affected handlers `core/module/admin/ajax_handlers/module_balance.php:10`, `module_cache.php:10`, `module_child.php:18`, `module_ref.php:10`
**Current state:** the four forms lack a hidden `csrf_token`, but their save handlers require one → every save returns "Invalid security token"; Free Balance/Cache/Child Panel/Reference are unconfigurable.
**Action — after `var formData = new FormData($form[0]);` add:**
```js
    if (!formData.has("csrf_token")) {
      var csrfMeta = document.querySelector('meta[name="csrf-token"]');
      if (csrfMeta) formData.append("csrf_token", csrfMeta.getAttribute("content") || "");
    }
```
Alternative (server-side, no JS): add `<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">` to the four handler forms. Do one of the two; the plan recommends both (JS fallback + explicit inputs).
**Verification:** `node --check assets/js/admin/script-2.js` (if changed); Settings → Modules → Free Balance → Update → response `{"t":"success",...}` and `SELECT free_balance FROM settings;` changed.

#### S-ADM-04 — Guard-log delete: POST + CSRF
**Severity:** P2 · **Findings:** F-ADMIN-02 · **Depends on:** none
**File:** `core/module/admin/guard_logs.php:12-27`; view `core/temp/admin/guard_logs.php:69`; bulk `multi-action`
**Current state:** `GET /admin/guard_logs/delete/<id>` (and the bulk action) delete audit rows with no token → cross-site GET can erase the delegation audit trail.
**Action — insert before both branches:**
```php
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
        || empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
      header("Location:" . site_url("admin/guard_logs"));
      exit();
    }
```
and in the view replace the delete `<a>` with a POST form carrying `csrf_token` (same pattern as S-ADM-01 Action 3).
**Verification:** `php -l`; `SELECT COUNT(*) FROM guard_log;` unchanged after a GET delete; POST form deletes exactly one row and writes an `[AUDIT]` line.

#### S-ADM-05 — Reject non-positive service prices on create
**Severity:** P2 · **Findings:** F-ADMIN-06 · **Depends on:** none
**File:** `core/module/admin/services.php:474-475` (new-service path; edit path at 700 already validates)
**Current state:** creation only checks `is_numeric($price)`, so `0`/negative prices are stored; the order-charge formula then *credits* the client balance on a negative price (money minting).
**Action:**
```php
-        elseif (!is_numeric($price)):
+        elseif (!is_numeric($price) || (float) $price <= 0):
             $error = 1; $errorText = "Product price must be greater than zero"; $icon = "error";
```
Also reject `service_price > 1e6` with a warning (17 existing rows contain the placeholder `10000000000000`): treat values above `1000000` as `error = 1` unless an explicit "quote-only" checkbox is added later.
**Verification:** `php -l`; create a service with price `-1` → rejected and `SELECT service_price FROM services ORDER BY service_id DESC LIMIT 1;` unchanged; with `0` → rejected; with `10` → created.

#### S-ADM-06 — Stop accepting the session CSRF token from the URL (P3, batch)
**Severity:** P3 · **Findings:** F-ADMIN-09 · **Depends on:** none
**Files:** `core/module/admin/orders.php:2096-2118` (order_cancel/complete/inprogress/processing/resend), `core/module/admin/settings.php:1728,1750,2183,2306` (module toggles/alerts)
**Current state:** these GET actions read `$_GET["csrf_token"]`/`$_GET['csrf']`, so the session-wide secret leaks into browser history/access logs/Referer and is replayable.
**Action:** require POST and read the token from `$_POST`; convert the row-action links to small POST forms (pattern from S-ADM-01), and stop appending `?csrf_token=` in redirects.
**Verification:** `grep -rn "GET\[\"csrf_token\"\]\|GET\['csrf'\]" core/module/admin` → 0; `GET /admin/orders/order_cancel/<id>?csrf_token=<token>` must not change `order_status`; POST form with token does.

---

### 6.6 Theme builder backend

#### S-BLD-01 — Sanitizer: reject control characters in href before scheme checks
**Severity:** P1 · **Findings:** F-BLD-01 · **Depends on:** none
**File:** `core/lib/theme_builder_html_sanitizer.php:258-280` (`themeBuilderIsSafeHrefUrl`); sink `core/lib/layout_renderer.php:486-499,750-759`
**Current state:** `java\x01script:` fails the scheme regex and is treated as a relative URL; `DOMDocument::saveHTML()` drops `\x01`, producing a working `javascript:` href in published pages. `themeBuilderAuditCustomHtmlFragment()` reports zero violations.
**Action — replace the function's first lines:**
```php
function themeBuilderIsSafeHrefUrl(string $url): bool
{
    $url = trim($url);
    // libxml drops control bytes during serialization ("java\x01script:" → "javascript:").
    if ($url === "" || preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return false;
    }
    if (!preg_match("/^[a-zA-Z][a-zA-Z0-9+\-.]*:/", $url)) {
        return true; // relative path
    }
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? "");
    $allowedSchemes = ["http", "https", "mailto", "tel"];
    return in_array($scheme, $allowedSchemes, true);
}
```
Also apply a defense-in-depth strip in `layout_renderer.php` after sanitization, for any previously published payload:
```php
$safeHref = preg_replace('/[\x00-\x1F\x7F]/', '', (string) $href);
if (preg_match('/^\s*(javascript|data|vbscript):/i', $safeHref)) { $safeHref = '#'; }
```
**Verification:**
- `php -l core/lib/theme_builder_html_sanitizer.php core/lib/layout_renderer.php`.
- `php -r 'require "core/lib/theme_builder_html_sanitizer.php"; echo themeBuilderSanitizeCustomHtmlFragment("<a href=\"java\x01script:alert(1)\">x</a>");'` → `<a>x</a>` (before: `href="javascript:alert(1)"`).
- Submit the same payload as `smm-custom-html` through `/builder/save` + `/builder/publish`; storefront HTML must not contain `javascript:`.

#### S-BLD-02 — Blog content: route through the sanitizer
**Severity:** P1 · **Findings:** F-BLD-02 · **Depends on:** S-BLD-01
**File:** `core/module/admin/appearance.php:965-992` (`blogSanitizeHtml()`); sink `core/temp/client/Perfect/blogpost.twig:100` (`|raw`)
**Current state:** both regexes only strip quoted attributes; `<a href=javascript:alert(1)>` survives `strip_tags()` and is rendered raw on the public blog.
**Action — replace the body after `strip_tags()`:**
```php
                $html = strip_tags($html, $allowedTags);
                require_once __DIR__ . "/../../lib/theme_builder_html_sanitizer.php";
                try {
                    return themeBuilderSanitizeCustomHtmlFragment($html);
                } catch (InvalidArgumentException $e) {
                    return "";
                }
```
**Verification:** `php -l`; as a `blog`-access admin, POST a post with `content=<a href=javascript:alert(1)>x</a>`, publish, `curl -s http://127.0.0.1:8011/blog/<slug> | grep -c "javascript:"` → 0 (before: 1).

#### S-BLD-03 — Announcements: route through the sanitizer
**Severity:** P2 · **Findings:** F-BLD-03 · **Depends on:** S-BLD-01
**File:** `core/module/admin/appearance.php:5206-5259` (`newsSanitizeHtml()`); sink `core/temp/client/Perfect/neworder.twig:477-478` (`|raw`)
**Current state:** only quoted `on*` handlers are removed; `<p onmouseover=alert(1)>` survives and is rendered raw on `/neworder`.
**Action — replace the two on*-regex lines with:**
```php
            require_once __DIR__ . "/../../lib/theme_builder_html_sanitizer.php";
            try {
                return themeBuilderSanitizeCustomHtmlFragment($html);
            } catch (InvalidArgumentException $e) {
                return "";
            }
```
**Verification:** `php -l`; POST announcement `content=<p onmouseover=alert(1)>x</p>`, then as a client `curl -s .../neworder | grep -c onmouseover` → 0.

#### S-BLD-04 — Theme file editor: pass the path, not the contents
**Severity:** P2 · **Findings:** F-BLD-04 · **Depends on:** none
**File:** `core/module/admin/appearance.php:5157`; consumer `core/temp/admin/appearance/themes.php:132-143`
**Current state:** `$fn` is assigned the file *contents* while the view treats `$fn` as a path (`file_exists($fn)`), so the editor is always empty and "Update" (`file_put_contents($filePath, $_POST["code"])`, return unchecked) can wipe the template.
**Action:**
```php
-            $fn = $filePath ? file_get_contents($filePath) : "";
+            $fn = $filePath ?: "";
```
and make the save path fail-safe:
```php
            if ($filePath && isset($_POST["code"])) {
                if (strlen((string) $_POST["code"]) < 10) {
                    $error = 1; $errorText = "Refusing to overwrite a template with empty content.";
                } elseif (@file_put_contents($filePath, (string) $_POST["code"]) === false) {
                    $error = 1; $errorText = "Could not write the template file.";
                }
            }
```
Also add a `header.twig`-mtime cache rebuild note: after saving a template, clear `core/temp/cache/` (Twig `auto_reload=true` already handles source changes).
**Verification:** `php -l`; `GET /admin/appearance/themes/Perfect?file=header.twig` shows the template source (before: empty); saving empty content is rejected (file size unchanged); saving a two-line change updates the file and the storefront picks it up after reload.

#### S-BLD-05 — `faq-accordion` block: stop querying a non-existent table
**Severity:** P2 · **Findings:** F-BLD-05 · **Depends on:** none
**File:** `core/module/admin/appearance.php:1889-1918`; `core/lib/theme_builder_pages.php`; `index.php:837-850`
**Current state:** `SELECT question, answer FROM faq` throws (table does not exist) on every block-data request (log spam) and the storefront never populates `faqList`, so published blocks always render "No FAQ items available."
**Action (3 edits):**
1. Add a shared fallback to `core/lib/theme_builder_pages.php` (top-level function, guarded):
```php
if (!function_exists("themeBuilderFallbackFaqItems")) {
    function themeBuilderFallbackFaqItems(): array
    {
        return [
            ["question" => "How long does delivery take?", "answer" => "Most orders start within minutes."],
            ["question" => "Are services safe?", "answer" => "Yes, all methods are account-safe."],
            ["question" => "What if my order fails?", "answer" => "Request a refill or refund from the orders page."],
        ];
    }
}
```
2. `appearance.php` block-data case:
```php
                            case "faq-accordion":
                                $blockData = ["items" => themeBuilderFallbackFaqItems()];
                                break;
```
3. `index.php` around line 847: `"_faq_items" => $finalData["faqList"] ?? themeBuilderFallbackFaqItems(),`.
If a real FAQ source is added later, replace the fallback with that query — but never query the missing `faq` table.
**Verification:** `php -l`; `GET /admin/appearance/themes/Perfect/builder/block-data?type=faq-accordion` returns 200 with items and appends no new "faq-accordion failed" line to `logs/errors.log`; publish a page containing the block and confirm the storefront shows items.

#### S-BLD-06 — Builder P3 batch (one commit)
**Severity:** P3 · **Findings:** F-BLD-06, -07, -08 · **Depends on:** S-BLD-01..05
1. `core/lib/layout_renderer.php:887-918` — stop double-escaping base-node overrides:
```php
-                    $node["content"] = htmlspecialchars($override["content"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
+                    $node["content"] = (string) $override["content"];
...
-                    $node["attributes"][$name] = htmlspecialchars($attributes[$name], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
+                    $node["attributes"][$name] = (string) $attributes[$name];
```
   then remove the four `|raw` markers that depended on pre-escaping (`blogpost.twig:98`, `custom.twig:6`, `faq.twig:238`, `terms.twig:44`).
2. `core/lib/theme_builder_pages.php:296-324` — memoize the `pages` query:
```php
        static $dbPagesCache = null;
        global $conn;
        if ($dbPagesCache === null && isset($conn)) {
            try {
                $stmt = $conn->prepare("SELECT page_get, page_name FROM pages");
                $stmt->execute();
                $dbPagesCache = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $dbPagesCache = null;
            }
        }
        foreach (($dbPagesCache ?? []) as $dbPage) {
```
3. `core/module/admin/appearance.php:86-97` — delete builder versions with the page:
```php
                    $deleteVersions = $conn->prepare("DELETE FROM theme_layout_versions WHERE page_slug = :slug");
                    $deleteVersions->execute(["slug" => $slug]);
```
   (insert before `$conn->commit();` in the delete-page transaction.)
**Verification:** `php -l` all files; `GET /account` shows `FAQ & Help` (not `FAQ &amp; Help`); a storefront-like render executes exactly one `SELECT page_get, page_name FROM pages`; create/publish/delete a page → `SELECT COUNT(*) FROM theme_layout_versions WHERE page_slug='<slug>';` = 0.

### 6.7 Cron jobs, subscriptions & scheduler

#### S-CRON-01 — Never resurrect a paused subscription (stop silent charging)
**Severity:** P1 · **Findings:** F-CRONS-01 · **Depends on:** none
**File:** `core/module/client/cron/check_subs_status.php:119-125, 607-623`; pause UI `core/module/client/subscriptions.php:23-55`
**Current state:** pause is local-only (provider keeps it active), but the cron selects `subscriptions_status IN ('active','paused')`, delivers/charges new child posts, then maps provider `Active` back to `"active"` — a customer who pauses is re-activated and charged within 5 minutes.
**Action 1 — restrict the SELECT:**
```php
      AND orders.subscriptions_status = 'active'
```
**Action 2 — replace the provider-active mapping tail:**
```php
        } elseif (
            in_array($remote_status, ["active", "processing", "inprogress", "in progress"])
        ) {
            // Never resurrect a paused subscription: pause is enforced locally.
            $new_status = ($order["subscriptions_status"] === "paused") ? "paused" : "active";
        }
```
**Verification:** `php -l`; on audit DB pause one provider subscription (`UPDATE orders SET subscriptions_status='paused' WHERE order_id=<id>`), run `php core/module/client/cron/check_subs_status.php` → status stays `paused`, `clients.balance` unchanged, no new child row.

#### S-CRON-02 — Refund undelivered runs when a drip-feed auto-cancels
**Severity:** P1 · **Findings:** F-CRONS-02 · **Depends on:** none
**File:** `core/module/client/cron/dripfeed.php:210-232`
**Current state:** a dripfeed parent is fully prepaid at creation; after 3 provider failures the cron sets `dripfeed_status='canceled'` and returns **without refunding** the undelivered runs (existing canceled rows keep money; e.g. #43912 delivered 2/5).
**Action — replace the `if ($apiOrderId === "") { ... continue; }` block with:**
```php
    if ($apiOrderId === "") {
        $pdo->beginTransaction();
        try {
            $lockRow = $pdo->prepare(
                "SELECT client_id, order_charge, dripfeed_runs, dripfeed_delivery, dripfeed_status
                   FROM orders WHERE order_id = :id FOR UPDATE"
            );
            $lockRow->execute(["id" => $p["order_id"]]);
            $row = $lockRow->fetch(PDO::FETCH_ASSOC);
            if ($row && $row["dripfeed_status"] === "active") {
                $pdo->prepare(
                    "UPDATE orders
                        SET last_error = last_error + 1, order_error = :error, last_check = NOW(),
                            dripfeed_status = CASE WHEN last_error + 1 >= 3 THEN 'canceled' ELSE dripfeed_status END
                      WHERE order_id = :id"
                )->execute(["error" => substr($errTxt, 0, 255), "id" => $p["order_id"]]);
                $state = $pdo->prepare("SELECT last_error, dripfeed_status FROM orders WHERE order_id = :id");
                $state->execute(["id" => $p["order_id"]]);
                $state = $state->fetch(PDO::FETCH_ASSOC);
                $runs = (int) $row["dripfeed_runs"];
                $remaining = max(0, $runs - (int) $row["dripfeed_delivery"]);
                if ($state && $state["dripfeed_status"] === "canceled" && $runs > 0
                    && $remaining > 0 && (float) $row["order_charge"] > 0) {
                    $refund = round((float) $row["order_charge"] / $runs * $remaining, 4);
                    $pdo->prepare(
                        "UPDATE clients SET balance = balance + :b, spent = spent - :s WHERE client_id = :cid"
                    )->execute(["b" => $refund, "s" => $refund, "cid" => (int) $row["client_id"]]);
                    $pdo->prepare(
                        "INSERT INTO client_report SET client_id = :cid, action = :a, report_ip = 'cron', report_date = NOW()"
                    )->execute([
                        "cid" => (int) $row["client_id"],
                        "a" => $refund . " refunded for auto-canceled drip-feed #" . (int) $p["order_id"] . ".",
                    ]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            Logger::cron("dripfeed_failure_refund_error", ["order_id" => (int) $p["order_id"], "error" => $e->getMessage()]);
        }
        continue;
    }
```
**Verification:** `php -l`; audit DB: create/extend a dripfeed parent `dripfeed_runs=3, dripfeed_delivery=1, order_charge=3.00, last_error=2`, point its provider at a dead URL, run `php core/module/client/cron/dripfeed.php` → status `canceled` and `clients.balance` +2.00 exactly once; run twice → still +2.00.

#### S-CRON-03 — Give the cron manager a real timeout, deadlock-free I/O and honest success detection
**Severity:** P1 · **Findings:** F-CRONS-03 · **Depends on:** none
**File:** `core/module/client/cron/cron_manager.php:191, 228-294`
**Current state:** `$timeout` is accepted but unused; stdout is drained synchronously before stderr, so a child writing >64 KB to stderr deadlocks the entire scheduler forever; success is inferred as "exit 0", so jobs that `exit("…")` on failure are recorded `[OK]`.
**Action 1 — replace the `proc_open`/read block with a non-blocking, deadline-enforced loop:**
```php
    $process = proc_open($cmd, $descriptorspec, $pipes);
    $stdout = "";
    $stderr = "";
    $exitCode = -1;

    if (is_resource($process)) {
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $deadline = microtime(true) + $timeout;
        $open = [1 => true, 2 => true];
        while (!empty($open) && microtime(true) < $deadline) {
            $read = [];
            foreach ($open as $idx => $_) { $read[] = $pipes[$idx]; }
            $w = null; $e = null;
            if (@stream_select($read, $w, $e, 0, 200000) > 0) {
                foreach ($read as $stream) {
                    $idx = ($stream === $pipes[1]) ? 1 : 2;
                    $chunk = stream_get_contents($stream);
                    if (is_string($chunk) && $chunk !== "") {
                        if ($idx === 1) { $stdout .= $chunk; } else { $stderr .= $chunk; }
                    }
                    if (feof($stream)) { unset($open[$idx]); }
                }
            }
            if (!proc_get_status($process)["running"] && empty($open)) { break; }
        }
        if (proc_get_status($process)["running"]) {
            @proc_terminate($process, 9);
            @proc_close($process);
            return [
                "success" => false,
                "status" => 500,
                "duration" => round(microtime(true) - $start, 3),
                "response" => "Timed out after {$timeout}s (killed)",
            ];
        }
        $exitCode = proc_close($process);
    }
```
**Action 2 — replace the exit-0 success branch:**
```php
    } elseif ($exitCode === 0 && strlen($output) > 0) {
        $isSuccess = !preg_match(
            '/(Unauthorized access|Config (missing|invalid)|DB (error|connect failed)|SMMApi missing|Fatal error|Uncaught)/i',
            $output . "\n" . $stderr,
        );
        $status = $isSuccess ? 200 : 500;
```
**Verification:** `grep -n "proc_terminate" core/module/client/cron/cron_manager.php` → present; static repro of the old deadlock: start a fake job that writes 300 KB to stderr → manager must kill it at the timeout and record 500, never hang; `php -l`.

#### S-CRON-04 — Pin PDO session timezone so `NOW()` matches PHP's `APP_TIMEZONE`
**Severity:** P2 · **Findings:** F-CRONS-04 · **Depends on:** none
**File:** `core/module/client/cron/scheduled_orders.php` (after `new PDO(...)`, line ~25), `core/module/client/cron/api_subscriptions.php` (after line ~33); `core/lib/scheduled_orders.php:40`
**Current state:** timestamps are written in PHP's timezone but due/claim predicates use MySQL `NOW()`; the audit host has PHP UTC and MySQL `Asia/Singapore`, so scheduled orders fire ~8 h early/late and subscription polling interval logic degrades.
**Action — immediately after each PDO connection:**
```php
// Keep SQL NOW() in the same timezone PHP writes timestamps in (APP_TIMEZONE).
$conn->exec("SET time_zone = '" . date('P') . "'");
```
Do the same in every cron file that compares its own PHP-written timestamps against `NOW()` (`scheduled_orders.php`, `api_subscriptions.php`, `site_subscriptions.php`, `dripfeed.php`, `api_orders.php`, `site_orders.php` — one line each). Verify by `php -r "echo date('P');"` and `SELECT NOW();`.
**Verification:** `php -l` each file; create a scheduled order 10 minutes in the future (`scheduled_for` stored by `core/lib/scheduled_orders.php:40`), run the cron → not executed; move it 1 minute in the past → executed on the next run.

#### S-CRON-05 — CronLock: never kill a live holder, never fail open
**Severity:** P2 · **Findings:** F-CRONS-05 · **Depends on:** none
**File:** `core/module/client/cron/cron_lock.php:59-110`
**Current state:** a live holder is declared stale when the lock file's mtime is >300 s, then `taskkill /F /T` kills its process tree (long cron jobs are killed mid-write); stale lock files survive reboots and the stored PID can be reused by an unrelated process (Apache/MySQL) which then gets killed; `fopen` failure returns `true` (runs unlocked).
**Action — replace the acquire body:**
```php
    public function acquire(): bool
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->fp = @fopen($this->lockFile, 'c+');
            if (!$this->fp) {
                return false; // do not run unlocked when the lock dir is unwritable
            }
            if (@flock($this->fp, LOCK_EX | LOCK_NB)) {
                @ftruncate($this->fp, 0);
                @rewind($this->fp);
                @fwrite($this->fp, (string) getmypid());
                @fflush($this->fp);
                return true;
            }
            $holderPid = 0;
            $raw = @file_get_contents($this->lockFile);
            if ($raw !== false) { $holderPid = (int) trim($raw); }
            // A live flock holder can never be stale; only a dead/missing PID is stale.
            $holderAlive = $holderPid > 0 && self::isPidAlive($holderPid);
            if ($holderAlive) {
                @fclose($this->fp);
                $this->fp = null;
                return false;
            }
            // Dead holder: never taskkill; the OS already released its flock. Retry once.
            @fclose($this->fp);
            $this->fp = null;
        }
        return false;
    }
```
(Leave `isPidAlive()` but stop calling `killProcessTree()` from `acquire()`; the method can be deleted.)
**Verification:** `php -l core/module/client/cron/cron_lock.php`; `grep -n "taskkill\|killProcessTree" core/module/client/cron/cron_lock.php` → 0 calls from acquire; test: hold the lock from a long-running PHP child, call `acquire()` in a second process → returns `false`, child stays alive (`test -e`/`tasklist`), no `taskkill` in Task Manager.

#### S-CRON-06 — Stale-claim recovery for API subscriptions
**Severity:** P2 · **Findings:** F-CRONS-06 · **Depends on:** none
**File:** `core/module/client/cron/api_subscriptions.php` (insert after the lock/Logger block, before "STEP 0")
**Current state:** claims flip rows to `cronprocessing` (autocommit) and the SELECT only picks `cronpending`; there is no stale recovery (unlike api_orders) → a crash leaves the paid subscription stuck forever; conversely a failed local write re-queues a provider subscription that may already exist (duplicate provider cost).
**Action — add:**
```php
// Stale claim recovery: never leave paid work in cronprocessing forever.
$conn->exec("
  UPDATE orders
     SET order_detail = 'cronpending', last_check = NOW()
   WHERE order_detail = 'cronprocessing'
     AND subscriptions_type = '2'
     AND dripfeed = '1'
     AND last_check < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
");
```
For the "provider add succeeded but local update failed" case, only reset to `cronpending` when the provider response had no order id; otherwise store the provider id and mark `subscriptions_status='active'` (best-effort) before returning.
**Verification:** `php -l`; audit DB `UPDATE orders SET order_detail='cronprocessing', last_check=NOW()-INTERVAL 10 MINUTE, subscriptions_type='2', dripfeed='1' WHERE order_id=<id>;` → next `php core/module/client/cron/api_subscriptions.php` restores `cronpending` and processes it.

#### S-CRON-07 — Do not drop delivered subscription posts on low balance
**Severity:** P2 · **Findings:** F-CRONS-07 · **Depends on:** none
**File:** `core/module/client/cron/check_subs_status.php:409-438, 526-532`
**Current state:** the provider already delivered the posts; on `balance < charge` the transaction rolls back, no child order/ledger/alert is written, and the parent keeps polling → free delivery and silent revenue loss. Normal order placement allows debit up to `clients.debit_limit`, so the cron is inconsistent.
**Action — replace the insufficient-balance `throw new Exception(...)` with a debit-limit aware charge and a flagged record:**
```php
                            $limits = $conn->prepare(
                                "SELECT balance_type, debit_limit FROM clients WHERE client_id = :cid LIMIT 1"
                            );
                            $limits->execute(["cid" => $order["client_id"]]);
                            $l = $limits->fetch(PDO::FETCH_ASSOC) ?: ["balance_type" => 2, "debit_limit" => 0];
                            $allowNegative = (int) $l["balance_type"] === 1
                                && ($currentBalance - $user_charge) >= -1 * (float) $l["debit_limit"];
                            if (!$allowNegative && $currentBalance < $user_charge) {
                                $conn->prepare(
                                    "UPDATE orders SET subscriptions_status='limit', order_error=:err, last_check=NOW() WHERE order_id=:id"
                                )->execute(["err" => "insufficient_balance:" . $user_charge, "id" => $order_id]);
                                $conn->prepare(
                                    "INSERT INTO client_report SET client_id=:cid, action=:a, report_ip='cron', report_date=NOW()"
                                )->execute([
                                    "cid" => $order["client_id"],
                                    "a" => "Unpaid subscription delivery " . $user_charge . " (order #" . $order_id . ") — insufficient balance.",
                                ]);
                                throw new Exception("insufficient_balance_flagged");
                            }
```
**Verification:** `php -l`; audit DB: test client balance `0.01`, one provider subscription child pending, run `check_subs_status.php` → parent `subscriptions_status='limit'`, one `client_report` row, no free delivery loop.

#### S-CRON-08 — Normalize provider child status into the `orders.order_status` enum
**Severity:** P2 · **Findings:** F-CRONS-08 · **Depends on:** none
**File:** `core/module/client/cron/check_subs_status.php:278-282` (use the same map at 342-344)
**Current state:** `strtolower($child["status"])` writes values like `in progress`, `active`, `expired` into a strict MySQL enum → error 1265, PDOException, whole parent iteration skipped, delivered posts never recorded/charged (retried forever).
**Action — replace the assignment:**
```php
                $childStatusMap = [
                    "pending" => "pending", "in progress" => "inprogress",
                    "inprogress" => "inprogress", "processing" => "processing",
                    "active" => "inprogress", "completed" => "completed",
                    "complete" => "completed", "partial" => "partial",
                    "canceled" => "canceled", "cancelled" => "canceled", "cancel" => "canceled",
                ];
                $c_status = $childStatusMap[strtolower(trim((string) ($child["status"] ?? "")))] ?? "pending";
```
**Verification:** `php -l`; with a fake provider response `{"status":"In progress"}` run the cron → no enum error in `logs/debug_cron_subs_status.log`; child row has `order_status='inprogress'`.

#### S-CRON-09 — `expire_payments` must run without the web bootstrap
**Severity:** P2 · **Findings:** F-VER-08 · **Depends on:** none
**File:** `core/module/client/cron/expire_payments.php:43`
**Current state:** requires `int/int.php`, which builds Twig in a context without the autoloader → `Class "Twig\Loader\FilesystemLoader" not found`; job exits before its UPDATE. Cron manager records `[OK]` anyway. Production has 58 pending payments (all >24 h, 0 status=4).
**Action — replace the bootstrap require with the minimal cron bootstrap:**
```php
$projectRoot = realpath(__DIR__ . "/../../../../");
$config = require $projectRoot . "/int/config.php";
require_once $projectRoot . "/core/lib/debug.php";
require_once $projectRoot . "/core/lib/Database.php";
Logger::init(["enabled" => true, "log_level" => "INFO"]);
$conn = new LoggedPDO(
    "mysql:host=" . $config["db"]["host"] . ";dbname=" . $config["db"]["name"] . ";charset=" . $config["db"]["charset"],
    $config["db"]["user"], $config["db"]["pass"]
);
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
```
Delete the old `require_once $projectRoot . "/int/int.php";`. Keep the rest of the job unchanged (it already uses `$conn`).
**Verification:** `php -l`; run `php core/module/client/cron/expire_payments.php` with `DB_NAME=royalpanel_audit_1109` and the cron key → JSON `{"status":"ok","processed":<n>}` (≥1), no Twig fatal in logs; audit DB `SELECT COUNT(*) FROM payments WHERE payment_status=1 AND payment_create_date < NOW()-INTERVAL 24 HOUR;` decreases.

#### S-CRON-10 — Clean up subscriptions whose service was disabled upstream (dead guard)
**Severity:** P3 · **Findings:** F-CRONS-09 · **Depends on:** S-ORD-01..02
**File:** `core/module/client/cron/api_subscriptions.php` (after the lock, before STEP 0; same for `check_subs_status.php`)
**Current state:** the in-loop "service disabled" branch is unreachable because the SELECT only returns `api_servicetype='Subscription reselling'`; subscriptions on disabled services stay `active` forever with no refund/alert.
**Action — add the set-based cleanup before the queue SELECT:**
```php
// Cancel provider subscriptions whose service no longer exists upstream.
$conn->exec("
  UPDATE orders o
    JOIN services s ON s.service_id = o.service_id
     SET o.subscriptions_status = 'canceled',
         o.order_error = 'Service disabled',
         o.last_check = NOW()
   WHERE o.subscriptions_type = '2'
     AND o.subscriptions_status IN ('active','paused')
     AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
     AND s.api_servicetype IN ('1', 1)
");
```
**Verification:** `php -l`; audit DB set a reselling service `api_servicetype='1'` for an active subscription → after one cron run the order is `canceled` (before: untouched).

#### S-CRON-11 — Write ledger rows for every cron balance mutation
**Severity:** P3 · **Findings:** F-CRONS-10 · **Depends on:** S-CRON-02, S-CRON-07
**File:** `core/module/client/cron/check_subs_status.php:425-433`; `core/module/client/cron/site_subscriptions.php:165-183`
**Current state:** subscription delivery debits/refunds change `clients.balance` with no `client_report` row; reconciliation cannot match balance vs ledger.
**Action — inside the same transaction, after each balance UPDATE/refund:**
```php
                            $conn->prepare(
                                "INSERT INTO client_report SET client_id = :cid, action = :a, report_ip = 'cron', report_date = NOW()"
                            )->execute([
                                "cid" => $order["client_id"],
                                "a" => $user_charge . " charged for subscription delivery (order #" . $order["order_id"] . ").",
                            ]);
```
Use an equivalent "refunded for canceled subscription…" row in `site_subscriptions.php`.
**Verification:** `php -l`; `SELECT COUNT(*) FROM client_report WHERE report_ip='cron' AND action LIKE '%subscription%';` increases by exactly the number of balance mutations in one cron run.

#### S-CRON-12 — `log_prune`: fail closed on missing config and on rotation failure
**Severity:** P3 · **Findings:** F-CRONS-08 · **Depends on:** none
**File:** `core/module/client/cron/log_prune.php:37-46,49-71`
**Current state:** if `int/config.php` is missing the auth block is skipped and destructive rotation still runs; `shell_exec` can return `null` (disabled/failed) while the job still prints OK; the rotation rewrites live log files in place.
**Action 1 — never skip auth:**
```php
$configPath = __DIR__ . '/../../../../int/config.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "log_prune: config missing\n");
    http_response_code(500);
    exit(1);
}
$cfg = require $configPath;
$cronKey = (string) ($cfg['cron_secret_key'] ?? '');
if (empty($_GET['key']) || !hash_equals($cronKey, (string) $_GET['key'])) {
    http_response_code(401);
    exit("Unauthorized\n");
}
```
**Action 2 — treat null output as failure:**
```php
    $output = shell_exec($cmd);
    if ($output === null || $output === false) {
        fwrite(STDERR, "log_prune: rotation failed or shell_exec disabled\n");
        http_response_code(500);
        exit(1);
    }
```
**Action 3 — rotation writes to a new file then renames** (in `core/lib/log_rotation.php:116-128`): open `file.log.tmp`, copy the retained tail, `rename()` over the original; never truncate the live handle.
**Verification:** `php -l`; `php -d disable_functions=shell_exec core/module/client/cron/log_prune.php` → exit 1 + stderr (before: OK); normal run rotates `logs/cron_manager.log` to a new file without losing appended lines during the copy (run with a writer appending concurrently).

---

### 6.8 Runtime defects, data hygiene & performance (from live verification)

#### S-RT-01 — Paginate `/admin/provider_logs` (OOM) and add retention
**Severity:** P1 · **Findings:** F-VER-02 · **Depends on:** S-ORD-07 (stops the growth)
**File:** `core/module/admin/provider_logs.php:13-15`; view `core/temp/admin/provider_logs.php`; retention in `core/module/client/cron/log_prune.php` or a new cron job
**Current state:** `SELECT * FROM serviceapi_alert` + `fetchAll()` over 407,314 rows / 93.6 MB exceeds the 128 MB memory limit on every request → HTTP 200 with a fatal body.
**Action 1 — paginate:**
```php
  $page = max(1, (int) ($_GET["page"] ?? 1));
  $perPage = 100;
  $offset = ($page - 1) * $perPage;
  $countLogs = (int) $conn->query("SELECT COUNT(*) FROM serviceapi_alert")->fetchColumn();
  $logs = $conn->prepare("SELECT * FROM serviceapi_alert ORDER BY id DESC LIMIT :lim OFFSET :off");
  $logs->bindValue(":lim", $perPage, PDO::PARAM_INT);
  $logs->bindValue(":off", $offset, PDO::PARAM_INT);
  $logs->execute();
  $logs = $logs->fetchAll(PDO::FETCH_ASSOC);
```
   and render a pager in the view using `$page`, `$perPage`, `$countLogs`.
**Action 2 — retention (run from `log_prune.php` daily):**
```php
$conn->exec("DELETE FROM serviceapi_alert WHERE servicealert_date < DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 50000");
```
   (loop with a cap of 200k rows/run to avoid long locks; followed by `OPTIMIZE TABLE serviceapi_alert` in a maintenance window, or leave to InnoDB online defrag).
**Verification:**
- `php -l`; `GET /admin/provider_logs` returns in <1 s with 100 rows and a pager; `logs/php_errors.log` gains no memory-exhausted line.
- After retention: `SELECT COUNT(*) FROM serviceapi_alert;` drops toward the last-30-days count (≈3,600) at 50k/run.

#### S-RT-02 — Remove the synchronous provider sync from `/admin/cron-sync`
**Severity:** P1 · **Findings:** F-VER-03, plus `die;` on malformed provider data · **Depends on:** S-ORD-01/02/06
**File:** `core/module/admin/cron-sync.php` (full file); `int/classes/smmapi.php:23` (30 s timeout)
**Current state:** an admin GET loops 20 services × up to 2 provider HTTP calls with no `set_time_limit`, `die;` on a malformed response (empty body), and mutates prices on GET; one slow provider burns the 30 s execution limit → fatal; the same work already runs as the `providers.php`/`sync.php` cron jobs.
**Action — reduce the controller to an enqueue/flag + status page:**
```php
<?php
// Provider catalogue sync now runs only from the cron jobs (providers.php + sync.php).
// This page is read-only status + a manual "queue now" flag.
$syncRequested = (int) ($_POST["queue_sync"] ?? 0);
if ($syncRequested === 1) {
    if (empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
        header("Location:" . site_url("admin/cron-sync")); exit();
    }
    $conn->prepare("UPDATE settings SET ser_sync_request=1 WHERE id=1")->execute();
    header("Location:" . site_url("admin/cron-sync")); exit();
}
$lastProviderRun = (string) ($conn->query("SELECT MAX(provider_lastcheck) FROM services")->fetchColumn() ?? "");
$lastPriceRun = (string) ($conn->query("SELECT MAX(sync_lastcheck) FROM services")->fetchColumn() ?? "");
require admin_view("cron-sync");
```
   + a migration adding `settings.ser_sync_request TINYINT NOT NULL DEFAULT 0`; `cron/providers.php` and `cron/sync.php` check and reset it at the start. Delete every provider HTTP call, the `die;` calls (lines 24-26 and 120-122) and the legacy price-math block (line 133-147) from this controller — this also removes the `DivisionByZeroError` on `api_detail.rate = 0` (line 139).
**Verification:** `php -l`; `GET /admin/cron-sync` < 2 s, no `smmapi.php on line 23` fatal; "Queue sync" POST sets the flag and the next cron runs the sync (`SELECT ser_sync_request FROM settings;` returns 0 after the run).

#### S-RT-03 — Keep historical orders visible: LEFT JOIN services + soft-disable
**Severity:** P1 · **Findings:** F-VER-04 · **Depends on:** S-ORD-01/02 (sync no longer deactivates on failure)
**File:** `core/module/client/order.php:5-12`; `core/module/client/api.php:228-240` (refill lookup); any other `INNER JOIN services` order lookups (`grep -rn "INNER JOIN services ON services.service_id=orders.service_id" core/`)
**Current state:** 1,963/2,746 orders (71.5%) point at deleted services; the INNER JOIN makes `/order/<id>` redirect home and API `refill` return 104 for the client's own orders.
**Action 1 — order.php:**
```php
$order = $conn->prepare(
    "SELECT orders.*, services.service_name
       FROM orders
       LEFT JOIN services ON services.service_id = orders.service_id
      WHERE orders.client_id = :client AND orders.order_id = :orderid"
);
$order->execute(["client" => $user["client_id"], "orderid" => (int) route(1)]);
```
**Action 2 — api.php refill/status lookups:** replace INNER JOINs with LEFT JOIN + `COALESCE(services.service_name, CONCAT('Service #', orders.service_id))`; for refill, return a semantic error (`{"error":"Service no longer available","status":104}`) instead of "Order not found" when the row exists but the service is gone.
**Action 3 — never hard-delete services:** audit every `DELETE FROM services` (`grep -rn "DELETE FROM services" core/module`) and replace with a soft-disable (`UPDATE services SET service_type=1, api_servicetype=1`) or keep `service_deleted_at` if a column exists. Add `service_status` guard in `neworder`.
**Verification:** `php -l`; client 28 `GET /order/462` renders the order page (>1 KB, no redirect); API `refill&order=462` returns the semantic service-gone error (not "Order not found"); `SELECT COUNT(*) FROM orders o LEFT JOIN services s ON s.service_id=o.service_id WHERE s.service_id IS NULL;` stays 1963 (no new deletes).

#### S-RT-04 — Fix `/funds-load-history` GET fatal (json_decode on JSON column)
**Severity:** P2 · **Findings:** F-VER-06 · **Depends on:** S-PAY-02 (POST disabled)
**File:** `core/module/client/funds-load-history.php:31-37`
**Current state:** `payment_methods.method_extras` is a MariaDB JSON column → PDO returns an array → `json_decode(array)` TypeError → uncaught → 2-byte 200 page (in addition to the POST problem S-PAY-02).
**Action:**
```php
$PaytmQR = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
$PaytmQR->execute(["id" => 14]);
$PaytmQR = $PaytmQR->fetch(PDO::FETCH_ASSOC) ?: [];
$rawExtras = $PaytmQR["method_extras"] ?? null;
$PaytmQRimg = is_array($rawExtras) ? $rawExtras : (json_decode((string) $rawExtras, true) ?: []);
$PaytmQRimage = $PaytmQRimg["merchant_key"] ?? "";
```
Also scan the same file for other `json_decode($row["method_extras"])` calls and normalize them the same way (`grep -n "json_decode(.*method_extras" core/module/client/funds-load-history.php`).
**Verification:** `php -l`; `GET /funds-load-history` as a client returns >1 KB HTML with no `TypeError` in logs (before: 2 bytes). If S-PAY-02 redirects GET to `/addfunds`, keep this fix anyway for any remaining code path.

#### S-RT-05 — Fix `/admin/reports` ticket stats column
**Severity:** P2 · **Findings:** F-VER-07 · **Depends on:** none
**File:** `core/module/admin/reports.php:570-586`
**Current state:** query uses `YEAR(last_update)` but the column is `lastupdate_time` → PDO error every request, silent fallback to all-time counts.
**Action:**
```php
-        WHERE YEAR(last_update) = :year
+        WHERE YEAR(lastupdate_time) = :year
```
**Verification:** `php -l`; no SQLSTATE 42S22 in `logs/*.log` when `/admin/reports` is opened; `?year=<current>` and `?year=2020` return different ticket counts.

#### S-RT-06 — `/admin/fetch`: undefined constant + missing input/CSRF guards
**Severity:** P3 · **Findings:** F-VER-09 · **Depends on:** none
**File:** `core/module/admin/fetch.php:8-19`
**Current state:** `SCRIPTAPI` is defined nowhere → fatal; `$_POST["id"]` unguarded; no CSRF; accepts GET.
**Action — replace the top of the file:**
```php
$idse = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
if ($idse <= 0) {
    http_response_code(400);
    exit;
}
if (empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
    || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
    http_response_code(403);
    exit;
}
$scriptApiBase = getenv("SCRIPTAPI_URL") ?: "";
if ($scriptApiBase === "") {
    http_response_code(503);
    exit("Provider metadata endpoint is not configured.");
}
...
    CURLOPT_URL => $scriptApiBase . "?url=" . urlencode($api_url),
```
**Verification:** `php -l`; `POST /admin/fetch` without id → 400; with id but no token → 403; with valid token and `SCRIPTAPI_URL` set → JSON; no "Undefined constant" in logs.

#### S-RT-07 — reCAPTCHA only when enabled, with timeouts and TLS verification
**Severity:** P3 · **Findings:** F-VER-10 · **Depends on:** S-AUTH-01
**File:** `core/module/client/auth.php:56-71`; `int/scriptFunc/grobot.php:1-33`
**Current state:** every client login performs an outbound Google call even when CAPTCHA is disabled; `robot()` has no timeout and disables TLS verification.
**Action 1 — wrap the call in auth.php:**
```php
        $captcha_control = null;
        if ($settings["recaptcha"] == 2) {
            $captcha_control = robot(
                "https://www.google.com/recaptcha/api/siteverify?secret=" . rawurlencode((string) $googlesecret)
                . "&response=" . rawurlencode((string) $captcha)
                . "&remoteip=" . rawurlencode((string) ($_SERVER["REMOTE_ADDR"] ?? ""))
            );
            $captcha_control = json_decode((string) $captcha_control);
        }
```
**Action 2 — harden `robot()`:**
```php
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
```
(Keep `RETURNTRANSFER`, drop `FOLLOWLOCATION` for verification endpoints or cap redirects.)
**Verification:** `php -l` both; with `settings.recaptcha=1`, logging in performs no request to `/recaptcha/api/siteverify` (check network/proxy logs or add a temporary log line); with `recaptcha=2`, a wrong/missing response is rejected and a correct one passes; a blackholed `www.google.com` cannot block login longer than 5 s.

#### S-RT-08 — Remove the hard-coded maintenance-mode username bypass
**Severity:** P3 · **Findings:** Lead finding (index.php) · **Depends on:** none
**File:** `index.php:454-471`
**Current state:** `($user["username"] ?? "") != "medyabenim"` grants an undocumented bypass of maintenance mode; the account does not exist today, but anyone able to register that username would bypass maintenance (and it is a backdoor-looking pattern).
**Action — delete the username condition:**
```php
if (
    function_exists("route") &&
    route(0) != "admin" &&
    route(0) != "otp" &&
    ($settings["site_maintenance"] ?? 0) == 1
) {
```
If developers need preview access, add a `settings.maintenance_preview_ip` value compared against `GetIP()`.
**Verification:** `php -l index.php`; set `site_maintenance=1` on the audit copy, register `medyabenim`, request `/` → maintenance page (before: bypassed); admin `/admin` and `/otp` remain reachable.

#### S-RT-09 — Boot-time preflight for the Twig cache directory (blank-site guard)
**Severity:** P2 · **Findings:** Lead runtime finding (2026-11-09 blank client pages) · **Depends on:** none
**File:** `int/int.php:250-258`
**Current state:** the Twig environment is created with `cache => core/temp/cache`; if the web-server user cannot write there (common after a root-owned deploy/zip extraction), every client page dies with a blank HTTP 200 and only a `logs/errors.log` fatal — the storefront is down with no monitoring signal.
**Action — replace the Twig construction:**
```php
$twigCacheDir = __DIR__ . "/../core/temp/cache";
if (!is_dir($twigCacheDir)) {
    @mkdir($twigCacheDir, 0775, true);
}
$twigCache = false;
if (is_dir($twigCacheDir) && is_writable($twigCacheDir)) {
    $twigCache = $twigCacheDir;
} else {
    Logger::error("Twig cache directory is not writable; falling back to no-cache", ["dir" => $twigCacheDir], "app");
}
$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . "/../core/temp/client/" . THEME);
$twig = new \Twig\Environment($loader, [
    "debug" => false,
    "cache" => $twigCache,
    "auto_reload" => true,
]);
```
**Verification:** `php -l int/int.php`; simulate an unwritable cache dir on the runtime copy (`chmod 0500 core/temp/cache`): client pages still render (slower) and the error is logged once per request instead of a blank 200; restore permissions afterwards.

## 7. Data reconciliation & backfill (production data — run after code steps, before go-live)

All queries target the production database **after a verified `mysqldump` backup**, one numbered batch at a
time, inside an explicit transaction where possible, and each batch must print its before/after counts.
Never run a batch whose `SELECT` precondition does not match the stated expected count — stop and report.

### 7.1 Backup gate (mandatory)

```powershell
& C:\xampp\mysql\bin\mysqldump.exe -u root -p --single-transaction --routines --triggers --events `
    --default-character-set=utf8mb4 chung_royalpanel > "C:\backup\chung_royalpanel_$(Get-Date -Format yyyyMMdd_HHmm).sql"
```
Then verify restore-ability on a scratch DB before proceeding (`CREATE DATABASE restore_check; mysql restore_check < dump`).

### 7.2 Batch D1 — Provider alert log bloat (`serviceapi_alert`)

Precondition: `SELECT COUNT(*) FROM serviceapi_alert;` ≈ 407,314 (93.6 MB).
```sql
-- (a) de-duplicate exact repeats, keep the newest row per (service_id, serviceapi_alert, date-hour).
-- VALIDATED 2026-11-09 on the audit copy: the original self-join ran >443 s on 407,314 rows
-- (duplicates are 320,411 rows, not 1,396). Use a keep-table instead (~19 s full-size):
CREATE TABLE tmp_d1_keep (id INT PRIMARY KEY);
INSERT IGNORE INTO tmp_d1_keep (id)
SELECT MAX(id) FROM serviceapi_alert
 GROUP BY service_id, serviceapi_alert, DATE_FORMAT(servicealert_date, '%Y-%m-%d %H');
DELETE a1 FROM serviceapi_alert a1 LEFT JOIN tmp_d1_keep k ON k.id = a1.id WHERE k.id IS NULL;
DROP TABLE tmp_d1_keep;

-- (b) retention: keep the newest 5,000 rows and everything younger than 30 days
DELETE FROM serviceapi_alert
 WHERE servicealert_date < DATE_SUB(NOW(), INTERVAL 30 DAY)
   AND id NOT IN (SELECT id FROM (SELECT id FROM serviceapi_alert ORDER BY id DESC LIMIT 5000) keep);

-- (c) shrink the table
OPTIMIZE TABLE serviceapi_alert;
```
Expected (validated): 402,322 rows deleted by the keep-table step, final ≈5,000 rows / 1.7 MB after OPTIMIZE. Verify no admin page OOM.

### 7.3 Batch D2 — Pending payments older than 24 h (58 rows / 695.66)

Precondition: `SELECT COUNT(*) FROM payments WHERE payment_status=1 AND payment_create_date < NOW()-INTERVAL 24 HOUR;` = 58.
**Do not bulk-expire before reconciling with each gateway** (ToyyibPay 22, SenangPay 11, Curlec 10, Billplz 9, Fiiu 5, Payeer 1 per the 2026-07 audit). Process:
```sql
-- (a) produce a reconciliation worklist for the finance owner (methods + references)
SELECT payment_id, payment_method, payment_amount, payment_create_date, payment_privatecode, payment_ip
  FROM payments
 WHERE payment_status=1 AND payment_create_date < DATE_SUB(NOW(), INTERVAL 24 HOUR)
 ORDER BY payment_method, payment_create_date;
```
- For each row check the gateway dashboard; if captured → complete via the admin UI (or `paymentComplete()`), if not → let the fixed `expire_payments` job (S-CRON-09) mark it `payment_status=4`.
- Once the worklist is cleared (approved by finance):
```sql
UPDATE payments
   SET payment_status=4, payment_note='expired after reconciliation', payment_update_date=NOW()
 WHERE payment_status=1 AND payment_create_date < DATE_SUB(NOW(), INTERVAL 24 HOUR);
```
Expected after: `SELECT payment_status, COUNT(*) FROM payments GROUP BY payment_status;` → no `1` rows older than 24 h; 58 rows should now be `3` (captured) or `4` (not captured).
Also repair the orphan/negative rows identified in the audit (review each before updating):
```sql
-- 1 payment references a missing client; 1 payment has amount <= 0 -- inspect and annotate
SELECT * FROM payments p LEFT JOIN clients c ON c.client_id=p.client_id WHERE c.client_id IS NULL;      -- expect 1
SELECT * FROM payments WHERE payment_amount <= 0;                                                        -- expect 1
-- mark them for manual review, never delete financial rows:
UPDATE payments SET fraud_risk=1, payment_note=CONCAT(COALESCE(payment_note,''), ' | FLAGGED BY AUDIT 2026-11-09')
 WHERE payment_amount <= 0 OR client_id NOT IN (SELECT client_id FROM clients);
```

### 7.4 Batch D3 — Order orphans from deleted services (1,963 rows / 71.5%)

Policy: **historical orders stay**, new orders must not be blocked by missing service rows, services are
soft-disabled instead of deleted (S-RT-03). For active orders on missing services (`pending`/`inprogress`/
`processing`, 128+122+1 rows), run a manual reconciliation worklist; do not auto-refund without checking the
provider dashboard:
```sql
SELECT o.order_id, o.client_id, o.service_id, o.order_status, o.order_charge, o.order_create
  FROM orders o LEFT JOIN services s ON s.service_id=o.service_id
 WHERE s.service_id IS NULL AND o.order_status IN ('pending','inprogress','processing')
 ORDER BY o.order_create;
```
For each, either complete (provider delivered) or cancel+refund through the admin UI (audited) — the admin
refund paths are fixed by Section 6.5 first. Because the service name is gone, capture the provider order id
(`api_orderid`) for the worklist.

### 7.5 Batch D4 — Stale order states (128 pending >1 h / 122 inprogress >24 h)

After S-CRON-01..08 and S-RT-03 are deployed and the provider sync is trustworthy:
1. Re-run `api_orders.php`/`site_orders.php`/`cancelOrders_cron.php` once and confirm the provider-facing
   queues drain (`SELECT order_detail, COUNT(*) FROM orders WHERE order_status='pending' GROUP BY 1;`).
2. For the remaining rows create an admin "Exception dashboard" query (Section 8, item 3) and reconcile per
   provider; use the audited admin cancel/complete actions (with refunds) — do not bulk-UPDATE.
3. Only after manual review:
```sql
-- timeout policy example (run only after approval; each row must be reviewed)
UPDATE orders SET order_status='canceled', order_completed_at=NOW(), last_check=NOW(),
       order_error='auto_timeout_2026_11_09'
 WHERE order_status='pending' AND order_create < DATE_SUB(NOW(), INTERVAL 7 DAY)
   AND order_detail NOT IN ('cronpending','cronprocessing','submission_uncertain');
```
(Refunds for these rows are performed by the existing admin cancel path, one batch at a time, so every
refund lands in `client_report`.)

### 7.6 Batch D5 — Service pricing anomalies

Precondition counts: 503 below provider cost, 17 with price 1e13, 1 zero price.
```sql
-- worklist: services sold below provider cost (compare like-for-like currency columns used by sync)
SELECT s.service_id, s.service_name, s.service_price, JSON_EXTRACT(s.api_detail,'$.rate') AS provider_rate,
       s.service_api, s.api_service, s.sync_price
  FROM services s
 WHERE s.service_price > 0 AND JSON_EXTRACT(s.api_detail,'$.rate') IS NOT NULL
   AND s.service_price < CAST(JSON_EXTRACT(s.api_detail,'$.rate') AS DECIMAL(18,8))
 ORDER BY (CAST(JSON_EXTRACT(s.api_detail,'$.rate') AS DECIMAL(18,8)) - s.service_price) DESC;
```
- For every row, either raise `service_price` to `provider_rate * (1 + configured margin)` (use the
  admin edit/import path so `service_updates` is logged) or set `service_type=1` to stop selling it.
- The 17 `1e13` rows are placeholder "unlimited/quote-only" services: set `service_type=1` and add a
  `service_note`; keep them out of the storefront until a real price is set.
- Add the guard from S-ADM-05 and an order-placement guard (`service_price > 0` and `<= 1,000,000`) in
  `neworder_page.php` validation so this class cannot reach production again.

### 7.7 Batch D6 — `clients.spent` drift (2 clients) and canceled-with-charge (52 rows / 0.44)

`spent` is used for reporting/level calculations; the two drifted clients are the admin test account 27 and
the audit test client 28 (verified as test data), but recompute the invariant for everyone:
```sql
-- expected: spent ≈ SUM(non-canceled order_charge); run as a report first
SELECT c.client_id, c.spent, ROUND(COALESCE(SUM(CASE WHEN o.order_status <> 'canceled' THEN o.order_charge ELSE 0 END),0),6) AS computed
  FROM clients c LEFT JOIN orders o ON o.client_id=c.client_id
 GROUP BY c.client_id
HAVING ABS(c.spent - computed) > 0.01;
```
Fix only real customer rows after checking `client_report` history; never silently rewrite `spent`.
The 52 canceled-with-charge rows (Σ0.44) are historical — leave them; add a reconciliation report that lists
them, and fix the cancel path so it always refunds + writes `client_report` (S-ADM-01 + S-CRON-11).

### 7.8 Batch D7 — API keys, duplicate mappings, migration records

```sql
-- 1 client has an empty API key -> generate one with CreateApiKey() semantics (32 hex chars)
UPDATE clients SET apikey = LOWER(CONCAT(SUBSTRING(MD5(RAND()),1,16), SUBSTRING(MD5(RAND()),1,16)))
 WHERE apikey IS NULL OR apikey = '';
-- then constrain for speed + uniqueness (see S-RT-10)
ALTER TABLE clients MODIFY apikey VARCHAR(64) NOT NULL DEFAULT '', ADD UNIQUE KEY uq_clients_apikey (apikey);

-- 5 duplicate provider-service mappings: keep the lowest service_id per (service_api, api_service)
SELECT service_api, api_service, COUNT(*) c, GROUP_CONCAT(service_id ORDER BY service_id) ids
  FROM services WHERE service_api>0 GROUP BY service_api, api_service HAVING c>1;
-- deactivate duplicates, never delete:
UPDATE services SET service_type=1
 WHERE service_id IN (<duplicate ids except the kept one>);
```
Migration records (F-LEAD-05): after confirming the DDL/data effects exist, insert the missing records so the
runner does not retry:
```sql
INSERT INTO schema_migrations (migration_name, executed_at) VALUES
 ('20260715_scheduled_orders_001.php', NOW()),
 ('child_panels_integrity_002.php', NOW()),
 ('neworder_integrity_003_orphaned_subscriptions.php', NOW());
```
Run `neworder_integrity_003` with `--check` first; if it reports orphaned subscription child orders, run
`--apply` (it is transactional and prints refund totals) rather than inserting the record blindly.

### 7.9 Batch D8 — DB index & schema hygiene

```sql
-- 1. clients.apikey index: required for every API request (currently full table scan)
ALTER TABLE clients MODIFY apikey VARCHAR(64) NOT NULL DEFAULT '', ADD UNIQUE KEY uq_clients_apikey (apikey);
-- careful: the UPDATE in 7.8 must run first to remove empty/duplicate values

-- 2. orders: 26 indexes (2.8 MB index vs 1.5 MB data). Drop exact duplicates/covered prefixes
--    ONLY after grep-verifying no query depends on them by name (SHOW INDEX + EXPLAIN the admin order lists):
ALTER TABLE orders
  DROP INDEX idx_orders_create,          -- duplicate of idx_orders_created
  DROP INDEX idx_orders_status_create,   -- duplicate of idx_orders_status_created
  DROP INDEX idx_orders_client,          -- prefix of idx_orders_client_status_id
  DROP INDEX idx_orders_client_status,   -- prefix of idx_orders_client_status_id
  DROP INDEX idx_orders_service_dripfeed_sub, -- prefix of idx_orders_service
  DROP INDEX idx_orders_flags;           -- duplicate of idx_orders_dripfeed_substype

-- 3. hot-path composite for the admin/client order lists
ALTER TABLE orders ADD INDEX idx_orders_status_create_id (order_status, order_create, order_id);

-- 4. services: provider sync queries filter service_api != 0 ordered by provider_lastcheck.
-- VALIDATED 2026-11-09: the un-prefixed index FAILS with ERROR 1709 (services is ROW_FORMAT=Compact,
-- provider_lastcheck varchar(225) = 904 B > 767 B key limit). Use the prefix form:
ALTER TABLE services ADD INDEX idx_services_provider_sync (service_api, provider_lastcheck(191));
-- NOTE: the optimizer still prefers a full scan for `service_api != 0` + ORDER BY, so this index is
-- optional; prefer converting provider_lastcheck to DATETIME / ROW_FORMAT=DYNAMIC in a later schema step.

-- 5. serviceapi_alert: prune queries by date
ALTER TABLE serviceapi_alert ADD INDEX idx_alerts_prune (servicealert_date, id);

-- 6. payments: pending expiry query
ALTER TABLE payments ADD INDEX idx_payments_pending_expiry (payment_status, payment_create_date);
```
Run `ANALYZE TABLE orders, services, payments, serviceapi_alert;` afterwards and verify the main pages still
load (Section 9).

### 7.10 Batch D9 — File log retention

`logs/cron_manager.log` 12.6 MB, `logs/debug_cron_local_subs.log` 41.6 MB, `logs/debug_cron_subs_status.log`
0.6 MB. After S-CRON-12:
```powershell
# archive + truncate oversized debug logs once, then let log_prune keep them bounded
Compress-Archive -Path logs\*.log -DestinationPath "C:\backup\rp-logs-$(Get-Date -Format yyyyMMdd).zip" -Force
# truncate only the debug_* files to their last 2000 lines
# VALIDATED 2026-11-09: "-Tail | Set-Content $sameFile" fails on Windows (file in use by the reader);
# write a temp file and rename it:
Get-ChildItem logs\debug_*.log | ForEach-Object {
    $tmp = "$($_.FullName).tmp"
    Get-Content $_.FullName -Tail 2000 | Set-Content $tmp
    Move-Item $tmp $_.FullName -Force
}
```
Then run `php core/module/client/cron/log_prune.php` with the cron key and confirm `PRUNE COMPLETE`.

---

## 8. Improvement backlog (non-bug, prioritized — do after Section 6/7)

1. **Money as integers/decimals (P1 systemic).** `clients.balance`, `clients.spent`, `orders.order_charge`,
   `orders.order_profit`, `services.service_price` are `DOUBLE`. Migrate to `DECIMAL(18,8)` (balance/charge to
   `DECIMAL(15,4)` is enough) and route every arithmetic through `round($x, 4)` helpers; add a DB CHECK-style
   report that `balance = Σ(client_report credits) - Σ(debits)`. This removes slow drift and makes Section 7
   reconciliation repeatable.
2. **Order/service snapshots (P1).** Add `orders.service_name_snapshot`, `provider_id_snapshot`,
   `service_price_snapshot` written at creation so historical orders and invoices never depend on the live
   `services` row; this eliminates the F-VER-04 class permanently.
3. **Admin exception dashboard (P1).** A single page listing: orders in `cronprocessing`/`submission_uncertain`
   >10 min, pending orders >1 h, inprogress >24 h, pending payments >24 h, clients with
   `balance < -debit_limit`, services priced below provider cost, duplicate provider mappings. Wire
   `consecutive_failures` + `cron_manager` heartbeat age into it (Section 6.7 F-CRONS-03 improvement).
4. **Cron heartbeat + external monitor (P1).** `.cron_manager_state.json` last changed 2026-10-24 and no alert
   fired. Write a heartbeat file every loop, expose `/health` detail (`?cron=1`), and alert when heartbeat age >
   3× max interval. Add an uptime check that greps for `Fatal error` in HTTP-200 bodies (both fatal admin pages
   returned 200).
5. **Automatic provider-sync guardrails (P1).** Alert + refuse to apply a sync run that would deactivate more
   than `max(10, 5%)` of a provider's services in one run (catastrophic-change circuit breaker), and persist a
   per-service `last_seen_at` so "removed" requires N consecutive misses.
6. **Services page payload (P2).** `/services` is 4.2 MB anon / 5.4 MB auth and `/admin/services` is 6.6 MB;
   move to server-side pagination/filtering or lazy JSON + virtualized rendering; set a performance budget
   (initial HTML < 500 KB) and a CI regression check. Marketing copy count should be dynamic from the DB.
7. **Login hardening (P2).** After S-AUTH-01/03/04/07: password policy (min 8, not in a common list), generic
   error messages for unknown user, per-account (not only per-IP) throttling, 2FA via TOTP optional, and
   `session_regenerate_id()` on privilege change everywhere.
8. **Payment reconciliation report (P2).** A per-gateway page listing pending >1 h with gateway transaction
   ids and a "mark reconciled" action that writes `payment_method_audit`; this is the operational tool for
   Section 7.3.
9. **Provider callback verification standard (P2).** Every enabled gateway must verify: signature/HMAC with
   constant-time compare, order id binding, amount+currency binding, idempotent completion via
   `payment_gateway_txn_id` UNIQUE, and a server-side status pull fallback. Remove/disable gates that cannot
   meet it.
10. **Legacy code removal (P3).** `funds-load-history.php` (after S-PAY-02), `payment.php` inline gateway
    branches for passive methods, duplicated `SMMApi` classes (`int/classes/smmapi.php` vs `cron/smmapi.php` —
    the same class name causes "Cannot redeclare" when both are included), dead `a_login` cookie, `medyabenim`
    bypass (S-RT-08).
11. **Migration runner (P3).** One CLI runner (`core/module/admin/migrations/run_migration_cli.php`) that
    applies `schema_migrations` in order, records checksums, and refuses to run in web context; all migrations
    that currently depend on `$conn` must be runnable both from web bootstrap and CLI.
12. **Observability (P3).** All fatal/`Uncaught` lines should increment a counter with file:line and feed
    `/health`; add log redaction for provider keys/SMTP passwords (currently `logs/errors.log` records full
    provider error text; `edit_service.php` writes `php_errors.log` with `error_log` relative path).

---

## 9. Verification & acceptance (definition of done)

### 9.1 Per-step verification

Every step in Section 6 has its own **Verification** block. A step is complete only when:
- `php -l <file>` passes for every touched PHP file;
- the step's commands produce the stated expected result;
- `git diff --stat` shows only files named in the step (plus its migration/JS/view files);
- the step does not introduce a new line in `logs/errors.log` during its verification.

### 9.2 Regression suites (run before and after the whole plan)

```powershell
php tests/run_all_tests.php
php tests/financial_race_conditions_test.php
php tests/admin/admin_audit_test.php
php tests/admin/orders_bulk_actions_test.php
php tests/orders/orders_page_test.php
php tests/orders/orders_contract_test.php
php tests/services/services_page_test.php
php tests/services/services_contract_test.php
php tests/payment_handlers/handler_audit_test.php
php tests/settings/general_settings_test.php
php tests/settings/currency_settings_test.php
node --check assets/js/admin/script-2.js    # only if changed
```
Known baseline failures to fix or document: `admin/orders_bulk_actions_test.php` (4 failed: allow-list lacks
`partial`, `error`, `fail`); `handler_audit_test.php` has no assertions (treat as non-gating).

### 9.3 Behavioral acceptance matrix (must all pass on staging with the audit DB copy)

| # | Area | Test | Expected |
|---|---|---|---|
| A1 | Auth | 6 wrong client login attempts in 60 s | 6th = "Too many login attempts"; lock file persists |
| A2 | Auth | 6 wrong admin login attempts | 6th blocked; no unlink of attempt file between attempts |
| A3 | Auth | Reset password to `Abc&1234`, log in | Login succeeds; old broken flow (before S-AUTH-02) fails |
| A4 | Auth | `POST /verify/edit` without CSRF/current password | Rejected; email unchanged |
| A5 | Auth | `/google` with `settings.google=1` | 404 (not 302 to Google) |
| A6 | Auth | Spoofed `X-Forwarded-For`/`CF-Connecting-IP` from 127.0.0.1 | `rate_limits` only records 127.0.0.1 |
| A7 | API | `POST /api/v2 action=add` valid payload | `{"status":100,"order":N}`, one row, exact debit |
| A8 | API | Same add payload twice | One order, one debit (unique request key) |
| A9 | API | `action=status` for completed dripfeed | Returns `Completed` + charge/remains |
| A10 | API | `POST /ajax_data` without session | 401, no FATAL in logs |
| A11 | Orders | `/order/<orphan-order-id>` as owner | Page renders (LEFT JOIN), no redirect |
| A12 | Orders | Two parallel mass-orders with balance for one | One accepted, one rejected, balance ≥ -debit_limit |
| A13 | Orders | Dripfeed order on `service_dripfeed=1` | Rejected with drip-feed error |
| A14 | Orders | Massorder duplicate via different URL spelling | Rejected by normalized duplicate guard |
| A15 | Orders | Provider outage during `sync.php` | `services.service_type` unchanged; no mass deactivation |
| A16 | Orders | Provider service-ID change during `providers.php` | Remapped, type preserved, "auto-remapped" alert |
| A17 | Orders | Provider failure ×3 on dripfeed parent | `canceled` + refund of undelivered runs + `client_report` |
| A18 | Payments | Cardlink callback with mismatched order/amount | 403, no credit |
| A19 | Payments | Legacy `POST /funds-load-history` | 410, no pending payment row |
| A20 | Payments | SenangPay sandbox success callback | `payment_status=3`, credited once, replay no double credit |
| A21 | Payments | Curlec/Razorpay payment-link callback | Verified signature, `payment_status=3`, credited once |
| A22 | Payments | Weepay callback with empty/wrong secret | No credit |
| A23 | Payments | Failed callback then success callback | Success credits once (no "duplicate discard") |
| A24 | Payments | Admin bank-payment confirm, two parallel POSTs | One credit, second says already processed |
| A25 | Payments | Reports income total | Equals Σ external completed payments (no internal ledger) |
| A26 | Admin | Dripfeed cancel via GET (no token) | 302/no change/refund; POST form works once |
| A27 | Admin | Guard-log delete via GET | Rejected; POST deletes one |
| A28 | Admin | Add service price `-1` / `0` | Rejected |
| A29 | Admin | Free Balance/Cache/Child/Ref module saves | `{"t":"success"}`, settings row updates |
| A30 | Admin | `/admin/provider_logs` | <1 s, 100 rows + pager, no memory fatal |
| A31 | Admin | `/admin/cron-sync` | <2 s, no provider HTTP calls, no fatal |
| A32 | Admin | `/admin/reports?year=2020` | Different counts; no 42S22 in logs |
| A33 | Admin | `/admin/manager/*` as limited admin | 302 to `/admin`, no mutation |
| A34 | Builder | Custom HTML `java\x01script:` | Sanitized, no `javascript:` in storefront |
| A35 | Builder | Blog post `<a href=javascript:...>` | Sanitized in storefront |
| A36 | Builder | News `<p onmouseover=...>` | Sanitized on `/neworder` |
| A37 | Builder | Theme file editor open header.twig | Shows template source; empty save rejected |
| A38 | Builder | faq-accordion block | Renders items, no missing-table log line |
| A39 | Cron | `expire_payments.php` CLI | JSON ok + processes pending >24 h (no Twig fatal) |
| A40 | Cron | Paused subscription run | Stays paused, no charge |
| A41 | Cron | `cron_manager` child writes 300 KB stderr | Killed at timeout, recorded 500, manager keeps running |
| A42 | Cron | Stale `cron_lock` with live PID | Second instance returns false; holder not killed |
| A43 | Runtime | Twig cache dir unwritable | Pages still render (no-cache fallback), clear log line |
| A44 | Data | Section 7 counts | 0 orphan active orders unreconciled; 0 pending payments >24 h after reconciliation; alert table <5 MB |

### 9.4 Release gates (all required)

1. `php -l` passes on every first-party PHP file (305 files) — command: `Get-ChildItem -Recurse -Filter *.php ... | ForEach-Object { php -l $_.FullName }`.
2. No `Fatal error`/`Uncaught`/`SQLSTATE[HY093]`/`SQLSTATE[42S22]`/`Undefined constant` line in `logs/*.log`
   produced by the A1–A44 run.
3. All P0/P1 steps applied; Section 7 batches D1–D3, D5, D7 executed; D4/D6/D8 reviewed and approved.
4. Existing regression suites match the documented baseline (no new failures).
5. Backup + restore drill passed on the same day as the deploy.
6. Rollback path rehearsed on staging (Section 10.3).

---

## 10. Rollout, monitoring & rollback

### 10.1 Deployment sequence

1. **Freeze** writes: set `settings.site_maintenance = 1` (except admin) or a maintenance window.
2. **Backup** production DB + `uploads/`, `assets/`, `core/temp/client/` (theme files); record table row counts.
3. Deploy code **P0 containment** (S-PAY-00 config + S-PAY-02 + S-API-01) as release 1; smoke A1/A7/A18/A19.
4. Deploy **P1 steps** as release 2; run A5/A6/A11–A17/A20–A22/A26–A28/A30–A32/A34–A38.
5. Apply Section 7 batches D1→D3→D5→D7→D8 with the stated before/after counts; then D4/D6 with finance approval.
6. Deploy **P2/P3 steps** as release 3 (or fold into 2 if the diff is reviewed as one release).
7. Re-enable gateways one at a time after each gateway's step passes its sandbox test; start with the certified
   set 43/44/45 then 40/46/26.
8. Disable maintenance mode; run A39–A44; watch `logs/errors.log` for 60 minutes.

### 10.2 Monitoring after deploy (first 24 h)

- `serviceapi_alert` growth rate (should be ~0 rows outside provider changes), `provider_logs` page latency,
  cron heartbeat age, `orders` states in `cronpending/cronprocessing/submission_uncertain`, pending payments
  >1 h count, `clients.balance` sum vs `client_report` ledger delta, API v2 error-code distribution (114 should
  be 0), login failures vs lockouts, and fatal-error grep on `/health` checks.

### 10.3 Rollback

- Code: `git revert` the release commit(s) — each step is one commit, so a single step can be reverted
  independently. Keep DB migrations additive (no destructive `ALTER` after deploy).
- Config (S-PAY-00): re-enable previously enabled methods from the `SELECT` snapshot taken before the change.
- DB: restore the release backup only if a data batch is wrong; otherwise run the documented reverse SQL for
  batches that are reversible (D1/D5/D7/D8 are reversible with backups; D2/D4 refunds are audited and must
  not be bulk-reverted).

---

## 11. Appendix

### 11.1 Coverage matrix (what was audited, by course)

| Course | Files read/executed | Findings | Plan steps |
|---|---|---|---|
| auth-core | `index.php`, `int/*`, client auth pages, admin login/manager, Database/logger libs | 8 | S-AUTH-01..08, S-RT-08/09 |
| orders | neworder/massorder/orders/services/order + provider crons + SMMApi | 8 | S-ORD-01..10, S-RT-03 |
| payments | payment.php (3,623 lines), 36 handlers, addfunds/history/invoice, payment crons, admin payments | 10 | S-PAY-00..10 |
| admin | admin pages + ~100 AJAX handlers + migrations + views | 9 | S-ADM-01..06, S-RT-01/02/05/06 |
| client-api | api.php (1,007 lines), ajax_data, tickets, child panels, blog, layout | 10 | S-API-01..07 |
| builder | appearance.php + 13 theme_builder_* libs | 8 | S-BLD-01..06 |
| crons | 11 cron jobs + subscriptions/dripfeed/scheduled/refill + scripts | 11 | S-CRON-01..12 |
| verification | 70 HTTP probes, 18 API calls, 17 cron runs, DB integrity SQL, tests, static scans | 10 | S-RT-01..07, Section 7 |
| lead | architecture, DB schema, index/money/perf cross-cutting | 6 | S-RT-08/09, Section 7/8 |

Explicitly **not** audited: vendored libraries, `node_modules`, builder front-end JS/CSS behaviour,
infrastructure outside the repo, and real money movement through external gateways/providers (sandbox only).

### 11.2 File → step index (most-touched files)

| File | Steps |
|---|---|
| `core/module/client/api.php` | S-API-01..05, S-API-07, S-RT-03 |
| `core/module/client/payment.php`, `senangpay.php`, `curlec.php` | S-PAY-01, S-PAY-03..06, S-PAY-10 |
| `core/module/client/auth.php`, `admin/login.php`, `verify.php`, `google.php`, `resetpassword.php` | S-AUTH-01..05, S-RT-07 |
| `core/module/client/massorder.php`, `neworder.php` (lib) | S-ORD-03, S-ORD-08, S-ORD-09 |
| `core/module/client/cron/{sync,providers,api_orders,api_subscriptions,check_subs_status,dripfeed,log_prune}.php` | S-ORD-01/02/04..07/10, S-CRON-01..12 |
| `core/module/client/cron/cron_manager.php`, `cron_lock.php` | S-CRON-03, S-CRON-05 |
| `core/module/admin/dripfeeds.php`, `guard_logs.php`, `services.php`, `reports.php`, `manager.php`, `provider_logs.php`, `cron-sync.php`, `fetch.php` | S-ADM-01..06, S-AUTH-07, S-RT-01/02/05/06 |
| `core/lib/{payment_flow,neworder_page,theme_builder_html_sanitizer,layout_renderer,theme_builder_pages,log_rotation}.php` | S-PAY-07, S-ORD-08, S-BLD-01..06, S-CRON-12 |
| `int/int.php`, `int/config.php`, `int/scriptFunc/grobot.php` | S-AUTH-06, S-RT-07..09 |
| `index.php` | S-BLD-05, S-RT-08 |
| DB (`payment_methods`, `settings`, `serviceapi_alert`, `orders`, `payments`, `clients`, `schema_migrations`) | S-PAY-00, S-RT-01, S-RT-10, Section 7 |

### 11.3 Environment limitations of this audit

- No sandbox credentials for external gateways/providers: callback fixes are validated by payload-contract
  tests and simulated requests, not real money movement. Re-verify A17/A20/A21 in each gateway's sandbox.
- The audit host runs PHP 8.3/MariaDB 10.4; production must be confirmed to the same major versions (PHP ≥ 8.2,
  MariaDB 10.4+ / MySQL 8+). The strict-mode-only failure (S-API-05) will not show up on the audit MariaDB.
- The Twig cache writability failure (F-LEAD-01) is partly a sandbox artifact (`is_writable()` false under the
  agent sandbox) but the production failure mode is real and covered by S-RT-09.
- Runtime probes used a copy of the database; any anomaly counts in Section 7 reflect the snapshot at
  2026-11-09 03:31 (Asia/Kuala_Lumpur). Re-run the counts immediately before executing Section 7.

### 11.4 How to reproduce the audit harness

1. Section 3.2 DB copy → 3.3 test accounts → 3.4 server → 3.5 cron runs.
2. Raw evidence: `artifacts/audit-2026-11-09/verify/http_matrix.tsv`, `api_v2_matrix.txt`, `db_integrity_out.txt`,
   `cron/`, `tests/`, `php_error_inventory.txt`, `bodies/`.
3. Per-course evidence: `artifacts/audit-2026-11-09/findings/{auth-core,orders,payments,admin,client-api,builder,crons,verification}.md`
   — each contains the verbatim snippets and reproductions referenced by the step summaries here.

---

*End of plan. Execute Section 6 in the Section 6.0 order; do not skip a Verification block; run Section 7 only
after the code steps, with a fresh backup.*

