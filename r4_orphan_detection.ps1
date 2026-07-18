$root = "c:\Users\karch\Downloads\RoyalPanel_1462026\RoyalPanel_1462026"

# Directories to exclude from scans (exclusion zones from R2 + vendored libs)
$excludeDirs = @(
  'core\google\vendor', 'vendors', 'node_modules', '.cron_locks',
  'test-results', 'logs', 'assets\vendor', 'core\lib\2checkout',
  'core\lib\coinbase', 'core\lib\coinpaymentsnet', 'core\lib\mollie',
  'core\lib\paypal', 'core\lib\phpmailer', 'core\lib\psr',
  'core\lib\shoplemo', 'core\lib\stripe', 'core\lib\symfony',
  'core\lib\twig', 'core\module\client\library', 'core\google\src',
  'fonts', 'webfonts'
)

function Is-Excluded($path) {
  foreach ($ex in $excludeDirs) {
    if ($path -match [regex]::Escape($ex)) { return $true }
  }
  return $false
}

Write-Output "=== R4: ORPHAN DETECTION REPORT ==="
Write-Output "Scanning project: $root"
Write-Output ""

# =============================================
# 1. STATIC PHP INCLUDE ANALYSIS
# =============================================
Write-Output "--- 1. Static PHP Include/Require Analysis ---"
$allPhpFiles = Get-ChildItem -Path $root -Filter "*.php" -Recurse -ErrorAction SilentlyContinue `
  | Where-Object { -not (Is-Excluded $_.FullName) }

Write-Output "Total project PHP files (excl. vendor): $($allPhpFiles.Count)"

# Get all referenced paths
$referencedPaths = @{}
foreach ($file in $allPhpFiles) {
  $content = Get-Content $file.FullName -Raw -ErrorAction SilentlyContinue
  if (-not $content) { continue }

  # Match require/include/import statements
  $matches = [regex]::Matches($content, '(require_once|require|include_once|include)\s+["\']([^"\']+)["\']')
  foreach ($m in $matches) {
    $refPath = $m.Groups[2].Value
    # Resolve relative to the file's directory
    $resolved = $null
    if ($refPath -match '^__DIR__') {
      $refPathClean = $refPath -replace '^__DIR__\s*\.\s*["\']', '' -replace '["\'];?$', ''
      $resolved = Join-Path $file.DirectoryName $refPathClean
    } elseif ($refPath.StartsWith('./') -or $refPath.StartsWith('../') -or -not [System.IO.Path]::IsPathRooted($refPath)) {
      $resolved = [System.IO.Path]::GetFullPath((Join-Path $file.DirectoryName $refPath))
    } else {
      $resolved = $refPath
    }
    if ($resolved -and (Test-Path $resolved)) {
      $referencedPaths[(Resolve-Path $resolved).Path] = $true
    }
  }
}

# Find unreferenced PHP files
$referencedCount = $referencedPaths.Count
Write-Output "Files statically referenced: $referencedCount"

$orphanPhp = @()
foreach ($file in $allPhpFiles) {
  $fullPath = (Resolve-Path $file.FullName).Path
  if (-not $referencedPaths.ContainsKey($fullPath)) {
    $orphanPhp += $file.FullName
  }
}

Write-Output "Potentially orphaned PHP files (not statically included): $($orphanPhp.Count)"
if ($orphanPhp.Count -gt 0) {
  Write-Output ""
  Write-Output "CANDIDATES (require user review before deletion):"
  $orphanPhp | ForEach-Object { Write-Output "  $_" }
}

# =============================================
# 2. DYNAMIC FILE REFERENCES
# =============================================
Write-Output ""
Write-Output "--- 2. Dynamic File Load Patterns ---"

# Search for dynamic file references
Write-Output ""
Write-Output "[2a] file_exists() with .php references:"
Select-String -Path ($allPhpFiles.FullName) -Pattern 'file_exists\s*\(\s*[''"]?.*\.php' -SimpleMatch:$false | Select-Object -Unique Path, LineNumber, Line | ForEach-Object { Write-Output "  $($_.Path):$($_.LineNumber)  $($_.Line.Trim())" }

Write-Output ""
Write-Output "[2b] controller() function calls:"
Select-String -Path ($allPhpFiles.FullName) -Pattern 'controller\s*\(' -SimpleMatch:$false | Select-Object -Unique Path, LineNumber, Line | ForEach-Object { Write-Output "  $($_.Path):$($_.LineNumber)  $($_.Line.Trim())" }

Write-Output ""
Write-Output "[2c] Twig template renders:"
Select-String -Path ($allPhpFiles.FullName) -Pattern '\$twig->render\s*\(' -SimpleMatch:$false | Select-Object -Unique Path, LineNumber, Line | ForEach-Object { Write-Output "  $($_.Path):$($_.LineNumber)  $($_.Line.Trim())" }

Write-Output ""
Write-Output "[2d] Dynamic language file inclusions:"
Select-String -Path ($allPhpFiles.FullName) -Pattern 'include.*core/language' -SimpleMatch:$false | Select-Object -Unique Path, LineNumber, Line | ForEach-Object { Write-Output "  $($_.Path):$($_.LineNumber)  $($_.Line.Trim())" }

# =============================================
# 3. AJAX ENDPOINT REFERENCES IN JS
# =============================================
Write-Output ""
Write-Output "--- 3. Frontend AJAX URL References ---"
$jsFiles = Get-ChildItem -Path "$root\assets\js" -Filter "*.js" -Recurse -ErrorAction SilentlyContinue `
  | Where-Object { -not ($_.FullName -match 'node_modules') }

$ajaxRefs = Select-String -Path ($jsFiles.FullName) -Pattern 'ajax_data|ajax_url|ajaxHandler|ajax\.php|\.ajax\(' -SimpleMatch:$false -ErrorAction SilentlyContinue
if ($ajaxRefs) {
  $ajaxRefs | Select-Object -Unique Path, LineNumber, Line | ForEach-Object { Write-Output "  $($_.Path):$($_.LineNumber)  $($_.Line.Trim())" }
} else {
  Write-Output "  (none found)"
}

# =============================================
# 4. CRON REFERENCE CHECK
# =============================================
Write-Output ""
Write-Output "--- 4. Cron & External Trigger References ---"
Select-String -Path "$root\.htaccess" -Pattern 'cron|CRON' -SimpleMatch:$false -ErrorAction SilentlyContinue | ForEach-Object { Write-Output "  .htaccess: $($_.Line.Trim())" }

# List cron files
$cronFiles = Get-ChildItem -Path "$root\core\module\client\cron" -Filter "*.php" -ErrorAction SilentlyContinue
if ($cronFiles) {
  Write-Output "  Cron job files found:"
  $cronFiles | ForEach-Object { Write-Output "    $($_.Name)" }
}

Write-Output ""
Write-Output "=== END OF ORPHAN DETECTION REPORT ==="
