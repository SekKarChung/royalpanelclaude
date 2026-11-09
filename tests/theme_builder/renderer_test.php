<?php
declare(strict_types=1);

// Standalone renderer test — exits nonzero on failure.
require_once __DIR__ . "/../../core/lib/layout_renderer.php";
require_once __DIR__ . "/../../core/lib/theme_builder_pages.php";

$passCount = 0;
$failCount = 0;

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
    assertTrue(
        strpos($haystack, $needle) !== false,
        "{$label} (expected to contain: {$needle})",
    );
}

function assertNotContains(
    string $needle,
    string $haystack,
    string $label,
): void {
    assertTrue(
        strpos($haystack, $needle) === false,
        "{$label} (expected NOT to contain: {$needle})",
    );
}

// Minimal user data
$userData = [
    "user" => [
        "client_id" => 1,
        "username" => "test",
        "email" => "test@test.com",
        "balance" => "100.00",
        "currency" => "$",
        "auth" => 1,
        "lang" => "en",
    ],
    "services" => [["id" => 1, "name" => "Test Service"]],
    "_services" => [["id" => 1, "name" => "Test Service"]],
    "orders" => [],
    "_recent_orders" => [],
    "faqList" => [],
    "_faq_items" => [],
    "newsList" => [],
    "_news_items" => [],
    "settings" => [
        "site_name" => "Test",
        "site_url" => "http://localhost",
        "currency_symbol" => "$",
    ],
];

// ── 1. Schema-5 before/after order ──
$layout1 = [
    "bld-schema-version" => 5,
    "bld-page" => "dashboard",
    "sections" => [
        "account-dashboard" => [
            "before" => [
                [
                    "type" => "text",
                    "tagName" => "div",
                    "content" => "BEFORE_BLOCK",
                ],
            ],
            "after" => [
                [
                    "type" => "text",
                    "tagName" => "div",
                    "content" => "AFTER_BLOCK",
                ],
            ],
        ],
    ],
];
$fragments = renderBuilderSectionFragments($layout1, $userData);
assertTrue(isset($fragments["account-dashboard"]), "1a. Section key exists");
assertContains(
    "BEFORE_BLOCK",
    $fragments["account-dashboard"]["before"],
    "1b. Before slot rendered",
);
assertContains(
    "AFTER_BLOCK",
    $fragments["account-dashboard"]["after"],
    "1c. After slot rendered",
);

// ── 2. Schema-4 components fallback to after ──
$layout2 = [
    "bld-schema-version" => 4,
    "bld-page" => "dashboard",
    "sections" => [
        "account-dashboard" => [
            "before" => [],
            "components" => [
                [
                    "type" => "text",
                    "tagName" => "div",
                    "content" => "SCHEMA4_FALLBACK",
                ],
            ],
        ],
    ],
];
$fragments = renderBuilderSectionFragments($layout2, $userData);
assertContains(
    "SCHEMA4_FALLBACK",
    $fragments["account-dashboard"]["after"],
    "2. Schema-4 components fallback to after",
);

// ── 3. Props are passed (via services-preview block) ──
// We can't easily test Twig rendering without a full Twig env, but we can
// verify that sections with component props don't crash.
$layout3 = [
    "bld-schema-version" => 5,
    "bld-page" => "neworder",
    "sections" => [
        "page-header" => [
            "before" => [
                [
                    "type" => "services-preview",
                    "tagName" => "div",
                    "components" => [],
                    "props" => ["max_items" => 5],
                    "attributes" => [],
                ],
            ],
            "after" => [],
        ],
        "order-form" => ["before" => [], "after" => []],
    ],
];
$fragments = renderBuilderSectionFragments($layout3, $userData);
assertTrue(isset($fragments["page-header"]), "3. Props rendered without error");

// ── 4. Guest-blocked components render empty ──
$layout4 = [
    "bld-schema-version" => 5,
    "bld-page" => "dashboard",
    "sections" => [
        "account-dashboard" => [
            "before" => [
                [
                    "type" => "balance-widget",
                    "tagName" => "div",
                    "components" => [],
                ],
            ],
            "after" => [],
        ],
    ],
];
$guestUser = $userData;
$guestUser["user"]["auth"] = 0;
$fragments = renderBuilderSectionFragments($layout4, $guestUser);
assertTrue(
    trim($fragments["account-dashboard"]["before"]) === "",
    "4. Guest-blocked component renders empty",
);

// ── 5. Event attributes are not rendered ──
$layout5 = [
    "bld-schema-version" => 5,
    "bld-page" => "dashboard",
    "sections" => [
        "account-dashboard" => [
            "before" => [
                [
                    "type" => "text",
                    "tagName" => "button",
                    "attributes" => [
                        "onclick" => "alert(1)",
                        "class" => "my-btn",
                    ],
                    "content" => "Click",
                ],
            ],
            "after" => [],
        ],
    ],
];
$fragments = renderBuilderSectionFragments($layout5, $userData);
assertNotContains(
    "onclick",
    $fragments["account-dashboard"]["before"],
    "5. Event attribute stripped",
);

