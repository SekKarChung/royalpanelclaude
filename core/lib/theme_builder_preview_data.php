<?php
declare(strict_types=1);

require_once __DIR__ . "/menu_registry.php";

function themeBuilderPreviewMenuData(): array
{
    // The preview already uses a demo account. Give its header representative
    // navigation using the same names, icons and routes as the panel registry.
    // No database reads or menu mutations are needed to render this sample.
    $registry = royalpanel_menu_registry();
    $item = static function (string $tag) use ($registry): array {
        $definition = $registry[$tag];
        return [
            "tag" => $tag,
            "name" => $definition["name"],
            "url" => $definition["path"],
            "icon_class" => $definition["icon_class"],
        ];
    };
    return [
        "authNavigationMenus" => array_map($item, ["neworder", "services", "orders", "addfunds", "tickets"]),
        "guestNavigationMenus" => array_map($item, ["services", "faq", "api"]),
        "guestLoginMenu" => $item("login"),
        "guestSignupMenu" => $item("signup"),
        "dynamicMenus" => [],
    ];
}

if (!defined("THEME_BUILDER_PREVIEW_TIMESTAMP")) {
    define("THEME_BUILDER_PREVIEW_TIMESTAMP", "2025-01-15 12:00:00");
}

if (!function_exists("themeBuilderExtractMarkedFragment")) {
    function themeBuilderExtractMarkedFragment(
        string $html,
        string $startMarker,
        string $endMarker,
        int $occurrence = 1,
    ): ?string {
        $currentOccurrence = 0;
        $searchOffset = 0;

        while ($currentOccurrence < $occurrence) {
            $startPos = strpos($html, $startMarker, $searchOffset);
            $endPos = strpos($html, $endMarker, $searchOffset);

            if (
                $startPos === false ||
                $endPos === false ||
                $endPos <= $startPos
            ) {
                return null;
            }

            $currentOccurrence++;
            if ($currentOccurrence < $occurrence) {
                $searchOffset = $endPos + strlen($endMarker);
            }
        }

        $contentStart = $startPos + strlen($startMarker);
        return trim(substr($html, $contentStart, $endPos - $contentStart));
    }
}

function themeBuilderPreviewData(string $page, string $audience, string $viewAs = "default"): array
{
    $page = themeBuilderNormalizePageSlug($page);
    $audience = $audience === "guest" ? "guest" : "auth";
    $base = themeBuilderPreviewBaseData($page, $audience);
    $pageData = themeBuilderPreviewPageData($page, $audience);
    $data = array_replace_recursive($base, $pageData);
    themeBuilderAssertPreviewDataContract($page, $data);
    return themeBuilderApplyViewAs($data, $viewAs);
}

/**
 * Designer v2 "View as" (Phase 5.6): sample-data overrides for the builder
 * preview only. The default view is returned unchanged, so the storefront
 * and the preview contract tests see exactly the same data as before.
 */
function themeBuilderApplyViewAs(array $data, string $viewAs): array
{
    $states = [
        "new" => ["balance" => "0.00", "spent" => "0.00"],
    ];
    if (!isset($states[$viewAs]) || !isset($data["user"]) || !is_array($data["user"])) {
        return $data;
    }
    $data["user"]["balance"] = $states[$viewAs]["balance"];
    $data["user"]["spent"] = $states[$viewAs]["spent"];
    return $data;
}

