<?php
declare(strict_types=1);

// Standalone migrator test — exits nonzero on failure.
require_once __DIR__ . "/../../core/lib/theme_builder_migrator.php";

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

// ── 1. Schema 3 components migrate to after ──
$layout1 = [
    "bld-schema-version" => 3,
    "bld-mode" => "section-patches",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => [
            "components" => [
                [
                    "type" => "text",
                    "tagName" => "div",
                    "content" => "SCHEMA3_BLOCK",
                ],
            ],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout1);
assertTrue(
    $result["bld-schema-version"] === THEME_BUILDER_SCHEMA_VERSION,
    "1a. Schema upgraded to current",
);
assertTrue(
    isset($result["sections"]["account-dashboard"]["after"]) &&
        count($result["sections"]["account-dashboard"]["after"]) === 1 &&
        $result["sections"]["account-dashboard"]["after"][0]["content"] ===
            "SCHEMA3_BLOCK",
    "1b. Schema 3 components → after slot",
);

// ── 2. Schema 4 components migrate to after ──
$layout2 = [
    "bld-schema-version" => 4,
    "bld-mode" => "section-patches-with-base-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => [
            "components" => [
                [
                    "type" => "text",
                    "tagName" => "div",
                    "content" => "SCHEMA4_BLOCK",
                ],
            ],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout2);
assertTrue(
    $result["bld-schema-version"] === THEME_BUILDER_SCHEMA_VERSION,
    "2a. Schema 4 upgraded to current",
);
assertTrue(
    isset($result["sections"]["account-dashboard"]["after"]) &&
        count($result["sections"]["account-dashboard"]["after"]) === 1 &&
        $result["sections"]["account-dashboard"]["after"][0]["content"] ===
            "SCHEMA4_BLOCK",
    "2b. Schema 4 components → after slot",
);

// ── 3. Schema 5 before/after preserved ──
$layout3 = [
    "bld-schema-version" => 5,
    "bld-mode" => "section-slots-with-base-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => [
            "before" => [
                ["type" => "text", "tagName" => "div", "content" => "BEFORE"],
            ],
            "after" => [
                ["type" => "text", "tagName" => "div", "content" => "AFTER"],
            ],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout3);
assertTrue(
    isset($result["sections"]["account-dashboard"]["before"]) &&
        count($result["sections"]["account-dashboard"]["before"]) === 1 &&
        $result["sections"]["account-dashboard"]["before"][0]["content"] ===
            "BEFORE",
    "3a. Schema 5 before preserved",
);
assertTrue(
    isset($result["sections"]["account-dashboard"]["after"]) &&
        count($result["sections"]["account-dashboard"]["after"]) === 1 &&
        $result["sections"]["account-dashboard"]["after"][0]["content"] ===
            "AFTER",
    "3b. Schema 5 after preserved",
);

// ── 4. Base overrides with valid shape preserved, invalid entries dropped ──
$layout4 = [
    "bld-schema-version" => 3,
    "bld-mode" => "section-patches",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [],
    "base-overrides" => [
        "account-dashboard" => [
            "dashboard.root" => ["styles" => ["width" => "100%"]],
            "custom-prop" => true,
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout4);
assertTrue(
    isset($result["base-overrides"]["account-dashboard"]["dashboard.root"]),
    "4a. Valid style override preserved",
);
assertTrue(
    !isset($result["base-overrides"]["account-dashboard"]["custom-prop"]),
    "4b. Non-array override entry dropped by normalizer",
);

// ── 5. gjs-styles canonicalized from list-style ──
$layout5 = [
    "bld-schema-version" => 3,
    "bld-mode" => "section-patches",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [],
    "gjs-styles" => [
        [
            "selectors" => [
                [
                    "name" => "bld-i-bld-test0001",
                    "type" => 1,
                ],
            ],
            "style" => ["color:#ffffff", "padding:12px", ["margin" => "4px"]],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout5);
assertTrue(
    isset($result["gjs-styles"]) && count($result["gjs-styles"]) === 1,
    "5a. gjs-styles entry preserved after canonicalization",
);
assertTrue(
    $result["gjs-styles"][0]["style"] === [
        "color" => "#ffffff",
        "padding" => "12px",
        "margin" => "4px",
    ],
    "5b. List-style CSS canonicalized to associative",
);

// ── 6. Legacy colors preserved ──
$layout6 = [
    "bld-schema-version" => 3,
    "bld-mode" => "section-patches",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [],
    "bld-color-vars" => ["--smm-primary" => "#ff0000"],
];
$result = themeBuilderMigrateLayoutToCurrent($layout6);
assertTrue(
    isset($result["bld-color-vars"]["--smm-primary"]) &&
        $result["bld-color-vars"]["--smm-primary"] === "#ff0000",
    "6a. Valid legacy bld-color-vars preserved as fallback",
);
assertTrue(
    $result["bld-schema-version"] === THEME_BUILDER_SCHEMA_VERSION &&
        $result["bld-mode"] === THEME_BUILDER_MODE,
    "6b. Schema/mode upgraded to current",
);

// ── 7. Unsupported schema throws ──
$caught = false;
try {
    themeBuilderMigrateLayoutToCurrent([
        "bld-schema-version" => 99,
        "bld-mode" => "unknown",
    ]);
} catch (InvalidArgumentException $e) {
    $caught = true;
}
assertTrue($caught, "7. Unsupported schema throws InvalidArgumentException");

// ── 8. Empty sections handled ──
$layout8 = [
    "bld-schema-version" => 3,
    "bld-mode" => "section-patches",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => [],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout8);
assertTrue(
    isset($result["sections"]["account-dashboard"]["before"]) &&
        isset($result["sections"]["account-dashboard"]["after"]) &&
        count($result["sections"]["account-dashboard"]["after"]) === 0,
    "8. Empty section creates empty before/after",
);

// ── 9. Schema-5 style-only base overrides migrate to schema 6 ──
$layout9 = [
    "bld-schema-version" => 5,
    "bld-mode" => "section-slots-with-base-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "account-dashboard" => [
            "dashboard.root" => ["styles" => ["color" => "#ff0000"]],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout9);
assertTrue(
    $result["bld-schema-version"] === THEME_BUILDER_SCHEMA_VERSION &&
        $result["bld-mode"] === THEME_BUILDER_MODE,
    "9a. Schema-5 layout upgraded to schema-6",
);
assertTrue(
    isset($result["base-overrides"]["account-dashboard"]["dashboard.root"]),
    "9b. Schema-5 style overrides preserved",
);
assertTrue(
    isset(
        $result["base-overrides"]["account-dashboard"]["dashboard.root"][
            "styles"
        ]["color"],
    ),
    "9c. Style value preserved after migration",
);
assertTrue(
    !isset(
        $result["base-overrides"]["account-dashboard"]["dashboard.root"][
            "content"
        ],
    ),
    "9d. Content not invented for old style-only override",
);
assertTrue(
    !isset(
        $result["base-overrides"]["account-dashboard"]["dashboard.root"][
            "attributes"
        ],
    ),
    "9e. Attributes not invented for old style-only override",
);

// ── 10. Schema-6 content and attributes remain after normalization ──
$layout10 = [
    "bld-schema-version" => 6,
    "bld-mode" => "section-slots-with-node-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "account-dashboard" => [
            "dashboard.profile-title" => [
                "styles" => ["color" => "#ffffff"],
                "content" => "My Profile",
                "attributes" => ["title" => "Edit"],
            ],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout10);
assertTrue(
    isset(
        $result["base-overrides"]["account-dashboard"][
            "dashboard.profile-title"
        ]["content"],
    ),
    "10a. Schema-6 content preserved",
);
assertTrue(
    $result["base-overrides"]["account-dashboard"]["dashboard.profile-title"][
        "content"
    ] === "My Profile",
    "10b. Content value intact",
);
assertTrue(
    isset(
        $result["base-overrides"]["account-dashboard"][
            "dashboard.profile-title"
        ]["attributes"]["title"],
    ),
    "10c. Schema-6 attributes preserved",
);

// ── 11. List-shaped attributes normalize to omission ──
$layout11 = [
    "bld-schema-version" => 6,
    "bld-mode" => "section-slots-with-node-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "account-dashboard" => [
            "dashboard.profile-title" => [
                "attributes" => ["href", "title"],
            ],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout11);
$node = $result["base-overrides"]["account-dashboard"][
    "dashboard.profile-title"
] ?? [];
assertTrue(
    !isset($node["attributes"]),
    "11. List-shaped attributes removed during normalization",
);

// ── 12. Unknown override keys are dropped ──
$layout12 = [
    "bld-schema-version" => 6,
    "bld-mode" => "section-slots-with-node-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "account-dashboard" => [
            "dashboard.profile-title" => [
                "styles" => ["color" => "#fff"],
                "html" => "<p>evil</p>",
                "unk" => true,
            ],
        ],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout12);
$node = $result["base-overrides"]["account-dashboard"][
    "dashboard.profile-title"
] ?? [];
assertTrue(
    isset($node["styles"]),
    "12a. Valid style key preserved",
);
assertTrue(
    !isset($node["html"]),
    "12b. Unknown 'html' key dropped",
);
assertTrue(
    !isset($node["unk"]),
    "12c. Unknown 'unk' key dropped",
);

// ── 13. Schema-5 base-overrides with non-array section skipped ──
$layout13 = [
    "bld-schema-version" => 5,
    "bld-mode" => "section-slots-with-base-overrides",
    "bld-page" => "dashboard",
    "bld-theme" => "test",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [
        "account-dashboard" => ["just-a-string"],
    ],
];
$result = themeBuilderMigrateLayoutToCurrent($layout13);
assertTrue(
    $result["bld-schema-version"] === THEME_BUILDER_SCHEMA_VERSION,
    "13a. Non-array section base-override does not crash migration",
);
// After normalization, list-shaped section should be removed
$section = $result["base-overrides"]["account-dashboard"] ?? [];
assertTrue(
    count($section) === 0,
    "13b. List-shaped section content removed",
);

// Stable selectors from GrapesJS may arrive as strings or class objects.
$css = themeBuilderNormalizeStableCssRules([
    ["selectors" => ["bld-i-bld-12345678"], "style" => ["padding-top" => "60px"]],
    ["selectors" => [["name" => "bld-i-bld-abcdefgh", "type" => 1]], "style" => ["color" => "#fff"]],
    ["selectors" => ["#temporary"], "style" => ["color" => "red"]],
    ["selectors" => [42], "style" => ["color" => "red"]],
]);
assertTrue(count($css["rules"]) === 2, "14a. Both stable selector shapes survive normalization");
assertTrue($css["rules"][0]["selectors"][0] === ["name" => "bld-i-bld-12345678", "type" => 1], "14b. String selector becomes a class object");
assertTrue($css["rules"][0]["style"]["padding-top"] === "60px", "14c. Block style survives normalization");
assertTrue($css["dropped"] === 2, "14d. Temporary IDs and invalid selector values are dropped");

// ── Summary ──
$total = $passCount + $failCount;
fwrite(
    STDERR,
    "migrator_test: {$passCount} passed, {$failCount} failed out of {$total}\n",
);

if ($failCount > 0) {
    exit(1);
}

echo "migrator_test: PASS\n";
exit(0);
