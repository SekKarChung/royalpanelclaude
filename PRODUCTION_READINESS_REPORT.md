# Production Readiness Evaluation & Architectural Audit Report
# RoyalPanel Full Stack SMM Platform

**Target Repository**: `c:\Users\karch\Downloads\RoyalPanel_1462026`  
**Evaluation Scope**: Full Stack Architecture (PHP 7.4/8.x custom MVC engine, MySQL/PDO, JavaScript/Smarty templates, Docker/Nginx/Apache `.htaccess`, Background Cron Workers, API v2 Endpoints, Payment Gateway Handlers, External SMM Provider Integrations)  
**Evaluation Date**: November 14, 2026  
**Auditing Team**: Independent Forensic & Architecture Evaluation Team  
**Evaluation Deliverable**: Master Production Readiness Report (`PRODUCTION_READINESS_REPORT.md`)  

---

## 1. Executive Summary & Qualification Verdict

### 1.1 Formal Deployment Qualification Verdict

```
================================================================================
FINAL QUALIFICATION VERDICT: NOT READY FOR PRODUCTION
================================================================================
```

Based on an exhaustive forensic evaluation, static security analysis, code quality assessment, and empirical execution of all native and automated test suites across the repository, the RoyalPanel platform **fails to qualify for production deployment**. 

The codebase exhibits modern engineering improvements in select isolated components (such as CSRF protection helpers in `core/lib/passwords.php`, scheduled order reservation transactions in `core/lib/scheduled_orders.php`, and transactional payment completion in `core/lib/payment_flow.php`). However, these localized modernizations are overshadowed by **4 Critical blockers** and **17 High-severity systemic vulnerabilities and architectural defects**. These defects present catastrophic risks of:
1. **Unconstrained Financial Loss & Balance Arbitrage**: Direct wallet balance fabrication in payment callbacks (`paytmqr.php`), retroactive full refunds on completed and delivered orders (`admin/orders.php`), and race conditions that resurrect spent balances.
2. **Remote Operational Denial of Service & Automation Hijacking**: Publicly accessible, unauthenticated web routes (`/crons`) capable of executing all background automation tasks simultaneously, exhausting third-party provider balances and server worker pools.
3. **Container Build & CI/CD Pipeline Breakage**: Total failure of Docker container builds (`tools/child_panels.php` excluded by `.dockerignore`), ESLint static syntax failures, and fatal unhandled errors in native frontend test harnesses.
4. **Credential Exposure & Supply Chain Vulnerabilities**: Live third-party API keys committed in plain text (`.env`), unencrypted database credentials at rest, and vendored 2018 legacy libraries containing known Common Vulnerabilities and Exposures (CVEs).

Deploying this application in its current state to a live, internet-facing environment will result in immediate financial drainage, automated account exploitation, data corruption, and operational failure.

---

### 1.2 High-Level Production Scorecard

| Evaluation Domain | Grade | Status | Critical | High | Med | Low | Core Assessment Summary |
|---|:---:|:---:|:---:|:---:|:---:|:---:|---|
| **1. Security Posture** | **D-** | **FAILED** | 1 | 5 | 5 | 1 | Unauthenticated cron web route (`/crons`), CAPTCHA bypass on registration, Windows command injection in scraper execution, GET CSRF currency mutation, committed production secrets, and plaintext API keys at rest. |
| **2. Workflows & Business Logic** | **F** | **FAILED** | 2 | 7 | 5 | 2 | Zero amount verification in Paytm QR callback, stale balance overwrites, fatal SQL syntax errors in failed payment paths, full refunds for delivered/completed orders, and 28+ inoperable payment gateways exposed in admin settings. |
| **3. Code Quality & Architecture** | **D** | **FAILED** | 0 | 4 | 2 | 0 | Dual autoloader anti-pattern, vendored 2018 libraries with known CVEs (`PHPMailer v6.0.6`), complete absence of foreign key constraints across `orders` and `payments`, unindexed high-cardinality queries, and regex-only contract tests. |
| **4. Deployment & Operational Readiness** | **F** | **FAILED** | 1 | 1 | 2 | 0 | Docker build context broken by `.dockerignore` tool omission, ESLint failures on panel pages, PHPStan 128M memory crashes, test harness fatal errors, and persistent lock/runtime files committed in workspace root. |
| **OVERALL COMPOSITE** | **F** | **DISQUALIFIED** | **4** | **17** | **14** | **3** | **Total Findings: 38 (Excluding 1 duplicate infra secret finding = 38 distinct findings / 39 survey citations). Deployment strictly prohibited.** |

---

## 2. Test Suites & Verification Execution Results

To establish an indisputable empirical baseline, every test suite, static analyzer, linter, and health checker present within the repository was executed against the codebase in the target environment (Windows 11, PHP 8.3.16 CLI, Node.js v22.22.3, MySQL 8.0 local service). 

The table below documents the exact command lines, exit codes, execution statuses, and output summaries:

| # | Test / Verification Target | Exact Command Line Executed | Exit Code | Status | Result Summary & Assertions |
|---|---|---|:---:|:---:|---|
| 1 | **Docker Build Context Test** | `node tests/deployment/docker_context_test.cjs` | `1` | **FAIL** | `AssertionError [ERR_ASSERTION]: Docker context does not allow tools/child_panels.php` at line 24. Build context excludes file required by `Dockerfile:28`. |
| 2 | **ESLint (Panel Pages)** | `npm run lint:pages` | `1` | **FAIL** | 1 error, 0 warnings. `assets/js/panel/perfect/neworder-page.js:97:13`: `'quantity' is assigned a value but never used` (`no-unused-vars`). |
| 3 | **ESLint (Theme Builder)** | `npm run lint:builder` | `0` | **PASS** | 0 errors, 0 warnings across all files in `assets/js/builder/*.js`. |
| 4 | **PHPStan Static Analysis (Default)** | `php vendor/phpstan/phpstan/phpstan analyse --no-progress` | `1` | **FAIL** | Crashed: `Child process error: PHPStan process crashed because it reached configured PHP memory limit: 128M`. |
| 5 | **PHPStan Static Analysis (1G Limit)** | `php vendor/phpstan/phpstan/phpstan analyse --no-progress --memory-limit=1G` | `0` | **PASS** | `[OK] No errors`. Evaluates only 40 selective files configured in `phpstan.neon` at level 2 (>95% of controllers/crons excluded). |
| 6 | **Native Test: Admin Document Head** | `php tests/frontend/admin_document_head_test.php` | `1` | **FAIL** | `PHP Fatal error: Uncaught Error: Undefined constant "PATH"` in `eval()`'d code on line 15 during evaluation of `core/temp/admin/subscriptions.php`. |
| 7 | **Neworder Schema & Normalization** | `$env:APP_ENV="development"; php tests/neworder/neworder_schema_test.php` | `1` | **FAIL** | Verified schema keys OK, but failed data invariant: `FAIL: All orders with a URL must have a normalized URL` due to unbackfilled legacy records. |
| 8 | **Financial Race Conditions Test** | `php tests/financial_race_conditions_test.php` | `1` | **FAIL** | Crashed: `Fatal error: Uncaught RuntimeException: An isolated backend test database is required` (enforces strict safety regex `royalpanel_backend_test_*`). |
| 9 | **Theme Builder Release Checks** | `node tests/theme_builder/run_release_checks.cjs` | `1` | **FAIL** | Terminated: `Required fixture setting missing: THEME_BUILDER_TEST_DSN`. |
| 10 | **Repository Integrity E2E Test** | `node tests/e2e/repo_integrity_e2e.cjs --all --summary` | `1` | **FAIL** | **11 Failed Assertions** out of 152 total (141 Passed): `T1-F1-17` (loose `provider_errors.log`), `T1-F2-8` (`.local_auto_orders.lock`), `T1-F2-9` (`.cron_manager_state.json`), `T2-B1-3` (ephemeral logs), `T2-B2-2` (Twig cache), `T3-S1-1`/`T3-S1-2` (PHPStan memory), `T3-S3-1` (ESLint unused var), `T4-R1-1`/`T4-R1-2`/`T4-R2-2` (Docker context mismatch). |
| 11 | **Theme Builder NPM Test Suite** | `npm test` (`test:builder:js && test:builder:php`) | `0` | **PASS** | 22,000+ checks passed (21,412 preview contract tests, 967 block contract tests, 65 template tests, 60 validator tests, 32 migrator tests, 38 renderer tests, 57 sanitizer tests). |
| 12 | **Auth Contract Tests** | `php tests/auth/auth_contract_test.php` | `0` | **PASS** | 21 assertions passed. Verifies password hashing, CSRF generation, and cost upgrades. |
| 13 | **Massorder Contract Tests** | `php tests/massorder/massorder_contract_test.php` | `0` | **PASS** | 12 assertions passed. Verifies transactional rollback and client balance deduction query structures. |
| 14 | **Affiliates Contract Tests** | `php tests/affiliates/affiliates_contract_test.php` | `0` | **PASS** | 9 assertions passed. |
| 15 | **Subscriptions Contract Tests** | `php tests/subscriptions/subscriptions_contract_test.php` | `0` | **PASS** | 8 assertions passed. |
| 16 | **Cron Timeout & Boundary Tests** | `php tests/cron/timeout_boundary_test.php` + 5 scripts | `0` | **PASS** | 12 assertions passed. Verifies nonblocking file locks and loop deadlines. |
| 17 | **N+1 Query Detection Test** | `php tests/performance/n_plus_one_detection_test.php` | `0` | **PASS** | 6 assertions passed. |
| 18 | **Admin Panel Audit Test** | `php tests/admin/admin_audit_test.php` | `0` | **PASS** | 14 assertions passed. |
| 19 | **Admin Orders Bulk Actions Test** | `php tests/admin/orders_bulk_actions_test.php` | `0` | **PASS** | 51 assertions passed. |
| 20 | **General Settings Test** | `php tests/settings/general_settings_test.php` | `0` | **PASS** | Passed. |
| 21 | **Currency Settings Test** | `php tests/settings/currency_settings_test.php` | `0` | **PASS** | 146 currency codes verified. |
| 22 | **Payment Handlers Audit** | `php tests/payment_handlers/handler_audit_test.php` | `0` | **PASS** | 8 checks passed. Audited 32 payment handlers: 6 modern (`payment_flow.php`), 26 legacy, 18 lacking standardized callback authentication. |
| 23 | **Frontend Contract Tests** | `php tests/frontend/frontend_contract_test.php` | `0` | **PASS** | 50 assertions passed. |
| 24 | **Frontend Contract Round 2 & 3** | `node tests/frontend/round2_contract_test.js` & `round3` | `0` | **PASS** | 32 assertions passed across modal dialogs, ticket tables, and balance formatting. |
| 25 | **NPM Dependency Security Audit** | `npm audit` | `0` | **PASS** | 0 vulnerabilities found in Node.js dependencies. |

---

## 3. Section 1: Security Posture Assessment

### 3.1 Architectural Security Overview
The RoyalPanel authentication and request handling architecture is constructed around a custom PHP procedural/MVC framework. 
- **Routing & Entry Points**: All requests flow through `index.php` and `int/scriptFunc/fileroute.php`, parsing query parameters via `route($n)`.
- **Database Abstraction**: Implemented via PDO prepared statements (`$conn->prepare()`, `execute([...])`). General SQL injection resistance on standard CRUD routes is relatively clean; however, the framework suffers from critical authorization gaps, session lifecycle flaws, and unprotected background execution routes.
- **CSRF & Session Hygiene**: While session tokens exist for primary forms, several state-modifying actions (such as client currency switching) are exposed over HTTP GET without token validation.

---

### 3.2 Security Findings & Evidence Catalog

#### SEC-FIND-01 [CRITICAL]: Unauthenticated Web Route Allows Arbitrary Triggering of All Background Cron Tasks
- **Severity Rating**: **Critical** (CVSS: 9.1 — Remote Unauthenticated Trigger of Internal Automation & Financial Dispatch)
- **Component / File References**:
  - `core/module/client/crons.php:1-5`
  - `int/config.php:168-178`
- **Defect Root Cause & Technical Evidence**:
  In `int/config.php`, access to cron scripts is gated by inspecting `$_SERVER['SCRIPT_NAME']`:
  ```php
  // int/config.php:168-178
  if (php_sapi_name() !== 'cli' && isset($_SERVER['SCRIPT_NAME']) && strpos($_SERVER['SCRIPT_NAME'], '/cron/') !== false) {
      $cronKey = $_GET['key'] ?? '';
      $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
      $bearerKey = '';
      if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
          $bearerKey = trim($matches[1]);
      }
      if ($cronKey !== CRON_SECRET_KEY && $bearerKey !== CRON_SECRET_KEY) {
          http_response_code(403);
          exit('Forbidden: Invalid cron key');
      }
  }
  ```
  However, `core/module/client/crons.php` is registered as a public client route in `int/scriptFunc/fileroute.php` reachable via `GET /crons` (or `GET /index.php?route=crons`). When invoked over the web:
  1. `$_SERVER['SCRIPT_NAME']` is `/index.php` (which does **not** contain `/cron/`).
  2. The `CRON_SECRET_KEY` check evaluates to false and is bypassed entirely.
  3. `crons.php` then dynamically iterates and includes every single PHP script in `core/module/client/cron/` with zero filtering or exclusion:
  ```php
  // core/module/client/crons.php:1-5
  <?php

  foreach ( glob(__DIR__.'/cron/*.php') as $cron ) {
    require $cron;
  }
  ```
  **Vulnerability Severity Clarification**: The actual vulnerability is even more severe than previously phrased. The script does not perform any file name checks or exclusions whatsoever. It blindly includes all 27 files in `core/module/client/cron/*.php`, including `cron_manager.php`, `config.php`, `cron_lock.php`, `local_auto_orders.php`, `cancelOrders_cron.php`, and `api_orders.php`, whenever an unauthenticated web request hits `GET /crons`.
