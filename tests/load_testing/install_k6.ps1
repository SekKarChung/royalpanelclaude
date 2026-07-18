#Requires -Version 5.1
<#
.SYNOPSIS
    Downloads and installs k6 load testing tool for Windows.
.DESCRIPTION
    Downloads k6 from grafana/k6 GitHub releases, extracts to tests\load_testing\k6\,
    and verifies the installation.
#>

$ErrorActionPreference = "Stop"
$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$K6Dir = Join-Path $ProjectRoot "k6"
$K6Exe = Join-Path $K6Dir "k6.exe"
$ResultsDir = Join-Path $ProjectRoot "results"

# Ensure directories exist
New-Item -ItemType Directory -Force -Path $K6Dir, $ResultsDir | Out-Null

Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  k6 Load Testing Tool Installer" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan

# Check if k6 already installed
if (Test-Path $K6Exe) {
    try {
        $version = & $K6Exe version
        Write-Host "[OK] k6 already installed: $version" -ForegroundColor Green
        exit 0
    } catch {
        Write-Host "[WARN] k6.exe found but corrupted, re-downloading..." -ForegroundColor Yellow
        Remove-Item $K6Exe -Force -ErrorAction SilentlyContinue
    }
}

# Check if k6 is in PATH
$k6InPath = Get-Command "k6" -ErrorAction SilentlyContinue
if ($k6InPath) {
    $version = & $k6InPath version
    Write-Host "[OK] k6 found in PATH: $version" -ForegroundColor Green
    # Create symlink/shim in our directory
    Copy-Item $k6InPath.Source $K6Exe -Force
    exit 0
}

Write-Host "[INFO] Downloading k6 for Windows x64..." -ForegroundColor Cyan

# k6 latest release tag
$k6Version = "v0.54.0"
$k6Url = "https://github.com/grafana/k6/releases/download/$k6Version/k6-$k6Version-windows-amd64.zip"
$k6Zip = Join-Path $env:TEMP "k6-$k6Version-windows-amd64.zip"

try {
    # Download k6
    Write-Host "[INFO] Downloading from: $k6Url" -ForegroundColor Gray
    $ProgressPreference = 'SilentlyContinue'
    Invoke-WebRequest -Uri $k6Url -OutFile $k6Zip -UseBasicParsing

    # Extract
    Write-Host "[INFO] Extracting to: $K6Dir" -ForegroundColor Gray
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [System.IO.Compression.ZipFile]::OpenRead($k6Zip)
    $zip.Entries | Where-Object { $_.Name -eq "k6.exe" } | ForEach-Object {
        [System.IO.Compression.ZipFileExtensions]::ExtractToFile($_, $K6Exe, $true)
    }
    $zip.Dispose()

    # Cleanup
    Remove-Item $k6Zip -Force -ErrorAction SilentlyContinue

    # Verify
    $version = & $K6Exe version
    Write-Host "[OK] k6 installed successfully: $version" -ForegroundColor Green
    Write-Host "[INFO] Location: $K6Exe" -ForegroundColor Gray
    exit 0
}
catch {
    Write-Host "[ERROR] Failed to download k6: $_" -ForegroundColor Red
    Write-Host "[INFO] Please download manually from: https://github.com/grafana/k6/releases" -ForegroundColor Yellow
    Write-Host "[INFO] Extract k6.exe to: $K6Dir" -ForegroundColor Yellow
    exit 1
}
