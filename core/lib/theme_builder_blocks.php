<?php
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_pages.php";

if (!function_exists("themeBuilderComponentPropSchema")) {
    function themeBuilderComponentPropSchema(): array
    {
        return [
            "heading" => ["type" => "string", "max_length" => 500],
            "subheading" => ["type" => "string", "max_length" => 500],
            "subtext" => ["type" => "string", "max_length" => 500],
            "button_text" => ["type" => "string", "max_length" => 500],
            "button_url" => [
                "type" => "string",
                "max_length" => 500,
                "url" => true,
            ],
            "cta_text" => ["type" => "string", "max_length" => 500],
            "cta_url" => [
                "type" => "string",
                "max_length" => 500,
                "url" => true,
            ],
            "description_text" => ["type" => "string", "max_length" => 500],
            "bg_color" => ["type" => "string", "max_length" => 100],
            "max_items" => ["type" => "int", "min" => 1, "max" => 50],
            "items_count" => ["type" => "int", "min" => 1, "max" => 50],
            "columns" => ["type" => "int", "min" => 1, "max" => 12],
            "show_price" => ["type" => "bool"],
            "show_description" => ["type" => "bool"],
            "show_category" => ["type" => "bool"],
            "show_decimals" => ["type" => "bool"],
            "show_icon" => ["type" => "bool"],
            "show_open" => ["type" => "bool"],
            "show_docs_link" => ["type" => "bool"],
            "show_quantity_slider" => ["type" => "bool"],
            "show_status_badge" => ["type" => "bool"],
            "empty_text" => ["type" => "string", "max_length" => 500],
            "filter_category" => ["type" => "string", "max_length" => 500],
            "data_source" => ["type" => "string", "max_length" => 100],
            "source_type" => ["type" => "string", "max_length" => 100],
            "count_type" => ["type" => "string", "max_length" => 100],
            "time_period" => ["type" => "string", "max_length" => 100],
            "currency_position" => ["type" => "string", "max_length" => 100],
            "auto_rotate" => ["type" => "bool"],
            "interval_ms" => ["type" => "int", "min" => 1000, "max" => 60000],
            "label_text" => ["type" => "string", "max_length" => 500],
            "placeholder" => ["type" => "string", "max_length" => 500],
            "placeholder_text" => ["type" => "string", "max_length" => 500],
            "ref_prefix" => ["type" => "string", "max_length" => 500],
            "col_width" => ["type" => "int", "min" => 1, "max" => 12],
            "gap" => ["type" => "string", "max_length" => 100],
            "padding" => ["type" => "string", "max_length" => 100],
            "margin" => ["type" => "string", "max_length" => 100],
            "height" => ["type" => "string", "max_length" => 100],
            "color" => ["type" => "string", "max_length" => 100],
            "thickness" => ["type" => "string", "max_length" => 100],
            "line_style" => ["type" => "string", "max_length" => 100],
            "max_lines" => ["type" => "int", "min" => 1, "max" => 20],
            "title_1" => ["type" => "string", "max_length" => 500],
            "title_2" => ["type" => "string", "max_length" => 500],
            "title_3" => ["type" => "string", "max_length" => 500],
            "desc_1" => ["type" => "string", "max_length" => 500],
            "desc_2" => ["type" => "string", "max_length" => 500],
            "desc_3" => ["type" => "string", "max_length" => 500],
            "bldSourceHtml" => ["type" => "string", "max_length" => 20000],
            "address" => ["type" => "string", "max_length" => 500],
            "mapType" => ["type" => "string", "max_length" => 100],
            "zoom" => ["type" => "int", "min" => 0, "max" => 22],
        ];
    }
}

if (!function_exists("themeBuilderAllowedComponentPropNames")) {
    function themeBuilderAllowedComponentPropNames(): array
    {
        return array_keys(themeBuilderComponentPropSchema());
    }
}

