<?php
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_pages.php";
require_once __DIR__ . "/theme_builder_blocks.php";
require_once __DIR__ . "/theme_builder_base_nodes.php";
require_once __DIR__ . "/theme_builder_html_sanitizer.php";

if (!function_exists("array_is_list")) {
    function array_is_list(array $array): bool
    {
        if ($array === []) {
            return true;
        }
        return array_keys($array) === range(0, count($array) - 1);
    }
}

if (!function_exists("themeBuilderValidateLayout")) {
    function themeBuilderValidateLayout(
        array $layout,
        string $theme,
        string $page,
    ): array {
        $normPage = themeBuilderNormalizePageSlug($page);
        $state = [
            "errors" => [],
            "warnings" => [],
            "component_count" => 0,
            "page" => $normPage,
            "allowed_types" => themeBuilderAllowedBlockTypes($normPage),
            // One shared instance-ID map across every before/after slot and
            // nested child (Step 33).
            "seen_instances" => [],
        ];

        $schemaVer = isset($layout["bld-schema-version"])
            ? (int) $layout["bld-schema-version"]
            : 0;
        $mode = $layout["bld-mode"] ?? "";
        $layoutTheme = $layout["bld-theme"] ?? "";
        $layoutPage = isset($layout["bld-page"])
            ? themeBuilderNormalizePageSlug($layout["bld-page"])
            : "";

        // Exact V7 layout identity validation
        if ($schemaVer !== 7) {
            $state["errors"][] = [
                "code" => "SCHEMA_MISMATCH",
                "path" => "bld-schema-version",
                "message" => "Schema version '{$schemaVer}' is not 7.",
            ];
        }

        if ($mode !== "section-slots-with-node-overrides-v2") {
            $state["errors"][] = [
                "code" => "MODE_MISMATCH",
                "path" => "bld-mode",
                "message" => "Builder mode '{$mode}' is not section-slots-with-node-overrides-v2.",
            ];
        }

        if ($layoutTheme !== $theme) {
            $state["errors"][] = [
                "code" => "THEME_MISMATCH",
                "path" => "bld-theme",
                "message" => "Theme '{$layoutTheme}' does not match active theme '{$theme}'.",
            ];
        }

        if ($layoutPage !== $normPage) {
            $state["errors"][] = [
                "code" => "PAGE_MISMATCH",
                "path" => "bld-page",
                "message" => "Page slug '{$layoutPage}' does not match page '{$normPage}'.",
            ];
        }

        if (!isset($layout["sections"]) || !is_array($layout["sections"])) {
            $state["errors"][] = [
                "code" => "SECTIONS_INVALID",
                "path" => "sections",
                "message" => "Layout must contain a 'sections' array.",
            ];
        } else {
            $allowedSections = themeBuilderSectionsForPage($page);
            foreach ($layout["sections"] as $sectionKey => $sectionData) {
                if (!array_key_exists((string) $sectionKey, $allowedSections)) {
                    $state["errors"][] = [
                        "code" => "SECTION_NOT_ALLOWED",
                        "path" => "sections." . $sectionKey,
                        "message" => "Section key '{$sectionKey}' is not registered for page '{$page}'.",
                    ];
                    continue;
                }
                if (!is_array($sectionData)) {
                    $state["errors"][] = [
                        "code" => "SECTION_INVALID",
                        "path" => "sections." . $sectionKey,
                        "message" => "Section data must be an array.",
                    ];
                    continue;
                }
                $before = $sectionData["before"] ?? null;
                $after = $sectionData["after"] ?? null;

                if (!is_array($before) || !array_is_list($before)) {
                    $state["errors"][] = [
                        "code" => "SECTION_SLOT_INVALID",
                        "path" => "sections." . $sectionKey . ".before",
                        "message" =>
                            "Section before slot must be a component list.",
                    ];
                }

                if (!is_array($after) || !array_is_list($after)) {
                    $state["errors"][] = [
                        "code" => "SECTION_SLOT_INVALID",
                        "path" => "sections." . $sectionKey . ".after",
                        "message" =>
                            "Section after slot must be a component list.",
                    ];
                }

                if (is_array($before) && array_is_list($before)) {
                    themeBuilderValidateComponents(
                        $before,
                        "sections." . $sectionKey . ".before",
                        1,
                        $state,
                    );
                }

                if (is_array($after) && array_is_list($after)) {
                    themeBuilderValidateComponents(
                        $after,
                        "sections." . $sectionKey . ".after",
                        1,
                        $state,
                    );
                }
            }
        }

        // Require gjs-styles to be an array.
        if (!isset($layout["gjs-styles"]) || !is_array($layout["gjs-styles"])) {
            $state["errors"][] = [
                "code" => "STYLES_INVALID",
                "path" => "gjs-styles",
                "message" => "gjs-styles must be an array.",
            ];
        } else {
            foreach ($layout["gjs-styles"] as $index => $rule) {
                if (!is_array($rule)) {
                    $state["errors"][] = [
                        "code" => "STYLE_RULE_INVALID",
                        "path" => "gjs-styles." . $index,
                        "message" => "Style rule must be an array.",
                    ];
                    continue;
                }
                $selectors = $rule["selectors"] ?? [];
                if (!is_array($selectors)) {
                    $state["errors"][] = [
                        "code" => "STYLE_RULE_INVALID",
                        "path" => "gjs-styles." . $index . ".selectors",
                        "message" => "Selectors must be an array.",
                    ];
                } else {
                    // V7 CSS selector contract: exactly one class selector matching bld-i-bld- pattern
                    if (count($selectors) !== 1) {
                        $state["errors"][] = [
                            "code" => "CSS_SELECTOR_INVALID",
                            "path" => "gjs-styles." . $index . ".selectors",
                            "message" =>
                                "CSS rules must target exactly one stable builder instance class.",
                        ];
                    } else {
                        $sel = $selectors[0];
                        $selName = ltrim((string) ($sel["name"] ?? ""), ".");
                        $selType = (int) ($sel["type"] ?? 1);

                        if (
                            $selType !== 1 ||
                            !preg_match(
                                '/^bld-i-bld-[a-z0-9-]{8,64}$/',
                                $selName,
                            )
                        ) {
                            $state["errors"][] = [
                                "code" => "CSS_SELECTOR_INVALID",
                                "path" =>
                                    "gjs-styles." . $index . ".selectors.0",
                                "message" =>
                                    "CSS selectors must target one stable builder instance class.",
                            ];
                        }
                    }
                }

                // Limit CSS rules and declarations
                if (count($layout["gjs-styles"]) > 500) {
                    $state["errors"][] = [
                        "code" => "CSS_RULE_LIMIT",
                        "path" => "gjs-styles",
                        "message" => "At most 500 CSS rules are allowed.",
                    ];
                }

                $ruleStyle = $rule["style"] ?? [];
                if (is_array($ruleStyle) && count($ruleStyle) > 100) {
                    $state["errors"][] = [
                        "code" => "CSS_DECLARATION_LIMIT",
                        "path" => "gjs-styles." . $index . ".style",
                        "message" =>
                            "At most 100 declarations per CSS rule are allowed.",
                    ];
                }

                $stateName = strtolower(trim((string) ($rule["state"] ?? "")));
                if (
                    !in_array(
                        $stateName,
                        ["", "hover", "focus", "active", "visited"],
                        true,
                    )
                ) {
                    $state["errors"][] = [
                        "code" => "STYLE_STATE_INVALID",
                        "path" => "gjs-styles." . $index . ".state",
                        "message" => "CSS state is not allowed.",
                    ];
                }

                $atRuleType = strtolower(
                    trim((string) ($rule["atRuleType"] ?? "")),
                );
                $mediaText = trim((string) ($rule["mediaText"] ?? ""));
                if (!in_array($atRuleType, ["", "media"], true)) {
                    $state["errors"][] = [
                        "code" => "AT_RULE_INVALID",
                        "path" => "gjs-styles." . $index . ".atRuleType",
                        "message" => "Only media at-rules are allowed.",
                    ];
                }
                if (
                    $atRuleType === "media" &&
                    !preg_match('/^\(max-width:\s*(375|768)px\)$/', $mediaText)
                ) {
                    $state["errors"][] = [
                        "code" => "MEDIA_QUERY_INVALID",
                        "path" => "gjs-styles." . $index . ".mediaText",
                        "message" => "Media query must target 375px or 768px.",
                    ];
                }

                $ruleStyle = $rule["style"] ?? [];
                themeBuilderValidateStyle(
                    $ruleStyle,
                    "gjs-styles." . $index . ".style",
                    $state,
                );
            }
        }

        // Validate base-overrides
        $baseOverrides = $layout["base-overrides"] ?? [];
        themeBuilderValidateBaseOverrides($baseOverrides, $normPage, $state);

        // Require bld-color-vars to be an array
        $colorVars = $layout["bld-color-vars"] ?? [];
        if (!is_array($colorVars)) {
            $state["errors"][] = [
                "code" => "COLOR_VARS_INVALID",
                "path" => "bld-color-vars",
                "message" => "bld-color-vars must be an array.",
            ];
        } else {
            $allowedColors = [
                "--smm-primary",
                "--smm-secondary",
                "--smm-accent",
                "--smm-surface",
                "--smm-text",
                "--smm-bg",
                "--smm-border",
            ];
            foreach ($colorVars as $name => $value) {
                if (!in_array($name, $allowedColors, true)) {
                    $state["errors"][] = [
                        "code" => "COLOR_VAR_NOT_ALLOWED",
                        "path" => "bld-color-vars." . $name,
                        "message" => "Color variable '{$name}' is not allowed.",
                    ];
                }
                if (
                    !is_string($value) ||
                    !preg_match('/^#[0-9a-fA-F]{6}$/', $value)
                ) {
                    $state["errors"][] = [
                        "code" => "COLOR_VALUE_INVALID",
                        "path" => "bld-color-vars." . $name,
                        "message" => "Color value '{$value}' must be a hex color like #ffffff.",
                    ];
                }
            }
        }

        return [
            "valid" => empty($state["errors"]),
            "errors" => $state["errors"],
            "warnings" => $state["warnings"],
            "component_count" => $state["component_count"],
        ];
    }
}

