<?php
declare(strict_types=1);

// Standalone validator test — exits nonzero on failure.
require_once __DIR__ . "/../../core/lib/theme_builder_validator.php";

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

function assertErrorCode(
    array $result,
    string $expectedCode,
    string $label,
): void {
    $codes = array_map(function ($e) {
        return $e["code"] ?? "";
    }, $result["errors"]);
    assertTrue(
        in_array($expectedCode, $codes, true),
        "{$label} (expected error code: {$expectedCode})",
    );
}

// Dashboard page has section "account-dashboard"
$dashEmpty = [
    "bld-schema-version" => 7,
    "bld-mode" => "section-slots-with-node-overrides-v2",
    "bld-page" => "dashboard",
    "bld-theme" => "Perfect",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [],
    "gjs-styles" => [],
];

// Neworder page has sections "page-header" and "order-form"
$orderEmpty = [
    "bld-schema-version" => 7,
    "bld-mode" => "section-slots-with-node-overrides-v2",
    "bld-page" => "neworder",
    "bld-theme" => "Perfect",
    "sections" => [
        "page-header" => ["before" => [], "after" => []],
        "order-form" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [],
    "gjs-styles" => [],
];

// ── 1. Valid schema-5 empty layout (dashboard) ──
$result = themeBuilderValidateLayout($dashEmpty, "Perfect", "dashboard");
assertTrue($result["valid"], "1. Valid schema-6 empty layout");

// ── 2. Schema-4 rejected ──
$schema4 = $dashEmpty;
$schema4["bld-schema-version"] = 4;
$result = themeBuilderValidateLayout($schema4, "Perfect", "dashboard");
assertTrue(!$result["valid"], "2. Schema-4 rejected");
assertErrorCode($result, "SCHEMA_MISMATCH", "2a. Schema-4 error code");

// ── 3. Unknown section rejected ──
$unknownSection = $dashEmpty;
$unknownSection["sections"]["nonexistent-section"] = [
    "before" => [],
    "after" => [],
];
$result = themeBuilderValidateLayout($unknownSection, "Perfect", "dashboard");
assertTrue(!$result["valid"], "3. Unknown section rejected");
assertErrorCode(
    $result,
    "SECTION_NOT_ALLOWED",
    "3a. Unknown section error code",
);

// ── 4. Missing before slot rejected ──
$missingBefore = $dashEmpty;
$missingBefore["sections"]["account-dashboard"] = ["after" => []];
$result = themeBuilderValidateLayout($missingBefore, "Perfect", "dashboard");
assertTrue(!$result["valid"], "4. Missing before slot rejected");

// ── 5. Missing after slot rejected ──
$missingAfter = $dashEmpty;
$missingAfter["sections"]["account-dashboard"] = ["before" => []];
$result = themeBuilderValidateLayout($missingAfter, "Perfect", "dashboard");
assertTrue(!$result["valid"], "5. Missing after slot rejected");

// ── 6. Disabled transactional block rejected ──
$disabledBlock = $orderEmpty;
$disabledBlock["sections"]["page-header"]["before"] = [
    [
        "type" => "template-neworder-form",
        "tagName" => "div",
        "components" => [],
    ],
];
$result = themeBuilderValidateLayout($disabledBlock, "Perfect", "neworder");
assertTrue(!$result["valid"], "6. Disabled transactional block rejected");
assertErrorCode($result, "BLOCK_NOT_ALLOWED", "6a. Disabled block error code");

// ── 7. Unknown prop rejected ──
$unknownProp = $orderEmpty;
$unknownProp["sections"]["page-header"]["before"] = [
    [
        "type" => "services-preview",
        "tagName" => "div",
        "components" => [],
        "props" => ["nonexistent_prop" => true],
    ],
];
$result = themeBuilderValidateLayout($unknownProp, "Perfect", "neworder");
assertTrue(!$result["valid"], "7. Unknown prop rejected");

// ── 8. max_items=0 rejected ──
$maxZero = $orderEmpty;
$maxZero["sections"]["page-header"]["before"] = [
    [
        "type" => "services-preview",
        "tagName" => "div",
        "components" => [],
        "props" => ["max_items" => 0],
    ],
];
$result = themeBuilderValidateLayout($maxZero, "Perfect", "neworder");
assertTrue(!$result["valid"], "8. max_items=0 rejected");

// ── 9. max_items=51 rejected ──
$maxOver = $orderEmpty;
$maxOver["sections"]["page-header"]["before"] = [
    [
        "type" => "services-preview",
        "tagName" => "div",
        "components" => [],
        "props" => ["max_items" => 51],
    ],
];
$result = themeBuilderValidateLayout($maxOver, "Perfect", "neworder");
assertTrue(!$result["valid"], "9. max_items=51 rejected");

// ── 10. Imported form fragment rejected ──
$importedForm = $orderEmpty;
$importedForm["sections"]["page-header"]["before"] = [
    [
        "type" => "text",
        "tagName" => "div",
        "components" => [],
        "content" =>
            '<form action="process.php"><input name="cc"><button>Submit</button></form>',
    ],
];
$result = themeBuilderValidateLayout($importedForm, "Perfect", "neworder");
assertTrue(!$result["valid"], "10. Imported form fragment rejected");

// ── 11. JavaScript URL rejected ──
$jsUrl = $orderEmpty;
$jsUrl["sections"]["page-header"]["before"] = [
    [
        "type" => "link",
        "tagName" => "a",
        "attributes" => ["href" => "javascript:alert(1)"],
        "components" => [],
    ],
];
$result = themeBuilderValidateLayout($jsUrl, "Perfect", "neworder");
assertTrue(!$result["valid"], "11. JavaScript URL rejected");

// ── 12. More than 250 components rejected ──
$tooMany = $orderEmpty;
$components = [];
for ($i = 0; $i < 251; $i++) {
    $components[] = ["type" => "text", "tagName" => "div", "components" => []];
}
$tooMany["sections"]["page-header"]["before"] = $components;
$result = themeBuilderValidateLayout($tooMany, "Perfect", "neworder");
assertTrue(!$result["valid"], "12. More than 250 components rejected");
assertErrorCode($result, "COMPONENT_LIMIT", "12a. Component limit error code");

// ── 13. More than 20 nesting levels rejected ──
$deepNesting = $orderEmpty;
$nested = ["type" => "text", "tagName" => "div", "components" => []];
$inner = &$nested;
for ($i = 0; $i < 22; $i++) {
    $inner["components"] = [
        ["type" => "text", "tagName" => "div", "components" => []],
    ];
    $inner = &$inner["components"][0];
}
$deepNesting["sections"]["page-header"]["before"] = [$nested];
$result = themeBuilderValidateLayout($deepNesting, "Perfect", "neworder");
assertTrue(!$result["valid"], "13. More than 20 nesting levels rejected");

// ── 14. Valid base override accepted (using allowed property: “width” for dashboard.root) ──
$baseOverride = $dashEmpty;
$baseOverride["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.root" => ["styles" => ["width" => "100%"]],
    ],
];
$result = themeBuilderValidateLayout($baseOverride, "Perfect", "dashboard");
assertTrue($result["valid"], "14. Valid base override accepted");

