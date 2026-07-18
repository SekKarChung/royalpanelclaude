#Requires -RunAsAdministrator
<#
.SYNOPSIS
    Setup RoyalPanel Cron Manager as a Windows Scheduled Task.
    This creates a task that runs the cron manager automatically on startup.

.DESCRIPTION
    - Creates a scheduled task "RoyalPanel-CronManager"
    - Runs on system startup
    - Runs under current user (avoids permission issues with browser RPA)
    - Auto-restarts if it crashes
    - Logs output to cron_manager.log

.USAGE
    Right-click PowerShell -> Run as Administrator
    cd C:\Users\karch\Downloads\RoyalPanel_1192025
    .\setup_cron_service.ps1
#>

$ErrorActionPreference = "Stop"

$TaskName = "RoyalPanel-CronManager"
$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$PhpPath = $null
$BatchPath = Join-Path $ProjectRoot "start_cron_manager.bat"

Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  RoyalPanel Cron Service Setup" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host ""

# --- Find PHP ---
$phpCandidates = @(
    "C:\xampp\php\php.exe"
    "C:\wamp64\bin\php\php.exe"
    Join-Path $env:LOCALAPPDATA "Programs\Php\php.exe"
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
    Write-Host "[ERROR] PHP not found!" -ForegroundColor Red
    Write-Host "Please install XAMPP/WAMP or add PHP to PATH." -ForegroundColor Yellow
    Read-Host "Press Enter to exit"
    exit 1
}

Write-Host "[OK] PHP found: $PhpPath" -ForegroundColor Green

# --- Verify files exist ---
$ManagerScript = Join-Path $ProjectRoot "core\module\client\cron\cron_manager.php"
if (-not (Test-Path $ManagerScript)) {
    Write-Host "[ERROR] Cron manager not found at: $ManagerScript" -ForegroundColor Red
    Read-Host "Press Enter to exit"
    exit 1
}
Write-Host "[OK] Cron manager found" -ForegroundColor Green

# --- Remove existing task ---
$existing = Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
if ($existing) {
    Write-Host "[INFO] Removing existing task '$TaskName'..." -ForegroundColor Yellow
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
}

# --- Create the action ---
# Use cmd /c to run the batch file so the window is visible for debugging
# For production, you might want to hide the window
$Action = New-ScheduledTaskAction `
    -Execute "cmd.exe" `
    -Argument "/c `"$BatchPath`"" `
    -WorkingDirectory $ProjectRoot

# --- Create trigger: run at logon + run every 5 minutes if it stops ---
$Trigger = New-ScheduledTaskTrigger -AtLogon

# --- Create settings ---
$Settings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -RunOnlyIfNetworkAvailable:$false `
    -RestartCount 3 `
    -RestartInterval (New-TimeSpan -Minutes 1) `
    -ExecutionTimeLimit (New-TimeSpan -Hours 0 -Minutes 0)  # No time limit (0 = none)

# --- Create principal (run as current user) ---
$Principal = New-ScheduledTaskPrincipal `
    -UserId "$env:USERDOMAIN\$env:USERNAME" `
    -LogonType Interactive `
    -RunLevel Highest

# --- Register the task ---
Write-Host "[INFO] Registering scheduled task '$TaskName'..." -ForegroundColor Cyan

$Task = New-ScheduledTask `
    -Action $Action `
    -Trigger $Trigger `
    -Settings $Settings `
    -Principal $Principal

Register-ScheduledTask -TaskName $TaskName -InputObject $Task -Force | Out-Null

# --- Verify ---
$created = Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
if ($created) {
    Write-Host ""
    Write-Host "==========================================" -ForegroundColor Green
    Write-Host "  SUCCESS! Task registered." -ForegroundColor Green
    Write-Host "==========================================" -ForegroundColor Green
    Write-Host ""
    Write-Host "Task Name: $TaskName"
    Write-Host "Run at:    User logon"
    Write-Host "Action:    $BatchPath"
    Write-Host "User:      $env:USERNAME"
    Write-Host ""
    Write-Host "To start now, run:" -ForegroundColor Cyan
    Write-Host "  Start-ScheduledTask -TaskName '$TaskName'" -ForegroundColor White
    Write-Host ""
    Write-Host "To stop:" -ForegroundColor Cyan
    Write-Host "  Stop-ScheduledTask -TaskName '$TaskName'" -ForegroundColor White
    Write-Host ""
    Write-Host "To remove:" -ForegroundColor Cyan
    Write-Host "  Unregister-ScheduledTask -TaskName '$TaskName' -Confirm:`$false" -ForegroundColor White
    Write-Host ""
    Write-Host "Dashboard:" -ForegroundColor Cyan
    Write-Host "  http://your-site.com/core/module/client/cron/cron_manager.php" -ForegroundColor White
    Write-Host ""

    $startNow = Read-Host "Start the cron manager now? (Y/n)"
    if ($startNow -ne 'n') {
        Start-ScheduledTask -TaskName $TaskName
        Write-Host "[OK] Cron manager started!" -ForegroundColor Green
        Start-Sleep -Seconds 2
    }
} else {
    Write-Host "[ERROR] Failed to create scheduled task." -ForegroundColor Red
}

Read-Host "Press Enter to exit"
