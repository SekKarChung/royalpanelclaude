<?php
declare(strict_types=1);

if (!function_exists("themeBuilderBuilderTableExists")) {
    /** Lightweight table probe used by optional builder features. */
    function themeBuilderBuilderTableExists($conn, string $table): bool
    {
        try {
            $databaseName = $conn->query("SELECT DATABASE()")->fetchColumn();
            $stmt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = :db
                   AND table_name = :table",
            );
            $stmt->execute(["db" => $databaseName, "table" => $table]);
            return (int) $stmt->fetchColumn() === 1;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists("themeBuilderPreviewSnapshotStatus")) {
    /**
     * Optional preview snapshot table availability (Step 5-F). Reported in
     * the boot payload without joining the global schemaReady gate.
     */
    function themeBuilderPreviewSnapshotStatus($conn): array
    {
        $table =
            defined("THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE")
                ? THEME_BUILDER_PREVIEW_SNAPSHOT_TABLE
                : "theme_builder_preview_snapshots";
        $ready = themeBuilderBuilderTableExists($conn, $table);
        return [
            "ready" => $ready,
            "reason" => $ready
                ? null
                : "Preview snapshots are unavailable until the " .
                    $table .
                    " migration is applied.",
        ];
    }
}

if (!function_exists("themeBuilderSchemaStatus")) {
    function themeBuilderSchemaStatus($conn): array
    {
        $missing = [];

        $requiredColumns = [
            "theme_layouts" => [
                "id",
                "theme_name",
                "page_slug",
                "schema_version",
                "layout_mode",
                "layout_json",
                "layout_css",
                "checksum",
                "validation_json",
                "status",
                "version",
                "updated_at",
            ],
            "theme_layout_versions" => [
                "id",
                "theme_name",
                "page_slug",
                "version",
                "schema_version",
                "layout_mode",
                "layout_json",
                "layout_css",
                "checksum",
                "published_at",
            ],
            "theme_builder_theme_settings" => [
                "id",
                "theme_name",
                "status",
                "version",
                "color_vars_json",
                "checksum",
                "updated_by",
                "updated_at",
                "published_by",
                "published_at",
            ],
            "theme_builder_theme_setting_versions" => [
                "id",
                "theme_name",
                "version",
                "color_vars_json",
                "checksum",
                "published_at",
            ],
            "theme_builder_schema_versions" => ["version", "applied_at"],
        ];

        $expectedUniqueIndexes = [
            "theme_layouts" => ["theme_name", "page_slug", "status"],
            "theme_layout_versions" => ["theme_name", "page_slug", "version"],
            "theme_builder_theme_settings" => ["theme_name", "status"],
            "theme_builder_theme_setting_versions" => ["theme_name", "version"],
        ];

        $databaseName = $conn->query("SELECT DATABASE()")->fetchColumn();

        foreach ($requiredColumns as $table => $columns) {
            $stmt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = :db
                   AND table_name = :table",
            );
            $stmt->execute(["db" => $databaseName, "table" => $table]);
            if ((int) $stmt->fetchColumn() !== 1) {
                $missing[] = $table;
                continue;
            }

            $colStmt = $conn->prepare(
                "SELECT COLUMN_NAME
                 FROM information_schema.columns
                 WHERE table_schema = :db
                   AND table_name = :table",
            );
            $colStmt->execute(["db" => $databaseName, "table" => $table]);
            $existingColumns = $colStmt->fetchAll(\PDO::FETCH_COLUMN);

            foreach ($columns as $column) {
                if (!in_array($column, $existingColumns, true)) {
                    $missing[] = $table . "." . $column;
                }
            }

            if (isset($expectedUniqueIndexes[$table])) {
                $idxStmt = $conn->prepare(
                    "SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) as cols
                     FROM information_schema.statistics
                     WHERE table_schema = :db
                       AND table_name = :table
                       AND NON_UNIQUE = 0
                     GROUP BY INDEX_NAME",
                );
                $idxStmt->execute(["db" => $databaseName, "table" => $table]);
                $existingIndexes = [];
                while ($row = $idxStmt->fetch(\PDO::FETCH_ASSOC)) {
                    $cols = explode(",", $row["cols"]);
                    $existingIndexes[] = $cols;
                }

                $expected = $expectedUniqueIndexes[$table];
                $found = false;
                foreach ($existingIndexes as $indexCols) {
                    if ($indexCols === $expected) {
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    $missing[] =
                        $table . "@unique(" . implode(",", $expected) . ")";
                }
            }
        }

        $version = 0;
        if (!in_array("theme_builder_schema_versions", $missing, true)) {
            $versionStmt = $conn->query(
                "SELECT COALESCE(MAX(version), 0)
                 FROM theme_builder_schema_versions",
            );
            $version = (int) $versionStmt->fetchColumn();
        }

        $missing = array_unique($missing);
        sort($missing);

        return [
            "ready" =>
                $missing === [] && $version >= THEME_BUILDER_SCHEMA_VERSION,
            "version" => $version,
            "missing" => $missing,
        ];
    }
}
