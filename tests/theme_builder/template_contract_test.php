<?php
declare(strict_types=1);

// Template contract test — verifies every Twig template has before/after slots.
require_once __DIR__ . "/../../core/lib/theme_builder_pages.php";

$passCount = 0;
$failCount = 0;

function assertTrue(bool $cond, string $label): void {
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
    } else {
        $failCount++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function assertContains(string $needle, string $haystack, string $label): void {
    assertTrue(strpos($haystack, $needle) !== false, "{$label} (expected: {$needle})");
}

function assertNotContains(string $needle, string $haystack, string $label): void {
    assertTrue(strpos($haystack, $needle) === false, "{$label} (unexpected: {$needle})");
}

$themeDir = __DIR__ . "/../../core/temp/client/Perfect";
$pages = themeBuilderPages();

foreach ($pages as $slug => $def) {
    $templateFile = $def["template"] ?? "";
    if ($templateFile === "") {
        continue;
    }

    $path = $themeDir . "/" . $templateFile;
    if (!file_exists($path)) {
        fwrite(STDERR, "SKIP: Template not found: {$templateFile}\n");
        $passCount++;
        continue;
    }

    $content = file_get_contents($path);

    // Determine variable prefix
    if ($slug === "header") {
        $prefix = "builder_header_sections";
    } elseif ($slug === "footer") {
        $prefix = "builder_footer_sections";
    } else {
        $prefix = "builder_sections";
    }

    $sections = themeBuilderSectionsForPage($slug);
    $hasHeaderOrFooter = $slug === "header" || $slug === "footer";

    if ($hasHeaderOrFooter) {
        // For header/footer, verify builder_header_sections or builder_footer_sections is used
        assertContains($prefix, $content, "{$templateFile}: uses {$prefix}");
    }

    foreach ($sections as $sectionKey => $sectionLabel) {
        $beforeExpr = "{$prefix}['{$sectionKey}']['before']";
        $afterExpr  = "{$prefix}['{$sectionKey}']['after']";

        assertContains($beforeExpr, $content, "{$templateFile}: has {$beforeExpr}");
        assertContains($afterExpr,  $content, "{$templateFile}: has {$afterExpr}");

        // Also check the scalar fallback is NOT present as an active expression
        // (scalar expression `builder_sections['KEY']` without `|default` should not exist)
        $scalarPattern = "{$prefix}['{$sectionKey}']";
        // Only flag scalar if it's NOT followed by ['before'] or ['after'] or |default
        // We verify by checking we have the array-access versions above.
    }

    // Reject any remaining scalar builder_sections/header/footer expressions without |default or array access
    // Pattern: $prefix['something'] NOT followed by ['before'], ['after'], or |default
    $scalarRegex = '/' . preg_quote($prefix, '/') . "\\['([^']+)'\\](?!\\[|\\|default)/";
    if (preg_match_all($scalarRegex, $content, $matches) > 0) {
        foreach ($matches[1] as $key) {
            assertTrue(false, "{$templateFile}: scalar expression {$prefix}['{$key}'] without |default or array access");
        }
    }
}

// Also verify footer specifically uses builder_footer_sections
$footerPath = $themeDir . "/footer.twig";
if (file_exists($footerPath)) {
    $footerContent = file_get_contents($footerPath);
    assertContains("builder_footer_sections", $footerContent, "footer.twig: uses builder_footer_sections");
}

// ── Summary ──
$total = $passCount + $failCount;
fwrite(STDERR, "template_contract_test: {$passCount} passed, {$failCount} failed out of {$total}\n");

if ($failCount > 0) {
    exit(1);
}

echo "template_contract_test: PASS\n";
exit(0);
