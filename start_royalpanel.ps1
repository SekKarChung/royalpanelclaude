#Requires -Version 5.1
<#
.SYNOPSIS
    RoyalPanel Complete Startup Script
    Kills old processes, verifies DB, starts app and cron jobs

.DESCRIPTION
    - Stops only what this launcher owns: the listener on port 8080 and
      the cron manager started from this project folder (other PHP apps
      and Apache are left running)
    - Checks for port conflicts on 8080
    - Verifies PHP and MySQL availability
    - Tests database connection
    - Starts PHP built-in web server on port 8080
    - Starts cron manager for all scheduled jobs
#>

$ErrorActionPreference = "Stop"

# Colors
function Write-Info { param($msg) Write-Host "[INFO] $msg" -ForegroundColor Cyan }
function Write-Success { param($msg) Write-Host "[OK] $msg" -ForegroundColor Green }
function Write-Warn { param($msg) Write-Host "[WARN] $msg" -ForegroundColor Yellow }
function Write-Error { param($msg) Write-Host "[ERROR] $msg" -ForegroundColor Red }

$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$ServerPort = 8080

Write-Host ""
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  RoyalPanel - Complete Startup" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host ""

# ==========================================
# STEP 1: Kill old processes
# ==========================================
Write-Host "=== Step 1: Cleaning up old processes ===" -ForegroundColor Yellow
Write-Host ""

$processesKilled = 0

# Only processes that belong to this launcher are stopped. Other PHP apps
# on this machine (other ports, other folders) are left running.

# 1) The PHP web server this script starts: whatever listens on $ServerPort.
$portOwnerIds = @(Get-NetTCPConnection -LocalPort $ServerPort -State Listen -ErrorAction SilentlyContinue |
    Select-Object -ExpandProperty OwningProcess -Unique)
if ($portOwnerIds.Count -gt 0) {
    foreach ($ownerId in $portOwnerIds) {
        $owner = Get-Process -Id $ownerId -ErrorAction SilentlyContinue
        if ($owner) {
            Write-Info "Stopping the process on port $ServerPort ($($owner.ProcessName), PID: $ownerId)..."
            Stop-Process -Id $ownerId -Force -ErrorAction SilentlyContinue
            $processesKilled++
        }
    }
} else {
    Write-Success "Port $ServerPort has no listener"
}

# 2) The cron manager this project started earlier (matched by this folder's path).
$cronScriptPath = Join-Path $ProjectRoot "core\module\client\cron\cron_manager.php"
# Matches the absolute path, or the relative path used when PHP runs from the project folder.
$cronPattern = "(?i)(" + [regex]::Escape($cronScriptPath) + '|(^|\s)"?core[\\/]module[\\/]client[\\/]cron[\\/]cron_manager\.php"?(\s|$))'
$ownCronProcs = @(Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.CommandLine -and $_.CommandLine -match $cronPattern })
foreach ($cronProc in $ownCronProcs) {
    Write-Info "Stopping the cron manager for this project (PID: $($cronProc.ProcessId))..."
    Stop-Process -Id $cronProc.ProcessId -Force -ErrorAction SilentlyContinue
    $processesKilled++
}
if ($ownCronProcs.Count -eq 0) {
    Write-Success "No cron manager from this project is running"
}

# 3) Apache and XAMPP/WAMP are not stopped here; report them only.
$apacheProcs = Get-Process -Name "httpd", "apache" -ErrorAction SilentlyContinue
if ($apacheProcs) {
    Write-Warn "Apache is running ($($apacheProcs.Count) process(es)). This launcher leaves it alone; stop it from XAMPP if it blocks the app."
}
$xamppProcs = Get-Process -Name "xampp-control", "wampmanager" -ErrorAction SilentlyContinue
if ($xamppProcs) {
    Write-Warn "Found XAMPP/WAMP controller running. You may want to stop services from there."
}

Write-Host ""

