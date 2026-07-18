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
        echo "[OK] Copied theme: {$themeName}\n";
    }
}

// ── Step 2: Copy shared vendor assets from root assets/ ──
$sharedAssetsDir = $root . '/assets';
if (is_dir($sharedAssetsDir)) {
    recurseCopy($sharedAssetsDir, $publicAssets, $allowedExtensions, $totalCopied, $totalSkipped);
    echo "[OK] Copied shared assets from root assets/\n";
}

echo "\nDone. {$totalCopied} file(s) copied, {$totalSkipped} skipped to public/assets/\n";
echo "Update theme asset URLs in Twig templates to point to /assets/{theme}/...\n";
echo "For production: set DocumentRoot to public/ and configure rewrite rules.\n";

function recurseCopy(string $src, string $dst, array $allowedExtensions, int &$copied, int &$skipped): void
{
    if (is_dir($src)) {
        if (!is_dir($dst)) mkdir($dst, 0755, true);
        $files = scandir($src);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            recurseCopy($src . '/' . $file, $dst . '/' . $file, $allowedExtensions, $copied, $skipped);
        }
    } else {
        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
        // Only copy allowlisted static asset types
        if (in_array($ext, $allowedExtensions, true)) {
            copy($src, $dst);
            $copied++;
        } else {
            $skipped++;
        }
    }
}