// ── 15. Invalid base style property rejected ──
$invalidBaseStyle = $dashEmpty;
$invalidBaseStyle["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.root" => ["styles" => ["position" => "absolute"]],
    ],
];
$result = themeBuilderValidateLayout($invalidBaseStyle, "Perfect", "dashboard");
assertTrue(!$result["valid"], "15. Invalid base style property rejected");

// ── 16. Component with no props key is valid ──
$noProps = $dashEmpty;
$noProps["sections"]["account-dashboard"]["after"] = [
    ["type" => "smm-text", "tagName" => "div", "components" => [], "attributes" => ["data-bld-instance" => "bld-test16abcdefgh"]],
];
$result = themeBuilderValidateLayout($noProps, "Perfect", "dashboard");
assertTrue($result["valid"], "16. Component with no props key is valid");

// ── 17. Component with props => [] is valid ──
$emptyProps = $dashEmpty;
$emptyProps["sections"]["account-dashboard"]["after"] = [
    [
        "type" => "smm-text",
        "tagName" => "div",
        "components" => [],
        "props" => [],
        "attributes" => ["data-bld-instance" => "bld-test17abcdefgh"],
    ],
];
$result = themeBuilderValidateLayout($emptyProps, "Perfect", "dashboard");
assertTrue($result["valid"], "17. Component with props => [] is valid");

// ── 18. Component with props => ["bad"] is invalid (PROPS_INVALID) ──
$listProps = $dashEmpty;
$listProps["sections"]["account-dashboard"]["after"] = [
    [
        "type" => "smm-text",
        "tagName" => "div",
        "components" => [],
        "props" => ["bad"],
    ],
];
$result = themeBuilderValidateLayout($listProps, "Perfect", "dashboard");
assertTrue(!$result["valid"], "18. List-shaped props rejected");
assertErrorCode($result, "PROPS_INVALID", "18a. PROPS_INVALID for list props");