if (!function_exists("themeBuilderBlockRegistry")) {
    function themeBuilderBlockRegistry(): array
    {
        $allPages = array_keys(themeBuilderPages());
        $common = [
            "bld-section",
            "row-container",
            "column-block",
            "divider",
            "smm-text",
            "smm-heading",
            "smm-image",
            "smm-button",
            "smm-link",
            "spacer",
            "hero-section",
            "feature-cards-row",
            "announcement-banner",
            "stats-banner",
        ];

        $registry = [];
        foreach ($common as $id) {
            $registry[$id] = [
                "id" => $id,
                "status" => "safe",
                "pages" => $allPages,
                "reason" => "",
            ];
        }

        $registry["template-services-grid"] = [
            "id" => "template-services-grid",
            "status" => "safe",
            "pages" => ["services"],
            "reason" => "",
        ];
        $registry["template-faq-section"] = [
            "id" => "template-faq-section",
            "status" => "safe",
            "pages" => ["faq", "terms", "blog"],
            "reason" => "",
        ];
        $registry["template-stats-banner"] = [
            "id" => "template-stats-banner",
            "status" => "safe",
            "pages" => ["dashboard", "services", "blog", "signup"],
            "reason" => "",
        ];
        $registry["template-blog-page"] = [
            "id" => "template-blog-page",
            "status" => "safe",
            "pages" => ["blog", "blogpost"],
            "reason" => "",
        ];

        foreach (
            [
                "balance-widget",
                "total-spent-card",
                "active-orders-card",
                "total-orders-card",
            ]
            as $id
        ) {
            $registry[$id] = [
                "id" => $id,
                "status" => "safe",
                "pages" =>
                    $id === "balance-widget"
                        ? ["dashboard", "addfunds"]
                        : ($id === "total-spent-card"
                            ? ["dashboard", "addfunds", "affiliates"]
                            : ["dashboard"]),
                "reason" => "",
            ];
        }

        $registry["stats-row-preset"] = [
            "id" => "stats-row-preset",
            "status" => "safe",
            "pages" => ["dashboard"],
            "reason" => "",
        ];
        $registry["full-dashboard-preset"] = [
            "id" => "full-dashboard-preset",
            "status" => "safe",
            "pages" => ["dashboard"],
            "reason" => "",
        ];

        $dynamicBlocks = [
            "template-contact-section" => $allPages,
            "template-dashboard-hero" => ["dashboard"],
            "template-pricing-table" => $allPages,
            "recent-orders-table" => ["dashboard", "orders"],
            "services-preview" => ["dashboard", "services"],
            "faq-accordion" => ["faq", "dashboard", "terms"],
            "news-slider" => ["dashboard"],
            "referral-widget" => ["dashboard", "affiliates"],
            "ticket-summary-card" => ["dashboard", "tickets"],
            "api-key-card" => ["dashboard", "api"],
        ];

        foreach ($dynamicBlocks as $id => $pages) {
            $registry[$id] = [
                "id" => $id,
                "status" => "safe",
                "pages" => $pages,
                "reason" => "",
            ];
        }

        $disabledTransactionalBlocks = [
            "quick-order-form",
            "mass-order-textarea",
            "template-neworder-form",
            "template-login-page",
            "template-signup-page",
            "template-orders-page",
            "template-api-page",
            "template-addfunds-page",
            "template-tickets-page",
            "template-affiliates-page",
            "template-child-panels-page",
        ];

        foreach ($disabledTransactionalBlocks as $id) {
            $registry[$id] = [
                "id" => $id,
                "status" => "disabled",
                "pages" => $allPages,
                "reason" =>
                    "Use the locked theme form. This duplicate block is disabled " .
                    "because it is not connected to the SMM transaction handler.",
            ];
        }

        $registry["smm-custom-html"] = [
            "id" => "smm-custom-html",
            "status" => "advanced",
            "pages" => $allPages,
            "reason" =>
                "Developer mode only. The HTML must pass server validation.",
        ];

        return $registry;
    }
}

if (!function_exists("themeBuilderBlockPolicyForPage")) {
    function themeBuilderBlockPolicyForPage($page): array
    {
        $page = themeBuilderNormalizePageSlug($page);
        $visible = [];
        $advanced = [];
        $disabled = [];

        foreach (themeBuilderBlockRegistry() as $id => $entry) {
            $allowedOnPage = in_array($page, $entry["pages"], true);
            if ($entry["status"] === "safe" && $allowedOnPage) {
                $visible[] = $id;
            } elseif ($entry["status"] === "advanced" && $allowedOnPage) {
                $advanced[] = $id;
            } else {
                $disabled[$id] =
                    $entry["reason"] ?: "Not available on this page.";
            }
        }

        return [
            "page" => $page,
            "visible_ids" => $visible,
            "advanced_ids" => $advanced,
            "disabled" => $disabled,
        ];
    }
}

if (!function_exists("themeBuilderAllowedBlockTypes")) {
    function themeBuilderAllowedBlockTypes($page): array
    {
        $policy = themeBuilderBlockPolicyForPage($page);
        return array_values(
            array_unique(
                array_merge(
                    ["", "default", "text", "link", "image"],
                    $policy["visible_ids"],
                    $policy["advanced_ids"],
                ),
            ),
        );
    }
}

if (!function_exists("themeBuilderBlockIsAllowed")) {
    function themeBuilderBlockIsAllowed(
        string $blockId,
        string $page,
        bool $allowAdvanced = false,
    ): bool {
        if ($blockId === "") {
            return true;
        }

        $policy = themeBuilderBlockPolicyForPage($page);
        if (in_array($blockId, $policy["visible_ids"], true)) {
            return true;
        }

        return $allowAdvanced &&
            in_array($blockId, $policy["advanced_ids"], true);
    }
}
