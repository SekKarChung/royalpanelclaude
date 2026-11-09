<?php
declare(strict_types=1);

const THEME_BUILDER_CUSTOM_HTML_FORBIDDEN_TAGS = [
    "script",
    "style",
    "link",
    "meta",
    "base",
    "iframe",
    "object",
    "embed",
    "applet",
    "form",
];

const THEME_BUILDER_PREVIEW_FORBIDDEN_TAGS = [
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

const THEME_BUILDER_PREVIEW_REMOVE_ATTRIBUTES = [
    "action",
    "formaction",
    "method",
    "target",
    "srcdoc",
    "autofocus",
];

const THEME_BUILDER_URL_ATTRIBUTES = [
    "href",
    "src",
    "action",
    "formaction",
    "poster",
    "xlink:href",
];

function themeBuilderSanitizeCustomHtmlFragment(string $html): string
{
    return themeBuilderProcessHtmlFragment(
        $html,
        THEME_BUILDER_CUSTOM_HTML_FORBIDDEN_TAGS,
        false,
    )["html"];
}

function themeBuilderAuditCustomHtmlFragment(string $html): array
{
    return themeBuilderProcessHtmlFragment(
        $html,
        THEME_BUILDER_CUSTOM_HTML_FORBIDDEN_TAGS,
        false,
    );
}

function themeBuilderPrepareTrustedPreviewHtml(string $html): string
{
    return themeBuilderProcessHtmlFragment(
        $html,
        THEME_BUILDER_PREVIEW_FORBIDDEN_TAGS,
        true,
    )["html"];
}

/**
 * @return array{html:string,violations:list<array{code:string,path:string,message:string}>}
 */
function themeBuilderProcessHtmlFragment(
    string $html,
    array $forbiddenTags,
    bool $previewMode,
): array {
    $violations = [];

    if ($html === "") {
        return ["html" => "", "violations" => $violations];
    }

    if (strlen($html) > 100000) {
        throw new InvalidArgumentException(
            "HTML input exceeds maximum length of 100000 bytes.",
        );
    }

    $internalErrors = libxml_use_internal_errors(true);

    try {
        $doc = new DOMDocument();
        $doc->loadHTML(
            "<div id=\"bld-sanitize-root\">" . $html . "</div>",
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );

        $root = $doc->getElementById("bld-sanitize-root");
        if (!$root) {
            return ["html" => "", "violations" => $violations];
        }

        // Walk child elements depth-first
        themeBuilderProcessNode(
            $root,
            $forbiddenTags,
            $previewMode,
            $violations,
            $doc,
        );

        // Serialize only root child nodes
        $result = "";
        foreach ($root->childNodes as $child) {
            $result .= $doc->saveHTML($child);
        }

        return ["html" => $result, "violations" => $violations];
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);
    }
}

function themeBuilderProcessNode(
    DOMNode $parent,
    array $forbiddenTags,
    bool $previewMode,
    array &$violations,
    DOMDocument $doc,
): void {
    $children = iterator_to_array($parent->childNodes);
    foreach ($children as $child) {
        if (!($child instanceof DOMElement)) {
            continue;
        }

        $tag = strtolower($child->tagName);

        // If tag is in the supplied forbidden-tag list, remove it
        if (in_array($tag, $forbiddenTags, true)) {
            $violations[] = [
                "code" => "HTML_TAG_FORBIDDEN",
                "path" => "/" . $tag,
                "message" => "Tag <" . $tag . "> is not allowed.",
            ];
            $parent->removeChild($child);
            continue;
        }

        // Process attributes
        themeBuilderCleanNodeAttributes($child, $previewMode);

        // In preview mode:
        if ($previewMode) {
            // Remove action, method, target, autofocus, and form attribute
            $child->removeAttribute("action");
            $child->removeAttribute("method");
            $child->removeAttribute("target");
            $child->removeAttribute("autofocus");
            $child->removeAttribute("form");

            // Remove name and value from input elements whose type is hidden, password, or file
            if ($tag === "input") {
                $inputType = strtolower($child->getAttribute("type") ?: "text");
                if (
                    in_array($inputType, ["hidden", "password", "file"], true)
                ) {
                    $child->removeAttribute("name");
                    $child->removeAttribute("value");
                }
            }

            // Replace href on <a> with "#bld-preview"
            if ($tag === "a" && $child->hasAttribute("href")) {
                $originalHref = $child->getAttribute("href");
                $child->setAttribute("href", "#bld-preview");
                if (strlen($originalHref) <= 500) {
                    $child->setAttribute(
                        "data-bld-preview-href",
                        $originalHref,
                    );
                }
            }

            // Add data-bld-preview-inert="1" to form, button, input, select, textarea, and a
            if (
                in_array(
                    $tag,
                    ["form", "button", "input", "select", "textarea", "a"],
                    true,
                )
            ) {
                $child->setAttribute("data-bld-preview-inert", "1");
            }
        }

        // Recurse depth-first
        themeBuilderProcessNode(
            $child,
            $forbiddenTags,
            $previewMode,
            $violations,
            $doc,
        );
    }
}

