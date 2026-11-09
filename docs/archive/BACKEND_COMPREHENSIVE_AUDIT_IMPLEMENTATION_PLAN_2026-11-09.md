# RoyalPanel backend audit and implementation plan — current working tree

Audit date: **9 November 2026, Asia/Kuala_Lumpur**. Application root: `C:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`.

This is a new audit of the current files. Preserve the earlier `BACKEND_AUDIT_IMPLEMENTATION_PLAN_2026-11-09.md` as historical context; do not execute its replacements against the current files without checking them. Many of its fixes are already present. This document records remaining defects, deployment gaps, suggested improvements, exact edit anchors, and release verification. **Application code was not changed during this audit.**

## Audit result and evidence

**The backend cannot yet be certified as working across all features.** There are reproducible API refill and drip-feed failures, deployed schema gaps, incomplete payment verification, and money/state race conditions. Passing syntax and source-contract tests does not establish that purchases, refunds, callbacks, or concurrent requests work.

Highest-priority current corrections are the settings POST variable-injection/CSRF bypass (Steps 66/83), OTP exemption for admin AJAX (Steps 07–08), missing deployed auth/sync columns (Steps 03–06), API refill class collision (Step 50), drip-feed early completion (Step 58), and uncertain provider-submit recovery (Steps 56–57). The settings overwrite was also reproduced in an isolated PHP variable-assignment probe; it changed the session token without any database operation.

Checks actually executed:

| Check | Observed result | Practical limit |
| --- | --- | --- |
| PHP lint | 414 first-party PHP files passed; zero syntax failures | Includes application modules, helpers, migrations, and tests; excludes bundled SDK implementation code |
| Selected PHP tests | 33 suites executed; 32 exited zero, one failed | Mostly source-contract/unit checks, not 32 successful end-to-end features |
| Backend static contract | Fails `payment.php locks every handler` | It demands at least 21 legacy lock calls; current code has 20 legacy calls plus one shared completion call. This count alone does not prove an unlocked callback |
| Payment handler audit | Exits zero with **0 passed, 0 failed** | It currently prints an inventory and does not enforce its advertised requirements |
| Payment flow suite | 30 passed; DB portion skipped because `DB_NAME` was unset | No callback settlement or duplicate-credit integration coverage from that invocation |
| Child-panel helper suite | 16 passed; encryption checks skipped | Direct encryption call throws `Error: Undefined constant SODIUM_CRYPTO_SECRETBOX_NONCEBYTES`; sodium is absent from this PHP installation |
| API refill class-loading reproduction | Fatal `Cannot declare class SMMApi` | Loading the two files used by the HTTP/API route reproduces the collision without contacting a provider |
| Native prepared statement reproduction | `SELECT :same + :same` throws `SQLSTATE[HY093]` | Confirms the runtime constraint relevant to the refill numeric-search query |
| Drip-feed SQL reproduction | Planned runs=2, delivery=0 becomes delivery=1, status=`completed` after the first success | Executed with the actual assignment pattern on a connection-local temporary fixture in `royalpanel_audit_1109`; no persistent application data changed |
| Drip-feed failure threshold reproduction | Two failures produce `canceled` when threshold is intended to be three | Same temporary fixture; MariaDB's current SQL mode evaluates assignments in order |
| Billplz signature reproduction | Existing source string differs from case-insensitively sorted elements when `reference_1` is included | Synthetic credentials/data only |
| Database inspection | Read-only transaction against local `chung_royalpanel` | Aggregate/schema queries only; no balances, orders, settings, or credentials were changed |
| HTTP availability | Port 8005 refused a connection | No running application HTTP session was used; browser, real-provider, SMTP, SMS, and gateway sandbox acceptance remain unverified |

Observed local database state: 971 clients, 2,746 orders, 1,455 services, 85 payments; 1,963 orders have no matching service, including 162 with pending/processing/in-progress status. `serviceapi_alert` contains 407,314 rows. One service has a nonpositive price; 17 exceed 1,000,000. These are audit candidates, not authority to change customer balances or service prices. Money columns such as `clients.balance`, `clients.spent`, and `orders.order_charge` are `DOUBLE`; `clients.refchar` is `VARCHAR(225)`. There is no API-key index. Base currency is MYR.

The following columns are **absent** in the inspected database despite current code using them: `reset_log.created_at`, `verify_log.created_at`, and `settings.ser_sync_request`. The two existing November migration files are not recorded in `schema_migrations`. Remember-token columns are present. This mismatch can break reset/verification and manual provider-sync features before the new changes below are applied.

### Coverage and residual verification

| Backend feature | Current evidence | Required acceptance before release |
| --- | --- | --- |
| Login, signup, OAuth, OTP, reset, account security | Current source and auth contracts reviewed | Real session transitions, OTP denial on every admin route, concurrent reset consumption, revocation |
| New orders, mass orders, API orders | Helpers/contracts pass; current row locks/native placeholders reviewed | Parallel requests, duplicate policies, exact balances, zero/invalid rates, missing services |
| API refill and refill history | Reproducible class collision and repeated-placeholder query | Successful provider fixture, rejected/uncertain fixture, simultaneous website/API refill |
| Provider dispatch and status polling | Submission/recovery/refund branches reviewed | Process crash before/after provider acceptance; late status vs admin refund |
| Drip-feed | SQL failure reproduced | Runs 1/2/3, cancellation after each run, ambiguous provider result, persistence failure |
| Local and resold subscriptions | Completion, pricing, pause, child accounting reviewed | Future posts after short old-post history; low balance; pause during an in-flight tick |
| Scheduled orders | Unit/contracts and queue source reviewed | Timezone independence, cancel/claim race, unavailable service, process crash recovery |
| Payments, bonuses, bank approval, transfers | Shared and legacy paths reviewed; pure tests pass | Signed sandbox fixtures, duplicate/out-of-order notifications, FX changes, expiry, transfer deadlocks |
| Referrals/payouts | Producer/consumer mismatch confirmed in source | Commission exactly once; first/every-deposit policy; escrow/approve/reject accounting |
| Child panels | Contracts pass with crypto skipped | Sodium/key preflight, encrypted credentials, duplicate request, refund exactly once |
| Tickets/attachments, invoices | Ownership and upload paths inspected; ticket helper/contracts pass | Unauthorized download, direct static URL denial, concurrent upload quota, disabled invoice module |
| Admin clients/services/settings/reports | Permission/financial paths and schema inspected; audit contracts pass | Limited-role HTTP fixtures, historical-data preservation, schema rollout, report totals |
| Builder/publishing/blog/backend rendering | Validator, sanitizer, preview, block and template contracts pass | Existing DB publish suites and signed preview/access tests on isolated DB |
| Cron manager/locks/logging/migrations | Current source reviewed | Process exit/error matrix, live-holder exclusion, bearer authentication, no credential logs |

Resolved findings that must not be reintroduced: distinct API debit placeholders; web/mass-order client-row locks; provider-sync failure/empty-catalog guards; basic OAuth state and reset TTL query; shared payment row locking; non-supported drip-feed rejection; provider-log pagination; historical-order LEFT JOINs in the client detail path; public retirement of several legacy payment entry routes; sanitizer control-byte fixes. Their acceptance still depends on the deployment and runtime checks below.

## Execution contract for the implementing model

1. Every numbered step below routes changes to exactly one file. Read its **Imports and types** first. Do not edit a dependency's implementation inside the caller's step.
2. Paths below are relative to the application root stated above. Existing surrounding source is authoritative. Line numbers are audit-time hints; use the quoted function/text anchors. If an anchor is absent, inspect that file's current function and map the replacement explicitly before editing.
3. This working tree already contains many user changes. Do not reset, clean, overwrite the old plan, or stage/commit unrelated work. No commit is required by this plan.
4. Write meaningful behavioral tests for the money, auth, provider, and concurrency changes. Do not replace failed behavioral assertions with string counts or rename failures to skips.
5. All mutating tests/migrations run against an isolated database whose name starts `royalpanel_backend_test_`. Set `APP_ENV=development`, `APP_TIMEZONE=Asia/Kuala_Lumpur`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `CRON_SECRET_KEY`, and `ALLOWED_HOSTS` in the test process. Never let test setup fall back to `chung_royalpanel`. Do not reuse the existing audit database as a disposable database.
6. Use fake credentials and localhost provider fixtures. Live paid provider dispatch, real charges, real SMS, production data reconciliation, and deployment are release acceptance activities, not consequences of running unit tests.
7. Every step ends with a **Verification** bullet. Run `php -l` for each edited PHP file. Later integration verification is a dependency; do not report a step behaviorally complete until its specified fixture passes.
8. Monetary convention for these changes: internal wallet amounts use decimal strings at scale 8; gateway MYR amounts use scale 2. Use BCMath for calculations, round once at a stated boundary, and bind decimal strings to PDO. Do not cast a decimal string to float before an exact comparison.
9. New helper files are small functions loaded with `require_once`, matching this application. No framework migration is proposed. Use `PDO|LoggedPDO` only where both are supported; existing cron-only functions typed `PDO` remain cron-only.
10. Code blocks labelled PHP are replacement/insertion code. Blocks labelled `text` are exact pseudocode contracts: execute every branch in the stated order. Do not substitute "implement logic" for a missing branch.

**Dependency order:** Numbers identify file tasks, not a requirement to deploy partial code in numeric order. First build the test guard and fix the migration runner/config targeting. Prepare all additive schema tasks (05,06,09,22,43,48,51,61,107,109), then foundational helpers (11,21,68), then their callers. Apply the settings security amendment together with Step 66. Prepare workers before removing the manager's key injection or the old config auth. Run lint at each file checkpoint; execute its integration checkpoint after its named schema/helper/caller dependencies exist on the isolated fixture. Deploy compatible schema and code as one reviewed release bundle; no partially completed step is permission to deploy.

## Step 01 — File: `tests/backend/bootstrap.php` (new)

**Imports and types:** native `PDO`, `RuntimeException`, `getenv`; test-only connection factory. Do not import the web bootstrap or start sessions here.

**Current state:** Financial and schema tests elsewhere can read development configuration and silently connect to the default application database.

**Action:** Create the following guarded connection factory. Every new DB test in this plan must call it.

```php
<?php
declare(strict_types=1);

function backendTestConnection(): PDO
{
    $name = (string) getenv('DB_NAME');
    if (preg_match('/\Aroyalpanel_backend_test_[a-z0-9_]+\z/', $name) !== 1) {
        throw new RuntimeException('DB_NAME must identify an isolated backend test database.');
    }
    foreach (['DB_HOST', 'DB_USER', 'DB_PASS'] as $required) {
        if (getenv($required) === false) {
            throw new RuntimeException($required . ' must be explicitly set.');
        }
    }
    $pdo = new PDO(
        'mysql:host=' . getenv('DB_HOST') . ';dbname=' . $name . ';charset=utf8mb4',
        (string) getenv('DB_USER'),
        (string) getenv('DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
    $pdo->exec("SET time_zone = '+08:00'");
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database connection.');
    }
    return $pdo;
}
```

- **Verification:** `php -l tests/backend/bootstrap.php`. Call it once with unset `DB_NAME` and once with `DB_NAME=chung_royalpanel`: both must throw before opening a connection. A dedicated fixture database must connect with native prepares and strict mode.

## Step 02 — File: `core/module/admin/migrations/run_log_index_migration.php`

**Imports and types:** native `PDO`; environment-backed array returned by `int/config.php`; this file is an executable migration, not a reusable include.

**Current state:** Its first connection hard-codes localhost/root and `chung_royalpanel`. The general runner includes this file, so even an isolated migration invocation can switch databases.

**Action:** Replace the four hard-coded `$db_host`, `$db_name`, `$db_user`, `$db_pass` assignments with:

```php
$migrationConfig = require dirname(__DIR__, 4) . '/int/config.php';
$db_host = $migrationConfig['db']['host'];
$db_name = $migrationConfig['db']['name'];
$db_user = $migrationConfig['db']['user'];
$db_pass = $migrationConfig['db']['pass'];
```

Retain its existing DDL statements. After the summary and before leaving the successful outer try, enforce `if ($errors > 0) { exit(1); }`; the existing failure counter is named `$errors`. No catch may turn a failed DDL operation into a successful exit.

- **Verification:** `php -l` this file. On a disposable fixture, record `SELECT DATABASE()` from its connection and require the exact configured test name. A deliberately denied DDL operation must exit nonzero.

## Step 03 — File: `core/module/admin/migrations/run_migration_cli.php`

**Imports and types:** `PDO`, `Throwable`; `proc_open` command-array form; migration records use **`migration_name`**, not `migration`; config is the environment-backed array. Depends on Steps 01–02.

**Current state:** A glob includes every PHP file except itself in one process, including other runners. Top-level migration `exit(0)` terminates the entire run before recording its row. Repeated helper names can redeclare. Included files can replace `$conn`. November function migrations are currently missing from the deployed schema.

**Action:** Replace the block beginning `// Ensure nested migrations run in apply mode` through the runner's end with the following exact execution flow. Keep this logic in this file only.

```text
Require CLI; otherwise HTTP 404 and exit 1.
Parse arguments: exactly one of --check or --apply; optional --only=<basename>.
Do not replace the real argv array.
Load config and create runnerPDO with native prepares and exceptions.
Read SELECT DATABASE(); require it equals config.db.name.
Acquire GET_LOCK('royalpanel:migrations:' + databaseName, 0); require result 1.
Create schema_migrations only in --apply mode, if it does not exist.
Inventory *.php in sorted order, excluding run_migration_cli.php and
run_log_index_migration.php (the latter is an explicitly named standalone operation).
For --only, require an exact basename from that inventory; no slash/backslash accepted.
Classify each entry explicitly in a registry, not by executing its source:
  function: 20260713_currency_catalogue_001.php,
    20260713_enable_all_currencies_001.php, 20260713_fix_currency_symbols_001.php,
    20260713_retire_perfectmoney_001.php, 20260713_rounding_and_dripfeed_settings_001.php,
    20261109_auth_token_expiry_001.php, 20261109_cron_sync_request_001.php,
    payments_bonus_bonus_type.php, tickets_integrity_001.php,
    and all new function migrations introduced below.
  standalone: child_panels_integrity_002.php, neworder_idempotency_001.php,
    neworder_integrity_002.php, neworder_integrity_003_orphaned_subscriptions.php,
    services_page_performance_001.php.
  include: every remaining inventoried legacy migration after reviewing that file.
Unregistered new files => exit 1, naming the file; do not guess a mode.
In --check: print applied/missing from migration_name; do not execute migration bodies.
In --apply, for each missing migration:
  Run ONE isolated PHP child, using proc_open([...]) with project-root cwd.
  Redirect stdout and stderr to separate temporary files, close stdin.
  Use the inherited environment (do not rebuild it or remove DB_NAME).
  function mode child: load config, construct PDO, require migration, call
    'migration_' + filenameWithoutExtension with childPDO.
  include mode child: load config, construct $conn, then require migration.
  standalone mode child: execute the file with the literal argument --apply.
  Give child argv the same --apply semantics in all three modes.
  Poll to a 300-second deadline; save the exitcode from the first non-running
    proc_get_status result; use proc_close only as a fallback, as in Step 69.
  Failure, timeout, uncaught Throwable, or known '[FAIL]'/'[WARN]' DDL-error output
    => stop, exit 1, and DO NOT write a migration record.
  Success => INSERT migration_name on the PARENT runnerPDO, never child $conn.
Finally release advisory lock and delete only this invocation's temp output files.
Exit 0 only after every requested entry has succeeded or was already applied.
```

Add `--only` support so the November schema repairs can be applied without blindly re-running historical migrations whose schema effects already exist. Reconcile missing historical records only after their column/index postconditions are checked on the target. SQL builder migrations use their existing builder migration path; do not pretend this PHP registry executes `.sql` files.

- **Verification:** On the fixture DB, run `--check` and verify no DDL/data changed; run `--apply --only=20261109_auth_token_expiry_001.php` and `--apply --only=20261109_cron_sync_request_001.php`. A child that exits zero must not stop the parent. A child throwing or failing DDL must leave no success record. Run the same selection twice: the second invocation must skip it.

## Step 04 — File: `core/module/admin/migrations/golive_performance_001.php`

**Imports and types:** `PDO`, `LoggedPDO`, `Logger`; `__DIR__` is four levels below the app root.

**Current state:** Standalone bootstrap resolves `../../../int/config.php`, which does not exist. `LoggedPDO` also needs the logger before executing queries.

**Action:** Find the standalone bootstrap and replace its two imports with:

```php
$config = require dirname(__DIR__, 4) . '/int/config.php';
require_once dirname(__DIR__, 4) . '/core/lib/debug.php';
require_once dirname(__DIR__, 4) . '/core/lib/Database.php';
Logger::init($config['debug'] ?? []);
```

At the end add `if ($failed > 0) { throw new RuntimeException('Performance index migration failed.'); }` so the parent cannot mark partial application as success.

- **Verification:** PHP lint; execute on fixture DB from both project-root and an unrelated cwd; both resolve the same config. Deny CREATE INDEX and require a nonzero exit.

## Step 05 — File: `core/module/admin/migrations/20261109_auth_token_expiry_001.php`

**Imports and types:** native `PDO`; `reset_log` and `verify_log`; function name remains unchanged.

**Current state:** Migration is absent from the inspected deployment. Adding a nonnullable timestamp with default NOW can make historical tokens look freshly issued.

**Action:** In each table's missing-column branch, replace the `ALTER TABLE ... created_at` statement with these two statements, in this order:

```php
$conn->exec("ALTER TABLE `{$table}` ADD COLUMN created_at DATETIME NULL DEFAULT NULL");
$conn->exec("ALTER TABLE `{$table}` ALTER COLUMN created_at SET DEFAULT CURRENT_TIMESTAMP");
```

Existing rows stay NULL and therefore fail `created_at > cutoff`; new inserts receive a timestamp. Do not timestamp old links as current. Keep the information_schema existence check.

- **Verification:** Fixture with an old token: apply migration and require `created_at IS NULL` for that row and no reset eligibility. A new insert without specifying created_at must receive the current DB time. Apply twice without duplicate-column errors.

## Step 06 — File: `core/module/admin/migrations/20261109_cron_sync_request_001.php`

**Imports and types:** native `PDO`; existing function `migration_20261109_cron_sync_request_001`.

**Current state:** File exists but `settings.ser_sync_request` is absent from the inspected DB. Current admin sync code references it.

**Action:** Preserve the existing function's guarded column addition; register it under Step 03 and apply this specific migration before releasing the admin-sync code. Add a postcondition query checking that the column exists and has a zero default; throw if it does not. This is primarily a missing deployment step, not permission to rewrite provider sync.

- **Verification:** On fixture DB, current `/admin/cron-sync` POST changes `ser_sync_request` from 0 to 1 with valid role/CSRF. A cron tick consumes the request only when it begins processing; failure is visible in the manager result.

## Step 07 — File: `core/module/client/admin.php`

**Imports and types:** `$settings`, `$user['access']` array, `$_SESSION`, `route()`, `site_url()`; no new dependency.

**Current state — AUTH-01, P1:** The OTP guard explicitly bypasses `ajax_data` and `ajax_log`. Client password login and OAuth can set the admin flag before OTP, so privileged AJAX can be called without completing the required second factor.

**Action:** Replace the complete block starting `// If OTP is enabled globally` and ending immediately before `$themeBuilderJsonActions` with:

```php
if ((int) ($settings['otp'] ?? 1) === 2
    && !empty($user['access']['admin_access'])
    && ($_SESSION['otp_verified'] ?? false) !== true) {
    if (in_array((string) route(1), ['ajax_data', 'ajax_log'], true)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'error' => 'Administrator verification required.']);
        exit();
    }
    if ((string) route(1) !== 'login') {
        header('Location:' . site_url(
            !empty($_SESSION['neira_adminlogin']) ? 'otp' : 'admin/login'
        ));
        exit();
    }
}
```