if (!function_exists("themeBuilderValidateComponents")) {
    function themeBuilderValidateComponents(
        array $components,
        string $path,
        int $depth,
        array &$state,
    ): void {
        if ($depth > 20) {
            $state["errors"][] = [
                "code" => "DEPTH_LIMIT",
                "path" => $path,
                "message" =>
                    "Layout depth exceeds the maximum allowed limit of 20 levels.",
            ];
            return;
        }

        foreach ($components as $index => $component) {
            $componentPath = $path . "." . $index;
            if (!is_array($component)) {
                $state["errors"][] = [
                    "code" => "COMPONENT_TYPE",
                    "path" => $componentPath,
                    "message" => "Component is not a valid array.",
                ];
                continue;
            }

            $state["component_count"]++;
            if ($state["component_count"] > 250) {
                $state["errors"][] = [
                    "code" => "COMPONENT_LIMIT",
                    "path" => $componentPath,
                    "message" =>
                        "Layout exceeds maximum component count limit of 250 items.",
                ];
                return;
            }

            // type check
            $type = "";
            if (isset($component["type"])) {
                $type = trim((string) $component["type"]);
            } elseif (isset($component["attributes"]["data-gjs-type"])) {
                $type = trim(
                    (string) $component["attributes"]["data-gjs-type"],
                );
            } elseif (isset($component["attributes"]["data-bld-type"])) {
                $type = trim(
                    (string) $component["attributes"]["data-bld-type"],
                );
            }
            $type = strtolower($type);

            if ($type === "section") {
                $type = "bld-section";
            }
            if (!in_array($type, $state["allowed_types"], true)) {
                $state["errors"][] = [
                    "code" => "BLOCK_NOT_ALLOWED",
                    "path" => $componentPath,
                    "message" => "Component type '{$type}' is not allowed on this page.",
                ];
            }

            // Check for smm-custom-html opaque content
            $isCustomHtml = $type === "smm-custom-html";

            if ($isCustomHtml) {
                // Custom HTML must have no children and use content string
                $children = $component["components"] ?? [];
                if (is_array($children) && count($children) > 0) {
                    $state["errors"][] = [
                        "code" => "CUSTOM_HTML_CHILDREN",
                        "path" => $componentPath . ".components",
                        "message" =>
                            "Custom HTML component must not contain parsed child components.",
                    ];
                }
                $content = (string) ($component["content"] ?? "");
                if (strlen($content) > 50000) {
                    $state["errors"][] = [
                        "code" => "CUSTOM_HTML_SIZE",
                        "path" => $componentPath . ".content",
                        "message" => "Custom HTML content exceeds 50000 bytes.",
                    ];
                }
                $audit = themeBuilderAuditCustomHtmlFragment($content);
                foreach ($audit["violations"] as $violation) {
                    $state["errors"][] = [
                        "code" => $violation["code"] ?? "HTML_UNSAFE",
                        "path" => $componentPath . ".content",
                        "message" =>
                            $violation["message"] ??
                            "Custom HTML contains unsafe markup.",
                    ];
                }
                // Skip recursive validation for custom HTML
                continue;
            }

            // tag check
            $tag = strtolower(trim((string) ($component["tagName"] ?? "div")));
            if (!preg_match('/^[a-z][a-z0-9-]*$/', $tag)) {
                $state["errors"][] = [
                    "code" => "TAG_NOT_ALLOWED",
                    "path" => $componentPath,
                    "message" => "HTML tag '{$tag}' has invalid format.",
                ];
            }
            $forbiddenTags = [
                "script",
                "style",
                "link",
                "meta",
                "base",
                "iframe",
                "object",
                "embed",
                "applet",
            ];
            if (in_array($tag, $forbiddenTags, true)) {
                $state["errors"][] = [
                    "code" => "TAG_NOT_ALLOWED",
                    "path" => $componentPath,
                    "message" => "HTML tag '<{$tag}>' is forbidden.",
                ];
            }

            $attributes =
                isset($component["attributes"]) &&
                is_array($component["attributes"])
                    ? $component["attributes"]
                    : [];
            $blockId = (string) ($attributes["data-bld-block-id"] ?? "");
            if (
                $blockId !== "" &&
                !themeBuilderBlockIsAllowed($blockId, $state["page"], true)
            ) {
                $state["errors"][] = [
                    "code" => "BLOCK_NOT_ALLOWED",
                    "path" => $componentPath,
                    "block_id" => $blockId,
                    "message" => "The block '{$blockId}' is not supported on this page.",
                ];
            }

            // Registered section wrappers are envelope keys, not arbitrary
            // custom components: a custom node claiming data-bld-key would
            // impersonate the protected registry boundary (Step 33-B).
            $origin = (string) ($attributes["data-bld-origin"] ?? "");
            if (
                $type !== "bld-section" &&
                $origin === "custom" &&
                array_key_exists("data-bld-key", $attributes)
            ) {
                $state["errors"][] = [
                    "code" => "REGISTERED_SECTION_ATTRIBUTE_FORBIDDEN",
                    "path" => $componentPath . ".attributes.data-bld-key",
                    "message" =>
                        "Custom components may not claim a registered section key.",
                ];
            }

            foreach ($attributes as $name => $value) {
                $nameLower = strtolower((string) $name);
                if (in_array($nameLower, ["srcdoc", "formaction"], true)) {
                    $state["errors"][] = [
                        "code" => "ATTRIBUTE_NOT_ALLOWED",
                        "path" => $componentPath,
                        "message" => "Attribute '{$name}' is forbidden.",
                    ];
                }
                if (str_starts_with($nameLower, "on")) {
                    $state["errors"][] = [
                        "code" => "ATTRIBUTE_NOT_ALLOWED",
                        "path" => $componentPath,
                        "message" => "Inline event handler attribute '{$name}' is forbidden.",
                    ];
                }
                if (is_array($value) || is_object($value)) {
                    $state["errors"][] = [
                        "code" => "ATTRIBUTE_INVALID",
                        "path" => $componentPath,
                        "message" => "Attribute '{$name}' must be a scalar value.",
                    ];
                }
                if (!preg_match('/^[a-z_:][a-z0-9_:.-]*$/i', (string) $name)) {
                    $state["errors"][] = [
                        "code" => "ATTRIBUTE_INVALID",
                        "path" => $componentPath,
                        "message" => "Attribute name '{$name}' contains invalid characters.",
                    ];
                }
                if ($nameLower === "class" && strlen((string) $value) > 500) {
                    $state["errors"][] = [
                        "code" => "CLASS_LIMIT",
                        "path" => $componentPath,
                        "message" => "Class list exceeds 500 characters.",
                    ];
                }

                if (in_array($nameLower, ["href", "src", "action"], true)) {
                    if (!themeBuilderIsValidUrl((string) $value)) {
                        $state["errors"][] = [
                            "code" => "URL_INVALID",
                            "path" => $componentPath,
                            "message" => "URL value in attribute '{$name}' is forbidden or unsafe.",
                        ];
                    }
                }
            }

            $props = $component["props"] ?? [];
            $propsIsInvalidObject =
                !is_array($props) || ($props !== [] && array_is_list($props));

            if ($propsIsInvalidObject) {
                $state["errors"][] = [
                    "code" => "PROPS_INVALID",
                    "path" => $componentPath . ".props",
                    "message" => "Component props must be an object.",
                ];
                $props = [];
            }

            if (count($props) > 40) {
                $state["errors"][] = [
                    "code" => "PROP_LIMIT",
                    "path" => $componentPath . ".props",
                    "message" =>
                        "Component props must contain at most 40 values.",
                ];
            }

            $propSchema = themeBuilderComponentPropSchema();

            foreach ($props as $propName => $propValue) {
                if (!isset($propSchema[$propName])) {
                    $state["errors"][] = [
                        "code" => "PROP_NOT_ALLOWED",
                        "path" => $componentPath . ".props." . $propName,
                        "message" => "Component prop '{$propName}' is not allowed.",
                    ];
                    continue;
                }

                $definition = $propSchema[$propName];
                $type = $definition["type"];

                if ($type === "bool") {
                    $validBoolean =
                        is_bool($propValue) ||
                        $propValue === 0 ||
                        $propValue === 1 ||
                        $propValue === "0" ||
                        $propValue === "1";
                    if (!$validBoolean) {
                        $state["errors"][] = [
                            "code" => "PROP_VALUE_INVALID",
                            "path" => $componentPath . ".props." . $propName,
                            "message" => "Component prop '{$propName}' must be boolean.",
                        ];
                    }
                    continue;
                }

                if ($type === "int") {
                    $number = filter_var($propValue, FILTER_VALIDATE_INT);
                    $min = (int) $definition["min"];
                    $max = (int) $definition["max"];
                    if ($number === false || $number < $min || $number > $max) {
                        $state["errors"][] = [
                            "code" => "PROP_VALUE_INVALID",
                            "path" => $componentPath . ".props." . $propName,
                            "message" => "Component prop '{$propName}' must be an integer from {$min} to {$max}.",
                        ];
                    }
                    continue;
                }

                if (!is_scalar($propValue) && $propValue !== null) {
                    $state["errors"][] = [
                        "code" => "PROP_VALUE_INVALID",
                        "path" => $componentPath . ".props." . $propName,
                        "message" => "Component prop '{$propName}' must be scalar.",
                    ];
                    continue;
                }

                $value = (string) $propValue;
                $maxLength = (int) ($definition["max_length"] ?? 500);
                if (strlen($value) > $maxLength) {
                    $state["errors"][] = [
                        "code" => "PROP_VALUE_INVALID",
                        "path" => $componentPath . ".props." . $propName,
                        "message" => "Component prop '{$propName}' exceeds {$maxLength} characters.",
                    ];
                }

                if (
                    !empty($definition["url"]) &&
                    !themeBuilderIsValidUrl($value)
                ) {
                    $state["errors"][] = [
                        "code" => "PROP_URL_INVALID",
                        "path" => $componentPath . ".props." . $propName,
                        "message" => "Component prop '{$propName}' contains an unsafe URL.",
                    ];
                }
            }

            $content = (string) ($component["content"] ?? "");
            if (strlen($content) > 20000) {
                $state["errors"][] = [
                    "code" => "TEXT_LIMIT",
                    "path" => $componentPath,
                    "message" =>
                        "Component content text exceeds 20000 characters.",
                ];
            }
            if (str_contains($content, "<")) {
                themeBuilderValidateHtmlFragment(
                    $content,
                    $componentPath . ".content",
                    $state,
                );
            }

            $style = $component["style"] ?? [];
            themeBuilderValidateStyle(
                $style,
                $componentPath . ".style",
                $state,
            );

            // Validate stable instance ID for non-section components
            $instance = (string) ($attributes["data-bld-instance"] ?? "");
            if (
                $type !== "bld-section" &&
                !preg_match('/^bld-[a-z0-9-]{8,64}$/', $instance)
            ) {
                $state["errors"][] = [
                    "code" => "INSTANCE_ID_INVALID",
                    "path" => $componentPath . ".attributes.data-bld-instance",
                    "message" =>
                        "Every custom component requires a stable instance ID.",
                ];
            }

            // Unique instance IDs across the whole layout (Step 33), only
            // when the ID passed the existing syntax validation.
            if (preg_match('/^bld-[a-z0-9-]{8,64}$/', $instance)) {
                if (isset($state["seen_instances"][$instance])) {
                    $state["errors"][] = [
                        "code" => "INSTANCE_ID_DUPLICATE",
                        "path" => $componentPath,
                        "message" =>
                            "Instance ID is already used at " .
                            $state["seen_instances"][$instance] .
                            ".",
                    ];
                } else {
                    $state["seen_instances"][$instance] = $componentPath;
                }
            }

            // Reject data-gjs-* attributes (except data-gjs-type)
            foreach ($attributes as $name => $value) {
                if (
                    str_starts_with((string) $name, "data-gjs-") &&
                    $name !== "data-gjs-type"
                ) {
                    $state["errors"][] = [
                        "code" => "GJS_ATTRIBUTE_INVALID",
                        "path" => $componentPath . ".attributes." . $name,
                        "message" => "Editor-only attribute '{$name}' must be removed before save.",
                    ];
                }
            }

            $children =
                isset($component["components"]) &&
                is_array($component["components"])
                    ? $component["components"]
                    : [];
            themeBuilderValidateComponents(
                $children,
                $componentPath,
                $depth + 1,
                $state,
            );
        }
    }
}

