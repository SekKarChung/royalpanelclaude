<?php
declare(strict_types=1);

require_once __DIR__ . "/../../core/lib/theme_builder_pages.php";
require_once __DIR__ . "/../../core/lib/theme_builder_blocks.php";
require_once __DIR__ . "/../../core/lib/theme_builder_validator.php";
require_once __DIR__ . "/../../core/lib/layout_renderer.php";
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

$jsSource = file_get_contents(
    __DIR__ . "/../../assets/js/builder/smm-blocks.js",
);
if ($jsSource === false) {
    fwrite(STDERR, "FAIL: Cannot read smm-blocks.js\n");
    exit(1);
}

preg_match_all("/b[mM]\.add\(|addBuilderBlock\(/", $jsSource, $matches);
assertTrue(
    count($matches[0]) > 0,
    "1a. At least one JS block registration found",
);

$jsBlockIds = [];
preg_match_all(
    '/(?:b[mM]\.add|addBuilderBlock)\s*\(\s*"([^"]+)"\s*,/',
    $jsSource,
    $idMatches,
);
foreach ($idMatches[1] as $id) {
    $jsBlockIds[$id] = ($jsBlockIds[$id] ?? 0) + 1;
}
assertTrue(count($jsBlockIds) > 0, "1b. At least one unique JS block ID");

$phpRegistry = themeBuilderBlockRegistry();
$phpAllIds = [];
$safeIds = [];
$advancedIds = [];
$disabledIds = [];
foreach ($phpRegistry as $id => $entry) {
    $phpAllIds[$id] = true;
    if ($entry["status"] === "safe") {
        $safeIds[] = $id;
    } elseif ($entry["status"] === "advanced") {
        $advancedIds[] = $id;
    } else {
        $disabledIds[] = $id;
    }
}

foreach ($jsBlockIds as $id => $count) {
    assertTrue(
        isset($phpAllIds[$id]),
        "2. JS block ID '{$id}' exists in PHP registry",
    );
}

assertTrue(
    substr_count($jsSource, 'dc.addType("smm-custom-html"') === 1,
    "3a. smm-custom-html has exactly one component-type registration",
);
assertTrue(
    substr_count($jsSource, 'bm.add("smm-custom-html"') === 2,
    "3b. smm-custom-html has exactly two block registrations",
);

$allSafeAdv = array_merge($safeIds, $advancedIds);

foreach ($disabledIds as $did) {
    assertTrue(
        !in_array($did, $allSafeAdv, true),
        "4. Disabled ID '{$did}' not in safe/advanced",
    );
}

foreach ($phpRegistry as $blockId => $entry) {
    if ($entry["status"] !== "safe" && $entry["status"] !== "advanced") {
        continue;
    }
    if ($blockId === "bld-section") {
        continue;
    }
    $page = (string) $entry["pages"][0];
    $sections = themeBuilderSectionsForPage($page);
    if (empty($sections)) {
        continue;
    }
    $firstSection = array_key_first($sections);
    $sectionData = [];
    foreach ($sections as $sectionKey => $_label) {
        $sectionData[$sectionKey] = ["before" => [], "after" => []];
    }
    $sectionData[$firstSection]["after"][] = [
        "type" => $blockId,
        "tagName" => "div",
        "attributes" => [
            "data-gjs-type" => $blockId,
            "data-bld-origin" => "custom",
            "data-bld-block-id" => $blockId,
        ],
        "props" => ["heading" => "test"],
    ];
    $layout = [
        "bld-schema-version" => THEME_BUILDER_SCHEMA_VERSION,
        "bld-mode" => THEME_BUILDER_MODE,
        "bld-page" => $page,
        "bld-theme" => "Perfect",
        "sections" => $sectionData,
        "base-overrides" => [],
        "gjs-styles" => [],
    ];
    $normalizedLayout = themeBuilderMigrateLayoutToCurrent($layout);
    $validation = themeBuilderValidateLayout($normalizedLayout, "Perfect", $page);
    $errMsg = implode(
        "; ",
        array_map(function ($e) {
            return $e["message"] ?? "";
        }, $validation["errors"] ?? []),
    );
    assertTrue(
        $validation["valid"],
        "5. Block '{$blockId}' validates on page '{$page}': " . $errMsg,
    );
}

