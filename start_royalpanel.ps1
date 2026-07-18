#Requires -Version 5.1
<#
.SYNOPSIS
    RoyalPanel Complete Startup Script
    Kills old processes, verifies DB, starts app and cron jobs

.DESCRIPTION
    - Stops any existing PHP/Apache/MySQL processes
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

# Kill PHP processes
$phpProcs = Get-Process -Name "php" -ErrorAction SilentlyContinue
if ($phpProcs) {
    foreach ($proc in $phpProcs) {
        Write-Info "Killing PHP process (PID: $($proc.Id))..."
        Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
        $processesKilled++
    }
    Write-Success "Killed $($phpProcs.Count) PHP process(es)"
} else {
    Write-Success "No PHP processes running"
}

# Kill Apache/httpd processes
$apacheProcs = Get-Process -Name "httpd", "apache" -ErrorAction SilentlyContinue
if ($apacheProcs) {
    foreach ($proc in $apacheProcs) {
        Write-Info "Killing Apache process (PID: $($proc.Id))..."
        Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
        $processesKilled++
    }
    Write-Success "Killed $($apacheProcs.Count) Apache process(es)"
}

# Kill XAMPP/WAMP controllers (optional)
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
    Write-Error "Port $ServerPort is already in use!"
    Write-Host ""
    Write-Host "Conflicting process:" -ForegroundColor Red
    $portInUse | ForEach-Object { Write-Host "  $_" }
    Write-Host ""

    # Extract PID and try to kill it
    $pid = ($portInUse -split '\s+')[-1]
    if ($pid -and $pid -match '^\d+$') {
        Write-Info "Attempting to kill process $pid..."
        Stop-Process -Id $pid -Force -ErrorAction SilentlyContinue
        Start-Sleep -Seconds 2

        # Check again
        $portInUse2 = netstat -ano | Select-String ":$ServerPort.*LISTENING"
        if ($portInUse2) {
            Write-Error "Failed to free port $ServerPort. Please manually stop the process."
            exit 1
        } else {
            Write-Success "Successfully freed port $ServerPort"
        }
    }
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
$phpCandidates = @(
    "C:\xampp\php\php.exe",
    "C:\wamp64\bin\php\php.exe",
    (Join-Path $env:LOCALAPPDATA "Programs\Php\php.exe")
)

# Check WAMP subdirectories
if (Test-Path "C:\wamp64\bin\php") {
    $wampPhp = Get-ChildItem "C:\wamp64\bin\php" -Directory | Sort-Object Name -Descending | Select-Object -First 1
    if ($wampPhp) {
        $phpCandidates += Join-Path $wampPhp.FullName "php.exe"
    }
}

foreach ($candidate in $phpCandidates) {
    if (Test-Path $candidate) {
        $PhpPath = $candidate
        break
    }
}

# Fallback to PATH
if (-not $PhpPath) {
    $phpInPath = Get-Command php -ErrorAction SilentlyContinue
    if ($phpInPath) {
        $PhpPath = $phpInPath.Source
    }
}

if (-not $PhpPath) {
    Write-Error "PHP not found!"
    Write-Host "Please install XAMPP/WAMP or add PHP to PATH." -ForegroundColor Yellow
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

$dbTestScript = Join-Path $ProjectRoot "db_test.php"
if (Test-Path $dbTestScript) {
    $dbOutput = & $PhpPath $dbTestScript 2>&1
    Write-Host $dbOutput -ForegroundColor White

    if ($dbOutput -match "DB CONNECTED SUCCESSFULLY") {
        Write-Success "Database connection verified!"
    } else {
        Write-Error "Database connection failed!"
        Write-Host "Please check:" -ForegroundColor Yellow
        Write-Host "  1. MySQL is running" -ForegroundColor White
        Write-Host "  2. Database 'chung_royalpanel' exists" -ForegroundColor White
        Write-Host "  3. Credentials in int/config.php are correct" -ForegroundColor White
        exit 1
    }
} else {
    Write-Warn "db_test.php not found, skipping DB test"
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
$startCommand = "`$env:APP_ENV='development'; cd `"$ProjectRoot`" ; `"$PhpPath`" -S 127.0.0.1:$ServerPort `"$ProjectRoot\dev_router.php`""
$process = Start-Process powershell -ArgumentList "-NoExit", "-Command", $startCommand -PassThru -WindowStyle Normal

Write-Success "PHP Web Server started (PID: $($process.Id))"
Write-Host "  URL: $serverUrl" -ForegroundColor White
Write-Host ""
Write-Host "  ╔══════════════════════════════════════════════════════════════╗" -ForegroundColor Red
Write-Host "  ║  WARNING: PHP built-in server is for DEVELOPMENT ONLY.     ║" -ForegroundColor Red
Write-Host "  ║  Do NOT use this in production. Use Apache/Nginx instead.  ║" -ForegroundColor Red
Write-Host "  ║  The built-in server is single-threaded, has no .htaccess  ║" -ForegroundColor Red
Write-Host "  ║  support, and lacks essential security features.           ║" -ForegroundColor Red
Write-Host "  ╚══════════════════════════════════════════════════════════════╝" -ForegroundColor Red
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
Write-Host "  Dashboard: $serverUrl/core/module/client/cron/cron_manager.php" -ForegroundColor White
Write-Host ""
Write-Host "Database:" -ForegroundColor Cyan
Write-Host "  Status: Connected" -ForegroundColor White
Write-Host "  Database: chung_royalpanel" -ForegroundColor White
Write-Host ""
Write-Host "Logs:" -ForegroundColor Cyan
Write-Host "  Cron: $ProjectRoot\cron_manager.log" -ForegroundColor White
Write-Host "  PHP: Check server window" -ForegroundColor White
Write-Host ""
Write-Host "To stop everything:" -ForegroundColor Yellow
Write-Host "  Close the PHP server and cron manager windows" -ForegroundColor White
Write-Host ""
Write-Host "Opening browser in 3 seconds..." -ForegroundColor Cyan
Start-Sleep -Seconds 3

# Open browser
Start-Process $serverUrl