if (!function_exists("themeBuilderValidateStyle")) {
    function themeBuilderValidateStyle(
        $style,
        string $path,
        array &$state,
    ): void {
        $declarations = [];

        if (is_string($style)) {
            $pieces = explode(";", $style);
            foreach ($pieces as $piece) {
                $piece = trim($piece);
                if ($piece === "") {
                    continue;
                }
                $parts = explode(":", $piece, 2);
                if (count($parts) < 2) {
                    $state["errors"][] = [
                        "code" => "CSS_DECLARATION_INVALID",
                        "path" => $path,
                        "message" => "CSS declaration '{$piece}' is missing a colon.",
                    ];
                    continue;
                }
                $declarations[trim($parts[0])] = trim($parts[1]);
            }
        } elseif (is_array($style)) {
            foreach ($style as $prop => $val) {
                if (!is_scalar($val)) {
                    $state["errors"][] = [
                        "code" => "CSS_DECLARATION_INVALID",
                        "path" => $path . "." . $prop,
                        "message" => "CSS value for '{$prop}' must be scalar.",
                    ];
                    continue;
                }
                $declarations[$prop] = $val;
            }
        } else {
            $state["errors"][] = [
                "code" => "CSS_TYPE_INVALID",
                "path" => $path,
                "message" => "CSS style must be a string or an array.",
            ];
            return;
        }

        foreach ($declarations as $property => $value) {
            $property = strtolower((string) $property);
            $valueStr = (string) $value;

            if (!preg_match('/^(--[a-z0-9-]+|[a-z][a-z0-9-]*)$/', $property)) {
                $state["errors"][] = [
                    "code" => "CSS_PROPERTY_INVALID",
                    "path" => $path,
                    "message" => "CSS property '{$property}' is invalid.",
                ];
            }

            if (preg_match('/[<>{}]|<\/style|\x00/i', $valueStr)) {
                $state["errors"][] = [
                    "code" => "CSS_VALUE_INVALID",
                    "path" => $path,
                    "message" =>
                        "CSS value contains forbidden characters (<, >, {, }, </style, or NUL byte).",
                ];
            }

            $forbiddenTokens = [
                "expression(",
                "javascript:",
                "data:text/html",
                "url(data:",
                "@import",
                "-moz-binding",
                "behavior:",
            ];
            foreach ($forbiddenTokens as $token) {
                if (stripos($valueStr, $token) !== false) {
                    $state["errors"][] = [
                        "code" => "CSS_VALUE_INVALID",
                        "path" => $path,
                        "message" => "CSS value contains forbidden token '{$token}'.",
                    ];
                }
            }

            if ($property === "position") {
                $valLower = strtolower(trim($valueStr));
                if ($valLower === "fixed" || $valLower === "sticky") {
                    $state["errors"][] = [
                        "code" => "CSS_VALUE_INVALID",
                        "path" => $path,
                        "message" => "CSS position '{$valLower}' is forbidden.",
                    ];
                }
            }

            if ($property === "z-index") {
                $zVal = intval(trim($valueStr));
                if ($zVal > 100) {
                    $state["errors"][] = [
                        "code" => "CSS_VALUE_INVALID",
                        "path" => $path,
                        "message" => "CSS z-index '{$zVal}' is forbidden (maximum allowed is 100).",
                    ];
                }
            }
        }
    }
}