$firstPage = "dashboard";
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

foreach ($allSafeAdv as $blockId) {
    $sections = themeBuilderSectionsForPage($firstPage);
    if (empty($sections)) {
        continue;
    }
    $firstSection = array_key_first($sections);
    $sectionData = [];
    foreach ($sections as $sectionKey => $_label) {
        $sectionData[$sectionKey] = ["before" => [], "after" => []];
    }
    $sectionData[$firstSection]["after"][] = [
        "type" => $blockId,
        "tagName" => "div",
        "attributes" => [
            "data-gjs-type" => $blockId,
            "data-bld-origin" => "custom",
            "data-bld-block-id" => $blockId,
        ],
        "props" => ["heading" => "test"],
    ];
    $layout = [
        "bld-schema-version" => THEME_BUILDER_SCHEMA_VERSION,
        "bld-mode" => THEME_BUILDER_MODE,
        "bld-page" => $firstPage,
        "bld-theme" => "Perfect",
        "sections" => $sectionData,
        "base-overrides" => [],
        "gjs-styles" => [],
    ];
    $fragments = renderBuilderSectionFragments($layout, $userData);
    foreach ($sections as $sectionKey => $_label) {
        assertTrue(
            isset($fragments[$sectionKey]),
            "6. Block '{$blockId}' produces section '{$sectionKey}'",
        );
    }
}

// ── 7. Extract visible trait names and compare against PHP schema ──
preg_match_all('/name\s*:\s*"([a-z][a-z0-9_]*)"/', $jsSource, $traitMatches);
$traitNames = array_unique($traitMatches[1]);
$traitNames = array_values(
    array_filter($traitNames, function ($name) {
        return $name !== "data-bld-label";
    }),
);

$allowedPropNames = themeBuilderAllowedComponentPropNames();
foreach ($traitNames as $traitName) {
    assertTrue(
        in_array($traitName, $allowedPropNames, true),
        "7. Trait '{$traitName}' is in themeBuilderAllowedComponentPropNames()",
    );
}

// ── 8. Each visible trait can generate a valid sample value from the schema ──
$propSchema = themeBuilderComponentPropSchema();
$sampleLayout = [
    "bld-schema-version" => THEME_BUILDER_SCHEMA_VERSION,
    "bld-mode" => THEME_BUILDER_MODE,
    "bld-page" => "dashboard",
    "bld-theme" => "Perfect",
    "sections" => [
        "account-dashboard" => ["before" => [], "after" => []],
    ],
    "base-overrides" => [],
    "gjs-styles" => [],
];
$sampleProps = [];
foreach ($traitNames as $traitName) {
    if (!isset($propSchema[$traitName])) {
        continue;
    }
    $def = $propSchema[$traitName];
    switch ($def["type"]) {
        case "bool":
            $sampleProps[$traitName] = true;
            break;
        case "int":
            $sampleProps[$traitName] = $def["min"] ?? 1;
            break;
        case "string":
            $sampleProps[$traitName] = !empty($def["url"]) ? "#" : "test";
            break;
        default:
            $sampleProps[$traitName] = "test";
    }
}
if (!empty($sampleProps)) {
    $sampleLayout["sections"]["account-dashboard"]["after"] = [
        [
            "type" => "smm-text",
            "tagName" => "div",
            "components" => [],
            "props" => $sampleProps,
        ],
    ];
    $normalizedSampleLayout = themeBuilderMigrateLayoutToCurrent($sampleLayout);
    $result = themeBuilderValidateLayout($normalizedSampleLayout, "Perfect", "dashboard");
    assertTrue(
        $result["valid"],
        "8. All trait sample values validate: " .
            implode(
                "; ",
                array_map(function ($e) {
                    return $e["message"] ?? "";
                }, $result["errors"] ?? []),
            ),
    );
}

$total = $passCount + $failCount;
fwrite(
    STDERR,
    "block_contract_test: {$passCount} passed, {$failCount} failed out of {$total}\n",
);

if ($failCount > 0) {
    exit(1);
}
echo "block_contract_test: PASS\n";
exit(0);
