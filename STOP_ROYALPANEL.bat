@echo off
chcp 65001 >nul
title RoyalPanel - Stop
color 0C
cls

echo ==========================================
echo    RoyalPanel - Stop All Services
echo ==========================================
echo.
echo This will stop:
echo  - PHP Web Server
echo  - Cron Manager
echo.
echo MySQL will remain running.
echo.
echo ==========================================
echo.

powershell -ExecutionPolicy Bypass -File "%~dp0stop_royalpanel.ps1"

pause
