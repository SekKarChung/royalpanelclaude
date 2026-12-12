<?php
declare(strict_types=1);

// Logo and favicon as private changes (Theme Builder redesign, Phase 2.1).
// The draft settings row carries the pending image paths. The live images stay
// in the global settings row, which the storefront reads, so visitors see a
// new logo only after the brand is published.

if (!function_exists("themeBuilderBrandImageColumnsReady")) {
    /**
     * True once migration 20261110_brand_image_drafts has added the columns.
     * Until then the builder keeps its previous, live-only image behaviour.
     */
    function themeBuilderBrandImageColumnsReady($conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        try {
            $stmt = $conn->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'theme_builder_theme_settings'
                   AND COLUMN_NAME IN ('brand_logo_draft', 'brand_favicon_draft')",
            );
            $ready = (int) $stmt->fetchColumn() === 2;
        } catch (Throwable $e) {
            $ready = false;
        }
        return $ready;
    }
}

if (!function_exists("themeBuilderBrandDraftImages")) {
    /**
     * Pending image paths from a draft row. Null keeps the live image. An empty path restores a version without an image.
     */
    function themeBuilderBrandDraftImages(?array $draftRow): array
    {
        $logo = $draftRow["brand_logo_draft"] ?? null;
        $favicon = $draftRow["brand_favicon_draft"] ?? null;
        return [
            "logo" => is_string($logo) ? $logo : null,
            "favicon" => is_string($favicon) ? $favicon : null,
        ];
    }
}

// The colour checksum alone stays unchanged on a logo-only upload. Keep the
// stored checksum compatible with published settings and version history.
function themeBuilderStyleRevision(?array $draft): string
{
    return hash("sha256", json_encode([
        $draft["checksum"] ?? null,
        themeBuilderBrandDraftImages($draft),
    ], JSON_THROW_ON_ERROR));
}

function themeBuilderStyleChanged(array $input, ?array $draft): bool
{
    // Older clients only send the colour checksum.
    return array_key_exists("expected_style_revision", $input) &&
        (!is_string($input["expected_style_revision"]) ||
            !hash_equals(themeBuilderStyleRevision($draft), $input["expected_style_revision"]));
}

if (!function_exists("themeBuilderBrandImagesPending")) {
    /**
     * True when a draft image differs from the live image in the settings row.
     */
    function themeBuilderBrandImagesPending(?array $draftRow, string $liveLogo, string $liveFavicon): bool
    {
        $draft = themeBuilderBrandDraftImages($draftRow);
        if ($draft["logo"] !== null && $draft["logo"] !== $liveLogo) {
            return true;
        }
        if ($draft["favicon"] !== null && $draft["favicon"] !== $liveFavicon) {
            return true;
        }
        return false;
    }
}

if (!function_exists("themeBuilderBrandLiveImages")) {
    /**
     * The live logo and favicon paths from the global settings row.
     */
    function themeBuilderBrandLiveImages($conn): array
    {
        try {
            $row = $conn->query(
                "SELECT site_logo, favicon FROM settings WHERE id = 1 LIMIT 1",
            )->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $row = false;
        }
        return [
            "logo" => is_array($row) ? (string) ($row["site_logo"] ?? "") : "",
            "favicon" => is_array($row) ? (string) ($row["favicon"] ?? "") : "",
        ];
    }
}

/** Resolve logo URLs for the two header previews, including installations without image drafts. */
function themeBuilderHeaderPreviewLogos($conn, string $theme, string $page): array
{
    if ($page !== "header") {
        return ["live" => "", "draft" => ""];
    }
    $live = themeBuilderBrandLiveImages($conn)["logo"];
    $draft = $live;
    if (themeBuilderBrandImageColumnsReady($conn)) {
        $stmt = $conn->prepare(
            "SELECT brand_logo_draft FROM theme_builder_theme_settings
             WHERE theme_name = :theme AND status = 'draft' LIMIT 1"
        );
        $stmt->execute(["theme" => $theme]);
        $path = $stmt->fetchColumn();
        if (is_string($path)) {
            $draft = $path;
        }
    }
    $url = static function (string $path): string {
        if ($path === "" || preg_match('~^https?://~i', $path)) {
            return $path;
        }
        return site_url(ltrim($path, "/"));
    };
    return ["live" => $url($live), "draft" => $url($draft)];
}
