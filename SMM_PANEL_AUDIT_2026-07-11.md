# RoyalPanel SMM Panel Audit

Date: 2026-07-11
Environment tested: local PHP 8.0.30 / MariaDB 10.4.32 at `127.0.0.1:8080`
Verdict: **NOT READY FOR PRODUCTION**

## Executive summary

The public panel is broadly usable and responsive, and the repository has no PHP or first-party JavaScript syntax failures. Public navigation, services filtering, the service detail modal, clipboard behavior, mobile layout, security headers, and route protection were exercised. Several real defects were fixed during the audit.

Production release is still blocked by exposed credentials in tracked logs, incompatible payment-expiry schema, unsafe legacy payment callbacks, and live order/payment data that requires reconciliation. Authenticated customer/admin workflows also require a controlled test account and CAPTCHA-safe staging configuration before they can be certified end to end.

## Release-blocking findings

### P0 — Provider credential present in tracked logs

- `php_errors.log` contains a plaintext provider API credential and provider balance data.
- Several log files remain Git-tracked even though `*.log` is now ignored. Ignoring a tracked file does not remove it from the repository or history.
- The credential value is intentionally omitted from this report.

Required action:

1. Rotate/revoke the exposed provider API credential immediately.
2. Remove sensitive log files from Git's index and purge them from repository history.
3. Review every provider/payment secret that may have appeared in old logs.
4. Add centralized log redaction and a secret scanner to CI and pre-commit checks.

### P0 — Payment expiry cannot work with the current database schema

- `expire_payments.php` writes `payment_status = 4` for expired payments.
- The installed database only permits `ENUM('1','2','3')`.
- 58 pending payments older than 24 hours remain unresolved, totaling 695 in configured amount.
- An idempotent migration was added at `core/module/admin/migrations/payment_expiry_status_003.php`; it preserves all rows and only adds status `4`.
- The migration was not applied automatically because enabling expiry can cause those 58 financial records to be changed by the next cron run. They must first be checked against gateway dashboards and callbacks.

Required action:

1. Reconcile the 58 pending payments with each gateway.
2. Back up the database.
3. Apply only the new payment-expiry migration through the controlled deployment process.
4. Run the expiry job once and verify its structured result and affected-row count.

### P0 — Disabled legacy payment callbacks are forgeable if enabled

The following disabled handlers must not be enabled in their present form:

- `flutter.php` trusts callback status/reference data without signature or server-to-server verification and has no reliable idempotency barrier.
- `gbprimepay.php` trusts the posted result/reference without signature or remote verification and uses stale absolute balance logic.
- `payumoney.php` calculates a hash but does not compare it; it also accepts the callback-supplied salt.

Current database configuration shows these handlers disabled, reducing immediate exposure. Before re-enabling any gateway, implement official provider verification, immutable amount/currency checks, a unique gateway transaction constraint, and a single atomic credit transaction.

### P1 — Order/provider integrity backlog

- 5 pending API orders are in an exact stalled queue-marker state.
- 149 orders have been pending for more than one hour.
- 122 orders have been in progress for more than 24 hours; 1 has been processing for more than 24 hours.
- 1,963 orders reference deleted/missing services. This includes 40 pending and 122 in-progress orders, so it is not only historical data.
- 1,208 orders have a non-positive quantity; 1,207 are canceled and 1 is completed.

Required action: reconcile active affected orders, preserve immutable service/provider snapshots on new orders, stop hard-deleting referenced services, and add an exception dashboard with alerts.

### P1 — Payment integrity anomalies

- One payment references a missing client.
- One completed payment has a negative amount.
- Pending-over-24-hour breakdown: ToyyibPay 22, SenangPay 11, Curlec 10, Billplz 9, Fiuu 5, Payeer 1.

These records were not changed during testing. They require transaction-by-transaction reconciliation before automated cleanup.

## Defects fixed during this audit

1. **Mass-order authorization leak:** unauthenticated `/massorder` sent a redirect but continued rendering the full protected page. Redirect branches now terminate. Verification: response changed from a 56,692-byte protected body to a two-byte redirect response.
2. **Authentication redirect fall-through:** redirect paths in `auth.php`, `signup.php`, and `resetpassword.php` now terminate consistently, including uppercase `Header(...)` calls missed by the old test.
3. **Provider-status information exposure:** admin AJAX no longer treats `get_provider_status` as a public action. It now requires an authenticated admin; the read-only poll remains CSRF-exempt for existing admin clients.
4. **Cron HTTP authentication:** PHP's built-in `cli-server` is no longer treated as trusted CLI execution by the expiry job.
5. **Cron observability:** an overlap-lock skip now returns structured `skipped` JSON instead of an empty success response.
6. **Homepage console warning:** order-form initialization exits quietly on pages without the order controls. Both served asset trees were synchronized.
7. **Services clipboard failure:** service-ID copy now has an awaited fallback when the Clipboard API is unavailable. The services browser suite now passes 8/8.
8. **Ticket attachment DOM XSS risk:** filename rendering no longer uses `innerHTML`; DOM nodes and `textContent` are used. Inline attachment code was removed in favor of the external asset.
9. **Regression-test loopholes:** authentication and mass-order contract tests now require redirect termination instead of allowing unsafe fall-through; header matching is case-insensitive.
10. **Payment expiry migration:** added an idempotent schema migration supporting status `4` without touching existing payment rows.

