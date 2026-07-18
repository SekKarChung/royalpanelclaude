#Requires -Version 5.1
<#
.SYNOPSIS
    Monitors PHP and MySQL resource usage during load tests.
.DESCRIPTION
    Samples CPU and memory usage of PHP and MySQL processes every 2 seconds.
    Outputs CSV for analysis.
#>

$ErrorActionPreference = "Continue"
$OutputDir = "$PSScriptRoot\results"
$OutputFile = "$OutputDir\resource_usage.csv"
$IntervalSeconds = 2
$MaxRuntime = 3600  # 1 hour

# Ensure output directory exists
New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null

Write-Host "=== Resource Monitor ===" -ForegroundColor Cyan
Write-Host "Output: $OutputFile"
Write-Host "Interval: ${IntervalSeconds}s"
Write-Host ""

# CSV Header
"Timestamp,CPU_Total_Pct,Available_Memory_MB,PHP_CPU_Pct,PHP_WorkingSet_MB,PHP_Handles,MySQL_CPU_Pct,MySQL_WorkingSet_MB,MySQL_Handles" | Out-File -FilePath $OutputFile -Encoding UTF8

$startTime = Get-Date

while ((Get-Date) - $startTime -lt (New-TimeSpan -Seconds $MaxRuntime)) {
    $timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"

    # Total system CPU
    $cpuCounter = Get-CimInstance Win32_Processor | Measure-Object -Property LoadPercentage -Average
    $cpuTotal = [math]::Round($cpuCounter.Average, 1)

    # Available memory
    $os = Get-CimInstance Win32_OperatingSystem
    $availMemMB = [math]::Round($os.FreePhysicalMemory / 1024, 1)

    # PHP processes
    $phpProcs = Get-Process -Name "php" -ErrorAction SilentlyContinue | Select-Object -First 5
    if ($phpProcs) {
        $phpCpu = ($phpProcs | Measure-Object -Property CPU -Sum).Sum
        $phpMem = ($phpProcs | Measure-Object -Property WorkingSet64 -Sum).Sum / 1MB
        $phpHandles = ($phpProcs | Measure-Object -Property Handles -Sum).Sum
    } else {
        $phpCpu = 0
        $phpMem = 0
        $phpHandles = 0
    }

    # MySQL processes
    $mysqlProcs = Get-Process -Name "mysqld", "mariadbd" -ErrorAction SilentlyContinue | Select-Object -First 3
    if ($mysqlProcs) {
        $mysqlCpu = ($mysqlProcs | Measure-Object -Property CPU -Sum).Sum
        $mysqlMem = ($mysqlProcs | Measure-Object -Property WorkingSet64 -Sum).Sum / 1MB
        $mysqlHandles = ($mysqlProcs | Measure-Object -Property Handles -Sum).Sum
    } else {
        $mysqlCpu = 0
        $mysqlMem = 0
        $mysqlHandles = 0
    }

    # Write CSV row
    "$timestamp,$cpuTotal,$availMemMB,$phpCpu,$([math]::Round($phpMem,1)),$phpHandles,$mysqlCpu,$([math]::Round($mysqlMem,1)),$mysqlHandles" | Out-File -FilePath $OutputFile -Encoding UTF8 -Append

    Start-Sleep -Seconds $IntervalSeconds
}

Write-Host "=== Resource Monitor Complete ===" -ForegroundColor Green
Write-Host "Output: $OutputFile"
