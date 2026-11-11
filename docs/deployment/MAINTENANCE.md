# Maintenance and release contracts

Payment settlement is shared by web callbacks and standalone workers. Currency
configuration comes from `settings.site_currency` through `payment_contract.php`;
never infer it from whether a web helper is loaded. New deposits persist credit,
bonus and gateway minor-unit snapshots. Referral and deposit writes commit together.

Provider `add` requests are purchases. A missing ID, invalid response, abandoned
claim or persistence failure is an unknown outcome. Preserve `submission_uncertain`
until the provider's history is reconciled. Do not automatically resubmit or refund.

Install maintained PHP dependencies with the root Composer lockfile. The root
loader takes priority over legacy libraries. Twig, PHPMailer, Stripe and Google (including Guzzle/JWT) are managed there.
Checked-in SDKs for retired/disabled gateways remain quarantined from new payment
initiation and need compatibility-tested migrations before reactivation.
Never hand-edit Composer metadata to claim a different installed version.

Canonical frontend files live in assets/ and core/temp/client/. Build with
`npm run build:builder` and `php copy_theme_assets.php`. Verify with their --check
modes. Generated application copies must not be edited independently. Existing font and
datepicker vendor mirrors are preserved explicitly; upgrade those as vendor assets.

Use behavioral tests for accounting, auth, provider outcomes and installation.
Source-pattern checks are supplementary. The backend runner uses a different,
random disposable database for each destructive fixture and cleans it afterward.

The appearance controller delegates builder routes to a guarded implementation
module; provider transports share one implementation. The services/settings
controllers and builder editor remain
legacy architecture. Extract one responsibility at a time with matching HTTP and
browser coverage; retain endpoint and template contracts. Their complete
restructuring is not represented as finished by this remediation.

Local passing checks do not replace staging gateway/provider acceptance, PHP-FPM
and web-server verification, production-backup restoration or sustained load tests. Production budgets now
share atomic database state; verify the target database capacity and proxy setup.
See PRODUCTION_ACCEPTANCE.md for the isolated release runner and deployment changes.
