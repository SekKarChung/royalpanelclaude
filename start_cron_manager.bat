@echo off
chcp 65001 >nul
title RoyalPanel Cron Manager
color 0A

echo ==========================================
echo    RoyalPanel Cron Manager
echo ==========================================
echo.
echo This will start all cron jobs automatically:
echo  - API Orders        (every 1 min)
echo  - Site Orders       (every 1 min)
echo  - Dripfeed          (every 1 min)
echo  - Local Auto Orders (every 2 min)  ^<- Subscriptions
echo  - Check Subs Status (every 5 min)  ^<- Subscriptions
echo  - Site Subscriptions(every 5 min)  ^<- Subscriptions
echo  - API Subscriptions (every 5 min)  ^<- Subscriptions
echo  - Refill            (every 5 min)
echo  - Cancel Orders     (every 5 min)
echo  - Balance Alert     (every 10 min)
echo  - Providers         (every 30 min)
echo  - Sync              (every 30 min)
echo  - Currency Update   (every 1 hour)
echo.
echo Press Ctrl+C to stop
echo ==========================================
echo.

:: Development mode environment
set "APP_ENV=development"
:: Schedules (AI blog, scheduled orders) use this zone; set APP_TIMEZONE beforehand to override.
if not defined APP_TIMEZONE set "APP_TIMEZONE=Asia/Kuala_Lumpur"

:: Find PHP 8.2+. ROYALPANEL_PHP wins; otherwise the first 8.2+ candidate
:: (XAMPP, WAMP, then PATH) is used and older ones are skipped.
set "PHP_PATH="
if exist "%LOCALAPPDATA%\Programs\Python\Python314\python.exe" (
    echo [OK] Python 3.14 found
)

if defined ROYALPANEL_PHP if exist "%ROYALPANEL_PHP%" call :try_php "%ROYALPANEL_PHP%"
if not defined PHP_PATH call :try_php "C:\xampp\php\php.exe"
if not defined PHP_PATH if exist "C:\wamp64\bin\php\" (
    for /f "delims=" %%a in ('dir /b /ad /o-n "C:\wamp64\bin\php\"') do (
        if not defined PHP_PATH call :try_php "C:\wamp64\bin\php\%%a\php.exe"
    )
)
if not defined PHP_PATH (
    for /f "delims=" %%a in ('where php 2^>nul') do (
        if not defined PHP_PATH call :try_php "%%a"
    )
)
if defined PHP_PATH echo [OK] PHP found: %PHP_PATH%
goto :php_found

:try_php
if not exist "%~1" exit /b 0
"%~1" -r "exit(PHP_VERSION_ID>=80200?0:1);" >nul 2>&1
if errorlevel 1 (
    echo [SKIP] %~1 is older than PHP 8.2
    exit /b 0
)
set "PHP_PATH=%~1"
exit /b 0

:php_found

if "%PHP_PATH%"=="" (
    echo [ERROR] PHP was not found. Set ROYALPANEL_PHP to a PHP 8.2+ php.exe.
    pause
    exit /b 1
)
"%PHP_PATH%" -r "exit(PHP_VERSION_ID>=80200?0:1);"
if errorlevel 1 (
    echo [ERROR] RoyalPanel needs PHP 8.2 or newer. %PHP_PATH% is older.
    echo         Set ROYALPANEL_PHP to a newer php.exe and run this again.
    pause
    exit /b 1
)

if "%PHP_PATH%"=="" (
    echo [ERROR] PHP not found! Please install PHP or add it to PATH.
    pause
    exit /b 1
)

set "SCRIPT_PATH=%~dp0core\module\client\cron\cron_manager.php"

if not exist "%SCRIPT_PATH%" (
    echo [ERROR] Cron manager not found at: %SCRIPT_PATH%
    pause
    exit /b 1
)

echo.
echo [STARTING] Cron Manager...
echo.

"%PHP_PATH%" "%SCRIPT_PATH%"

if %ERRORLEVEL% NEQ 0 (
    echo.
    echo [ERROR] Cron manager exited with code %ERRORLEVEL%
    pause
)
