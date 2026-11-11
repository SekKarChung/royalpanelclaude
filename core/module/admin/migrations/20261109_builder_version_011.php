<?php
function migration_20261109_builder_version_011(PDO $conn): void
{
    require_once __DIR__.'/../../../lib/theme_builder_validator.php';
    require_once __DIR__.'/../../../lib/theme_builder_schema.php';
    $status=themeBuilderSchemaStatus($conn);
    require_once __DIR__.'/index_cleanup_helpers.php';
    if (!builderLayoutIndexesReady($conn)) throw new RuntimeException('Builder unique indexes require repair before recording the schema version.');
    if ($status['missing'] !== []) throw new RuntimeException('Builder schema requires repair: '.implode(', ',$status['missing']));
    $stmt=$conn->prepare('INSERT IGNORE INTO theme_builder_schema_versions (version,applied_at) VALUES (:version,NOW())');
    $stmt->execute(['version'=>THEME_BUILDER_SCHEMA_VERSION]);
}
