# RoyalPanel release verification — 14 December 2026

**Decision — proceed to isolated staging. Keep public traffic, real deposits and paid orders disabled.**

This report covers local changes on top of `e7514efe`. It supersedes the earlier assessment of that revision for the issues listed below. The changes are in the working tree. Include the new browser files, licenses and test fixtures in the revision sent to CI. No deployment was performed.

## What changed and how it was checked

| Area | Result |
| --- | --- |
| Fresh installs and upgrades | The schema imports on MySQL 8.4.9 and MariaDB 10.4.32. Two migration applications, migration check and schema check passed on each. All 35 registered entries passed on MySQL with a restricted application account. |
| Password and verification links | An interrupted timestamp migration can now recover. Historical tokens without a creation time stayed undated. A 61-minute-old password link was rejected. Two concurrent attempts with a new link produced one success and revoked prior authentication state. |
| Wallet, callbacks and orders | All 30 financial fixture checks passed. Twenty concurrent simulated callbacks credited the wallet and referral once. Tests covered the exact credit limit, one unit beyond it, duplicate orders, refunds, provider uncertainty and synthetic backup restoration. |
| Public and owner startup | A clean production Composer install passed platform checks. An account limited to SELECT, INSERT, UPDATE and DELETE passed credential preflight and served the home, admin, services and health routes with HTTP 200. Disabled signup returned 404. The installer now creates the system menus. |
| Customer flow | On both database engines, Chromium registered and signed in a customer, rejected a below-minimum payment and submitted one local order. A MYR 10.00 promotional credit minus MYR 0.20 left MYR 9.80. The test verified the rows and balance. Simulated Google signup and repeat login passed. |
| Service catalog | All eight Chromium checks passed on each engine with external browser requests blocked. The public page no longer asks for an authenticated list. Desktop and mobile detail dialogs work with locally hosted jQuery and Bootstrap. |
| Currency | The optional currency test requires a populated catalog. After importing 146 currencies from the public Floatrates feed alongside the base currency in a disposable MySQL database, conversion, rebase and rollback passed. Fresh panels start with one base currency. |
| Editor | MySQL rejected the old publishing lock names. The new names fit the 64-character limit. All 143 Chromium tests passed in the full rerun after the lock fix. Five targeted tests also passed after the later customer template and asset changes, including publishing and the first-owner workflow. |
| Dependencies and checks | Composer validation, Composer audit, npm clean install and npm audit passed. The previous 22 Composer advisories were absent from the updated lock. All 40 local check commands passed, including configured PHPStan analysis, npm test, the feature suite and asset checks. PHP syntax checks passed. |

## Scope and remaining work

Tests ran on Windows with PHP 8.3, Node 22, Python 3.12, Chromium and disposable loopback databases. Test copies used dedicated PDO ports and restored the repository's test script aliases. The MariaDB test server logged an Aria checkpoint error during shutdown. After restarting, the schema check and all 77 application table checks passed. Repeat restart and restore testing on the intended database host.

The existing theme uses Bootstrap 4. The local bundle pins 4.6.2 and Popper 1.x for compatibility. Both are deprecated. Plan a tested migration to supported UI dependencies. Other optional third-party resources still require network access.

## Before accepting live traffic

1. Run both CI jobs from the exact release commit. Verify the Linux container build, MySQL 8.0 import, Nginx, PHP-FPM, HTTPS, private uploads and scheduler health. Docker was unavailable locally. The build context check alone cannot verify the running stack.
2. Restore a sanitized production backup with its uploads, apply migrations twice, check wallet and order totals, and rehearse rollback. Confirm recovery time and acceptable data loss.
3. With each enabled merchant and provider sandbox, verify settlement, duplicate callbacks, failed and uncertain submissions, cancellation, partial refunds and reconciliation. Confirm real mail delivery, account recovery and Google sign-in on the staging domain.
4. Run sustained and peak loads with realistic concurrency. Record response latency, failed requests, cron and queue delays and ledger totals. Verify monitoring and alert delivery. Exercise the separate ordering worker if it will be enabled.

See the [acceptance procedure](../deployment/PRODUCTION_ACCEPTANCE.md) for local commands and operational checks.