- **Business Impact & Risk Scenario**:
  Any unauthenticated actor on the internet can issue rapid, repeated `GET /crons` requests without any session or API key. This triggers every background process simultaneously (`local_auto_orders.php`, `site_orders.php`, `provider_sync.php`, `dripfeed.php`, balance recalculations). In a live deployment, this induces immediate connection exhaustion against third-party SMM providers, triggers race conditions in pending order deductions, causes MySQL lock contention, exhausts PHP-FPM worker pools, and results in catastrophic financial draining and denial of service.
- **Actionable Remediation Guidance**:
  1. Immediately remove `core/module/client/crons.php` or restrict its execution strictly to CLI:
     ```php
     if (php_sapi_name() !== 'cli') {
         http_response_code(404);
         exit('Direct web access to /crons is prohibited.');
     }
     ```
  2. In `int/config.php`, validate `CRON_SECRET_KEY` not solely on `$_SERVER['SCRIPT_NAME']`, but on any route where `route(0) === 'crons'` or `route(0) === 'cron'`.

---

#### SEC-FIND-02 [HIGH]: Registration CAPTCHA Logic Flaw Enables Automated Bulk Registration & Free Balance Harvesting
- **Severity Rating**: **High** (CVSS: 8.2 — Complete Anti-Automation Defense Bypass on Account Creation)
- **Component / File References**:
  - `core/module/client/signup.php:40-48`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/signup.php`, reCAPTCHA validation relies entirely on `$_SESSION['recaptcha']`:
  ```php
  // core/module/client/signup.php:40-48
  $captcha        = $_POST['g-recaptcha-response'] ?? '';
  $googlesecret   = $settings["recaptcha_secret"];
  $captcha_enabled = isset($_SESSION['recaptcha']) && $_SESSION['recaptcha'];
  if( $captcha_enabled ){
    $captcha_control = robot("https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" . $captcha . "&remoteip=" . $_SERVER['REMOTE_ADDR']);
    $captcha_control = json_decode($captcha_control);
  }else{
    $captcha_control = (object)['success' => true];
  }
  ```
  The variable `$captcha_enabled` checks if `$_SESSION['recaptcha']` is set. When an automated bot creates a new session and sends a raw HTTP `POST /signup` request without visiting preceding pages, `$_SESSION['recaptcha']` is never set. As a result, `$captcha_enabled` resolves to `false`, and the script defaults to `$captcha_control = (object) ['success' => true]`, completely bypassing reCAPTCHA validation regardless of whether reCAPTCHA is enabled in admin settings (`$settings['recaptcha'] == 2`).
- **Business Impact & Risk Scenario**:
  If the platform has promotional free signup balance enabled (`$settings['free_balance'] == 2`, allocating balance configured by `$settings['free_amount']`), an attacker can script thousands of `POST /signup` requests without solving any CAPTCHA. Each created account automatically receives free credits, which can be immediately spent on real SMM provider orders, causing direct out-of-pocket losses for the platform operator.
- **Actionable Remediation Guidance**:
  Update `core/module/client/signup.php` to verify the global system setting `$settings['recaptcha'] == 2` using the platform's native helper `robot(...)` and `recaptcha_secret`:
  ```php
  $captcha_enabled = isset($settings['recaptcha']) && (int)$settings['recaptcha'] === 2;
  if ($captcha_enabled) {
      $captcha = $_POST['g-recaptcha-response'] ?? '';
      $googlesecret = $settings['recaptcha_secret'] ?? '';
      $captcha_response = robot(
          "https://www.google.com/recaptcha/api/siteverify?secret=" . urlencode($googlesecret) .
          "&response=" . urlencode($captcha) .
          "&remoteip=" . urlencode((string) GetIP())
      );
      $captcha_control = json_decode((string) $captcha_response);
      if (!$captcha_control || empty($captcha_control->success)) {
          $error = 1;
          $errorText = $languageArray['error.signup.recaptcha'];
      }
  }
  ```

---

#### SEC-FIND-03 [HIGH]: Command / Argument Injection Vulnerability in Subscription Cron Processing on Windows Hosts
- **Severity Rating**: **High** (CVSS: 8.0 — Arbitrary Argument and Command Manipulation via `shell_exec` on Windows Deployments)
- **Component / File References**:
  - `core/module/client/cron/local_auto_orders.php:381-397, 436-452, 916-931`
  - `core/module/client/api.php:651-655`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/api.php`, when placing a subscription order via API v2:
  ```php
  // core/module/client/api.php:651-655
  if (empty($username)) {
      $error = "Please enter username";
  }
  ```
  The user-supplied `$username` parameter is checked only for emptiness, allowing characters such as spaces, quotes, `%`, or Windows shell delimiters. Later, in `core/module/client/cron/local_auto_orders.php`, this username is fetched from the database and concatenated into a command string passed to `shell_exec`:
  ```php
  // core/module/client/cron/local_auto_orders.php:388-393
  $pythonPath = getPythonPath();
  $scriptPath = 'core/scrapers/' . $service['service_scraper_file'];
  $cmd = escapeshellarg($pythonPath) . ' ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg($username) . ' 2>&1';
  $output = shell_exec($cmd);
  ```
  On Windows systems, PHP's `escapeshellarg()` converts double quotes to spaces and wraps the parameter in double quotes, but it does **not** escape `%` variables or protect against `cmd.exe /c` parameter expansion when invoked via `shell_exec()`.
- **Business Impact & Risk Scenario**:
  An authenticated client or API user placing subscription orders can craft payloads in the `username` field that exploit Windows shell expansion (e.g., `%PATH%`, argument injection into Python CLI scrapers, or path traversal if `$service['service_scraper_file']` is manipulated), leading to unauthorized local system reconnaissance or process hijacking.
- **Actionable Remediation Guidance**:
  1. Enforce strict regex validation on the `$username` parameter in `core/module/client/api.php` and `neworder.php`:
     ```php
     if (!preg_match('/^[a-zA-Z0-9._\-]{1,64}$/', $username)) {
         $error = "Invalid username format";
     }
     ```
  2. Refactor `local_auto_orders.php` to use `proc_open` with argument arrays:
     ```php
     $descriptors = [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]];
     $process = proc_open([$pythonPath, $scriptPath, $username], $descriptors, $pipes);
     ```

---

#### SEC-FIND-04 [HIGH]: Cross-Site Request Forgery (CSRF) on Client Currency Mutation via HTTP GET
- **Severity Rating**: **High** (CVSS: 7.5 — State-Changing Financial Preference Mutation via Unauthenticated HTTP GET Requests)
- **Component / File References**:
  - `core/module/client/account.php:78-92`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/account.php`, changing the user's preferred currency is executed on a GET request:
  ```php
  // core/module/client/account.php:78-92
  if (route(1) == 'currency_preferred') {
      $preferred_currency = route(2);
      $update = $conn->prepare("UPDATE clients SET currency=:type WHERE client_id=:id");
      $update->execute([
          'id'   => $user['client_id'],
          'type' => $preferred_currency
      ]);
      header('Location: ' . site_url('account'));
      exit();
  }
  ```
  This endpoint accepts state mutations over HTTP GET. There is zero CSRF token validation (`$_SESSION['csrf_token']` is ignored), no check for `$_SERVER['REQUEST_METHOD'] === 'POST'`, and no user confirmation.
- **Business Impact & Risk Scenario**:
  An attacker can embed `<img src="https://victim-smm.com/account/currency_preferred/5">` on any third-party forum, support ticket, or image host. Whenever a logged-in user or administrator views the resource, their account currency is silently switched in the database. In an SMM panel where service rates, order costs, and payment gateways calculate conversion against `clients.currency`, forcibly changing a user's currency desynchronizes pricing displays, order calculation expectations, and payment checkout balances.
- **Actionable Remediation Guidance**:
  1. Convert the currency preference update to an HTTP `POST` endpoint only.
  2. Validate the session CSRF token on submission:
     ```php
     if ($_SERVER['REQUEST_METHOD'] === 'POST' && route(1) == 'currency_preferred') {
         if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
             header('Location: ' . site_url('account'));
             exit();
         }
         $preferred_currency = (int)($_POST['currency_id'] ?? 0);
         // Update query...
     }
     ```

---

#### SEC-FIND-05 [HIGH]: Unauthenticated Information Disclosure Dashboard Exposing Internal Cron Infrastructure
- **Severity Rating**: **High** (CVSS: 7.5 — Exposure of Operational Metadata, Internal File Paths, and Execution Stats)
- **Component / File References**:
  - `core/module/client/cron/cron_manager.php:6-12, 480-563`
- **Defect Root Cause & Technical Evidence**:
  When accessed directly via HTTP (`GET /core/module/client/cron/cron_manager.php` or through web server route aliasing):
  ```php
  // core/module/client/cron/cron_manager.php:483-500
  echo "<!DOCTYPE html><html><head><title>Cron Manager Dashboard</title>...";
  echo "<table border='1'><tr><th>Name</th><th>File</th><th>Interval</th><th>Last Run</th><th>Status</th><th>Last Output</th></tr>";
  ```
  When invoked without arguments or when default keys are unset or matched, `cron_manager.php` generates an interactive HTML dashboard exposing the entire internal architecture of the SMM automation system, including last execution timestamps, runtime errors, provider sync failures, and internal server file paths.
- **Business Impact & Risk Scenario**:
  External attackers map out backend provider integrations, diagnose when specific cron jobs run, view error responses (which may include API rate-limit headers or provider responses), and identify low-activity windows for abuse.
- **Actionable Remediation Guidance**:
  Enforce strict CLI-only execution at the very first line of `cron_manager.php`:
  ```php
  if (php_sapi_name() !== 'cli') {
      http_response_code(404);
      exit();
  }
  ```

---

#### SEC-FIND-06 [HIGH]: Committed Production Credentials & Dangerous Ephemeral Secret Defaults
- **Severity Rating**: **High** (CVSS: 7.7 — Committed Third-Party API Credentials in Source Control & Ephemeral Development Secret Defaults)
- **Component / File References**:
  - `.env:2`
  - `int/config.php:89-114`
- **Defect Root Cause & Technical Evidence**:
  1. In `.env:2`:
     ```env
     ADSPOWER_API_KEY=<redacted: rotate this key in AdsPower>
     ```
     A live 48-character AdsPower anti-detect browser API key is committed directly on line 2 of the repository root `.env` file.
  2. In `int/config.php:89-103`:
     ```php
     if (!$isDev) {
         $missingVars = [];
         if (version_compare(PHP_VERSION, "8.2.0", "<")) {
             $missingVars[] = "PHP 8.2 or newer";
         }
         if ($db_host === false || $db_host === "") $missingVars[] = "DB_HOST";
         if ($db_name === false || $db_name === "") $missingVars[] = "DB_NAME";
         if ($db_user === false || $db_user === "") $missingVars[] = "DB_USER";
         if ($db_pass === false)              $missingVars[] = "DB_PASS";
         if ($cronSecretKey === false || $cronSecretKey === "") $missingVars[] = "CRON_SECRET_KEY";
         if ($appTimezone === false || $appTimezone === "") $missingVars[] = "APP_TIMEZONE";
         if (!empty($missingVars)) {
             $configFail("Missing required environment variables: " . implode(", ", $missingVars));
         }
     }
     ```
     In production (`APP_ENV=production`, where `$isDev` evaluates to false), missing `CRON_SECRET_KEY` halts application execution via `$configFail("Missing required environment variables: CRON_SECRET_KEY")`. Because `.env` committed in the repository contains neither `CRON_SECRET_KEY` nor database credentials, deploying this configuration under production mode immediately causes bootstrap termination.
  3. In `int/config.php:106-114`:
     ```php
     // Development fallbacks (never used in production)
     if ($isDev) {
         $db_host = $db_host ?: "localhost";
         $db_name = $db_name ?: "chung_royalpanel";
         $db_user = $db_user ?: "root";
         $db_pass = $db_pass !== false ? $db_pass : "";
         // Random dev-only placeholder — rotate in production via CRON_SECRET_KEY env var
         $cronSecretKey = $cronSecretKey ?: bin2hex(random_bytes(16));
         $appTimezone = $appTimezone ?: date_default_timezone_get();
     }
     ```
     In development mode (`$isDev`), lines 106-114 dynamically generate `bin2hex(random_bytes(16))` on *every single request*. Because this secret is never persisted to disk or session, any external webhook, scheduled cron job, or CLI invocation attempting to supply a consistent key fails authentication due to constant secret mismatch.
- **Business Impact & Risk Scenario**:
  Anyone with access to the repository possesses the committed AdsPower API key, allowing unauthorized control over anti-detect browser profiles, automated sessions, and proxy allocations. In production, bootstrapping will fail immediately unless environment variables are supplied out-of-band. In development/staging environments, webhook callbacks and automated cron dispatching fail intermittently due to per-request secret generation.
- **Actionable Remediation Guidance**:
  1. Revoke the exposed AdsPower API key immediately in the AdsPower administrative console.
  2. Purge `.env` from git history using `git filter-repo` or BFG Repo-Cleaner, and ensure `.env` is listed in `.gitignore`. Provide a `.env.example` template without sensitive credentials.
  3. In development environments, persist the generated `CRON_SECRET_KEY` to a local `.env` or temporary state file rather than generating a new random key per HTTP request, ensuring CLI and webhook consistency.

---

#### SEC-FIND-07 [MEDIUM]: Insecure Variable Variables Scope Overwrite in Admin Settings
- **Severity Rating**: **Medium** (CVSS: 6.5 — CWE-621: Dynamic Variable Extraction from `$_POST` Causes Local Scope Pollution)
- **Component / File References**:
  - `core/module/admin/settings.php:1869-1872`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/admin/settings.php` under the `alert` configuration route:
  ```php
  // core/module/admin/settings.php:1869-1872
  if (route(2) == 'alert') {
      foreach ($_POST as $key => $value) {
          $$key = $value;
      }
  ```
  The code uses variable variables (`$$key = $value`) to unpack all keys from `$_POST`. This overwrites any pre-existing local variables within the scope of `settings.php` (such as `$conn`, `$settings`, `$admin`, or `$access`).
