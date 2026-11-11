<?php
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_pages.php";
require_once __DIR__ . "/theme_builder_base_nodes.php";
// Storefront sections call the URL checks in the validator (themeBuilderIsValidUrl).
require_once __DIR__ . "/theme_builder_validator.php";
require_once __DIR__ . "/theme_builder_html_sanitizer.php";

// Polyfill for PHP < 8.1
if (!function_exists("array_is_list")) {
    function array_is_list(array $array): bool
    {
        if ($array === []) {
            return true;
        }
        return array_keys($array) === range(0, count($array) - 1);
    }
}

/**
 * Recursively HTML-escape string values in builder component props.
 * Keys listed in $htmlSafeKeys are left untouched (they may contain
 * intentional markup from the builder's rich-text editor).
 */
if (!function_exists("escapeBuilderProps")) {
    function escapeBuilderProps(
        array $props,
        array $htmlSafeKeys = ["content", "html"],
    ): array {
        $escaped = [];
        foreach ($props as $key => $value) {
            if (is_string($value) && !in_array($key, $htmlSafeKeys, true)) {
                $escaped[$key] = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
            } elseif (is_array($value)) {
                $escaped[$key] = escapeBuilderProps($value, $htmlSafeKeys);
            } else {
                $escaped[$key] = $value;
            }
        }
        return $escaped;
    }
}

if (!function_exists("renderDashboardLayout")) {
    function renderDashboardLayout(
        $layoutJson,
        $twig = null,
        array $userData = [],
    ): string {
        $layout = is_array($layoutJson)
            ? $layoutJson
            : json_decode((string) $layoutJson, true);
        if (!is_array($layout)) {
            return "";
        }

        $componentsRaw = $layout["gjs-components"] ?? [];
        if (is_string($componentsRaw)) {
            $components = json_decode($componentsRaw, true);
        } else {
            $components = $componentsRaw;
        }

        if (!is_array($components)) {
            return "";
        }

        $html = renderBuilderChildren($components, $userData, $twig);
        if (trim($html) === "") {
            return "";
        }

        $css = trim((string) ($layout["gjs-css"] ?? ""));

        if ($css === "" && isset($layout["gjs-styles"])) {
            $css = renderBuilderCssFromRules($layout["gjs-styles"]);
        }

        $colorVars = $layout["bld-color-vars"] ?? [];
        $colorCss = renderBuilderColorVars($colorVars);
        $styleParts = array_filter([$colorCss, $css], static function ($value) {
            return trim((string) $value) !== "";
        });

        if ($styleParts) {
            $html =
                "<style data-builder-runtime-css>" .
                implode("\n", $styleParts) .
                "</style>" .
                $html;
        }

        return $html;
    }
}

if (!function_exists("renderBuilderChildren")) {
    function renderBuilderChildren(
        $components,
        array $userData,
        $twig = null,
        bool $strict = false,
    ): string {
        if (is_string($components)) {
            return renderBuilderCleanContent($components);
        }

        if (!is_array($components)) {
            return "";
        }

        $html = "";
        foreach ($components as $component) {
            $html .= renderBuilderComponent($component, $userData, $twig, $strict);
        }

        return $html;
    }
}

if (!function_exists("themeBuilderDynamicRenderIgnoredTypes")) {
    /**
     * Dynamic blocks whose template renders live data from the database. Their
     * saved child components are preview-only snapshots: the storefront
     * renderer ignores them (`children` is always empty), so the builder must
     * not serialize them either.
     *
     * @return list<string>
     */
    function themeBuilderDynamicRenderIgnoredTypes(): array
    {
        return [
            "recent-orders-table",
            "services-preview",
            "faq-accordion",
            "news-slider",
            "referral-widget",
            "ticket-summary-card",
            "api-key-card",
        ];
    }
}