if (!function_exists("themeBuilderValidateHtmlFragment")) {
    function themeBuilderValidateHtmlFragment(
        string $html,
        string $path,
        array &$state,
    ): void {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML(
            '<?xml encoding="utf-8"?><div>' . $html . "</div>",
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        if (!$loaded) {
            $state["errors"][] = [
                "code" => "HTML_INVALID",
                "path" => $path,
                "message" => "HTML fragment is invalid and cannot be parsed.",
            ];
            libxml_clear_errors();
            return;
        }
        libxml_clear_errors();

        // With LIBXML_HTML_NOIMPLIED the synthetic wrapper and any elements
        // that escape it end up as document-level siblings. Validate every
        // top-level element, not only the first one: a fragment such as
        // "</div><script>…</script><div>" must not bypass the tag checks.
        $topLevel = [];
        foreach ($dom->childNodes as $topNode) {
            if ($topNode instanceof DOMElement) {
                $topLevel[] = $topNode;
            }
        }
        $root = $topLevel[0] ?? null;
        if (!$root) {
            return;
        }
        foreach ($root->childNodes as $rootChild) {
            themeBuilderWalkDomNode($rootChild, $path, $state);
        }
        $topLevelCount = count($topLevel);
        for ($siblingIndex = 1; $siblingIndex < $topLevelCount; $siblingIndex++) {
            themeBuilderWalkDomNode($topLevel[$siblingIndex], $path, $state);
        }
    }
}

if (!function_exists("themeBuilderWalkDomNode")) {
    function themeBuilderWalkDomNode(
        DOMNode $node,
        string $path,
        array &$state,
    ): void {
        if ($node->nodeType === XML_ELEMENT_NODE) {
            $tag = strtolower($node->nodeName);
            $allowedTags = [
                "div",
                "section",
                "article",
                "header",
                "footer",
                "main",
                "aside",
                "nav",
                "p",
                "h1",
                "h2",
                "h3",
                "h4",
                "h5",
                "h6",
                "span",
                "strong",
                "em",
                "b",
                "i",
                "u",
                "small",
                "br",
                "hr",
                "ul",
                "ol",
                "li",
                "a",
                "img",
                "figure",
                "figcaption",
                "blockquote",
                "code",
                "pre",
                "table",
                "thead",
                "tbody",
                "tr",
                "th",
                "td",
            ];
            if (!in_array($tag, $allowedTags, true)) {
                $state["errors"][] = [
                    "code" => "TAG_NOT_ALLOWED",
                    "path" => $path,
                    "message" => "HTML tag '<{$tag}>' is not allowed.",
                ];
            }

            if ($node->hasAttributes()) {
                foreach ($node->attributes as $attr) {
                    $attrName = strtolower($attr->name);
                    $attrVal = $attr->value;

                    if (in_array($attrName, ["srcdoc", "formaction"], true)) {
                        $state["errors"][] = [
                            "code" => "ATTRIBUTE_NOT_ALLOWED",
                            "path" => $path,
                            "message" => "Attribute '{$attrName}' is forbidden.",
                        ];
                    }

                    if (str_starts_with($attrName, "on")) {
                        $state["errors"][] = [
                            "code" => "ATTRIBUTE_NOT_ALLOWED",
                            "path" => $path,
                            "message" => "Inline event handler '{$attrName}' is forbidden.",
                        ];
                    }

                    if (in_array($attrName, ["href", "src", "action"], true)) {
                        if (!themeBuilderIsValidUrl($attrVal)) {
                            $state["errors"][] = [
                                "code" => "URL_INVALID",
                                "path" => $path,
                                "message" => "URL value in attribute '{$attrName}' is forbidden or unsafe.",
                            ];
                        }
                    }

                    if ($attrName === "class" && strlen($attrVal) > 500) {
                        $state["errors"][] = [
                            "code" => "CLASS_LIMIT",
                            "path" => $path,
                            "message" =>
                                "Class attribute exceeds 500 characters.",
                        ];
                    }

                    if ($attrName === "style") {
                        themeBuilderValidateStyle(
                            $attrVal,
                            $path . ".style",
                            $state,
                        );
                    }
                }
            }
        }

        foreach ($node->childNodes as $child) {
            themeBuilderWalkDomNode($child, $path, $state);
        }
    }
}

if (!function_exists("themeBuilderIsValidUrl")) {
    function themeBuilderIsValidUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === "") {
            return true;
        }
        if (str_starts_with($url, "/") || str_starts_with($url, "#")) {
            return true;
        }
        if (
            str_starts_with(strtolower($url), "http://") ||
            str_starts_with(strtolower($url), "https://")
        ) {
            return true;
        }
        if (
            str_starts_with(strtolower($url), "mailto:") ||
            str_starts_with(strtolower($url), "tel:")
        ) {
            return true;
        }
        if (
            preg_match("/^data:image\/(png|jpeg|jpg|gif|webp);base64,/i", $url)
        ) {
            return true;
        }
        return false;
    }
}