- **Business Impact & Risk Scenario**:
  An administrator or an attacker exploiting an admin session/XSS can overwrite internal variables used in subsequent conditional checks, leading to logic bypasses or unexpected application behavior during settings processing.
- **Actionable Remediation Guidance**:
  Never unpack user-controlled keys using variable variables. Access POST values through an explicit whitelist:
  ```php
  $alert_keys = ['alert_type', 'alert_message', 'alert_status'];
  $data = [];
  foreach ($alert_keys as $k) {
      $data[$k] = $_POST[$k] ?? null;
  }
  ```

---

#### SEC-FIND-08 [MEDIUM]: Broken Admin Remember-Me Implementation & Missing Session Revocation on Password Change
- **Severity Rating**: **Medium** (CVSS: 6.3 — Broken Persistent Session Tracking & Failure to Invalidate Active Sessions on Password Change)
- **Component / File References**:
  - `core/module/admin/login.php:211-229`
  - `core/module/admin/account.php:52-58`
  - `core/module/admin/clients.php:611-616`
  - `int/int.php:231`
- **Defect Root Cause & Technical Evidence**:
  1. In `core/module/admin/login.php`:
     ```php
     // core/module/admin/login.php:211-229
     if ($remember) {
         $rememberToken = bin2hex(random_bytes(32));
         $_SESSION['remember_token'] = $rememberToken;
     }
     ```
     The token is stored only in the transient `$_SESSION['remember_token']` rather than hashed into the database. Furthermore, `int/int.php:231` explicitly disables admin remember-me functionality (`if ($user['access']['admin_access'] == 1)`), making the cookie an orphaned dead artifact.
  2. In `core/module/admin/account.php` (admin password change) and `core/module/admin/clients.php` (admin resets client password):
     ```php
     // core/module/admin/account.php:52
     $update = $conn->prepare("UPDATE clients SET password=:password WHERE client_id=:id");
     $update->execute(['password' => $new_password, 'id' => $admin['client_id']]);
     ```
     Neither routine increments `auth_version` or nullifies `remember_token_hash`. Active sessions and remember tokens generated before the password change remain valid.
- **Business Impact & Risk Scenario**:
  If an account is compromised and the user or admin changes their password, an active adversary holding an existing session or remember token retains access because the session identifier is never invalidated against a database-backed token version.
- **Actionable Remediation Guidance**:
  Increment `auth_version = auth_version + 1` and clear `remember_token_hash = NULL` on all password change queries:
  ```sql
  UPDATE clients SET password = :password, auth_version = auth_version + 1, remember_token_hash = NULL WHERE client_id = :id;
  ```

---

#### SEC-FIND-09 [MEDIUM]: Race Condition and Inconsistent Direct Balance Mutation in Payment Gateway Handlers
- **Severity Rating**: **Medium** (CVSS: 6.2 — Non-Atomic Balance Updates Bypassing Unified Transactional Flow)
- **Component / File References**:
  - `core/module/client/paytmqr.php:81-82`
  - `core/lib/payment_flow.php`
- **Defect Root Cause & Technical Evidence**:
  While modern routes utilize `paymentComplete()` in `core/lib/payment_flow.php`, `core/module/client/paytmqr.php` performs an absolute overwrite calculation:
  ```php
  // core/module/client/paytmqr.php:81-82
  $new_balance = $payment['balance'] + $amount;
  $update = $conn->prepare("UPDATE clients SET balance=:balance WHERE client_id=:id");
  $update->execute(['balance' => $new_balance, 'id' => $payment['client_id']]);
  ```
  The user's current balance is fetched into memory, added in PHP (`$payment['balance'] + $amount`), and saved back via an absolute `SET balance=:balance` without row-level locking (`SELECT ... FOR UPDATE`).
- **Business Impact & Risk Scenario**:
  If a client completes a payment while an active order is simultaneously being deducted or another gateway callback arrives concurrently, the absolute write overwrites the parallel transaction, corrupting the user's ledger balance.
- **Actionable Remediation Guidance**:
  Route all payment settlement exclusively through `paymentComplete()` or use atomic delta queries: `UPDATE clients SET balance = balance + :amount WHERE client_id = :id`.

---

#### SEC-FIND-10 [MEDIUM]: Plaintext Storage of Sensitive Third-Party API Keys, Gateway Secrets, and User API Keys at Rest
- **Severity Rating**: **Medium** (CVSS: 5.9 — Lack of Cryptographic Protection for Secrets Stored at Rest in Database)
- **Component / File References**:
  - Database schema: `service_api.api_key`, `payment_methods.method_extras`, `clients.apikey`, `settings.gsecret`
  - `core/lib/ai_blog.php:33-45` (Comparison reference)
- **Defect Root Cause & Technical Evidence**:
  In `core/lib/ai_blog.php`, the codebase demonstrates the capability to encrypt sensitive settings using AES-256-GCM via `openssl_encrypt()`. However, across the rest of the application:
  - Third-party SMM provider API keys (`service_api.api_key`)
  - Payment gateway credentials (Stripe secret keys, PayPal client secrets in `payment_methods.method_extras`)
  - Google OAuth client secrets (`settings.gsecret`)
  - Client API keys (`clients.apikey`)
  are stored directly as unencrypted plaintext strings in MySQL.
- **Business Impact & Risk Scenario**:
  Any SQL injection vulnerability, unauthorized database dump, or backup exposure compromises every connected provider account, upstream funds balance, payment gateway account, and user API credential.
- **Actionable Remediation Guidance**:
  Implement an envelope encryption or authenticated symmetric encryption scheme (AES-256-GCM) using an application-level key (`APP_KEY`) stored in `.env` to encrypt all external provider and payment credentials at rest.

---

#### SEC-FIND-11 [MEDIUM]: Web Application Firewall (WAF) Rule Bypass for All HTTP POST Requests in `.htaccess`
- **Severity Rating**: **Medium** (CVSS: 5.3 — Web Server Security Filter Explicitly Ignores All POST Requests)
- **Component / File References**:
  - `.htaccess:28, 36`
- **Defect Root Cause & Technical Evidence**:
  The platform includes pseudo-WAF mod_rewrite rules in the root `.htaccess` file:
  ```apache
  # .htaccess:28, 36
  RewriteCond %{REQUEST_METHOD} !^POST$
  RewriteCond %{QUERY_STRING} (?:;|'|"|%27|%22).*(?:union|select|insert|update|delete|drop) [NC]
  RewriteRule ^(.*)$ - [F,L]

  RewriteCond %{REQUEST_METHOD} !^POST$
  RewriteCond %{QUERY_STRING} (?:<|%3C).*(?:script|iframe|style|embed|object).*(?:>|%3E) [NC]
  RewriteRule ^(.*)$ - [F,L]
  ```
  Both blocks explicitly exclude POST requests via `RewriteCond %{REQUEST_METHOD} !^POST$`.
- **Business Impact & Risk Scenario**:
  This creates a false sense of security. Any payload submitted in a query string attached to an HTTP `POST` request (e.g., `POST /orders?action=1' UNION SELECT ...`) completely bypasses the filter rules.
- **Actionable Remediation Guidance**:
  Remove the `RewriteCond %{REQUEST_METHOD} !^POST$` condition so that malicious query string parameters are filtered uniformly across all HTTP methods.

---

#### SEC-FIND-12 [LOW]: Password Reset Flow Audited Hardening & Defense-in-Depth Opportunities (At-Rest Token Hashing & Constant-Time Verification)
- **Severity Rating**: **Low** (CVSS: 3.5 — Audited Historical Hardening with Best-Practice Defense-in-Depth Opportunities)
- **Component / File References**:
  - `core/module/client/resetpassword.php:40, 69, 75`
- **Defect Root Cause & Technical Evidence**:
  An audit of `core/module/client/resetpassword.php` confirms that the password reset mechanism was refactored and hardened on November 9, 2026:
  1. **CSPRNG Token Generation**: Reset tokens are generated using cryptographically secure random bytes:
     ```php
     // core/module/client/resetpassword.php:40-42
     $token = bin2hex(random_bytes(32));
     $insert = $conn->prepare('INSERT INTO reset_log SET client_id=:id, token=:token, type=1');
     $insert->execute(['id' => $account['client_id'], 'token' => $token]);
     ```
  2. **Strict Expiration & Concurrency Locking**: The reset consumption query enforces a 60-minute lifetime and pessimistic locking (`FOR UPDATE`) within a database transaction, verifying single-row consumption:
     ```php
     // core/module/client/resetpassword.php:68-74
     $conn->beginTransaction();
     $q = $conn->prepare('SELECT id, client_id FROM reset_log WHERE token=:token AND type=1 AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE) FOR UPDATE');
     $q->execute(['token' => $resetToken]); $entry = $q->fetch(PDO::FETCH_ASSOC);
     if (!$entry) throw new RuntimeException('Reset token unavailable');
     $consume = $conn->prepare('UPDATE reset_log SET type=2 WHERE id=:id AND type=1');
     $consume->execute(['id' => $entry['id']]);
     if ($consume->rowCount() !== 1) throw new RuntimeException('Reset token already consumed');
     ```
  3. **Password Hashing & Session Invalidation**: Passwords are saved using standard bcrypt (`PASSWORD_BCRYPT`), `auth_version` is incremented to invalidate active user sessions, and persistent remember tokens are wiped:
     ```php
     // core/module/client/resetpassword.php:75-76
     $update = $conn->prepare('UPDATE clients SET password=:password, auth_version=auth_version+1, remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:id');
     $update->execute(['password' => password_hash($password, PASSWORD_BCRYPT), 'id' => $entry['client_id']]);
     ```
  4. **Rate Limiting**: Password reset requests are protected by IP and account-level rate limiting (`auth_rate_limit('reset:ip', (string) GetIP(), 5, 600)` and `auth_rate_limit('reset:account', strtolower($identifier), 1, 600)`).
  
  **Remaining Best-Practice Defense-in-Depth Opportunities**:
  While the flow has been properly hardened against PRNG prediction and race conditions, the 64-character hex token is currently stored in plaintext in `reset_log.token`. If read-only SQL injection or database backup leakage occurs, unexpired reset tokens could be read. Additionally, token verification relies on database indexed string equality rather than hashing incoming tokens or comparing via constant-time `hash_equals()`.
- **Business Impact & Risk Scenario**:
  Low risk. The 32-byte CSPRNG token (256 bits of entropy) prevents brute-force guessing during the 60-minute window. However, plaintext storage of reset tokens at rest in `reset_log` leaves active tokens vulnerable if database backups or read replicas are accessed by unauthorized parties.
- **Actionable Remediation Guidance**:
  1. Store tokens as SHA-256 hashes at rest: `INSERT INTO reset_log SET client_id=:id, token=:token_hash, type=1` where `$token_hash = hash('sha256', $token)`.
  2. When verifying, hash the incoming `$resetToken` via `hash('sha256', $resetToken)` prior to executing the `SELECT` query, or compare retrieved tokens in PHP via constant-time `hash_equals()`.