if (!function_exists("renderBuilderComponent")) {
    function renderBuilderComponent(
        $component,
        array $userData,
        $twig = null,
        bool $strict = false,
    ): string {
        if (is_string($component)) {
            return renderBuilderCleanContent($component);
        }

        // Phase 5.5: a component with show_from / show_until (YYYY-MM-DD) renders
        // only inside that window. Plain date strings are compared, so no
        // timezone arithmetic is involved. Components without dates are unchanged.
        if (is_array($component) && is_array($component["props"] ?? null)) {
            $scheduleToday = date("Y-m-d");
            $scheduleFrom = (string) ($component["props"]["show_from"] ?? "");
            $scheduleUntil = (string) ($component["props"]["show_until"] ?? "");
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $scheduleFrom) === 1 && $scheduleToday < $scheduleFrom) {
                return "";
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $scheduleUntil) === 1 && $scheduleToday > $scheduleUntil) {
                return "";
            }
        }

        if (!is_array($component)) {
            return "";
        }

        $type = renderBuilderComponentType($component);
        $userObj = $userData["user"] ?? $userData;
        $isAuth = !empty($userObj["auth"]);
        if (!$isAuth) {
            $guestBlocked = [
                "balance-widget",
                "total-spent-card",
                "active-orders-card",
                "total-orders-card",
                "quick-order-form",
                "mass-order-textarea",
                "recent-orders-table",
                "referral-widget",
                "ticket-summary-card",
                "api-key-card",
            ];
            if (in_array($type, $guestBlocked, true)) {
                return "";
            }
        }

        $attrs = is_array($component["attributes"] ?? null)
            ? $component["attributes"]
            : [];
        $className = (string) ($attrs["class"] ?? "");
        if (
            strpos($className, "empty-canvas-placeholder") !== false ||
            strpos($className, "builder-action-overlay") !== false ||
            strpos($className, "builder-drag-handle") !== false
        ) {
            return "";
        }

        $children = renderBuilderChildren(
            $component["components"] ?? [],
            $userData,
            $twig,
            $strict,
        );
        $content = isset($component["content"])
            ? renderBuilderCleanContent((string) $component["content"])
            : "";
        $inlineStyle = renderBuilderStyle($component["style"] ?? "");

        $dynamicBlocks = [
            "quick-order-form",
            "mass-order-textarea",
            "template-neworder-form",
            "template-contact-section",
            "template-login-page",
            "template-signup-page",
            "template-orders-page",
            "template-api-page",
            "template-addfunds-page",
            "template-tickets-page",
            "template-affiliates-page",
            "template-child-panels-page",
            "template-dashboard-hero",
            "template-pricing-table",
            "recent-orders-table",
            "services-preview",
            "faq-accordion",
            "news-slider",
            "referral-widget",
            "ticket-summary-card",
            "api-key-card",
        ];

        if (in_array($type, $dynamicBlocks, true) && $twig !== null) {
            try {
                $templateFile =
                    "components/" . str_replace("-", "_", $type) . ".twig";
                // Fallback: if the Twig template doesn't exist, render as generic component
                if (!$twig->getLoader()->exists($templateFile)) {
                    return renderBuilderGenericComponent(
                        $component,
                        $children,
                        renderBuilderBoundContent(
                            $component,
                            $content,
                            $userData,
                        ),
                        $inlineStyle,
                    );
                }

                $recent_orders =
                    $userData["_recent_orders"] ?? ($userData["orders"] ?? []);
                $services =
                    $userData["_services"] ?? ($userData["services"] ?? []);
                $faqList =
                    $userData["_faq_items"] ?? ($userData["faqList"] ?? []);
                $newsList =
                    $userData["_news_items"] ?? ($userData["newsList"] ?? []);

                $props = is_array($component["props"] ?? null)
                    ? escapeBuilderProps($component["props"])
                    : [];
                $maxItems = max(1, min(50, (int) ($props["max_items"] ?? 8)));
                // Phase 5.1: an optional list of service numbers narrows the showcase.
                // Empty means every service, exactly as before.
                $chosenServiceIds = array_values(array_filter(
                    array_map("trim", explode(",", (string) ($props["service_ids"] ?? ""))),
                    "strlen",
                ));
                if ($chosenServiceIds !== []) {
                    $services = array_values(array_filter(
                        is_array($services) ? $services : [],
                        static function ($service) use ($chosenServiceIds): bool {
                            return is_array($service) &&
                                in_array((string) ($service["service_id"] ?? ""), $chosenServiceIds, true);
                        },
                    ));
                }

                $templateChildren = in_array(
                    $type,
                    themeBuilderDynamicRenderIgnoredTypes(),
                    true,
                )
                    ? ""
                    : $children;

                $renderedHtml = $twig->render(
                    $templateFile,
                    array_merge($userData, [
                        "styles" => ["inline" => $inlineStyle],
                        "children" => $templateChildren,
                        "recent_orders" => $recent_orders,
                        "services" => $services,
                        "faqList" => $faqList,
                        "newsList" => $newsList,
                        "props" => $props,
                        "max_items" => $maxItems,
                        "show_price" => filter_var(
                            $props["show_price"] ?? true,
                            FILTER_VALIDATE_BOOLEAN,
                        ),
                        "show_description" => filter_var(
                            $props["show_description"] ?? false,
                            FILTER_VALIDATE_BOOLEAN,
                        ),
                        "show_category" => filter_var(
                            $props["show_category"] ?? true,
                            FILTER_VALIDATE_BOOLEAN,
                        ),
                        "columns" => max(
                            1,
                            min(4, (int) ($props["columns"] ?? 3)),
                        ),
                        "display_style" => ($props["display_style"] ?? "cards") === "table" ? "table" : "cards",
                        "price_style" => in_array($props["price_style"] ?? "", ["starting-from", "plain"], true)
                            ? (string) $props["price_style"]
                            : "per-1000",
                    ]),
                );

                $attrs = is_array($component["attributes"] ?? null)
                    ? $component["attributes"]
                    : [];
                $tag = strtolower((string) ($component["tagName"] ?? "div"));
                if (!preg_match('/^[a-z][a-z0-9-]*$/', $tag)) {
                    $tag = "div";
                }
                $attrHtml = renderBuilderAttributes($attrs, $inlineStyle);
                return "<" .
                    $tag .
                    $attrHtml .
                    ">" .
                    $renderedHtml .
                    "</" .
                    $tag .
                    ">";
            } catch (Throwable $e) {
                error_log(
                    "[builder:component-render] {$type} failed: " .
                        $e->getMessage(),
                );
                if ($strict) {
                    throw $e;
                }
                return "";
            }
        }

        return renderBuilderGenericComponent(
            $component,
            $children,
            renderBuilderBoundContent($component, $content, $userData),
            $inlineStyle,
        );
    }
}

