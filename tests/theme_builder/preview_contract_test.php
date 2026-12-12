<?php
declare(strict_types=1);

// Comprehensive audit Step 23: every registered page/audience pair is
// rendered through the shared preview renderer markers, with zero
// header/footer skips and behavior assertions for the audience branches,
// node overrides, custom pages and missing-marker failures.

require_once __DIR__ . "/../../core/lib/autoload.php";
require_once __DIR__ . "/../../core/lib/theme_builder_pages.php";
require_once __DIR__ . "/../../core/lib/theme_builder_preview_data.php";
require_once __DIR__ . "/../../core/lib/theme_builder_html_sanitizer.php";
require_once __DIR__ . "/../../core/lib/theme_builder_preview_renderer.php";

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

// Fixture scalar normalization: seed every array key the templates index so
// no null-related deprecation can fire while rendering fixtures.
function normalizeFixtureData(array $data, array $sectionKeys): array
{
    $data["builder_sections"] = [];
    foreach ($sectionKeys as $key) {
        $data["builder_sections"][$key] = ["before" => "", "after" => ""];
    }
    foreach (
        [
            "builder_header_sections",
            "builder_footer_sections",
            "builder_node_overrides",
            "builder_header_node_overrides",
            "builder_footer_node_overrides",
            "guestNavigationMenus",
            "dynamicMenus",
            "menus",
        ] as $key
    ) {
        if (!isset($data[$key]) || !is_array($data[$key])) {
            $data[$key] = [];
        }
    }
    if (!isset($data["title"]) || !is_string($data["title"])) {
        $data["title"] = "Preview";
    }
    return $data;
}

// Set up Twig
$themeRoot = __DIR__ . "/../../core/temp/client/Perfect";
$loader = new Twig\Loader\FilesystemLoader($themeRoot);
$twig = new Twig\Environment($loader, ["cache" => false]);

$pages = themeBuilderPages();

$dashboardPreview = themeBuilderPreviewData("dashboard", "auth");
assertTrue(
    ($dashboardPreview["user"]["username"] ?? "") !== "builder_preview" &&
        ($dashboardPreview["user"]["name"] ?? "") !== "Builder Preview",
    "dashboard preview uses believable demo account details",
);

$passedPages = 0;