function themeBuilderCleanNodeAttributes(
    DOMElement $element,
    bool $previewMode,
): void {
    $attributesToRemove = [];
    foreach ($element->attributes as $attr) {
        $lowerName = strtolower($attr->name);

        // Remove every attribute whose lowercase name starts with "on"
        if (str_starts_with($lowerName, "on")) {
            $attributesToRemove[] = $attr->name;
            continue;
        }

        // Remove srcdoc and formaction in both modes
        if ($lowerName === "srcdoc" || $lowerName === "formaction") {
            $attributesToRemove[] = $attr->name;
            continue;
        }

        // Validate href, src, poster, and xlink:href with themeBuilderIsSafeHrefUrl()
        if (in_array($lowerName, THEME_BUILDER_URL_ATTRIBUTES, true)) {
            if (!themeBuilderIsSafeHrefUrl($attr->value)) {
                $attributesToRemove[] = $attr->name;
            }
            continue;
        }

        // Validate style declarations independently
        if ($lowerName === "style") {
            $safeStyle = themeBuilderValidateStyleValue($attr->value);
            if ($safeStyle === "") {
                $attributesToRemove[] = $attr->name;
            } else {
                $attr->value = $safeStyle;
            }
        }
    }

    foreach ($attributesToRemove as $name) {
        $element->removeAttribute($name);
    }
}

function themeBuilderIsSafeHrefUrl(string $url): bool
{
    $url = trim($url);
    // libxml drops control bytes during serialization ("java\x01script:"
    // becomes a working "javascript:" after DOMDocument::saveHTML()), so a
    // control byte must never be accepted, not even in a relative-looking URL.
    if ($url === "" || preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return false;
    }

    // Allow protocol-relative URLs starting with //
    if (str_starts_with($url, "//")) {
        return true;
    }

    // Allow relative paths
    if (!preg_match("/^[a-zA-Z][a-zA-Z0-9+\-.]*:/", $url)) {
        return true;
    }

    // Block javascript: and data: URLs
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? "");
    $allowedSchemes = ["http", "https", "mailto", "tel"];

    return in_array($scheme, $allowedSchemes, true);
}

function themeBuilderValidateStyleValue(string $style): string
{
    $allowedProperties = array_fill_keys(
        [
            "display",
            "visibility",
            "opacity",
            "width",
            "height",
            "min-width",
            "max-width",
            "min-height",
            "max-height",
            "margin",
            "margin-top",
            "margin-right",
            "margin-bottom",
            "margin-left",
            "padding",
            "padding-top",
            "padding-right",
            "padding-bottom",
            "padding-left",
            "gap",
            "row-gap",
            "column-gap",
            "color",
            "background",
            "background-color",
            "border",
            "border-color",
            "border-width",
            "border-style",
            "border-radius",
            "box-shadow",
            "text-shadow",
            "font-family",
            "font-size",
            "font-weight",
            "font-style",
            "line-height",
            "letter-spacing",
            "text-align",
            "text-decoration",
            "text-transform",
            "overflow",
            "overflow-x",
            "overflow-y",
            "position",
            "top",
            "right",
            "bottom",
            "left",
            "z-index",
            "flex",
            "flex-basis",
            "flex-grow",
            "flex-shrink",
            "flex-direction",
            "flex-wrap",
            "justify-content",
            "align-items",
            "align-content",
            "grid-template-columns",
            "grid-column",
            "grid-row",
            "object-fit",
            "cursor",
            "transform",
            "transition",
            "clip-path",
        ],
        true,
    );

    $safe = [];
    foreach (explode(";", $style) as $declaration) {
        $parts = explode(":", $declaration, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $property = strtolower(trim($parts[0]));
        $value = trim($parts[1]);
        if ($property === "" || $value === "") {
            continue;
        }
        if (
            !isset($allowedProperties[$property]) &&
            !str_starts_with($property, "--")
        ) {
            continue;
        }
        if (
            preg_match(
                "/url\s*\(|expression\s*\(|@import|behavior\s*:|-moz-binding|javascript\s*:|vbscript\s*:|data\s*:/i",
                $value,
            )
        ) {
            continue;
        }
        $safe[] = $property . ": " . $value;
    }

    return implode("; ", $safe);
}

function themeBuilderPlainText($value, int $maxLength = 2000): string
{
    $text = trim(strip_tags((string) $value));
    $text =
        preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', "", $text) ?? "";
    return mb_substr($text, 0, $maxLength, "UTF-8");
}
