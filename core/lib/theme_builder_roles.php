<?php
declare(strict_types=1);

// Roles and activity log for the Theme Builder (Phase 6.2 and 6.3).
// Every helper degrades safely when the migration has not been applied yet.

if (!function_exists("themeBuilderRolesReady")) {
    /** True once migration 20261111_builder_roles_and_activity has run. */
    function themeBuilderRolesReady($conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        try {
            $stmt = $conn->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'theme_builder_activity'",
            );
            $tableReady = (int) $stmt->fetchColumn() === 1;
            $stmt = $conn->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'builder_role'",
            );
            $columnReady = (int) $stmt->fetchColumn() === 1;
            $ready = $tableReady && $columnReady;
        } catch (Throwable $e) {
            $ready = false;
        }
        return $ready;
    }
}

if (!function_exists("themeBuilderCanPublish")) {
    /**
     * Owners (no role set) and admins can publish. A 'designer' can edit and
     * save privately but cannot publish. Before the migration everyone can.
     */
    function themeBuilderCanPublish($conn, array $user): bool
    {
        if (!themeBuilderRolesReady($conn)) {
            return true;
        }
        $clientId = isset($user["client_id"]) ? (int) $user["client_id"] : 0;
        if ($clientId <= 0) {
            return true;
        }
        try {
            $stmt = $conn->prepare("SELECT builder_role FROM clients WHERE client_id = :id LIMIT 1");
            $stmt->execute(["id" => $clientId]);
            $role = $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
        return $role !== "designer";
    }
}

if (!function_exists("themeBuilderLogActivity")) {
    /**
     * Records one builder action. Call inside the same transaction as the change.
     * Silently does nothing before the migration, so publishing never fails here.
     */
    function themeBuilderLogActivity($conn, string $theme, ?string $page, string $action, ?int $clientId, string $detail = ""): void
    {
        if (!themeBuilderRolesReady($conn)) {
            return;
        }
        $stmt = $conn->prepare(
            "INSERT INTO theme_builder_activity (theme_name, page_slug, action, client_id, detail, created_at)
             VALUES (:theme, :page, :action, :client, :detail, NOW())",
        );
        $stmt->execute([
            "theme" => $theme,
            "page" => $page,
            "action" => substr($action, 0, 32),
            "client" => $clientId,
            "detail" => substr($detail, 0, 255),
        ]);
    }
}
