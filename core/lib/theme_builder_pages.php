<?php
declare(strict_types=1);

if (!defined("THEME_BUILDER_SCHEMA_VERSION")) {
    define("THEME_BUILDER_SCHEMA_VERSION", 7);
}

if (!defined("THEME_BUILDER_MODE")) {
    define("THEME_BUILDER_MODE", "section-slots-with-node-overrides-v2");
}

if (!function_exists("themeBuilderSupportedSchemaVersions")) {
    function themeBuilderSupportedSchemaVersions(): array
    {
        return [3, 4, 5, 6, THEME_BUILDER_SCHEMA_VERSION];
    }
}

if (!function_exists("themeBuilderIsRuntimeLayoutSupported")) {
    function themeBuilderIsRuntimeLayoutSupported(array $layout): bool
    {
        $schema = (int) ($layout["bld-schema-version"] ?? 0);
        $mode = (string) ($layout["bld-mode"] ?? "");

        $supported = [
            3 => "section-patches",
            4 => "section-patches-with-base-overrides",
            5 => "section-slots-with-base-overrides",
            6 => "section-slots-with-node-overrides",
            7 => "section-slots-with-node-overrides-v2",
        ];

        return isset($supported[$schema]) &&
            hash_equals($supported[$schema], $mode);
    }
}

if (!function_exists("themeBuilderPageAliases")) {
    function themeBuilderPageAliases(): array
    {
        return [
            "account" => "dashboard",
            "new-order" => "neworder",
            "new_order" => "neworder",
            "mass-order" => "massorder",
            "mass_order" => "massorder",
            "child_panels" => "child-panels",
            "childpanels" => "child-panels",
            "add-funds" => "addfunds",
            "add_funds" => "addfunds",
            "reset-password" => "resetpassword",
            "reset_password" => "resetpassword",
            "transfer-funds" => "transferfunds",
            "transfer_funds" => "transferfunds",
            "view-ticket" => "viewticket",
            "view_ticket" => "viewticket",
            "blog-post" => "blogpost",
            "blog_post" => "blogpost",
        ];
    }
}