if (!function_exists("themeBuilderCanonicalize")) {
    function themeBuilderCanonicalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map("themeBuilderCanonicalize", $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $child) {
            $value[$key] = themeBuilderCanonicalize($child);
        }
        return $value;
    }
}

if (!function_exists("themeBuilderLayoutChecksum")) {
    function themeBuilderLayoutChecksum(array $layout): string
    {
        $canonical = themeBuilderCanonicalize($layout);
        return hash(
            "sha256",
            json_encode(
                $canonical,
                JSON_UNESCAPED_SLASHES |
                    JSON_UNESCAPED_UNICODE |
                    JSON_THROW_ON_ERROR,
            ),
        );
    }
}

if (!function_exists("themeBuilderValidateBaseOverrides")) {
    function themeBuilderValidateBaseOverrides(
        $baseOverrides,
        string $page,
        array &$state,
    ): void {
        if (!is_array($baseOverrides)) {
            $state["errors"][] = [
                "code" => "BASE_OVERRIDES_INVALID",
                "path" => "base-overrides",
                "message" => "Default element styles must be an object.",
            ];
            return;
        }

        if (count($baseOverrides) > 20) {
            $state["errors"][] = [
                "code" => "BASE_OVERRIDE_LIMIT",
                "path" => "base-overrides",
                "message" => "Too many sections contain default style changes.",
            ];
            return;
        }

        $allowedSections = themeBuilderSectionsForPage($page);
        $nodeCount = 0;

        foreach ($baseOverrides as $section => $nodes) {
            if (!array_key_exists((string) $section, $allowedSections)) {
                $state["errors"][] = [
                    "code" => "BASE_SECTION_NOT_ALLOWED",
                    "path" => "base-overrides." . $section,
                    "section" => $section,
                    "message" => "This page section is not registered.",
                ];
                continue;
            }

            if (!is_array($nodes)) {
                $state["errors"][] = [
                    "code" => "BASE_NODES_INVALID",
                    "path" => "base-overrides." . $section,
                    "message" => "Default element styles must be an object.",
                ];
                continue;
            }

            foreach ($nodes as $nodeId => $override) {
                $nodeCount++;
                if ($nodeCount > 400) {
                    $state["errors"][] = [
                        "code" => "BASE_NODE_LIMIT",
                        "path" => "base-overrides",
                        "message" => "Too many default elements were changed.",
                    ];
                    return;
                }

                $definition = themeBuilderFindBaseNode(
                    $page,
                    (string) $section,
                    (string) $nodeId,
                );
                if ($definition === null) {
                    $state["errors"][] = [
                        "code" => "BASE_NODE_NOT_ALLOWED",
                        "path" => "base-overrides.{$section}.{$nodeId}",
                        "section" => $section,
                        "node_id" => $nodeId,
                        "message" =>
                            "This default theme element is not editable.",
                    ];
                    continue;
                }

                if (!is_array($override)) {
                    $state["errors"][] = [
                        "code" => "BASE_OVERRIDE_INVALID",
                        "path" => "base-overrides.{$section}.{$nodeId}",
                        "message" => "Default element changes are invalid.",
                    ];
                    continue;
                }

                $allowedOverrideKeys = ["styles", "content", "attributes"];
                foreach (array_keys($override) as $overrideKey) {
                    if (!in_array($overrideKey, $allowedOverrideKeys, true)) {
                        $state["errors"][] = [
                            "code" => "BASE_OVERRIDE_KEY_NOT_ALLOWED",
                            "path" => "base-overrides.{$section}.{$nodeId}.{$overrideKey}",
                            "section" => $section,
                            "node_id" => $nodeId,
                            "message" => "The node override key '{$overrideKey}' is not allowed.",
                        ];
                    }
                }

                $styles = $override["styles"] ?? [];
                if (!is_array($styles) || count($styles) > 40) {
                    $state["errors"][] = [
                        "code" => "BASE_STYLES_INVALID",
                        "path" => "base-overrides.{$section}.{$nodeId}.styles",
                        "message" =>
                            "Default element styles must contain at most 40 properties.",
                    ];
                    continue;
                }

                $allowedProperties = themeBuilderAllowedBaseStyleProperties(
                    $page,
                    (string) $section,
                    (string) $nodeId,
                );

                foreach ($styles as $property => $value) {
                    if (!in_array($property, $allowedProperties, true)) {
                        $state["errors"][] = [
                            "code" => "BASE_STYLE_NOT_ALLOWED",
                            "path" => "base-overrides.{$section}.{$nodeId}.styles.{$property}",
                            "section" => $section,
                            "node_id" => $nodeId,
                            "message" => "The style '{$property}' is not available for this theme element.",
                        ];
                        continue;
                    }

                    themeBuilderValidateStyle(
                        [$property => $value],
                        "base-overrides.{$section}.{$nodeId}.styles.{$property}",
                        $state,
                    );
                }

                if (array_key_exists("content", $override)) {
                    $content = $override["content"];
                    if (
                        !themeBuilderBaseNodeAllowsContent(
                            $page,
                            (string) $section,
                            (string) $nodeId,
                        )
                    ) {
                        $state["errors"][] = [
                            "code" => "BASE_CONTENT_NOT_ALLOWED",
                            "path" => "base-overrides.{$section}.{$nodeId}.content",
                            "section" => $section,
                            "node_id" => $nodeId,
                            "message" =>
                                "Text editing is not enabled for this element.",
                        ];
                    } elseif (!is_string($content)) {
                        $state["errors"][] = [
                            "code" => "BASE_CONTENT_INVALID",
                            "path" => "base-overrides.{$section}.{$nodeId}.content",
                            "message" => "Element text must be a string.",
                        ];
                    } elseif (mb_strlen($content, "UTF-8") > 2000) {
                        $state["errors"][] = [
                            "code" => "BASE_CONTENT_LIMIT",
                            "path" => "base-overrides.{$section}.{$nodeId}.content",
                            "message" =>
                                "Element text exceeds 2000 characters.",
                        ];
                    } elseif (
                        preg_match("/[<>]/u", $content) ||
                        preg_match("/\{\{|\}\}|\{%|%\}/u", $content)
                    ) {
                        $state["errors"][] = [
                            "code" => "BASE_CONTENT_MARKUP_NOT_ALLOWED",
                            "path" => "base-overrides.{$section}.{$nodeId}.content",
                            "message" =>
                                "Element text must not contain HTML or Twig markup.",
                        ];
                    }
                }

                if (array_key_exists("attributes", $override)) {
                    $attributes = $override["attributes"];
                    $allowedAttributes = themeBuilderAllowedBaseAttributes(
                        $page,
                        (string) $section,
                        (string) $nodeId,
                    );

                    if (!is_array($attributes) || array_is_list($attributes)) {
                        $state["errors"][] = [
                            "code" => "BASE_ATTRIBUTES_INVALID",
                            "path" => "base-overrides.{$section}.{$nodeId}.attributes",
                            "message" =>
                                "Element attributes must be an object.",
                        ];
                    } elseif (count($attributes) > 8) {
                        $state["errors"][] = [
                            "code" => "BASE_ATTRIBUTE_LIMIT",
                            "path" => "base-overrides.{$section}.{$nodeId}.attributes",
                            "message" =>
                                "An element can override at most 8 attributes.",
                        ];
                    } else {
                        foreach ($attributes as $name => $value) {
                            $attributePath = "base-overrides.{$section}.{$nodeId}.attributes.{$name}";

                            if (!in_array($name, $allowedAttributes, true)) {
                                $state["errors"][] = [
                                    "code" => "BASE_ATTRIBUTE_NOT_ALLOWED",
                                    "path" => $attributePath,
                                    "message" => "The attribute '{$name}' is not editable for this element.",
                                ];
                                continue;
                            }

                            if (
                                !is_string($value) ||
                                mb_strlen($value, "UTF-8") > 2048
                            ) {
                                $state["errors"][] = [
                                    "code" => "BASE_ATTRIBUTE_INVALID",
                                    "path" => $attributePath,
                                    "message" => "The attribute '{$name}' must be a string of at most 2048 characters.",
                                ];
                                continue;
                            }

                            if (
                                in_array($name, ["href", "src"], true) &&
                                !themeBuilderIsValidUrl($value)
                            ) {
                                $state["errors"][] = [
                                    "code" => "BASE_ATTRIBUTE_URL_INVALID",
                                    "path" => $attributePath,
                                    "message" => "The attribute '{$name}' contains an unsafe URL.",
                                ];
                            }
                        }
                    }
                }
            }
        }
    }
}