# ==========================================
# STEP 2: Check port conflicts
# ==========================================
Write-Host "=== Step 2: Checking port $ServerPort ===" -ForegroundColor Yellow
Write-Host ""

$portInUse = netstat -ano | Select-String ":$ServerPort.*LISTENING"
if ($portInUse) {
    # Step 1 already stopped this launcher's own listener. Anything still
    # listening belongs to another program, so it is reported, not killed.
    Write-Error "Port $ServerPort is still in use by another program. RoyalPanel was not started."
    Write-Host ""
    Write-Host "Conflicting process:" -ForegroundColor Red
    $portInUse | ForEach-Object { Write-Host "  $_" }
    Write-Host ""
    Write-Host "Stop that program yourself, or change `$ServerPort at the top of this script." -ForegroundColor Yellow
    exit 1
} else {
    Write-Success "Port $ServerPort is available"
}

Write-Host ""

# ==========================================
# STEP 3: Find PHP
# ==========================================
Write-Host "=== Step 3: Locating PHP ===" -ForegroundColor Yellow
Write-Host ""

$PhpPath = $null
# RoyalPanel needs PHP 8.2+ (composer.json). ROYALPANEL_PHP overrides the search.
$phpCandidates = @()
if ($env:ROYALPANEL_PHP) {
    $phpCandidates += $env:ROYALPANEL_PHP
}
$phpCandidates += @(
    "C:\xampp\php\php.exe",
    "C:\wamp64\bin\php\php.exe",
    (Join-Path $env:LOCALAPPDATA "Programs\Php\php.exe")
)

function Test-PhpMinVersion {
    param([string]$Exe)
    try {
        $id = (& $Exe -r "echo PHP_VERSION_ID;") 2>$null
        return ([int]("$id".Trim()) -ge 80200)
    } catch {
        return $false
    }
}

# Check WAMP subdirectories
if (Test-Path "C:\wamp64\bin\php") {
    $wampPhp = Get-ChildItem "C:\wamp64\bin\php" -Directory | Sort-Object Name -Descending | Select-Object -First 1
    if ($wampPhp) {
        $phpCandidates += Join-Path $wampPhp.FullName "php.exe"
    }
}

foreach ($candidate in $phpCandidates) {
    if (Test-Path $candidate) {
        if (Test-PhpMinVersion $candidate) {
            $PhpPath = $candidate
            break
        }
        Write-Warn "Skipping $candidate (older than PHP 8.2)"
    }
}

# Fallback to PATH
if (-not $PhpPath) {
    $phpInPath = Get-Command php -ErrorAction SilentlyContinue
    if ($phpInPath -and (Test-PhpMinVersion $phpInPath.Source)) {
        $PhpPath = $phpInPath.Source
    }
}

if (-not $PhpPath) {
    Write-Error "No PHP 8.2+ found!"
    Write-Host "Install PHP 8.2 or newer, or set ROYALPANEL_PHP to its php.exe." -ForegroundColor Yellow
    exit 1
}
Write-Success "PHP found: $PhpPath"
$phpVersion = & $PhpPath -v | Select-Object -First 1
Write-Host "  Version: $phpVersion" -ForegroundColor Gray

Write-Host ""

# ==========================================
# STEP 4: Check MySQL/MariaDB
# ==========================================
Write-Host "=== Step 4: Checking MySQL ===" -ForegroundColor Yellow
Write-Host ""

