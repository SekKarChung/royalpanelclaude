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
    // One component holds at most 40 prop values (validator limit), so the samples
    // are split into chunks. Each trait value is still validated.
    $sampleLayout["sections"]["account-dashboard"]["after"] = array_map(
        static function (array $chunk): array {
            return [
                "type" => "smm-text",
                "tagName" => "div",
                "components" => [],
                "props" => $chunk,
            ];
        },
        array_chunk($sampleProps, 40, true),
    );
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

// ── 9. Builder v7 section library: 34 new ready-made sections ──
// Catalog mirrors BUILDER_V7_SECTION_LIBRARY_SPEC.md ("Backend policy" section).
$v7SectionPages = [
    // Pack A - marketing, content, legal, chrome (16).
    "section-hero-spotlight" => [
        "services",
        "dashboard",
        "login",
        "signup",
        "neworder",
        "massorder",
        "orders",
        "addfunds",
        "api",
    ],
    "section-bento-features" => [
        "services",
        "dashboard",
        "api",
        "child-panels",
        "affiliates",
        "subscriptions",
    ],
    "section-testimonials" => [
        "services",
        "login",
        "signup",
        "dashboard",
        "addfunds",
        "child-panels",
        "affiliates",
        "faq",
    ],
    "section-pricing-plans" => [
        "services",
        "child-panels",
        "affiliates",
        "subscriptions",
        "dripfeeds",
    ],
    "section-cta-band" => [
        "services",
        "faq",
        "blog",
        "blogpost",
        "dashboard",
        "neworder",
        "addfunds",
        "404",
        "terms",
        "api",
        "child-panels",
        "affiliates",
    ],
    "section-faq-split" => [
        "faq",
        "services",
        "addfunds",
        "terms",
        "subscriptions",
        "child-panels",
    ],
    "section-article-grid" => ["blog"],
    "section-article-header" => ["blogpost"],
    "section-newsletter-cta" => ["blog", "blogpost"],
    "section-legal-toc" => ["terms"],
    "section-footer-mega" => ["footer"],
    "section-error-hero" => ["404"],
    "section-contact-split" => ["faq", "terms", "footer", "404"],
    "section-media-checklist" => [
        "services",
        "dashboard",
        "child-panels",
        "api",
    ],
    "section-stats-ribbon" => [
        "services",
        "dashboard",
        "login",
        "signup",
        "faq",
    ],
    "section-trust-badges" => [
        "login",
        "signup",
        "addfunds",
        "orders",
        "404",
        "faq",
        "dashboard",
    ],
    // Pack B - account, ordering, support, developer (18).
    "section-welcome-panel" => ["dashboard"],
    "section-quick-actions" => [
        "dashboard",
        "orders",
        "addfunds",
        "tickets",
        "api",
    ],
    "section-order-timeline" => [
        "neworder",
        "massorder",
        "subscriptions",
        "dripfeeds",
    ],
    "section-order-format" => ["massorder", "neworder"],
    "section-status-legend" => [
        "orders",
        "completed-orders",
        "refill",
        "dashboard",
    ],
    "section-payment-steps" => ["addfunds", "transferfunds", "kupon"],
    "section-bonus-banner" => ["addfunds", "kupon", "dashboard"],
    "section-support-sla" => ["tickets", "viewticket", "faq"],
    "section-before-contact" => ["tickets", "viewticket"],
    "section-help-topics" => ["faq", "tickets", "viewticket"],
    "section-api-quickstart" => ["api"],
    "section-api-endpoints" => ["api"],
    "section-affiliate-tiers" => ["affiliates"],
    "section-referral-share" => ["affiliates", "dashboard"],
    "section-subscription-benefits" => ["subscriptions", "dripfeeds"],
    "section-reseller-compare" => ["child-panels"],
    "section-empty-orders" => ["orders", "completed-orders", "tickets"],
    "section-account-highlights" => ["dashboard", "affiliates"],
];

$v7Ids = array_keys($v7SectionPages);
assertTrue(
    count($v7Ids) === 34,
    "9a. Catalog declares exactly 34 v7 section ids",
);
assertTrue(
    count(array_unique($v7Ids)) === 34,
    "9b. v7 section ids are unique",
);
assertTrue(
    count($phpRegistry) === 113,
    "9c. Registry keeps 78 existing entries, adds 34 v7 sections and the trust kit",
);

$existingPageSlugs = themeBuilderPages();
$invalidDocPages = [];
foreach ($v7SectionPages as $id => $pages) {
    foreach ($pages as $docPage) {
        if (!isset($existingPageSlugs[$docPage])) {
            $invalidDocPages[] = "{$id} -> {$docPage}";
        }
    }
}
assertTrue(
    empty($invalidDocPages),
    "9d. All documented v7 pages are real page slugs: " .
        implode(", ", $invalidDocPages),
);

// One page per id that is not in that id's documented page list.
$unrelatedPagePool = [
    "header",
    "footer",
    "404",
    "dashboard",
    "terms",
    "blog",
    "api",
    "services",
];