if (!function_exists("themeBuilderPages")) {
    function themeBuilderPages(): array
    {
        $pages = [
            "dashboard" => [
                "label" => "Account / Dashboard",
                "template" => "account.twig",
                "css" => "css/account.css",
                "sections" => [
                    "account-dashboard" => "Account Dashboard",
                ],
            ],
            "neworder" => [
                "label" => "New Order",
                "template" => "neworder.twig",
                "css" => "css/neworder.css",
                "sections" => [
                    "page-header" => "Page Header",
                    "order-form" => "Order Form",
                ],
            ],
            "massorder" => [
                "label" => "Mass Order",
                "template" => "massorder.twig",
                "css" => "css/massorder.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "login" => [
                "label" => "Login",
                "template" => "login.twig",
                "css" => "css/login.css",
                "sections" => [
                    "hero-banner" => "Hero Banner",
                    "info-sections" => "Info Sections",
                ],
            ],
            "signup" => [
                "label" => "Signup",
                "template" => "signup.twig",
                "css" => "css/signup.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "services" => [
                "label" => "Services",
                "template" => "services.twig",
                "css" => "css/services.css",
                "sections" => [
                    "page-header" => "Page Header",
                    "services-content" => "Services Content",
                ],
            ],
            "orders" => [
                "label" => "Orders",
                "template" => "orders.twig",
                "css" => "css/orders.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "tickets" => [
                "label" => "Tickets",
                "template" => "tickets.twig",
                "css" => "css/tickets.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "blog" => [
                "label" => "Blog",
                "template" => "blog.twig",
                "css" => "css/blog.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "blogpost" => [
                "label" => "Blog Post",
                "template" => "blogpost.twig",
                "css" => "css/blog-post.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "terms" => [
                "label" => "Terms",
                "template" => "terms.twig",
                "css" => "css/terms.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "faq" => [
                "label" => "FAQ",
                "template" => "faq.twig",
                "css" => null,
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "addfunds" => [
                "label" => "Add Funds",
                "template" => "addfunds.twig",
                "css" => "css/addfunds.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "affiliates" => [
                "label" => "Affiliates",
                "template" => "affiliates.twig",
                "css" => "css/affiliates.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "api" => [
                "label" => "API",
                "template" => "api.twig",
                "css" => "css/api.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "subscriptions" => [
                "label" => "Subscriptions",
                "template" => "subscriptions.twig",
                "css" => "css/subscriptions.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "child-panels" => [
                "label" => "Child Panels",
                "template" => "child-panels.twig",
                "css" => "css/child-panels.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "kupon" => [
                "label" => "Coupons",
                "template" => "kupon.twig",
                "css" => "css/kupon.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "dripfeeds" => [
                "label" => "Dripfeeds",
                "template" => "dripfeeds.twig",
                "css" => "css/dripfeeds.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "refill" => [
                "label" => "Refill",
                "template" => "refill.twig",
                "css" => "css/refill.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "resetpassword" => [
                "label" => "Reset Password",
                "template" => "resetpassword.twig",
                "css" => "css/resetpassword.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "transferfunds" => [
                "label" => "Transfer Funds",
                "template" => "transferfunds.twig",
                "css" => "css/transferfunds.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "verify" => [
                "label" => "Verify",
                "template" => "verify.twig",
                "css" => "css/verify.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "viewticket" => [
                "label" => "View Ticket",
                "template" => "viewticket.twig",
                "css" => "css/viewticket.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "header" => [
                "label" => "Header",
                "template" => "header.twig",
                "css" => "css/header.css",
                "sections" => [
                    "header-main" => "Header",
                ],
            ],
            "footer" => [
                "label" => "Footer",
                "template" => "footer.twig",
                "css" => null,
                "sections" => [
                    "footer-main" => "Footer",
                ],
            ],
            "404" => [
                "label" => "404",
                "template" => "404.twig",
                "css" => "css/404.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
            "completed-orders" => [
                "label" => "Completed Orders",
                "template" => "completed-orders.twig",
                "css" => "css/completed-orders.css",
                "sections" => [
                    "page-main" => "Page Content",
                ],
            ],
        ];

        // Custom-page rows are read once per request: themeBuilderPages() is
        // called by the resolver, section map, block registry and renderer,
        // so an uncached query here becomes an N+1 on every storefront page.
        static $dbPagesCache = null;
        global $conn;
        if ($dbPagesCache === null && isset($conn)) {
            try {
                $stmt = $conn->prepare("SELECT page_get, page_name FROM pages");
                $stmt->execute();
                $dbPagesCache = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                // Fail-safe logic for unit testing or bootstrap sequence;
                // retry on the next call.
                $dbPagesCache = null;
            }
        }
        foreach (($dbPagesCache ?? []) as $dbPage) {
            $slug = strtolower(trim((string) ($dbPage["page_get"] ?? "")));
            if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug)) {
                continue;
            }
            if (isset(themeBuilderPageAliases()[$slug]) || isset($pages[$slug])) {
                continue;
            }
            if (!isset($pages[$slug])) {
                $pages[$slug] = [
                    "label" => $dbPage["page_name"],
                    "template" => "custom.twig",
                    "css" => null,
                    "sections" => [
                        "page-main" => "Page Content",
                    ],
                ];
            }
        }

        return $pages;
    }
}

if (!function_exists("themeBuilderPageLabels")) {
    function themeBuilderPageLabels(): array
    {
        $labels = [];
        foreach (themeBuilderPages() as $slug => $page) {
            $labels[$slug] = $page["label"];
        }
        return $labels;
    }
}

if (!function_exists("themeBuilderResolvePageSlug")) {
    function themeBuilderResolvePageSlug($page): ?string
    {
        $slug = strtolower(trim((string) $page));
        $slug = preg_replace("/[^a-z0-9_-]/", "", $slug) ?? "";

        $aliases = themeBuilderPageAliases();

        $slug = $aliases[$slug] ?? $slug;
        return isset(themeBuilderPages()[$slug]) ? $slug : null;
    }
}

if (!function_exists("themeBuilderNormalizePageSlug")) {
    function themeBuilderNormalizePageSlug($page): string
    {
        return themeBuilderResolvePageSlug($page) ?? "dashboard";
    }
}

if (!function_exists("themeBuilderTemplateForPage")) {
    function themeBuilderTemplateForPage($page): string
    {
        $slug = themeBuilderNormalizePageSlug($page);
        return themeBuilderPages()[$slug]["template"];
    }
}