// ── 19. show_decimals => true is valid ──
$showDecimals = $dashEmpty;
$showDecimals["sections"]["account-dashboard"]["after"] = [
    [
        "type" => "balance-widget",
        "tagName" => "div",
        "components" => [],
        "props" => ["show_decimals" => true],
        "attributes" => ["data-bld-instance" => "bld-test19abcdefgh"],
    ],
];
$result = themeBuilderValidateLayout($showDecimals, "Perfect", "dashboard");
assertTrue($result["valid"], "19. show_decimals => true is valid");

// ── 20. currency_position => "before" is valid ──
$currencyPos = $dashEmpty;
$currencyPos["sections"]["account-dashboard"]["after"] = [
    [
        "type" => "balance-widget",
        "tagName" => "div",
        "components" => [],
        "props" => ["currency_position" => "before"],
        "attributes" => ["data-bld-instance" => "bld-test20abcdefgh"],
    ],
];
$result = themeBuilderValidateLayout($currencyPos, "Perfect", "dashboard");
assertTrue($result["valid"], "20. currency_position => 'before' is valid");

// ── 21. time_period => "month" is valid ──
$timePeriod = $dashEmpty;
$timePeriod["sections"]["account-dashboard"]["after"] = [
    [
        "type" => "total-spent-card",
        "tagName" => "div",
        "components" => [],
        "props" => ["time_period" => "month"],
        "attributes" => ["data-bld-instance" => "bld-test21abcdefgh"],
    ],
];
$result = themeBuilderValidateLayout($timePeriod, "Perfect", "dashboard");
assertTrue($result["valid"], "21. time_period => 'month' is valid");

// ── 22. Unknown prop remains invalid ──
$unknownProp2 = $dashEmpty;
$unknownProp2["sections"]["account-dashboard"]["after"] = [
    [
        "type" => "smm-text",
        "tagName" => "div",
        "components" => [],
        "props" => ["unknown_prop_xyz" => true],
    ],
];
$result = themeBuilderValidateLayout($unknownProp2, "Perfect", "dashboard");
assertTrue(!$result["valid"], "22. Unknown prop remains invalid");

// ── 23. Canonical CSS object is valid ──
$canonicalCss = $dashEmpty;
$canonicalCss["gjs-styles"] = [
    [
        "selectors" => [["name" => "bld-i-bld-abc12345678"]],
        "style" => ["color" => "#ff0000", "padding" => "12px"],
    ],
];
$result = themeBuilderValidateLayout($canonicalCss, "Perfect", "dashboard");
assertTrue($result["valid"], "23. Canonical CSS object is valid");

// ── 24. Numeric CSS property is invalid ──
$numericCss = $dashEmpty;
$numericCss["gjs-styles"] = [
    [
        "selectors" => [["name" => "test"]],
        "style" => ["0" => "color:#fff", "1" => "padding:12px"],
    ],
];
$result = themeBuilderValidateLayout($numericCss, "Perfect", "dashboard");
assertTrue(!$result["valid"], "24. Numeric CSS property is invalid");

// ── 25. Valid content override accepted ──
$validContent = $dashEmpty;
$validContent["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "styles" => ["color" => "#ffffff"],
            "content" => "My Profile",
        ],
    ],
];
$result = themeBuilderValidateLayout($validContent, "Perfect", "dashboard");
assertTrue($result["valid"], "25. Valid content override accepted");

// ── 26. Content on style-only node rejected ──
$contentOnStyleOnly = $dashEmpty;
$contentOnStyleOnly["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.root" => ["content" => "Should fail"],
    ],
];
$result = themeBuilderValidateLayout(
    $contentOnStyleOnly,
    "Perfect",
    "dashboard",
);
assertTrue(!$result["valid"], "26. Content on style-only node rejected");
assertErrorCode(
    $result,
    "BASE_CONTENT_NOT_ALLOWED",
    "26a. BASE_CONTENT_NOT_ALLOWED",
);

// ── 27. HTML in content rejected ──
$htmlContent = $dashEmpty;
$htmlContent["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "content" => "<script>alert(1)</script>",
        ],
    ],
];
$result = themeBuilderValidateLayout($htmlContent, "Perfect", "dashboard");
assertTrue(!$result["valid"], "27. HTML in content rejected");
assertErrorCode(
    $result,
    "BASE_CONTENT_MARKUP_NOT_ALLOWED",
    "27a. BASE_CONTENT_MARKUP_NOT_ALLOWED",
);