Do not add exceptions for builder JSON routes. They must receive an appropriate JSON denial where their dispatcher identifies them, with no mutation.

- **Verification:** With OTP enabled, authenticate an admin through client login but do not submit OTP. Admin modals, provider keys, exports, and builder saves must all be denied. Repeat after OAuth login. After OTP, authorized routes work. A limited-role administrator is still restricted after OTP.

## Step 08 — File: `core/module/admin/ajax_data.php`

**Imports and types:** `$userAccess` array, `$settings`, `$_SESSION`; `$actionPermissions` existing map.

**Current state — AUTH-01 defense; AUTH-02, P2:** The dispatcher checks admin flags and roles but not OTP. Unlisted actions fall through the permission map; `get_provider_status` is not mapped even though it reads provider state.

**Action:** Immediately after validating `admin_access`, insert the same scalar OTP condition from Step 07 and return JSON HTTP 403. Add `'get_provider_status' => 'providers'` to `$actionPermissions`. Replace the `if (isset($actionPermissions[$action]))` guard with a deny-by-default check:

```php
if (!array_key_exists($action, $actionPermissions)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'error' => 'Unknown administrator action.']);
    exit();
}
$requiredPermission = $actionPermissions[$action];
if (empty($userAccess[$requiredPermission])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'error' => 'Insufficient permissions.']);
    exit();
}
```

Before applying the deny default, enumerate every action branch/switch in **this file** and every loaded handler name, and add its exact existing permission to this map. This is a finite registry task; do not grant an `admin_access` fallback. Reject array-shaped `action` before `trim()` with HTTP 400.

- **Verification:** Exercise every mapped action with and without its role; unknown action gives 400; OTP-pending gives 403 before handler execution; `action[]=x` gives 400 without a PHP TypeError.

## Step 09 — File: `core/module/admin/migrations/20261109_backend_auth_version_002.php` (new)

**Imports and types:** native `PDO`; function migration registered in Step 03.

**Current state — AUTH-03, P1:** Password reset/change does not invalidate existing sessions or remember tokens.

**Action:** Create `migration_20261109_backend_auth_version_002(PDO $conn): void`. Use an information_schema guard then execute:

```sql
ALTER TABLE clients ADD COLUMN auth_version BIGINT UNSIGNED NOT NULL DEFAULT 1;
```

- **Verification:** Apply twice to fixture DB. Existing and new accounts have auth_version=1; migration changes no password or balance.

## Step 10 — File: `int/int.php`

**Imports and types:** `$conn` is `LoggedPDO`; `$config` environment-backed; `$_SESSION`; Step 09 adds `clients.auth_version`; `DateTimeZone` and Twig core extension are available.

**Current state — AUTH-03/AUTH-04/TIME-01, P1/P2:** Session expiry destroys the session and immediately writes new CSRF/activity values without restarting persistence. Sessions are not invalidated after password change. The user timezone changes PHP's process-wide timezone, so DB timestamps depend on which user made the request; several crons use a different timebase. The default request limiter has a read-modify-write race.

**Action A:** In the inactivity branch, replace `session_unset(); session_destroy();` with:

```php
$_SESSION = [];
session_destroy();
session_id('');
session_start();
session_regenerate_id(true);
```

Set `session.use_strict_mode=1` before the first session_start, not after it.

**Action B:** Immediately after the current DB fetch that populates `$user`, before granting `auth`/access, insert:

```php
if ($user !== false && (
    (int) ($user['client_type'] ?? 1) === 1
    || (int) ($_SESSION['auth_version'] ?? 0) !== (int) $user['auth_version']
)) {
    unset($_SESSION['neira_userlogin'], $_SESSION['neira_userid'],
        $_SESSION['neira_adminlogin'], $_SESSION['otp_verified'],
        $_SESSION['admin_impersonation']);
    $user = false;
}
```

In successful non-admin remember-token restoration, set `$_SESSION['auth_version']=(int)$row['auth_version']`. This rollout intentionally requires old sessions lacking a version to sign in once. Test impersonation with the version updates in Step 17.

**Action C:** Replace the entire `// --- Timezone priority: User > Site > Default ---` block through `// --- End Timezone ---` with the following flow:

```text
Keep date_default_timezone_set() at config.APP_TIMEZONE for all storage/business math.
Read user.timezone as an integer offset; fallback to settings.site_timezone, then 0.
Accept only offsets -43200..50400; invalid values become 0.
Create display timezone as signed fixed offset ±HH:MM from that value.
Set Twig CoreExtension's rendering timezone to that display timezone.
Publish display_timezone in template context for JavaScript formatting.
Never call date_default_timezone_set with a per-user timezone.
Use the display timezone explicitly when parsing a user's scheduled date.
```

Do not silently map an offset to an arbitrary IANA region with different daylight-saving rules.

**Action D:** Replace the database request-limiter SELECT/UPDATE sequence with a transaction: `SELECT ... FOR UPDATE` on the existing unique IP row; calculate `count=max(0,count-2*elapsedWholeSeconds)+1`; reject when count>60; otherwise write the count and NOW then commit. For a missing row, `INSERT IGNORE ...` with count=0 and reselect under lock. Handle a transient deadlock with at most two retries. Exclude authenticated payment webhooks from the general user limiter; verify their gateway authentication and use a separate bounded callback queue instead. Otherwise a burst of legitimate server callbacks can be discarded as storefront traffic.

**Action E:** After establishing LoggedPDO and before the first settings/user query, add `require_once __DIR__.'/../core/lib/backend_runtime.php'; backendConfigureDatabase($conn);`. This establishes the same SQL session timezone for HTTP that the cron entry points use. For the Redis limiter use one atomic Lua operation for increment/TTL/limit decision; do not preserve the current separate GET/check/INCR race. On Redis infrastructure failure, use the locked DB limiter and record the degraded state rather than silently allowing unlimited requests.

- **Verification:** PHP lint. Expired-session GET followed by POST retains the same newly generated CSRF token. Password-change fixtures invalidate another browser session. Two users with offsets +08:00 and -05:00 create identical stored timestamps for the same instant. 100 simultaneous limiter calls cannot all observe the same old count. Callback fixtures do not return the storefront 429 body.

## Step 11 — File: `core/lib/auth_rate_limit.php` (new)

**Imports and types:** native file handles, `RuntimeException`; no DB dependency. Addresses AUTH-05, P2.

**Action:** Create this exact atomic fixed-window helper. File names are derived only from hashed server-generated keys, never a request path.

```php
<?php
declare(strict_types=1);

function authConsumeAttempt(string $scope, string $identity, int $maximum, int $window): bool
{
    $path = sys_get_temp_dir() . '/rp_auth_' . hash('sha256', $scope . '|' . $identity) . '.json';
    $fp = fopen($path, 'c+');
    if ($fp === false || !flock($fp, LOCK_EX)) {
        if (is_resource($fp)) fclose($fp);
        throw new RuntimeException('Authentication rate limiter unavailable.');
    }
    try {
        $now = time();
        $data = json_decode(stream_get_contents($fp), true);
        $attempts = is_array($data) ? array_values(array_filter($data,
            static fn($ts): bool => is_int($ts) && $ts > $now - $window)) : [];
        if (count($attempts) >= $maximum) return false;
        $attempts[] = $now;
        rewind($fp);
        if (!ftruncate($fp, 0) || fwrite($fp, json_encode($attempts)) === false || !fflush($fp)) {
            throw new RuntimeException('Authentication rate limiter write failed.');
        }
        return true;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
```

Do not unlink limiter files on a successful login: doing so lets a valid account reset the IP's brute-force budget. On multiple application hosts, use a shared atomic store instead of host-local files; that is a deployment follow-up, not a claim this helper coordinates hosts.

- **Verification:** Spawn 20 processes against a fresh synthetic scope with maximum=5/window=60; exactly five may return true. Malformed file contents do not crash; an unwritable directory fails closed with a controlled authentication error.

## Step 12 — File: `core/module/client/auth.php`

**Imports and types:** add `require_once __DIR__.'/../../lib/auth_rate_limit.php'`; `$row` is authenticated client row, `$access` decoded array; Step 09 schema.

**Current state:** Login reads its limiter outside a lock and then writes with LOCK_EX; parallel attempts bypass the budget. Successful identity transitions can preserve old OTP state.

**Action:** Replace the complete file-based rate-limit read/filter/write branch with `authConsumeAttempt('client-login-ip', GetIP(), 5, 60)`. On false, use the existing rate-limit error. Wrap helper failure into a controlled error and log without password. Remove the success `@unlink($rateLimitFile)`.

Immediately after successful `session_regenerate_id(true)` and before setting login flags, add:

```php
unset($_SESSION['neira_adminlogin'], $_SESSION['otp_verified'], $_SESSION['admin_otp']);
$_SESSION['auth_version'] = (int) $row['auth_version'];
```

Keep existing raw-password/legacy-upgrade behavior. Never mark OTP verified when settings.otp=2. Enforce scalar username/password/csrf inputs before string operations; return the existing validation error for arrays.

- **Verification:** Six sequential failures block the sixth; parallel failures obey Step 11. Logging into another identity does not inherit OTP verification. Raw passwords containing `&`, quotes, and `<` still authenticate after legacy upgrade.

## Step 13 — File: `core/module/admin/login.php`

**Imports and types:** add the same auth-rate helper import; authenticated `$row`, `$access`; Step 09 schema.

**Current state:** Admin limiter has the same race. Its remember token is written only into the session, while normal remember restoration uses a DB hash and explicitly disallows administrators; the UI therefore promises persistence that this path cannot restore.

**Action:** Use `authConsumeAttempt('admin-login-ip', GetIP(), 5, 60)` and remove its successful unlink. Clear old OTP/admin flags at the beginning of a newly authenticated identity, preserving only the newly generated pending OTP state. Set auth_version only when the identity is promoted to a real session. For OTP-pending state, store `otp_pending_auth_version` from `$row`.

Remove the `u_remember`/`remember_token` generation in this admin path. Administrators sign in explicitly under the existing security policy; the view change is isolated in Step 14. Do not silently enable admin remember restoration.

- **Verification:** Pending OTP cannot call admin AJAX. Changing password between password submission and OTP submission makes OTP promotion fail. Admin sign-in creates no unusable remember-token cookie.

## Step 14 — File: `core/temp/admin/login.php`

**Imports and types:** PHP-rendered administrator login template; no new JS library or backend types.

**Current state:** A remember-me control is displayed for an admin login path that deliberately cannot restore an admin session.

**Action:** Find the control whose name is `remember`. Remove that control and its associated label from this template. Keep CSRF, password, username, and OTP navigation unchanged.

- **Verification:** Rendered admin login contains no `name="remember"`; client-area login still offers its existing supported remember option.

## Step 15 — File: `core/module/client/otp.php`

**Imports and types:** `$conn`, pending admin user row, `$_SESSION`; Step 09 schema.

**Action:** In the successful OTP branch, before assigning `neira_adminlogin=1`, reselect `client_id, client_type, access, auth_version` for the pending account. Require active account, admin_access, and equality with `otp_pending_auth_version` (admin-password flow), or session `auth_version` for an already authenticated client/OAuth identity reaching OTP. Otherwise clear pending state and return to login. On promotion set `$_SESSION['auth_version']` from that fresh row. Reset `admin_otp` after consumption so one code cannot promote a second identity.

- **Verification:** An OTP generated before an admin password reset or role revocation cannot grant access. One successful OTP consumes its pending state; a second submission cannot promote another session.

## Step 16 — File: `core/module/client/google.php`

**Imports and types:** authenticated Google account info and existing verified OAuth state; client `$row`; Step 09 schema.

**Action:** In the existing-account successful login branch, immediately after session regeneration, clear `otp_verified`, `admin_otp`, and `neira_adminlogin`, then set session auth_version from `$row`. Keep the current inactive-account rejection. For an admin with OTP enabled, set only the login identity/admin-pending state needed to reach OTP; Step 07 must deny privileged routes until OTP. Do not reuse a previous identity's verification flag.

- **Verification:** OAuth state checks remain enforced; module-disabled OAuth is rejected; an admin OAuth login cannot bypass OTP; ordinary clients can log in.

## Step 17 — File: `core/module/admin/clients.php`

**Imports and types:** `$conn`, `$actorId`, `$clientId`, current role helpers; Step 09 schema. Addresses AUTH-03 and DATA-01.

**Action A:** Replace the password-update SQL in action `pass` with:

```sql
UPDATE clients SET password=:pass, auth_version=auth_version+1,
 remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:id
```

Keep the password update and its audit row in the same transaction. For a self-password change, update the current session version from the fresh row after commit; for another account, do not update the operator's session version.

**Action B:** When impersonating a client, store the operator's auth_version inside `admin_impersonation`, and set session auth_version to the target's value. When exiting, fetch and compare the operator's current auth_version against the saved one before restoring admin flags; set session auth_version to the operator version. Clear the target's `u_remember` cookie during both switches.

**Action C — DATA-01, P1:** The bulk `delete` action currently removes clients while leaving most financial/order records, or fails for accounts referenced by child panels. Replace its destructive case with account suspension and token/session revocation:

```text
Begin transaction.
For each already-authorized target id:
  UPDATE clients SET client_type=1, auth_version=auth_version+1,
    remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:id.
  Insert audit row saying 'Account archived; financial history retained'.
Commit; return 'Accounts archived'.
```

Do not delete payments, orders, ticket messages, reports, or clients. A separate retention/anonymization process is a future product operation and must not be improvised inside bulk delete.

- **Verification:** Existing role protections for administrators still hold. Target sessions expire after password change/archive. Impersonation return works until operator credentials/roles change. Archived clients cannot log in or place API orders; historical joins remain intact.

## Step 18 — File: `core/module/client/resetpassword.php`

**Imports and types:** `$conn`, `Logger`, `robot`, `sendMail`, `SMSUser`; Step 05 timestamps and Step 09 auth_version. AUTH-03/AUTH-06, P1/P2.

**Current state:** Token eligibility is read before the update transaction; two requests can consume the same token concurrently. Password reset does not revoke sessions. Reset-type settings are displayed but not enforced on submitted `type`; CAPTCHA is contacted even when disabled.

**Action A:** Reject non-scalar user/type/password inputs. Before sending, enforce:

```php
$resetAllowed = ($type === 'email' && (int) $settings['resetpass_email'] === 2)
    || ($type === 'sms' && (int) $settings['resetpass_sms'] === 2);
```

For false, return a generic reset-request outcome without sending. Call `robot()` only if recaptcha=2, using rawurlencode for secret/response/IP. Use the atomic limiter from Step 11 for per-IP request budget and per-account cooldown; do not depend on an unlocked timestamp file.

**Action B:** Replace the successful password-reset transaction with this exact flow:

```text
Validate matching raw passwords, length 8..72 bytes (bcrypt boundary).
Begin transaction.
SELECT client_id FROM reset_log WHERE token=:token AND type=1
 AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE) FOR UPDATE.
No row => rollback and show expired/consumed link.
UPDATE reset_log SET type=2 WHERE token=:token AND type=1;
require affected rows=1.
UPDATE clients SET password=:bcrypt, auth_version=auth_version+1,
 remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:client;
invalidate every other outstanding reset token for that client.
INSERT the existing password-reset client_report row.
Commit. Catch Throwable => rollback if in transaction, controlled error, log id only.
```

Do not rely on `$search->rowCount()` from the earlier GET query as the authorization for POST.

- **Verification:** Two concurrent POSTs with the same reset token: one succeeds, one fails consumed. Old sessions and remember tokens fail afterward. Disabled SMS/email channel cannot be requested by changing POST type. Missing/NULL/old created_at never authorizes reset.

## Step 19 — File: `core/module/client/account.php`

**Imports and types:** `$conn`, `$user`, existing CSRF condition; Step 09 schema.

**Action:** In the password-change branch, reject new password length above 72 bytes as well as below 8. Replace its password-update SQL with the same auth_version increment/token-null SQL from Step 17. After commit, re-read current auth_version into the current session, regenerate the session id, clear `u_remember` locally, and rotate CSRF. Keep current-password verification and raw password bytes.

- **Verification:** Current browser continues after successful change; another browser and saved remember cookie stop authenticating. Wrong current password changes nothing. Profile/timezone/language save contracts remain green.

## Step 20 — File: `core/module/admin/account.php`

**Imports and types:** `$conn`, `$user`; Step 09 schema; native `Throwable`.

**Action:** Put the existing audit insert and password update in one transaction. Apply the same length bound, auth_version increment, remember-token revocation, current-session refresh, and session regeneration as Step 19. On failure rollback and return a controlled error. Keep administrator OTP identity consistent with the newly refreshed session.

- **Verification:** Database failure between audit and password update rolls both back. Other admin sessions are revoked. A successful current-session password change does not create an OTP bypass for a different identity.

## Step 21 — File: `core/lib/money.php` (new)

**Imports and types:** BCMath extension (`bcadd`, `bcsub`, `bcmul`, `bcdiv`, `bccomp`); decimal-string inputs; `InvalidArgumentException`.

**Action:** Add these exact helpers. Reject scientific notation/nonfinite values at input boundaries; do not replace missing rates with 1.

```php
<?php
declare(strict_types=1);

function moneyRound(string $value, int $scale = 8): string
{
    if ($scale < 0 || $scale > 12
        || preg_match('/\A-?\d{1,12}(?:\.\d{1,20})?\z/', $value) !== 1) {
        throw new InvalidArgumentException('Invalid decimal amount.');
    }
    $half = $scale === 0 ? '0.5' : '0.' . str_repeat('0', $scale) . '5';
    return str_starts_with($value, '-')
        ? bcsub($value, $half, $scale)
        : bcadd($value, $half, $scale);
}

function moneyToMinor(string $value, int $exponent): string
{
    if ($exponent < 0 || $exponent > 3
        || preg_match('/\A-?\d{1,12}(?:\.\d{1,20})?\z/', $value) !== 1
        || bccomp($value, '0', 12) < 0) {
        throw new InvalidArgumentException('Invalid gateway amount.');
    }
    return bcmul(moneyRound($value, $exponent), '1' . str_repeat('0', $exponent), 0);
}

function moneyRefund(string $charge, int $quantity, int $remains): string
{
    if ($quantity < 1 || bccomp($charge, '0', 8) < 0) {
        throw new InvalidArgumentException('Invalid refundable order.');
    }
    $remains = min($quantity, max(0, $remains));
    return moneyRound(bcdiv(bcmul($charge, (string) $remains, 16), (string) $quantity, 16), 8);
}
```

- **Verification:** `moneyRefund('10.00000000',3,1)` is `3.33333333`; remains=999 on quantity=3 returns at most `10.00000000`; `moneyToMinor('10.005',2)` is `1001`; `moneyRound('-1.005',2)` is `-1.01`. Missing bcmath fails deployment preflight, not a float fallback.

## Step 22 — File: `core/module/admin/migrations/20261109_backend_payment_snapshot_003.php` (new)

**Imports and types:** `PDO`; function migration; decimal fields are nullable for legacy rows. Depends on Step 03 registry.

**Current state — PAY-01/PAY-02/PAY-03, P1/P2:** Gateway object IDs are not consistently saved; completion converts the requested amount using the current FX rate; a global unique transaction ID can collide between gateways. The transaction ID index already exists: do not add a second identical global index.

**Action:** Create guarded additions in `migration_20261109_backend_payment_snapshot_003(PDO $conn): void`:

```sql
ALTER TABLE payments
 ADD COLUMN payment_credit_base DECIMAL(20,8) NULL,
 ADD COLUMN payment_base_currency CHAR(3) NULL,
 ADD COLUMN payment_bonus_base DECIMAL(20,8) NULL,
 ADD COLUMN payment_gateway_object_id VARCHAR(255) NULL,
 ADD COLUMN payment_expected_minor BIGINT UNSIGNED NULL,
 ADD COLUMN payment_minor_exponent TINYINT UNSIGNED NULL,
 ADD COLUMN payment_kind VARCHAR(24) NOT NULL DEFAULT 'legacy';
CREATE UNIQUE INDEX uq_payment_method_object
 ON payments(payment_method,payment_gateway_object_id);
```

