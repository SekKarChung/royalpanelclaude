# Full authenticated browser release suite for the theme builder.
# Runs against the isolated FixtureTest app on port 8011 (database
# royalpanel_builder_test). The live user app on 8005 is never touched.
#
# Usage (from the repository root):
#   pwsh -File ..\tools\run-builder-e2e.ps1
$ErrorActionPreference = 'Stop'
$Repo = Split-Path -Parent $PSScriptRoot
Set-Location $Repo

$env:APP_ENV = 'development'
$env:DB_HOST = 'localhost'
$env:DB_NAME = 'royalpanel_builder_test'
$env:DB_USER = 'root'
$env:DB_PASS = ''
$env:CRON_SECRET_KEY = 'fixture-secret'
$env:APP_TIMEZONE = 'UTC'
$env:THEME_BUILDER_TEST_DSN = 'mysql:host=localhost;dbname=royalpanel_builder_test'
$env:THEME_BUILDER_TEST_DB_USER = 'root'
$env:THEME_BUILDER_TEST_DB_PASS = ''
$env:THEME_BUILDER_MUTATION_TESTS = '1'
$env:THEME_BUILDER_BASE_URL = 'http://127.0.0.1:8011'
$env:THEME_BUILDER_STORAGE_STATE = Join-Path $Repo '.eb_state_8011.json'

# Fixture rows must exist before the mutation suites start.
php tests/theme_builder/fixture_database.php --seed
if ($LASTEXITCODE -ne 0) { throw 'fixture_database --seed failed' }

npx playwright test -c tests/theme_builder/playwright.config.js --reporter=line
exit $LASTEXITCODE
