# RoyalPanel production deployment

This guide is for a Linux server running Apache or Nginx. Do not deploy the
Windows/XAMPP development scripts or PHP's built-in development server.

## Required platform

- PHP 8.2 or newer (PHP 8.4 is recommended), with `curl`, `mbstring`,
  `bcmath`, `openssl`, `pdo_mysql`, `sodium`, `xml`, `zip`, and `fileinfo` enabled.
- MariaDB 10.4+ or MySQL 8.0+, using InnoDB and `utf8mb4`.
- HTTPS terminated by Apache/Nginx or a trusted reverse proxy.
- A process scheduler that invokes the cron manager with PHP CLI.

## Container deployment (requires staging validation)

Run the container commands in this section from the `RoyalPanel_1462026/` application directory. The Compose build context is the parent repository. Return to the repository root for the bare-metal instructions below.

`Dockerfile` and `docker-compose.yml` provide PHP-FPM, Nginx, MySQL, and one
scheduler. Build from a clean release checkout. The build context excludes local
secrets and runtime data; it does not transfer existing uploaded files or a
database. The supplied stack has not been validated on every deployment host.

1. Place `APP_TIMEZONE`, `ALLOWED_HOSTS`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`,
   `DB_ROOT_PASSWORD`, `CRON_SECRET_KEY`, and `CHILD_PANEL_CREDENTIAL_KEY` in a restricted environment file
   outside the checkout. Use distinct strong passwords and a random cron secret.
   Generate the child-panel key with `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"` and keep it stable and backed up securely: changing it makes existing encrypted credentials unreadable. Startup checks every existing child-panel credential and refuses to start if the key is wrong or a legacy plaintext credential remains. Review and migrate legacy records before enabling traffic; never replace the key without a verified re-encryption plan.
   Set `WEB_PORT` if 8080 is unavailable. Pass that file with
   `docker compose --env-file /secure/path/royalpanel.env` for every command.
2. Run `docker compose build` and `docker compose up -d --wait db`. On a new
   installation only, import `db/schema.sql` into the new database:

   ```bash
   docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE"' < db/schema.sql
   ```

   On an existing installation, restore a tested backup into the database volume.
   Restore the corresponding images, Files-page uploads, builder uploads,
   music, ticket attachments, and private receipts to their named volumes;
   verify ownership and backups before continuing.
3. Run `docker compose run --rm --no-deps app php
   core/module/admin/migrations/run_migration_cli.php --apply`, then the same
   command with `--check`, and `docker compose run --rm --no-deps app php
   tools/schema_check.php`. For a new installation, run `tools/install.php`
   with the installation variables described below. Rehearse migrations on a
   restored copy before applying them to production data.
4. Run `docker compose up -d --wait`. PHP-FPM refuses its normal startup until
   the registered migrations and schema checks pass. The app and scheduler
   share the named runtime volume; run only one scheduler and one PHP-FPM
   instance with this configuration. Back up all persistent volumes as well as
   the database, and test restoration.

Nginx listens only on `127.0.0.1`; configure a local HTTPS reverse proxy and
restrict access to that listener. The configuration marks requests as HTTPS
because it assumes that proxy terminates TLS. Configure trusted client-IP
forwarding for the actual proxy topology before opening traffic; otherwise
requests share the proxy address for rate limiting. Set `TRUSTED_PROXIES` to
only the actual immediate proxy addresses/CIDRs seen by PHP, and configure the
proxy to remove client-supplied `CF-Connecting-IP`, `X-Forwarded-For`, and
`X-Real-IP` headers before setting the trusted forwarding header. Do not trust
an entire network containing untrusted clients. Verify the observed address and
rate limits from two independent clients on the target host. The built-in container
health probes check process availability and scheduler state, not full business readiness. The scheduler
probe may report unhealthy until its first full cycle has completed. Test
payment callbacks, cron, uploads, sessions, and proxy handling in staging.
The image includes Python but not browser automation dependencies or an
AdsPower service, so subscription scraping does not run in Docker: see
"Subscription scraping" below.

