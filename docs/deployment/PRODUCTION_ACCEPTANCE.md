# Local verification and production acceptance

Use the exact revision, Composer lockfile, Node 22 and generated assets being
released. Work against explicitly configured disposable databases until staging
acceptance is available.

## Local release gates

Run these commands from the repository root after configuring an isolated test server.

```text
composer install --prefer-dist --no-interaction
composer validate --strict
composer audit
npm ci
npm audit
python tools/run_project_checks.py -- npm test
python tools/run_project_checks.py -- npm run test:all-features
python tools/run_project_checks.py -- node tests/load_testing/helpers_test.cjs
python tools/run_project_checks.py -- php tests/backend/managed_sdk_test.php
python tools/run_project_checks.py -- php tests/backend/provider_transport_test.php
python tools/run_project_checks.py -- php tests/backend/run_behavior_tests.php
npx playwright install chromium
python tools/run_project_checks.py -- python tests/theme_builder/run_release_fixture.py --customer-only
python tools/run_project_checks.py -- python tests/theme_builder/run_release_fixture.py
```

The customer check installs a new panel, enables registration and tests a signup
credit, a rejected deposit below the minimum and a local order. It verifies the
resulting database records and exact balance without contacting a gateway.
It then exercises Google signup and repeat login with a simulated identity,
followed by the public services catalog tests in Chromium.

The backend and isolated browser runners require DB_HOST, DB_USER and DB_PASS
for a test-server account allowed to create/drop disposable databases. They never
use DB_NAME as an existing application target. The builder runner also requires
installed Playwright Chromium (`npx playwright install chromium`). It creates a
random owner password, starts a local public-root server, prepares authenticated
state and runs database, snapshot HTTP and browser checks. Successful check artifacts are copied to a new system-temporary evidence directory; failed snapshots are retained there for inspection. These files can contain synthetic session credentials and should be protected and removed according to the test environment policy. The database and reserved
FixtureTest theme/static directory are cleaned afterward. A --grep option exists
for diagnosis; a filtered run does not establish a complete release pass.

Source-pattern tests are supplementary. The behavioral gates verify actual
settlement, concurrent duplicate callbacks, shared budgets, SDK calls, provider
responses, backup restoration and authenticated builder HTTP/UI operations.

## Deployment changes in this continuation

Run the registered migration runner with --apply, then --check and
`php tools/schema_check.php`, with the intended deployment's explicit environment.
Two new registered migrations create shared request_buckets storage and validate
then record the existing builder v7 schema. Do this before opening traffic.

Production authentication now defaults to AUTH_RATE_LIMIT_DRIVER=database.
File-based auth budgets are allowed only with APP_ENV=development. HTTP limiting
uses RATE_LIMIT_DRIVER=database; none/proxy remain explicit external-limiter
choices. The old non-atomic Redis branch has been removed. A missing/unavailable
budget store fails closed rather than silently removing limits. Configure
TRUSTED_PROXIES when a reverse proxy supplies client addresses.

Root Composer now owns active Stripe, Google, Guzzle and JWT dependencies as well
as Twig/PHPMailer. Stripe uses per-client keys and preserves the account's API
version by default; an explicit stripe_api_version in gateway extras takes
precedence. The fixture verifies version headers, checkout/retrieval shape and
signed/invalid webhook handling without contacting Stripe. These checks do not
replace a real sandbox checkout/callback.

Builder routes are separated into appearance_builder.php, included after the
existing appearance authorization. Direct routing to that implementation is
rejected. Canvas/phone-preview styles load from public assets/<theme>/.

## Backups and restoration

`php tools/backup.php <new-private-output-file>` uses the explicit DB environment.
The target must be a new file outside public/. Credentials are passed through a
private temporary option file and removed after the client exits; SQL contains
sensitive application data and belongs in private backup storage. Configure
MYSQL_DUMP_BINARY / MYSQL_CLIENT_BINARY if the clients are not on PATH. The backup
account must have the rights needed to dump tables, views, triggers, routines and
events. It should be separate from the production web account.

The automated drill dumps synthetic data, restores it into a different random
database, and verifies exact DECIMAL values, Unicode text, a view and a routine.
For production acceptance, repeat the drill against an approved encrypted backup
on the intended recovery environment, record restore duration and validate
application behavior. A local synthetic drill does not establish production RPO
or RTO. Rehearse application rollback with matching public assets and a database
backup; never restore over a live database as part of an automatic test.

## Load checks

Load seed scripts refuse databases outside royalpanel_load_test_* or
royalpanel_backend_test_*. k6 requires an explicit non-empty fixture user file and
never falls back to guessed credentials. Authentication is verified against a
protected page; an HTML 200 login error is counted as failure. Virtual users keep
stable identities and reuse verified sessions. The soak scenario uses aggregated
metrics instead of an unbounded per-request memory array.

k6 and a representative staging deployment are not available in this workspace.
Do not treat local PHP development-server timings as production capacity.
When available, run the existing stress/spike/soak/API/login scenarios with
BASE_URL targeting the approved isolated deployment. Include login_failures,
HTTP failures/429s, latency percentiles, queue age, cron lag, database contention,
CPU/memory/disk growth and accounting consistency in acceptance. Authentication
budgets remain enabled; expected throttling and failed authentication must be
reported separately from successful authenticated browsing.

## Still requires the target environment

Verify real gateway/provider sandboxes, mail/SMS delivery, Apache/Nginx + PHP-FPM
configuration, HTTPS and proxy headers, upload aliases and execution denial,
font CORS in sandboxed previews, restore/rollback operations, alert delivery and
sustained workloads. Complete real-phone and first-owner acceptance. Local
browser and database tests supply evidence for local behavior, not these results.

## Container health probe

The web container probes `/container-health` through Nginx and PHP-FPM, including
a database connection and query. Nginx permits this path only from its own
loopback interface; external monitoring should use the configured public health
route and separate database/cron alerts. A failing probe marks the container
unhealthy; it does not itself restart an unhealthy container under Compose.
