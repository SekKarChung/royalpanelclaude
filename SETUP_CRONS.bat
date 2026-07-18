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
echo  [3] Open Dashboard only (view cron status)
echo      - Opens the web dashboard in browser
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
echo [INFO] Opening dashboard...
echo.
start "" "http://127.0.0.1:8080/core/module/client/cron/cron_manager.php"
goto :end

:viewlogs
echo.
if exist "%~dp0cron_manager.log" (
    echo --- Last 50 lines of cron_manager.log ---
    type "%~dp0cron_manager.log" 2>nul | find /v "" | find /c /v "" > "%TEMP%\linecount.txt"
    set /p lines=<"%TEMP%\linecount.txt"
    del "%TEMP%\linecount.txt" 2>nul
    echo Total lines: %lines%
    echo.
    powershell -Command "Get-Content '%~dp0cron_manager.log' -Tail 50"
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