if (!function_exists("themeBuilderCssMap")) {
    function themeBuilderCssMap(string $themeAssetBase): array
    {
        $base = rtrim($themeAssetBase, "/") . "/";
        $map = [];
        foreach (themeBuilderPages() as $slug => $page) {
            if (!empty($page["css"])) {
                $map[$slug] = $base . $page["css"];
            }
        }
        return $map;
    }
}

if (!function_exists("themeBuilderTemplateToSlug")) {
    function themeBuilderTemplateToSlug(): array
    {
        $map = [];
        foreach (themeBuilderPages() as $slug => $page) {
            // Custom pages share custom.twig; their requested slug is preserved
            // by the router, so they must not be reverse-mapped here (F02).
            if ($page["template"] === "custom.twig") {
                continue;
            }
            $templateKey = preg_replace("/\.twig$/", "", $page["template"]);
            if ($templateKey !== "") {
                $map[$templateKey] = $slug;
            }
        }
        return $map;
    }
}

if (!function_exists("themeBuilderAssetManifest")) {
    function themeBuilderAssetManifest(string $themeRoot): array
    {
        return [
            "base" => [
                "assets/css/bootstrap.min.css",
                "assets/css/fontawesome-all.min.css",
            ],
            "audience" => [
                "auth" => ["css/header_auth.css", "css/footer_Auth.css"],
                "guest" => [
                    "css/header_non_auth_rewrite.css",
                    "css/footer_NonAuth.css",
                ],
            ],
            "pages" => [
                "neworder" => [
                    "css/neworder.css",
                    "css/neworder_announcement.css",
                ],
                "services" => [
                    "auth" => ["css/services.css", "css/services_Auth.css"],
                    "guest" => ["css/services.css"],
                ],
                "blog" => ["css/blog.css"],
                "blogpost" => ["css/blog-post.css"],
                "dashboard" => ["css/account.css"],
                "massorder" => ["css/massorder.css"],
                "login" => ["css/login.css"],
                "signup" => ["css/signup.css"],
                "orders" => ["css/orders.css"],
                "tickets" => ["css/tickets.css"],
                "terms" => ["css/terms.css"],
                "faq" => [],
                "addfunds" => ["css/addfunds.css"],
                "affiliates" => ["css/affiliates.css"],
                "api" => ["css/api.css"],
                "subscriptions" => ["css/subscriptions.css"],
                "child-panels" => ["css/child-panels.css"],
                "kupon" => ["css/kupon.css"],
                "dripfeeds" => ["css/dripfeeds.css"],
                "refill" => ["css/refill.css"],
                "resetpassword" => ["css/resetpassword.css"],
                "transferfunds" => ["css/transferfunds.css"],
                "verify" => ["css/verify.css"],
                "viewticket" => ["css/viewticket.css"],
                "header" => ["css/header.css"],
                "footer" => [],
                "404" => ["css/404.css"],
                "completed-orders" => [
                    "css/services.css",
                    "css/completed-orders.css",
                ],
            ],
        ];
    }
}

if (!function_exists("themeBuilderCanvasViewportConfig")) {
    function themeBuilderCanvasViewportConfig(): array
    {
        return [
            "desktop" => ["label" => "Desktop", "width" => 1920],
            "tablet" => ["label" => "Tablet", "width" => 768],
            "mobile" => ["label" => "Mobile", "width" => 375],
            "min_zoom" => 25,
            "max_zoom" => 100,
        ];
    }
}

if (!function_exists("themeBuilderSectionsForPage")) {
    function themeBuilderSectionsForPage($page): array
    {
        $slug = themeBuilderNormalizePageSlug($page);
        return themeBuilderPages()[$slug]["sections"] ?? [
            "page-main" => "Page Content",
        ];
    }
}

if (!function_exists("themeBuilderFallbackFaqItems")) {
    /**
     * Safe default FAQ items for the faq-accordion builder block and the
     * storefront renderer. The historic `faq` table does not exist in this
     * schema, so the block must never query it. If a real FAQ source is added
     * later, replace this fallback with that query.
     */
    function themeBuilderFallbackFaqItems(): array
    {
        return [
            [
                "question" => "How long does delivery take?",
                "answer" => "Most orders start within minutes.",
            ],
            [
                "question" => "Are services safe?",
                "answer" => "Yes, all methods are account-safe.",
            ],
            [
                "question" => "What if my order fails?",
                "answer" =>
                    "Request a refill or refund from the orders page.",
            ],
        ];
    }
}
