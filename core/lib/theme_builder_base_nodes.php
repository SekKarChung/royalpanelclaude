<?php
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_pages.php";

if (!function_exists("themeBuilderBaseStyleGroups")) {
    function themeBuilderBaseStyleGroups(): array
    {
        return [
            "dimension" => [
                "width",
                "height",
                "max-width",
                "min-width",
                "max-height",
                "min-height",
            ],
            "spacing" => [
                "padding",
                "padding-top",
                "padding-right",
                "padding-bottom",
                "padding-left",
                "margin",
                "margin-top",
                "margin-right",
                "margin-bottom",
                "margin-left",
                "gap",
                "row-gap",
                "column-gap",
            ],
            "typography" => [
                "color",
                "font-family",
                "font-size",
                "font-weight",
                "line-height",
                "letter-spacing",
                "text-align",
                "text-decoration",
                "text-shadow",
                "text-transform",
            ],
            "surface" => [
                "background",
                "background-color",
                "border",
                "border-color",
                "border-width",
                "border-style",
                "border-radius",
                "box-shadow",
            ],
            "layout-safe" => [
                "display",
                "flex-direction",
                "justify-content",
                "align-items",
                "flex-wrap",
                "overflow",
            ],
        ];
    }
}

if (!function_exists("themeBuilderBaseNodes")) {
    function themeBuilderBaseNodes(): array
    {
        $node = function (
            string $nodeId,
            string $label,
            string $previewSelector,
            array $groups,
            bool $content = false,
            array $attributes = [],
            bool $multiple = false,
            bool $requiredInPreview = true,
            array $expectedTags = [],
            int $expectedMatches = 1,
        ): array {
            if ($multiple && ($content || $attributes !== [])) {
                throw new LogicException(
                    "Repeated node '{$nodeId}' must be group-style-only.",
                );
            }

            return [
                "label" => $label,
                "preview_selector" => $previewSelector,
                "runtime_selector" => '[data-bld-node="' . $nodeId . '"]',
                "groups" => array_values($groups),
                "multiple" => $multiple,
                "capabilities" => [
                    "content" => $content,
                    "attributes" => array_values($attributes),
                ],
                "required_in_preview" => $requiredInPreview,
                "expected_tags" => array_values(
                    array_map("strtolower", $expectedTags),
                ),
                "expected_matches" => $multiple ? max(1, $expectedMatches) : 1,
            ];
        };

        $registry = [];

        // Dashboard / Account
        $registry["dashboard"]["account-dashboard"]["dashboard.root"] = $node(
            "dashboard.root",
            "Page area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.navigation"
        ] = $node(
            "dashboard.navigation",
            "Account tabs",
            '[data-bld-node="dashboard.navigation"]',
            ["spacing", "typography", "surface"],
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.nav-profile"
        ] = $node(
            "dashboard.nav-profile",
            "Profile tab",
            '[data-bld-node="dashboard.nav-profile"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.nav-security"
        ] = $node(
            "dashboard.nav-security",
            "Security tab",
            '[data-bld-node="dashboard.nav-security"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.profile-title"
        ] = $node(
            "dashboard.profile-title",
            "Profile title",
            '[data-bld-node="dashboard.profile-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.password-title"
        ] = $node(
            "dashboard.password-title",
            "Password title",
            '[data-bld-node="dashboard.password-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.api-title"
        ] = $node(
            "dashboard.api-title",
            "API title",
            '[data-bld-node="dashboard.api-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.settings-title"
        ] = $node(
            "dashboard.settings-title",
            "Settings title",
            '[data-bld-node="dashboard.settings-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.password-button"
        ] = $node(
            "dashboard.password-button",
            "Password button",
            '[data-bld-node="dashboard.password-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["dashboard"]["account-dashboard"][
            "dashboard.generate-key-button"
        ] = $node(
            "dashboard.generate-key-button",
            "Generate key button",
            '[data-bld-node="dashboard.generate-key-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["dashboard"]["account-dashboard"]["dashboard.cards"] = $node(
            "dashboard.cards",
            "Account cards",
            '[data-bld-node="dashboard.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["dashboard"]["account-dashboard"]["dashboard.fields"] = $node(
            "dashboard.fields",
            "Form fields",
            '[data-bld-node="dashboard.fields"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );

        // New Order
        $registry["neworder"]["page-header"]["neworder.header-root"] = $node(
            "neworder.header-root",
            "Page header area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["neworder"]["order-form"]["neworder.form-root"] = $node(
            "neworder.form-root",
            "Order form area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["neworder"]["order-form"][
            "neworder.announcement-title"
        ] = $node(
            "neworder.announcement-title",
            "Announcements title",
            '[data-bld-node="neworder.announcement-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.category-nav"] = $node(
            "neworder.category-nav",
            "Category navigation",
            '[data-bld-node="neworder.category-nav"]',
            ["spacing", "typography", "surface"],
        );
        $registry["neworder"]["order-form"]["neworder.form-card"] = $node(
            "neworder.form-card",
            "Order form card",
            '[data-bld-node="neworder.form-card"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.form-title"] = $node(
            "neworder.form-title",
            "Form title",
            '[data-bld-node="neworder.form-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.submit-button"] = $node(
            "neworder.submit-button",
            "Submit button",
            '[data-bld-node="neworder.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.label-category"] = $node(
            "neworder.label-category",
            "Category label",
            '[data-bld-node="neworder.label-category"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.label-service"] = $node(
            "neworder.label-service",
            "Service label",
            '[data-bld-node="neworder.label-service"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.label-link"] = $node(
            "neworder.label-link",
            "Link label",
            '[data-bld-node="neworder.label-link"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.label-quantity"] = $node(
            "neworder.label-quantity",
            "Quantity label",
            '[data-bld-node="neworder.label-quantity"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.label-time"] = $node(
            "neworder.label-time",
            "Average time label",
            '[data-bld-node="neworder.label-time"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.label-total"] = $node(
            "neworder.label-total",
            "Total charge label",
            '[data-bld-node="neworder.label-total"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.help-link"] = $node(
            "neworder.help-link",
            "Link helper text",
            '[data-bld-node="neworder.help-link"]',
            ["typography", "spacing"],
            true,
        );
        $registry["neworder"]["order-form"]["neworder.fields"] = $node(
            "neworder.fields",
            "Form fields",
            '[data-bld-node="neworder.fields"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["neworder"]["order-form"][
            "neworder.category-buttons"
        ] = $node(
            "neworder.category-buttons",
            "Category buttons",
            '[data-bld-node="neworder.category-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );

        // Mass Order
        $registry["massorder"]["page-main"]["massorder.root"] = $node(
            "massorder.root",
            "Page area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["massorder"]["page-main"]["massorder.card"] = $node(
            "massorder.card",
            "Mass order card",
            '[data-bld-node="massorder.card"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["massorder"]["page-main"]["massorder.title"] = $node(
            "massorder.title",
            "Page title",
            '[data-bld-node="massorder.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["massorder"]["page-main"]["massorder.instructions"] = $node(
            "massorder.instructions",
            "Instructions text",
            '[data-bld-node="massorder.instructions"]',
            ["typography", "spacing"],
            true,
        );
        $registry["massorder"]["page-main"]["massorder.textarea"] = $node(
            "massorder.textarea",
            "Text area",
            '[data-bld-node="massorder.textarea"]',
            ["spacing", "surface"],
        );
        $registry["massorder"]["page-main"]["massorder.submit-button"] = $node(
            "massorder.submit-button",
            "Submit button",
            '[data-bld-node="massorder.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Login
        $registry["login"]["hero-banner"]["login.hero-root"] = $node(
            "login.hero-root",
            "Hero section",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["login"]["hero-banner"]["login.hero-title"] = $node(
            "login.hero-title",
            "Hero title",
            '[data-bld-node="login.hero-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["login"]["hero-banner"]["login.hero-copy"] = $node(
            "login.hero-copy",
            "Hero copy",
            '[data-bld-node="login.hero-copy"]',
            ["typography", "spacing"],
            true,
        );
        $registry["login"]["hero-banner"]["login.services-cta"] = $node(
            "login.services-cta",
            "Services CTA",
            '[data-bld-node="login.services-cta"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["login"]["hero-banner"]["login.signup-cta"] = $node(
            "login.signup-cta",
            "Signup CTA",
            '[data-bld-node="login.signup-cta"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["login"]["hero-banner"]["login.form-card"] = $node(
            "login.form-card",
            "Login form card",
            '[data-bld-node="login.form-card"]',
            ["spacing", "surface"],
        );
        $registry["login"]["hero-banner"]["login.form-title"] = $node(
            "login.form-title",
            "Form title",
            '[data-bld-node="login.form-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["login"]["hero-banner"]["login.signin-button"] = $node(
            "login.signin-button",
            "Sign in button",
            '[data-bld-node="login.signin-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["login"]["info-sections"]["login.info-root"] = $node(
            "login.info-root",
            "Info section",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["login"]["info-sections"]["login.info-titles"] = $node(
            "login.info-titles",
            "Info titles",
            '[data-bld-node="login.info-titles"]',
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["login"]["info-sections"]["login.info-cards"] = $node(
            "login.info-cards",
            "Info cards",
            '[data-bld-node="login.info-cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );

        // Signup
        $registry["signup"]["page-main"]["signup.root"] = $node(
            "signup.root",
            "Page area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["signup"]["page-main"]["signup.form-card"] = $node(
            "signup.form-card",
            "Signup form card",
            '[data-bld-node="signup.form-card"]',
            ["spacing", "surface"],
        );
        $registry["signup"]["page-main"]["signup.title"] = $node(
            "signup.title",
            "Page title",
            '[data-bld-node="signup.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["signup"]["page-main"]["signup.subtitle"] = $node(
            "signup.subtitle",
            "Subtitle",
            '[data-bld-node="signup.subtitle"]',
            ["typography", "spacing"],
            true,
        );
        $registry["signup"]["page-main"]["signup.submit-button"] = $node(
            "signup.submit-button",
            "Submit button",
            '[data-bld-node="signup.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["signup"]["page-main"]["signup.signin-link"] = $node(
            "signup.signin-link",
            "Sign in link",
            '[data-bld-node="signup.signin-link"]',
            ["typography", "spacing"],
            true,
            ["href", "title"],
        );
        $registry["signup"]["page-main"]["signup.fields"] = $node(
            "signup.fields",
            "Form fields",
            '[data-bld-node="signup.fields"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );

        // Services
        $registry["services"]["page-header"]["services.header-root"] = $node(
            "services.header-root",
            "Header area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["services"]["page-header"]["services.header-title"] = $node(
            "services.header-title",
            "Header title",
            '[data-bld-node="services.header-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["services"]["page-header"]["services.header-copy"] = $node(
            "services.header-copy",
            "Header copy",
            '[data-bld-node="services.header-copy"]',
            ["typography", "spacing"],
            true,
        );
        $registry["services"]["services-content"][
            "services.content-root"
        ] = $node(
            "services.content-root",
            "Services area",
            '[data-bld-node="services.content-root"]',
            ["dimension", "spacing"],
        );
        $registry["services"]["services-content"]["services.search"] = $node(
            "services.search",
            "Search section",
            '[data-bld-node="services.search"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["services"]["services-content"][
            "services.category-trigger"
        ] = $node(
            "services.category-trigger",
            "Category trigger",
            '[data-bld-node="services.category-trigger"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["services"]["services-content"][
            "services.platform-filters"
        ] = $node(
            "services.platform-filters",
            "Platform filters",
            '[data-bld-node="services.platform-filters"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["services"]["services-content"][
            "services.category-titles"
        ] = $node(
            "services.category-titles",
            "Category titles",
            '[data-bld-node="services.category-titles"]',
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["services"]["services-content"]["services.cards"] = $node(
            "services.cards",
            "Service cards",
            '[data-bld-node="services.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["services"]["services-content"][
            "services.details-buttons"
        ] = $node(
            "services.details-buttons",
            "Details buttons",
            '[data-bld-node="services.details-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );

        // Orders
        $registry["orders"]["page-main"]["orders.root"] = $node(
            "orders.root",
            "Orders area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["orders"]["page-main"]["orders.view-buttons"] = $node(
            "orders.view-buttons",
            "View buttons",
            '[data-bld-node="orders.view-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["orders"]["page-main"]["orders.filter-tabs"] = $node(
            "orders.filter-tabs",
            "Filter tabs",
            '[data-bld-node="orders.filter-tabs"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["orders"]["page-main"]["orders.search"] = $node(
            "orders.search",
            "Search",
            '[data-bld-node="orders.search"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["orders"]["page-main"]["orders.cards"] = $node(
            "orders.cards",
            "Order cards",
            '[data-bld-node="orders.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["orders"]["page-main"]["orders.table"] = $node(
            "orders.table",
            "Orders table",
            '[data-bld-node="orders.table"]',
            ["spacing", "typography", "surface"],
        );
        $registry["orders"]["page-main"]["orders.empty-title"] = $node(
            "orders.empty-title",
            "Empty title",
            '[data-bld-node="orders.empty-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["orders"]["page-main"]["orders.empty-cta"] = $node(
            "orders.empty-cta",
            "Empty CTA",
            '[data-bld-node="orders.empty-cta"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Tickets
        $registry["tickets"]["page-main"]["tickets.root"] = $node(
            "tickets.root",
            "Tickets area",
            '[data-bld-node="tickets.root"]',
            ["dimension", "spacing"],
        );
        $registry["tickets"]["page-main"]["tickets.form-card"] = $node(
            "tickets.form-card",
            "Ticket form card",
            '[data-bld-node="tickets.form-card"]',
            ["spacing", "surface"],
        );
        $registry["tickets"]["page-main"]["tickets.form-title"] = $node(
            "tickets.form-title",
            "Form title",
            '[data-bld-node="tickets.form-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["tickets"]["page-main"]["tickets.submit-button"] = $node(
            "tickets.submit-button",
            "Submit button",
            '[data-bld-node="tickets.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["tickets"]["page-main"]["tickets.list"] = $node(
            "tickets.list",
            "Ticket list",
            '[data-bld-node="tickets.list"]',
            ["spacing", "surface"],
        );
        $registry["tickets"]["page-main"]["tickets.items"] = $node(
            "tickets.items",
            "Ticket items",
            '[data-bld-node="tickets.items"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );

        // Blog
        $registry["blog"]["page-main"]["blog.root"] = $node(
            "blog.root",
            "Blog area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["blog"]["page-main"]["blog.hero"] = $node(
            "blog.hero",
            "Blog hero",
            '[data-bld-node="blog.hero"]',
            ["dimension", "spacing"],
        );
        $registry["blog"]["page-main"]["blog.hero-title"] = $node(
            "blog.hero-title",
            "Hero title",
            '[data-bld-node="blog.hero-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["blog"]["page-main"]["blog.hero-copy"] = $node(
            "blog.hero-copy",
            "Hero copy",
            '[data-bld-node="blog.hero-copy"]',
            ["typography", "spacing"],
            true,
        );
        $registry["blog"]["page-main"]["blog.filters"] = $node(
            "blog.filters",
            "Filters",
            '[data-bld-node="blog.filters"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["blog"]["page-main"]["blog.view-buttons"] = $node(
            "blog.view-buttons",
            "View buttons",
            '[data-bld-node="blog.view-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["blog"]["page-main"]["blog.cards"] = $node(
            "blog.cards",
            "Blog cards",
            '[data-bld-node="blog.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["blog"]["page-main"]["blog.empty-title"] = $node(
            "blog.empty-title",
            "Empty title",
            '[data-bld-node="blog.empty-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["blog"]["page-main"]["blog.clear-button"] = $node(
            "blog.clear-button",
            "Clear button",
            '[data-bld-node="blog.clear-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Blog Post
        $registry["blogpost"]["page-main"]["blogpost.root"] = $node(
            "blogpost.root",
            "Post area",
            '[data-bld-node="blogpost.root"]',
            ["dimension", "spacing"],
        );
        $registry["blogpost"]["page-main"]["blogpost.hero"] = $node(
            "blogpost.hero",
            "Post hero",
            '[data-bld-node="blogpost.hero"]',
            ["dimension", "spacing"],
        );
        $registry["blogpost"]["page-main"]["blogpost.content"] = $node(
            "blogpost.content",
            "Post content",
            '[data-bld-node="blogpost.content"]',
            ["spacing", "typography"],
            true,
        );
        $registry["blogpost"]["page-main"]["blogpost.sidebar"] = $node(
            "blogpost.sidebar",
            "Sidebar",
            '[data-bld-node="blogpost.sidebar"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["blogpost"]["page-main"]["blogpost.share-buttons"] = $node(
            "blogpost.share-buttons",
            "Share buttons",
            '[data-bld-node="blogpost.share-buttons"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["blogpost"]["page-main"]["blogpost.back-button"] = $node(
            "blogpost.back-button",
            "Back button",
            '[data-bld-node="blogpost.back-button"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["blogpost"]["page-main"]["blogpost.faq-title"] = $node(
            "blogpost.faq-title",
            "FAQ title",
            '[data-bld-node="blogpost.faq-title"]',
            ["typography", "spacing"],
            true,
        );

        // Terms
        $registry["terms"]["page-main"]["terms.root"] = $node(
            "terms.root",
            "Terms area",
            '[data-bld-node="terms.root"]',
            ["dimension", "spacing"],
        );
        $registry["terms"]["page-main"]["terms.card"] = $node(
            "terms.card",
            "Terms card",
            '[data-bld-node="terms.card"]',
            ["spacing", "surface"],
        );
        $registry["terms"]["page-main"]["terms.title"] = $node(
            "terms.title",
            "Terms title",
            '[data-bld-node="terms.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["terms"]["page-main"]["terms.content"] = $node(
            "terms.content",
            "Terms content",
            '[data-bld-node="terms.content"]',
            ["typography", "spacing"],
            true,
        );

        // FAQ
        $registry["faq"]["page-main"]["faq.root"] = $node(
            "faq.root",
            "FAQ area",
            '[data-bld-node="faq.root"]',
            ["dimension", "spacing"],
        );
        $registry["faq"]["page-main"]["faq.card"] = $node(
            "faq.card",
            "FAQ card",
            '[data-bld-node="faq.card"]',
            ["spacing", "surface"],
        );
        $registry["faq"]["page-main"]["faq.title"] = $node(
            "faq.title",
            "FAQ title",
            '[data-bld-node="faq.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["faq"]["page-main"]["faq.items"] = $node(
            "faq.items",
            "FAQ content",
            '[data-bld-node="faq.items"]',
            ["spacing", "typography", "surface"],
            true,
        );
        $registry["faq"]["page-main"]["faq.toggle-buttons"] = $node(
            "faq.toggle-buttons",
            "Toggle buttons",
            '[data-bld-node="faq.toggle-buttons"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );

        // Add Funds
        $registry["addfunds"]["page-main"]["addfunds.root"] = $node(
            "addfunds.root",
            "Add funds area",
            '[data-bld-node="addfunds.root"]',
            ["dimension", "spacing"],
        );
        $registry["addfunds"]["page-main"]["addfunds.card"] = $node(
            "addfunds.card",
            "Payment card",
            '[data-bld-node="addfunds.card"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["addfunds"]["page-main"]["addfunds.title"] = $node(
            "addfunds.title",
            "Page title",
            '[data-bld-node="addfunds.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["addfunds"]["page-main"]["addfunds.method-trigger"] = $node(
            "addfunds.method-trigger",
            "Method trigger",
            ".method-trigger, .payment-option",
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["addfunds"]["page-main"]["addfunds.fields"] = $node(
            "addfunds.fields",
            "Form fields",
            '[data-bld-node="addfunds.fields"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["addfunds"]["page-main"]["addfunds.submit-button"] = $node(
            "addfunds.submit-button",
            "Submit button",
            '[data-bld-node="addfunds.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Affiliates
        $registry["affiliates"]["page-main"]["affiliates.root"] = $node(
            "affiliates.root",
            "Affiliates area",
            '[data-bld-node="affiliates.root"]',
            ["dimension", "spacing"],
        );
        $registry["affiliates"]["page-main"]["affiliates.title"] = $node(
            "affiliates.title",
            "Page title",
            '[data-bld-node="affiliates.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["affiliates"]["page-main"]["affiliates.url-card"] = $node(
            "affiliates.url-card",
            "URL card",
            '[data-bld-node="affiliates.url-card"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["affiliates"]["page-main"]["affiliates.copy-button"] = $node(
            "affiliates.copy-button",
            "Copy button",
            '[data-bld-node="affiliates.copy-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["affiliates"]["page-main"]["affiliates.stats-card"] = $node(
            "affiliates.stats-card",
            "Stats card",
            '[data-bld-node="affiliates.stats-card"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["affiliates"]["page-main"]["affiliates.how-title"] = $node(
            "affiliates.how-title",
            "How it works title",
            '[data-bld-node="affiliates.how-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["affiliates"]["page-main"]["affiliates.tips-title"] = $node(
            "affiliates.tips-title",
            "Tips title",
            '[data-bld-node="affiliates.tips-title"]',
            ["typography", "spacing"],
            true,
        );

        // API
        $registry["api"]["page-main"]["api.root"] = $node(
            "api.root",
            "API area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["api"]["page-main"]["api.hero"] = $node(
            "api.hero",
            "API hero",
            ".api-hero",
            ["dimension", "spacing"],
        );
        $registry["api"]["page-main"]["api.title"] = $node(
            "api.title",
            "API title",
            '[data-bld-node="api.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["api"]["page-main"]["api.quick-links"] = $node(
            "api.quick-links",
            "Quick links",
            '[data-bld-node="api.quick-links"]',
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["api"]["page-main"]["api.sections"] = $node(
            "api.sections",
            "API sections",
            '[data-bld-node="api.sections"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["api"]["page-main"]["api.section-titles"] = $node(
            "api.section-titles",
            "Section titles",
            '[data-bld-node="api.section-titles"]',
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["api"]["page-main"]["api.tables"] = $node(
            "api.tables",
            "API tables",
            '[data-bld-node="api.tables"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["api"]["page-main"]["api.copy-buttons"] = $node(
            "api.copy-buttons",
            "Copy buttons",
            '[data-bld-node="api.copy-buttons"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );

        // Subscriptions
        $registry["subscriptions"]["page-main"]["subscriptions.root"] = $node(
            "subscriptions.root",
            "Subscriptions area",
            '[data-bld-node="subscriptions.root"]',
            ["dimension", "spacing"],
        );
        $registry["subscriptions"]["page-main"][
            "subscriptions.filters"
        ] = $node(
            "subscriptions.filters",
            "Filters",
            '[data-bld-node="subscriptions.filters"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["subscriptions"]["page-main"]["subscriptions.cards"] = $node(
            "subscriptions.cards",
            "Subscription cards",
            '[data-bld-node="subscriptions.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["subscriptions"]["page-main"]["subscriptions.search"] = $node(
            "subscriptions.search",
            "Search",
            '[data-bld-node="subscriptions.search"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["subscriptions"]["page-main"][
            "subscriptions.action-buttons"
        ] = $node(
            "subscriptions.action-buttons",
            "Action buttons",
            '[data-bld-node="subscriptions.action-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );

        // Child Panels
        $registry["child-panels"]["page-main"]["childpanels.root"] = $node(
            "childpanels.root",
            "Child panels area",
            '[data-bld-node="childpanels.root"]',
            ["dimension", "spacing"],
        );
        $registry["child-panels"]["page-main"][
            "childpanels.order-card"
        ] = $node(
            "childpanels.order-card",
            "Order card",
            '[data-bld-node="childpanels.order-card"]',
            ["spacing", "surface"],
        );
        $registry["child-panels"]["page-main"][
            "childpanels.order-title"
        ] = $node(
            "childpanels.order-title",
            "Order title",
            '[data-bld-node="childpanels.order-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["child-panels"]["page-main"][
            "childpanels.submit-button"
        ] = $node(
            "childpanels.submit-button",
            "Submit button",
            '[data-bld-node="childpanels.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["child-panels"]["page-main"]["childpanels.info-card"] = $node(
            "childpanels.info-card",
            "Info card",
            '[data-bld-node="childpanels.info-card"]',
            ["spacing", "surface"],
        );
        $registry["child-panels"]["page-main"][
            "childpanels.info-title"
        ] = $node(
            "childpanels.info-title",
            "Info title",
            '[data-bld-node="childpanels.info-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["child-panels"]["page-main"]["childpanels.fields"] = $node(
            "childpanels.fields",
            "Form fields",
            '[data-bld-node="childpanels.fields"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );

        // Coupon / Kupon
        $registry["kupon"]["page-main"]["coupon.root"] = $node(
            "coupon.root",
            "Coupon area",
            '[data-bld-node="coupon.root"]',
            ["dimension", "spacing"],
        );
        $registry["kupon"]["page-main"]["coupon.card"] = $node(
            "coupon.card",
            "Coupon card",
            '[data-bld-node="coupon.card"]',
            ["spacing", "surface"],
        );
        $registry["kupon"]["page-main"]["coupon.title"] = $node(
            "coupon.title",
            "Coupon title",
            '[data-bld-node="coupon.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["kupon"]["page-main"]["coupon.field"] = $node(
            "coupon.field",
            "Coupon field",
            '[data-bld-node="coupon.field"]',
            ["spacing", "surface"],
        );
        $registry["kupon"]["page-main"]["coupon.submit-button"] = $node(
            "coupon.submit-button",
            "Submit button",
            '[data-bld-node="coupon.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Dripfeeds
        $registry["dripfeeds"]["page-main"]["dripfeeds.root"] = $node(
            "dripfeeds.root",
            "Dripfeeds area",
            '[data-bld-node="dripfeeds.root"]',
            ["dimension", "spacing"],
        );
        $registry["dripfeeds"]["page-main"]["dripfeeds.filters"] = $node(
            "dripfeeds.filters",
            "Filters",
            '[data-bld-node="dripfeeds.filters"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["dripfeeds"]["page-main"]["dripfeeds.search"] = $node(
            "dripfeeds.search",
            "Search",
            '[data-bld-node="dripfeeds.search"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["dripfeeds"]["page-main"]["dripfeeds.cards"] = $node(
            "dripfeeds.cards",
            "Dripfeed cards",
            '[data-bld-node="dripfeeds.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["dripfeeds"]["page-main"]["dripfeeds.empty-title"] = $node(
            "dripfeeds.empty-title",
            "Empty title",
            '[data-bld-node="dripfeeds.empty-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["dripfeeds"]["page-main"]["dripfeeds.pagination"] = $node(
            "dripfeeds.pagination",
            "Pagination",
            '[data-bld-node="dripfeeds.pagination"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );

        // Refill
        $registry["refill"]["page-main"]["refill.root"] = $node(
            "refill.root",
            "Refill area",
            '[data-bld-node="refill.root"]',
            ["dimension", "spacing"],
        );
        $registry["refill"]["page-main"]["refill.title"] = $node(
            "refill.title",
            "Page title",
            '[data-bld-node="refill.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["refill"]["page-main"]["refill.filters"] = $node(
            "refill.filters",
            "Filters",
            '[data-bld-node="refill.filters"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["refill"]["page-main"]["refill.search"] = $node(
            "refill.search",
            "Search",
            '[data-bld-node="refill.search"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["refill"]["page-main"]["refill.table"] = $node(
            "refill.table",
            "Refill table",
            '[data-bld-node="refill.table"]',
            ["spacing", "typography", "surface"],
        );
        $registry["refill"]["page-main"]["refill.pagination"] = $node(
            "refill.pagination",
            "Pagination",
            '[data-bld-node="refill.pagination"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );

        // Reset Password
        $registry["resetpassword"]["page-main"]["reset.root"] = $node(
            "reset.root",
            "Reset area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["resetpassword"]["page-main"]["reset.card"] = $node(
            "reset.card",
            "Reset card",
            '[data-bld-node="reset.card"]',
            ["spacing", "surface"],
        );
        $registry["resetpassword"]["page-main"]["reset.title"] = $node(
            "reset.title",
            "Page title",
            '[data-bld-node="reset.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["resetpassword"]["page-main"]["reset.copy"] = $node(
            "reset.copy",
            "Copy text",
            '[data-bld-node="reset.copy"]',
            ["typography", "spacing"],
            true,
        );
        $registry["resetpassword"]["page-main"]["reset.submit-button"] = $node(
            "reset.submit-button",
            "Submit button",
            '[data-bld-node="reset.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );
        $registry["resetpassword"]["page-main"]["reset.back-link"] = $node(
            "reset.back-link",
            "Back link",
            '[data-bld-node="reset.back-link"]',
            ["typography", "spacing"],
            true,
            ["href", "title"],
        );

        // Transfer Funds
        $registry["transferfunds"]["page-main"]["transfer.root"] = $node(
            "transfer.root",
            "Transfer area",
            '[data-bld-node="transfer.root"]',
            ["dimension", "spacing"],
        );
        $registry["transferfunds"]["page-main"]["transfer.card"] = $node(
            "transfer.card",
            "Transfer card",
            '[data-bld-node="transfer.card"]',
            ["spacing", "surface"],
        );
        $registry["transferfunds"]["page-main"]["transfer.title"] = $node(
            "transfer.title",
            "Page title",
            '[data-bld-node="transfer.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["transferfunds"]["page-main"]["transfer.fields"] = $node(
            "transfer.fields",
            "Form fields",
            '[data-bld-node="transfer.fields"]',
            ["spacing", "typography", "surface"],
            false,
            [],
            true,
        );
        $registry["transferfunds"]["page-main"][
            "transfer.submit-button"
        ] = $node(
            "transfer.submit-button",
            "Submit button",
            '[data-bld-node="transfer.submit-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Verify
        $registry["verify"]["page-main"]["verify.root"] = $node(
            "verify.root",
            "Verify area",
            '[data-bld-node="verify.root"]',
            ["dimension", "spacing"],
        );
        $registry["verify"]["page-main"]["verify.cards"] = $node(
            "verify.cards",
            "Verify cards",
            '[data-bld-node="verify.cards"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["verify"]["page-main"]["verify.email-title"] = $node(
            "verify.email-title",
            "Email title",
            '[data-bld-node="verify.email-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["verify"]["page-main"]["verify.phone-title"] = $node(
            "verify.phone-title",
            "Phone title",
            '[data-bld-node="verify.phone-title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["verify"]["page-main"]["verify.submit-buttons"] = $node(
            "verify.submit-buttons",
            "Submit buttons",
            '[data-bld-node="verify.submit-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["verify"]["page-main"]["verify.modal-buttons"] = $node(
            "verify.modal-buttons",
            "Modal buttons",
            '[data-bld-node="verify.modal-buttons"]',
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );

        // View Ticket
        $registry["viewticket"]["page-main"]["viewticket.root"] = $node(
            "viewticket.root",
            "Ticket conversation",
            '[data-bld-node="viewticket.root"]',
            ["dimension", "spacing"],
        );
        $registry["viewticket"]["page-main"]["viewticket.header"] = $node(
            "viewticket.header",
            "Ticket header",
            '[data-bld-node="viewticket.header"]',
            ["spacing", "surface"],
        );
        $registry["viewticket"]["page-main"]["viewticket.back-button"] = $node(
            "viewticket.back-button",
            "Back button",
            '[data-bld-node="viewticket.back-button"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["viewticket"]["page-main"]["viewticket.messages"] = $node(
            "viewticket.messages",
            "Messages",
            '[data-bld-node="viewticket.messages"]',
            ["spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["viewticket"]["page-main"]["viewticket.reply-card"] = $node(
            "viewticket.reply-card",
            "Reply card",
            '[data-bld-node="viewticket.reply-card"]',
            ["spacing", "surface"],
        );
        $registry["viewticket"]["page-main"]["viewticket.reply-button"] = $node(
            "viewticket.reply-button",
            "Reply button",
            '[data-bld-node="viewticket.reply-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Header
        $registry["header"]["header-main"]["header.auth-root"] = $node(
            "header.auth-root",
            "Account header",
            ".app-header, .app-sidebar",
            ["dimension", "spacing"],
        );
        $registry["header"]["header-main"]["header.sidebar"] = $node(
            "header.sidebar",
            "Sidebar",
            ".app-sidebar",
            ["spacing", "surface"],
        );
        $registry["header"]["header-main"]["header.logo"] = $node(
            "header.logo",
            "Logo area",
            ".logo, .app-logo",
            ["spacing"],
        );
        $registry["header"]["header-main"]["header.balance-card"] = $node(
            "header.balance-card",
            "Balance card",
            ".balance-card, .user-balance",
            ["spacing", "surface"],
        );
        $registry["header"]["header-main"]["header.auth-nav-links"] = $node(
            "header.auth-nav-links",
            "Auth nav links",
            ".sidebar-nav a, .nav-link",
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["header"]["header-main"]["header.topbar"] = $node(
            "header.topbar",
            "Top bar",
            ".top-bar, .app-header",
            ["spacing", "surface"],
        );
        $registry["header"]["header-main"]["header.public-root"] = $node(
            "header.public-root",
            "Public header",
            ".nonauth-header",
            ["dimension", "spacing"],
        );
        $registry["header"]["header-main"]["header.public-logo"] = $node(
            "header.public-logo",
            "Public logo",
            ".nonauth-header .logo, .nonauth-header .brand",
            ["spacing"],
        );
        $registry["header"]["header-main"]["header.public-nav-links"] = $node(
            "header.public-nav-links",
            "Public nav links",
            ".nonauth-header__nav-link",
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["header"]["header-main"]["header.login-button"] = $node(
            "header.login-button",
            "Login button",
            '[data-bld-node="header.login-button"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["header"]["header-main"]["header.signup-button"] = $node(
            "header.signup-button",
            "Signup button",
            '[data-bld-node="header.signup-button"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["header"]["header-main"]["header.mobile-nav-links"] = $node(
            "header.mobile-nav-links",
            "Mobile nav links",
            ".mobile-nav a, .nav-mobile a",
            ["typography", "spacing"],
            false,
            [],
            true,
        );

        // Footer
        $registry["footer"]["footer-main"]["footer.root"] = $node(
            "footer.root",
            "Footer area",
            ".modern-footer",
            ["dimension", "spacing"],
        );
        $registry["footer"]["footer-main"]["footer.mobile-nav"] = $node(
            "footer.mobile-nav",
            "Mobile navigation",
            ".mobile_navigation__footer",
            ["spacing", "surface"],
        );
        $registry["footer"]["footer-main"]["footer.brand"] = $node(
            "footer.brand",
            "Brand text",
            '[data-bld-node="footer.brand"]',
            ["typography", "spacing"],
            true,
        );
        $registry["footer"]["footer-main"]["footer.description"] = $node(
            "footer.description",
            "Description",
            '[data-bld-node="footer.description"]',
            ["typography", "spacing"],
            true,
        );
        $registry["footer"]["footer-main"]["footer.column-headings"] = $node(
            "footer.column-headings",
            "Column headings",
            ".footer-column h3, .footer-heading",
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["footer"]["footer-main"]["footer.links"] = $node(
            "footer.links",
            "Footer links",
            ".footer-link, .footer-column a",
            ["typography", "spacing"],
            false,
            [],
            true,
        );
        $registry["footer"]["footer-main"]["footer.action-buttons"] = $node(
            "footer.action-buttons",
            "Action buttons",
            ".footer-btn, .footer-action",
            ["typography", "spacing", "surface"],
            false,
            [],
            true,
        );
        $registry["footer"]["footer-main"]["footer.newsletter"] = $node(
            "footer.newsletter",
            "Newsletter form",
            ".newsletter-form",
            ["spacing", "surface"],
        );
        $registry["footer"]["footer-main"]["footer.newsletter-button"] = $node(
            "footer.newsletter-button",
            "Newsletter button",
            '[data-bld-node="footer.newsletter-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // 404
        $registry["404"]["page-main"]["notfound.root"] = $node(
            "notfound.root",
            "404 area",
            '[data-bld-node="notfound.root"]',
            ["dimension", "spacing"],
        );
        $registry["404"]["page-main"]["notfound.code"] = $node(
            "notfound.code",
            "404 code",
            '[data-bld-node="notfound.code"]',
            ["typography", "spacing"],
            true,
        );
        $registry["404"]["page-main"]["notfound.title"] = $node(
            "notfound.title",
            "Page title",
            '[data-bld-node="notfound.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["404"]["page-main"]["notfound.copy"] = $node(
            "notfound.copy",
            "Copy text",
            '[data-bld-node="notfound.copy"]',
            ["typography", "spacing"],
            true,
        );
        $registry["404"]["page-main"]["notfound.home-button"] = $node(
            "notfound.home-button",
            "Home button",
            '[data-bld-node="notfound.home-button"]',
            ["typography", "spacing", "surface"],
            true,
            ["href", "title"],
        );
        $registry["404"]["page-main"]["notfound.back-button"] = $node(
            "notfound.back-button",
            "Back button",
            '[data-bld-node="notfound.back-button"]',
            ["typography", "spacing", "surface"],
            true,
        );

        // Completed Orders
        $registry["completed-orders"]["page-main"]["completed_orders.root"] = $node(
            "completed_orders.root",
            "Page area",
            ":scope",
            ["dimension", "spacing"],
        );
        $registry["completed-orders"]["page-main"]["completed_orders.title"] = $node(
            "completed_orders.title",
            "Page Title",
            '[data-bld-node="completed_orders.title"]',
            ["typography", "spacing"],
            true,
        );
        $registry["completed-orders"]["page-main"]["completed_orders.subtitle"] = $node(
            "completed_orders.subtitle",
            "Page Subtitle",
            '[data-bld-node="completed_orders.subtitle"]',
            ["typography", "spacing"],
            true,
        );

        return $registry;
    }
}

if (!function_exists("themeBuilderBaseNodesForPage")) {
    function themeBuilderBaseNodesForPage(string $page): array
    {
        $page = themeBuilderNormalizePageSlug($page);
        $nodes = themeBuilderBaseNodes()[$page] ?? [];
        $groups = themeBuilderBaseStyleGroups();

        foreach ($nodes as $section => &$sectionNodes) {
            foreach ($sectionNodes as &$definition) {
                $properties = [];
                foreach ($definition["groups"] as $group) {
                    $properties = array_merge(
                        $properties,
                        $groups[$group] ?? [],
                    );
                }
                $definition["allowed_properties"] = array_values(
                    array_unique($properties),
                );
            }
            unset($definition);
        }
        unset($sectionNodes);

        return $nodes;
    }
}

if (!function_exists("themeBuilderFindBaseNode")) {
    function themeBuilderFindBaseNode(
        string $page,
        string $section,
        string $nodeId,
    ): ?array {
        $nodes = themeBuilderBaseNodesForPage($page);
        $definition = $nodes[$section][$nodeId] ?? null;
        return is_array($definition) ? $definition : null;
    }
}

if (!function_exists("themeBuilderAllowedBaseStyleProperties")) {
    function themeBuilderAllowedBaseStyleProperties(
        string $page,
        string $section,
        string $nodeId,
    ): array {
        $definition = themeBuilderFindBaseNode($page, $section, $nodeId);

        return is_array($definition)
            ? $definition["allowed_properties"] ?? []
            : [];
    }
}

if (!function_exists("themeBuilderBaseNodeAllowsContent")) {
    function themeBuilderBaseNodeAllowsContent(
        string $page,
        string $section,
        string $nodeId,
    ): bool {
        $definition = themeBuilderFindBaseNode($page, $section, $nodeId);
        return (bool) ($definition["capabilities"]["content"] ?? false);
    }
}

if (!function_exists("themeBuilderAllowedBaseAttributes")) {
    function themeBuilderAllowedBaseAttributes(
        string $page,
        string $section,
        string $nodeId,
    ): array {
        $definition = themeBuilderFindBaseNode($page, $section, $nodeId);
        $attributes = $definition["capabilities"]["attributes"] ?? [];
        return is_array($attributes) ? array_values($attributes) : [];
    }
}
