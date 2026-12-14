#Requires -Version 5.1
<#
.SYNOPSIS
    Runs all k6 load testing scenarios sequentially.
.DESCRIPTION
    Seeds test data, runs each k6 scenario with cooldown periods,
    collects results, and runs baseline benchmarks around each scenario.
#>

$ErrorActionPreference = "Continue"
$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$ProjectRoot = Resolve-Path (Join-Path $ProjectRoot "..\..")
$K6Dir = Join-Path (Split-Path -Parent $MyInvocation.MyCommand.Path) "k6"
$K6Exe = Join-Path $K6Dir "k6.exe"
$ResultsDir = Join-Path (Split-Path -Parent $MyInvocation.MyCommand.Path) "results"
$BaseUrl = if ($env:BASE_URL) { $env:BASE_URL } else { "http://127.0.0.1:8080" }

# Colors
function Write-Info { param($msg) Write-Host "[INFO] $msg" -ForegroundColor Cyan }
function Write-Success { param($msg) Write-Host "[OK] $msg" -ForegroundColor Green }
function Write-Warn { param($msg) Write-Host "[WARN] $msg" -ForegroundColor Yellow }
function Write-Error { param($msg) Write-Host "[ERROR] $msg" -ForegroundColor Red }

Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  k6 Load Test Scenarios Runner" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan

# ---- Verify k6 ----
if (-not (Test-Path $K6Exe)) {
    # Try PATH
    $k6InPath = Get-Command "k6" -ErrorAction SilentlyContinue
    if (-not $k6InPath) {
        Write-Error "k6 not found. Run install_k6.ps1 first."
        exit 1
    }
    $K6Exe = "k6"
}
Write-Success "k6 found: $(& $K6Exe version)"

# ---- Verify PHP Server ----
try {
    $response = Invoke-WebRequest -Uri "$BaseUrl/" -UseBasicParsing -TimeoutSec 5
    if ($response.StatusCode -eq 200) {
        Write-Success "PHP server is running on $BaseUrl"
    }
} catch {
    Write-Error "PHP server is NOT running on $BaseUrl"
    Write-Info "Start it with: php -S 127.0.0.1:8080"
    exit 1
}

# ---- Seed Test Data ----
Write-Info "Seeding test data..."
$SeedScript = Join-Path (Split-Path -Parent $MyInvocation.MyCommand.Path) "seed_data.php"
$seedOutput = & php $SeedScript 50 2>&1
if ($LASTEXITCODE -ne 0) {
    throw "Fixture creation failed. Check the disposable database and previous fixture file."
} else {
    Write-Success "Test data seeded (50 users)"
}

# ---- Run Baseline ----
Write-Info "Running pre-load baseline..."
$BaselineScript = Join-Path (Split-Path -Parent $MyInvocation.MyCommand.Path) "benchmark_single.php"
& php $BaselineScript 2>&1 | Out-Null
Write-Success "Baseline complete"

# ---- Scenarios to run ----
$scenarios = @(
    @{ Name = "01 Stress Test"; File = "scenario_01_stress.js"; Desc = "25 VUs ramp-up, 5min steady" },
    @{ Name = "02 Spike Test"; File = "scenario_02_spike.js"; Desc = "5->100 VUs spike, 2min sustain" },
    @{ Name = "03 Soak Test"; File = "scenario_03_endurance.js"; Desc = "15 VUs for 30 minutes" },
    @{ Name = "04 API Load"; File = "scenario_04_api_load.js"; Desc = "50 VUs on API endpoints" },
    @{ Name = "05 Login Burst"; File = "scenario_05_login_burst.js"; Desc = "30 VUs login burst" }
)

$failed = $false

foreach ($scenario in $scenarios) {
    Write-Host ""
    Write-Host "──────────────────────────────────────────" -ForegroundColor Yellow
    Write-Info "Running: $($scenario.Name) — $($scenario.Desc)"
    Write-Host "──────────────────────────────────────────" -ForegroundColor Yellow

    $scriptPath = Join-Path $K6Dir $scenario.File
    if (-not (Test-Path $scriptPath)) {
        $failed = $true
        Write-Warn "Scenario file not found: $scriptPath — skipping"
        continue
    }

    $outJson = Join-Path $ResultsDir "k6_$($scenario.Name.Replace(' ','_').ToLower()).json"
    $outSummary = Join-Path $ResultsDir "k6_$($scenario.Name.Replace(' ','_').ToLower()).summary.txt"

    Write-Info "Output: $outJson"

    # Run k6
    $startTime = Get-Date
    & $K6Exe run `
        --out "json=$outJson" `
        --summary-export $outSummary `
        --quiet `
        $scriptPath 2>&1

    if ($LASTEXITCODE -eq 0) {
        Write-Success "$($scenario.Name) completed in $((Get-Date - $startTime).TotalMinutes.ToString('F1')) min"
    } else {
        $failed = $true
        Write-Warn "$($scenario.Name) finished with exit code $LASTEXITCODE"
    }

    # Cooldown between scenarios
    if ($scenario -ne $scenarios[-1]) {
        Write-Info "Cooldown 30 seconds..."
        Start-Sleep -Seconds 30
    }
}

# ---- Run Post-Load Baseline ----
Write-Info "Running post-load baseline..."
& php $BaselineScript 2>&1 | Out-Null
Write-Success "Post-load baseline complete"

# ---- Summary ----
Write-Host ""
Write-Host "==========================================" -ForegroundColor Green
Write-Host "  K6 SCENARIOS COMPLETE" -ForegroundColor Green
Write-Host "==========================================" -ForegroundColor Green
Write-Host ""
Write-Info "Results saved in: $ResultsDir"
Get-ChildItem $ResultsDir -Filter "k6_*.json" | ForEach-Object {
    Write-Host "  - $($_.Name)" -ForegroundColor Gray
}
Write-Host ""
Write-Info "To generate report, run: php tests/load_testing/generate_report.php"
if ($failed) { exit 1 }
