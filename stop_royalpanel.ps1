#Requires -Version 5.1
<#
.SYNOPSIS
    RoyalPanel - Stop All Services
    Stops PHP web server and cron manager
#>

$ErrorActionPreference = "Stop"

function Write-Info { param($msg) Write-Host "[INFO] $msg" -ForegroundColor Cyan }
function Write-Success { param($msg) Write-Host "[OK] $msg" -ForegroundColor Green }
function Write-Warn { param($msg) Write-Host "[WARN] $msg" -ForegroundColor Yellow }

Write-Host ""
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  RoyalPanel - Stop All Services" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host ""

# Stop PHP processes (web server and cron)
$phpProcs = Get-Process -Name "php" -ErrorAction SilentlyContinue
if ($phpProcs) {
    Write-Info "Stopping $($phpProcs.Count) PHP process(es)..."
    foreach ($proc in $phpProcs) {
        Write-Info "  Stopping PID $($proc.Id)..."
        Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
    }
    Write-Success "All PHP processes stopped"
} else {
    Write-Warn "No PHP processes running"
}

# Verify port 8080 is free
Start-Sleep -Seconds 2
$portInUse = netstat -ano | Select-String ":8080.*LISTENING"
if ($portInUse) {
    Write-Warn "Port 8080 still in use. Forcing stop..."
    $pid = ($portInUse -split '\s+')[-1]
    if ($pid -match '^\d+$') {
        Stop-Process -Id $pid -Force -ErrorAction SilentlyContinue
    }
}

Write-Host ""
Write-Host "==========================================" -ForegroundColor Green
Write-Host "  All Services Stopped" -ForegroundColor Green
Write-Host "==========================================" -ForegroundColor Green
Write-Host ""
Write-Host "Note: MySQL is still running (Windows service)" -ForegroundColor Yellow
Write-Host "  To stop MySQL: Use XAMPP Control Panel or run 'net stop mysql' as Admin" -ForegroundColor Gray
Write-Host ""