function themeBuilderPreviewBaseData(string $page, string $audience): array
{
    $isAuth = $audience === "auth";
    $previewMenus = themeBuilderPreviewMenuData();

    $lang = [
        "welcome" => "WELCOME",
        "dashboard" => "DASHBOARD",
        "new_order" => "NEW ORDER",
        "mass_order" => "MASS ORDER",
        "services" => "SERVICES",
        "orders" => "ORDERS",
        "tickets" => "TICKETS",
        "blog" => "BLOG",
        "faq" => "FAQ",
        "terms" => "TERMS",
        "add_funds" => "ADD FUNDS",
        "affiliates" => "AFFILIATES",
        "subscriptions" => "SUBSCRIPTIONS",
        "api" => "API",
        "child_panels" => "CHILD PANELS",
        "profile" => "PROFILE",
        "logout" => "LOGOUT",
        "login" => "LOGIN",
        "signup" => "SIGNUP",
        "home" => "HOME",
        "search" => "SEARCH",
        "place_order" => "PLACE ORDER",
        "total_charge" => "TOTAL CHARGE",
        "select_category" => "SELECT CATEGORY",
        "select_service" => "SELECT SERVICE",
        "link" => "LINK",
        "quantity" => "QUANTITY",
        "average_time" => "AVERAGE TIME",
        "description" => "DESCRIPTION",
        "min" => "MIN",
        "max" => "MAX",
        "drip_feed" => "DRIP FEED",
        "refill" => "REFILL",
        "cancel" => "CANCEL",
        "yes" => "YES",
        "no" => "NO",
        "i_agree" => "I AGREE",
        "terms_of_service" => "TERMS OF SERVICE",
        "announcements" => "ANNOUNCEMENTS",
        "read_more" => "READ MORE",
        "status" => "STATUS",
        "date" => "DATE",
        "action" => "ACTION",
        "subject" => "SUBJECT",
        "message" => "MESSAGE",
        "send" => "SEND",
        "submit" => "SUBMIT",
        "cancel_btn" => "CANCEL",
        "save" => "SAVE",
        "delete" => "DELETE",
        "edit" => "EDIT",
        "back" => "BACK",
        "loading" => "LOADING",
        "error" => "ERROR",
        "success" => "SUCCESS",
        "information" => "INFORMATION",
        "close" => "CLOSE",
    ];

    return [
        "builder_preview" => true,
        "builder_preview_inert" => true,
        "user" => [
            "auth" => $isAuth,
            "id" => 999999,
            "username" => "jordan.lee",
            "name" => "Jordan Lee",
            "email" => "jordan.lee@example.test",
            "balance" => "125.50",
            "currency" => "$",
            "spent" => "842.10",
            "lang" => "en",
            "timezone" => "0",
            "client_type" => 1,
            "referral_code" => "PREVIEW",
            "access" => [
                "themes" => 1,
                "pages" => 1,
                "menu" => 1,
                "news" => 1,
                "blog" => 1,
                "language" => 1,
                "files" => 1,
            ],
        ],
        "site" => [
            "url" => "https://builder-preview.invalid",
            "site_name" => "RoyalPanel Preview",
            "site_description" => "Theme builder preview content",
            "language" => "en",
            "favicon" => "",
            "logo" => "",
            "languages" => [["name" => "English", "code" => "en"]],
            "currencies" => [["name" => "USD", "id" => 1]],
            "server_timezone" => date_default_timezone_get(),
            "server_time" => THEME_BUILDER_PREVIEW_TIMESTAMP,
        ],
        "settings" => [
            "site_name" => "RoyalPanel Preview",
            "site_theme" => "Perfect",
            "site_url" => "https://builder-preview.invalid",
            "site_currency" => 1,
            "site_logo" => "",
            "site_favicon" => "",
            "site_keywords" => "",
            "site_description" => "",
            "currency_symbol" => "$",
        ],
        "currency" => ["id" => 1, "name" => "USD", "symbol" => "$"],
        "lang" => $lang,
        "timezones" => [],
        "csrf_token" => "",
        "menus" => [],
        "authNavigationMenus" => $previewMenus["authNavigationMenus"],
        "guestNavigationMenus" => $previewMenus["guestNavigationMenus"],
        "guestLoginMenu" => $previewMenus["guestLoginMenu"],
        "guestSignupMenu" => $previewMenus["guestSignupMenu"],
        "dynamicMenus" => $previewMenus["dynamicMenus"],
        "styleList" => [],
        "scriptList" => [],
        "servicesPage" => $page === "services",
        "registerPage" => $page === "signup",
        "blogPage" => $page === "blog",
        "apiPage" => $page === "api",
        "faqPage" => $page === "faq",
        "termsPage" => $page === "terms",
        "ticketPage" => in_array($page, ["tickets", "viewticket"], true),
        "panelSelling" => false,
        "affiliates" => false,
        "search" => "",
        "status" => "",
        "pagination" => [],
        "error" => "",
        "errorText" => "",
        "success" => "",
        "successText" => "",
        "headerCode" => "",
        "footerCode" => "",
        "captchaKey" => "",
        "captcha" => false,
        "builder_node_overrides" => [],
        "builder_header_node_overrides" => [],
        "builder_footer_node_overrides" => [],
        "dynamicMenus" => [],
        "active_menu" => $page === "dashboard" ? "account" : $page,
        "title" => "Builder Preview - RoyalPanel",
        "refCount" => 0,
        "paymentsList" => [],
        "lastPaymentsList" => [],
        "bankPayment" => "",
        "bankList" => [],
        "verify" => false,
        "refillButton" => "",
        "cancelButton" => "",
        "paymentHistory" => [],
        "custom_lang" => "en",
        "kashier_code" => "",
        "khalti_code" => "",
        "unset_kashier_code" => null,
        "success_msg" => "",
        "error_msg" => "",
        "totalorders" => 0,
        "PaytmQRimage" => "",
        "cronn" => "",
        "google" => "",
        "contentText" => "",
        "keywords" => "",
        "description" => "",
        "static_page" => [
            "title" => "Preview Page",
            "content" => "This is preview content for static pages.",
        ],
        "resetType" => "",
        "resetStep" => "",
        "resetPage" => "",
        "resetToken" => "",
    ];
}

