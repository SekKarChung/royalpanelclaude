<?php
declare(strict_types=1);

// Static contract test — verifies that forbidden patterns are absent
// and required patterns are present in the builder router.
$sourceFile = __DIR__ . "/../../core/module/admin/appearance.php";
$source = file_get_contents($sourceFile) . file_get_contents(__DIR__ . '/../../core/module/admin/appearance_builder.php');

$passCount = 0;
$failCount = 0;

function assertNotContains(string $needle, string $haystack, string $label): void {
    global $passCount, $failCount;
    if (strpos($haystack, $needle) === false) {
        $passCount++;
    } else {
        $failCount++;
        fwrite(STDERR, "FAIL: {$label} (found forbidden: {$needle})\n");
    }
}

function assertContains(string $needle, string $haystack, string $label): void {
    global $passCount, $failCount;
    if (strpos($haystack, $needle) !== false) {
        $passCount++;
    } else {
        $failCount++;
        fwrite(STDERR, "FAIL: {$label} (missing required: {$needle})\n");
    }
}

// Forbidden patterns — must NOT appear in builder route handlers
$forbidden = [
    "layout_data",
    "theme-settings.json",
    "CREATE TABLE IF NOT EXISTS theme_layouts",
    "CREATE TABLE IF NOT EXISTS theme_layout_versions",
    "themeBuilderValidateLayout(\$row[",
    "themeBuilderValidateLayout(\$historyRow[",
];

foreach ($forbidden as $pattern) {
    assertNotContains($pattern, $source, "Forbidden: {$pattern}");
}

// Required patterns — must appear
$required = [
    "layout_json",
    "theme_builder_theme_settings",
    "themeBuilderSchemaStatus",
    "themeBuilderMigrateLayoutToCurrent",
    "JSON_THROW_ON_ERROR",
];

foreach ($required as $pattern) {
    assertContains($pattern, $source, "Required: {$pattern}");
}

$total = $passCount + $failCount;
fwrite(STDERR, "endpoint_contract_test: {$passCount} passed, {$failCount} failed out of {$total}\n");

if ($failCount > 0) {
    exit(1);
}

echo "endpoint_contract_test: PASS\n";
exit(0);