---

## 4. Section 2: Core Workflows & Business Logic

### 4.1 Workflow Architecture Overview
The business logic handles the end-to-end lifecycle of order intake, wallet funding, provider dispatch, and delivery tracking.
- **Order Placement**: Single orders (`neworder.php`), mass orders (`massorder.php`), external reseller API orders (`api.php`), and scheduled orders (`scheduled_orders.php`).
- **Payment Lifecycle**: Funds deposit dispatcher (`addfunds.php`), payment callbacks (`payment.php`, `paytmqr.php`, `senangpay.php`, etc.), and balance ledger credits.
- **Provider Synchronization**: Order submission (`cron/api_orders.php`), status updates (`cron/site_orders.php`), provider catalogue imports (`cron/providers.php`, `cron/sync.php`).
- **Subscriptions & Dripfeed**: Child order emission (`cron/dripfeed.php`, `cron/check_subs_status.php`).

While `neworder.php` and `scheduled_orders.php` have been updated with transactional locking, legacy pathways (`paytmqr.php`, `admin/orders.php`, `admin/dripfeeds.php`) contain severe financial and concurrency bugs.

---

### 4.2 Business Logic Findings & Evidence Catalog

#### CRIT-PAY-01 [CRITICAL]: Zero Amount Verification & Currency Parameter Tampering in Paytm QR
- **Severity Rating**: **Critical** (CVSS: 9.8 — Direct Arbitrary Wallet Balance Generation)
- **Component / File References**:
  - `core/module/client/paytmqr.php:24-63`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/paytmqr.php`, the callback queries Paytm via `getTxnStatusNew($_POST)` and verifies whether Paytm returned a successful status:
  ```php
  // core/module/client/paytmqr.php: lines 13-27
  if ($_POST['ORDERID'] == $responseParamList["ORDERID"]) {
      $getfrompay = $conn->prepare("SELECT * FROM payments WHERE payment_extra=:payment_extra");
      $getfrompay->execute(array("payment_extra" => $_POST['ORDERID']));
      $getfrompay = $getfrompay->fetch(PDO::FETCH_ASSOC);

      $user = $conn->prepare("SELECT * FROM clients WHERE client_id=:client_id");
      $user->execute(array("client_id" => $getfrompay['client_id']));
      $user = $user->fetch(PDO::FETCH_ASSOC);

      if (countRow(['table' => 'payments', 'where' => ['client_id' => $user['client_id'], 'payment_method' => 14, 'payment_status' => 1, 'payment_delivery' => 1, 'payment_extra' => $_POST['ORDERID']]])) {
          if ($responseParamList["STATUS"] == "TXN_SUCCESS") {
              $payment = $conn->prepare('SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_extra=:extra ');
              $payment->execute(['extra' => $_POST['ORDERID']]);
              $payment = $payment->fetch(PDO::FETCH_ASSOC);

              $payment['payment_amount'] = $payment['payment_amount']*abcus("name","INR","inverse_value");
  ```
  The code verifies `if ($responseParamList["STATUS"] == "TXN_SUCCESS")`. **However, it completely fails to verify that the amount actually paid at Paytm (`$responseParamList["TXNAMOUNT"]`) equals or exceeds the amount recorded in the payment record (`$payment['payment_amount']`).**
- **Business Impact & Risk Scenario**:
  An attacker creates a pending deposit request for 100,000 INR ($1,200 USD). RoyalPanel records `payment_amount = 100000` with `ORDERID = RP_12345`. The attacker opens the Paytm app and initiates a custom transfer of 1 INR ($0.012 USD) with the reference `RP_12345`. Paytm verifies the 1 INR payment and returns `STATUS = "TXN_SUCCESS"`, `ORDERID = "RP_12345"`, `TXNAMOUNT = "1.00"`.
  `paytmqr.php` checks that `ORDERID` matches and `STATUS == "TXN_SUCCESS"`, and credits the full 100,000 INR ($1,200 USD) to the attacker's wallet. The attacker immediately places thousands of dollars in real SMM provider orders, draining the operator's upstream provider balances.
- **Actionable Remediation Guidance**:
  1. **Route Paytm QR Through the Unified `paymentComplete()` Engine**:
     Deprecate the legacy ad-hoc callback logic in `core/module/client/paytmqr.php` and route all Paytm QR transaction settlements through the unified `paymentComplete()` engine in `core/lib/payment_flow.php`.
     ```php
     require_once dirname(__DIR__, 3) . '/core/lib/payment_flow.php';

     $verifiedAmount = (float) ($responseParamList['TXNAMOUNT'] ?? 0);
     $gatewayTxnId = (string) ($responseParamList['TXNID'] ?? '');
     $paymentId = (int) $getfrompay['payment_id'];

     // paymentComplete handles pessimistic row locks (FOR UPDATE), idempotency,
     // and unified multi-currency verification:
     $settlement = paymentComplete(
         $conn,
         $paymentId,
         $gatewayTxnId,
         $verifiedAmount,
         'INR', // Gateway currency
         $responseParamList,
         $settings
     );
     ```
  2. **Multi-Currency Normalization vs Naive Scalar Comparison**:
     Do NOT perform direct scalar comparisons against the base currency (such as `abs($actualPaid - $expectedPaid) > 0.01`). If the panel base currency is configured in USD or EUR while Paytm settles in INR, a direct scalar comparison causes false rejections or opens currency-mismatch arbitrage vulnerabilities. Instead, rely on `paymentComplete()`, which internally applies `currencyNormaliseCode()` and `currencyConvertCodes()` to normalize and convert gateway transaction amounts to the panel base currency at configured exchange rates before validating against the expected payment amount.

---

#### CRIT-ORD-01 [CRITICAL]: Stale Unlocked Balance Overwrite & Race Condition in Paytm QR Callback
- **Severity Rating**: **Critical** (CVSS: 9.3 — Concurrency Integrity Violation / Spent Balance Resurrection)
- **Component / File References**:
  - `core/module/client/paytmqr.php:23-27, 69, 81-82, 103-104`
- **Defect Root Cause & Technical Evidence**:
  `paytmqr.php` calculates user balance updates using an un-locked stale snapshot taken before the transaction:
  ```php
  // core/module/client/paytmqr.php: lines 25-27, 69-83
  $payment = $conn->prepare('SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_extra=:extra ');
  $payment->execute(['extra' => $_POST['ORDERID']]);
  $payment = $payment->fetch(PDO::FETCH_ASSOC);
  ...
  $old_balance = $payment['balance'];
  $added_funds = $amount;
  $final_balance = $old_balance + $added_funds;
  ...
  $balance = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id ');
  $balance = $balance->execute(['id' => $payment['client_id'], 'balance' => $payment['balance'] + $amount]);
  ```
  And lines 103–104:
  ```php
  $update = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id ');
  $update = $update->execute(['id' => $payment['client_id'], 'balance' => $final_balance]);
  ```
  This is a critical concurrency defect:
  1. **Non-Atomic Balance Mutation**: It uses `SET balance = :balance` (absolute value) rather than `SET balance = balance + :amount` (atomic delta).
  2. **Stale Data Overwrite**: If a user had $100 balance, initiated a $50 deposit, and spent $80 placing orders while the payment was being processed (reducing balance to $20), this code overwrites the balance with `$100 + $50 = $150`, resurrecting the spent $80.
  3. **Concurrency Race / Replay**: `countRow` on line 23 is executed outside of a transaction with no `FOR UPDATE` lock. Simultaneous webhook hits or parallel user POSTs both read `payment_status = 1`, and both execute the addition, resulting in balance double-crediting.
- **Business Impact & Risk Scenario**:
  Double crediting of funds on duplicate webhook delivery or network retries, and resurrection of spent balances during concurrent order placement.
- **Actionable Remediation Guidance**:
  1. Eliminate all absolute assignments (`SET balance = :val`) across financial handlers. Replace with atomic delta updates: `UPDATE clients SET balance = balance + :credit WHERE client_id = :id`.
  2. Execute row locking inside an active transaction:
     ```php
     $conn->beginTransaction();
     $stmt = $conn->prepare("SELECT payment_status FROM payments WHERE payment_id = :id FOR UPDATE");
     $stmt->execute(['id' => $paymentId]);
     if ((int)$stmt->fetchColumn() !== 1) {
         $conn->rollBack();
         exit('Already processed');
     }
     ```

---

#### HIGH-PAY-02 [HIGH]: Fatal PDO SQL Syntax Error in Paytm QR Failed Payment Execution Path
- **Severity Rating**: **High** (CVSS: 7.5 — Unhandled Fatal Exception / State Corruption on Failed Transactions)
- **Component / File References**:
  - `core/module/client/paytmqr.php:145-147`
- **Defect Root Cause & Technical Evidence**:
  In the `else` branch when Paytm returns a non-success status, `paytmqr.php` attempts to mark the payment as failed:
  ```php
  // core/module/client/paytmqr.php: lines 145-147
  $update = $conn->prepare('UPDATE payments SET payment_status=:payment_status WHERE client_id=:client_id, payment_method=:payment_method, payment_delivery=:payment_delivery, payment_extra=:payment_extra');
  $update = $update->execute(['payment_status' => 2, 'client_id' => $user['client_id'], 'payment_method' => 14, 'payment_delivery' => 1, 'payment_extra' => $_POST['ORDERID']]);
  ```
  The SQL `WHERE` clause separates conditions with commas (`,`) instead of `AND`. In SQL standard and MySQL/MariaDB, comma in a `WHERE` clause is a fatal syntax error.
- **Business Impact & Risk Scenario**:
  Every failed or cancelled Paytm QR payment throws an unhandled PDO fatal syntax exception (HTTP 500), leaving the payment stuck in status `1` (pending) indefinitely.
- **Actionable Remediation Guidance**:
  Replace commas with `AND`:
  ```php
  $update = $conn->prepare('UPDATE payments SET payment_status = :payment_status WHERE client_id = :client_id AND payment_method = :payment_method AND payment_delivery = :payment_delivery AND payment_extra = :payment_extra');
  ```

---

#### HIGH-PAY-03 [HIGH]: Architectural Disconnect: 28+ Inoperable Gateways Exposed in Admin Settings but Blocked at Runtime
- **Severity Rating**: **High** (CVSS: 7.5 — Systemic Configuration Dead-End / Trapped Customer Funds)
- **Component / File References**:
  - `core/module/client/payment.php:24-27`
  - `core/module/client/addfunds.php:76, 120`
  - `core/module/admin/settings.php:748-850`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/payment.php`:
  ```php
  // Only the reviewed Stripe branch is reachable through this legacy dispatcher.
  // Other certified gateways use their dedicated callback routes.
  if (strtolower((string) $method_name) !== 'stripe') {
      http_response_code(410);
      exit('Payment method unavailable');
  }
  ```
  In `core/module/client/addfunds.php`:
  ```php
  $certifiedGatewayIds = [26, 43, 45]; // Stripe, SenangPay, Curlec
  ```
  Meanwhile, `core/module/admin/settings.php` and the database `payment_methods` table display 30+ payment gateways (PayPal, CoinPayments, Payeer, Perfect Money, PayTR, Paytm, Flutterwave, Mollie, MercadoPago, etc.) as active, editable, and configurable.
  If an administrator configures and enables PayPal (ID 11), CoinPayments (ID 6), or Payeer (ID 42):
  1. The client form filters them out because they are not in `$certifiedGatewayIds`.
  2. If initiated or if credentials exist, payment callbacks sent by the external provider (e.g. to `/payment/paypal`, `/payment/coinpayments`, `/payeer`) hit the hardcoded HTTP 410 Gone block in `payment.php` or `payeer.php`.
- **Business Impact & Risk Scenario**:
  Merchant operators believe they are accepting crypto, PayPal, or regional gateways. Customers who send payments have their funds debited at the provider, but the webhook is rejected with HTTP 410, permanently stranding customer funds and creating chargebacks and disputes.
- **Actionable Remediation Guidance**:
  1. Align admin settings with runtime reality: deactivate and hide all uncertified payment gateways in the admin UI until an audited, signature-verified implementation is plugged into `paymentComplete()`.
  2. Remove or clearly tag defunct payment handler files in `core/module/client/payment_handlers/`.

---

#### HIGH-ORD-02 [HIGH]: Admin Order Cancellation Permits Refunding Already Completed and Delivered Orders
- **Severity Rating**: **High** (CVSS: 7.4 — Direct Financial Leakage / Inventory Drain via UI Actions)
- **Component / File References**:
  - `core/module/admin/orders.php:1712-1743` (bulk cancel)
  - `core/module/admin/orders.php:2451-2476` (single cancel)
  - `core/module/admin/tasks.php:287-320`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/admin/orders.php` bulk cancel:
  ```php
  // core/module/admin/orders.php: lines 1712-1739
  // BUG 15 FIX: Skip already-canceled orders to prevent double refund
  if ($order["order_status"] == "canceled") {
      continue;
  }
  ...
  $update = $conn->prepare(
      "UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains, order_api=0, api_serviceid=0, order_detail='-', order_completed_at=NULL WHERE order_id=:id ",
  );
  $updateResult = $update->execute([ ... "status" => "canceled", "price" => 0 ... ]);

  // Atomic refund: balance += order_charge, spent -= order_charge
  $update2 = $conn->prepare(
      "UPDATE clients SET balance = balance + :delta1, spent = spent - :delta2 WHERE client_id = :id",
  );
  $update2Result = $update2->execute([
      "id" => $order["client_id"],
      "delta1" => $order["order_charge"],
      "delta2" => $order["order_charge"],
  ]);
  ```
  The guard only checks `if ($order["order_status"] == "canceled")`. **It does not check whether `order_status` is `"completed"`.**
  The same flaw exists in single order cancellation (lines 2451–2476) and `tasks.php` (lines 287–320).
- **Business Impact & Risk Scenario**:
  If an administrator uses the bulk order action or order management UI to cancel orders, any order that has already completed and delivered (at provider expense) is refunded in full to the client wallet. Customers retain the delivered social media services and receive 100% of their money back, creating a direct loss for the panel owner.
- **Actionable Remediation Guidance**:
  Disallow cancellation of completed orders without an explicit, separate "admin compensation" workflow:
  ```php
  if (in_array($order["order_status"], ["canceled", "completed"], true)) {
      continue; // Never refund an order that was already completed or canceled
  }
  ```

---

#### HIGH-ORD-03 [HIGH]: Admin Order Cancellation Issues Double Refund on Delivered Portions of Partial Orders
- **Severity Rating**: **High** (CVSS: 7.4 — Exploitable Balance Leakage on Partially Delivered Orders)
- **Component / File References**:
  - `core/module/admin/orders.php:1712-1739` & Lines 2451–2476
- **Defect Root Cause & Technical Evidence**:
  When an order is partially fulfilled by the provider, `site_orders.php` (lines 252–295) or the admin partial action calculates the delivered ratio:
  - Original charge: $10.00 for 1,000 units.
  - Undelivered remains: 400 units.
  - Partial refund: $4.00 credited back to client.
  - Adjusted stored charge: `orders.order_charge` becomes $6.00 (the cost of the 600 delivered units).
  - Status becomes `"partial"`.
  When an administrator subsequently performs bulk cancel or single cancel on this order, lines 1713 / 2452 only check `if ($order["order_status"] == "canceled")`. Because the order is `"partial"`, the check passes. The code refunds `$order["order_charge"]` ($6.00) and sets status to `"canceled"`.
  Total refunded to client: $4.00 (from partial) + $6.00 (from cancel) = $10.00 (100% of the funds).
- **Business Impact & Risk Scenario**:
  The client gets 600 delivered followers completely free of charge, and has their entire initial spend refunded.
- **Actionable Remediation Guidance**:
  Reject cancellation of `partial` orders, or calculate refunds based strictly on the unrefunded, undelivered balance:
  ```php
  if (in_array($order["order_status"], ["canceled", "completed", "partial"], true)) {
      continue;
  }
  ```

---

#### HIGH-PROV-01 [HIGH]: Ambiguous Multi-Table Column Collision in API Order Placement (`service_api` Mapping)
- **Severity Rating**: **High** (CVSS: 7.2 — Provider Dispatch Failure / Orders Stuck in Pending)
- **Component / File References**:
  - `core/module/client/api.php:504-508, 1109`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/api.php`:
  ```php
  // core/module/client/api.php: lines 504-508
  $serviceDetail = $conn->prepare(
      "SELECT * FROM services INNER JOIN categories ON categories.category_id=services.category_id LEFT JOIN service_api ON service_api.id=services.service_api WHERE services.service_id=:id ",
  );
  ...
  // core/module/client/api.php: line 1109
  "api" => $serviceDetail["id"],
  "api_serviceid" => $serviceDetail["api_service"],
  ```
  `SELECT *` joins `services`, `categories`, and `service_api`.
  Line 1109 maps `"api"` to `$serviceDetail["id"]`. In `neworder.php` (line 758 and line 812), the correct foreign key is `$serviceDetail["service_api"]` (pointing to `service_api.id`).
  Using the unqualified `$serviceDetail["id"]` from a wildcard join is prone to collision. If `categories` or another joined table ever defines `id`, PDO overwrites the provider ID with an unrelated primary key, or sets `order_api = 0`.
- **Business Impact & Risk Scenario**:
  Orders created via API can be stored with `order_api = 0` or an invalid provider ID, causing them to never be dispatched by `cron/api_orders.php` and remaining permanently stuck in `pending`/`cronpending`.
- **Actionable Remediation Guidance**:
  Replace `SELECT *` with explicit column aliasing, and use `$serviceDetail["service_api"]` directly:
  ```php
  "api" => (int) $serviceDetail["service_api"],
  "api_serviceid" => (int) $serviceDetail["api_service"],
  ```

---

#### HIGH-PROV-02 [HIGH]: Provider Balance Alerting Fails to Account for Multi-Currency Exchange Rates
- **Severity Rating**: **High** (CVSS: 7.1 — Operational Blindspot / Silent Upstream Service Outage)
- **Component / File References**:
  - `core/module/client/cron/providers.php:194-208`
- **Defect Root Cause & Technical Evidence**:
  In `cron/providers.php`:
  ```php
  // core/module/client/cron/providers.php: lines 194-208
  $balance = (float)$balance;
  $minBalance = (float)($p["min_balance"] ?? 0);
  if ($balance < $minBalance) {
      // triggers email / sms low balance alert
  }
  ```
  `$balance` returned by the provider's `/balance` API is denominated in the provider's native currency (e.g. INR, TRY, EUR, BRL). `min_balance` configured in the panel settings is denominated in the site's base currency (e.g. USD).
  There is zero currency normalization prior to comparison.
- **Business Impact & Risk Scenario**:
  A Turkish provider returns a balance of 150 TRY (worth ~$4.50 USD). The panel operator set `min_balance` to 25.00 (expecting USD). Because `150 > 25`, no alert is triggered. Within minutes, the provider balance runs out, all customer orders fail, and automated order routing breaks without the operator ever receiving a low-balance alert.
- **Actionable Remediation Guidance**:
  Normalize the provider's balance into the panel's base currency before comparing:
  ```php
  $providerCurrency = currencyNormaliseCode($providerDetail['currency'] ?? 'USD');
  $normalizedBalance = currencyConvertCodes($conn, $balance, $providerCurrency, siteCurrencyCode());
  if ($normalizedBalance < $minBalance) { ... }
  ```

---

#### HIGH-SUB-01 [HIGH]: Infinite Processing-Recovery Loop on Corrupted Scheduled Order Payloads
- **Severity Rating**: **High** (CVSS: 7.0 — Denial of Service / Background Worker Queue Starvation)
- **Component / File References**:
  - `core/module/client/cron/scheduled_orders.php:126-159`
- **Defect Root Cause & Technical Evidence**:
  In `cron/scheduled_orders.php`, when processing an order that cannot be submitted:
  ```php
  function scheduledOrdersFailAndRefund(PDO $conn, int $scheduleId, string $reason): void {
      ...
      $payload = json_decode((string) $scheduled['payload'], true);
      if (!is_array($payload)) throw new RuntimeException('Cannot determine reservation type...');
      $isSubscription = scheduledOrdersIsSubscription($payload);
      ...
  ```
  If `payload` is corrupted or `scheduledOrdersIsSubscription` throws `RuntimeException`, execution jumps to the catch block (line 146). The catch block rolls back the transaction and logs the error, **leaving `scheduled_orders.status` as `'processing'`**.
  Then on every cron pass (line 156):
  ```php
  $recoveryCount = $conn->exec("UPDATE scheduled_orders SET status = 'scheduled', processing_started_at = NULL WHERE status = 'processing' AND processing_started_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
  ```
  Every 5 minutes, the recovery query resets the status back to `'scheduled'`. The cron immediately picks it up again, fails, rolls back, and leaves it in `'processing'`. This repeats indefinitely.
- **Business Impact & Risk Scenario**:
  The cron batch limit (`LIMIT 25`) gets choked by permanently failing scheduled orders, delaying or preventing valid scheduled orders from executing.
- **Actionable Remediation Guidance**:
  In `scheduledOrdersFailAndRefund`, update `status = 'failed'` in a dedicated, isolated update even when payload parsing fails:
  ```php
  $conn->prepare("UPDATE scheduled_orders SET status = 'failed', failure_reason = :reason, updated_at = NOW() WHERE schedule_id = :id")
       ->execute(['reason' => 'corrupted_payload', 'id' => $scheduleId]);
  ```

---

#### MED-ORD-04 [MEDIUM]: Admin Dripfeed "Completion" Erroneously Issues Refunds for Remaining Runs
- **Severity Rating**: **Medium** (CVSS: 6.4 — Accounting Inconsistency / Accidental Wallet Credits)
- **Component / File References**:
  - `core/module/admin/dripfeeds.php:142-198, 214-253`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/admin/dripfeeds.php`:
  ```php
  // core/module/admin/dripfeeds.php: lines 142-189
  if( route(2) ==  "dripfeed_canceled" || route(2) ==  "dripfeed_completed" ):
  ...
  $status_to_set = (route(2) == "dripfeed_canceled") ? "canceled" : "completed";
  ...
  $remaining_runs = (int)$order["dripfeed_runs"] - (int)$order["dripfeed_delivery"];
  $per_run_price  = (float)$order["dripfeed_totalcharges"] / (float)$order["dripfeed_runs"];
  $refund_amount  = $per_run_price * $remaining_runs;

  $update = $conn->prepare("UPDATE orders SET dripfeed_status=:status WHERE order_id=:id AND dripfeed_status='active'");
  $update->execute(["status" => $status_to_set, "id" => $id]);
  ...
  if ($refund_amount > 0) {
      $update2= $conn->prepare("UPDATE clients SET balance=balance+:refund1, spent=spent-:refund2 WHERE client_id=:id ");
      $update2->execute(array("id"=>$order["client_id"],"refund1"=>$refund_amount,"refund2"=>$refund_amount));
  }
  ```
  If an admin selects "Complete" on an active dripfeed that has delivered 6 of 10 runs, the order status is set to `completed`, but the system calculates a refund for the 4 remaining runs and credits the client wallet.
- **Business Impact & Risk Scenario**:
  Accidental wallet credits and accounting confusion whenever an administrator marks a stalled or prematurely stopped drip-feed as complete.
- **Actionable Remediation Guidance**:
  Decouple `dripfeed_completed` from `dripfeed_canceled`. Issue refunds only when `$status_to_set === 'canceled'`.

---

#### MED-ORD-05 [MEDIUM]: API Dripfeed on Non-Default Packages Causes Provider Rejection / Broken Workflow
- **Severity Rating**: **Medium** (CVSS: 5.8 — API Reseller Contract Breakdown)
- **Component / File References**:
  - `core/module/client/api.php:562-570`
  - `core/module/client/cron/dripfeed.php:163-184`
- **Defect Root Cause & Technical Evidence**:
  In `api.php`, a reseller client can provide `runs` and `interval` when ordering any service, including Package 3 (Custom Comments) or Package 4 (Custom Comments Package).
  However, in `cron/dripfeed.php` (lines 163–184), the cron runner dispatches child orders to upstream SMM providers with only:
  ```php
  $apiParams = [
      "key" => $p["api_key"],
      "action" => "add",
      "service" => $p["api_serviceid"],
      "link" => $p["order_url"],
      "quantity" => $providerQuantity,
  ];
  ```
  It completely omits comments. SMM providers reject custom comment orders without comments. After 3 retries, `dripfeed.php` auto-cancels the order.
- **Business Impact & Risk Scenario**:
  API clients placing dripfeed comment orders experience repeated failures and wasted API requests.
- **Actionable Remediation Guidance**:
  Mirror `neworder.php` validation in `api.php`: reject dripfeed parameters on any service package other than Package 1 (`Default`).

---

#### MED-PAY-04 [MEDIUM]: SenangPay Webhook Relies on Stored Initiation Snapshot Without Payment Amount Verification
- **Severity Rating**: **Medium** (CVSS: 5.5 — Gateway Verification Gap)
- **Component / File References**:
  - `core/module/client/senangpay.php:61-65`
- **Defect Root Cause & Technical Evidence**:
  In `core/module/client/senangpay.php`:
  ```php
  paymentComplete(
      $conn,
      (int) $payment['payment_id'],
      $transactionId,
      // The return URL carries no amount; the amount was fixed by the signed request at initiation.
      (float) $payment['payment_gateway_amount'],
      'MYR',
      ...
  );
  ```
  The SenangPay return URL signature does not seal the paid amount, and the handler does not perform an out-of-band server query to SenangPay to verify the final settled amount.
- **Business Impact & Risk Scenario**:
  If a merchant gateway configuration allows partial captures or currency conversions, the credited amount is not independently confirmed with the gateway.
- **Actionable Remediation Guidance**:
  Implement the SenangPay query transaction API to verify the exact amount captured before invoking `paymentComplete()`.

---

#### MED-PROV-03 [MEDIUM]: `site_orders.php` Lacks Upstream Provider Rate Limit Backoff Handling
- **Severity Rating**: **Medium** (CVSS: 5.3 — Upstream IP Throttling and Order Polling Failure)
- **Component / File References**:
  - `core/module/client/cron/site_orders.php:147-158`
- **Defect Root Cause & Technical Evidence**:
  While `api_orders.php` has rate limit backoff logic (checking `service_api.rate_limit_until` and tracking HTTP 429), `cron/site_orders.php` does not check or respect `rate_limit_until` when polling provider order statuses.
- **Business Impact & Risk Scenario**:
  During peak order volume, polling active orders causes upstream providers to rate limit the panel's IP, which cascades into failed submissions in `api_orders.php`.
- **Actionable Remediation Guidance**:
  Check `rate_limit_until` per provider in `site_orders.php` before dispatching status queries, and update `rate_limit_until` if HTTP 429 is received.

---

#### MED-SUB-02 [MEDIUM]: Subscriptions Admin Pause/Resume Creates Orphaned Provider State on Failure
- **Severity Rating**: **Medium** (CVSS: 5.0 — State Inconsistency / Missed Automated Posts)
- **Component / File References**:
  - `core/lib/subscription_actions.php:162-181`
- **Defect Root Cause & Technical Evidence**:
  Standard SMM API v2 does not support a "pause" action for subscriptions. When an admin pauses a subscription, RoyalPanel calls provider `cancel`. When the admin resumes (`active`), line 177 clears `api_orderid = 0` and sets `order_detail = 'cronpending'`. If the subsequent submission to the provider fails (e.g. price change or provider outage), the parent subscription remains locally `active` without an active provider subscription ID.
- **Business Impact & Risk Scenario**:
  The customer expects automatic post delivery, but the provider is unaware of the subscription, resulting in missed customer posts and support escalations.
- **Actionable Remediation Guidance**:
  Transition subscription status to a dedicated `resubmission_pending` state, and revert to `paused` with an admin alert if provider re-placement fails.

---

#### LOW-ORD-06 [LOW]: IEEE 754 Floating-Point `DOUBLE` Used for Financial Balances, Charges, and Run Tracking
- **Severity Rating**: **Low** (CVSS: 3.2 — Precision and Rounding Drift)
- **Component / File References**:
  - `private/pre_migrations_20261112_023323.sql:746-765`
- **Defect Root Cause & Technical Evidence**:
  Columns `dripfeed_totalcharges`, `dripfeed_runs`, `dripfeed_delivery`, `dripfeed_totalquantity`, `order_quantity`, `order_remains`, `api_charge` are typed as `double`.
- **Business Impact & Risk Scenario**:
  Cumulative rounding errors in partial refund calculations and drip-feed completion percentages.
- **Actionable Remediation Guidance**:
  Convert financial columns to `DECIMAL(15,4)` and counters to `INT(11)`.

---

#### LOW-SUB-03 [LOW]: N+1 Query Anti-Pattern in Subscription Post Billing Loop
- **Severity Rating**: **Low** (CVSS: 2.8 — Performance Degradation Under High Volume)
- **Component / File References**:
  - `core/module/client/cron/check_subs_status.php:401-416`
- **Defect Root Cause & Technical Evidence**:
  Queries `modules` and `user_levels` per delivered post per subscription within the polling loop.
- **Business Impact & Risk Scenario**:
  Unnecessary database load during high-volume cron runs.
- **Actionable Remediation Guidance**:
  Pre-fetch active modules and level thresholds once before the iteration loop.

---

## 5. Section 3: Code Quality & Architecture

### 5.1 Architecture & Maintainability Overview
The codebase is a classic monolithic PHP application that has undergone multiple partial refactorings over several years. 
- **Architectural Layering**: Layering is severely fractured. Business logic, presentation markup, database transactions, and HTTP input parsing are tightly coupled inside single controller files spanning thousands of lines (e.g., `core/module/admin/orders.php` has over 2,500 lines).
- **Dependency Hygiene**: The application attempts to blend a modern Composer autoloader with an unmanaged, hardcoded autoloader in `core/lib/composer/` dating from 2018.
- **Referential Integrity**: The database schema possesses almost zero foreign keys, placing the entire burden of data integrity on procedural PHP execution without cascading safeguards.

---

### 5.2 Code Quality Findings & Evidence Catalog

#### FINDING-ARCH-01 [HIGH]: Dual Autoloader Anti-Pattern & Vendored Legacy Dependencies with Known CVEs
- **Severity Rating**: **High** (CVSS: 7.8 — Supply Chain Vulnerability & Class Collision Hazard)
- **Component / File References**:
  - `core/lib/autoload.php:6-22`
  - `core/lib/composer/installed.json:1-390`
  - `core/lib/phpmailer/` (v6.0.6)
  - `core/lib/paypal/` (Deprecated SDK)
- **Defect Root Cause & Technical Evidence**:
  The application maintains two independent autoloaders. In `core/lib/autoload.php`:
  ```php
  // core/lib/autoload.php: lines 6-22
  require_once __DIR__ . '/composer/autoload_real.php';
  $legacyLoader = ComposerAutoloaderInit263d57e2dc5b8da8ff83c473a8fd43ba::getLoader();
  $managedAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
  $managedLoader = require $managedAutoload;
  $managedLoader->unregister();
  $managedLoader->register(true);
  return $managedLoader;
  ```
  `core/lib/composer/installed.json` records unmanaged legacy packages dating from 2018:
  - `phpmailer/phpmailer: v6.0.6` (vulnerable to CVE-2020-13625, CVE-2021-3603)
  - `coinpaymentsnet/coinpayments-php: v1.4` (abandoned)
  - `paypal/rest-api-sdk-php` (officially deprecated by PayPal)
  - `twig/twig: v2.5.0` (EOL)
  - Polyfills for PHP 5.3+ (`symfony/polyfill-ctype`, `symfony/polyfill-mbstring v1.10.0`), redundant on PHP 8.2+.
- **Business Impact & Risk Scenario**:
  Increases attack surface, bloats repository size, complicates auditing, and risks fatal class collisions if Composer package versions deviate from the vendored files.
- **Actionable Remediation Guidance**:
  Fully migrate all payment gateways and utilities to root `composer.json`. Delete `core/lib/composer/` and the duplicate library folders in `core/lib/`. Refactor `core/lib/autoload.php` to rely exclusively on `vendor/autoload.php`.

---

#### FINDING-DB-01 [HIGH]: Absence of Foreign Key Constraints Across Financial, Order, and Support Tables
- **Severity Rating**: **High** (CVSS: 7.2 — Data Integrity Breakdown / Orphaned Records Drift)
- **Component / File References**:
  - `db/schema.sql`: Table definitions for `orders`, `payments`, `tickets`, `ticket_reply`
  - `core/module/admin/services.php:3340`
  - `core/module/admin/clients.php:1536`
- **Defect Root Cause & Technical Evidence**:
  In `db/schema.sql`, across ~70 tables, only 4 foreign key constraints exist (`fk_category_id`, `fk_post_id`, `fk_child_panels_client`, `fk_tickets_assignee`).
  In `orders`:
  ```sql
  KEY `client_id` (`client_id`),
  KEY `service_id` (`service_id`),
  ```
  There is NO `CONSTRAINT fk_orders_client FOREIGN KEY (client_id) REFERENCES clients(client_id)` and NO `CONSTRAINT fk_orders_service FOREIGN KEY (service_id) REFERENCES services(service_id)`.
  Similarly, `payments` has no FK to `clients` or `payment_methods`, and `ticket_reply` has no FK to `tickets`.
- **Business Impact & Risk Scenario**:
  If an administrative action or bug purges a client or service record, orders and payments associated with that entity become orphaned. Database-level cascading updates and deletes are impossible, corrupting financial reporting and analytics.
- **Actionable Remediation Guidance**:
  1. **Prerequisite: Add Soft-Delete Support for Services and Clients**:
     Implementing `FOREIGN KEY ... ON DELETE RESTRICT` will immediately break administrative operations if hard-delete queries remain active. Currently, `core/module/admin/services.php:3340` executes hard deletes on services:
     ```php
     // core/module/admin/services.php:3340
     $delete = $conn->prepare("DELETE FROM services WHERE service_id=:id ");
     $delete->execute(array("id" => $id));
     ```
     Similarly, `core/module/admin/clients.php:1536` executes hard deletes on clients:
     ```php
     // core/module/admin/clients.php:1536
     $deleteClient = $conn->prepare("DELETE FROM clients WHERE client_id = :id");
     $deleteClient->execute(["id" => $id]);
     ```
     If `FOREIGN KEY ... ON DELETE RESTRICT` is applied without soft-delete support, attempting to delete any service or client associated with existing orders or payments will immediately fail with a fatal MySQL foreign key violation error. Therefore, operators must first introduce soft-delete columns (e.g., `is_deleted TINYINT(1) DEFAULT 0` or `deleted_at TIMESTAMP NULL`) and refactor admin deletion queries to set soft-delete flags.
  2. **Implement Foreign Key Constraints**:
     Once soft-delete handling is implemented, execute schema migrations to purge existing orphaned records and establish formal `FOREIGN KEY ... ON DELETE RESTRICT` constraints on `orders.client_id`, `orders.service_id`, `payments.client_id`, and `ticket_reply.ticket_id`.

---

#### FINDING-GATEWAY-01 [HIGH]: Inconsistent Payment Gateway Architecture & Unverified Webhook Callbacks
- **Severity Rating**: **High** (CVSS: 7.5 — Fraudulent Wallet Balance Manipulation via Spoofed Webhooks)
- **Component / File References**:
  - `core/module/client/payment.php`
  - `core/module/client/payment_handlers/*.php`
  - `tests/payment_handlers/handler_audit_test.php`
- **Defect Root Cause & Technical Evidence**:
  Running `php tests/payment_handlers/handler_audit_test.php` revealed:
  - Modern handlers (adopting transactional `payment_flow.php`): Only 6 out of 32.
  - Gateways with robust signature/token verification: 13 out of 32.
  - Gateways needing review / lacking standard authentication patterns: 18 out of 32 (including `coinpayments`, `paypal`, `perfectmoney`, `mollie`, `esewa`, `khalti`, `payeer`, `webmoney`, `billplz`, `curlec`, `fiuu`, `flutterwave`, `gbprimepay`, `payumoney`, `senangpay`, `toyyibpay`, `paytr_havale`, `paytmqr`).
  In legacy handlers, callback processing frequently updates balances directly without database row locks (`SELECT ... FOR UPDATE`), risking balance manipulation or duplicate credit on repeated webhook deliveries.
- **Business Impact & Risk Scenario**:
  Attackers can spoof unauthenticated callback requests to credit user balances fraudulently, leading to severe financial loss.
- **Actionable Remediation Guidance**:
  Refactor all 26 legacy payment handlers to use `payment_flow.php` methods (`paymentComplete()`, `paymentFail()`), enforce HMAC signature verification on all incoming webhook payloads, and deprecate gateways that lack cryptographic callback authentication.

---

#### FINDING-DB-02 [MEDIUM]: Unindexed High-Cardinality Query on `clients.referral_code` and Data Type Mismatches
- **Severity Rating**: **Medium** (CVSS: 6.0 — Database CPU Saturation / Denial of Service on Promotional Traffic)
- **Component / File References**:
  - `index.php:358-368`
  - `db/schema.sql`: Table definition for `clients`
- **Defect Root Cause & Technical Evidence**:
  In `index.php` line 358, every incoming referral URL trigger executes:
  ```php
  $refStmt = $conn->prepare("SELECT * FROM clients WHERE referral_code=:code");
  $refStmt->execute(["code" => $ref]);
  ```
  In `db/schema.sql`, the `clients` table indexes only `PRIMARY KEY (client_id)`, `UNIQUE KEY (email)`, and `UNIQUE KEY (username)`. There is NO index on `referral_code`. On panels with tens of thousands of users, every promotional click triggers a full table scan on `clients`.
  Additionally, counters and numerical metrics in `clients` are stored as strings: `total_click varchar(225)`, `refchar varchar(225)`, `reforder varchar(225)`, preventing index efficiency and atomic integer increments.
- **Business Impact & Risk Scenario**:
  Degrades database performance during marketing campaigns and referral traffic spikes, leading to slow response times for authentic customers.
- **Actionable Remediation Guidance**:
  Add an index on `clients(referral_code)` via migration:
  ```sql
  ALTER TABLE clients ADD KEY idx_clients_referral_code (referral_code);
  ```
  Convert `total_click`, `refchar`, and `reforder` to `INT UNSIGNED NOT NULL DEFAULT 0`.

---

#### FINDING-TEST-01 [MEDIUM]: Reliance on Source Code Regex Parsing Rather than True Unit Tests
- **Severity Rating**: **Medium** (CVSS: 5.5 — False Sense of Verification / Testing Blindspots)
- **Component / File References**:
  - `tests/auth/auth_contract_test.php`
  - `tests/massorder/massorder_contract_test.php`
  - `tests/subscriptions/subscriptions_contract_test.php`
  - `composer.json`
- **Defect Root Cause & Technical Evidence**:
  Examination of `tests/auth/auth_contract_test.php`, `tests/massorder/massorder_contract_test.php`, and others revealed that assertions test whether source strings exist (e.g., `strpos($authContent, 'hash_equals($_SESSION["csrf_token"]') !== false` or `strpos($content, 'beginTransaction()') !== false`).
  They do NOT instantiate classes, invoke functions, pass malicious payloads, or assert execution outcomes. `composer.json` does not include PHPUnit (`phpunit/phpunit` is missing from `require-dev`).
- **Business Impact & Risk Scenario**:
  A contract test will pass as long as specific function names exist in a file, even if surrounding logic introduces a fatal syntax error, logical flaw, or unhandled exception.
- **Actionable Remediation Guidance**:
  Install `phpunit/phpunit` via Composer and establish true unit tests for financial mathematics, currency conversions, rate limits, and authentication services using mock database adapters.

---

## 6. Section 4: Deployment Readiness & Operations

### 6.1 Deployment Architecture Overview
The repository contains Docker configurations (`Dockerfile`, `docker-compose.yml`, `.dockerignore`), Apache configurations (`.htaccess`), and database migrations (`core/module/admin/migrations/`).
However, container builds are broken out-of-the-box due to manifest synchronization failures, and code quality linters fail under standard pre-deployment validation.

---

### 6.2 Deployment Findings & Evidence Catalog

#### FINDING-DEPLOY-01 [CRITICAL]: Docker Container Build Breakage via `.dockerignore` Exclusion of `tools/child_panels.php`
- **Severity Rating**: **Critical** (CVSS: 8.8 — Total Failure of Containerized Deployment Pipeline)
- **Component / File References**:
  - `Dockerfile:28`
  - `.dockerignore:12-22`
  - `Dockerfile.dockerignore:12-22`
- **Defect Root Cause & Technical Evidence**:
  In `Dockerfile` line 28, the multi-stage build attempts to copy administrative CLI tools into the `app` container:
  ```dockerfile
  COPY tools/project_paths.php tools/migration_inventory.php tools/migration_inventory_lib.php tools/schema_check.php tools/backfill_active_order_links.php tools/builder_history_audit.php tools/install.php tools/backup.php tools/cron_health.php tools/child_panels.php tools/
  ```
  However, `.dockerignore` starts with a default deny (`*`) and explicitly whitelists only selected files:
  ```dockerignore
  !tools/project_paths.php
  !tools/vendor-admin-assets.cjs
  !tools/migration_inventory.php
  !tools/migration_inventory_lib.php
  !tools/schema_check.php
  !tools/backfill_active_order_links.php
  !tools/builder_history_audit.php
  !tools/install.php
  !tools/backup.php
  !tools/cron_health.php
  ```
  Because `!tools/child_panels.php` is missing from both `.dockerignore` and `Dockerfile.dockerignore`, the Docker daemon excludes the file from the build context. When executing the `COPY` instruction, the Docker engine halts with a `file not found` build error.
  Execution of `node tests/deployment/docker_context_test.cjs` confirms this failure with exit code 1.
- **Business Impact & Risk Scenario**:
  Automated CI/CD container builds and zero-downtime production rollouts fail immediately at the image compilation stage.
- **Actionable Remediation Guidance**:
  Add `!tools/child_panels.php` to both `.dockerignore` and `Dockerfile.dockerignore` under the tools section:
  ```dockerignore
  !tools/cron_health.php
  !tools/child_panels.php
  ```

---

#### FINDING-LINT-01 [HIGH]: ESLint Failure on Panel Pages Due to Unused Variable in `neworder-page.js`
- **Severity Rating**: **High** (CVSS: 7.0 — Pre-Commit & CI/CD Pipeline Gate Failure)
- **Component / File References**:
  - `assets/js/panel/perfect/neworder-page.js:97`
  - `public/assets/js/panel/perfect/neworder-page.js:97`
- **Defect Root Cause & Technical Evidence**:
  In `assets/js/panel/perfect/neworder-page.js` lines 94–101:
  ```javascript
  if (values["drip-feed"] === "on") {
    const runs = Number(values.runs);
    const interval = Number(values.interval);
    const quantity = Number(values.quantity);
    if (!service.dripfeed || packageId !== 1) {
      add("drip-feed", "The selected service does not support drip-feed.");
  ```
  The variable `quantity` is assigned on line 97 but never used in any calculation or validation check within the drip-feed validation block. In `eslint.config.mjs`, the rule `'no-unused-vars': ['error', { args: 'none', caughtErrors: 'none' }]` is active with zero tolerance.
  Executing `npm run lint:pages` exits with code 1.
- **Business Impact & Risk Scenario**:
  Blocks standard lint gates, prevents automated production packaging, and introduces code confusion regarding whether drip-feed quantity was intended to be validated.
- **Actionable Remediation Guidance**:
  Remove the unused variable assignment `const quantity = Number(values.quantity);` from line 97.

---

#### FINDING-VERIF-01 [HIGH]: Uncaught Fatal Error in `admin_document_head_test.php`
- **Severity Rating**: **High** (CVSS: 7.0 — Native Regression Suite Crash on PHP 8+)
- **Component / File References**:
  - `tests/frontend/admin_document_head_test.php:1-15`
  - `core/temp/admin/subscriptions.php`
- **Defect Root Cause & Technical Evidence**:
  `tests/frontend/admin_document_head_test.php` tests whether admin page templates correctly render their assets inside `<head>`. It loops over `['orders', 'dripfeeds', 'subscriptions']` and executes `eval('?>' . $prefix)`. During evaluation of `subscriptions.php`, the template code attempts to read the constant `PATH`. In PHP 8+, accessing an undefined constant throws an `Error` exception instead of a notice. Because `PATH` is not defined in `admin_document_head_test.php`, execution terminates with a fatal error:
  `PHP Fatal error: Uncaught Error: Undefined constant "PATH"`
- **Business Impact & Risk Scenario**:
  Invalidates test suite integrity and causes compound test runners (such as `npm run test:frontend`) to fail.
- **Actionable Remediation Guidance**:
  Define `PATH` at the top of `tests/frontend/admin_document_head_test.php`:
  ```php
  if (!defined('PATH')) {
      define('PATH', realpath(__DIR__ . '/../../'));
  }
  ```

---

#### FINDING-VERIF-02 [HIGH]: PHPStan Memory Exhaustion Crash Under Default CLI Memory Limits & Narrow Coverage
- **Severity Rating**: **High** (CVSS: 7.0 — Developer Tooling Crash & Extensive Static Type Blindspots)
- **Component / File References**:
  - `phpstan.neon:1-80`
  - `composer.json:22`
- **Defect Root Cause & Technical Evidence**:
  `composer.json` defines `"analyse": "php vendor/phpstan/phpstan/phpstan analyse --no-progress"`. When executed on standard PHP environments where CLI memory limit defaults to 128M, the PHPStan worker process crashes with:
  `Child process error: PHPStan process crashed because it reached configured PHP memory limit: 128M`.
  Additionally, `phpstan.neon` restricts static analysis to `level: 2` and lists only 40 individual files. Monolithic controllers (`core/module/admin/*.php`, `core/module/client/*.php`, `index.php`) are excluded, providing false confidence in codebase health.
- **Business Impact & Risk Scenario**:
  Developers and CI pipelines cannot execute `composer analyse` reliably without custom php.ini configurations. Significant architectural regressions in unanalyzed controllers remain undetected.
- **Actionable Remediation Guidance**:
  Update `composer.json` script to explicitly allocate sufficient memory:
  ```json
  "analyse": "php -d memory_limit=1G vendor/phpstan/phpstan/phpstan analyse --no-progress"
  ```
  Incrementally broaden `phpstan.neon` to cover controllers and modules beyond the initial 40 helper files.

---

#### FINDING-REPO-01 [MEDIUM]: Ephemeral Runtime Artifacts and Stale Lock Files Present in Workspace
- **Severity Rating**: **Medium** (CVSS: 5.5 — Deployment Immutability Breach & Stale Process Lock Risk)
- **Component / File References**:
  - `.local_auto_orders.lock`
  - `.cron_manager_state.json`
  - `provider_errors.log`
  - `core/lib/telegram_scraper.log`
  - `core/lib/scraper_output.json`
- **Defect Root Cause & Technical Evidence**:
  The active repository contains root runtime files that should never be tracked or deployed in source releases:
  - `.local_auto_orders.lock` (contains stale PID 5)
  - `.cron_manager_state.json` (6 KB runtime process state)
  - `provider_errors.log` (loose error log at project root)
  - `telegram_scraper.log` inside `core/lib/`
  - `scraper_output.json` inside `core/lib/`
  These files caused the E2E integrity assertions `T1-F1-17`, `T1-F2-8`, `T1-F2-9`, `T2-B1-3` to fail.
- **Business Impact & Risk Scenario**:
  If `.local_auto_orders.lock` is deployed to production, the order processor may erroneously assume another worker is active, halting automatic order dispatch until the lock expires or is manually deleted.
- **Actionable Remediation Guidance**:
  Ensure `.local_auto_orders.lock`, `.cron_manager_state.json`, `provider_errors.log`, and all scraper output/logs are added to `.gitignore`, purged from git history, and stored strictly under dedicated ephemeral runtime directories (e.g., `CRON_RUNTIME_DIR` or `/var/lib/royalpanel/cron`).

---

## 7. Master Risk & Defect Matrix

The following matrix cross-indexes all findings discovered across the entire evaluation, categorized by severity, component, impact, and remediation urgency:

| Finding ID | Severity | Evaluation Domain | Impacted Component / Path | Core Risk & Business Impact |
|---|:---:|---|---|---|
| **SEC-FIND-01** | **Critical** | Security | `core/module/client/crons.php:1-5` | Public trigger blindly including all cron jobs; DoS & provider balance drain. |
| **CRIT-PAY-01** | **Critical** | Business Logic | `core/module/client/paytmqr.php:24-63` | Zero payment amount validation; arbitrary wallet balance generation. |
| **CRIT-ORD-01** | **Critical** | Business Logic | `core/module/client/paytmqr.php:69, 81-82` | Stale balance overwrite; double-crediting & spent balance resurrection. |
| **FINDING-DEPLOY-01** | **Critical** | Deployment | `Dockerfile:28`, `.dockerignore:12-22` | Docker container build context excludes `tools/child_panels.php`. |
| **SEC-FIND-02** | **High** | Security | `core/module/client/signup.php:40-48` | Anti-automation reCAPTCHA bypass; bulk bot registration & free balance drain. |
| **SEC-FIND-03** | **High** | Security | `cron/local_auto_orders.php:388-393` | Windows `shell_exec` command/argument injection via unsanitized username. |
| **SEC-FIND-04** | **High** | Security | `core/module/client/account.php:78-92` | State-modifying currency change exposed over HTTP GET without CSRF token. |
| **SEC-FIND-05** | **High** | Security | `cron/cron_manager.php:480-563` | Unauthenticated HTML dashboard disclosing server paths, schedules, and logs. |
| **SEC-FIND-06** | **High** | Security | `.env:2`, `int/config.php:89-114` | Committed AdsPower API key, prod bootstrap halt, & dev ephemeral secret mismatch. |
| **HIGH-PAY-02** | **High** | Business Logic | `core/module/client/paytmqr.php:145-147` | Fatal PDO syntax error (commas in `WHERE` clause) on failed payments. |
| **HIGH-PAY-03** | **High** | Business Logic | `payment.php:24-27`, `addfunds.php:76` | 28+ payment gateways active in admin settings hit hardcoded HTTP 410 at runtime. |
| **HIGH-ORD-02** | **High** | Business Logic | `admin/orders.php:1712-1739` | Bulk/single admin cancellation issues full refunds on completed/delivered orders. |
| **HIGH-ORD-03** | **High** | Business Logic | `admin/orders.php:1712-1739` | Bulk/single admin cancellation double-refunds delivered portions of partial orders. |
| **HIGH-PROV-01** | **High** | Business Logic | `api.php:504-508, 1109` | Wildcard join column collision sets `order_api = 0`, permanently stalling orders. |
| **HIGH-PROV-02** | **High** | Business Logic | `cron/providers.php:194-208` | Provider balance alerting compares foreign currencies directly against USD threshold. |
| **HIGH-SUB-01** | **High** | Business Logic | `cron/scheduled_orders.php:126-159` | Infinite processing-recovery loop on corrupted scheduled payloads stalls queue. |
| **FINDING-GATEWAY-01** | **High** | Code Quality | `payment.php`, `payment_handlers/*.php` | 26 of 32 gateways bypass transactional flow; 18 lack verified callback auth. |
| **FINDING-LINT-01** | **High** | Deployment | `neworder-page.js:97:13` | ESLint failure (`no-unused-vars`) breaks CI/CD pipeline with exit code 1. |
| **FINDING-VERIF-01** | **High** | Deployment | `admin_document_head_test.php:15` | Native test suite crashes with fatal error due to undefined `PATH` constant. |
| **FINDING-VERIF-02** | **High** | Code Quality | `phpstan.neon`, `composer.json:22` | PHPStan crashes on 128M CLI limit; >95% of controllers/crons unanalyzed. |
| **FINDING-ARCH-01** | **High** | Code Quality | `autoload.php:6-22`, `core/lib/composer` | Dual autoloader loads vendored 2018 libraries with known CVEs (`PHPMailer v6.0.6`). |
| **FINDING-DB-01** | **High** | Code Quality | `db/schema.sql`, `admin/services.php:3340`, `admin/clients.php:1536` | Absence of foreign key constraints; requires soft deletes before adding FK RESTRICT. |
| **SEC-FIND-07** | **Medium** | Security | `admin/settings.php:1869-1872` | Insecure variable variables (`$$key = $value`) overwrite local variables. |
| **SEC-FIND-08** | **Medium** | Security | `admin/login.php`, `int/int.php:231` | Broken admin remember-me & missing session invalidation on password change. |
| **SEC-FIND-09** | **Medium** | Security | `paytmqr.php:81-82` | Absolute balance overwrite in payment callback bypassing `payment_flow.php`. |
| **SEC-FIND-10** | **Medium** | Security | Database schema / secrets | Plaintext storage of third-party provider API keys & gateway secrets at rest. |
| **SEC-FIND-11** | **Medium** | Security | `.htaccess:28, 36` | Pseudo-WAF rewrite rules explicitly exempt all HTTP POST requests. |
| **MED-ORD-04** | **Medium** | Business Logic | `admin/dripfeeds.php:142-198` | Admin dripfeed "completion" action mistakenly calculates and issues run refunds. |
| **MED-ORD-05** | **Medium** | Business Logic | `api.php:562-570`, `dripfeed.php` | Dripfeed custom comment orders via API strip comments, causing provider rejection. |
| **MED-PAY-04** | **Medium** | Business Logic | `senangpay.php:61-65` | SenangPay webhook credits snapshot amount without validating settled funds. |
| **MED-PROV-03** | **Medium** | Business Logic | `cron/site_orders.php:147-158` | Order status polling loop ignores provider rate limits, triggering HTTP 429 bans. |
| **MED-SUB-02** | **Medium** | Business Logic | `subscription_actions.php:162-181` | Subscriptions pause/resume creates orphaned provider state if resume fails. |
| **FINDING-DB-02** | **Medium** | Code Quality | `index.php:358-368`, `db/schema.sql` | Full table scans on `clients.referral_code` due to missing database index. |
| **FINDING-REPO-01** | **Medium** | Deployment | Repository root | Loose runtime locks (`.local_auto_orders.lock`) and logs committed in workspace. |
| **FINDING-TEST-01** | **Medium** | Code Quality | `tests/auth/auth_contract_test.php` | Tests rely on string search/regex rather than executing real functional logic. |
| **SEC-FIND-12** | **Low** | Security | `core/module/client/resetpassword.php:40, 69, 75` | Audited reset hardening (CSPRNG, bcrypt, auth_version); defense-in-depth token hashing at rest opportunity. |
| **LOW-ORD-06** | **Low** | Business Logic | `schema.sql:746-765` | IEEE 754 `DOUBLE` used for financial balances and run counters. |
| **LOW-SUB-03** | **Low** | Business Logic | `cron/check_subs_status.php:401-416`| N+1 queries executing inside subscription post polling loop. |

---

## 8. Prioritized Remediation Roadmap

To transition RoyalPanel to a production-ready status, remediation must proceed through three sequential, verified phases:

```
+-------------------------------------------------------------------------------+
| PHASE 1: Critical Financial & Security Blockers (Immediate Pre-Deployment)    |
| - Remove or CLI-restrict /crons web route                                     |
| - Patch Paytm QR amount validation & remove stale balance overwrites          |
| - Guard admin order cancellation against completed & partial orders           |
| - Fix registration CAPTCHA setting check & sanitize Windows scraper arguments |
| - Rotate committed AdsPower API key & purge .env from git history             |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
| PHASE 2: High Reliability & Infrastructure Fixes (Pre-Production Staging)     |
| - Fix Docker build context in .dockerignore for tools/child_panels.php        |
| - Resolve ESLint unused variable in neworder-page.js                          |
| - Deactivate 28+ inoperable payment gateways in admin settings & payment.php  |
| - Fix SQL comma syntax error in paytmqr.php failure path                      |
| - Fix undefined PATH constant in admin_document_head_test.php                 |
| - Add database Foreign Keys on orders, payments, and tickets                  |
| - Add index on clients(referral_code) and convert metrics to integer          |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
| PHASE 3: Architectural Hardening & Tech Debt (Operational Excellence)         |
| - Eliminate dual autoloader; purge core/lib/composer/ and legacy 2018 pkgs   |
| - Implement AES-256-GCM encryption at rest for provider & gateway credentials |
| - Install phpunit/phpunit and replace string-matching contract tests          |
| - Fix provider currency normalization in balance alerting                     |
| - Isolate runtime logs and lock files to CRON_RUNTIME_DIR outside repository  |
| - Expand PHPStan analysis to controllers and increase CLI memory allocation   |
+-------------------------------------------------------------------------------+
```

### Phase 1: Critical Financial & Security Blockers (Immediate Mandatory Hotfixes)
*Goal: Eliminate arbitrary balance generation, unauthenticated automation triggers, and remote code execution vulnerabilities.*

1. **Seal Unauthenticated Cron Route (`SEC-FIND-01`)**:
   - Delete `core/module/client/crons.php` or restrict execution strictly to CLI (`if (php_sapi_name() !== 'cli') { http_response_code(404); exit(); }`).
   - Eliminate the blind `glob(__DIR__.'/cron/*.php')` inclusion pattern that unconditionally executes all files in `core/module/client/cron/` (including `cron_manager.php`).
   - Update `int/config.php` to enforce `CRON_SECRET_KEY` on all requests where `route(0) === 'crons'` or `route(0) === 'cron'`.
2. **Remediate Paytm QR Arbitrary Balance Generation & Concurrency Overwrites (`CRIT-PAY-01`, `CRIT-ORD-01`, `SEC-FIND-09`)**:
   - Refactor `core/module/client/paytmqr.php` to route all settlements through the unified `paymentComplete()` engine in `core/lib/payment_flow.php`.
   - Utilize `paymentComplete()`'s integrated `currencyNormaliseCode()` and `currencyConvertCodes()` to handle currency conversion and tolerance checks between gateway currency (INR) and panel base currency (USD/EUR), rather than performing direct scalar comparisons against base currency.
   - Enforce pessimistic row locking (`FOR UPDATE`), atomic balance credits, and idempotency checks to eliminate stale balance resurrection.
3. **Prevent Fraudulent Refunds on Completed & Partial Orders (`HIGH-ORD-02`, `HIGH-ORD-03`)**:
   - In `core/module/admin/orders.php` (bulk and single actions) and `tasks.php`, update status exclusion guards:
     ```php
     if (in_array($order["order_status"], ["canceled", "completed", "partial"], true)) {
         continue;
     }
     ```
4. **Fix Account Registration CAPTCHA Bypass (`SEC-FIND-02`)**:
   - Update `core/module/client/signup.php` to check the global database setting `(int)$settings['recaptcha'] === 2` instead of transient session flags (`$_SESSION['recaptcha']`).
   - Verify reCAPTCHA tokens via the platform's native helper `robot(...)` using `$settings['recaptcha_secret']` and client IP.
5. **Mitigate Windows Argument Injection in Subscriptions (`SEC-FIND-03`)**:
   - Enforce regex validation `/^[a-zA-Z0-9._\-]{1,64}$/` on username parameters in `api.php`.
   - Refactor `local_auto_orders.php` to use `proc_open` with argument arrays.
6. **Rotate Credentials & Remove Root `.env` (`SEC-FIND-06`, `FINDING-INFRA-01`)**:
   - Immediately rotate the AdsPower API key in the provider dashboard.
   - Remove `.env` from git tracking and ensure it is listed in `.gitignore`. Enforce mandatory `CRON_SECRET_KEY` and database configuration in production environments, and persist local keys in development mode.

---

### Phase 2: High Reliability & Infrastructure Fixes (Pre-Production Staging)
*Goal: Restore container build pipeline, pass all CI/CD lint/test gates, and align gateway configurations.*

1. **Repair Docker Build Context (`FINDING-DEPLOY-01`)**:
   - Add `!tools/child_panels.php` to both `.dockerignore` and `Dockerfile.dockerignore`. Verify `node tests/deployment/docker_context_test.cjs` passes.
2. **Resolve ESLint Violation (`FINDING-LINT-01`)**:
   - In `assets/js/panel/perfect/neworder-page.js:97`, remove the unused variable `const quantity = Number(values.quantity);`. Verify `npm run lint:pages` exits with code 0.
3. **Fix Fatal SQL Comma Syntax Error in Paytm QR (`HIGH-PAY-02`)**:
   - Replace commas with `AND` in `core/module/client/paytmqr.php:145`.
4. **Fix Native Frontend Test Suite Crash (`FINDING-VERIF-01`)**:
   - Define `PATH` constant at the top of `tests/frontend/admin_document_head_test.php`.
5. **Align Payment Gateway Administration with Runtime Reality (`HIGH-PAY-03`, `FINDING-GATEWAY-01`)**:
   - In `core/module/admin/settings.php`, filter out and disable uncertified payment gateways until certified handlers are implemented.
6. **Establish Database Referential Integrity & Indexing (`FINDING-DB-01`, `FINDING-DB-02`)**:
   - Implement soft-delete support for services and clients (e.g. `is_deleted TINYINT(1) DEFAULT 0` or `deleted_at TIMESTAMP NULL`) and update hard-delete queries in `core/module/admin/services.php:3340` (`DELETE FROM services WHERE service_id=:id`) and `core/module/admin/clients.php:1536` (`DELETE FROM clients WHERE client_id = :id`) to soft deletes. Adding `FOREIGN KEY ... ON DELETE RESTRICT` without soft-delete support will cause fatal foreign key constraint violation crashes whenever administrators attempt to remove entities with historical orders.
   - Once soft-delete handling is established, create migrations adding foreign keys on `orders.client_id`, `orders.service_id`, `payments.client_id`, and `ticket_reply.ticket_id` with `ON DELETE RESTRICT`.
   - Add index on `clients(referral_code)` and convert string counters (`total_click`, `refchar`, `reforder`) to integer.

---

### Phase 3: Architectural Hardening & Tech Debt (Operational Excellence)
*Goal: Modernize dependency tree, establish true functional testing, and protect secrets at rest.*

1. **Purge Dual Autoloader and Deprecated 2018 Dependencies (`FINDING-ARCH-01`)**:
   - Migrate required libraries to root `composer.json`. Delete `core/lib/composer/`, `core/lib/phpmailer/`, and `core/lib/paypal/`.
   - Update `core/lib/autoload.php` to require only `vendor/autoload.php`.
2. **Implement Symmetric Encryption at Rest for Sensitive Credentials (`SEC-FIND-10`)**:
   - Use AES-256-GCM via `openssl_encrypt()` (as demonstrated in `ai_blog.php`) to encrypt `service_api.api_key` and payment gateway credentials in `payment_methods.method_extras`.
3. **Establish True PHPUnit Test Automation (`FINDING-TEST-01`)**:
   - Add `phpunit/phpunit` to `composer.json` (`require-dev`). Replace regex string-matching tests with functional unit tests mocking PDO and executing application logic.
4. **Normalize Multi-Currency Provider Balance Alerts (`HIGH-PROV-02`)**:
   - Convert provider API balances to site base currency before evaluating `min_balance` thresholds.
5. **Relocate Ephemeral Runtime Files (`FINDING-REPO-01`)**:
   - Redirect all locks (`.local_auto_orders.lock`), state files (`.cron_manager_state.json`), and logs into dedicated system runtime directories (`/var/run/royalpanel` or `sys_get_temp_dir()`).
6. **Broaden Static Analysis Scope (`FINDING-VERIF-02`)**:
   - Update `composer.json` script: `"analyse": "php -d memory_limit=1G vendor/phpstan/phpstan/phpstan analyse --no-progress"`.
   - Incrementally expand `phpstan.neon` to cover controllers and cron scripts beyond the current 40 files.

---

## 9. Conclusion

The RoyalPanel codebase in its present state is **not qualified for production deployment**. The presence of 4 Critical blockers and 17 High-severity vulnerabilities creates unacceptable operational, regulatory, and financial liability.

However, the architecture contains solid foundations in its recently modernized modules (such as `neworder.php`, `payment_flow.php`, and `scheduled_orders.php`). By executing the concrete, phased remediation roadmap detailed above, the engineering team can methodically resolve these vulnerabilities, stabilize the build and test pipelines, and bring the platform up to enterprise production standards.