if (!function_exists("renderBuilderBoundContent")) {
    function renderBuilderBoundContent(
        array $component,
        string $fallback,
        array $userData,
    ): string {
        $attrs = is_array($component["attributes"] ?? null)
            ? $component["attributes"]
            : [];
        $binding = (string) ($attrs["data-bld-bind"] ?? "");

        $bindings = [
            "user.balance" => $userData["balance"] ?? 0,
            "user.currency" => $userData["currency"] ?? "",
            "user.total_spent" => $userData["total_spent"] ?? 0,
            "user.active_orders" => $userData["active_orders"] ?? 0,
            "user.total_orders" => $userData["total_orders"] ?? 0,
        ];

        if ($binding === "" || !array_key_exists($binding, $bindings)) {
            return $fallback;
        }

        return htmlspecialchars(
            (string) $bindings[$binding],
            ENT_QUOTES,
            "UTF-8",
        );
    }
}

if (!function_exists("renderBuilderGenericComponent")) {
    function renderBuilderGenericComponent(
        array $component,
        string $children,
        string $content,
        string $inlineStyle,
    ): string {
        $tag = strtolower((string) ($component["tagName"] ?? "div"));
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $tag)) {
            $tag = "div";
        }

        $attrs = is_array($component["attributes"] ?? null)
            ? $component["attributes"]
            : [];
        $attrHtml = renderBuilderAttributes($attrs, $inlineStyle);
        $voidTags = [
            "area",
            "base",
            "br",
            "col",
            "embed",
            "hr",
            "img",
            "input",
            "link",
            "meta",
            "param",
            "source",
            "track",
            "wbr",
        ];

        if (in_array($tag, $voidTags, true)) {
            return "<" . $tag . $attrHtml . ">";
        }

        return "<" .
            $tag .
            $attrHtml .
            ">" .
            $content .
            $children .
            "</" .
            $tag .
            ">";
    }
}

if (!function_exists("renderBuilderComponentType")) {
    function renderBuilderComponentType(array $component): string
    {
        $attrs = is_array($component["attributes"] ?? null)
            ? $component["attributes"]
            : [];
        $type =
            (string) ($component["type"] ??
                ($attrs["data-gjs-type"] ?? ($attrs["data-bld-type"] ?? "")));
        $type = strtolower(trim($type));
        return $type === "section" ? "bld-section" : $type;
    }
}

if (!function_exists("renderBuilderAttributes")) {
    function renderBuilderAttributes(array $attrs, string $inlineStyle): string
    {
        $html = "";

        // Skip all data-gjs-* attributes
        $skip = [
            "style" => true,
            "data-bld-loaded" => true,
            "data-bld-hydrated" => true,
            "data-gjs-type" => true,
            "data-gjs-id" => true,
            "data-gjs-highlightable" => true,
            "data-gjs-selectable" => true,
            "data-gjs-removable" => true,
            "data-gjs-draggable" => true,
            "data-gjs-droppable" => true,
            "data-gjs-copyable" => true,
            "data-bld-bind" => true,
            "data-bld-origin" => true,
            "data-bld-block-id" => true,
        ];

        foreach ($attrs as $name => $value) {
            $name = strtolower((string) $name);
            if ($name === "") {
                continue;
            }

            // Skip all data-gjs-* attributes
            if (isset($skip[$name]) || str_starts_with($name, "data-gjs-")) {
                continue;
            }

            // Reject event handlers
            if (str_starts_with($name, "on")) {
                continue;
            }

            // Reject dangerous attributes
            if ($name === "srcdoc" || $name === "formaction") {
                continue;
            }

            if (!preg_match('/^[a-z_:][a-z0-9_:.-]*$/', $name)) {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                continue;
            }

            // Validate URL attributes
            $urlAttrs = ["href", "src", "action", "poster", "xlink:href"];
            if (in_array($name, $urlAttrs, true)) {
                if (!themeBuilderIsValidUrl((string) $value)) {
                    continue;
                }
            }

            $html .=
                " " .
                $name .
                '="' .
                htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8") .
                '"';
        }

        if ($inlineStyle !== "") {
            $html .=
                ' style="' .
                htmlspecialchars($inlineStyle, ENT_QUOTES, "UTF-8") .
                '"';
        }

        return $html;
    }
}

