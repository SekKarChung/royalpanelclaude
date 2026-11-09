<?php
declare(strict_types=1);

// Short-lived, read-only preview snapshots that let an admin look at a rendered
// page (for example on a phone) without signing in. Each token resolves to an
// immutable inert HTML document captured at creation time, so later draft edits
// cannot change what a shared link shows.
// Only a SHA-256 hash of each token is stored, so a database leak cannot be
// turned back into working links.

require_once __DIR__ . "/theme_builder_pages.php";

if (!defined("THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE")) {
    define("THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE", "theme_builder_preview_snapshots");
}

if (!defined("THEME_BUILDER_PREVIEW_SNAPSHOT_MAX_BYTES")) {
    define("THEME_BUILDER_PREVIEW_SNAPSHOT_MAX_BYTES", 2 * 1024 * 1024);
}

if (!function_exists("themeBuilderPreviewSnapshotFind")) {
    /**
     * Resolves an unexpired snapshot by plain token.
     * Returns null for malformed or expired tokens; never renders anything.
     * $conn is PDO or the app's LoggedPDO wrapper (both expose prepare()).
     */
    function themeBuilderPreviewSnapshotFind($conn, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $stmt = $conn->prepare(
            'SELECT theme_name, page_slug, audience, document_html, expires_at,
                    layout_checksum, brand_checksum
             FROM ' . THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE . '
             WHERE token_hash = :hash AND expires_at > NOW() LIMIT 1',
        );
        $stmt->execute(['hash' => hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}

if (!function_exists("themeBuilderPreviewSnapshotCreate")) {
    /**
     * Stores an immutable preview snapshot and returns the plain token
     * (48 lowercase hex characters). $snapshot accepts:
     *   theme, page, audience, html, layout_checksum, brand_checksum
     * The table must be provisioned by the migration; this request path never
     * creates schema and fails with a PDOException when the table is missing.
     */
    function themeBuilderPreviewSnapshotCreate(
        $conn,
        array $snapshot,
        int $ttlSeconds = 1800,
    ): string {
        $theme = trim((string) ($snapshot["theme"] ?? ""));
        $page = themeBuilderResolvePageSlug($snapshot["page"] ?? "");
        $audience = (string) ($snapshot["audience"] ?? "");
        $html = (string) ($snapshot["html"] ?? "");

        if ($theme === "") {
            throw new InvalidArgumentException("SNAPSHOT_THEME_REQUIRED");
        }
        if ($page === null) {
            throw new InvalidArgumentException("SNAPSHOT_PAGE_UNSUPPORTED");
        }
        if ($audience !== "auth" && $audience !== "guest") {
            throw new InvalidArgumentException("SNAPSHOT_AUDIENCE_INVALID");
        }
        if ($html === "") {
            throw new InvalidArgumentException("SNAPSHOT_EMPTY_DOCUMENT");
        }
        if (strlen($html) > THEME_BUILDER_PREVIEW_SNAPSHOT_MAX_BYTES) {
            throw new InvalidArgumentException("SNAPSHOT_DOCUMENT_TOO_LARGE");
        }

        $ttlSeconds = max(60, min(3600, $ttlSeconds));
        $token = bin2hex(random_bytes(24));

        $conn->beginTransaction();
        try {
            // Housekeeping: drop every expired snapshot for every theme.
            $conn->exec(
                "DELETE FROM " . THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE . "
                 WHERE expires_at <= NOW()",
            );

            $insert = $conn->prepare(
                "INSERT INTO " . THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE . "
                    (theme_name, page_slug, audience, token_hash,
                     layout_checksum, brand_checksum, document_html,
                     expires_at, created_at)
                 VALUES (:theme, :page, :audience, :hash,
                         :layout_checksum, :brand_checksum, :html,
                         DATE_ADD(NOW(), INTERVAL " . $ttlSeconds . " SECOND),
                         NOW())",
            );
            $insert->execute([
                "theme" => $theme,
                "page" => $page,
                "audience" => $audience,
                "hash" => hash("sha256", $token),
                "layout_checksum" =>
                    isset($snapshot["layout_checksum"]) &&
                    is_string($snapshot["layout_checksum"])
                        ? $snapshot["layout_checksum"]
                        : null,
                "brand_checksum" =>
                    isset($snapshot["brand_checksum"]) &&
                    is_string($snapshot["brand_checksum"])
                        ? $snapshot["brand_checksum"]
                        : null,
                "html" => $html,
            ]);

            // Retention cap: keep at most 20 snapshots per theme (newest first).
            $idsStmt = $conn->prepare(
                "SELECT id FROM " . THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE . "
                 WHERE theme_name = :theme ORDER BY id DESC",
            );
            $idsStmt->execute(["theme" => $theme]);
            $ids = $idsStmt->fetchAll(PDO::FETCH_COLUMN);
            $excess = array_slice($ids, 20);
            if ($excess) {
                $placeholders = implode(
                    ",",
                    array_fill(0, count($excess), "?"),
                );
                $delete = $conn->prepare(
                    "DELETE FROM " . THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE . "
                     WHERE id IN (" . $placeholders . ")",
                );
                $delete->execute(
                    array_map("intval", array_values($excess)),
                );
            }

            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            throw $e;
        }

        return $token;
    }
}

if (!function_exists("themeBuilderPreviewLinkIsValid")) {
    /**
     * Legacy compatibility probe. Delegates to the snapshot lookup and reports
     * whether an unexpired snapshot exists for this token; legacy tokens in the
     * old theme_builder_preview_links table never activate draft rendering.
     */
    function themeBuilderPreviewLinkIsValid(
        $conn,
        string $theme,
        string $token,
    ): bool {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return false;
        }
        if (!($conn instanceof PDO) && !is_object($conn)) {
            return false;
        }
        try {
            return themeBuilderPreviewSnapshotFind($conn, $token) !== null;
        } catch (Throwable $e) {
            // Table missing or database error: treat as "not valid".
            return false;
        }
    }
}
