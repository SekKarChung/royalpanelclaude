<?php
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_pages.php";
require_once __DIR__ . "/theme_builder_blocks.php";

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

if (!function_exists("themeBuilderNormalizeBaseOverrides")) {
    function themeBuilderNormalizeBaseOverrides($overrides): array
    {
        if (!is_array($overrides) || array_is_list($overrides)) {
            return [];
        }

        $normalized = [];
        foreach ($overrides as $section => $nodes) {
            if (!is_array($nodes) || array_is_list($nodes)) {
                continue;
            }

            foreach ($nodes as $nodeId => $override) {
                if (!is_array($override) || array_is_list($override)) {
                    continue;
                }

                $node = [];
                $styles = themeBuilderNormalizeStyleShape(
                    $override["styles"] ?? [],
                );
                if ($styles !== []) {
                    $node["styles"] = $styles;
                }

                if (
                    array_key_exists("content", $override) &&
                    is_string($override["content"])
                ) {
                    $node["content"] = $override["content"];
                }

                $attributes = $override["attributes"] ?? [];
                if (is_array($attributes) && !array_is_list($attributes)) {
                    $safeAttributes = [];
                    foreach ($attributes as $name => $value) {
                        if (is_scalar($value)) {
                            $safeAttributes[(string) $name] = (string) $value;
                        }
                    }
                    if ($safeAttributes !== []) {
                        $node["attributes"] = $safeAttributes;
                    }
                }

                if ($node !== []) {
                    $normalized[(string) $section][(string) $nodeId] = $node;
                }
            }
        }

        return $normalized;
    }
}

if (!function_exists("themeBuilderNormalizeStyleShape")) {
    function themeBuilderNormalizeStyleShape($style): array
    {
        $result = [];
        $append = static function (string $text) use (&$result): void {
            foreach (explode(";", $text) as $declaration) {
                $declaration = trim($declaration);
                if ($declaration === "") {
                    continue;
                }
                $parts = explode(":", $declaration, 2);
                if (count($parts) !== 2) {
                    continue;
                }
                $property = strtolower(trim($parts[0]));
                $value = trim($parts[1]);
                if (
                    preg_match('/^(--[a-z0-9-]+|[a-z][a-z0-9-]*)$/', $property)
                ) {
                    $result[$property] = $value;
                }
            }
        };

        if (is_string($style)) {
            $append($style);
            return $result;
        }

        if (!is_array($style)) {
            return [];
        }

        if (array_is_list($style)) {
            foreach ($style as $entry) {
                if (is_string($entry)) {
                    $append($entry);
                } elseif (is_array($entry)) {
                    foreach ($entry as $property => $value) {
                        if (is_scalar($value)) {
                            $result[(string) $property] = (string) $value;
                        }
                    }
                }
            }
            return $result;
        }

        foreach ($style as $property => $value) {
            if (is_scalar($value)) {
                $result[(string) $property] = (string) $value;
            }
        }

        return $result;
    }
}

if (!function_exists("themeBuilderStableInstanceFromPath")) {
    function themeBuilderStableInstanceFromPath(
        string $page,
        string $section,
        string $slot,
        array $path,
    ): string {
        return "bld-" .
            substr(
                hash(
                    "sha256",
                    implode(":", [$page, $section, $slot, implode(".", $path)]),
                ),
                0,
                24,
            );
    }
}

if (!function_exists("themeBuilderNormalizeComponentShape")) {
    function themeBuilderNormalizeComponentShape(
        array $component,
        string $page = "",
        string $section = "",
        string $slot = "",
        array $path = [],
    ): array {
        $props = $component["props"] ?? [];
        $component["props"] =
            is_array($props) && ($props === [] || !array_is_list($props))
                ? $props
                : [];
        $component["style"] = themeBuilderNormalizeStyleShape(
            $component["style"] ?? [],
        );

        // Normalize attributes
        $attrs = $component["attributes"] ?? [];
        if (!is_array($attrs) || array_is_list($attrs)) {
            $attrs = [];
        }

        // Set data-bld-origin to custom
        $attrs["data-bld-origin"] = "custom";

        // Ensure stable instance ID
        $instance = (string) ($attrs["data-bld-instance"] ?? "");
        if (!preg_match('/^bld-[a-z0-9-]{8,64}$/', $instance)) {
            $instance = themeBuilderStableInstanceFromPath(
                $page,
                $section,
                $slot,
                $path,
            );
            $attrs["data-bld-instance"] = $instance;
        }

        // Add stable class
        $classes = explode(" ", $attrs["class"] ?? "");
        $stableClass = "bld-i-" . $instance;
        if (!in_array($stableClass, $classes, true)) {
            $classes[] = $stableClass;
        }
        $attrs["class"] = implode(" ", array_unique(array_filter($classes)));

        // Remove data-gjs-* except data-gjs-type
        foreach ($attrs as $name => $value) {
            if (
                str_starts_with((string) $name, "data-gjs-") &&
                $name !== "data-gjs-type"
            ) {
                unset($attrs[$name]);
            }
        }

        $component["attributes"] = $attrs;

        $children = is_array($component["components"] ?? null)
            ? $component["components"]
            : [];
        $normalizedChildren = [];
        $childIndex = 0;
        foreach ($children as $child) {
            if (!is_array($child)) {
                continue;
            }
            $normalizedChildren[] = themeBuilderNormalizeComponentShape(
                $child,
                $page,
                $section,
                $slot,
                array_merge($path, [$childIndex]),
            );
            $childIndex++;
        }
        $component["components"] = $normalizedChildren;
        return $component;
    }
}

