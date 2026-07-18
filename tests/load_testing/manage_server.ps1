#Requires -Version 5.1
<#
.SYNOPSIS
    Manages PHP built-in server for load testing.
.DESCRIPTION
    Provides functions to start, stop, and check the PHP server
    configured for load testing on port 8080.
#>

$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$ProjectRoot = Resolve-Path (Join-Path $ProjectRoot "..\..")
$ServerPort = 8080

function Start-LoadServer {
    <#
    .SYNOPSIS
        Starts PHP built-in server on port 8080 for load testing.
    #>
    $PhpPath = Get-PhpPath
    if (-not $PhpPath) {
        Write-Error "PHP not found. Please ensure PHP is installed and in PATH."
        return $false
    }

    # Check if already running
    $existing = Get-Process -Name "php" -ErrorAction SilentlyContinue | Where-Object {
        $_.CommandLine -match "127.0.0.1:$ServerPort"
    }
    if ($existing) {
        Write-Host "[OK] PHP server already running on port $ServerPort (PID: $($existing.Id))" -ForegroundColor Green
        return $true
    }

    Write-Host "[INFO] Starting PHP server on 127.0.0.1:$ServerPort ..." -ForegroundColor Cyan

    # Set debug off for load testing to avoid I/O overhead from logging
    $env:APP_DEBUG = "false"
    $env:APP_LOG_LEVEL = "FATAL"

    $startCommand = "cd `"$ProjectRoot`" ; `"$PhpPath`" -S 127.0.0.1:$ServerPort -t `"$ProjectRoot`""
    $process = Start-Process powershell -ArgumentList "-NoExit", "-Command", $startCommand -PassThru -WindowStyle Hidden

    # Wait for server to respond
    Start-Sleep -Seconds 2
    if (Test-Server) {
        Write-Host "[OK] PHP server started (PID: $($process.Id))" -ForegroundColor Green
        return $true
    }

    # Wait a bit more
    Start-Sleep -Seconds 3
    if (Test-Server) {
        Write-Host "[OK] PHP server started (PID: $($process.Id))" -ForegroundColor Green
        return $true
    }

    Write-Error "PHP server failed to start"
    return $false
}

function Stop-LoadServer {
    <#
    .SYNOPSIS
        Stops the PHP built-in server.
    #>
    $phpProcs = Get-Process -Name "php" -ErrorAction SilentlyContinue | Where-Object {
        try { $_.CommandLine -match "127.0.0.1:$ServerPort" } catch { $false }
    }
    if (-not $phpProcs) {
        Write-Host "[INFO] No PHP server running on port $ServerPort" -ForegroundColor Gray
        return
    }
    foreach ($proc in $phpProcs) {
        Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
        Write-Host "[OK] Stopped PHP server (PID: $($proc.Id))" -ForegroundColor Green
    }
}

function Test-Server {
    <#
    .SYNOPSIS
        Tests if the PHP server is responding.
    .PARAMETER TimeoutSeconds
        Maximum time to wait for a response.
    #>
    param([int]$TimeoutSeconds = 5)

    try {
        $response = Invoke-WebRequest -Uri "http://127.0.0.1:$ServerPort/" -UseBasicParsing -TimeoutSec $TimeoutSeconds
        if ($response.StatusCode -eq 200) {
            return $true
        }
    } catch {
        # Server not ready yet
    }
    return $false
}

function Get-PhpPath {
    <#
    .SYNOPSIS
        Locates PHP executable on the system.
    #>
    # Check PATH first
    $phpInPath = Get-Command "php" -ErrorAction SilentlyContinue
    if ($phpInPath) {
        return $phpInPath.Source
    }
    # Check common locations
    $candidates = @(
        "C:\xampp\php\php.exe",
        "C:\wamp64\bin\php\php.exe",
        "$env:LOCALAPPDATA\Programs\Php\php.exe"
    )
    # Check WAMP subdirectories
    if (Test-Path "C:\wamp64\bin\php") {
        $wampPhp = Get-ChildItem "C:\wamp64\bin\php" -Directory | Sort-Object Name -Descending | Select-Object -First 1
        if ($wampPhp) {
            $candidates += Join-Path $wampPhp.FullName "php.exe"
        }
    }
    foreach ($candidate in $candidates) {
        if (Test-Path $candidate) {
            return $candidate
        }
    }
    return $null
}

# Export functions for use by other scripts
Export-ModuleMember -Function Start-LoadServer, Stop-LoadServer, Test-Server, Get-PhpPath