// ── 28. Twig in content rejected ──
$twigContent = $dashEmpty;
$twigContent["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "content" => "{{ user.name }}",
        ],
    ],
];
$result = themeBuilderValidateLayout($twigContent, "Perfect", "dashboard");
assertTrue(!$result["valid"], "28. Twig in content rejected");
assertErrorCode(
    $result,
    "BASE_CONTENT_MARKUP_NOT_ALLOWED",
    "28a. BASE_CONTENT_MARKUP_NOT_ALLOWED",
);

// ── 29. Valid href attribute accepted ──
$validHref = [
    "bld-schema-version" => 7,
    "bld-mode" => "section-slots-with-node-overrides-v2",
    "bld-page" => "login",
    "bld-theme" => "Perfect",
    "sections" => [
        "hero-banner" => ["before" => [], "after" => []],
        "info-sections" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "hero-banner" => [
            "login.services-cta" => [
                "attributes" => ["href" => "/services", "title" => "View"],
            ],
        ],
    ],
    "gjs-styles" => [],
];
$result = themeBuilderValidateLayout($validHref, "Perfect", "login");
assertTrue($result["valid"], "29. Valid href attribute accepted");

// ── 30. javascript: URL rejected in base attribute ──
$jsUrlAttr = [
    "bld-schema-version" => 6,
    "bld-mode" => "section-slots-with-node-overrides",
    "bld-page" => "login",
    "bld-theme" => "Perfect",
    "sections" => [
        "hero-banner" => ["before" => [], "after" => []],
        "info-sections" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "hero-banner" => [
            "login.services-cta" => [
                "attributes" => ["href" => "javascript:alert(1)"],
            ],
        ],
    ],
    "gjs-styles" => [],
];
$result = themeBuilderValidateLayout($jsUrlAttr, "Perfect", "login");
assertTrue(!$result["valid"], "30. javascript: URL rejected in base attribute");
assertErrorCode(
    $result,
    "BASE_ATTRIBUTE_URL_INVALID",
    "30a. BASE_ATTRIBUTE_URL_INVALID",
);

// ── 31. Unregistered attribute rejected ──
$unknownAttr = $dashEmpty;
$unknownAttr["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "attributes" => ["data-x" => "bad"],
        ],
    ],
];
$result = themeBuilderValidateLayout($unknownAttr, "Perfect", "dashboard");
assertTrue(!$result["valid"], "31. Unregistered attribute rejected");
assertErrorCode(
    $result,
    "BASE_ATTRIBUTE_NOT_ALLOWED",
    "31a. BASE_ATTRIBUTE_NOT_ALLOWED",
);

// ── 32. List-shaped attributes rejected ──
$listAttrs = $dashEmpty;
$listAttrs["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "attributes" => ["href", "title"],
        ],
    ],
];
$result = themeBuilderValidateLayout($listAttrs, "Perfect", "dashboard");
assertTrue(!$result["valid"], "32. List-shaped attributes rejected");
assertErrorCode(
    $result,
    "BASE_ATTRIBUTES_INVALID",
    "32a. BASE_ATTRIBUTES_INVALID",
);

// ── 33. Unknown override key rejected ──
$unknownKey = $dashEmpty;
$unknownKey["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "styles" => ["color" => "#fff"],
            "html" => "<p>bad</p>",
        ],
    ],
];
$result = themeBuilderValidateLayout($unknownKey, "Perfect", "dashboard");
assertTrue(!$result["valid"], "33. Unknown override key rejected");
assertErrorCode(
    $result,
    "BASE_OVERRIDE_KEY_NOT_ALLOWED",
    "33a. BASE_OVERRIDE_KEY_NOT_ALLOWED",
);

// ── 34. More than 400 node overrides rejected ──
$tooManyNodes = $dashEmpty;
$tooManyNodes["base-overrides"] = ["account-dashboard" => []];
for ($i = 0; $i < 401; $i++) {
    $tooManyNodes["base-overrides"]["account-dashboard"]["node-" . $i] = [
        "styles" => ["color" => "#fff"],
    ];
}
$result = themeBuilderValidateLayout($tooManyNodes, "Perfect", "dashboard");
assertTrue(!$result["valid"], "34. More than 400 node overrides rejected");
assertErrorCode($result, "BASE_NODE_LIMIT", "34a. BASE_NODE_LIMIT");

// ── 35. Content exceeds 2000 characters rejected ──
$longContent = $dashEmpty;
$longContent["base-overrides"] = [
    "account-dashboard" => [
        "dashboard.profile-title" => [
            "content" => str_repeat("X", 2001),
        ],
    ],
];
$result = themeBuilderValidateLayout($longContent, "Perfect", "dashboard");
assertTrue(!$result["valid"], "35. Content exceeds 2000 characters rejected");
assertErrorCode($result, "BASE_CONTENT_LIMIT", "35a. BASE_CONTENT_LIMIT");