Before replacing the existing transaction index, verify:

```sql
SELECT payment_method,payment_gateway_txn_id,COUNT(*) AS n
FROM payments WHERE payment_gateway_txn_id IS NOT NULL AND payment_gateway_txn_id<>''
GROUP BY payment_method,payment_gateway_txn_id HAVING COUNT(*)>1;
```

Any result => throw and leave the existing index unchanged. Normalize empty transaction strings to NULL only after checking their existing payment rows; do not alter a settled payment's nonempty transaction ID. Replace the current single-column unique `payment_gateway_txn_id` index with `UNIQUE(payment_method,payment_gateway_txn_id)` using its verified index name from information_schema. Add the new index before dropping the old one. Existing rows keep snapshot fields NULL and enter the reconciliation path below; do not invent historical exchange rates.

- **Verification:** Apply twice to fixture DB. Same txn ID for the same method is rejected; equal text IDs for different methods are allowed. Existing payment totals and nonempty transaction IDs are unchanged.

## Step 23 — File: `core/lib/payment_flow.php`

**Imports and types:** add `require_once __DIR__.'/money.php'`; existing currency helpers; `PDO|LoggedPDO`; Step 22 fields; gateway completion callers are authenticated before calling this helper.

**Current state — PAY-04, P1:** `paymentComplete()` returns duplicate when `payment_delivery=2`, which is also how expiry marks an unpaid payment. A genuine late success is therefore never credited. PAY-02: FX/bonus are calculated again at callback time. PAY-05: referral side effects happen after commit, so a crash or failure can permanently lose the commission; duplicate callbacks will not retry it.

**Action A — creation snapshot:** In `paymentCreatePending`, require valid positive requested/charged amounts and exchangeRate. Determine base code using `siteCurrencyCode()`. Compute and store:

```text
creditBase = round8(requestedAmount / selectedCurrency.value * baseCurrency.value).
For selected currency == base currency, creditBase=requestedAmount.
bonusBase = bonus rule evaluated now against creditBase (rule fixed at creation).
gatewayAmount = chargedAmount * validated initiation exchangeRate.
expectedMinor = moneyToMinor(gatewayAmount, gatewayExponent).
stored gatewayAmount = expectedMinor / 10^gatewayExponent.
Persist creditBase, baseCode, bonusBase, expectedMinor, exponent in the pending row.
```

Add optional final argument `int $gatewayExponent = 2` to preserve existing MYR callers. Use decimal strings from the originating request and currency rows. Do not recalculate creditBase or bonusBase in the callback. A missing exchange rate throws before creating a gateway payment.

**Action B — completion authorization:** Find:

```php
if ((int) $payment['payment_status'] === 3 || (int) $payment['payment_delivery'] === 2) {
```

Replace with:

```php
if ((int) $payment['payment_status'] === 3) {
```

After that duplicate branch, reject statuses outside `[1,2,4]`, an empty transaction ID, and missing new snapshot fields. Legacy missing-snapshot rows must return a named `payment_requires_reconciliation` error and remain unpaid; backfill only from verified initiation metadata/manual reconciliation. Compare verified and expected amounts as integer minor units:

```php
$verifiedMinor = moneyToMinor((string) $verifiedGatewayAmount, (int) $payment['payment_minor_exponent']);
if (bccomp($verifiedMinor, (string) $payment['payment_expected_minor'], 0) !== 0) {
    throw new RuntimeException('Gateway amount mismatch.');
}
```

Change `paymentResolveBonus` to accept a decimal-string principal and use BCMath for fixed/percentage amounts. Change `paymentRecordBonus` amount/balance arguments to decimal strings, write payment_kind='bonus', and avoid float casts. Change the completion argument type from `float $verifiedGatewayAmount` to `string $verifiedGatewayAmount` and change all callers below to pass a decimal string. Remove the `abs(...) > 0.01` tolerance; one cent of underpayment must fail. Keep exact case-normalized currency equality. Require saved base currency matches the active base or the explicitly reconciled rebase result.

**Action C — financial transaction:** After locking the payment row, lock/re-read its client before updating balance, and perform this flow in one transaction:

```text
Check status and transaction binding under lock.
Validate currency/minor amount/object binding established by caller.
Credit payment_credit_base to wallet with balance=balance+:credit.
Mark main payment completed, assign scoped gateway txn id.
Credit payment_bonus_base once; record method=0 bonus row.
Insert referral outbox job with unique event key 'payment:<id>:referral',
 event_type='referral', payload={source_payment_id,source_client_id}.
Insert client_report; commit.
After commit return success; do not execute referralCommission inline.
```

The outbox schema/worker are Steps 43–45. Bonus rows and referrals are internal credits and must not count as external deposits. If any pre-commit statement fails, rollback everything. For an already settled row, compare an incoming nonempty transaction ID to its stored ID before acknowledging it as the same payment.

- **Verification:** Pending→success, failed→success, expired→success all credit exactly once after authentication; success→failure never debits/reopens. Amount one minor unit short fails. Currency mismatch fails. Change FX and bonus settings between initiation and callback: original quoted credit/bonus remain. Kill after commit: outbox still processes referral once. Twenty simultaneous duplicate callbacks produce one deposit/one bonus/one outbox job.

## Step 24 — File: `core/module/client/payment_handlers/stripe.php`

**Imports and types:** `Stripe\Stripe`, `Stripe\Checkout\Session`; `$method`, `$amounts`, `$user`, currency helpers; Step 23 helper.

**Current state — PAY-06, P1 when enabled:** `__DIR__.'/../../lib/stripe/stripe-php/init.php'` resolves to nonexistent `core/module/lib/...`, not `core/lib/...`. Webhook association can race with the later session-id UPDATE.

**Action:** Replace that require line with:

```php
require_once dirname(__DIR__, 3) . '/lib/stripe/stripe-php/init.php';
```

Compute the gateway exponent once from the supported Stripe charge-currency rules and pass it into `paymentCreatePending`. Use its saved expectedMinor for `unit_amount`, not an independently rounded float. Keep metadata `payment_id` and `private_code`; add an API idempotency key derived from the pending payment code when creating a session, so a gateway-request retry cannot create two sessions for one pending row. Save the returned session ID into `payment_gateway_object_id`, preserving `payment_extra` for compatibility. Save exact metadata before redirecting.

