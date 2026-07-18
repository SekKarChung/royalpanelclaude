# RoyalPanel production deployment

This guide is for a Linux server running Apache or Nginx. Do not deploy the
Windows/XAMPP development scripts or PHP's built-in development server.

## Required platform

- PHP 8.2 or newer (PHP 8.4 is recommended), with `curl`, `mbstring`,
  `openssl`, `pdo_mysql`, `xml`, `zip`, and `fileinfo` enabled.
- MariaDB 10.4+ or MySQL 8.0+, using InnoDB and `utf8mb4`.
- HTTPS terminated by Apache/Nginx or a trusted reverse proxy.
- A process scheduler that invokes the cron manager with PHP CLI.

## Release procedure

1. Build the release from a clean, committed Git revision. Do not copy a
   development working tree. `git status --porcelain` must produce no output.
2. Set the web-server document root to the repository's `public/` directory.
   No `core/`, `int/`, `logs/`, `tests/`, or root-level PHP source may be in
   the web root.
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
   RAPIDAPI_KEY=<only-if-used>
   ```

   `APP_TIMEZONE` must be an IANA timezone matching the database server (for
   example, `Asia/Singapore`); this prevents cron lease timestamps from being
   treated as stale. `int/config.php` refuses production startup without these
   values or on PHP versions below 8.2.
4. Give the web-service account write access only to `logs/`, `uploads/`,
   `.cron_locks/`, and the explicitly required Twig cache directory. Database
   credentials must not be used by the shell user or stored in this repository.
5. Back up the database, then run the migration runner with the same
   environment used in production:

   ```bash
   php core/module/admin/migrations/run_migration_cli.php
   ```

6. Configure the scheduler to run the cron manager through PHP CLI. Do not
   expose `/core/module/client/cron/` to the public internet. Confirm one cron
   manager instance only.
7. Run the release gates below from the exact release revision. Any non-zero
   exit code blocks deployment.

   ```bash
   php tests/run_all_tests.php
   php tests/infrastructure_test.php
   php tests/deployment_rollback_test.php
   npm ci
   npm test
   npm run test:all-features
   ```

8. Smoke-test HTTPS, login, a test payment callback, a test provider order,
   and cron health in staging before enabling production traffic.

## Operational requirements

- Rotate database, cron, payment-provider, and API credentials before go-live
  if they have ever been used in development.
- Monitor HTTP 5xx rate, queue age, cron duration/failure rate, database disk
  capacity, and provider error/rate-limit alerts.
- Verify database backups restore into a separate environment at least once.
- Keep a tested rollback revision and database backup for every deployment.