// ── 36-39. Instance identity fixtures (comprehensive audit Steps 33-34) ──
function instanceFixtureComponent(string $instance, array $children = []): array
{
    return [
        "type" => "smm-text",
        "tagName" => "div",
        "components" => $children,
        "attributes" => [
            "data-bld-instance" => $instance,
            "data-bld-origin" => "custom",
        ],
    ];
}

// 36. Same ID in two different section slots fails.
$dupAcross = $dashEmpty;
$dupAcross["sections"]["account-dashboard"]["after"] = [
    instanceFixtureComponent("bld-dup-across-0001"),
];
$dupAcross["sections"]["account-dashboard"]["before"] = [
    instanceFixtureComponent("bld-dup-across-0001"),
];
$result = themeBuilderValidateLayout($dupAcross, "Perfect", "dashboard");
assertTrue(!$result["valid"], "36. Duplicate instance ID across slots rejected");
assertErrorCode(
    $result,
    "INSTANCE_ID_DUPLICATE",
    "36a. INSTANCE_ID_DUPLICATE across slots",
);

// 37. Same ID in a nested descendant fails.
$dupNested = $dashEmpty;
$dupNested["sections"]["account-dashboard"]["after"] = [
    instanceFixtureComponent("bld-dup-nested-0002", [
        instanceFixtureComponent("bld-dup-nested-0002"),
    ]),
];
$result = themeBuilderValidateLayout($dupNested, "Perfect", "dashboard");
assertTrue(!$result["valid"], "37. Duplicate nested instance ID rejected");
assertErrorCode(
    $result,
    "INSTANCE_ID_DUPLICATE",
    "37a. INSTANCE_ID_DUPLICATE nested",
);

// 38. Unique valid IDs pass.
$uniqueIds = $dashEmpty;
$uniqueIds["sections"]["account-dashboard"]["after"] = [
    instanceFixtureComponent("bld-unique-aaaa-0003", [
        instanceFixtureComponent("bld-unique-bbbb-0004"),
    ]),
];
$result = themeBuilderValidateLayout($uniqueIds, "Perfect", "dashboard");
assertTrue($result["valid"], "38. Unique instance IDs accepted");

// 39. A custom component claiming data-bld-key is rejected.
$forgedKey = $dashEmpty;
$forge = instanceFixtureComponent("bld-forged-key-0005");
$forge["attributes"]["data-bld-key"] = "account-dashboard";
$forgedKey["sections"]["account-dashboard"]["after"] = [$forge];
$result = themeBuilderValidateLayout($forgedKey, "Perfect", "dashboard");
assertTrue(!$result["valid"], "39. Forged registered section key rejected");
assertErrorCode(
    $result,
    "REGISTERED_SECTION_ATTRIBUTE_FORBIDDEN",
    "39a. REGISTERED_SECTION_ATTRIBUTE_FORBIDDEN",
);

// 40. Missing instance ID still fails with INSTANCE_ID_INVALID.
$missingId = $dashEmpty;
$missingId["sections"]["account-dashboard"]["after"] = [
    ["type" => "smm-text", "tagName" => "div", "components" => []],
];
$result = themeBuilderValidateLayout($missingId, "Perfect", "dashboard");
assertTrue(!$result["valid"], "40. Missing instance ID rejected");
assertErrorCode(
    $result,
    "INSTANCE_ID_INVALID",
    "40a. INSTANCE_ID_INVALID retained",
);

// 41. A fragment that escapes the synthetic HTML wrapper is still validated.
$wrapperEscape = $orderEmpty;
$wrapperEscape["sections"]["page-header"]["before"] = [
    [
        "type" => "text",
        "tagName" => "div",
        "components" => [],
        "content" => "</div><script>alert(1)</script><div>",
    ],
];
$result = themeBuilderValidateLayout($wrapperEscape, "Perfect", "neworder");
assertTrue(!$result["valid"], "41. Synthetic wrapper escape rejected");
assertErrorCode($result, "TAG_NOT_ALLOWED", "41a. Escaped script tag rejected");

// ── Summary ──
$total = $passCount + $failCount;
fwrite(
    STDERR,
    "validator_test: {$passCount} passed, {$failCount} failed out of {$total}\n",
);

if ($failCount > 0) {
    exit(1);
}

echo "validator_test: PASS\n";
exit(0);