foreach ($v7SectionPages as $id => $pages) {
    assertTrue(isset($phpRegistry[$id]), "9e. v7 section '{$id}' is registered");
    $entry = $phpRegistry[$id] ?? null;
    assertTrue(
        ($entry["status"] ?? "") === "safe",
        "9f. v7 section '{$id}' has status safe",
    );
    assertTrue(
        ($entry["pages"] ?? []) === $pages,
        "9g. v7 section '{$id}' page list matches the spec catalog",
    );
    assertTrue(
        ($entry["reason"] ?? null) === "",
        "9h. v7 section '{$id}' is not disabled for any reason",
    );

    foreach ($pages as $docPage) {
        $docPolicy = themeBuilderBlockPolicyForPage($docPage);
        assertTrue(
            in_array($id, $docPolicy["visible_ids"], true) &&
                !array_key_exists($id, $docPolicy["disabled"]),
            "9i. v7 section '{$id}' is allowed on documented page '{$docPage}'",
        );
        assertTrue(
            in_array($id, themeBuilderAllowedBlockTypes($docPage), true),
            "9j. v7 section '{$id}' is an allowed block type on '{$docPage}'",
        );
        assertTrue(
            themeBuilderBlockIsAllowed($id, $docPage),
            "9k. v7 section '{$id}' passes themeBuilderBlockIsAllowed on '{$docPage}'",
        );
    }

    $unrelatedPage = null;
    foreach ($unrelatedPagePool as $candidate) {
        if (!in_array($candidate, $pages, true)) {
            $unrelatedPage = $candidate;
            break;
        }
    }
    assertTrue(
        $unrelatedPage !== null,
        "9l. v7 section '{$id}' has an unrelated page to check",
    );
    if ($unrelatedPage !== null) {
        $unrelatedPolicy = themeBuilderBlockPolicyForPage($unrelatedPage);
        assertTrue(
            !in_array($id, $unrelatedPolicy["visible_ids"], true),
            "9m. v7 section '{$id}' is hidden on unrelated page '{$unrelatedPage}'",
        );
        assertTrue(
            array_key_exists($id, $unrelatedPolicy["disabled"]) &&
                !themeBuilderBlockIsAllowed($id, $unrelatedPage),
            "9n. v7 section '{$id}' is policy-disabled on '{$unrelatedPage}'",
        );
        assertTrue(
            !in_array(
                $id,
                themeBuilderAllowedBlockTypes($unrelatedPage),
                true,
            ),
            "9o. v7 section '{$id}' is not an allowed block type on '{$unrelatedPage}'",
        );
    }
}

// No v7 id may reuse a locked transactional/advanced block id.
$lockedIds = array_merge($advancedIds, $disabledIds);
assertTrue(
    empty(array_intersect($v7Ids, $lockedIds)),
    "9p. No v7 section id collides with an advanced or disabled block",
);

// Existing redesigned ids must keep their id/status/pages.
// Numeric page keys (e.g. "404") become PHP int keys, so compare strings.
$expectedAllPages = array_map("strval", array_keys(themeBuilderPages()));
assertTrue(
    ($phpRegistry["hero-section"]["status"] ?? "") === "safe" &&
        ($phpRegistry["hero-section"]["pages"] ?? []) === $expectedAllPages,
    "9q. hero-section keeps its safe status and all-pages policy",
);
assertTrue(
    ($phpRegistry["template-pricing-table"]["status"] ?? "") === "safe" &&
        ($phpRegistry["template-pricing-table"]["pages"] ?? []) ===
            $expectedAllPages,
    "9r. template-pricing-table keeps its safe all-pages policy",
);
// Numeric page slugs must still be allowed in the policy/validator: the
// builder offers ready-made sections on the 404 page and saving them must not
// fail with BLOCK_NOT_ALLOWED.
assertTrue(
    themeBuilderBlockIsAllowed("bld-section", "404", true) &&
        in_array("bld-section", themeBuilderAllowedBlockTypes("404"), true) &&
        themeBuilderBlockIsAllowed("section-error-hero", "404"),
    "9r2. the 404 page allows section containers and its ready-made sections",
);
assertTrue(
    ($phpRegistry["section-header-promo"]["pages"] ?? []) ===
        ["header", "dashboard", "services", "neworder"],
    "9s. section-header-promo keeps its existing page list",
);
assertTrue(
    ($phpRegistry["quick-order-form"]["status"] ?? "") === "disabled",
    "9t. quick-order-form stays disabled (no transaction block was added)",
);
assertTrue(
    ($phpRegistry["smm-custom-html"]["status"] ?? "") === "advanced",
    "9u. smm-custom-html stays advanced (developer only)",
);

// Every documented page must expose at least one v7 section in its policy.
$documentedPages = [];
foreach ($v7SectionPages as $pages) {
    foreach ($pages as $docPage) {
        $documentedPages[$docPage] = true;
    }
}
foreach (array_keys($documentedPages) as $docPage) {
    $docPolicy = themeBuilderBlockPolicyForPage($docPage);
    assertTrue(
        count(array_intersect($v7Ids, $docPolicy["visible_ids"])) > 0,
        "9v. Page '{$docPage}' exposes at least one v7 section",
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