$mysqlRunning = Get-Process -Name "mysqld", "mariadbd" -ErrorAction SilentlyContinue
if ($mysqlRunning) {
    Write-Success "MySQL/MariaDB is running (PID: $($mysqlRunning[0].Id))"
} else {
    Write-Warn "MySQL/MariaDB is NOT running!"
    Write-Host ""
    Write-Host "Attempting to start MySQL..." -ForegroundColor Cyan

    # Try XAMPP mysql_start.bat
    $xamppMysqlStart = "C:\xampp\mysql_start.bat"
    if (Test-Path $xamppMysqlStart) {
        Write-Info "Starting MySQL via XAMPP..."
        Start-Process $xamppMysqlStart -WindowStyle Hidden
        Start-Sleep -Seconds 5

        $mysqlRunning = Get-Process -Name "mysqld", "mariadbd" -ErrorAction SilentlyContinue
        if ($mysqlRunning) {
            Write-Success "MySQL started successfully!"
        } else {
            Write-Error "Failed to start MySQL. Please start it manually from XAMPP Control Panel."
            exit 1
        }
    } else {
        # Try starting service with elevated prompt
        Write-Info "Attempting to start MySQL service (requires admin)..."
        try {
            Start-Process powershell -ArgumentList "-Command", "Start-Service mysql" -Verb RunAs -Wait
            Start-Sleep -Seconds 3

            $mysqlRunning = Get-Process -Name "mysqld", "mariadbd" -ErrorAction SilentlyContinue
            if ($mysqlRunning) {
                Write-Success "MySQL service started!"
            } else {
                Write-Error "Failed to start MySQL service."
                exit 1
            }
        } catch {
            Write-Error "Could not start MySQL. Please start it manually."
            Write-Host "  - XAMPP Control Panel (click Start on MySQL)" -ForegroundColor White
            Write-Host "  - Or run as Administrator: net start mysql" -ForegroundColor White
            exit 1
        }
    }
}

Write-Host ""

# ==========================================
# STEP 5: Test Database Connection
# ==========================================
Write-Host "=== Step 5: Testing Database Connection ===" -ForegroundColor Yellow
Write-Host ""

$dbTestScript = Join-Path $ProjectRoot "tools\db_check.php"
if (Test-Path $dbTestScript) {
    $dbOutput = & $PhpPath $dbTestScript 2>&1
    Write-Host $dbOutput -ForegroundColor White

    if ($dbOutput -match "DB CONNECTED SUCCESSFULLY") {
        Write-Success "Database connection verified!"
    } else {
        # Warn instead of stopping: startup used to skip this check entirely.
        Write-Warn "Database connection check failed; the panel will show errors until this is fixed."
        Write-Host "Please check:" -ForegroundColor Yellow
        Write-Host "  1. MySQL is running" -ForegroundColor White
        Write-Host "  2. DB_HOST, DB_NAME, DB_USER, DB_PASS, CRON_SECRET_KEY and APP_TIMEZONE are set in the environment PHP runs in" -ForegroundColor White
        Write-Host "  3. The database named by DB_NAME exists and the credentials are correct" -ForegroundColor White
    }
} else {
    Write-Warn "tools\db_check.php not found, skipping DB test"
}

Write-Host ""

# ==========================================
# STEP 6: Start PHP Web Server
# ==========================================
Write-Host "=== Step 6: Starting PHP Web Server ===" -ForegroundColor Yellow
Write-Host ""

$serverUrl = "http://127.0.0.1:$ServerPort"
Write-Info "Starting server on $serverUrl"
Write-Info "Router script: dev_router.php (blocks sensitive paths)"
Write-Host ""

# Start PHP built-in server in background with dev router for .htaccess-like protection
# APP_TIMEZONE: schedules (AI blog, scheduled orders) use this zone. Override by setting it before running.
$appTimezone = if ($env:APP_TIMEZONE) { $env:APP_TIMEZONE } else { "Asia/Kuala_Lumpur" }
$env:APP_TIMEZONE = $appTimezone
$startCommand = "`$env:APP_ENV='development'; `$env:APP_TIMEZONE='$appTimezone'; cd `"$ProjectRoot`" ; `"$PhpPath`" -S 127.0.0.1:$ServerPort `"$ProjectRoot\dev_router.php`""
$process = Start-Process powershell -ArgumentList "-NoExit", "-Command", $startCommand -PassThru -WindowStyle Normal

