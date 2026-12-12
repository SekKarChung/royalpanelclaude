<?php
/**
 * Shared preview rendering contract for the theme builder.
 *
 * Owns marker extraction, pane rendering and the inert snapshot document
 * used by preview, comparison, historical preview and phone previews.
 * It never queries the database and never publishes anything.
 */
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_pages.php";
require_once __DIR__ . "/theme_builder_preview_data.php";
require_once __DIR__ . "/theme_builder_html_sanitizer.php";
require_once __DIR__ . "/layout_renderer.php";
require_once __DIR__ . "/autoload.php";

if (!function_exists("themeBuilderPreviewMarkers")) {
    function themeBuilderPreviewMarkers(string $page): array
    {
        $kind = $page === "header" ? "HEADER" : ($page === "footer" ? "FOOTER" : "CONTENT");
        return ["<!-- BLD:" . $kind . ":START -->", "<!-- BLD:" . $kind . ":END -->", 1];
    }
}

if (!function_exists("themeBuilderPreviewAssetFiles")) {
    /**
     * Resolves the theme asset manifest into concrete URLs for one page
     * and audience. Theme-relative files (css/...) stay relative to the
     * theme root; site-level files (assets/...) resolve against the site
     * root because the theme directory does not carry its own copy.
     */
    function themeBuilderPreviewAssetFiles(string $theme, string $page, string $audience): array
    {
        $root = "core/temp/client/" . $theme;
        $siteRoot = defined("PATH") ? (string) PATH : dirname(__DIR__, 2);
        $manifest = themeBuilderAssetManifest($root . "/");

        $files = [];
        foreach (($manifest["base"] ?? []) as $file) {
            $files[] = $file;
        }
        foreach (($manifest["audience"][$audience] ?? []) as $file) {
            $files[] = $file;
        }

        $pageEntry = $manifest["pages"][$page] ?? [];
        if (is_array($pageEntry) && (isset($pageEntry["auth"]) || isset($pageEntry["guest"]))) {
            foreach (($pageEntry[$audience] ?? []) as $file) {
                $files[] = $file;
            }
        } elseif (is_array($pageEntry)) {
            foreach ($pageEntry as $file) {
                if (is_string($file)) {
                    $files[] = $file;
                }
            }
        }

        $resolved = [];
        foreach (array_unique($files) as $file) {
            $relative = ltrim((string) $file, "/");
            $themePath =
                $siteRoot . "/" . $root . "/" . $relative;
            if (is_file($themePath)) {
                $resolved[] = "/assets/" . rawurlencode($theme) . "/" . $relative;
            } else {
                // The base bootstrap/fontawesome files live at the site
                // root asset directory, exactly like the storefront.
                $resolved[] = "/" . $relative;
            }
        }
        return $resolved;
    }
}