function themeBuilderPreviewPageData(string $page, string $audience): array
{
    $ts = THEME_BUILDER_PREVIEW_TIMESTAMP;

    switch ($page) {
        case "neworder":
            return [
                "categories" => [
                    [
                        "category_id" => 1,
                        "category_name" =>
                            "Instagram Followers [Working Service]",
                        "category_icon" => "fab fa-instagram",
                    ],
                ],
                "serviceCategory" => [
                    [
                        "category_name" =>
                            "Instagram Followers [Working Service]",
                        "category_icon" => "fab fa-instagram",
                        "services" => [
                            [
                                "service_id" => 12843,
                                "service_name" =>
                                    "Instagram Followers [150k/Day - 30 Day Refill - Real HQ]",
                                "service_price" => 0.85,
                                "service_min" => 250,
                                "service_max" => 500000,
                                "service_speed" => "Not Enough Data",
                                "service_description" =>
                                    "Stable service with refill enabled and cancellation disabled.",
                            ],
                        ],
                    ],
                ],
                "data" => [
                    "categories" => 1,
                    "service" => 12843,
                    "service_features" => [
                        12843 => [
                            "dripfeed" => false,
                            "refill" => true,
                            "cancel" => false,
                            "min" => 250,
                            "max" => 500000,
                            "price" => 0.85,
                            "average_time" => "Not Enough Data",
                        ],
                    ],
                ],
                "newsList" => [
                    [
                        "news_icon" => "fa-solid fa-face-smile",
                        "news_title" => "Welcome to RoyalPanel",
                        "news_content" =>
                            "We are pleased to announce our new and improved service platform with faster delivery times.",
                        "news_date" => $ts,
                        "action_text" => "",
                        "action_link" => "",
                        "action_style" => "primary",
                    ],
                    [
                        "news_icon" => "fa-solid fa-bullhorn",
                        "news_title" => "Service Update",
                        "news_content" =>
                            "New Instagram services added with 150k/day delivery speed and 30-day refill guarantee.",
                        "news_date" => $ts,
                        "action_text" => "",
                        "action_link" => "",
                        "action_style" => "primary",
                    ],
                    [
                        "news_icon" => "fa-solid fa-star",
                        "news_title" => "Holiday Promotion",
                        "news_content" =>
                            "Get 10% bonus on all deposits made this month. Use code: HOLIDAY10.",
                        "news_date" => $ts,
                        "action_text" => "",
                        "action_link" => "",
                        "action_style" => "primary",
                    ],
                ],
                "neworderTerms" =>
                    "Representative terms shown only in the builder preview.",
            ];

        case "orders":
            return [
                "ordersCount" => 2,
                "orders" => [
                    [
                        "id" => 1001,
                        "refill_id" => 501,
                        "date" => $ts,
                        "link" => "https://instagram.com/example",
                        "charge" => "1.50",
                        "start_count" => 500,
                        "quantity" => 1000,
                        "service_id" => 101,
                        "service" => "Instagram Followers [Real]",
                        "remains" => 0,
                        "status" => "Completed",
                        "refill_status" => "Completed",
                        "refillState" => "available",
                        "cancelButton" => false,
                        "cancellation_pending" => false,
                    ],
                    [
                        "id" => 1002,
                        "refill_id" => 502,
                        "date" => $ts,
                        "link" => "https://tiktok.com/@example/video/123",
                        "charge" => "3.00",
                        "start_count" => 0,
                        "quantity" => 5000,
                        "service_id" => 201,
                        "service" => "TikTok Fans [Organic]",
                        "remains" => 4500,
                        "status" => "In progress",
                        "refill_status" => "In progress",
                        "refillState" => "not_available",
                        "cancelButton" => true,
                        "cancellation_pending" => false,
                    ],
                ],
            ];

        case "tickets":
            return [
                "ticketCount" => 2,
                "ticketList" => [
                    [
                        "ticket_id" => 1001,
                        "subject" => "Payment Help Required",
                        "support_new" => 1,
                        "lastupdate_time" => $ts,
                        "status" => "Answered",
                    ],
                    [
                        "ticket_id" => 1002,
                        "subject" => "Delivery Delay Inquiry",
                        "support_new" => 2,
                        "lastupdate_time" => $ts,
                        "status" => "Pending",
                    ],
                ],
            ];

        case "viewticket":
            return [
                "messageList" => [
                    "ticket" => [
                        "subject" => "Payment Help Required",
                        "ticket_id" => 1001,
                        "canmessage" => 2,
                    ],
                    [
                        "support" => 1,
                        "time" => $ts,
                        "message" => "Hi, I paid but my balance is still 0.",
                    ],
                    [
                        "support" => 0,
                        "subject" => "",
                        "time" => $ts,
                        "message" =>
                            "Hello! We are looking into your transaction.",
                    ],
                ],
            ];

        case "blog":
            return [
                "blogList" => [
                    [
                        "id" => 1,
                        "title" => "Welcome to RoyalPanel",
                        "content" =>
                            "This is a sample blog post for preview purposes.",
                        "date" => $ts,
                        "author" => "Admin",
                        "slug" => "welcome",
                        "image" => "",
                    ],
                    [
                        "id" => 2,
                        "title" => "New Services Available",
                        "content" =>
                            "We have added new social media marketing services.",
                        "date" => $ts,
                        "author" => "Admin",
                        "slug" => "new-services",
                        "image" => "",
                    ],
                ],
            ];

        case "blogpost":
            return [
                "blogPost" => [
                    "title" => "Sample Blog Post",
                    "content" => "This is a sample blog post for preview.",
                    "date" => $ts,
                    "author" => "Admin",
                ],
            ];

        case "faq":
            return [
                "faqList" => [
                    [
                        "question" => "How long does delivery take?",
                        "answer" => "Most orders start within minutes.",
                    ],
                    [
                        "question" => "Is my account safe?",
                        "answer" =>
                            "Yes, all methods are account-safe and use high-quality sources.",
                    ],
                ],
            ];

        case "services":
            return [
                "avarageTime" => true,
                "serviceCategory" => [
                    [
                        "category_id" => 1,
                        "category_name" => "Instagram Followers [Working Service]",
                        "category_icon" => "fab fa-instagram",
                        "services" => [
                            [
                                "service_id" => 12843,
                                "service_name" => "Instagram Followers [150k/Day - 30 Day Refill - Real HQ]",
                                "service_price" => 0.85,
                                "service_min" => 250,
                                "service_max" => 500000,
                                "service_speed" => "Not Enough Data",
                                "service_description" => "Stable service with refill enabled and cancellation disabled.",
                                "platform" => "instagram",
                                "search_text" => "instagram followers 150k/day 30 day refill real hq",
                            ],
                        ],
                    ],
                ],
            ];

        case "completed-orders":
            return [
                "totalOrders" => 2,
                "completedOrdersList" => [
                    [
                        "order_id" => 2001,
                        "service_id" => 12843,
                        "service_name" => "Instagram Followers [150k/Day - 30 Day Refill]",
                        "order_quantity" => 1000,
                        "order_status" => "completed",
                        "order_create" => $ts,
                        "order_completed_at" => date("Y-m-d H:i:s", strtotime($ts) + 724),
                        "completion_time" => "12m 4s",
                        "completion_seconds" => 724,
                    ],
                    [
                        "order_id" => 2002,
                        "service_id" => 12844,
                        "service_name" => "TikTok Views [Instant - High Quality]",
                        "order_quantity" => 5000,
                        "order_status" => "completed",
                        "order_create" => $ts,
                        "order_completed_at" => date("Y-m-d H:i:s", strtotime($ts) + 24),
                        "completion_time" => "24s",
                        "completion_seconds" => 24,
                    ],
                ],
                "search" => "",
                "searchType" => "all",
                "pagination" => [
                    "count" => 1,
                    "current" => 1,
                    "next" => 1,
                    "previous" => 1,
                ],
            ];

        case "header":
            return [];

        default:
            return [];
    }
}

function themeBuilderAssertPreviewDataContract(string $page, array $data): void
{
    $required = [
        "neworder" => [
            "categories",
            "serviceCategory",
            "data.service_features",
            "newsList",
            "neworderTerms",
        ],
        "orders" => ["orders", "ordersCount"],
        "tickets" => ["ticketList", "ticketCount"],
        "viewticket" => ["messageList"],
        "blog" => ["blogList"],
        "faq" => ["faqList"],
        "header" => ["user.auth", "site.site_name"],
        "services" => ["serviceCategory"],
        "completed-orders" => ["completedOrdersList", "totalOrders"],
    ];

    $paths = $required[$page] ?? [];
    foreach ($paths as $path) {
        $segments = explode(".", $path);
        $current = $data;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                throw new LogicException(
                    "Preview fixture missing {$page}:{$path}",
                );
            }
            $current = $current[$segment];
        }
    }
}
