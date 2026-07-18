# RoyalPanel Status Check

$phpProcs = Get-Process php -ErrorAction SilentlyContinue
$mysqlRunning = Get-Process mysqld -ErrorAction SilentlyContinue
$portListening = netstat -ano | Select-String ':8080.*LISTENING'

Write-Host ""
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  RoyalPanel Status" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host ""

if ($phpProcs) {
    Write-Host "[OK] PHP Processes: $($phpProcs.Count) running" -ForegroundColor Green
} else {
    Write-Host "[OFF] PHP Processes: Not running" -ForegroundColor Red
}

if ($mysqlRunning) {
    Write-Host "[OK] MySQL: Running (PID: $($mysqlRunning.Id))" -ForegroundColor Green
} else {
    Write-Host "[OFF] MySQL: Stopped" -ForegroundColor Red
}

if ($portListening) {
    Write-Host "[OK] Port 8080: Listening" -ForegroundColor Green
} else {
    Write-Host "[OFF] Port 8080: Not listening" -ForegroundColor Red
}

Write-Host ""
Write-Host "Quick Links:" -ForegroundColor Yellow
Write-Host "  Main Site:    http://127.0.0.1:8080" -ForegroundColor White
Write-Host "  Admin Panel:  http://127.0.0.1:8080/admin" -ForegroundColor White
Write-Host "  Cron Status:  http://127.0.0.1:8080/core/module/client/cron/cron_manager.php" -ForegroundColor White
Write-Host ""

# Show recent cron activity (resolve dynamically from script location)
$projectRoot = Split-Path -Parent $PSCommandPath
$logFile = Join-Path $projectRoot "logs\cron_manager.log"
if (Test-Path $logFile) {
    Write-Host "Recent Cron Activity (last 5 entries):" -ForegroundColor Yellow
    Get-Content $logFile -Tail 5 | ForEach-Object {
        if ($_ -match "\[OK\]") {
            Write-Host "  $_" -ForegroundColor Green
        } elseif ($_ -match "\[ERR\]") {
            Write-Host "  $_" -ForegroundColor Red
        } else {
            Write-Host "  $_" -ForegroundColor Gray
        }
    }
    Write-Host ""
}