if (!function_exists("renderBuilderStyle")) {
    function renderBuilderStyle($style): string
    {
        if (is_string($style)) {
            return trim($style);
        }

        if (!is_array($style)) {
            return "";
        }

        $parts = [];
        foreach ($style as $property => $value) {
            $property = strtolower(trim((string) $property));
            if ($property === "" || !preg_match('/^[a-z-]+$/', $property)) {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $parts[] = $property . ": " . trim((string) $value);
        }

        return implode("; ", $parts);
    }
}

if (!function_exists("renderBuilderSelector")) {
    function renderBuilderSelector($selector): string
    {
        if (is_string($selector)) {
            $trimmed = trim($selector);
            // Only allow class selectors matching the stable pattern
            if (preg_match('/^\.bld-i-bld-[a-z0-9-]{8,64}$/', $trimmed)) {
                return $trimmed;
            }
            return "";
        }
        if (!is_array($selector) || !isset($selector["name"])) {
            return "";
        }

        $name = trim((string) $selector["name"]);
        if ($name === "") {
            return "";
        }

        $type = (int) ($selector["type"] ?? 1);

        // Only accept class selectors (type 1) matching the stable pattern
        if ($type === 1) {
            $className = ltrim($name, ".");
            if (preg_match('/^bld-i-bld-[a-z0-9-]{8,64}$/', $className)) {
                return "." . $className;
            }
        }

        // Reject ID (type 2), tag (type 3), and other selectors
        return "";
    }
}

if (!function_exists("renderBuilderCssState")) {
    function renderBuilderCssState(string $state): string
    {
        $state = strtolower(trim($state));
        return in_array($state, ["hover", "focus", "active", "visited"], true)
            ? ":" . $state
            : "";
    }
}

if (!function_exists("renderBuilderCssFromRules")) {
    function renderBuilderCssFromRules($rules, string $scope = ""): string
    {
        if (is_string($rules)) {
            $trimmed = trim($rules);
            if ($trimmed === "") {
                return "";
            }
            $decoded = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                return "";
            }
            $rules = $decoded;
        }

        if (!is_array($rules)) {
            return "";
        }

        $css = [];
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $selectorParts = [];
            foreach ($rule["selectors"] ?? [] as $selector) {
                $rendered = renderBuilderSelector($selector);
                if ($rendered !== "") {
                    $selectorParts[] = $rendered;
                }
            }

            $stateSuffix = renderBuilderCssState(
                (string) ($rule["state"] ?? ""),
            );
            $selectorParts = array_map(static function (string $selector) use (
                $scope,
                $stateSuffix,
            ): string {
                $selector = $selector . $stateSuffix;
                return $scope !== "" ? $scope . " " . $selector : $selector;
            }, $selectorParts);

            $selectorText = implode(
                ", ",
                array_values(array_unique($selectorParts)),
            );
            $style = renderBuilderStyle($rule["style"] ?? []);
            if ($selectorText === "" || $style === "") {
                continue;
            }

            $ruleCss = $selectorText . " {" . $style . "}";
            $atRuleType = strtolower((string) ($rule["atRuleType"] ?? ""));
            $mediaText = trim((string) ($rule["mediaText"] ?? ""));

            if (
                $atRuleType === "media" &&
                preg_match('/^[^{};]{1,200}$/', $mediaText)
            ) {
                $ruleCss = "@media " . $mediaText . " {" . $ruleCss . "}";
            }

            $css[] = $ruleCss;
        }

        return implode("\n", $css);
    }
}