if (!function_exists("themeBuilderRenderPreviewPane")) {
    /**
     * Renders one preview pane (html + css + assets) for a page/audience.
     *
     * @throws InvalidArgumentException PAGE_NOT_SUPPORTED
     * @throws RuntimeException LAYOUT_UNSUPPORTED|PREVIEW_MARKER_MISSING|PREVIEW_EMPTY
     */
    function themeBuilderRenderPreviewPane(
        \Twig\Environment $twig,
        string $theme,
        string $page,
        string $audience,
        ?array $layout,
        string $brandCss = "",
        array $extraData = []
    ): array {
        $resolved = themeBuilderResolvePageSlug($page);
        if ($resolved === null) {
            throw new InvalidArgumentException("PAGE_NOT_SUPPORTED");
        }
        $audience = $audience === "guest" ? "guest" : "auth";

        $registry = themeBuilderPages()[$resolved];
        $viewAs = is_string($extraData["viewAs"] ?? null) ? $extraData["viewAs"] : "default";
        unset($extraData["viewAs"]);
        $data = array_replace(themeBuilderPreviewData($resolved, $audience, $viewAs), $extraData);

        if ($resolved === "header") {
            if (isset($data["previewLogo"])) {
                // The preview Twig environment renders these values directly into HTML attributes.
                $data["site"]["logo"] = htmlspecialchars($data["previewLogo"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
            }
            $sectionVariable = "builder_header_sections";
            $overrideVariable = "builder_header_node_overrides";
        } elseif ($resolved === "footer") {
            $sectionVariable = "builder_footer_sections";
            $overrideVariable = "builder_footer_node_overrides";
        } else {
            $sectionVariable = "builder_sections";
            $overrideVariable = "builder_node_overrides";
        }

        $layoutCss = "";
        if ($layout !== null) {
            if (!themeBuilderIsRuntimeLayoutSupported($layout)) {
                throw new RuntimeException("LAYOUT_UNSUPPORTED");
            }
            $data[$sectionVariable] = renderBuilderSectionFragments($layout, $data, $twig, true);
            $data[$overrideVariable] = renderBuilderNodeOverrides($layout);
            $layoutCss = (string) renderBuilderLayoutCss($layout);
        }

        ob_start();
        $rendered = $twig->render($registry["template"], $data);
        $strayOutput = ob_get_clean();
        if (is_string($strayOutput) && trim($strayOutput) !== "") {
            error_log(
                "[builder:preview-renderer] Stray output for " . $registry["template"] . ": " .
                    substr($strayOutput, 0, 200)
            );
        }

        [$startMarker, $endMarker, $occurrence] = themeBuilderPreviewMarkers($resolved);
        $fragment = themeBuilderExtractMarkedFragment(
            (string) $rendered,
            $startMarker,
            $endMarker,
            $occurrence
        );
        if ($fragment === null) {
            throw new RuntimeException("PREVIEW_MARKER_MISSING");
        }
        if (trim($fragment) === "") {
            throw new RuntimeException("PREVIEW_EMPTY");
        }

        $combinedCss = trim($brandCss . "\n" . $layoutCss);

        return [
            "html" => themeBuilderPrepareTrustedPreviewHtml($fragment),
            "css" => $combinedCss,
            "assets" => themeBuilderPreviewAssetFiles($theme, $resolved, $audience),
            "body_class" => "bld-preview-" . $audience,
            "page" => $resolved,
            "audience" => $audience,
            "has_layout" => $layout !== null,
        ];
    }
}

if (!function_exists("themeBuilderPreviewInertDocument")) {
    /**
     * Builds an inert full HTML document from a rendered pane: no scripts,
     * no form submissions, no navigation, disabled controls, local
     * stylesheet URLs from the theme asset manifest only.
     */
    function themeBuilderPreviewInertDocument(array $pane, string $title): string
    {
        $html = (string) ($pane["html"] ?? "");
        $css = (string) ($pane["css"] ?? "");
        $bodyClass = (string) ($pane["body_class"] ?? "bld-preview-auth");
        $assets = is_array($pane["assets"] ?? null) ? $pane["assets"] : [];

        $document = new DOMDocument("1.0", "UTF-8");
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML(
                "<?xml encoding=\"UTF-8\"><html><body>" . $html . "</body></html>",
                LIBXML_NONET
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);

        // Remove active/embedded content entirely.
        foreach (["script", "iframe", "object", "embed", "base", "meta"] as $tag) {
            $nodes = $document->getElementsByTagName($tag);
            $remove = [];
            foreach ($nodes as $node) {
                if ($tag === "meta") {
                    $equiv = strtolower((string) $node->getAttribute("http-equiv"));
                    if ($equiv !== "") {
                        $remove[] = $node;
                    }
                } else {
                    $remove[] = $node;
                }
            }
            foreach ($remove as $node) {
                if ($node->parentNode) {
                    $node->parentNode->removeChild($node);
                }
            }
        }

        // Strip inline event handlers and srcdoc from every element.
        foreach ($xpath->query("//*") as $element) {
            if (!($element instanceof DOMElement)) {
                continue;
            }
            $attributes = [];
            foreach ($element->attributes as $attribute) {
                $attributes[] = $attribute->name;
            }
            foreach ($attributes as $name) {
                $lower = strtolower($name);
                if (strpos($lower, "on") === 0 || $lower === "srcdoc") {
                    $element->removeAttribute($name);
                }
            }
        }

        // Neutralize forms, controls and navigation.
        foreach ($document->getElementsByTagName("form") as $form) {
            $form->removeAttribute("action");
            $form->removeAttribute("method");
            $form->removeAttribute("target");
            $form->setAttribute("data-preview-form", "true");
        }
        foreach (["input", "select", "textarea", "button"] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $control) {
                $control->setAttribute("disabled", "disabled");
            }
        }
        foreach (["a", "area"] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $link) {
                $link->removeAttribute("href");
                $link->removeAttribute("target");
                $link->setAttribute("aria-disabled", "true");
            }
        }

        // Stylesheet links survive only when they are theme manifest files.
        $allowedAssets = [];
        foreach ($assets as $asset) {
            $allowedAssets[(string) $asset] = true;
        }
        $linkRemovals = [];
        foreach ($document->getElementsByTagName("link") as $link) {
            $rel = strtolower((string) $link->getAttribute("rel"));
            $href = (string) $link->getAttribute("href");
            $allowed = $rel === "stylesheet" && isset($allowedAssets[$href]);
            if (!$allowed) {
                $linkRemovals[] = $link;
            }
        }
        foreach ($linkRemovals as $link) {
            if ($link->parentNode) {
                $link->parentNode->removeChild($link);
            }
        }

        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
        $safeBodyClass = htmlspecialchars($bodyClass, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");

        $bodyHtml = "";
        foreach ($document->getElementsByTagName("body") as $body) {
            foreach ($body->childNodes as $child) {
                $bodyHtml .= $document->saveHTML($child);
            }
        }

        $linkTags = "";
        foreach ($assets as $asset) {
            $linkTags .= '<link rel="stylesheet" href="' .
                htmlspecialchars(
                    (string) $asset,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    "UTF-8"
                ) . '">' . "\n";
        }

        $neutralCss = str_ireplace("</style", "<\\/style", $css);
        $labelCss =
            ".bld-preview-label{position:sticky;top:0;z-index:2147483647;" .
            "background:#111827;color:#f5b942;font:600 12px/1.6 system-ui,sans-serif;" .
            "letter-spacing:.4px;padding:6px 12px;text-transform:uppercase;}";

        return "<!DOCTYPE html>\n" .
            '<html lang="en">' . "\n" .
            "<head>\n" .
            '<meta charset="utf-8">' . "\n" .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n" .
            "<title>" . $safeTitle . "</title>\n" .
            $linkTags .
            "<style>" . $labelCss . "\n" . $neutralCss . "</style>\n" .
            "</head>\n" .
            '<body class="' . $safeBodyClass . '">' . "\n" .
            '<div class="bld-preview-label">Preview with sample data</div>' . "\n" .
            $bodyHtml . "\n" .
            "</body>\n" .
            "</html>";
    }
}