// ── 6. Hydration attributes are not rendered ──
$layout6 = [
    "bld-schema-version" => 5,
    "bld-page" => "dashboard",
    "sections" => [
        "account-dashboard" => [
            "before" => [
                [
                    "type" => "text",
                    "tagName" => "div",
                    "attributes" => [
                        "data-bld-hydrated" => "true",
                        "data-bld-loaded" => "1",
                    ],
                    "content" => "Hydrated",
                ],
            ],
            "after" => [],
        ],
    ],
];
$fragments = renderBuilderSectionFragments($layout6, $userData);
assertNotContains(
    "data-bld-hydrated",
    $fragments["account-dashboard"]["before"],
    "6a. data-bld-hydrated stripped",
);
assertNotContains(
    "data-bld-loaded",
    $fragments["account-dashboard"]["before"],
    "6b. data-bld-loaded stripped",
);

// ── 7. Layout CSS contains scoped custom rules ──
$layout7 = [
    "bld-schema-version" => 5,
    "bld-page" => "dashboard",
    "sections" => ["account-dashboard" => ["before" => [], "after" => []]],
    "gjs-styles" => [
        [
            "selectors" => [
                [
                    "name" => "bld-i-bld-test0001",
                    "type" => 1,
                ],
            ],
            "style" => ["color" => "red"],
        ],
    ],
];
$css = renderBuilderLayoutCss($layout7);
assertContains(
    ".bld-i-bld-test0001 {color: red}",
    $css,
    "7a. Stable custom class in CSS",
);
assertContains("color: red", $css, "7b. Custom style in CSS");

// ── 8. Layout CSS contains no :root ──
assertNotContains(":root", $css, "8. Layout CSS has no :root");

// ── 9. Theme color CSS contains one :root ──
$colorCss = renderBuilderThemeColorCss(["--smm-primary" => "#ff0000"]);
assertContains(":root", $colorCss, "9a. Theme color CSS has :root");
assertContains("#ff0000", $colorCss, "9b. Theme color value present");

// ── 11. Responsive and state CSS ──
$responsiveRules = [
    [
        "selectors" => [
            [
                "name" => "bld-i-bld-test0001",
                "type" => 1,
            ],
        ],
        "style" => ["padding" => "20px"],
    ],
    [
        "selectors" => [
            [
                "name" => "bld-i-bld-test0001",
                "type" => 1,
            ],
        ],
        "state" => "hover",
        "style" => ["color" => "#ffffff"],
    ],
    [
        "selectors" => [
            [
                "name" => "bld-i-bld-test0001",
                "type" => 1,
            ],
        ],
        "atRuleType" => "media",
        "mediaText" => "(max-width: 375px)",
        "style" => ["padding" => "8px"],
    ],
];
$responsiveCss = renderBuilderCssFromRules($responsiveRules);
assertContains(
    ".bld-i-bld-test0001 {padding: 20px}",
    $responsiveCss,
    "11a. Base card rule",
);
assertContains(
    ".bld-i-bld-test0001:hover {color: #ffffff}",
    $responsiveCss,
    "11b. Stable hover state rule",
);
assertContains(
    "@media (max-width: 375px) {.bld-i-bld-test0001 {padding: 8px}}",
    $responsiveCss,
    "11c. Stable media query rule",
);
assertNotContains(
    "#hero",
    $responsiveCss,
    "11d. ID selector omitted by stable selector contract",
);
// Mobile padding rule must NOT appear outside a media query
// (only the wrapped version inside @media is allowed)
$mobileRulePos = strpos($responsiveCss, ".bld-i-bld-test0001 {padding: 8px}");
$mediaQueryPos = strpos($responsiveCss, "@media");
assertTrue(
    $mobileRulePos === false ||
        ($mediaQueryPos !== false && $mobileRulePos > $mediaQueryPos),
    "11e. Mobile rule is not duplicated without media wrapper",
);