if (!function_exists("themeBuilderNormalizeStableCssRules")) {
    function themeBuilderNormalizeStableCssRules($rules): array
    {
        if (!is_array($rules)) {
            return [];
        }

        $stable = [];
        $droppedCount = 0;

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                $droppedCount++;
                continue;
            }

            $selectors = $rule["selectors"] ?? [];
            if (!is_array($selectors) || count($selectors) !== 1) {
                $droppedCount++;
                continue;
            }

            $selector = $selectors[0];
            // GrapesJS also serializes class selectors as plain strings.
            // Normalize the accepted stable class shape before migration.
            if (is_string($selector)) {
                $selector = ["name" => $selector, "type" => 1];
            }
            if (!is_array($selector)) {
                $droppedCount++;
                continue;
            }
            $selectorType = (int) ($selector["type"] ?? 1);
            if ($selectorType !== 1) {
                $droppedCount++;
                continue;
            }

            $selectorName = ltrim((string) ($selector["name"] ?? ""), ".");
            if (!preg_match('/^bld-i-bld-[a-z0-9-]{8,64}$/', $selectorName)) {
                $droppedCount++;
                continue;
            }

            $rule["style"] = themeBuilderNormalizeStyleShape(
                $rule["style"] ?? [],
            );
            $rule["selectors"] = [["name" => $selectorName, "type" => 1]];
            $stable[] = $rule;
        }

        return [
            "rules" => $stable,
            "dropped" => $droppedCount,
        ];
    }
}

if (!function_exists("themeBuilderMigrateLayoutToCurrent")) {
    function themeBuilderMigrateLayoutToCurrent(array $layout): array
    {
        $originalSchema = (int) ($layout["bld-schema-version"] ?? 0);

        if (!themeBuilderIsRuntimeLayoutSupported($layout)) {
            throw new InvalidArgumentException(
                "Unsupported builder layout schema.",
            );
        }

        $page = (string) ($layout["bld-page"] ?? "");

        $sections = $layout["sections"] ?? [];
        $migratedSections = [];

        foreach ($sections as $sectionKey => $section) {
            $section = is_array($section) ? $section : [];

            $beforeComponents = is_array($section["before"] ?? null)
                ? $section["before"]
                : [];
            $afterComponents = is_array($section["after"] ?? null)
                ? $section["after"]
                : (is_array($section["components"] ?? null)
                    ? $section["components"]
                    : []);

            $migratedBefore = [];
            foreach (
                array_filter($beforeComponents, "is_array")
                as $idx => $component
            ) {
                $migratedBefore[] = themeBuilderNormalizeComponentShape(
                    $component,
                    $page,
                    $sectionKey,
                    "before",
                    [$idx],
                );
            }

            $migratedAfter = [];
            foreach (
                array_filter($afterComponents, "is_array")
                as $idx => $component
            ) {
                $migratedAfter[] = themeBuilderNormalizeComponentShape(
                    $component,
                    $page,
                    $sectionKey,
                    "after",
                    [$idx],
                );
            }

            $migratedSections[$sectionKey] = [
                "before" => $migratedBefore,
                "after" => $migratedAfter,
            ];

            // Section-level background/layout styles (validated + sanitized).
            $sectionStyles =
                is_array($section["styles"] ?? null)
                    ? themeBuilderSanitizeSectionStyles($section["styles"])
                    : [];
            if ($sectionStyles !== []) {
                $migratedSections[$sectionKey]["styles"] = $sectionStyles;
            }
        }

        $layout["sections"] = $migratedSections;
        $layout["base-overrides"] = themeBuilderNormalizeBaseOverrides(
            $layout["base-overrides"] ?? [],
        );

        // Normalize CSS rules with stable selector contract
        $cssResult = themeBuilderNormalizeStableCssRules(
            $layout["gjs-styles"] ?? [],
        );
        $layout["gjs-styles"] = $cssResult["rules"];

        $layout["bld-schema-version"] = THEME_BUILDER_SCHEMA_VERSION;
        $layout["bld-mode"] = THEME_BUILDER_MODE;

        // Add migration metadata
        $layout["bld-migration"] = [
            "from_schema" => $originalSchema,
            "dropped_unstable_css_rules" => $cssResult["dropped"],
        ];

        // Preserve bld-color-vars if it contains valid data;
        // otherwise remove it to prevent stale values.
        $colorVars = $layout["bld-color-vars"] ?? null;
        if (!is_array($colorVars) || empty($colorVars)) {
            unset($layout["bld-color-vars"]);
        }

        return $layout;
    }
}