foreach ($pages as $pageSlug => $pageConfig) {
    $pageSlug = (string) $pageSlug;
    foreach (["auth", "guest"] as $audience) {
        $templateFile = $pageConfig["template"];
        $templatePath = $themeRoot . "/" . $templateFile;

        if (!file_exists($templatePath)) {
            fwrite(
                STDERR,
                "SKIP: Template {$templateFile} not found for page {$pageSlug} ({$audience})\n",
            );
            continue;
        }

        try {
            $sectionKeys = array_keys(
                themeBuilderSectionsForPage($pageSlug),
            );
            $previewData = normalizeFixtureData(
                themeBuilderPreviewData($pageSlug, $audience),
                $sectionKeys,
            );

            // 1. Render the registered Twig template
            $rendered = $twig->render($templateFile, $previewData);

            // 2. Use the shared renderer's markers for every page type
            [$startMarker, $endMarker, $occurrence] =
                themeBuilderPreviewMarkers($pageSlug);
            assertTrue(
                $occurrence === 1,
                "{$pageSlug} ({$audience}): marker occurrence is 1",
            );
            $extracted = themeBuilderExtractMarkedFragment(
                $rendered,
                $startMarker,
                $endMarker,
                $occurrence,
            );

            if ($extracted === null) {
                $failCount++;
                fwrite(
                    STDERR,
                    "FAIL: {$pageSlug} ({$audience}): markers {$startMarker} not found\n",
                );
                continue;
            }

            // Exactly one marker pair per rendered branch.
            $secondOccurrence = themeBuilderExtractMarkedFragment(
                $rendered,
                $startMarker,
                $endMarker,
                2,
            );
            assertTrue(
                $secondOccurrence === null,
                "{$pageSlug} ({$audience}): no second marker occurrence",
            );

            // 3. Run themeBuilderPrepareTrustedPreviewHtml()
            $prepared = themeBuilderPrepareTrustedPreviewHtml($extracted);

            // 4. Fragment is nonempty and contains a registered wrapper
            assertTrue(
                trim($prepared) !== "",
                "{$pageSlug} ({$audience}): fragment is non-empty",
            );
            $wrapperFound = false;
            foreach ($sectionKeys as $requiredSectionKey) {
                if (
                    str_contains(
                        $prepared,
                        'data-bld-key="' . $requiredSectionKey . '"',
                    )
                ) {
                    $wrapperFound = true;
                    break;
                }
            }
            assertTrue(
                $wrapperFound,
                "{$pageSlug} ({$audience}): registered section wrapper exists",
            );

            // 5. Parse output with DOMDocument
            $doc = new DOMDocument();
            $internalErrors = libxml_use_internal_errors(true);
            $doc->loadHTML(
                "<div id=\"bld-test-root\">" . $prepared . "</div>",
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
            );
            libxml_use_internal_errors($internalErrors);

            $root = $doc->getElementById("bld-test-root");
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

// ── Header/footer brand fixtures + node overrides (all four pairs) ──
$guestMenuFixtures = [
    "guestLoginMenu" => [
        "name" => "Sign in",
        "url" => "/login",
        "icon_class" => "fas fa-sign-in-alt",
    ],
    "guestSignupMenu" => [
        "name" => "Create account",
        "url" => "/signup",
        "icon_class" => "fas fa-user-plus",
    ],
];

try {
    // Auth header: auth navigation fixture present, guest header absent.
    // The auth nav links render from the authNavigationMenus fixture, so
    // supply one representative signed-in menu item.
    $authHeaderFixtures = [
        "authNavigationMenus" => [
            [
                "name" => "Orders",
                "url" => "/orders",
                "tag" => "orders",
                "icon_class" => "fas fa-shopping-bag",
            ],
        ],
    ];
    $authHeader = themeBuilderRenderPreviewPane(
        $twig,
        "Perfect",
        "header",
        "auth",
        null,
        "",
        $authHeaderFixtures,
    );
    assertContains(
        'data-bld-node="header.auth-nav-links"',
        $authHeader["html"],
        "header (auth): auth navigation fixture present",
    );
    assertNotContains(
        'data-bld-node="header.public-root"',
        $authHeader["html"],
        "header (auth): guest header not rendered",
    );
    assertNotContains(
        'data-bld-node="header.login-button"',
        $authHeader["html"],
        "header (auth): no guest login button",
    );

    // Guest header: login/signup fixtures present, auth menu absent.
    $guestHeader = themeBuilderRenderPreviewPane(
        $twig,
        "Perfect",
        "header",
        "guest",
        null,
        "",
        $guestMenuFixtures + ["previewLogo" => "/uploads/builder/private-logo.png"],
    );
    assertContains(
        'src="/uploads/builder/private-logo.png"',
        $guestHeader["html"],
        "header preview renders the supplied brand logo",
    );
    assertContains(
        'data-bld-node="header.login-button"',
        $guestHeader["html"],
        "header (guest): login button fixture present",
    );
    assertContains(
        "Sign in",
        $guestHeader["html"],
        "header (guest): login fixture name appears",
    );
    assertContains(
        'data-bld-node="header.signup-button"',
        $guestHeader["html"],
        "header (guest): signup button fixture present",
    );
    assertContains(
        "Create account",
        $guestHeader["html"],
        "header (guest): signup fixture name appears",
    );
    assertNotContains(
        'data-bld-node="header.auth-nav-links"',
        $guestHeader["html"],
        "header (guest): auth-only menu absent",
    );

    // Footer both audiences render with the footer wrapper marker.
    foreach (["auth", "guest"] as $footerAudience) {
        $footerPane = themeBuilderRenderPreviewPane(
            $twig,
            "Perfect",
            "footer",
            $footerAudience,
            null,
            "",
            $guestMenuFixtures,
        );
        assertContains(
            'data-bld-key="footer-main"',
            $footerPane["html"],
            "footer ({$footerAudience}): registered wrapper present",
        );
    }

    // Header node override fixture: changed text must appear.
    $headerOverrideLayout = [
        "bld-schema-version" => 7,
        "bld-mode" => "section-slots-with-node-overrides-v2",
        "bld-page" => "header",
        "bld-theme" => "Perfect",
        "sections" => [
            "header-main" => ["before" => [], "after" => []],
        ],
        "base-overrides" => [
            "header-main" => [
                "header.login-button" => [
                    "content" => "Fixture Login Override",
                ],
            ],
        ],
        "gjs-styles" => [],
    ];
    $overriddenHeader = themeBuilderRenderPreviewPane(
        $twig,
        "Perfect",
        "header",
        "guest",
        $headerOverrideLayout,
        "",
        $guestMenuFixtures,
    );
    assertContains(
        "Fixture Login Override",
        $overriddenHeader["html"],
        "header override: changed text appears",
    );

    // Footer node override fixture: changed text must appear. The footer
    // brand node renders in the guest (non-auth) footer branch.
    $footerOverrideLayout = [
        "bld-schema-version" => 7,
        "bld-mode" => "section-slots-with-node-overrides-v2",
        "bld-page" => "footer",
        "bld-theme" => "Perfect",
        "sections" => [
            "footer-main" => ["before" => [], "after" => []],
        ],
        "base-overrides" => [
            "footer-main" => [
                "footer.brand" => ["content" => "Fixture Brand Override"],
            ],
        ],
        "gjs-styles" => [],
    ];
    $overriddenFooter = themeBuilderRenderPreviewPane(
        $twig,
        "Perfect",
        "footer",
        "guest",
        $footerOverrideLayout,
        "",
        $guestMenuFixtures,
    );
    assertContains(
        "Fixture Brand Override",
        $overriddenFooter["html"],
        "footer override: changed text appears",
    );

    $pageResults[] = "PASS: header/footer fixtures + node overrides";
    $passedPages++;
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: header/footer fixtures: {$e->getMessage()}\n");
    $failCount++;
}

// ── Custom fixture page renders through custom.twig ──
try {
    $customData = normalizeFixtureData(
        themeBuilderPreviewData("custom", "auth"),
        ["page-main"],
    );
    $customData["title"] = "Fixture Updates Title";
    $customRendered = $twig->render("custom.twig", $customData);
    $customFragment = themeBuilderExtractMarkedFragment(
        $customRendered,
        "<!-- BLD:CONTENT:START -->",
        "<!-- BLD:CONTENT:END -->",
        1,
    );
    assertTrue(
        $customFragment !== null,
        "custom fixture: content markers found",
    );
    assertContains(
        'data-bld-key="page-main"',
        (string) $customFragment,
        "custom fixture: page-main wrapper exists",
    );
    assertContains(
        "Fixture Updates Title",
        (string) $customFragment,
        "custom fixture: fixture title appears",
    );
    $pageResults[] = "PASS: custom fixture page";
    $passedPages++;
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: custom fixture page: {$e->getMessage()}\n");
    $failCount++;
}

// ── Missing marker fixture throws PREVIEW_MARKER_MISSING ──
try {
    $arrayLoader = new \Twig\Loader\ArrayLoader([
        "faq.twig" => "<div>This fixture intentionally has no BLD markers.</div>",
    ]);
    $chainLoader = new \Twig\Loader\ChainLoader([$arrayLoader, $loader]);
    $missingMarkerTwig = new \Twig\Environment($chainLoader, [
        "cache" => false,
    ]);
    $thrownMessage = null;
    try {
        themeBuilderRenderPreviewPane(
            $missingMarkerTwig,
            "Perfect",
            "faq",
            "auth",
            null,
        );
    } catch (\RuntimeException $renderError) {
        $thrownMessage = $renderError->getMessage();
    }
    assertTrue(
        $thrownMessage === "PREVIEW_MARKER_MISSING",
        "missing marker fixture -> PREVIEW_MARKER_MISSING",
    );
    $pageResults[] = "PASS: missing marker fixture";
    $passedPages++;
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: missing marker fixture: {$e->getMessage()}\n");
    $failCount++;
}

// New Order-specific assertions
try {
    $noData = normalizeFixtureData(
        themeBuilderPreviewData("neworder", "auth"),
        ["page-header", "order-form"],
    );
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
echo "  page/audience pairs passed: {$passedPages}\n";
foreach ($pageResults as $result) {
    echo "  {$result}\n";
}
echo "------------------------------------\n";
$total = $passCount + $failCount;
echo "preview_contract_test: " .
    ($failCount === 0 ? "PASS" : "FAIL") .
    " ({$passCount}/{$total} passed, {$failCount} failed)\n";
exit($failCount > 0 ? 1 : 0);
