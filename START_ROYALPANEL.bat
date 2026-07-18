@echo off
chcp 65001 >nul
title RoyalPanel - Quick Start
color 0A
cls

echo ==========================================
echo    RoyalPanel - Quick Start
echo ==========================================
echo.
echo Starting RoyalPanel with:
echo  - MySQL Database
echo  - PHP Web Server (Port 8080)
echo  - All Cron Jobs
echo.
echo ==========================================
echo.

powershell -ExecutionPolicy Bypass -File "%~dp0start_royalpanel.ps1"

pause
