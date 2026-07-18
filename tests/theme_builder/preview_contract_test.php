<?php
declare(strict_types=1);

require_once __DIR__ . "/../../core/lib/autoload.php";
require_once __DIR__ . "/../../core/lib/theme_builder_pages.php";
require_once __DIR__ . "/../../core/lib/theme_builder_preview_data.php";
require_once __DIR__ . "/../../core/lib/theme_builder_html_sanitizer.php";

$passCount = 0;
$failCount = 0;
$pageResults = [];

function assertTrue(bool $cond, string $label): void
{
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
    } else {
        $failCount++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function assertContains(string $needle, string $haystack, string $label): void
{
    assertTrue(str_contains($haystack, $needle), $label);
}

function assertNotContains(
    string $needle,
    string $haystack,
    string $label,
): void {
    assertTrue(!str_contains($haystack, $needle), $label);
}

// Set up Twig
$themeRoot = __DIR__ . "/../../core/temp/client/Perfect";
$loader = new Twig\Loader\FilesystemLoader($themeRoot);
$twig = new Twig\Environment($loader, ["cache" => false]);

$templateRoot = $themeRoot;
$pages = themeBuilderPages();

$totalPages = 0;
$passedPages = 0;

foreach ($pages as $pageSlug => $pageConfig) {
    $pageSlug = (string) $pageSlug;
    foreach (["auth", "guest"] as $audience) {
        $totalPages++;

        $templateFile = $pageConfig["template"];
        $templatePath = $templateRoot . "/" . $templateFile;

        if (!file_exists($templatePath)) {
            fwrite(
                STDERR,
                "SKIP: Template {$templateFile} not found for page {$pageSlug} ({$audience})\n",
            );
            continue;
        }

        try {
            // 1. Render the registered Twig template
            $previewData = themeBuilderPreviewData($pageSlug, $audience);
            $rendered = $twig->render($templateFile, $previewData);

            // 2. Extract the configured BLD marker occurrence
            $startMarker = "<!-- BLD:CONTENT:START -->";
            $endMarker = "<!-- BLD:CONTENT:END -->";
            $extracted = themeBuilderExtractMarkedFragment(
                $rendered,
                $startMarker,
                $endMarker,
            );

            if ($extracted === null) {
                fwrite(
                    STDERR,
                    "SKIP: No BLD markers found for {$pageSlug} ({$audience})\n",
                );
                continue;
            }

            // 3. Run themeBuilderPrepareTrustedPreviewHtml()
            $prepared = themeBuilderPrepareTrustedPreviewHtml($extracted);

            // 4. Parse output with DOMDocument
            $doc = new DOMDocument();
            $internalErrors = libxml_use_internal_errors(true);
            $doc->loadHTML(
                "<div id=\"bld-test-root\">" . $prepared . "</div>",
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
            );
            libxml_use_internal_errors($internalErrors);

            $root = $doc->getElementById("bld-test-root");

            // 5. Assert the output is non-empty
            assertTrue(
                $root !== null && $root->childNodes->length > 0,
                "{$pageSlug} ({$audience}): Output is non-empty",
            );

            // 6. Assert no script/style/link/iframe/object/embed/applet elements
            $forbiddenTagNames = [
                "script",
                "style",
                "link",
                "iframe",
                "object",
                "embed",
                "applet",
            ];
            if ($root) {
                $elements = $root->getElementsByTagName("*");
                foreach ($elements as $el) {
                    $tag = strtolower($el->tagName);
                    assertTrue(
                        !in_array($tag, $forbiddenTagNames, true),
                        "{$pageSlug} ({$audience}): No {$tag} element",
                    );
                }
            }

            // 7. Assert no on* attributes, action, method, target, formaction, or srcdoc
            $forbiddenAttrs = [
                "action",
                "method",
                "target",
                "formaction",
                "srcdoc",
            ];
            if ($root) {
                $elements = $root->getElementsByTagName("*");
                foreach ($elements as $el) {
                    foreach ($el->attributes as $attr) {
                        $lowerName = strtolower($attr->name);
                        assertTrue(
                            !str_starts_with($lowerName, "on"),
                            "{$pageSlug} ({$audience}): No on* attribute ({$attr->name})",
                        );
                        assertTrue(
                            !in_array($lowerName, $forbiddenAttrs, true),
                            "{$pageSlug} ({$audience}): No {$attr->name} attribute",
                        );
                    }
                }
            }

            $pageResults[] = "PASS: {$pageSlug} ({$audience})";
            $passedPages++;
        } catch (Throwable $e) {
            fwrite(
                STDERR,
                "FAIL: {$pageSlug} ({$audience}): {$e->getMessage()}\n",
            );
            $failCount++;
        }
    }
}

// New Order-specific assertions
try {
    $noData = themeBuilderPreviewData("neworder", "auth");
    $rendered = $twig->render("neworder.twig", $noData);
    $extracted = themeBuilderExtractMarkedFragment(
        $rendered,
        "<!-- BLD:CONTENT:START -->",
        "<!-- BLD:CONTENT:END -->",
    );
    assertTrue($extracted !== null, "New Order BLD markers found");
    $prepared = themeBuilderPrepareTrustedPreviewHtml($extracted ?? "");

    // Assert key elements
    assertContains('id="orderForm"', $prepared, "New Order: orderForm exists");
    assertContains(
        'id="serviceSearchInput"',
        $prepared,
        "New Order: serviceSearchInput exists",
    );
    assertContains(
        'id="neworder_category"',
        $prepared,
        "New Order: neworder_category exists",
    );
    assertContains(
        'id="neworder_services"',
        $prepared,
        "New Order: neworder_services exists",
    );
    assertContains(
        "place-order-btn",
        $prepared,
        "New Order: place-order-btn exists",
    );
    assertContains(
        'data-bld-preview-inert="1"',
        $prepared,
        "New Order: preview inert markers present",
    );

    // Assert no script tags
    assertNotContains("<script", $prepared, "New Order: no script tags");

    // Assert no live form action
    assertNotContains(
        'action="',
        $prepared,
        "New Order: no form action attribute",
    );
    assertNotContains(
        'method="',
        $prepared,
        "New Order: no form method attribute",
    );

    $pageResults[] = "PASS: New Order specific assertions";
    $passedPages++;
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: New Order specific: {$e->getMessage()}\n");
    $failCount++;
}

// Summary
echo "\n--- Preview Contract Test Summary ---\n";
foreach ($pageResults as $result) {
    echo "  {$result}\n";
}
echo "------------------------------------\n";
$total = $passCount + $failCount;
echo "preview_contract_test: " .
    ($failCount === 0 ? "PASS" : "FAIL") .
    " ({$passCount}/{$total} passed, {$failCount} failed)\n";
exit($failCount > 0 ? 1 : 0);