Write-Success "PHP Web Server started (PID: $($process.Id))"
Write-Host "  URL: $serverUrl" -ForegroundColor White
Write-Host ""
Write-Host "  +==============================================================+" -ForegroundColor Red
Write-Host "  |  WARNING: PHP built-in server is for DEVELOPMENT ONLY.     |" -ForegroundColor Red
Write-Host "  |  Do NOT use this in production. Use Apache/Nginx instead.  |" -ForegroundColor Red
Write-Host "  |  The built-in server is single-threaded, has no .htaccess  |" -ForegroundColor Red
Write-Host "  |  support, and lacks essential security features.           |" -ForegroundColor Red
Write-Host "  +==============================================================+" -ForegroundColor Red
Write-Host ""

# Wait for server to start
Write-Info "Waiting for server to initialize..."
Start-Sleep -Seconds 3

# Verify server is running
$serverCheck = netstat -ano | Select-String ":$ServerPort.*LISTENING"
if ($serverCheck) {
    Write-Success "Server is listening on port $ServerPort"
} else {
    Write-Warn "Server may still be starting. Check the new window for errors."
}

Write-Host ""

# ==========================================
# STEP 7: Start Cron Manager
# ==========================================
Write-Host "=== Step 7: Starting Cron Manager ===" -ForegroundColor Yellow
Write-Host ""

$cronBatch = Join-Path $ProjectRoot "start_cron_manager.bat"
if (Test-Path $cronBatch) {
    Write-Info "Starting cron manager (APP_ENV=development)..."
    $cronProcess = Start-Process cmd -ArgumentList "/c", "`"$cronBatch`"" -PassThru -WindowStyle Normal

    Write-Success "Cron Manager started (PID: $($cronProcess.Id))"
    Write-Host "  This will run all scheduled jobs automatically" -ForegroundColor White
    Write-Host "  - API Orders (every 1 min)" -ForegroundColor Gray
    Write-Host "  - Site Orders (every 1 min)" -ForegroundColor Gray
    Write-Host "  - Subscriptions (every 2-5 min)" -ForegroundColor Gray
    Write-Host "  - Refill/Cancel (every 5 min)" -ForegroundColor Gray
    Write-Host "  - Providers/Sync (every 30 min)" -ForegroundColor Gray
    Write-Host "  - Currency Update (every 1 hour)" -ForegroundColor Gray
} else {
    Write-Warn "Cron manager batch file not found"
}

Write-Host ""

# ==========================================
# SUMMARY
# ==========================================
Write-Host "==========================================" -ForegroundColor Green
Write-Host "  ROYALPANEL STARTED SUCCESSFULLY!" -ForegroundColor Green
Write-Host "==========================================" -ForegroundColor Green
Write-Host ""
Write-Host "Web Server:" -ForegroundColor Cyan
Write-Host "  URL: $serverUrl" -ForegroundColor White
Write-Host "  Admin: $serverUrl/admin" -ForegroundColor White
Write-Host ""
Write-Host "Cron Jobs:" -ForegroundColor Cyan
Write-Host "  Status: Running (separate window)" -ForegroundColor White
Write-Host "  Check status: php tools\cron_health.php  (or SETUP_CRONS.bat, option 3)" -ForegroundColor White
Write-Host ""
Write-Host "Database:" -ForegroundColor Cyan
Write-Host "  Settings: DB_HOST / DB_NAME in .env" -ForegroundColor White
Write-Host ""
Write-Host "Logs:" -ForegroundColor Cyan
Write-Host "  Cron: $ProjectRoot\logs\cron_manager.log" -ForegroundColor White
Write-Host "  PHP: Check server window" -ForegroundColor White
Write-Host ""
Write-Host "To stop everything:" -ForegroundColor Yellow
Write-Host "  Close the PHP server and cron manager windows" -ForegroundColor White
Write-Host ""
Write-Host "Opening browser in 3 seconds..." -ForegroundColor Cyan
Start-Sleep -Seconds 3

# Open browser
Start-Process $serverUrl