if (!function_exists("renderBuilderColorVars")) {
    function renderBuilderColorVars($vars, string $scope = ":root"): string
    {
        if (!is_array($vars) || !$vars) {
            return "";
        }

        $allowed = [
            "--smm-primary" => true,
            "--smm-secondary" => true,
            "--smm-accent" => true,
            "--smm-surface" => true,
            "--smm-text" => true,
            "--smm-bg" => true,
            "--smm-border" => true,
        ];

        $themeMap = [
            "--smm-primary" => [
                "--highlight",
                "--accent-color",
                "--primary-color",
                "--blog-primary",
                "--orders-accent",
                "--ticket-primary",
                "--reset-primary",
                "--nh-primary",
                "--footer-primary",
                "--accent",
            ],
            "--smm-secondary" => [
                "--secondary-bg",
                "--reset-secondary",
                "--ticket-secondary",
            ],
            "--smm-accent" => [
                "--success-color",
                "--action-color",
                "--success",
            ],
            "--smm-surface" => [
                "--card-bg",
                "--component-bg",
                "--card-bg-color",
                "--surface-bg",
                "--blog-surface",
                "--orders-card-bg",
                "--reset-surface",
                "--card",
            ],
            "--smm-bg" => ["--primary-bg", "--body-bg", "--blog-bg"],
            "--smm-text" => [
                "--text-primary",
                "--body-color",
                "--text-color",
                "--blog-text-primary",
                "--ticket-text-primary",
                "--reset-text-primary",
                "--nh-text",
                "--fg",
            ],
            "--smm-border" => [
                "--border-color",
                "--divider-color",
                "--border-light",
                "--blog-border",
                "--orders-border",
                "--orders-card-border",
                "--ticket-border",
                "--reset-border",
                "--nh-border",
                "--sidebar-border",
            ],
        ];

        $parts = [];

        foreach ($vars as $name => $value) {
            $name = trim((string) $name);
            $value = trim((string) $value);
            if (!isset($allowed[$name])) {
                continue;
            }
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                continue;
            }
            $parts[] = $name . ": " . $value . " !important;";
            if (isset($themeMap[$name])) {
                foreach ($themeMap[$name] as $themeVar) {
                    $parts[] = $themeVar . ": " . $value . " !important;";
                }
            }
        }

        if (!$parts) {
            return "";
        }

        return $scope . " {" . implode(" ", $parts) . "}";
    }
}

if (!function_exists("renderBuilderCleanContent")) {
    function renderBuilderCleanContent(string $content): string
    {
        try {
            $html = themeBuilderSanitizeCustomHtmlFragment($content);

            // Defense-in-depth for layouts published before the sanitizer
            // fix: strip stray control bytes and neutralize active URL schemes
            // even if a stored fragment already contains a serialized
            // javascript: href.
            $html = preg_replace('/[\x00-\x1F\x7F]/', '', $html);
            $html = preg_replace(
                '/(\s(?:href|src|action|formaction|poster|xlink:href)\s*=\s*)(["\']?)\s*(?:javascript|vbscript|data):[^"\'\s>]*/i',
                '$1$2#',
                $html
            );

            return $html;
        } catch (Throwable $error) {
            error_log("[builder:content-sanitize] " . $error->getMessage());
            return "";
        }
    }
}

if (!function_exists("renderBuilderSectionFragments")) {
    function renderBuilderSectionFragments(
        array $layout,
        array $userData = [],
        $twig = null,
        bool $strict = false,
    ): array {
        $result = [];
        $sections = $layout["sections"] ?? [];

        if (!is_array($sections)) {
            return $result;
        }

        $pageSlug = preg_replace(
            "/[^a-z0-9_-]/",
            "",
            strtolower((string) ($layout["bld-page"] ?? "page")),
        );
        $allowedSections = themeBuilderSectionsForPage($pageSlug);

        foreach ($sections as $sectionKey => $sectionData) {
            if (!array_key_exists((string) $sectionKey, $allowedSections)) {
                continue;
            }
            if (!is_array($sectionData)) {
                continue;
            }

            $result[$sectionKey] = ["before" => "", "after" => ""];

            try {
                $beforeComponents = $sectionData["before"] ?? [];
                $afterComponents =
                    $sectionData["after"] ?? ($sectionData["components"] ?? []);

                $renderSlot = static function (
                    array $components,
                    string $slot,
                ) use ($userData, $twig, $pageSlug, $sectionKey, $strict): string {
                    $slotHtml = renderBuilderChildren(
                        $components,
                        $userData,
                        $twig,
                        $strict,
                    );
                    if (trim($slotHtml) === "") {
                        return "";
                    }

                    return '<div class="bld-runtime-fragment" data-bld-page="' .
                        htmlspecialchars($pageSlug, ENT_QUOTES, "UTF-8") .
                        '" data-bld-section="' .
                        htmlspecialchars(
                            (string) $sectionKey,
                            ENT_QUOTES,
                            "UTF-8",
                        ) .
                        '" data-bld-slot="' .
                        htmlspecialchars($slot, ENT_QUOTES, "UTF-8") .
                        '">' .
                        $slotHtml .
                        "</div>";
                };

                $result[$sectionKey]["before"] = $renderSlot(
                    $beforeComponents,
                    "before",
                );
                $result[$sectionKey]["after"] = $renderSlot(
                    $afterComponents,
                    "after",
                );
            } catch (Throwable $error) {
                if ($strict) {
                    throw new RuntimeException(
                        "Section {$sectionKey} failed to render.",
                        0,
                        $error,
                    );
                }

                $result[$sectionKey] = ["before" => "", "after" => ""];
                error_log(
                    "[builder:section-render] {$pageSlug}/{$sectionKey}: " .
                        $error->getMessage(),
                );
            }
        }

        return $result;
    }
}