Do not expand the currently supported currency list in this fix. Account/charge currency support must be checked against [Stripe currency documentation](https://docs.stripe.com/currencies); charge and payout decimal rules are not interchangeable.

- **Verification:** `is_file()` on the resolved SDK path is true; fake SDK session fixture reaches creation rather than require fatal. Unit amount equals stored expectedMinor. Retry initiation for the same pending row uses the same API idempotency key. No real card charge is made in unit tests.

## Step 25 — File: `core/module/client/payment.php`

**Imports and types:** existing `payment_flow.php`; `$method` row, `$extras`; Stripe SDK; Step 22 fields. This section changes only this callback dispatcher.

**Current state — PAY-07, P1/P2:** The add-funds page hides non-certified gateways but this file still exposes their legacy callbacks independently of that list. Stripe returns HTTP 200 for an unknown session and can lose an early webhook arriving before the session ID UPDATE. Its completion errors are handled, but many legacy branches still have independent settlement rules.

**Action A — callback registry:** At the top, after `$method_name=route(1)`, route only the supported callback names to their current handlers: `stripe`, `billplz`, `curlec`, `senangpay`, `toyyibpay`. The four non-Stripe aliases must dispatch to their dedicated modules, not fall through the legacy chain. Return 410 for the retired providers and 503 for legacy providers awaiting certification. Keep outstanding legacy payments in a reconciliation queue; do not credit them with unverified legacy inline code. Allow authenticated late callbacks for previously initiated supported methods even if new initiation has been disabled. `method_visible` alone must never invalidate a genuine old signed payment.

**Action B — Stripe event handling:** Keep Webhook::constructEvent on the raw body and the configured webhook secret. Resolve the local row by `(payment_method, payment_gateway_object_id=session.id)` first. If missing, resolve using **both** metadata.payment_id and metadata.private_code, and require the row is Stripe, its client_reference_id equals that id, and the saved object id is NULL or equals this session. Persist the object id under the payment lock before settlement. Unknown/unmatched valid events log a structured reconciliation event and return non-2xx, not a success acknowledgment.

Pass verified amount as a decimal string derived from amount_total and the row's exponent; pass the verified transaction ID to `paymentComplete`. Accept `checkout.session.completed` when payment_status=`paid`. If delayed payment methods are enabled later, explicitly add `checkout.session.async_payment_succeeded`; this is an improvement because current initiation restricts payment_method_types to card. See [Stripe post-payment events](https://docs.stripe.com/payments/existing-customers?platform=web&ui=stripe-hosted).

Return 200 only for authenticated successfully committed settlement or a verified duplicate. Invalid signature =>400. Transient DB failure=>500. Do not log secrets or raw signed bodies.

- **Verification:** Early webhook before session-id persistence still credits once through metadata binding. A signed unrelated session does not credit a guessed row. Unmatched valid event is not silently discarded. Retired/uncertified routes cannot execute inline balance SQL. Current static test must be updated by Step 60, not made green by adding dummy lock calls.

## Step 26 — File: `core/module/client/payment_handlers/billplz.php`

**Imports and types:** `$pending` from shared creation; cURL; `$json` gateway response; Step 22 schema.

**Current state — PAY-08, P1:** Initiation saves a local reference but discards the gateway bill ID. Real redirect payloads identify the bill with nested `billplz[id]`, not the custom local reference expected by the current callback.

**Action:** Use `currencyConvertCodes` to compute a positive MYR exchange rate or fail before initiation; remove the implicit rate=1 fallback when source and target differ. After a successful response, require both a nonempty `id` and `url`, then persist:

```php
$conn->prepare('UPDATE payments SET payment_gateway_object_id=:bill WHERE payment_id=:id')
    ->execute(['bill' => (string) $json['id'], 'id' => (int) $pending['payment_id']]);
```

Send amount from stored expectedMinor. Set distinct callback and redirect URLs, e.g. `billplz/callback` and `billplz/return`, so webhook retries receive a terminal HTTP response and browser navigation receives a redirect. Do not overwrite the immutable local reference when recording the bill ID. Require x_signature config before initiating.

- **Verification:** Gateway fixture bill ID is saved before client redirect. Missing FX rate, bill id, signature config, or malformed creation response produces a controlled initiation error with no falsely usable payment URL.

## Step 27 — File: `core/module/client/billplz.php`

**Imports and types:** shared `paymentComplete`, `$conn`, `$settings`, `route`; Step 22 fields. PAY-08/PAY-09, P1.

**Current state:** Callback requires top-level reference_1, ignores nested browser return fields, uses a fixed incomplete signing list, skips signature verification if the secret is empty, and redirects even after settlement failure. The synthetic signature fixture confirmed the reference ordering issue. Official signature construction signs all supplied pairs except x_signature, with case-insensitive element ordering. [Billplz API](https://www.billplz.com/api/), [callback/redirect reference](https://support.billplz.com/api).

**Action:** Replace this module's body with the following exact logic flow. Keep signature construction as a testable function in this file or a subsequently extracted helper with its own file step.

```text
If route(1)=='return':
  Require GET and a scalar nested billplz[id].
  Do not credit from this browser return. Redirect to addfunds?payment=processing.
  Server callback remains responsible for settlement.
Else callback:
  Require POST. Parse form body, or JSON object only when Content-Type is JSON.
  Require scalar id, x_signature; reject missing/array fields with 400.
  Load payment WHERE payment_method=44 AND payment_gateway_object_id=:id.
  No row =>500 with reconciliation log (do not invent a local payment).
  Load the configured method secret and collection_id; either empty =>503.
  Build signing elements recursively from the actual received fields:
    Exclude x_signature itself.
    Prefix nested child names with parent names, without brackets.
    Scalar null => ''; boolean true/false => 'true'/'false'; otherwise exact string.
    Each element = flattenedName + scalarValue.
  Sort elements with sort(elements,SORT_STRING|SORT_FLAG_CASE).
  expected=hash_hmac('sha256',implode('|',elements),configuredSecret).
  Require lowercase hex signature and hash_equals(expected,receivedSignature).
  Require payload collection_id equals configured collection_id.
  If paid is not true/'true'/'1' OR state!='paid':
    record authenticated failure/pending observation; HTTP 200; no credit.
  Require paid_amount is an unsigned integer string; verifiedAmount=paid_amount/100
    using bcdiv(...,2), and verify against the saved minor amount in shared completion.
  paymentComplete(conn,paymentId,billId,verifiedAmount,'MYR',safeIdentifiers,settings).
  Success/duplicate =>200 'OK'; exception=>500 'RETRY' and structured log.
```

For old pending rows without a saved bill ID, use an explicit support reconciliation job that fetches the bill from Billplz and binds it after comparing merchant collection/reference/amount. Do not accept a caller-supplied reference as sufficient binding.

- **Verification:** Valid signed POST with extra fields succeeds; reordered fields succeed; one altered field fails; missing/empty secret fails closed; nested browser return never credits. A DB outage returns 500 so delivery is retried. Repeat and concurrent callbacks credit once. Run gateway sandbox callback and redirect separately before marking Billplz certified.

## Step 28 — File: `core/module/client/payment_handlers/curlec.php`

**Imports and types:** cURL, `$json`, `$pending`; Step 22 fields.

**Current state — PAY-10, P1:** Creation discards the returned payment-link ID, so the callback cannot compare its link to the link created for this row.

**Action:** Replace rate fallback with validated `currencyConvertCodes` or a validated configured override. Require response `id` and `short_url`; persist `$json['id']` to payment_gateway_object_id before redirect. Send amount from saved expectedMinor. Keep local reference unchanged in payment_extra. Do not mark a missing-credential/malformed response as a payable pending payment.

- **Verification:** A synthetic link is saved and associated with one local payment; blank/missing link ID fails creation; missing MYR conversion does not silently charge 1:1.

## Step 29 — File: `core/module/client/curlec.php`

**Imports and types:** shared payment helper, cURL; existing payment-link redirect parameter names. PAY-10, P1.

**Current state:** The code verifies the redirect signature only when payment ID and signature are present. It then fetches a captured payment without binding the supplied link to the stored created link. A captured merchant transaction alone does not prove it funds this local row.

**Action:** Replace the conditional `if ($razorpayPaymentId !== '' && $razorpaySignature !== '')` with an unconditional rejection when either is empty, then always verify the existing payment-link HMAC payload. Require:

```php
if ((int) $payment['payment_method'] !== 45
    || !hash_equals((string) $payment['payment_gateway_object_id'], $linkId)
    || !hash_equals((string) $payment['payment_extra'], $referenceId)
    || $keySecret === '') {
    http_response_code(403);
    exit('Payment binding mismatch');
}
```

Use only the stored link ID in the verification string. Fetch that link server-side and require its reference_id matches the stored local reference, status is paid, amount_paid/currency match the snapshot, and its captured-payment list contains the supplied payment ID. Fetch the payment if needed to confirm captured status. Never substitute the local reference into `/payments/{id}` when payment ID is missing. Pass amount as `bcdiv((string)$j['amount'],'100',2)` to shared completion. The gateway's documented link response contains reference and captured-payment details. [Razorpay payment-link reference](https://razorpay.com/docs/api/payments/payment-links/cancel-standard/?preferred-country=IN).

Browser failure shows processing/error state. A separate signed server webhook is recommended for payments where the browser never returns; do not label a redirect-only integration fully certified before that fixture exists.

- **Verification:** Missing signature fails; valid signature with wrong link/reference fails; captured payment from another link fails; partial payment fails; exact bound captured payment credits once. Test the actual merchant's Curlec/Razorpay endpoint and credential environment in sandbox; code branding alone does not prove account compatibility.

## Step 30 — File: `core/module/client/senangpay.php`

**Imports and types:** shared payment helper; `$conn`, `$settings`; current Open API hash fields. PAY-11, P2.

**Current state:** Only GET is parsed, completion errors are followed by a redirect, and no method-id/nonempty-secret assertion is made at the loaded payment row. Its existing MD5 formula is documented for the legacy Open API mode; do not falsely describe MD5 mode alone as a protocol bug.

**Action:** Read from POST for the server callback and GET for browser return without mixing query/body values. Require method=43, nonempty configured secret, scalar nonempty transaction/order/status/hash. Use hash_equals on the lowercase computed digest. Support an explicit extras.hash_algorithm value `md5` or `sha256`; the latter uses HMAC-SHA256 over the documented concatenation with secret key, and must match the merchant configuration. Existing installations default to md5 until migrated. [SenangPay hash reference](https://developer.senangpay.my/integration-api/manual-integration-api-open-api/generate-secure-hash).

Pass the stored, initiation-quoted gateway amount as a decimal string only after the authenticated order hash has bound this exact order. Do not reintroduce a requirement for an `amount` field the Open API return does not guarantee. POST settlement success/duplicate=>200; temporary completion failure=>500. GET returns a client redirect/status view.

- **Verification:** Documented MD5-mode fixture passes; configured SHA256-mode fixture passes; cross-algorithm signature fails; empty secret/wrong method fails. Verify a POST callback after the browser closes. Expired pending row still settles after authentic success under Step 23.

## Step 31 — File: `core/module/client/toyyib.php`

**Imports and types:** shared helper, cURL; gateway verification response; Step 22 fields.

**Current state:** This route verifies paid bill status/reference server-side, but uses `$_REQUEST` and falls back to request transaction IDs if verified identifiers are absent. Its completion call is not caught, and it always redirects.

**Action:** Parse only the expected POST callback or GET browser fields; never cookies. Require payment_method=40. Bind verified bill code to saved gateway object ID, external reference to stored local reference, status to paid, and amount to saved expectedMinor. Require transaction ID comes from the authenticated server response; do not credit from a caller-only transaction ID. Pass verified amount as a decimal string. Catch completion failures and return a retryable status for POST, client processing status for GET.

- **Verification:** Altered bill/reference/amount cannot credit; missing verified transaction ID cannot invent one; valid late callback settles once. Gateway outage produces no balance mutation and a retryable response.

## Step 32 — File: `core/module/client/payment_handlers/toyyibpay.php`

**Imports and types:** existing creation response and `$pending`; Step 22 fields.

**Action:** Save the successfully returned bill code to payment_gateway_object_id before redirect. Use saved expectedMinor and validated conversion rate. Preserve the current sandbox_mode endpoint choice. Do not replace a failed conversion with 1 when source currency differs from MYR.

- **Verification:** Sandbox creation fixture stores the bill code and exact charge; callback in Step 31 binds that code; no URL is shown if persistence failed.

## Step 33 — File: `core/module/client/payment_handlers/fiuu.php`

**Imports and types:** existing initiator; no new gateway SDK.

**Current state — PAY-12, P2/uncertified:** This file labelled Fiuu posts to `payment.ipay88.com.my/epayment/entry.asp` using iPay88 fields. It is disabled in the inspected DB but appears in the code's certified list. No Fiuu merchant protocol was validated in this audit.

**Action:** Replace its initiation body with a controlled unavailable error until a real Fiuu adapter and matching signed fixtures are supplied:

```php
<?php
$error = 1;
$errorText = 'This payment method is awaiting integration verification. Please select another method.';
return;
```

Do not rename an iPay88 request as Fiuu or fabricate a Fiuu signing formula. Restoring this gateway is a separate integration task with merchant-specific sandbox acceptance.

- **Verification:** Direct initiator fixture cannot create a bill or auto-post to an unrelated provider. Existing payment history remains readable.

## Step 34 — File: `core/module/client/fiuu.php`

**Imports and types:** no settlement helper required while this route is uncertified.

**Action:** Replace its crediting body with HTTP 503 and a structured reconciliation log containing only reference/transaction identifiers if scalar. Do not settle existing payments using the mismatched provider adapter. Keep recovery instructions for support in the operational release notes.

- **Verification:** A forged or synthetically signed iPay88-shaped payload never changes wallet state through this route. HTTP response is 503, not a success acknowledgment.

## Step 35 — File: `core/module/client/addfunds.php`

**Imports and types:** existing gateway handler map, credential requirement map, selected currency, payment helpers.

**Action:** Remove method 46 from `$certifiedGatewayIds` until Steps 33–34 are replaced by a verified real adapter. Keep 26/40/43/44/45 conditional on successful sandbox acceptance; a code-list membership is not a test result. Preserve disabled/visibility/user-allowlist filtering for new initiation.

For each shown method, require an existing handler and required extension before displaying it. For Stripe require its SDK file; for every enabled method require current snapshot schema. If schema is missing, show one controlled configuration-unavailable state and log the missing migration instead of silently showing a broken form. Rate/fee/min/max validation occurs before creating a pending row.

- **Verification:** Each offered gateway's local initiation fixture runs. Method 46 is absent. A correctly configured, enabled method is visible to an allowed user and hidden to a disallowed user. Missing SDK/schema is observable as configuration failure, not an unexplained empty form.

## Step 36 — File: `core/module/client/payment_handlers/paypal.php`

**Imports and types:** `PayPalCheckoutSdk`; this legacy method remains uncertified/hidden until full protocol tests exist.

**Action:** Replace the missing SDK path with `dirname(__DIR__,3).'/lib/paypal/autoload.php'`. Remove use of undefined `$amount_fee` from any restored path; quoted requested/fee/charged amounts must come from the shared payment snapshot. Do not enable this method merely because the require path is fixed. Its initiation and callback must be migrated together to shared settlement before certification.

- **Verification:** PHP lint and SDK path existence; direct legacy route stays unavailable under Step 25; no current customer flow is redirected to an unverified PayPal integration.

## Step 37 — File: `core/module/client/payment_handlers/2checkout.php`

**Imports and types:** existing Twocheckout SDK class; hidden/uncertified method.

**Action:** Replace `__DIR__.'/../../lib/2checkout/2checkout-php/lib/Twocheckout.php'` with `dirname(__DIR__,3).'/lib/2checkout/2checkout-php/lib/Twocheckout.php'`. Keep this method unavailable until the full callback credit contract is tested; the inspected DB has method_type=2 but visible=0, which must not be treated as backend certification.

- **Verification:** Target file exists; PHP lint passes; hidden gateway cannot be reached through addfunds POST by selecting its id manually.

## Step 38 — File: `core/module/client/payment_handlers/mollie.php`

**Imports and types:** Mollie SDK autoloader; hidden/uncertified method.

**Action:** The follow-up inspection confirms `core/lib/mollie/vendor/autoload.php` is absent and the main Composer map has no Mollie namespace. Replace this initiator body with the same controlled unavailable return shown in Step 33, using a Mollie-specific message. Do not create a nonexistent vendor tree or enable the method. A later separate SDK packaging task must install a complete reviewed dependency set and supply a working loader before this adapter can be certified.

- **Verification:** The initiator returns the explicit Mollie-unavailable message without a fatal require or external call. Addfunds cannot offer this uncertified method.

## Step 39 — File: `core/module/client/payment_handlers/paytm.php`

**Imports and types:** bundled checksum helper actually resides at `core/lib/paytm/encdec_paytm.php`.

**Action:** Replace the require with `require_once dirname(__DIR__,3).'/lib/paytm/encdec_paytm.php';`. Keep method uncertified until checksum/status/reference/amount tests pass.

- **Verification:** Loader exists and required checksum function loads. Method remains hidden and direct legacy callback remains unavailable.

## Step 40 — File: `core/module/client/payment_handlers/paytmqr.php`

**Imports and types:** same bundled checksum helper as Step 39, but edit only this file.

**Action:** Replace its missing loader with `require_once dirname(__DIR__,3).'/lib/paytm/encdec_paytm.php';`. Keep method uncertified until its server-side status verification and amount/reference binding are tested.

- **Verification:** PHP lint and file_exists; no fallback to a browser-submitted success value can credit a wallet.

## Step 41 — File: `core/module/admin/migrations/20261109_backend_money_004.php` (new)

**Imports and types:** native `PDO`; guarded function migration; maintenance deployment only; Step 21 decimal convention.

**Current state — MONEY-01, P2:** Wallet/order money uses floating point and referral earnings use text. Do not run ALTER statements during active purchasing.

**Action:** Create `migration_20261109_backend_money_004(PDO $conn): void`. First reject malformed nonempty refchar values and values outside DECIMAL(20,8). Normalize only NULL/empty refchar to zero. For every existing column listed below, inspect its definition and preserve its nullable/default attributes while changing numeric storage to DECIMAL(20,8):

```text
clients: balance, spent, debit_limit, refchar
settings: panel_price, free_amount, ref_max, ref_min
payments: payment_amount, client_balance, payment_bonus_amount
services: service_price
clients_price: service_price
orders: order_charge, order_profit, api_charge, dripfeed_totalcharges
```

Use an explicit column registry; do not interpolate a request identifier. Do not convert quantities, percentage fields, or provider exchange multipliers as wallet money. Take schema/data backup and record sums rounded to 8 places before ALTER. MariaDB DDL implicitly commits; do not claim wrapping ALTER in a transaction makes it rollbackable. Postconditions: decimal types match, row counts match, rounded before/after sums match. Throw on any discrepancy.

- **Verification:** Clone fixture with fractional values such as 0.00000001, negative permitted wallet balances, and large valid values. Round-trip sums match at scale 8; malformed referral text aborts before mutation. Restore from backup on a failed production migration; never round all customer wallets to 2 places.

## Step 42 — File: `core/lib/currency.php`

**Imports and types:** `$conn` (`PDO|LoggedPDO`), existing currency functions; Step 21/22/41 fields.

**Current state — TIME/MONEY-02, P1/P2:** Base rebasing omits scheduled_orders.expected_charge and monetary amounts inside its payload, clients.refchar, and future payment credit snapshots. It also rounds panel/free/ref_max values to whole units. New payment completion currently depends on live FX.

**Action:** In `currencyScaleBaseMonetaryValues`, add refchar to the clients scaling statement; use scale-8 DECIMAL math for wallet-domain values. Add scheduled_orders.expected_charge. Iterate scheduled payload rows under lock, decode with JSON_THROW_ON_ERROR, multiply only the known base-money `payload.price` field, encode it back, and reject malformed payloads rather than skipping them. Scale payment_credit_base/payment_bonus_base and change payment_base_currency to the newly selected code during the controlled rebase; gateway amounts and explicit payment_currency requested amounts remain in their original units. New referral_awards.amount and outbox commission snapshots also need their explicitly named base-currency fields converted, preserving event keys.

Replace `ROUND(... )` with `ROUND(...,8)` for base money in settings. A missing required column in an installed enabled module must throw; the current `continue` can leave a half-converted system. Log an explicit table/column name, no credentials.

Rebasing must execute in a maintenance job with HTTP purchasing disabled, workers stopped, and in-flight requests drained. Change the web settings path in Step 66 to reject a base change while ordinary operation is active. If that maintenance workflow is unavailable, return a controlled error for changing the base; do not perform partial online conversion. Routine exchange-rate refresh is still supported.

- **Verification:** Fixture MYR→USD→MYR with one scheduled order, one pending gateway payment, one bonus, one referral award, and a payout preserves value within 1e-8. Scheduled eventual debit/refund matches its converted reservation. Invalid JSON/schema aborts before committing. Refreshing daily FX without changing base does not alter pending quoted credit.

## Step 43 — File: `core/module/admin/migrations/20261109_backend_outbox_005.php` (new)

**Imports and types:** native `PDO`; function migration; all tables InnoDB.

**Action:** Create `migration_20261109_backend_outbox_005(PDO $conn): void` with guarded table creation:

```sql
CREATE TABLE IF NOT EXISTS backend_outbox (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 event_key VARCHAR(191) NOT NULL,
 event_type VARCHAR(40) NOT NULL,
 payload LONGTEXT NOT NULL,
 status ENUM('pending','processing','done','failed') NOT NULL DEFAULT 'pending',
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 locked_at DATETIME NULL,
 last_error VARCHAR(255) NULL,
 UNIQUE KEY uq_outbox_event(event_key),
 KEY idx_outbox_due(status,available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS referral_awards (
 source_payment_id INT NOT NULL PRIMARY KEY,
 referrer_id INT NOT NULL,
 referred_id INT NOT NULL,
 amount DECIMAL(20,8) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_referral_awards_referrer(referrer_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

The outbox contract is one unique referral event per source payment. Payload contains source_payment_id/source_client_id only; the committed payment is the authority for the amount.

- **Verification:** Duplicate event key/source payment is rejected/ignored without a second wallet change. Missing/invalid JSON causes a failed job with an error, not an empty successful job.

## Step 44 — File: `int/scriptFunc/controller.php`

**Imports and types:** existing `referralCommission`, `$conn`, `$settings`; Step 21 BCMath, Step 41 refchar decimal, Step 43 award table.

**Current state — REF-01, P1/P2:** `referralCommission` writes an absolute balance from a stale read, can lose concurrent credits/debits, does not increase refchar, ignores the configured first-deposit/cap policy, and is called outside deposit transactions. Shared completion does not even select the referral field it passes to this helper. Affiliate withdrawal reads refchar, so new helper-generated rewards do not become available there.

**Action:** Replace the complete `referralCommission` function body and add required fourth argument `int $sourcePaymentId` to its signature. Preserve its existing name, but only the outbox worker calls the new body. Use this exact flow:

```text
Require conn.inTransaction(), else throw LogicException.
Read successful source payment by sourcePaymentId, require source client matches input,
 status=3, delivery=2, and payment_kind='deposit'.
Read source client's referral code and referrer's client_id.
No referral, referral disabled, no referrer, or self-referral => return with no award.
Lock source client and referrer in ascending client_id order.
If referral_awards already has sourcePaymentId => return.
For ref_type=1 ('On First'), require no earlier successful external deposit for that
 source client; compare payment_create_date then payment_id for deterministic ties.
For ref_type=0, each unique successful external deposit is eligible.
Any other ref_type => throw configuration error.
Validate ref_bonus 0..100; validate ref_max>=0.
eligibleBase = source payment_credit_base.
If ref_max>0, eligibleBase=min(eligibleBase,ref_max) (maximum eligible load per deposit).
commission = round8(eligibleBase * ref_bonus / 100).
If commission<=0 => return.
INSERT referral_awards(source_payment_id,referrer_id,referred_id,amount).
UPDATE clients SET balance=balance+:balance_delta,refchar=refchar+:earnings_delta
 WHERE client_id=:referrer (two distinct placeholder names).
INSERT internal payments row with payment_method=0,payment_kind='referral',
 status=3,delivery=2 and before-credit client_balance.
INSERT client_report with source payment id and exact amount.
Do not commit/catch-and-swallow here; caller owns transaction and retries.
```

For this plan `ref_max` follows the module's current “Max Loading Amount” label; it is not a cap on total commission earnings. Keep first/every policy visible in the acceptance fixtures.

- **Verification:** Two concurrent different deposits increment referrer balance by the sum, not last write wins. Same deposit awarded once. refchar grows by exactly the reward. First-only mode rejects the second deposit; cap limits eligible principal. Bonus, transfer, manual adjustment, and referral rows generate no referral commission.

## Step 45 — File: `core/module/client/cron/referral_outbox.php` (new)

**Imports and types:** CLI cron bootstrap, `CronLock`, `PDO`, shared controller helper; Step 43 table.

**Action:** Add a worker with this exact transaction flow. Do not load the web bootstrap/Twig or send email/SMS inside the transaction.

```text
Authenticate cron invocation with common bootstrap described in Step 68.
Create configured PDO; select at most 25 due referral jobs by id.
For each candidate:
  BEGIN; SELECT job FOR UPDATE; require pending or stale processing.
  Set processing, locked_at=NOW(), attempts=attempts+1.
  Decode payload; require positive source ids.
  Fetch payment/client data; call referralCommission(...,sourcePaymentId)
    inside this same transaction.
  Set job done,last_error=NULL; COMMIT.
On Throwable: ROLLBACK; separately set pending and available_at=NOW()+backoff,
  or failed after 10 attempts; increment attempts in this post-rollback UPDATE too,
  because the attempted transaction's increment was rolled back. Preserve safe error category and source id.
Backoff seconds=min(3600,2^attempts * 5).
Always output one terminal JSON result with processed/failed counts.
Exit nonzero for infrastructure failure; permanent bad event remains visible as failed.
```

- **Verification:** Kill a worker after reward INSERT but before commit: retry creates one reward. Kill after commit: retry sees done/award key and does not duplicate. A failed job is visible to health reporting. No undefined referral field is read from a payment-only result row.

## Step 46 — File: `core/module/client/affiliates.php`

**Imports and types:** `$conn`, `$user`, `referral_payouts`, exact decimal helpers; existing CSRF. REF-02, P2.

**Current state:** The page calls a pending payout a wallet reservation but does not deduct or escrow money. Other purchasing paths can spend it before approval. If minimum payout is zero, an all-zero request can also pass `< minimum` validation.

**Action:** Make the payout reserve real by deducting its exact amount when it is created. Under the existing client lock, calculate:

```text
availableCommission=max(0,refchar - SUM(payout.amount WHERE status in pending/completed)).
availableWallet=max(0,current balance).
requested=min(availableCommission,availableWallet).
Require requested>0 AND requested>=minimumPayout.
Require no other pending payout.
INSERT pending payout.
UPDATE clients SET balance=balance-:reserved WHERE client_id=:client.
INSERT client_report describing payout id and reservation; COMMIT.
```

Do not decrement `spent`: a payout reservation is not a service purchase/refund. Change display wallet availability so it does not subtract pending amounts a second time. Existing pending payouts must be reconciled/flagged as reserved before switching approval logic; Step 47 describes the migration guard.

- **Verification:** After a 10-unit payout request from 15-unit wallet, an order can spend at most 5. Zero payout is rejected even with zero minimum. Two simultaneous requests cannot reserve twice.

## Step 47 — File: `core/module/admin/payments.php`

**Imports and types:** `$conn`, payout rows, existing CSRF/role guards, outbox table, Step 46 reserve semantics.

**Action A — payouts:** Add/use an explicit `reserved_at` marker via the payout migration in Step 48. New requests have it set; old pending rows without it must be reconciled before approval. For reserved pending rows, approve only changes pending→completed and paid_at; **remove the current second wallet deduction**. Reject pending→rejected and refund the reservation once in the same transaction. Lock client first, then payout; re-read pending state before mutating. An already completed/rejected row is a no-op; approval on a legacy unreserved row returns `requires reconciliation` rather than silently double charging or inventing a reserve.

**Action B — deposits/manual adjustments:** Replace each post-commit `referralCommission(...)` call with outbox insertion **inside the successful external-deposit transaction**. Source ID is that actual payment row. Mark verified bank/gateway deposits payment_kind=`deposit`; intentional balance adjustment payment_kind=`adjustment`; bonus rows `bonus`. Do not award referrals for internal balance adjustments. Keep bank payment locking already present.

**Action C:** Never return raw PDO exception messages to the client; log the request/payment ID and return a fixed message. Keep all current limited-role checks.

- **Verification:** Request→approve deducts once (at request); request→reject restores once; duplicate/concurrent approve/reject yields exactly one final decision. Bank confirm duplicates still credit once. Manual adjustment creates no commission. A deposit creates exactly one outbox event.

## Step 48 — File: `core/module/admin/migrations/20261109_backend_payout_reservation_006.php` (new)

**Imports and types:** native `PDO`; `referral_payouts`; Step 03 registry.

**Action:** Add nullable `reserved_at DATETIME` and `reservation_released_at DATETIME` with column existence guards. Do not auto-deduct historical pending requests during the migration. Emit the count/ids of unreserved pending payouts for operator reconciliation, without exposing payment_details. New creation in Step 46 sets reserved_at=NOW; reject sets reservation_released_at in its transaction. A live rollout must reconcile old pending payouts before activating the new approval path.

- **Verification:** Existing pending requests are clearly unreserved; new requests are marked. No migration changes balances without an explicit reconciled reservation operation.

## Step 49 — File: `core/module/client/transferfunds.php`

**Imports and types:** existing `$conn`, `$client`, `$receiver`, CSRF/amount parsing; Step 21 money helpers.

**Current state — TRANSFER-01/02, P2:** Login/verification redirects lack exit, so execution can continue after a denial. Opposite-direction transfers lock sender first and receiver second, creating deadlocks. Fee policy is not checked here; edited invalid settings can generate a nonpositive recipient amount.

**Action:** Add `exit()` immediately after each authentication/SMS/email redirect in this module. Before starting a transfer, require scalar receiver/amount, fee in 0..100, sender != receiver, and `afterFees=round2(amount*(100-fee)/100)>0` using BCMath.

Replace sender-first locking with two SELECT FOR UPDATE statements in ascending client_id order; re-read both rows, require sender/receiver active, and check sender balance. Deduct original amount, credit afterFees, insert both payment rows and client_report rows in one transaction. Mark them transfer_out/transfer_in. Use before-balance values from locked rows, not the earlier page snapshot. Retry deadlock/lock-timeout at most twice with the same request key; add explicit request idempotency for transfer POST so client retries cannot send twice.

The controller publishes a cryptographically random 64-hex transferRequestKey via controllerData, validates it on POST, and stores its association in backend_request_keys with action_name=`transfer`. Rotate the session's next form key only after committed success; retries of an already used key still return its recorded result. A reused key with a different receiver/amount/fee snapshot returns conflict. Do not rely only on disabling the submit button.

- **Verification:** Two simultaneous A→B and B→A transfers either both commit with conserved sum minus fees or give a controlled retry error. Duplicate request key transfers once. Unverified/unauthenticated users cannot transfer by posting directly after a redirect.

## Step 50 — File: `core/module/client/api.php`

**Imports and types:** HTTP already loads `int/classes/smmapi.php` through `int/int.php`; native `SMMApi` response may be object or list; `$conn` LoggedPDO; existing neworder helpers; API key plaintext is supplied in POST.

**Current state — API-01, P1:** In action refill, `require_once __DIR__.'/cron/smmapi.php'` declares SMMApi and socialsmedia_api again. Direct reproduction fatals. **API-02, P1/P2:** Generated request key omits comments, expiry, delay and old_posts; different orders can return the same prior id. Completed-order fallback uses a ten-minute bucket and fails to look up the bucket row before another INSERT. **API-03, P2:** Array-shaped inputs can TypeError; some subscription integers/expiry/quantity steps are validated differently from the web route. API service listing still computes per-service client_price queries.

**Action A:** Delete the `require_once` for `cron/smmapi.php` in the refill action. Use the already loaded HTTP SMMApi. Immediately normalize its response:

```php
if (is_object($providerResponse)) {
    $providerResponse = get_object_vars($providerResponse);
}
```

Use the shared lock name `orders:refill:<order_id>`, matching the website path. Do not keep `api:refill:`. For an ambiguous provider reply, do not create a success row with missing provider ID or immediately resubmit.

**Action B:** Prefer explicit caller-supplied `idempotency_key` (1..128 visible ASCII characters), scoped to client/action, with payload hash conflict detection. Add the durable request-key table in Step 51. Use this exact flow:

```text
Build canonical associative payload in fixed key order:
service_id,package,normalized_link,provider_quantity,normalized comments array,
username,posts,old_posts,delay,min,max,parsed expiry,runs,interval.
payloadHash=sha256(JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE canonical JSON).
Provided idempotency_key:
  requestKey=sha256('api:add:'+clientId+':'+callerKey).
  Under client row lock, load key row.
  Existing payload_hash differs =>409/error idempotency_key_conflict; no debit.
  Existing order id => return that id, even if completed/canceled.
  Otherwise create order+debit+key association in the same transaction.
Absent key:
  Allocate random request key for this submission, not a permanent payload key.
  Apply the service's deny_duplicates policy separately under the client lock.
  Document that retry deduplication requires idempotency_key.
```

Remove both the bare payload-key reuse and ten-minute bucket fallback. No-key callers retain the ability to intentionally reorder identical content when deny_duplicates is off. Explicit-key callers retain stable retry results.

**Action C:** Before any cast/trim/date operation, require every used scalar request field is scalar; malformed arrays return JSON 400. Parse subscription expiry using the existing strict date helper and validate delay/posts/min/max/old_posts and qty_increment using the same predicates as neworderValidateInput. Do not silently convert invalid dates to epoch or accept negative/scientific numeric text. Package and unsupported drip-feed checks already exist; retain them. Populate provider_quantity in extras with `neworderProviderQuantity` so transformed quantities match website creation.

**Action D:** Replace `apiClientRate`'s float return contract with the shared decimal-string quote result, and remove abs()/max(0) price laundering in the accepted-order path. API subscription parents must save their creation billing-rate/provider-rate/base-currency snapshot in extras instead of `json_encode([])` so later delivery billing does not guess rates. Use the explicitly supplied caller key through `backend_request_keys`; keep legacy order_request_key uniqueness for stored orders.

**Action E:** In services listing, fetch the client's custom price map once, resolve level discount once, then calculate row rates with `neworderApplyClientDiscounts`; do not call client_price and query user_levels for each row. Reject a nonfinite/nonpositive payable service rate before an order; do not turn it positive with `abs($price)` or clamp a negative rate into a free paid order.

- **Verification:** Live fixture `/api/v2` refill no longer class-fatals. Different comments/expiry/delay/old_posts do not collide. Same explicit key+payload returns same id after completion; same key+different payload conflicts. Concurrent same key debits once. No-key intentional reorder creates a second order when duplicate prevention is off. qty_increment and malformed-input errors match web validation. Listing 500 services has a bounded query count independent of row count for discounts.

## Step 51 — File: `core/module/admin/migrations/20261109_backend_request_keys_007.php` (new)

**Imports and types:** native `PDO`; function migration; supports API add and transfer idempotency.

**Action:** Create a durable request registry, scoped by client and action, without changing the meaning of historical order_request_key values:

```sql
CREATE TABLE IF NOT EXISTS backend_request_keys (
 client_id INT NOT NULL,
 action_name VARCHAR(40) NOT NULL,
 request_key CHAR(64) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 result_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(client_id,action_name,request_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Insert result association in the same financial transaction. Do not periodically delete keys while clients can still retry an old financial request; retention must be an explicit API contract.

- **Verification:** A duplicate key in one client/action cannot map to two results; another client/action can use the same caller key. Rollback removes both incomplete request association and its attempted order/debit.

## Step 52 — File: `core/module/client/refill.php`

**Imports and types:** LoggedPDO with ATTR_EMULATE_PREPARES=false; numeric search builds `$params` and `$where`.

**Current state — REFILL-01, P1 for numeric search:** Broad numeric search builds `$idList` with named placeholders and uses the identical list in two IN clauses. Native prepares reject repeated named placeholders; the runtime HY093 behavior was reproduced.

**Action:** In the `filter==='all'` numeric-id branch, replace the single placeholder list with two distinct lists:

```php
$refillPlaceholders = [];
$orderPlaceholders = [];
foreach (array_values($ids) as $i => $id) {
    $rk = ':all_refill_' . $i;
    $ok = ':all_order_' . $i;
    $refillPlaceholders[] = $rk;
    $orderPlaceholders[] = $ok;
    $params[$rk] = (int) $id;
    $params[$ok] = (int) $id;
}
$where .= ' AND (refill_status.id IN (' . implode(',', $refillPlaceholders)
    . ') OR refill_status.order_id IN (' . implode(',', $orderPlaceholders) . '))';
```

- **Verification:** With native prepares, broad numeric searches for one and several IDs return only the current client's matching refill/order rows. Count and page query use the same bound values without HY093.

## Step 53 — File: `core/module/client/orders.php`

**Imports and types:** HTTP SMMApi currently returns an object; `ordersComputeRefillState`, existing CSRF/ownership checks.

**Current state — REFILL-02, P2:** Website and API use different advisory-lock names, so one can request a refill concurrently with the other. Website response handling assumes an object and does not reject an absent provider refill id. Calling ordersJsonResponse exits, so `finally` must not be the only explicit cleanup guarantee for future persistent connections.

**Action:** Keep website lock name `orders:refill:<id>` (API changes to match). Normalize object/array replies to array, then require no error, successful HTTP code, and a positive/nonempty scalar refill id before inserting a Pending row. Set the response data inside try, release lock in finally, then call ordersJsonResponse after finally. Re-read order eligibility inside the lock as well as the last refill. Failed or ambiguous provider results cannot create a successful refill entry.

- **Verification:** Simultaneous web/API refill triggers at most one provider request and one local row. Missing-id/provider-error fixture returns failure. Ownership, expired refill window, and 24-hour cooldown are still enforced.

## Step 54 — File: `int/classes/smmapi.php`

**Imports and types:** cURL, `stdClass`; HTTP/client/admin callers use object properties, so preserve the existing public return shape. NET-01, P1/P2.

**Current state:** TLS peer/host checks are disabled and redirects are followed while sending provider credentials. On transport error, curl_error is read after curl_close. Some decoded list responses lose HTTP metadata.

**Action:** In SMMApi::action replace these options:

```php
CURLOPT_SSL_VERIFYPEER => true,
CURLOPT_SSL_VERIFYHOST => 2,
CURLOPT_FOLLOWLOCATION => false,
CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
```

Permit HTTP only for an explicitly enabled localhost test fixture in APP_ENV=development; never permit file/gopher or follow redirects. Validate provider URL scheme/host when configured, and block private/loopback/link-local destinations outside that localhost fixture to prevent provider-test SSRF. Set both 5-second connection and 12-second total timeout. Capture `$curlError=curl_error($ch)` before closing; include it only in safe internal diagnostics. An empty/malformed JSON reply is an explicit protocol error, not a successful empty catalog.

Apply equivalent timeout/TLS/HTTP-status/error capture to socialsmedia_api::query **in this same file** while retaining its expected shape. Authentication keys must not appear in error bodies, redirected requests, or logs. For DNS-based internal-address protection, resolve/validate all returned addresses and pin the chosen validated address with CURLOPT_RESOLVE for the request so the connection cannot resolve to a different private address.

- **Verification:** Invalid/self-signed certificate fails; 302 to a second host is not followed; timeout captures its error before close; malformed JSON gives an error. HTTPS provider fixture response shapes remain compatible with existing HTTP consumers.

## Step 55 — File: `core/module/client/cron/smmapi.php`

**Imports and types:** cURL; this standalone worker version returns arrays and must not be loaded into HTTP routes.

**Action:** Apply the exact TLS/redirect/protocol/timeouts/error-capture changes of Step 54 to this file's own SMMApi and socialsmedia_api classes. Preserve array return types. Return explicit `error` and `_http_code` for invalid JSON; do not convert invalid JSON into an ordinary empty array. Honor the same localhost-only test override.

- **Verification:** Cron-specific transport fixture covers timeout, TLS failure, 302, malformed JSON, 429 and successful array. Loading this worker adapter is confined to standalone cron processes; API refill does not require it.

## Step 56 — File: `core/module/client/cron/api_orders.php`

**Imports and types:** cron SMMApi arrays; native PDO; CronLock; order_detail is text, order_status is the existing enum. QUEUE-01/02, P1.

**Current state:** A timeout is often marked submission_uncertain, but a crash after provider acceptance and before persistence leaves cronprocessing, which stale recovery auto-retries. The catch branch also requeues on DB persistence errors even after an accepted provider id. A 200 malformed reply with no order id can become cronpending and strand at last_error=3 without refund or review.

**Action:** After validation/currency conversion and immediately before the provider add call, durably mark the claim as dispatched-unknown:

```php
$markSent = $conn->prepare(
    "UPDATE orders SET order_detail='submission_uncertain',last_check=NOW()
     WHERE order_id=:id AND order_detail='cronprocessing'
       AND (api_orderid IS NULL OR api_orderid='' OR api_orderid='0')"
);
$markSent->execute(['id' => (int) $order['order_id']]);
if ($markSent->rowCount() !== 1) {
    continue;
}
```

This statement commits before network I/O. The only stale cronprocessing rows recovered automatically are now pre-dispatch work. On accepted provider ID, persist it and remove the uncertain marker transactionally. On explicit not-accepted rejection or 429, use the appropriate retry/backoff path; only those known not-accepted outcomes can be retried or refunded. On timeout, malformed reply, ambiguous 5xx, or crash, leave submission_uncertain for reconciliation.

Replace the catch block beginning `// Retry logic: increment last_error` with:

```text
Rollback open transaction.
If network dispatch had not begun: requeue the pre-dispatch claim with bounded retry.
Else if a validated provider id exists:
  best-effort persist that id, state='provider_created_local_failed'; never add again.
Else keep submission_uncertain and store a safe error; never auto-refund/requeue.
If persistence itself fails: log order id + provider id in a restricted reconciliation
  event and exit nonzero; do not overwrite with cronpending.
```

Track dispatchStarted as a separate boolean, set only after the markSent statement succeeds. Any order at a retry limit must enter a visible terminal/reconciliation state; do not leave it filtered out forever. Require a valid nonzero scalar provider id for success. Keep the existing distinct debit/refund placeholders.

**Action D:** Import `__DIR__.'/../../../lib/backend_runtime.php'`; replace this file's query-key guard with `backendRequireCron($main_config)` and call `backendConfigureDatabase($conn)` immediately after connection. Authenticate before the HEAD response. Replace the final informational-only completion with a terminal result using actual processed/failed counts.

- **Verification:** Kill after provider acceptance before local save: next tick makes no second add call. Simulate save failure after success: captured provider id remains recoverable and no resubmit occurs. 429 retries at its due time. Malformed HTTP 200 is uncertain, not free refund/retry. Explicit rejection can reach one locked refund.

## Step 57 — File: `core/module/client/cron/api_subscriptions.php`

**Imports and types:** native PDO, cron SMMApi arrays; active parent subscription; QUEUE-03, P1.

**Action:** Apply the same durable pre-network uncertain marker and dispatchStarted/result-id logic from Step 56 **to this file's subscription add path**. Its current stale cronprocessing→cronpending recovery must not recover work after the send marker. Replace the current “failure keeps active and cronpending” branch so only explicit not-accepted responses retry. Malformed/timeout/5xx is uncertain. A known provider ID that failed local persistence is never submitted again.

For the disabled-service bulk guard, do not merely set local canceled on a subscription already running at the provider. Record a provider-cancellation task first and retain a visible cancellation-pending state in order_detail; reconcile its delivery/cost until the provider confirms cancellation. No unknown order_status enum values are added.

**Action:** Use backendRequireCron on the config array and backendConfigureDatabase on this file's PDO before HEAD/ACK/queries; output a terminal structured work result.

- **Verification:** Crash/timeout fixtures create at most one remote subscription. Disabled service with a live remote subscription creates a cancellation task and remains observable. A paused row is never automatically changed to active by retry handling.

## Step 58 — File: `core/module/client/cron/dripfeed.php`

**Imports and types:** `$pdo`, parent/child orders, cron adapter; Step 21 money helpers; Step 56 uncertainty rule. DRIP-01/02/03, P1.

**Current state:** The single-table update increments delivery before evaluating delivery+1, so two planned runs complete after one. The failure update has the same double-increment threshold. Ambiguous send failures are retried/refunded as though definitely rejected. Child insertion occurs after network I/O and races admin cancellation. Failure refunds leave parent order_charge unchanged.

**Action A:** Replace `$incDelivery` SQL with:

```sql
UPDATE orders
SET dripfeed_status=CASE WHEN dripfeed_delivery+1>=dripfeed_runs
                        THEN 'completed' ELSE dripfeed_status END,
    dripfeed_delivery=dripfeed_delivery+1,last_error=0,order_error='-'
WHERE order_id=:id AND dripfeed_status='active' AND dripfeed_delivery<dripfeed_runs
```

In the failure UPDATE, evaluate cancellation CASE **before** incrementing last_error:

```sql
UPDATE orders
SET dripfeed_status=CASE WHEN last_error+1>=3 THEN 'canceled' ELSE dripfeed_status END,
    last_error=last_error+1,order_error=:error,last_check=NOW()
WHERE order_id=:id AND dripfeed_status='active'
```

**Action B:** Stop sending directly before a child record exists. Under parent row lock, create the next uniquely keyed child with order_request_key=`sha256('dripfeed:'+parentId+':'+runNumber)`, the correct per-run charge, parent provider/id/extras snapshot, and order_detail=cronpending. Increment parent delivery only as “run durably queued”; then commit. Let the normal API queue worker perform the add using Step 56. This makes child creation and parent advancement atomic and prevents another add after a persistence failure. Unique run keys prevent duplicate children on a crashed tick. Copy normalized URL/provider_quantity; do not replace extras with an empty string.

**Action C:** Cancellation refunds only never-queued runs plus any independently refundable queued child amount, each with a unique financial event key. For the parent reservation, refund=max(0,totalPrepaid-sum(child allocated charges)-priorParentRefunds). For equal splits use scale-8 division and allocate rounding residue to the final run so child charges sum exactly to totalPrepaid. Reduce parent remaining order_charge by the refund in the same transaction. An uncertain child cannot be automatically treated as rejected/refundable.

**Action D:** Use `backendRequireCron($config)` before HEAD/ACK and `backendConfigureDatabase($pdo)` after connecting. Finish with a terminal structured work result. Parent refund event idempotency uses `backend_request_keys` with action_name='dripfeed_refund' and request_key=sha256(parentId+':cancel'), plus the parent row lock; no unspecified event table is assumed.

- **Verification:** Plans with 1/2/3 runs queue exactly that many children. Two-run plan remains active after first and completes after second. Rejection cancels on failure three, not two. Stop after first queued run refunds exactly never-queued allocation; duplicate stop adds no refund. Process crash creates no duplicate child/provider add.

## Step 59 — File: `core/module/admin/dripfeeds.php`

**Imports and types:** `$conn`, existing POST/CSRF checks, parent/child orders; Step 58 reservation accounting.

**Action:** In cancel/complete handlers, re-read the parent under FOR UPDATE and calculate refund from the currently queued child allocations and prior refund state, not an earlier list-row delivery count. Queue creation and cancellation both acquire the same parent-row lock. After one cancellation refund, update parent status/remaining charge atomically. Never refund an uncertain child automatically. Keep the current POST/CSRF and role requirements already added by earlier work.

- **Verification:** Admin cancel racing the next cron tick produces either one queued child and smaller refund or no child and larger refund; total retained charge+refund equals original prepaid. Repeating cancel and running auto-cancel cannot refund twice.

## Step 60 — File: `tests/backend/static_contract_test.php`

**Imports and types:** existing local src()/check() helpers; static tests are supplemental only.

**Current state — TEST-01, P2:** The sole failed baseline check uses a literal count of 21 lock calls and becomes stale when handlers move to shared completion.

**Action:** Delete only the `substr_count(...paymentLockPending...) >= 21` assertion. Replace it with explicit route registry assertions for the supported/retired callbacks and an assertion that the supported settlement dispatcher calls the shared helper. Keep useful existing static checks, but do not present them as callback behavior tests. Behavioral tests in Steps 79–82 are the actual settlement release gate.

- **Verification:** Static suite passes for the intended registry and fails if an uncertified callback is re-enabled. Removing all row locking from the shared helper must still fail the behavioral duplicate-settlement test; passing this static suite alone is insufficient.

## Step 61 — File: `core/module/admin/migrations/20261109_backend_subscription_due_008.php` (new)

**Imports and types:** native `PDO`; function migration; unique provider-delivery identity.

**Action:** Create a durable record for an already delivered but uncollected subscription charge:

```sql
CREATE TABLE IF NOT EXISTS subscription_amounts_due (
 parent_order_id INT NOT NULL,
 provider_child_id VARCHAR(191) NOT NULL,
 child_order_id INT NOT NULL,
 client_id INT NOT NULL,
 amount_due DECIMAL(20,8) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 status ENUM('unpaid','paid','waived') NOT NULL DEFAULT 'unpaid',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 paid_at DATETIME NULL,
 PRIMARY KEY(parent_order_id,provider_child_id),
 KEY idx_subscription_due_client(client_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Add guarded `orders.unpaid_amount DECIMAL(20,8) NOT NULL DEFAULT 0`. Do not silently backfill historical free-delivery rows with guessed amounts; list candidates for reconciliation. Register this function migration before releasing Step 63.

- **Verification:** Same remote child cannot create two receivables. The due record and child row are inserted/rolled back together. Existing wallet balances do not change during schema installation.

## Step 62 — File: `core/module/client/cron/local_auto_orders.php`

**Imports and types:** native PDO, `$sub`, `$freshBal`, `$limit_old/$limit_new`, subscription logs, existing neworder pricing helpers; common runtime Step 68.

**Current state — SUB-01/02/03, P1/P2:** Completion explicitly treats a shortage of historical posts as a reason to finish even when requested future posts are still missing. Pricing omits the client's general coustm_rate and floors every small charge to 0.01. Debit-account limits are not honored. A pause during scraping can still allow the current stale tick to charge a child.

**Action A:** Find:

```php
if ($old_requirement_met && ($new_requirement_met || $profile_exhausted))
```

Replace the condition with:

```php
if ($old_requirement_met && $new_requirement_met)
```

Keep the old-post shortage rule only for the old-post requirement. A temporary scrape failure/empty list is not proof of historical exhaustion; require an explicit successful/exhausted scrape marker before waiving unavailable old posts.

**Action B:** Replace hand-written custom-price/level-discount math and the 0.01 floor with the existing `neworderApplyClientDiscounts` + `neworderCalculateCharge` flow, using the fresh client row's coustm_rate/spent. Preserve scale-8 tiny charges. Reject negative/nonfinite/missing rates; do not invent a minimum debit that the displayed quote did not contain. Lock the client and parent before inserting each child, re-read subscriptions_status=`active`, recheck expiry/limits and duplicate post log, then debit and insert atomically. Honor `balance_type=1` using `balance-charge >= -debit_limit`; prepaid accounts require `balance>=charge`.

**Action C:** Replace this file's direct config/PDO/timezone setup with common runtime functions in Step 68. Retain the existing corrected `$sub['balance']=$freshBal['balance']-$charge` assignment; do not reintroduce the old undefined `$newBal` bug.

- **Verification:** Subscription old_posts=5/posts=3 on a profile with only 2 old posts stays active after those 2 and delivers 3 later new posts before completion. Empty/error scrape does not complete it. A 10% client discount then 20% level discount produces baseRate*0.9*0.8. A valid 0.0001 charge stays 0.0001. Pause during scrape prevents the next local debit/child.

## Step 63 — File: `core/module/client/cron/check_subs_status.php`

**Imports and types:** native PDO; provider child data; Step 61 receivables; decimal helpers and existing pricing helpers; common runtime Step 68.

**Current state — SUB-04, P1:** On insufficient balance, the code sets `$user_charge=0.0`, records the child as delivered, and advances logs. The intended charge is lost permanently. Parent status `limit` alerts someone but does not preserve a collectible amount. Quantity is inferred from current provider rate instead of an authoritative quantity, which can misbill after rate changes.

**Action:** Keep intendedCharge immutable. Derive quantity from the verified provider child quantity when supplied. If absent, derive only from the subscription's saved creation-time provider-rate snapshot; never from today's catalog rate. If neither exists, put the child in reconciliation without inventing a quantity.

Inside the existing child-insertion transaction:

```text
Lock parent and client; recheck parent state and existing remote child id.
Calculate intendedCharge at the contractually chosen subscription price policy.
If fresh balance/debit limit covers it: debit intendedCharge, insert billed child.
Else:
  insert delivered child with order_charge=intendedCharge and unpaid_amount=intendedCharge;
  INSERT subscription_amounts_due with the same remote child identity;
  set parent subscriptions_status='limit'; queue provider pause/cancel task if supported;
  insert a report naming the unpaid amount; do not zero intendedCharge.
In either case insert post log and child atomically, then commit.
```

For prices, use the same custom/general/level discount order as the local subscription path. Clearly choose/store price-at-delivery vs price-at-creation in the parent snapshot; default this plan to the parent creation snapshot for predictable billing. Existing parents lacking it need reconciliation before automatic rate inference. Do not reactivate a manually paused or limited parent from a stale provider-active reply. Use conditional updates under lock, with terminal states preserved.

**Action:** Import backend_runtime, authenticate using this file's loaded configuration before HEAD/ACK, configure its PDO session, and finish with terminal actual work counts.

- **Verification:** Delivered child worth 3 with wallet 1 records due=3, one child, one post, parent=limit, and no unauthorized debit. A later collection pays once and clears child.unpaid_amount. Repeated polling does not lose the due amount or create duplicates. Provider price changes do not alter inferred historical quantity.

## Step 64 — File: `core/module/client/cron/site_orders.php`

**Imports and types:** native PDO, cron adapter; Step 21 moneyRefund; order_api/api_serviceid snapshots.

**Current state — ORDER-01/02, P1:** Cancellation/partial recheck status under lock, but use old charge/quantity from before the provider request. Completed/in-progress branches write unconditionally and can resurrect an admin-canceled order or restore an already refunded charge. The query requires a service row, so active historical orphans are never polled.

**Action:** Change service JOIN to LEFT JOIN and use `o.order_api` for provider association; status polling does not require a live catalog entry. Add `o.api_orderid<>'0'` to the existing nonempty check. Under the transaction lock select the fresh `order_status,order_charge,order_quantity,client_id,order_completed_at`, then make every transition conditional on current nonterminal status.

For partial, use `moneyRefund(freshCharge,freshQuantity,clampedRemains)` and reduce order_charge by exactly that refund. For canceled, refund the fresh remaining refundable charge, set charge/cost to zero, and record the financial event. For completed/progress, use a guarded UPDATE with `AND order_status IN ('pending','processing','inprogress')`; do not rewrite order_charge from the stale provider-request snapshot. Keep existing remains clamping. Insert one client_report row in each money mutation transaction.

**Action:** Add common runtime auth/DB configuration from Step 68; emit a terminal result after actual work instead of only the early OK.

- **Verification:** Race provider-completed reply against admin cancel: the order stays canceled and no refunded charge reappears. Repeat provider partial/cancel: total refund never exceeds original charge. An order whose service was deleted but provider/order IDs remain can still reach terminal status.

## Step 65 — File: `core/module/client/cron/site_subscriptions.php`

**Imports and types:** native PDO, cron adapter; subscription parent row; shared runtime.

**Current state — SUB-05, P1/P2:** Cancellation credits stale order_charge without locking/rechecking the parent or zeroing the refunded amount. A stale tick can race a manual cancellation/status change. Active-only query excludes paused subscriptions while the upstream subscription may still run.

**Action:** Wrap cancellation in a transaction that locks the current parent, requires an eligible nonterminal subscription state, reads its fresh refundable charge, refunds exactly once, zeroes that amount, writes the terminal status and report, then commits. All nonfinancial status updates use conditional expected-state checks so an admin-paused/canceled row is not overwritten by a stale provider-active result. Continue monitoring upstream state for locally paused remote subscriptions; local polling pause must not be presented as upstream pause. Use Step 68 bootstrap/timebase/result output.

- **Verification:** Manual/cron simultaneous cancellation makes one credit; repeated tick makes zero additional credit. A provider-active reply cannot undo local terminal state. Paused remote subscription costs/deliveries remain observable until upstream pause/cancel is verified.

## Step 66 — File: `core/module/admin/settings.php`

**Imports and types:** existing role/CSRF guards and currencyRebase; runtime/extension preflight and current module switches.

**Action A:** In the existing general-settings transaction, reject a base currency change unless a maintenance deployment has stopped workers and drained purchasing requests. Do not invoke the incomplete online rebase as an ordinary settings save. Surface the affected queued/payment records as a concrete readiness result for the maintenance operation in Step 42.

**Action B:** Enabling child-panel sales must require extension_loaded('sodium'), a valid 32-byte decoded credential key, and installed child-panel schema. Enabling a gateway must require its verified protocol/SDK/snapshot-schema fixture record, not only nonempty credentials. Reject transfer fees outside 0..100 and referral bonus outside 0..100 at save time; keep defensive validation in money paths too.

**Action C:** Preserve existing general/currency settings contracts; do not silently coerce an invalid money setting into zero or accept arrays as setting strings.

- **Verification:** Currency change during active operation is rejected with no partial data conversion; ordinary logo/name/settings saves still work. Missing sodium/key cannot enable a broken purchase flow. Invalid percentage settings produce a validation error, not a saved exploitable value.

## Step 67 — File: `core/module/client/cron/cron_lock.php`

**Imports and types:** native flock file handle; no process killing is required. LOCK-01, P1/P2.

**Current state:** The earlier live-holder-killing bug is fixed, but release unlocks/closes then unlinks the lock path. Another worker can open the old inode between these operations; after unlink a third can create a new file and acquire a second independent lock.

**Action:** Replace release() with:

```php
public function release(): void
{
    if (is_resource($this->fp)) {
        flock($this->fp, LOCK_UN);
        fclose($this->fp);
    }
    $this->fp = null;
}
```

Keep lock files persistent; do not unlink them during ordinary release, shutdown, or cron-manager cleanup. On acquire, flock is authoritative; PID metadata is diagnostic only. Lock-open failure must produce a distinguishable infrastructure error to the caller rather than a successful “already running” result. No stale timeout may kill a live holder.

- **Verification:** Run three contending worker processes for repeated acquire/release cycles; maximum simultaneous critical sections=1 on Windows and deployment OS. Hold a lock beyond five minutes: another worker must not kill or overlap it. Unwritable directory reports infrastructure failure, not healthy skipped work.

## Step 68 — File: `core/lib/backend_runtime.php` (new)

**Imports and types:** native `PDO`, compatible LoggedPDO object, DateTimeZone, config array. Central helper only; callers each have their own file step.

**Action:** Add these functions and exact behavior:

```php
<?php
declare(strict_types=1);

function backendConfigureDatabase($conn): void
{
    $timezone = (string) getenv('APP_TIMEZONE');
    if (!in_array($timezone, timezone_identifiers_list(), true)) {
        throw new RuntimeException('APP_TIMEZONE is required.');
    }
    date_default_timezone_set($timezone);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $conn->exec('SET time_zone = ' . $conn->quote(date('P')));
}

function backendRequireCron(array $config): void
{
    if (PHP_SAPI === 'cli') return;
    $authorization = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $expected = (string) ($config['cron_secret_key'] ?? '');
    $received = '';
    if (preg_match('/\ABearer ([^\s]+)\z/i', $authorization, $match) === 1) {
        $received = $match[1];
    }
    if ($expected === '' || $received === '' || !hash_equals($expected, $received)) {
        http_response_code(401);
        exit('Unauthorized');
    }
}

function backendCronResult(bool $ok, int $processed, int $failed = 0): void
{
    if (PHP_SAPI !== 'cli') header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $ok ? 'ok' : 'error',
        'processed' => $processed, 'failed' => $failed]) . PHP_EOL;
    exit($ok ? 0 : 1);
}
```

Numeric-offset DB sessions follow APP_TIMEZONE for the current job; scheduled storage follows the same configured timebase. Prefer APP_TIMEZONE=Asia/Kuala_Lumpur for this installation. This plan does not silently convert existing naive timestamps to UTC.

- **Verification:** CLI works without putting a secret in argv or a file. HTTP query key alone fails; correct bearer succeeds; wrong/missing bearer fails. Two PDO connections with different host timezones use the configured application offset. Result failure exits nonzero.

## Step 69 — File: `core/module/client/cron/cron_manager.php`

**Imports and types:** proc_open command-array, proc_get_status, file descriptors; CRON_JOBS registry; shared runtime result. CRON-01/02, P1/P2.

**Current state:** The I/O deadlock/timeout work is already present, but the manager writes a PHP prepend file containing the cron secret. It polls process state but does not save the exit code from the first terminated state; proc_close can return -1 after polling. JSON status can override a nonzero exit, nonempty harmless stderr is not classified, and early OK can still hide partial failure.

**Action A:** For HTTP manager access, call backendRequireCron($mainConfig) before any dashboard/status output; CLI is the normal execution path. Remove `$injectFile` creation, auto_prepend_file, and its cleanup. After worker authentication has moved to Step 68, spawn CLI workers with `proc_open([PHP_BINARY,$filePath],...,cwd=projectRoot,env=null)`; inherited environment supplies DB settings. No shell command string and no secret file are needed. Add referral_outbox.php, subscription_amounts_due.php and notification_outbox.php to CRON_JOBS after their schema/helper dependencies exist.

**Action B:** Replace the polling/exit collection portion with:

```php
$observedExit = null;
$deadline = microtime(true) + $timeout;
do {
    $processStatus = proc_get_status($process);
    if (!$processStatus['running']) {
        if ($processStatus['exitcode'] >= 0) $observedExit = $processStatus['exitcode'];
        break;
    }
    if (microtime(true) >= $deadline) break;
    usleep(100000);
} while (true);
if ($processStatus['running']) {
    // Terminate the spawned process and its owned children; report timeout failure.
    // Windows: taskkill /PID <processStatus.pid> /T /F via command-array proc_open.
    // POSIX: launch this owned job in a new setsid session, then signal that owned
    // process group; validate setsid/posix_kill availability in deployment preflight.
    // Never target a PID loaded from a stale lock file.
}
$closedExit = proc_close($process);
$exitCode = $observedExit ?? $closedExit;
```

Keep stdout/stderr redirected to files, not potentially blocking unread pipes. Bound collected output (e.g. last 64 KiB) so an error storm does not exhaust manager memory. Always clean up those per-invocation output files in finally.

**Action C:** Parse the final nonempty stdout line as terminal JSON for migrated workers. Success requires exitCode=0 **and** final.status=`ok`; an earlier OK or JSON ok+exit1 is failure. A skipped busy lock is a distinct non-error status, not a completed work count. Store last_attempt, last_success, failed count, and timeout outcome separately. Never record last_success for an infrastructure error. Require release acceptance on both Windows and the production OS.

- **Verification:** Child matrix: empty exit0, JSON ok exit0, JSON ok exit1, fatal, timeout, huge stderr, harmless stderr, lock-busy. Expected results are respectively protocol-failure, success, failure, failure, failure, failure/explicit error, success only with terminal ok, and busy. No prepend file containing cron secrets is created.

## Step 70 — File: `core/module/client/cron/expire_payments.php`

**Imports and types:** LoggedPDO, shared runtime, current configured expiry; Step 23 late settlement semantics.

**Current state:** Expiry still assigns delivery=2 even though no credit was made. The current shared completion treats that as duplicate; Step 23 fixes it. Candidate snapshot is limited to 5,000 but UPDATE can expire more rows than are logged.

**Action:** Add common bootstrap/DB configuration; authenticate before HEAD/ACK/work. Use a bounded transaction batch: select at most 500 candidate payment IDs FOR UPDATE, update exactly those IDs while still pending, insert matching audit events, commit. Keep status=4 as expired and no wallet mutation; delivery=2 remains compatible only because status=3 is now the sole completed-credit marker. Do not claim expiry cancels an already-created gateway bill unless an authenticated gateway cancel operation succeeds.

- **Verification:** 700 candidates are processed/logged in bounded batches with no unlogged UPDATE spillover. Concurrent genuine completion wins either before or after expiry and still credits once. Expiry never changes wallet balance.

## Step 71 — File: `core/module/client/cron/log_prune.php`

**Imports and types:** shared runtime, proc_open or direct log-rotation library, PDO; current retention SQL.

**Current state — CRON-03, P2:** Any nonempty shell output is treated as successful rotation regardless of process exit. DB-pruning catch writes to stderr and still prints OK/exits zero. STDERR is not guaranteed in the web SAPI error branch.

**Action:** Use an exit-code-aware child call for the existing rotation script, or extract/call its rotation function in-process; choose the exit-code-aware call to avoid changing a second file here. Authenticate with backendRequireCron. Capture stdout/stderr and exit code; nonzero means failure even if there is output. Track DB prune failure in `$failed`, log it via error_log for any SAPI, and return terminal backendCronResult(false,...). Keep its existing date/row-count batching and do not OPTIMIZE automatically.

- **Verification:** Rotation child prints an error and exits1: manager records failure. DB permission denied during pruning: failure, not OK. Retention deletes only expired alert rows in bounded batches, never financial audit records.

## Step 72 — File: `core/module/admin/services.php`

**Imports and types:** existing service/category administration, role/CSRF guards, scheduled_orders queue.

**Current state — DATA-02, P2:** Existing order-reference soft-disable behavior is already present; do not replace it with hard deletion. Its reference guard also needs scheduled reservations and active subscription relationships so future work is not orphaned by a catalog edit.

**Action:** In both single and bulk delete reference checks, include EXISTS on scheduled_orders for this service and any subscription parent/child references. Referenced services are soft-disabled; preserve provider/id/price snapshots needed by existing work. Validate positive finite prices and bounded min/max/increment on create, edit, import and bulk price changes in this file; do not let only the create form enforce them. Existing zero/extreme-price rows enter an audit report, not an automatic repricing job. Category deletion must not delete referenced services indirectly.

- **Verification:** Delete a service with one scheduled reservation and no ordinary orders: it is disabled, not removed. Historical and queued work remains resolvable. Negative/NaN/exponential out-of-range prices cannot be saved through an alternate bulk/import branch.

## Step 73 — File: `core/lib/child_panels_page.php`

**Imports and types:** sodium extension, configured base64 credential key, native RuntimeException. CHILD-01, P1 for enabled purchases on this runtime.

**Current state:** This PHP runtime lacks sodium. Direct credential encryption throws an undefined-constant Error, and the test suite skips encryption while exiting zero.

**Action:** At the start of childPanelsCredentialKey add:

```php
if (!extension_loaded('sodium') || !function_exists('sodium_crypto_secretbox')) {
    throw new RuntimeException('Child-panel credential encryption is unavailable.');
}
```

In childPanelsEncryptCredential, call childPanelsCredentialKey() **before** reading any SODIUM_* constant; save the result in `$key` and pass it to secretbox. Do the same at the beginning of decrypt. Keep authenticated encryption; do not add plaintext/OpenSSL fallback to suppress the failure. Enable sodium in the actual PHP installation and validate the environment key during deployment.

- **Verification:** Missing extension/key yields a controlled unavailable error before debit. With sodium enabled, encrypt/decrypt round-trips; tampering and wrong key fail; stored credentials never contain plaintext. The release suite must fail if these tests are skipped while panel_selling=2.

## Step 74 — File: `core/module/client/child-panels.php`

**Imports and types:** childPanelsCredentialKey and existing purchase transaction/CSRF/request key.

**Action:** Run credential-encryption preflight before accepting a payable purchase. Catch RuntimeException and render a configuration-unavailable message while logging the missing extension/key category, without key/password. Keep debit, insert and request-key uniqueness in one transaction. Do not convert a missing configured price to a free panel; require price>0 unless an explicit free-panel policy is introduced and tested.

- **Verification:** Enabled child-panel feature on the current no-sodium runtime causes no debit/insert and returns a controlled message. After enabling sodium and a valid key, same fixture succeeds once and duplicate request does not debit twice.

## Step 75 — File: `index.php`

**Imports and types:** pre-bootstrap uploads handler uses only path/file APIs; user auth is unavailable there. UPLOAD-01, P1/privacy; source-confirmed, HTTP exposure not exercised because server was stopped.

**Current state:** The early public uploads branch serves any raster file under uploads, including `uploads/tickets`, before authorization. That conflicts with authenticated ticket download handling. It also trusts raw X-Forwarded-Proto for HSTS before the trusted-proxy helper runs.

**Action A:** Replace the original `$uploadPath = __DIR__ . "/uploads/" . ltrim($uploadRel, "/");` assignment with this block, after `$uploadRel` normalization and the extension allowlist. Do not retain a later assignment that would overwrite the canonical path:

```php
$publicUploadRoot = realpath(__DIR__ . '/uploads/builder');
$uploadPath = realpath(__DIR__ . '/uploads/' . ltrim($uploadRel, '/'));
$publicPrefix = $publicUploadRoot === false ? '' : $publicUploadRoot . DIRECTORY_SEPARATOR;
$pathMatchesPublicPrefix = $uploadPath !== false && $publicPrefix !== ''
    && (PHP_OS_FAMILY === 'Windows'
        ? strncasecmp($uploadPath, $publicPrefix, strlen($publicPrefix)) === 0
        : strncmp($uploadPath, $publicPrefix, strlen($publicPrefix)) === 0);
if (!str_starts_with($uploadRel, 'builder/') || !$pathMatchesPublicPrefix) {
    http_response_code(404);
    exit();
}
```

Keep the raster extension allowlist and nosniff; do not add tickets or bank receipts to the public prefix. Private files are served only by their authenticated download routes; those routes are separate from this public branch.

**Action B:** Emit HSTS only after the existing trusted-proxy-aware HTTPS determination is available; remove the early untrusted forwarded-proto check. Preserve current builder preview byte-exact behavior.

- **Verification:** Public builder image returns200; direct ticket/receipt image path returns404 without cookies; authenticated owner download still works. Encoded traversal/backslash/symlink escape fails. Spoofed forwarded-proto from an untrusted peer does not influence security state.

## Step 76 — File: `dev_router.php`

**Imports and types:** realpath/path APIs; PHP built-in server router only.

**Current state — UPLOAD-01/DEV-01, P2:** Development router explicitly allows any static-looking uploads file. Assets are served from concatenated paths before canonical containment checks, so traversal can reach unintended static-looking files. Its behavior differs from the production public-root controller.

**Action:** Allow public uploads only from `/uploads/builder/`; reject `/uploads/tickets/` and receipt folders before the static-file exception. For both assets roots, resolve realpath and require the final path begins with the selected asset root plus directory separator before readfile. Deny backups/artifacts/state/dotfiles regardless of static extension. Prefer routing public uploads through index.php so there is one authoritative public-prefix policy.

- **Verification:** Same upload privacy fixture passes under built-in server and production public-root routing. `/assets/../...` and percent-encoded variants cannot return a file outside the asset roots. Existing JS/fonts load.

## Step 77 — File: `core/lib/debug.php`

**Imports and types:** Logger class methods and request id; native Throwable. OBS-01/02, P2.

**Current state:** Uncaught exception handler logs but does not set HTTP500/output a controlled error or exit nonzero for CLI. Request URI is recorded verbatim, bypassing the context masker; reset/verification paths and query secrets can leak. Exact-key masking misses named compound fields such as csrf_token and stripe_secret_key.

**Action A:** Replace handleException body with logging plus explicit terminal response:

```text
Log exception internally with request id, safe class/code/file/line.
CLI: fwrite(STDERR,'Backend failure; request '+requestId+newline); exit(1).
HTTP: if headers not sent, set500 and Cache-Control:no-store.
For API/AJAX route, emit JSON {error:'Internal server error',request_id:id}.
Otherwise emit a fixed generic HTML/text error with request id.
Exit; never output trace, SQL, credentials, or exception message to the client.
```

Log ERROR/FATAL even when verbose debug is disabled; do not globally disable operational error visibility. Register the exception/shutdown handlers independently of the current `if (enabled)` block, and have shouldLog return true for ERROR/FATAL even when verbose logging is disabled. Keep production display_errors off and error_reporting(E_ALL) so warnings/errors can be recorded without being displayed.

**Action B:** Redact URI query parameters matching token/key/password/secret/signature/auth/code before storing entry.uri. Replace resetpassword/verify path-token segments with `[redacted]`. Apply case-insensitive key matching to compound sensitive field names in context. Do not log a raw API URL containing credentials as an ordinary safe string.

- **Verification:** Uncaught HTTP exception yields500 with request id; CLI yields exit1; APP_DEBUG=false still records safe operational errors. Synthetic reset token/cron key/stripe_secret_key/csrf_token are absent from logs. No exception trace is exposed to client.

## Step 78 — File: `tests/payment_handlers/handler_audit_test.php`

**Imports and types:** existing assertion counters; route registry; no live gateway calls.

**Current state — TEST-02, P2:** Baseline returns success with zero passing and zero failing assertions. Signature substring searches across the whole callback file do not prove that each route verifies its own payload.

**Action:** Replace inventory-only checks with explicit assertions: certified initiator exists; its literal SDK includes resolve; certified callback fixture is registered; uncertified route cannot settle; shared settlement has amount/currency/object checks. At the end enforce `if ($passed === 0) { fail('No assertions executed'); }`. Do not award a pass simply because the word hash occurs elsewhere in payment.php. Keep external sandbox certification distinct from local fixture results.

- **Verification:** Suite executes nonzero assertions. Breaking Stripe loader path or removing Billplz fixture causes failure. No assertions/empty handler set is failure. This source audit does not replace Steps 79–82.

## Step 79 — File: `tests/backend/payment_settlement_test.php` (new)

**Imports and types:** guarded bootstrap Step 01, real payment_flow/money helpers, synthetic gateway callback signers, fixture DB; no real payment API.

**Action:** Create behavioral tests with this exact case matrix. Use decimal-string assertions against DB rows; checking a returned success string alone is not sufficient.

| Fixture/action | Required persisted result |
| --- | --- |
| Initial wallet 5; requested credit 10; quoted bonus1; valid MYR10 callback | Wallet16, one deposit10, one bonus1, one outbox job |
| Repeat identical callback 20 times | Wallet remains16; all financial row counts remain one each |
| Failure event then genuine success | Credit once; failed observation does not consume the credit |
| Expired status4/delivery2 then genuine success | Credit once; no “already paid” shortcut |
| Success then failure | Settled payment and wallet remain unchanged |
| Verified amount 9.99 for expected10.00 | No credit; settlement error |
| Wrong currency, object ID, method ID, transaction binding | No credit |
| FX/bonus changed after pending creation | Saved credit/bonus applied, not newly calculated values |
| Same transaction twice under same gateway | Second settlement rejected/no second credit |
| Identical transaction text on two different gateways | Independent valid payments may settle |
| DB exception after wallet UPDATE, before payment UPDATE | Transaction rolls back wallet, bonus, payment and outbox |
| Signed Billplz POST with extra parameters | Accepted only when exact all-field signature validates |
| Billplz empty secret or tampered field | Denied with no credit |
| Curlec missing signature or captured transaction from another link | Denied with no credit |
| Stripe callback before session-id UPDATE | Metadata/private-code binding settles the correct row once |
| Old pending row without amount snapshot | Explicit reconciliation error, no guessed credit |

Execute callback cases through an isolated HTTP process where signatures/routes are tested; direct helper calls cover transaction math separately. The test must fail if the HTTP fixture is unavailable rather than skip it. Print assertion count and exit1 on any failure.

- **Verification:** Before fixes, at least expired settlement and callback-binding cases fail. After fixes, all matrix cases pass with no external network access.

## Step 80 — File: `tests/backend/api_lifecycle_test.php` (new)

**Imports and types:** guarded bootstrap; fixture app server; localhost mock provider; separate API key clients; exact SQL balance assertions.

**Action:** Cover these request/DB assertions:

```text
API add package1 / package2 / custom comments / supported subscriptions:
  one valid row, correct provider quantity/extras/routing and exact charge.
Same explicit key after pending/completed/canceled =>same id/no extra charge.
Same key with changed comments/expiry/delay/old_posts =>conflict.
No key + deny_duplicates off =>intentional identical reorder succeeds.
Array action/key/quantity; negative/decimal/scientific subscription counts;
  invalid expiry; bad qty increment =>JSON validation error, no row/debit.
API refill: class loads once; valid provider id persisted; HTTP errors propagate.
Website/API concurrent refill: one provider request/one pending row.
Refill numeric broad search: native prepare succeeds, ownership preserved.
Subscription pause/local tick race: no post-pause debit.
Remote subscription pause reports actual upstream capability, never false success.
Local subscription short old history does not erase future-post quota.
Delivered-unpaid child persists due and can later collect once.
Scheduled order: before due no dispatch; at due one order, no second debit;
  cancel/claim race conserves reserved principal.
Historical order missing service remains readable/pollable when provider snapshot exists.
```

- **Verification:** Tests invoke production route/controller code. The API-refill case must reproduce the baseline duplicate-class failure before its fix and pass after it. Fixture failures cannot be converted into skip/success exits.

## Step 81 — File: `tests/backend/concurrency_test.php` (new)

**Imports and types:** guarded bootstrap; proc_open command arrays; independent PHP processes/PDO connections; barrier file/pipe; InnoDB fixture tables.

**Action:** Use real concurrent processes, not sequential calls that only inspect source. Release all participants from a barrier after each has connected. Assert these outcomes:

| Race | Required invariant |
| --- | --- |
| 20 identical API request keys | 1 order, 1 debit, 1 key association |
| Two different orders, each cost8, balance10 | At most1 accepted, balance never negative for prepaid |
| Opposite transfers | Sum of balances decreases only by fees; no partial ledger |
| 20 duplicate gateway notifications | 1 principal/bonus/referral event |
| Reset token submitted twice | 1 password update/version increment |
| Admin cancel vs provider completed | No resurrection or second refund |
| Drip run creation vs admin cancel | Queued allocation+refund equals original reservation |
| Payout approve vs reject | 1 final decision; reserve released at most once |
| Coupon final use from two clients | 1 winner; coupon stock never negative |
| Child-panel duplicate key | 1 panel, 1 debit, encrypted credential |
| 20 login attempts | Atomic maximum obeyed |
| Repeated three-process CronLock contention | Maximum overlap=1 |

Inject provider-acceptance/persistence failures at named fixture barriers. A timeout is a test failure with process IDs captured for cleanup, not a pass. Stop only processes created by this test invocation. Do not run HTTP concurrency against PHP's single-worker built-in server and mistake serialized requests for a race test; use separate CLI entry processes or a multiworker test server.

- **Verification:** At least the original limiter and unsafe submission/refund paths fail these races before fixes. Run the suite repeatedly (e.g. 10 iterations) after fixes without balance drift or orphan rows.

## Step 82 — File: `tests/backend/run.php` (new)

**Imports and types:** PHP_BINARY; proc_open command arrays; guarded bootstrap; no test framework dependency required.

**Action:** Create a fail-closed backend runner. Exact flow:

```text
Require explicit valid test DB env via backendTestConnection().
Require PDO mysql, bcmath, curl, dom, mbstring, fileinfo, sodium when child module enabled.
Require fixture app/mock provider readiness before running HTTP suites.
Execute each named suite in a separate PHP child with inherited test environment.
Capture output+exit; timeout=>failure; zero assertions=>failure;
  skipped required DB/crypto/HTTP test=>failure.
Inventory includes payment_settlement_test.php,api_lifecycle_test.php,
  concurrency_test.php,core_math_test.php plus existing nonmutating contracts.
Run legacy DB-mutating tests only after adapting them to guarded test bootstrap.
Count passed suites, failed suites, assertions, mandatory skips separately.
Exit1 if failures or mandatory skips or missing suite; otherwise exit0.
```

Do not execute the broad existing financial suite against whatever database development config chooses. No command should print database passwords or keys. The runner must not create a green result because `DB FAIL` was printed by a child that used `die(string)` and exited zero; require each test's explicit completion marker/assertion count.

- **Verification:** Intentionally remove DB_NAME, disable sodium, stop mock server, and force one child failure: each scenario causes runner exit1. Happy-path fixture runs all mandatory cases with zero mandatory skips.

## Step 83 — File: `core/module/admin/settings.php` — security amendment to Step 66

**Imports and types:** same as Step 66; request arrays are untrusted; do not assign variables using POST keys. Apply this amendment with Step 66 before deploying any settings mutations.

**Current state — AUTH-07, P1:** Eleven current POST loops assign `$$key=$value`. Provider edit does this **before** checking CSRF. A posted `_SESSION[...]` value can replace the session used by the check; module settings can overwrite session/authorization globals after a valid token. This is a concrete global-variable injection path, not just a style concern.

**Action:** Delete every `foreach ($_POST as $key=>$value) { $$key=$value; }` in this file. For each branch use explicit assignments from the following finite input map; reject arrays before string/numeric validation. Preserve form field spelling.

| Branch/anchor | Explicit allowed POST fields |
| --- | --- |
| payment-bonuses/new and edit (audit lines989/1042) | amount, from, bonus_type, method_type |
| providers/edit (line1323) | Remove loop entirely; URL/name/apikey/limit/min_balance already read explicitly below it; derive id only from validated route id |
| bank new/edit (1516/1571) | bank_name, bank_alici, bank_sube, bank_hesap, bank_iban |
| alert settings (1706) | admin_mail, admin_telephone, alert_type, resetsms, resetmail, sms_provider, sms_title, sms_user, sms_pass, smtp_user, smtp_pass, smtp_server, smtp_port, smtp_protocol |
| modules/child (1812) | panel_selling, panel_price; retain the previously validated panel_price rather than overwriting it from POST |
| modules/balance (1854) | free_balance, free_amount |
| modules/cache (1896) | cache, cache_time |
| modules/ref (1938) | referral, ref_bonus, ref_max, ref_type, ref_min |

Example exact replacement for the referral loop:

```php
$referral = filter_var($_POST['referral'] ?? null, FILTER_VALIDATE_INT);
$ref_type = filter_var($_POST['ref_type'] ?? null, FILTER_VALIDATE_INT);
$ref_bonus = filter_var($_POST['ref_bonus'] ?? null, FILTER_VALIDATE_FLOAT);
$ref_max = filter_var($_POST['ref_max'] ?? null, FILTER_VALIDATE_FLOAT);
$ref_min = filter_var($_POST['ref_min'] ?? null, FILTER_VALIDATE_FLOAT);
if (!in_array($referral, [1,2], true) || !in_array($ref_type, [0,1], true)
    || $ref_bonus === false || !is_finite($ref_bonus) || $ref_bonus < 0 || $ref_bonus > 100
    || $ref_max === false || !is_finite($ref_max) || $ref_max < 0
    || $ref_min === false || !is_finite($ref_min) || $ref_min < 0) {
    http_response_code(422);
    echo json_encode(['s'=>'error','m'=>'Invalid referral settings.']);
    exit();
}
```

Before parsing any branch fields, validate scalar CSRF against the original session and enforce its original role. Replace the flash-data `$$key` loop at audit line240 with only success/error/successText/errorText/referrer assignments; session flash is not an authority to replace `$user`, `$conn`, `$settings` or `$access`.

- **Verification:** Post `_SESSION[csrf_token]=known&csrf_token=known` to provider edit with no legitimate CSRF: denied, original session preserved. Valid limited-role session posting `_SESSION`, user, access, conn, settings keys cannot change identity/permissions/globals. Every listed normal form still saves its allowed fields.

## Step 84 — File: `core/module/client/cron/config.php`

**Imports and types:** environment config, PDO, backend_runtime; legacy compatibility bootstrap.

**Current state:** It hard-codes Asia/Kuala_Lumpur independently of APP_TIMEZONE, uses cwd for PATH, and does not match native prepare/session options used elsewhere.

**Action:** Replace `realpath('.')` PATH with `realpath(__DIR__.'/../../../..')`. Remove hard-coded date_default_timezone_set. Import backend_runtime using `__DIR__.'/../../../lib/backend_runtime.php'`, call backendRequireCron($config), and backendConfigureDatabase($conn) immediately after connecting. Database connection failure exits1 and logs a safe category, not a raw DSN/credential message or an exit0 string.

- **Verification:** Executing from an unrelated cwd uses the same project root/DB/timezone. HTTP query-key-only invocation fails. Configured PDO uses native prepares and app timezone.

## Step 85 — File: `core/module/client/cron/subscription_amounts_due.php` (new)

**Imports and types:** native PDO; backend runtime; Step 61 due table; money helpers.

**Action:** Add collector with this exact flow:

```text
For at most 25 due records ordered by created_at, identify client.
BEGIN; lock client then due record; require status=unpaid.
If available balance/debit allowance <amount_due: rollback, leave unpaid.
Else debit amount_due, increase spent by same exact amount;
  UPDATE due status=paid,paid_at=NOW() WHERE status=unpaid;
  UPDATE child orders SET unpaid_amount=0;
  INSERT report referencing due/parent/child; COMMIT.
Do not resume a paused/canceled/expired subscription automatically.
Return terminal structured result; fail nonzero on infrastructure errors.
```

- **Verification:** Deposit funds then run two collectors concurrently: one debit settles the due. Insufficient balance keeps exact due intact. Manual parent pause/stop remains unchanged after collection.

## Step 86 — File: `tests/backend/mock_provider.php` (new)

**Imports and types:** test-only PHP HTTP endpoint, local state protected by flock; guarded test-mode/environment.

**Action:** Provide modes selected only by test fixtures: success with unique order/refill ID; explicit rejection; 429 with Retry-After; accept-then-timeout; accept-then-close; malformed200; 500; slow status; partial/canceled/completed; subscription child quantity/rate/delivery. Record each received `action=add/refill` by fixture event ID and expose a read-only local count endpoint. Never proxy to an external host or accept real provider credentials. Test fixture state writes use one exclusive lock covering read-modify-write.

- **Verification:** accept-then-timeout increments remote accepted count even though client times out. This enables the crash tests to detect duplicate provider orders rather than merely checking local row count.

## Step 87 — File: `tests/backend/core_math_test.php` (new)

**Imports and types:** money helpers, current neworder helpers, guarded fixture PDO for actual SQL assignment semantics.

**Action:** Assert scale-8 refund boundaries, exact final-run residue, no negative payable price, supported discount ordering, malformed input rejection, strict dates and per-user scheduling time conversion. Execute the replacement drip-feed UPDATE against a fixture table for planned runs1/2/3. Assert delivery/status after every update; assert third rejection is the first cancellation when threshold=3. Verify amount 0.001 is not silently floored to0.01. Print exact assertion count and exit1 on any failure.

- **Verification:** Replacing the fixed assignment order with the original double-increment expression makes this suite fail on a two-run fixture.

## Step 88 — File: `tests/backend/fixtures.php` (new)

**Imports and types:** guarded test PDO, environment process configuration; no production credentials/data in fixture records.

**Action:** Seed an isolated schema, not a data copy containing real client/gateway information. Minimal fixtures include: base MYR value1 and selected USD conversion; default settings/language/theme rows; admin with OTP enabled, limited-role admin, ordinary client, debit client, second ordinary client; synthetic API keys; normal/package/comments/local-subscription/resold-subscription services; mock-only provider URLs; dummy gateway credentials; paid/pending/expired payment states; one scheduled reservation and one historical missing-service order. Use random test usernames and locally generated password hashes. Reuse existing fixture schema definitions where they match, but retain the guarded DB-name check before every mutating setup.

For full application-schema setup, export **schema only** from a reviewed source or checked-in migration definitions, apply it to the test DB, then seed explicit safe values. Do not copy payment_methods.method_extras, SMTP/SMS secrets, clients, or private attachments from the live database.

- **Verification:** No fixture hostname/email/key can reach a real provider or customer. Sanitized fixture app boots and all enabled-module preflights pass. Setup refuses an unguarded DB name before DROP/CREATE/DELETE.

## Step 89 — File: `core/module/client/cron/providers.php`

**Imports and types:** cron adapter arrays, native PDO, current provider/name maps and price-snapshot checks; backend_runtime.

**Action:** Replace query-key-only auth with backendRequireCron and configure PDO with backendConfigureDatabase. Authenticate before the early HEAD response. Preserve the already implemented old/new value comparison, same-name remap ambiguity guard, and inactive-service transition-only alerting. Failed/malformed/empty catalog must never disable a provider's services. Count each provider failure and output a terminal error/partial result; no early OK may become the only result. Mark an alert sent only after its outbox delivery job is durably queued, not before a failed mail/SMS call.

- **Verification:** 200 valid catalog updates known services;401/429/500/malformed/empty response leaves catalog untouched. Repeating an inactive catalog creates no duplicate transition alerts. Job failure is visible to manager.

## Step 90 — File: `core/module/client/cron/sync.php`

**Imports and types:** same standalone cron environment; settings.ser_sync_request from Step 06; backend_runtime.

**Action:** Load config once as an array with an explicit require, no fallback empty DB credentials. Replace legacy query-key guard and add configured native-prepare/timezone setup. Preserve current failure/empty-catalog guard. Consume ser_sync_request when a worker owns the sync job; if processing fails, preserve a retry/error record so the admin request is not silently lost. Use a terminal structured result that distinguishes zero changed services from failed provider calls.

- **Verification:** Manual sync request with missing/failed provider does not deactivate services or vanish as successful work. Successful request is consumed once. No code path can connect to an empty/default database after a malformed config return.

## Step 91 — File: `core/module/client/cron/scheduled_orders.php`

**Imports and types:** native PDO, saved payload snapshot, scheduled queue; backend_runtime.

**Current state — SCHEDULE-01, P2:** The final result always reports status ok even when processing/refunds fail. Fresh client check only verifies existence, not account suspension. Payload/provider snapshots and reservation values need invariants after rebase/edit.

**Action:** Require active fresh client; verify payload type, allowed package/route fields, nonnegative expected_charge, and exact equality between payload.price and expected_charge for paid non-subscription schedules. Snapshot provider id/remote service id is immutable; do not silently route a paid reservation to a newly edited provider. If the original contract cannot be fulfilled, fail and refund the reservation under lock, once. Replace final always-ok output with backendCronResult($failed===0,$processed,$failed); if refund itself fails, leave a visible refund-pending error for retry rather than declaring completion. Use common auth/timebase.

- **Verification:** Suspended account never dispatches. Price/provider edit after scheduling does not create a different unauthorized order. Cancel/claim/refund and crash fixtures conserve the reservation. Failed refund yields a failed job needing attention.

## Step 92 — File: `core/module/admin/reports.php`

**Imports and types:** reportDayCharge/reportMonthCharge/report net helpers; payments.payment_kind; order parent/child flags.

**Current state — REPORT-01, P2:** Report helpers sum order_charge without the parent exclusions used in controller helpers. Prepaid drip parent plus per-run children can be counted twice. Internal referral/bonus credits must not be presented as external payment revenue.

**Action:** In every service-sales/cost query add `dripfeed=1 AND subscriptions_type=1`; count the billable children, not their prepaid zero/aggregate parents. Keep pending reservations in a distinct liability/reservation total, not earned sales. External deposits count only verified payment_kind=`deposit`; internal bonus/referral/transfer/adjustment rows get separate totals. For historical `legacy` rows, report an unreconciled bucket until classified by verified source; do not guess all nonzero methods are external income. Outstanding subscription charges are displayed separately from collected wallet spend using unpaid_amount.

Preserve existing ticket-stat column correction and date filters. Keep decimal values through aggregation and format only at output. Do not rename the existing order_profit column as actual profit in storage: current report net calculations treat it as provider cost; document that legacy meaning until a dedicated rename migration.

- **Verification:** One drip parent30 plus three children10 yields sales30, not60. Deposit10+bonus1+referral0.5 yields external deposits10. Fixture with unpaid child3 shows receivable3 separately. Monthly/day totals reconcile to the same filtered event set.

## Step 93 — File: `core/module/client/subscriptions.php`

**Imports and types:** client-owned parent orders, current POST/CSRF checks, provider capability data; no assumed universal provider pause API.

**Current state — SUB-06, P1/P2:** Pause for Subscription reselling is described as successful but only changes local status; the upstream subscription can continue delivering and charging. Stop may interpret a malformed response without an error field as success. SELECT then UPDATE can race another state change.

**Action:** For a local subscription, conditionally update active→paused under row lock and make the local worker recheck that state. For a resold subscription, allow pause only when the provider's explicitly configured/tested capability supports it and confirms success. Otherwise return a truthful “provider pause unavailable; cancel or contact support” result and do not pretend the remote subscription paused. Stop uses a durable provider-cancellation task with explicit accepted/uncertain/rejected states; malformed/timeout is pending reconciliation, not success. Every transition UPDATE includes client_id and expected current status.

- **Verification:** Local pause blocks new charges even in an in-flight scrape race. Remote pause fixture requires confirmed provider support. Malformed/timeout stop cannot report completed cancellation or discard future provider deliveries.

## Step 94 — File: `core/module/client/tickets.php`

**Imports and types:** existing upload helper, ticket ownership, finfo, filesystem and attachment rows.

**Current state — TICKET-01, P2:** Upload quota is summed before file writes without a per-client serialized reservation, and checking all attachment files is unbounded filesystem work. Successful files also require cleanup when a later ticket transaction fails.

**Action:** Install Step109 first. Store/validate attachment byte sizes in DB and reserve the per-client 20MiB quota under a client-row lock before accepting a batch. Keep the existing per-file 2MiB/type/content checks. New attachment insertion saves file_size_bytes and updates ticket_storage_bytes in the same reservation transaction; deletion releases exactly the stored bytes once. On database failure after a file move, remove only the files created by that request; on file failure rollback its reservation. Download continues to enforce owner/admin role and uses private/no-store headers. Do not fall back to browser-provided MIME when fileinfo is missing; fail upload preflight with a controlled error.

- **Verification:** Two concurrent batches cannot exceed20MiB. Forced DB failure leaves no orphan files/quota reservation. Non-owner download and direct static path are denied. Valid existing uploads/downloads and ticket replies still work.

## Step 95 — File: `core/module/client/health.php`

**Imports and types:** existing health_check, DB connection, cron manager state; no public secrets.

**Current state — OBS-03, P2:** Public ping always says UP before checking readiness. HTTP500/DB/worker failures can therefore be hidden by a healthy-looking response.

**Action:** Define public liveness as only process alive; add a separate readiness response that checks SELECT1, required schema/extension preflight, writable required storage, and last_success age for required workers. Return503 when a mandatory check fails. Public output contains only healthy/unhealthy categories; full diagnostic paths/config are admin-only. Stopped/failed worker status must use last_success, not last_attempt or early ACK.

- **Verification:** Broken DB/missing required migration/stale order worker makes readiness503 while process liveness may remain200. Full diagnostics require authenticated verified admin. No config secrets/file paths leak publicly.

## Step 96 — File: `package.json`

**Imports and types:** existing npm script object; PHP CLI must be on PATH.

**Action:** Add these scripts without removing existing frontend/builder checks:

```json
"test:backend:contracts": "php tests/backend/static_contract_test.php && php tests/payment_handlers/handler_audit_test.php",
"test:backend": "php tests/backend/run.php"
```

Do not make test:backend fall back to the broad legacy DB-mutating suites with implicit DB configuration. CI explicitly provisions the isolated database/environment and mock provider.

- **Verification:** `npm run test:backend:contracts` runs meaningful assertions; `npm run test:backend` fails when DB/crypto/HTTP requirements are missing and passes only with all mandatory fixtures.

## Step 97 — File: `core/module/client/cron/refill.php`

**Imports and types:** native PDO, cron adapter, backend_runtime; allowed local refill status set.

**Current state — REFILL-03, P2:** A missing provider status is normalized to Refilling and can overwrite a meaningful state even when the request returned an error. Unknown strings are accepted by ucfirst without a local allowlist.

**Action:** Configure common auth/database/timebase. On transport/protocol/provider error or absent status, keep the existing local status and record a retryable error. Only normalize explicit recognized provider statuses to Pending/Refilling/Completed/Rejected/Error/Canceled according to the current schema's allowed values; unknown status is a logged protocol error and no status mutation. Do not downgrade terminal refill status from a stale reply. End with terminal work result.

- **Verification:** Provider500/error/no-status does not turn a Pending/Completed refill into Refilling. Known completed succeeds; unknown enum does not reach SQL. Manager sees an actual failure count.

## Step 98 — File: `int/classes/sms.php`

**Imports and types:** cURL, current provider-specific XML functions and SMSUser; credentials/reset links are sensitive.

**Current state — NET-02, P1/P2 when enabled:** TLS peer verification is disabled; one provider endpoint is plaintext HTTP. Reset links and SMS credentials can traverse that connection.

**Action:** Enable TLS peer/host checks and a 5-second connect/12-second total timeout. Use only a provider-documented HTTPS endpoint whose hostname/certificate is verified in deployment; do not invent an https substitution for an unverified port. Until that endpoint is configured, reject sending for that provider with a controlled unavailable result. Escape XML text/attributes and handle CDATA terminators, or build XML with DOMDocument. Parse the full documented success status; do not infer success from only the first character of a response. Do not log reset links, OTPs or SMS credentials.

- **Verification:** Mock TLS/provider-error/malformed XML responses fail; the verified HTTPS sandbox accepts a valid message. SMS-disabled reset cannot be triggered by POST tampering. No real user SMS is sent during automated tests.

## Step 99 — File: `.htaccess`

**Imports and types:** Apache rewrite rules; deployment uses public/ as the document root.

**Current state:** The root file short-circuits every `/core/module/client/cron/` request before the internal-directory deny rules, while public/.htaccess follows a different policy. The intended production entry is public/index.php.

**Action:** Remove the early cron pass-through when deploying the root as a compatibility path; keep internal PHP inaccessible. Run jobs by CLI under the manager. Use public/ as the authoritative production root, with static upload privacy consistent with index.php. Do not weaken core-directory protections to make a cron URL appear to work. If external HTTP scheduling is required, expose one deliberately authenticated front-controller trigger rather than direct arbitrary internal PHP paths; that trigger requires its own reviewed route/file change.

- **Verification:** Production HTTP requests cannot execute arbitrary core files or retrieve backups/logs/tests. CLI jobs still run. Public builder assets load and private attachments remain denied. Verify under actual Apache/Nginx, not just the development router.

## Step 100 — File: `int/config.php`

**Imports and types:** environment-only configuration; backendRequireCron handles job authorization at the worker boundary.

**Action:** Consolidate cron authorization with Step68: remove route-dependent duplicate secret checks from this config loader after all cron entry points use backendRequireCron. Keep strict production credential/timezone/host validation. Remove the localhost implicit forwarded-proto trust fallback when the trusted-proxy helper is absent; default to no trusted proxy. Add required-extension preflight for enabled core features without exposing environment values in HTTP errors. Configuration failure exits nonzero for CLI and HTTP500 for web.

- **Verification:** Reading config twice as `require` returns an array each time; consumers do not assign `require_once`'s boolean return to config. Missing production env fails clearly. Raw localhost proxy headers do not alter URL scheme without configured trust. Job auth is checked once before any HEAD ACK or work.

## Step 101 — File: `core/module/client/cron/currency_update.php`

**Imports and types:** currency helper, native PDO, backend_runtime.

**Action:** Replace legacy query-key guard with common cron auth and configure the DB session. Preserve the current transactional feed validation and explicit error exit. Make all storage timestamps use APP_TIMEZONE. Routine rates update must never reprice existing pending payment snapshots.

- **Verification:** Malformed/partial feed leaves last good rates intact; a valid feed updates enabled auto rates. Pending payment quoted credit/expectedMinor remain unchanged after a rate update.

## Step 102 — File: `core/module/client/cron/balance_alert.php`

**Imports and types:** provider adapter, configured mail/SMS, backend_runtime.

**Action:** Authenticate before HEAD/ACK; configure DB; enqueue uniquely keyed low-balance transition notifications rather than marking sent before delivery. Keep above-threshold reset behavior. A provider error is not zero balance. Return terminal error counts so failed alerts are visible.

- **Verification:** Same low-balance state generates one pending delivery job. Failed SMTP/SMS can retry that job. Provider timeout neither overwrites balance nor fabricates a low-balance alert.

## Step 103 — File: `core/module/client/cron/cancelOrders_cron.php`

**Imports and types:** native PDO, current set-based task-status updates, backend_runtime.

**Action:** Replace query-key/early-ACK bootstrap with common auth/DB setup. Retain current allowed task status mappings, but count failed SQL statements and return nonzero terminal result. Do not swallow every exception and claim success. Do not add wallet refunds here; order settlement remains responsible for money mutation.

- **Verification:** Canceled/partial/completed fixture orders map their pending tasks to the existing intended task statuses. Denied UPDATE produces a failed job result and no fake last_success.

## Step 104 — File: `core/lib/neworder_page.php`

**Imports and types:** current shared quote/discount/validation helpers, decimal-money convention.

**Current state — PRICE-01, P1/P2:** The shared calculation accepts nonpositive or nonfinite rate/invalid discounts. Existing bad DB values and invalid custom discounts can produce free or negative charges even if a current admin create form rejects them.

**Action:** In neworderApplyClientDiscounts validate baseRate finite and positive, coustm_rate and level discount each finite in0..100. Define an explicit free-order policy before accepting a 100% discount; default payable service discount range is0..<100. Reject bad configuration instead of clamping it to a free price. In neworderCalculateCharge reject invalid rate/quantity/runs; preserve zero parent charge only for valid subscription packages11..19. Convert arithmetic to scale-8 decimal helper operations with one final rounding boundary. Web/API/local subscription paths use the same policy.

Keep the shared quote return value as a decimal string until presentation. Change neworderCalculateCharge's rate parameter/return contract to decimal strings and remove float casts at the listed creation callers. In neworderBuildOrderExtras, preserve comments/provider_quantity and add the named subscription billing snapshot: billing_rate_base, provider_rate, base_currency, coustm_rate_percent, level_discount_percent, and quoted_at. Do not overwrite these fields when adding scrape backoff markers.

- **Verification:** Negative/NaN/INF/zero service rate and over100% discount are controlled errors with no balance mutation. Valid tiny charges remain nonzero at scale8. Package2 fixed rate and package1 per1000 calculations remain consistent; unsupported package is rejected.

## Step 105 — File: `core/module/client/neworder.php`

**Imports and types:** shared helpers Step104; scheduled parser; `$user` and locked fresh client row; backend_runtime.

**Action:** Remove the float cast around serviceDetail.effective_price before passing it to the shared decimal quote helper. Save the billing snapshot from Step104 into subscription extras. Catch pricing/configuration exceptions before transaction/debit and return a field/configuration error. Under the client lock, re-fetch the visible service and recompute the quote with fresh client discounts. Compare it at scale8 with the quote calculated earlier in this same request; a difference returns a controlled price-changed response and performs no INSERT/debit. Otherwise accept and persist that quote snapshot. Storage timezone stays APP_TIMEZONE; pass the user's display offset explicitly into scheduled-date parsing. Configure LoggedPDO timebase once through bootstrap, not per-user global date mutation. Keep existing native placeholders, idempotency/duplicate guards and unsupported-drip validation.

- **Verification:** Bad legacy service price cannot credit or silently free an order. Two users in different timezones scheduling the same instant store the same scheduled_for. Duplicate form submission debits once; existing neworder suites remain green.

## Step 106 — File: `core/module/client/massorder.php`

**Imports and types:** shared price helpers, existing per-client lock and normalized request keys.

**Action:** Remove the float cast around service_detail.effective_price before the shared decimal quote helper. Reject invalid quote configuration per row before INSERT/debit. Use fresh locked client state for discounts and allowance. Keep each row's financial operation atomic and preserve original row-to-result mapping. Do not treat a price exception as a partially successful row; explicit success only after commit. Keep prior fixes to order_url_norm and client-row locking.

- **Verification:** Mixed batch with valid, invalid-price, duplicate and insufficient-funds rows returns correct per-line results. Only committed valid rows affect wallet/spent. Concurrent mass/API orders obey the same prepaid/debit limits.

## Step 107 — File: `core/module/admin/migrations/20261109_backend_api_key_index_009.php` (new)

**Imports and types:** native PDO; function migration; API keys are sensitive and never printed.

**Current state — PERF-01, P2:** clients.apikey is TEXT without an index, causing a scan for every API lookup.

**Action:** The audit measured maximum key length32, zero duplicate nonempty binary keys, and one empty key. Recheck those aggregate constraints on the target immediately before applying; abort on a changed result or non-ASCII value. Use this deterministic branch (no speculative hash-column alternative is needed for this snapshot):

```sql
ALTER TABLE clients MODIFY apikey VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL;
UPDATE clients SET apikey=NULL WHERE apikey='';
CREATE UNIQUE INDEX uq_clients_apikey ON clients(apikey);
```

Guard the type/index changes through information_schema. Check all active consumers tolerate NULL for an absent key; newly generated keys remain cryptographically random and nonempty. Never print key plaintext or silently regenerate customer keys. Existing `WHERE apikey=:key` uses the new index and binary comparison.

- **Verification:** EXPLAIN for API lookup uses the intended index, including a missing key. Keys differing only by case remain distinct. No key plaintext appears in migration/test output. Existing valid API clients retain access.

## Step 108 — File: `PRODUCTION_DEPLOYMENT.md`

**Imports and types:** operational document; no runtime imports. This step records the release gate and suggested improvements in one file; actual source edits remain in their own sections above.

**Action:** Add the following deployment sequence and completion criteria. This is a future implementation step, not a statement that production was changed during the audit.

1. Preserve the dirty-tree baseline and back up schema/data plus encrypted credential-key custody. Prepare an isolated sanitized fixture DB. Verify the exact PHP binary/extensions used by web and CLI; the current CLI lacks sodium.
2. Apply the settings variable-injection/OTP containment first; then fix migration execution and reconcile/apply the missing November columns. Deploy additive schema before dependent code. Apply outbox/receivable/request-key/snapshot migrations before enabling their callers.
3. Drain purchasing/worker activity for money type conversion and any base rebase. Record before/after row counts and scale-8 totals. Migrations with implicit DDL commits require restore instructions; do not advertise rollback transactions that cannot undo ALTER.
4. Deploy financial helpers/callers together. Existing pending payments/payouts without new snapshots/reservations remain in named reconciliation queues; never fabricate historical FX, credits, or reservations. Start outbox/due workers after schema/code readiness.
5. Run the backend runner with all mandatory DB/HTTP/concurrency/crypto cases. Run the existing auth/neworder/massorder/orders/services/tickets/child-panel/settings/subscriptions/affiliates/addfunds and builder PHP contract/unit suites. Required builder DB publish/version/preview tests run against the same isolated fixture, not the live DB. Preserve frontend contracts affected by changed responses.
6. Perform sandbox gateway acceptance for each method being exposed: create, paid callback, browser return, duplicate, out-of-order failure/success, expiry, invalid signature, wrong amount/currency/reference, transient DB retry and browser-close. Record gateway/account/environment/API mode and test timestamp. Do not label disabled or untested gateways certified.
7. Run actual cron-manager process-result/timeout/lock tests on deployment OS. Use public/ as web root. Verify direct internal files/backups/private uploads are blocked. Verify scheduler stores/polls the same timebase as HTTP creation.
8. Review historical exceptions without automatic financial changes:1963 missing-service orders (162 active),952 canceled rows still marked cronpending,1 nonpositive/17 extreme service prices,407314 provider alerts, unclassified internal payments, missing historical migration records, and unreserved/unquoted legacy records. Restore verified catalog/provider snapshots where available. Refund/reprice only from verified evidence and explicit business decisions; old artifact counts are not a debit/refund instruction.
9. Enable features in stages and observe actual last_success, queue age, uncertain submissions, settlement mismatch, outbox failed count, receivables, and lock contention. A worker merely printing OK is insufficient. Keep rollback compatible with newly written data or stop affected features before reverting code.

**Release acceptance:** Zero syntax errors; zero mandatory test skips; all required behavioral suites pass; schema preflight passes; OTP is enforced everywhere; no duplicate debit/credit/provider add in concurrency/crash fixtures; no paid callback silently discarded; no zeroed unpaid delivery; no parent/child double-counted revenue; no credential logs; private attachment paths denied; each exposed gateway has recorded sandbox proof. Until these conditions pass, state “audited with open defects,” not “all backend features working.”

**Improvements after the defect fixes:** Pin/document the supported PHP/MariaDB/extensions; inventory bundled SDK versions and their manifests before updating (no unverified CVE claims); consolidate the two provider adapters behind one tested response contract without breaking object/array consumers; split the large callback dispatcher into explicitly registered adapters; add schema preflight to deployment; add durable finance event IDs and a reconciliation report; measure query plans before removing duplicate indexes; add per-provider queue backoff/fairness; make SMTP/SMS delivery asynchronous; add backup-restore rehearsal. Each improvement needs its own file-specific task with a measurable acceptance test; none is a substitute for the P1 corrections above.

- **Verification:** A reviewer can reproduce the exact checked environment and gate results. The release record lists unresolved external/sandbox dependencies honestly. A failed mandatory check blocks the release, and the deployment notes name the failing check and recovery path.

## Step 109 — File: `core/module/admin/migrations/20261109_backend_ticket_quota_010.php` (new)

**Imports and types:** native PDO; filesystem stat APIs; ticket_attachments/clients; function migration registry. Schema prerequisite for Step94.

**Action:** Add guarded columns `ticket_attachments.file_size_bytes BIGINT UNSIGNED NULL` and `clients.ticket_storage_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0`. Under upload maintenance, resolve each existing attachment's canonical path inside the private ticket directory, stat it, and store its byte count. Missing/noncontained files are explicit reconciliation errors, not silent zero-byte credits. Aggregate stored sizes by ticket owner into clients.ticket_storage_bytes. Record a pre/post attachment count and bytes sum. Preserve unrelated client fields.

- **Verification:** Existing files' aggregate byte total equals DB counter total. Malformed/outside path aborts reconciliation. Repeated migration/check does not double the counter. Step94 quota race fixtures pass using the counter, without scanning all old files per request.

## Step 110 — File: `core/module/client/cron/notification_outbox.php` (new)

**Imports and types:** native PDO; backend_outbox; configured sendMail/SMSUser adapters; backend runtime; fake SMTP/SMS for tests.

**Action:** Add the actual delivery worker required by Steps89/102. Select only event_type=`notification`. Claim a due row atomically, decode a payload containing channel/template/recipient identifiers and safe template parameters, and deliver outside the DB transaction. Do not put OTPs/reset tokens into this general diagnostic payload/log. On success mark done; on known rejection/error retry with bounded backoff and a visible failed state after 10 attempts. Use a provider-supported message idempotency key when available; acknowledge that external message delivery is at-least-once when the provider cannot deduplicate a response lost after send. This must not duplicate money changes: notification jobs never mutate balances. Its cron-manager registry dependency is Step69.

- **Verification:** Fake SMTP failure keeps a retryable job; successful retry marks done. Provider low-balance threshold transition queues once. Worker failure is visible in health; no real customer message is sent in automated tests.

## Step 111 — File: `core/temp/client/Perfect/transferfunds.twig`

**Imports and types:** Twig form context `transferRequestKey`, existing csrf_token; controller creates the request key in Step49.

**Action:** Inside the existing transfer POST form, after CSRF input, insert:

```twig
<input type="hidden" name="request_key" value="{{ transferRequestKey }}">
```

This is the hidden idempotency field consumed by the controller contract in Step49. Keep its value escaped by Twig; do not remove CSRF or existing field validation.

- **Verification:** Double-submit/retry of one rendered form transfers once. Changing recipient with the same key conflicts. A newly rendered form after success can make a separate intentional transfer.
