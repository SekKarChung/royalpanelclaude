<?php
/**
 * Asset Copy Helper (CLI-only)
 * =============================
 * Copies theme static assets from core/temp/client/{theme}/ into public/assets/
 * for production deployments where the web root is public/.
 *
 * This script MUST NOT be deployed to the web server.
 * Keep it in the project root, outside the public/ document root.
 *
 * Usage (CLI): php copy_theme_assets.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

$checkOnly = in_array('--check', $argv, true);
$root = __DIR__;
$publicAssets = $root . '/public/assets';

// Allowlist: only copy these file extensions
$allowedExtensions = ['css', 'js', 'woff', 'woff2', 'ttf', 'eot', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'json', 'map'];

$totalCopied = 0;
$totalSkipped = 0;

// ── Step 1: Copy theme assets from core/temp/client/{theme}/ ──
$tempDir = $root . '/core/temp/client';
if (is_dir($tempDir)) {
    $themes = glob($tempDir . '/*', GLOB_ONLYDIR);
    foreach ($themes as $themeDir) {
        $themeName = basename($themeDir);
        $destDir = $publicAssets . '/' . $themeName;
        recurseCopy($themeDir, $destDir, $allowedExtensions, $totalCopied, $totalSkipped);
        echo "[OK] " . ($checkOnly ? "Checked" : "Synced") . " theme: {$themeName}\n";
    }
}

// ── Step 2: Copy shared vendor assets from root assets/ ──
$sharedAssetsDir = $root . '/assets';
if (is_dir($sharedAssetsDir)) {
    recurseCopy($sharedAssetsDir, $publicAssets, $allowedExtensions, $totalCopied, $totalSkipped);
    echo "[OK] " . ($checkOnly ? "Checked" : "Synced") . " shared assets from root assets/\n";
}

echo "\nDone. {$totalCopied} file(s) " . ($checkOnly ? 'checked' : 'synced') . ", {$totalSkipped} skipped in public/assets/\n";
echo "Update theme asset URLs in Twig templates to point to /assets/{theme}/...\n";
echo "For production: set DocumentRoot to public/ and configure rewrite rules.\n";

function recurseCopy(string $src, string $dst, array $allowedExtensions, int &$copied, int &$skipped): void
{
    global $checkOnly;
    if (is_dir($src)) {
        if (!$checkOnly && !is_dir($dst) && !mkdir($dst, 0755, true) && !is_dir($dst)) throw new RuntimeException('Cannot create asset directory: ' . $dst);
        $files = scandir($src);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            recurseCopy($src . '/' . $file, $dst . '/' . $file, $allowedExtensions, $copied, $skipped);
        }
    } else {
        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
        // Checked-in vendor mirrors can intentionally differ from old source bundles.
        // Preserve these immutable release assets; application assets still sync/check.
        $normalSource = str_replace('\\', '/', $src);
        // Never publish uploaded payment receipts or mutable music files.
        if (str_contains($normalSource, '/assets/images/bank_payments/') ||
            str_contains($normalSource, '/assets/uploads/')) {
            $skipped++; return;
        }
        if (is_file($dst) && (str_contains($normalSource, '/assets/fonts/') ||
            str_contains($normalSource, '/assets/webfonts/') ||
            str_contains($normalSource, '/assets/js/datepicker/'))) {
            $skipped++; return;
        }
        // Only copy allowlisted static asset types
        if (in_array($ext, $allowedExtensions, true)) {
            if (!is_file($dst) || hash_file('sha256', $src) !== hash_file('sha256', $dst)) {
                if ($checkOnly) throw new RuntimeException('Stale deployment asset: '.$dst);
                if (!copy($src, $dst)) throw new RuntimeException('Asset copy failed: '.$dst);
            }
            $copied++;
        } else {
            $skipped++;
        }
    }
}