if (!function_exists("renderBuilderNodeOverrides")) {
    function renderBuilderNodeOverrides(array $layout): array
    {
        $page = themeBuilderNormalizePageSlug(
            $layout["bld-page"] ?? "dashboard",
        );
        $overrides = $layout["base-overrides"] ?? [];
        $result = [];

        if (!is_array($overrides) || array_is_list($overrides)) {
            return [];
        }

        foreach ($overrides as $section => $nodes) {
            if (!is_array($nodes) || array_is_list($nodes)) {
                continue;
            }

            foreach ($nodes as $nodeId => $override) {
                if (!is_string($nodeId)) {
                    continue;
                }
                $definition = themeBuilderFindBaseNode(
                    $page,
                    (string) $section,
                    (string) $nodeId,
                );
                if ($definition === null || !is_array($override)) {
                    continue;
                }

                $node = [];
                if (
                    themeBuilderBaseNodeAllowsContent(
                        $page,
                        (string) $section,
                        (string) $nodeId,
                    ) &&
                    is_string($override["content"] ?? null)
                ) {
                    // Leave escaping to Twig's autoescaping (the validator
                    // already forbids HTML/Twig markup in override content);
                    // escaping here too would double-encode "&" and quotes.
                    $node["content"] = (string) $override["content"];
                }

                $allowedAttributes = themeBuilderAllowedBaseAttributes(
                    $page,
                    (string) $section,
                    (string) $nodeId,
                );
                $attributes = $override["attributes"] ?? [];
                if (is_array($attributes)) {
                    foreach ($allowedAttributes as $name) {
                        if (is_string($attributes[$name] ?? null)) {
                            // Twig autoescaping handles the output; attribute
                            // values were validated on save.
                            $node["attributes"][$name] =
                                (string) $attributes[$name];
                        }
                    }
                }

                if ($node !== []) {
                    $result[(string) $nodeId] = $node;
                }
            }
        }

        return $result;
    }
}

if (!function_exists("renderBuilderBaseOverrideCss")) {
    function renderBuilderBaseOverrideCss(array $layout): string
    {
        $page = themeBuilderNormalizePageSlug(
            $layout["bld-page"] ?? "dashboard",
        );
        $overrides = $layout["base-overrides"] ?? [];
        if (!is_array($overrides)) {
            return "";
        }

        $css = [];
        foreach ($overrides as $section => $nodes) {
            if (!is_array($nodes)) {
                continue;
            }

            foreach ($nodes as $nodeId => $override) {
                $definition = themeBuilderFindBaseNode(
                    $page,
                    (string) $section,
                    (string) $nodeId,
                );
                if ($definition === null || !is_array($override)) {
                    continue;
                }

                $allowed = themeBuilderAllowedBaseStyleProperties(
                    $page,
                    (string) $section,
                    (string) $nodeId,
                );
                $styles = is_array($override["styles"] ?? null)
                    ? $override["styles"]
                    : [];
                $safeStyles = [];

                foreach ($styles as $property => $value) {
                    if (in_array($property, $allowed, true)) {
                        $safeStyles[$property] = $value;
                    }
                }

                $declarations = renderBuilderStyle($safeStyles);
                if ($declarations !== "") {
                    $css[] =
                        $definition["runtime_selector"] .
                        "{" .
                        $declarations .
                        "}";
                }
            }
        }

        return implode("\n", $css);
    }
}