// ── 12. Runtime layout support for schema 3/4/5 ──
$supportCases = [
    [3, "section-patches", true, "Schema 3 valid"],
    [3, "section-patches-with-base-overrides", false, "Schema 3 wrong mode"],
    [3, "section-slots-with-base-overrides", false, "Schema 3 wrong mode v5"],
    [4, "section-patches-with-base-overrides", true, "Schema 4 valid"],
    [4, "section-patches", false, "Schema 4 wrong mode"],
    [4, "section-slots-with-base-overrides", false, "Schema 4 wrong mode v5"],
    [5, "section-slots-with-base-overrides", true, "Schema 5 valid"],
    [5, "section-patches", false, "Schema 5 wrong mode"],
    [5, "section-patches-with-base-overrides", false, "Schema 5 wrong mode v4"],
    [6, "section-slots-with-node-overrides", true, "Schema 6 valid"],
    [6, "section-patches", false, "Schema 6 wrong mode"],
    [6, "section-slots-with-base-overrides", false, "Schema 6 wrong mode v5"],
    [0, "", false, "Unknown schema/mode"],
    [99, "unknown", false, "Completely unknown"],
];

foreach ($supportCases as $case) {
    $layout = [
        "bld-schema-version" => $case[0],
        "bld-mode" => $case[1],
    ];
    $result = themeBuilderIsRuntimeLayoutSupported($layout);
    assertTrue(
        $result === $case[2],
        "10. {$case[3]}: expected " .
            ($case[2] ? "true" : "false") .
            ", got " .
            ($result ? "true" : "false"),
    );
}

// ── Summary ──
// ── 11. Strict component rendering (F19): nested block failures must
// propagate in strict mode and stay tolerant by default. ──
$throwingTwig = new class {
    public function getLoader()
    {
        return new class {
            public function exists($name)
            {
                return true;
            }
        };
    }

    public function render($template, $context = [])
    {
        throw new RuntimeException("TWIG_DOUBLE_FAILURE");
    }
};

function buildFailingBlockComponent(): array
{
    return [
        "type" => "recent-orders-table",
        "tagName" => "div",
        "attributes" => [
            "data-gjs-type" => "recent-orders-table",
            "data-bld-origin" => "custom",
            "data-bld-block-id" => "recent-orders-table",
        ],
        "props" => [],
    ];
}

function buildFailingBlockLayout(array $after): array
{
    return [
        "bld-schema-version" => THEME_BUILDER_SCHEMA_VERSION,
        "bld-mode" => THEME_BUILDER_MODE,
        "bld-page" => "dashboard",
        "bld-theme" => "Perfect",
        "sections" => [
            "account-dashboard" => [
                "before" => [],
                "after" => $after,
            ],
        ],
        "base-overrides" => [],
        "gjs-styles" => [],
    ];
}

// Top-level block failure in strict mode.
$topLevelThrown = null;
try {
    renderBuilderSectionFragments(
        buildFailingBlockLayout([buildFailingBlockComponent()]),
        $userData,
        $throwingTwig,
        true,
    );
} catch (Throwable $e) {
    $topLevelThrown = $e;
}
assertTrue(
    $topLevelThrown !== null,
    "11a. Strict rendering rethrows a top-level block template failure",
);
$strictFailureSource = $topLevelThrown;
while (
    $strictFailureSource !== null &&
    strpos($strictFailureSource->getMessage(), "TWIG_DOUBLE_FAILURE") === false
) {
    $strictFailureSource = $strictFailureSource->getPrevious();
}
assertTrue(
    $strictFailureSource !== null,
    "11b. Strict exception chain identifies the block template failure",
);

// Tolerant mode keeps the previous behavior (no throw).
$tolerantFragments = renderBuilderSectionFragments(
    buildFailingBlockLayout([buildFailingBlockComponent()]),
    $userData,
    $throwingTwig,
    false,
);
assertTrue(
    isset($tolerantFragments["account-dashboard"]),
    "11c. Tolerant rendering still returns the section",
);

// The same block nested inside a custom section must also fail in strict mode.
$nestedComponent = [
    "type" => "bld-section",
    "tagName" => "div",
    "attributes" => [
        "data-bld-type" => "section",
        "data-bld-origin" => "custom",
        "data-bld-instance" => "bld-nested00000001",
    ],
    "components" => [buildFailingBlockComponent()],
];
$nestedThrown = null;
try {
    renderBuilderSectionFragments(
        buildFailingBlockLayout([$nestedComponent]),
        $userData,
        $throwingTwig,
        true,
    );
} catch (Throwable $e) {
    $nestedThrown = $e;
}
assertTrue(
    $nestedThrown !== null,
    "11d. Nested block template failure is detected in strict mode",
);
$nestedTolerant = renderBuilderSectionFragments(
    buildFailingBlockLayout([$nestedComponent]),
    $userData,
    $throwingTwig,
    false,
);
assertTrue(
    isset($nestedTolerant["account-dashboard"]),
    "11e. Nested tolerant rendering still returns the section",
);

$total = $passCount + $failCount;
fwrite(
    STDERR,
    "renderer_test: {$passCount} passed, {$failCount} failed out of {$total}\n",
);

if ($failCount > 0) {
    exit(1);
}

echo "renderer_test: PASS\n";
exit(0);
