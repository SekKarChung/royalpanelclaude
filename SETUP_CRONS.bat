@echo off
chcp 65001 >nul
title RoyalPanel - Cron Setup
color 0B
cls

echo ==========================================
echo    RoyalPanel Cron Manager Setup
echo ==========================================
echo.
echo Choose how you want to run the cron jobs:
echo.
echo  [1] Quick Start (manual - runs in this window)
echo      - Good for testing
echo      - Stops when you close this window
echo.
echo  [2] Install as Windows Service (auto-start on login)
echo      - Runs automatically even after restart
echo      - Requires Administrator PowerShell
echo      - RECOMMENDED for production
echo.
echo  [3] Check cron status
echo      - Runs tools\cron_health.php and reports failing jobs
echo.
echo  [4] View Logs
echo      - Shows the last 50 lines of cron logs
echo.
echo  [Q] Quit
echo.
echo ==========================================
set /p choice="Enter choice (1-4 or Q): "

if "%choice%"=="1" goto :quickstart
if "%choice%"=="2" goto :installservice
if "%choice%"=="3" goto :dashboard
if "%choice%"=="4" goto :viewlogs
if /i "%choice%"=="Q" goto :end
if /i "%choice%"=="q" goto :end
goto :invalid

:quickstart
echo.
echo [INFO] Starting Cron Manager in this window...
echo [INFO] Press Ctrl+C to stop
echo.
timeout /t 2 /nobreak >nul
call "%~dp0start_cron_manager.bat"
goto :end

:installservice
echo.
echo [INFO] This will open PowerShell as Administrator
echo [INFO] and install the cron manager as a scheduled task.
echo.
pause
echo [INFO] Launching PowerShell installer...

:: Check if already running as admin
net session >nul 2>&1
if %ERRORLEVEL% == 0 (
    echo [OK] Already running as Administrator
    powershell -ExecutionPolicy Bypass -File "%~dp0setup_cron_service.ps1"
) else (
    echo [INFO] Requesting Administrator privileges...
    powershell -Command "Start-Process powershell -ArgumentList '-ExecutionPolicy Bypass -File ""%~dp0setup_cron_service.ps1""' -Verb runAs"
)
goto :end

:dashboard
echo.
echo [INFO] Checking cron status...
echo.
:: PHP 8.2+ is required: ROYALPANEL_PHP, then php on PATH, then XAMPP.
set "HEALTH_PHP="
if defined ROYALPANEL_PHP if exist "%ROYALPANEL_PHP%" set "HEALTH_PHP=%ROYALPANEL_PHP%"
if not defined HEALTH_PHP for /f "delims=" %%p in ('where php 2^>nul') do if not defined HEALTH_PHP set "HEALTH_PHP=%%p"
if not defined HEALTH_PHP if exist "C:\xampp\php\php.exe" set "HEALTH_PHP=C:\xampp\php\php.exe"
if not defined HEALTH_PHP (
    echo [ERROR] PHP not found. Set ROYALPANEL_PHP to a PHP 8.2+ php.exe.
    pause
    goto :end
)
"%HEALTH_PHP%" "%~dp0tools\cron_health.php"
pause
goto :end

:viewlogs
echo.
if exist "%~dp0logs\cron_manager.log" (
    echo --- Last 50 lines of cron_manager.log ---
    rem One PowerShell call counts and prints: cmd cannot read a variable set inside this block.
    powershell -NoProfile -Command "$log = '%~dp0logs\cron_manager.log'; 'Total lines: ' + (Get-Content -LiteralPath $log | Measure-Object -Line).Lines; ''; Get-Content -LiteralPath $log -Tail 50"
) else (
    echo [INFO] No cron_manager.log found yet.
    echo [INFO] Start the cron manager first to generate logs.
)
echo.
pause
goto :end

:invalid
echo.
echo [ERROR] Invalid choice. Please run again.
echo.
pause
goto :end

:end
echo.
echo [INFO] Exiting setup.
timeout /t 2 /nobreak >nul