if (!function_exists("themeBuilderHexToRgba")) {
    function themeBuilderHexToRgba(string $hex, float $alpha): string
    {
        $hex = ltrim($hex, "#");
        if (strlen($hex) !== 6) {
            $hex = "000000";
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $alpha = max(0.0, min(1.0, $alpha));
        return "rgba({$r},{$g},{$b}," . rtrim(rtrim(sprintf("%.3f", $alpha), "0"), ".") . ")";
    }
}

if (!function_exists("themeBuilderSanitizeSectionStyles")) {
    function themeBuilderSanitizeSectionStyles($raw): array
    {
        if (!is_array($raw) || array_is_list($raw)) {
            return [];
        }

        $out = [];

        $bgType = $raw["bgType"] ?? null;
        if (in_array($bgType, ["color", "image"], true)) {
            $out["bgType"] = $bgType;
        }

        if (
            isset($raw["bgColor"]) &&
            is_string($raw["bgColor"]) &&
            preg_match('/^#[0-9a-fA-F]{6}$/', $raw["bgColor"])
        ) {
            $out["bgColor"] = strtolower($raw["bgColor"]);
        }

        if (isset($raw["bgImage"]) && is_string($raw["bgImage"])) {
            $url = trim($raw["bgImage"]);
            if ($url === "") {
                $out["bgImage"] = "";
            } elseif (
                strlen($url) <= 2048 &&
                !preg_match('/[\s"\'()<>\\\\]/', $url) &&
                preg_match('~^(https?://|/)~i', $url)
            ) {
                $out["bgImage"] = $url;
            }
        }

        if (
            isset($raw["bgSize"]) &&
            in_array($raw["bgSize"], ["cover", "contain", "auto"], true)
        ) {
            $out["bgSize"] = $raw["bgSize"];
        }

        foreach (["bgFocusX", "bgFocusY", "overlayOpacity"] as $intKey) {
            if (isset($raw[$intKey]) && is_numeric($raw[$intKey])) {
                $out[$intKey] = max(
                    0,
                    min(100, (int) round((float) $raw[$intKey])),
                );
            }
        }

        foreach (["padTop", "padBottom"] as $padKey) {
            if (isset($raw[$padKey]) && is_numeric($raw[$padKey])) {
                $out[$padKey] = max(
                    0,
                    min(200, (int) round((float) $raw[$padKey])),
                );
            }
        }

        if (
            isset($raw["overlayColor"]) &&
            is_string($raw["overlayColor"]) &&
            preg_match('/^#[0-9a-fA-F]{6}$/', $raw["overlayColor"])
        ) {
            $out["overlayColor"] = strtolower($raw["overlayColor"]);
        }

        foreach (["bgRepeat", "parallax", "fullWidth", "fullScreen"] as $boolKey) {
            if (array_key_exists($boolKey, $raw)) {
                $out[$boolKey] = (bool) $raw[$boolKey];
            }
        }

        return $out;
    }
}

if (!function_exists("themeBuilderSectionStyleDeclarations")) {
    function themeBuilderSectionStyleDeclarations(array $styles): array
    {
        $styles = themeBuilderSanitizeSectionStyles($styles);
        $declarations = [];

        $bgColor = $styles["bgColor"] ?? "";
        if ($bgColor !== "") {
            $declarations[] = "background-color:" . $bgColor;
        }

        $bgType = $styles["bgType"] ?? "color";
        $bgImage = $styles["bgImage"] ?? "";
        if ($bgType === "image" && $bgImage !== "") {
            $escaped = str_replace(
                ['"', "'"],
                ["%22", "%27"],
                $bgImage,
            );
            $image = 'url("' . $escaped . '")';
            $opacity = (int) ($styles["overlayOpacity"] ?? 0);
            if ($opacity > 0) {
                $overlay = themeBuilderHexToRgba(
                    $styles["overlayColor"] ?? "#000000",
                    $opacity / 100,
                );
                $declarations[] =
                    "background-image:linear-gradient(" .
                    $overlay .
                    "," .
                    $overlay .
                    ")," .
                    $image;
            } else {
                $declarations[] = "background-image:" . $image;
            }
            $declarations[] =
                "background-size:" . ($styles["bgSize"] ?? "cover");
            $declarations[] =
                "background-repeat:" .
                (!empty($styles["bgRepeat"]) ? "repeat" : "no-repeat");
            $declarations[] =
                "background-position:" .
                (int) ($styles["bgFocusX"] ?? 50) .
                "% " .
                (int) ($styles["bgFocusY"] ?? 50) .
                "%";
            if (!empty($styles["parallax"])) {
                $declarations[] = "background-attachment:fixed";
            }
        }

        if (!empty($styles["fullScreen"])) {
            $declarations[] = "min-height:100vh";
        }

        $padTop = (int) ($styles["padTop"] ?? 0);
        if ($padTop > 0) {
            $declarations[] = "padding-top:" . $padTop . "px";
        }
        $padBottom = (int) ($styles["padBottom"] ?? 0);
        if ($padBottom > 0) {
            $declarations[] = "padding-bottom:" . $padBottom . "px";
        }

        return $declarations;
    }
}

if (!function_exists("renderBuilderSectionCss")) {
    function renderBuilderSectionCss(array $layout): string
    {
        $sections = $layout["sections"] ?? [];
        if (!is_array($sections) || array_is_list($sections)) {
            return "";
        }

        $css = [];
        foreach ($sections as $sectionKey => $sectionData) {
            if (
                !is_string($sectionKey) ||
                !preg_match('/^[a-z0-9_-]+$/', $sectionKey) ||
                !is_array($sectionData)
            ) {
                continue;
            }
            $styles = $sectionData["styles"] ?? null;
            if (!is_array($styles)) {
                continue;
            }

            $selector = '[data-bld-key="' . $sectionKey . '"]';
            $declarations = themeBuilderSectionStyleDeclarations($styles);
            if ($declarations !== []) {
                $css[] =
                    $selector . "{" . implode(";", $declarations) . "}";
            }
            if (!empty($styles["fullWidth"])) {
                $css[] =
                    $selector .
                    " .container," .
                    $selector .
                    " .container-fluid{max-width:100%!important;width:100%!important;}";
            }
        }

        return implode("\n", $css);
    }
}

if (!function_exists("renderBuilderLayoutCss")) {
    function renderBuilderLayoutCss(array $layout): string
    {
        $page = themeBuilderNormalizePageSlug(
            $layout["bld-page"] ?? "dashboard",
        );
        $customScope = '.bld-runtime-fragment[data-bld-page="' . $page . '"]';

        $guardCss =
            $customScope .
            "{min-width:0;max-width:100%;overflow-x:auto;overflow-wrap:anywhere;}" .
            $customScope .
            " *{box-sizing:border-box;}" .
            $customScope .
            " img," .
            $customScope .
            " video," .
            $customScope .
            " svg{max-width:100%;height:auto;}";

        $visibilityCss =
            "@media (min-width:1025px){" .
            $customScope .
            " .bld-hide-desktop{display:none!important;}}" .
            "@media (min-width:769px) and (max-width:1024px){" .
            $customScope .
            " .bld-hide-tablet{display:none!important;}}" .
            "@media (max-width:768px){" .
            $customScope .
            " .bld-hide-mobile{display:none!important;}}";

        return trim(
            implode(
                "\n",
                array_filter([
                    $guardCss,
                    $visibilityCss,
                    renderBuilderCssFromRules(
                        $layout["gjs-styles"] ?? [],
                        $customScope,
                    ),
                    renderBuilderBaseOverrideCss($layout),
                    renderBuilderSectionCss($layout),
                ]),
            ),
        );
    }
}

if (!function_exists("renderBuilderThemeColorCss")) {
    function renderBuilderThemeColorCss(array $vars): string
    {
        return renderBuilderColorVars($vars, ":root");
    }
}

if (!function_exists("renderBuilderThemeStyleExtras")) {
    // Font pairing + button style chosen in the Brand drawer. The settings blob
    // stores plain tokens (font_pairing / button_style); this function turns
    // them into the CSS that both the live site (index.php) and the builder
    // canvas mirror applies.
    function renderBuilderThemeStyleExtras($settings): string
    {
        if (!is_array($settings)) {
            return "";
        }

        $fontPairings = [
            "modern" => 'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
            "elegant" => 'Georgia, "Times New Roman", serif',
            "friendly" => '"Segoe UI", Verdana, Geneva, sans-serif',
            "classic" => '"Courier New", Courier, monospace',
        ];
        $buttonRadii = ["square" => "0px", "rounded" => "8px", "pill" => "999px"];

        $css = [];

        $pairing = isset($settings["font_pairing"])
            ? (string) $settings["font_pairing"]
            : "";
        if ($pairing !== "" && isset($fontPairings[$pairing])) {
            $stack = $fontPairings[$pairing];
            $css[] =
                ":root { --font-body-family: " . $stack . "; --font-heading-family: " . $stack . "; }";
            // Elements that set font-family inline (many theme menus do) are
            // also included so the choice really applies site-wide.
            $css[] =
                'body, p, span, a, li, td, th, label, input, select, textarea, button, .btn, [style*="font-family"] { font-family: var(--font-body-family) !important; }';
            $css[] =
                "h1, h2, h3, h4, h5, h6 { font-family: var(--font-heading-family) !important; }";
        }

        $buttonStyle = isset($settings["button_style"])
            ? (string) $settings["button_style"]
            : "";
        if ($buttonStyle !== "" && isset($buttonRadii[$buttonStyle])) {
            $radius = $buttonRadii[$buttonStyle];
            $css[] =
                '.btn, a.btn, button.btn, input[type="submit"], button[type="submit"] { border-radius: ' .
                $radius .
                " !important; }";
        }

        return implode("\n", $css);
    }
}
