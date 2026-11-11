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
            "service_ids" => ["type" => "string", "max_length" => 500],
            "display_style" => ["type" => "string", "max_length" => 20],
            "price_style" => ["type" => "string", "max_length" => 20],
            "show_from" => ["type" => "string", "max_length" => 10],
            "show_until" => ["type" => "string", "max_length" => 10],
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
        // Page keys such as "404" are numeric strings: PHP stores them as int
        // array keys, so cast back to strings before comparing with the
        // normalized page slug used by the policy/validator.
        $allPages = array_map("strval", array_keys(themeBuilderPages()));
        $common = [
            "bld-section",
            "row-container",
            "column-block",
            "divider",
            "smm-card",
            "smm-badge",
            "smm-list",
            "smm-quote",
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
            "trust-kit",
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

        // Page-specific editorial sections accompany the existing working forms.
        $editorialSections = [
            "section-getting-started" => ["dashboard"],
            "section-order-guide" => ["neworder", "massorder"],
            "section-order-status-guide" => ["orders", "completed-orders", "refill"],
            "section-funds-guide" => ["addfunds", "transferfunds"],
            "section-support-guide" => ["tickets", "viewticket"],
            "section-account-help" => ["login"],
            "section-signup-intro" => ["signup"],
            "section-account-security" => ["login", "signup", "resetpassword", "verify"],
            "section-api-guide" => ["api"],
            "section-referral-guide" => ["affiliates"],
            "section-service-benefits" => ["services", "login", "signup"],
            "section-help-intro" => ["faq", "tickets"],
            "section-terms-intro" => ["terms"],
            "section-news-intro" => ["blog"],
            "section-article-callout" => ["blog", "blogpost"],
            "section-subscription-guide" => ["subscriptions", "dripfeeds"],
            "section-reseller-guide" => ["child-panels"],
            "section-footer-help" => ["footer"],
            "section-platform-showcase" => ["services", "dashboard", "neworder", "login", "signup"],
            "section-how-it-works" => ["dashboard", "neworder", "massorder", "services", "login", "signup"],
            "section-trust-guarantees" => ["services", "neworder", "addfunds", "orders", "refill", "login", "signup", "dashboard"],
            "section-payment-methods" => ["addfunds", "transferfunds", "dashboard", "kupon"],
            "section-reseller-benefits" => ["child-panels", "affiliates", "api", "services", "dashboard"],
            "section-support-channels" => ["tickets", "viewticket", "faq", "orders", "refill", "404"],
            "section-api-examples" => ["api"],
            "section-coupon-guide" => ["kupon", "addfunds", "dashboard"],
            "section-header-promo" => ["header", "dashboard", "services", "neworder"],
            "section-footer-links" => ["footer"],
        ];
        foreach ($editorialSections as $id => $pages) {
            $registry[$id] = [
                "id" => $id, "status" => "safe", "pages" => $pages, "reason" => "",
            ];
        }

        // Builder v7 ready-made section library (BUILDER_V7_SECTION_LIBRARY_SPEC.md).
        // Every entry is a static, plain-text section; page lists follow the
        // catalog tables in the spec.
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
            "section-payment-steps" => [
                "addfunds",
                "transferfunds",
                "kupon",
            ],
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
            "section-empty-orders" => [
                "orders",
                "completed-orders",
                "tickets",
            ],
            "section-account-highlights" => ["dashboard", "affiliates"],
        ];
        foreach ($v7SectionPages as $id => $pages) {
            $registry[$id] = [
                "id" => $id, "status" => "safe", "pages" => $pages, "reason" => "",
            ];
        }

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
