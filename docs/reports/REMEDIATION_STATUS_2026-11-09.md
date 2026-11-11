# Production-readiness remediation — 9 November 2026

Implemented locally; no production database or deployment was changed.

## Implemented

- Correct SDK paths for payment initiators, including active Stripe checkout.
- A shared payment contract resolves base currency from settings.site_currency in both web and cron contexts.
- New payments freeze credit, bonus and exact gateway minor units. Historical pending payments retain their prior fallback behavior.
- Deposit, bonus and referral accounting commit together. Referral storage failures roll back settlement so a retry can recover exactly once.
- Malformed/missing provider outcomes, abandoned claims and persistence exceptions are held for reconciliation instead of automatic repurchase. Integer provider-ID columns receive zero for an absent ID.
- TLS verification enabled in active provider, local-automation and SMS clients; provider adapters no longer follow redirects automatically. Error text is captured before closing the transport.
- Fresh-install CLI creates mandatory settings, currency, language, theme and initial-owner rows, refuses existing installations, hashes passwords, and starts with registration disabled.
- Correct migration invocation, migration/schema validation and disposable behavioral fixtures added to CI. The previously stale migration fixture now passes.
- Root Composer manifest/lock governs active Twig 3.30.0 and PHPMailer 6.12.0. Legacy cron mailer delegates to the managed loader. Twig template whitespace handling updated for compatibility.
- npm lockfile updated; managed PHP and npm advisory checks pass.
- Retired payment implementation removed (roughly 1,600 unreachable lines); duplicated cron mailer removed (roughly 4,800 lines).
- Deployment assets synchronized; builder and shared asset scripts support a check mode, enforced in CI. Handler audit now fails when handlers are absent or literal SDK paths are broken.
- Maintenance contracts and deployment/reconciliation procedures documented.

## Verified locally

- npm test and npm run test:all-features: passed.
- Provider resiliency release gate and payment-handler audit: passed.
- Disposable backend suite: migration apply/check/reapply, concurrent reset, receipt authorization, migration failure recording, settlement rejection/idempotency, frozen credit/bonus, referral failure/retry, fresh installation and one provider submission across three cron runs: passed.
- Same backend suite with UTC application timezone as configured in CI: passed.
- PHP syntax: 28 changed/new PHP files passed; source whitespace checks passed.
- Composer validation/audit and npm audit: passed, no advisories in managed dependency sets.
- Fresh installation via the documented CLI, login, seven customer pages and four admin pages: HTTP 200, no uncaught browser page errors in the smoke run. An initial 401 and an unsupported 404 AJAX request were recorded; this does not establish every widget is functional.
- Test databases and local web servers cleaned up. Existing untracked user files were preserved.

## Continuation completed locally

- Provider transports now share one bounded implementation with preserved web/cron return contracts, actual Retry-After handling, protocol restrictions and explicit uncertain-outcome responses.
- Active Stripe and Google integrations now use root Composer dependencies (Stripe 22.1.0, Google API Client 2.20.1 with managed Guzzle/JWT). Legacy active autoloader references were removed. Stripe account API-version behavior is preserved unless explicitly configured. Checkout/retrieve/webhook/version and Google OAuth setup contracts pass against fixtures.
- Production authentication and HTTP budgets now use atomic database state shared by application hosts. A concurrency-discovered first-request deadlock was fixed; exactly five of twenty competing requests are admitted. Storage failure is closed; development file budgets remain explicit.
- Builder HTTP implementation moved from appearance.php into guarded appearance_builder.php, reducing the parent controller from about 5,850 to about 2,240 lines. Direct routing to the extracted module is denied.
- A registered migration validates and records builder schema version 7 on fresh installations. Preview/canvas CSS URLs now reference deployed public assets.
- Real browser testing fixed selection of uneditable icons inside editable buttons and insertion buttons intercepting real content. The repeated-publish integration test now creates a genuinely changed draft before asserting a new history record.
- A portable isolated release runner provisions a new database, owner and authenticated browser state; runs required database/snapshot HTTP/browser gates; and cleans up its reserved theme/static files and database. CI now includes this gate on Node 22.
- A private backup command and isolated restoration drill were added. Exact decimal/Unicode rows, a view and a stored routine survive restoration into a different disposable database.
- Twenty concurrent deposit callbacks now have behavioral coverage: one settlement, one wallet credit and one referral award.
- Load fixtures refuse application databases and missing credentials, use modern password hashes, and cannot count a failed HTML login page as successful authentication. Verified virtual-user sessions are reused, and the soak script no longer keeps an unbounded request-history array. Helper behavior passes a local mocked-runtime test.

## Continuation verification

- Full authenticated builder browser suite: **97 passed**, no skipped cases in the final full run (9.6 minutes).
- Required builder database and snapshot HTTP checks: passed, including authenticated snapshot creation, anonymous retrieval, method/CSP restrictions and byte-identical snapshots after edits.
- Disposable backend suite: passed, including migration checks, reset/receipt authorization, wallet/referral concurrency, provider submission, shared limiter concurrency and backup/restore.
- Managed SDK and provider transport fixtures: passed.
- npm test, npm run test:all-features, provider resiliency gate and payment-handler audit: passed.
- Composer validation/audit and npm audit: passed; no reported advisories in the managed dependency sets.
- Syntax checks on 61 changed/new PHP files and source whitespace checks: passed.
- Final browser evidence: `artifacts/builder-release-1f8da169/` (ignored local evidence).

## Remaining work and release limits

The user chose continued local verification; no staging deployment or live credentials were used.
Real gateway/provider sandboxes, production Apache/Nginx + PHP-FPM/HTTPS/proxy and
upload/CORS configuration, live mail/SMS/alert delivery, production-backup
restoration and rollback timing, real-phone/owner acceptance, and representative
sustained load still require the target environment. k6 is not installed here;
load helpers were validated locally without claiming a production capacity result.

The 13,000-line editor and large services/settings controllers still need further
incremental decomposition. Extracting the builder HTTP module and sharing provider
transport are completed structural improvements, not a claim that the entire
legacy architecture has been rewritten. SDK trees for disabled/retired payment
methods remain; do not re-enable those methods without their own contract tests
and managed dependency migrations.

See PRODUCTION_ACCEPTANCE.md for commands, deployment changes and the remaining
acceptance work. Apply the registered migrations and Composer install before
opening traffic; the new production limiter requires request_buckets storage.