## Functional and technical verification

### Automated checks

| Check | Result |
|---|---:|
| First-party PHP syntax | 493/493 passed |
| Non-minified JavaScript syntax | 90/90 passed |
| ESLint builder checks | Passed |
| Services Playwright suite | 8/8 passed |
| Authentication contract | 21/21 passed |
| Mass-order contract | 12/12 passed |
| Ticket contract | 22/22 passed |
| Financial race-condition suite | 29/29 passed |
| Cron overlap/deadlock static suite | 42/42 passed |
| UX resiliency static suite | 333 checks passed |

Important: several repository “go-live” tests are shallow pattern checks. Their green result does not override the live schema/data/security failures in this report.

### Public route and browser checks

- Working: `/`, `/services`, `/blog`, `/terms`, `/api`, `/faq`, `/signup`, `/resetpassword`, `/admin`, `/health`.
- Missing: the footer links to `/contact`, but the route returns 404.
- Unknown routes correctly return 404.
- Protected customer routes redirect to logout/root when unauthenticated.
- Direct probes for configuration, Git metadata, tests, package metadata, and cron PHP files were blocked.
- Desktop and 390×844 mobile checks found no horizontal page overflow or broken images on the tested pages.
- Security headers include CSP, frame protection, MIME sniffing protection, referrer policy, and permissions policy. HSTS is appropriately absent on local HTTP and must be verified on production HTTPS.
- Session cookies on local HTTP were `HttpOnly` and `SameSite=Lax`; production HTTPS must also set `Secure`.

## Remaining product and engineering issues

### Services page performance

- `/services` transfers about 4.27 MB and renders 1,185 active services/2,493 controls in one document.
- The E2E test is named “under 1.2MB” but actually permits nearly 5 MB, hiding the regression.
- Marketing copy says “5000+ LIVE SERVICES” while the database has 1,444 total and 1,185 active services.

Recommendation: use server-side query/filter/pagination or virtualized rendering, return service detail on demand, set a truthful performance budget (for example initial HTML under 500 KB), and make marketing counts dynamic.

### Broken/incomplete UX and accessibility

- `/contact` is missing despite a footer link.
- FAQ has the generic title `Page` and no page-level heading.
- Most customer pages lack a `<main>` landmark.
- Homepage has 2 unlabeled controls; signup has 10; reset-password has 5.
- CAPTCHA was present and was not bypassed during testing.

Recommendation: add the contact page or remove its link, provide unique titles and one `<h1>`, label every form control, add main landmarks, then run axe/WCAG keyboard and screen-reader checks.

### API/schema contract drift

- The new-order AJAX endpoint still constructs a legacy HTML fragment while the newer UI consumes typed service data. A contract test correctly reports this mixed response model.
- The child-panel test expects `panel_domain VARCHAR(253)` while both the installed schema and migration use `VARCHAR(191)`.

Recommendation: migrate all consumers to one typed JSON contract, remove server-generated field HTML after compatibility coverage, and standardize the child-panel domain length in schema, migration, validation, and tests.

### Cron operations

- Cron state stopped updating during the audit and the existing local server process is not running a cron manager worker.
- A cron manager can currently record a transport-level success even when a job reports no useful work.
- `CronLock` may forcibly kill a live process after a fixed five-minute file age, which can terminate a legitimate long job.

Recommendation: supervise the cron manager as a separate service, alert on heartbeat age and repeated `skipped`/empty results, use per-job runtime limits, and avoid killing a live PID solely because a file is old.

### Deployment/repository hygiene

- The supplied quick-start document contains mojibake and claims PHP 8.2.12, while the tested runtime is PHP 8.0.30.
- `status_royalpanel.ps1` references an older `RoyalPanel_1192025` path.
- Root and `public/` asset copies can drift; this caused a first fix to appear ineffective until both were synchronized.
- CSP still permits `unsafe-inline` scripts/styles.
- The working tree was already highly dirty before this audit, so unrelated user changes were preserved and no reset/cleanup was attempted.

Recommendation: define the supported PHP version, fix runbooks/scripts, build assets from one source of truth, compare generated asset hashes in CI, gradually remove inline code, and start releases only from a reviewed clean commit.

## Authentication coverage limitation

Live authenticated user, admin, order placement, add-funds, ticket submission, API-key management, child-panel provisioning, and settings mutations were not certified end to end. The environment did not provide dedicated test credentials and login/signup are CAPTCHA-protected. Static contracts and database checks covered these areas, but a staging account plus sandbox gateway/provider credentials is required for safe live workflow testing.

## Recommended release sequence

1. Rotate the exposed credential and purge tracked log secrets.
2. Keep the three unsafe legacy gateways disabled.
3. Reconcile stale/anomalous payments and orders.
4. Back up the DB, apply `payment_expiry_status_003.php`, and verify the expiry cron.
5. Restore a supervised cron worker and heartbeat alerting.
6. Run authenticated staging E2E tests for customer and admin workflows.
7. Fix `/contact`, accessibility labels/headings, and the services payload budget.
8. Re-run the complete suite from a clean release candidate and perform a focused external penetration test before production.