### Subscription scraping

**Local Auto Orders** (`local_auto_orders.php`) scrapes new posts with
Playwright browsers driven by AdsPower. `docker-compose.yml` sets
`BROWSER_SCRAPER_ENABLED=0`, which removes that job from the container
scheduler and from its health check. Run it instead on the scraper machine
(the Windows host with Python, Playwright and AdsPower):

1. Check out the same release there and set the same production environment
   as the containers (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`,
   `CRON_SECRET_KEY`, `APP_TIMEZONE`, `ALLOWED_HOSTS`, ...) plus
   `ADSPOWER_API_URL`, `ADSPOWER_API_KEY` and `ADSPOWER_PROFILE_*`. Leave
   `BROWSER_SCRAPER_ENABLED` unset.
2. Give it database access over a private link (VPN or SSH tunnel). Never
   publish the database port to the internet.
3. Schedule only this job, every 2 minutes, for the main panel:
   `php core/module/client/cron/local_auto_orders.php`. Do not run
   `cron_manager.php` there: every other job already runs in the container.
   Child panels sell through the main panel's API, so they need no run.

AdsPower credentials and per-platform profiles come from the
`ADSPOWER_API_KEY` and `ADSPOWER_PROFILE_*` environment variables; rotate the
previously embedded credential and configure the new values outside the
repository. The optional `ADSPOWER_API_URL` selects the service endpoint.

## Release procedure

Run these bare-metal commands from the repository root. In web-server examples, `/var/www/RoyalPanel` denotes the application directory (the nested `RoyalPanel_1462026/` directory in this checkout); adapt the paths to the deployed location.

1. Build the release from a clean, committed Git revision. Do not copy a
   development working tree. `git status --porcelain` must produce no output.
2. Set the web-server document root to the repository's `public/` directory.
   No `core/`, `int/`, `logs/`, `tests/`, or root-level PHP source may be in
   the web root.
2a. Public uploads are written outside `public/`: `images/`, `img/files/`,
   `uploads/builder/`, and `uploads/category-icons/`. Expose only these paths;
   ticket attachments under `uploads/tickets/` are private and must be served
   only through the authenticated ticket download endpoint. Disable script
   execution in every public upload directory:

   Apache (inside the VirtualHost):

   ```apache
   Alias /images/ "/var/www/RoyalPanel/images/"
   Alias /img/files/ "/var/www/RoyalPanel/img/files/"
   Alias /uploads/builder/ "/var/www/RoyalPanel/uploads/builder/"
   Alias /uploads/category-icons/ "/var/www/RoyalPanel/uploads/category-icons/"
   <Directory "/var/www/RoyalPanel/images">
       Require all granted
       Options -Indexes -ExecCGI
       php_admin_flag engine off
   </Directory>
   <Directory "/var/www/RoyalPanel/img/files">
       Require all granted
       Options -Indexes -ExecCGI
       php_admin_flag engine off
   </Directory>
   <DirectoryMatch "^/var/www/RoyalPanel/uploads/(builder|category-icons)/?$">
       Require all granted
       Options -Indexes -ExecCGI
       php_admin_flag engine off
       <FilesMatch "(?i)^(?![a-z0-9_-]+\.(?:png|jpe?g|gif|webp)$).*$">
           Require all denied
       </FilesMatch>
       Header always set X-Content-Type-Options nosniff
   </DirectoryMatch>
   ```

   Nginx:

   ```nginx
   location ^~ /images/    { alias /var/www/RoyalPanel/images/;    location ~ \.php$ { return 403; } }
   location ^~ /img/files/ { alias /var/www/RoyalPanel/img/files/; location ~ \.php$ { return 403; } }
   location ~* ^/uploads/(builder|category-icons)/[a-z0-9_-]+\.(png|jpe?g|gif|webp)$ {
       root /var/www/RoyalPanel;
       try_files $uri =404;
       add_header X-Content-Type-Options nosniff always;
   }
   location /uploads/ { return 404; }
   ```

   Place the Nginx image location before any competing regex locations. Without
   these mappings, uploaded branding, category, blog, news and Files-page images
   return 404. Never alias the entire uploads directory: ticket attachments are private.

2b. From the repository root run `composer --working-dir=RoyalPanel_1462026 install --no-dev --prefer-dist --no-interaction`, then `npm --prefix RoyalPanel_1462026 ci`, `npm --prefix RoyalPanel_1462026 run build:builder`, `node tools/vendor-admin-assets.cjs`, and `php RoyalPanel_1462026/copy_theme_assets.php` to produce deployment assets. Pinned admin
    dependency licenses are in `docs/licenses/vendor-admin/`.

3. Create a server-owned environment file outside the repository and configure
   these environment variables for PHP-FPM/Apache and CLI cron jobs:

   ```text
   APP_ENV=production
   APP_DEBUG=false
   APP_TIMEZONE=Asia/Singapore
   ALLOWED_HOSTS=panel.example.com,www.panel.example.com
   DB_HOST=127.0.0.1
   DB_NAME=royalpanel
   DB_USER=royalpanel
   DB_PASS=<long-random-database-password>
   CRON_SECRET_KEY=<at-least-32-random-bytes>
   CHILD_PANEL_CREDENTIAL_KEY=<base64-encoded-32-byte-key>
   TRUSTED_PROXIES=<only-the-immediate-trusted-proxy-addresses>
   SMTP_HOST=<smtp-host-if-email-is-used>
   SMTP_PORT=587
   SMTP_USERNAME=<smtp-username-if-email-is-used>
   SMTP_PASSWORD=<smtp-password-if-email-is-used>
   RAPIDAPI_KEY=<only-if-used>
   ```

   `APP_TIMEZONE` must be an IANA timezone matching the database server (for
   example, `Asia/Singapore`); this prevents cron lease timestamps from being
   treated as stale. `int/config.php` refuses production startup without these
   values or on PHP versions below 8.2. The repository's `.env.example` is an
   example contract only; the application does not load it automatically.
4. Give the web-service account write access only to `logs/`, `uploads/`,
   `.cron_locks/`, and the explicitly required Twig cache directory. Database
   credentials must not be used by the shell user or stored in this repository.
5. On a brand-new server, create an empty `utf8mb4` database and import the base
   schema first: `mysql royalpanel < RoyalPanel_1462026/db/schema.sql`. On an existing server skip this.
   Then back up the database and run the migration runner with the same
   environment used in production:

   ```bash
   php tools/migration_inventory.php --check
   php RoyalPanel_1462026/core/module/admin/migrations/run_migration_cli.php --apply
   php RoyalPanel_1462026/core/module/admin/migrations/run_migration_cli.php --check
   php tools/schema_check.php
   ```

   The schema check validates baseline tables and columns, selected financial
   types, and critical index definitions. Older migration scripts are not
   automatically replayed: some include data repairs or external requests.
   Investigate any missing baseline structure on a restored copy before release;
   a passing schema check does not validate every historical data migration.
   The inventory check prevents newly added migration files from going
   unnoticed. Its historical-review list identifies files requiring assessment;
   being listed does not mean their changes or data repairs have been verified.
   The runner verifies critical gateway, outbox, referral, and API-key index
   definitions. It recreates a missing supported index, but stops if a named
   index has a different definition or existing rows prevent uniqueness. Inspect
   the data and index on a restored copy, reconcile duplicates, and plan any
   correction before retrying; do not drop an unknown index automatically.
   Order request keys and client-specific prices also require unique indexes.
   Duplicate `(client_id, order_request_key)` or `(client_id, service_id)` rows,
   nullable key columns, or conflicting named indexes stop their migrations.
   Reconcile duplicates using the business records on a restored copy; the
   migration will not select or delete a row on the operator's behalf. MySQL
   DDL can commit before a later check fails, so take a backup first.
   The payment-expiry migration extends the known three-value status enum to
   include status `4`. Unexpected enum definitions or invalid legacy values
   require review and reconciliation before it will change the column.
   The bonus-type migration preserves fixed (`1`) and percentage (`2`) rules;
   any other legacy value must be reconciled before conversion to the enum.
   Missing optional module definitions (IDs 7–14) are added disabled. Existing
   module statuses are preserved; a conflicting name or action at one of these
   IDs stops the migration for operator review.
   The new-install bootstrap also creates the core module controls (IDs 1–6)
   with statuses matching the initial panel settings. A conflicting existing
   core module aborts installation and rolls back the bootstrap.
   Existing panels receive missing core module records using their current
   settings. Existing records are preserved; invalid settings for a missing
   module stop the recovery for review.
   The child-panel claim migration widens the unique hostname claim to 253
   characters. It requires the known legacy column and unique index definitions;
   unexpected definitions stop the migration for review.
   The schema check also reviews existing child-panel claims, duplicate active
   domains, statuses, and owners without changing records. Resolve any reported
   row IDs on a restored copy before enabling traffic.

   Rehearse the migration against a restored production copy before deploying.
   The order, wallet, and client-specific price migrations convert monetary values to `DECIMAL(20,8)`;
   conversion rounds to eight fractional digits and cannot recover precision
   already lost to floating-point storage. Compare financial totals and sample
   records before and after conversion. MySQL DDL commits implicitly, so a
   failure can leave some columns converted; restore the tested backup if a
   rollback is needed, or correct the cause and rerun the idempotent migration.

5a. On a **fresh install only**, set `INSTALL_ADMIN_EMAIL`, `INSTALL_ADMIN_USERNAME`,
    `INSTALL_ADMIN_PASSWORD` (12+ characters), and `INSTALL_CURRENCY` (ISO code, e.g. MYR)
    in the CLI environment, then run `php tools/install.php`. Remove those variables
    afterward. This refuses to overwrite an existing panel. Registration starts disabled.

6. Configure the scheduler to run the cron manager through PHP CLI. Do not
   expose `/core/module/client/cron/` to the public internet. Confirm one cron
   manager instance only. Run scraper jobs under an operating-system supervisor
   that can limit their runtime and clean up their own descendant processes.
   The local-orders lock deliberately refuses overlap and does not kill a live
   lock holder; alert on prolonged lock ownership rather than deleting the lock
   file or terminating a process by a stale PID.
   For separate web and scheduler processes, `CRON_RUNTIME_DIR` may point to an
   existing absolute directory outside the web root. Configure the same shared
   directory for every scheduler worker and the web process; it must support
   cross-process `flock` and atomic rename. The scheduler needs write access,
   and the web process needs read access to its state file. Changing this path
   requires stopping all old workers first: workers using different lock paths
   cannot exclude each other. If unset, the historical project-root paths are
   retained. Do not assume host-local container volumes provide a distributed
   lock across machines.
7. Run the release gates below from the exact release revision. Any non-zero
   exit code blocks deployment.

   ```bash
   python tools/run_project_checks.py -- php tests/run_all_tests.php
   python tools/run_project_checks.py -- php tests/infrastructure_test.php
   python tools/run_project_checks.py -- php tests/deployment_rollback_test.php
   composer --working-dir=RoyalPanel_1462026 analyse
   npm --prefix RoyalPanel_1462026 ci
   python tools/run_project_checks.py -- npm test
   python tools/run_project_checks.py -- npm run test:all-features
   ```

   PHPStan currently covers selected shared payment, provider, rate-limit,
   page, cron and registered migration files listed in `phpstan.neon`; it is
   not yet a full application analysis. Install Composer development
   dependencies to run it.

8. Smoke-test HTTPS, login, a test payment callback, a test provider order,
   and cron health in staging before enabling production traffic.

   Fiuu initiation and automatic callback settlement are disabled pending a
   verified provider adapter and sandbox acceptance. Reconcile historical Fiuu
   payments manually against the provider. The replacement hosted adapter uses
   a Fiuu merchant ID, verification key, and notification secret; the old
   iPay88 merchant code/key fields are not compatible. Curlec callbacks now require the
   payment-link ID recorded at creation; older unbound payments require manual
   reconciliation rather than automatic credit. Never credit from callback
   fields without checking the provider's transaction records.
   For bound Curlec links, the expiry job checks the provider before expiring
   a pending payment; ambiguous or unverifiable responses require review.
   The Fiuu notification endpoint is disabled unless `FIUU_NOTIFICATION_MODE`
   is explicitly set to `sandbox` or `production`, and it accepts only merchant
   settings for the matching environment. Enable it only for an isolated sandbox
   during acceptance; the customer gateway remains disabled until that test and
   a deliberate release change are complete. Configure Fiuu's notification and
   callback URLs separately from the browser return URL.
   Stripe UGX payments created by an older release may contain an incorrectly
   scaled expected amount; reconcile any such pending payments against Stripe
   before adjusting records or retrying settlement.

## Operational requirements

- Rotate database, cron, payment-provider, and API credentials before go-live
  if they have ever been used in development.
- Monitor HTTP 5xx rate, queue age, cron duration/failure rate, database disk
  capacity, and provider error/rate-limit alerts.
- The admin health dashboard reports missing and overdue scheduled jobs. Its
  overdue allowance includes one full sequential cycle at the configured job
  timeouts; use external queue-age alerts for tighter operational thresholds.
- Verify database backups restore into a separate environment at least once.
- Keep a tested rollback revision and database backup for every deployment.

## Accounting and provider recovery

New deposits freeze their base credit, bonus and gateway minor units at checkout.
Apply the registered gateway-binding migration before deploying this code.
Historical pending rows without snapshots keep the legacy conversion behavior.
Referral storage failures roll back settlement; the gateway retry can then finish
both credits together. Monitor payment errors so these retries are acted on.

Orders marked `submission_uncertain` require reconciliation against the provider
before an administrator retries or refunds them. Never bulk-reset these rows to
`cronpending`: the provider may already have charged for the purchase. This also
applies to abandoned submission claims and failures to persist provider results.

Run `php tests/backend/run_behavior_tests.php` only with an isolated test database
server account permitted to create/drop disposable `royalpanel_backend_test_*`
databases. The runner creates and cleans its own fixtures; never grant those
privileges to the production web account.

## Continuation release requirements

See `docs/PRODUCTION_ACCEPTANCE.md` for the new shared-budget/builder migrations,
managed Stripe/Google SDKs, authenticated browser gate, and backup command.
The production limiter requires the migration before traffic is enabled.

### Active order duplicate keys

Before opening traffic on an upgraded database, run
`php tools/backfill_active_order_links.php --check`. If it reports missing keys,
back up the database and run it with `--apply`, then repeat `--check` and
`php tools/schema_check.php`. The tool fills only missing normalized links on
active orders using the application normalizer, in bounded batches. It leaves
invalid, oversized, or concurrently changed rows for manual reconciliation;
never substitute the historical migration's different normalization formula.
Quiesce order writes for the final checks.

### Payment-method audit upgrades

The registered payment-method prerequisite migration creates missing visibility
and audit structures before retired gateways are hidden. It refuses an existing
audit table with an incompatible definition: older migrations used numeric
method IDs while the current audit contract stores method identifiers as text.
Preserve the audit history, back up the database, and reconcile its identifiers
against the installation's payment-method records before changing that schema.
Do not drop the audit table to bypass the check.

### Order counter migration

The registered order-counter migration converts whole-valued legacy counters to
BIGINT. It preflights every target and refuses fractional values or floating
values outside the exact integer range instead of silently rounding. Back up and
rehearse on a copy; investigate and reconcile any reported column before retrying.
MySQL DDL commits independently, so keep traffic quiesced during migration.

### Builder publication history

Before upgrading an existing installation, run `php tools/builder_history_audit.php
--check` against a restored copy and review any missing, differing, or later
history entries with the site owner. The command reports aggregate counts and
never changes designs. A discrepancy needs investigation: do not blindly replay
the historical builder migrations, overwrite a live design, or fabricate a
history entry. Back up the live and historical records before reconciliation,
then repeat the audit on the intended deployment while publication is quiesced.
