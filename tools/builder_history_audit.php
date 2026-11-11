<?php
declare(strict_types=1);
/** Read-only comparison; do not invent or overwrite historical publication data. */
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--check' || count($argv)!==2) {
    fwrite(STDERR, "Usage: php tools/builder_history_audit.php --check\n"); exit(2);
}
foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $field) {
    if (getenv($field) === false || ($field !== 'DB_PASS' && getenv($field) === '')) { fwrite(STDERR, "Explicit database environment required.\n"); exit(2); }
}
$host=getenv('DB_HOST'); $name=getenv('DB_NAME');
if (strpbrk($host.$name, ";\r\n") !== false) { fwrite(STDERR, "Invalid database configuration.\n"); exit(2); }
try {
    $db=new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4",getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $queries=[
        'Published layouts missing matching history' => "SELECT COUNT(*) FROM theme_layouts p LEFT JOIN theme_layout_versions h ON h.theme_name=p.theme_name AND h.page_slug=p.page_slug AND h.version=p.version WHERE p.status='published' AND h.id IS NULL",
        'Published layouts differing from matching history' => "SELECT COUNT(*) FROM theme_layouts p JOIN theme_layout_versions h ON h.theme_name=p.theme_name AND h.page_slug=p.page_slug AND h.version=p.version WHERE p.status='published' AND (NOT (BINARY p.checksum <=> BINARY h.checksum) OR NOT (BINARY p.layout_json <=> BINARY h.layout_json) OR NOT (BINARY p.layout_css <=> BINARY h.layout_css) OR p.schema_version<>h.schema_version OR BINARY p.layout_mode<>BINARY h.layout_mode)",
        'Published layouts with later history' => "SELECT COUNT(*) FROM theme_layouts p WHERE p.status='published' AND EXISTS (SELECT 1 FROM theme_layout_versions h WHERE h.theme_name=p.theme_name AND h.page_slug=p.page_slug AND h.version>p.version)",
        'Published settings missing matching history' => "SELECT COUNT(*) FROM theme_builder_theme_settings p LEFT JOIN theme_builder_theme_setting_versions h ON h.theme_name=p.theme_name AND h.version=p.version WHERE p.status='published' AND h.id IS NULL",
        'Published settings differing from matching history' => "SELECT COUNT(*) FROM theme_builder_theme_settings p JOIN theme_builder_theme_setting_versions h ON h.theme_name=p.theme_name AND h.version=p.version WHERE p.status='published' AND (NOT (BINARY p.checksum <=> BINARY h.checksum) OR NOT (BINARY p.color_vars_json <=> BINARY h.color_vars_json))",
        'Published settings with later history' => "SELECT COUNT(*) FROM theme_builder_theme_settings p WHERE p.status='published' AND EXISTS (SELECT 1 FROM theme_builder_theme_setting_versions h WHERE h.theme_name=p.theme_name AND h.version>p.version)",
    ];
    $issues=0;
    foreach ($queries as $label=>$sql) { $count=(int)$db->query($sql)->fetchColumn(); echo "{$label}: {$count}\n"; $issues+=$count; }
    if ($issues>0) { fwrite(STDERR, "Publication history requires review; no records were changed.\n"); exit(1); }
    echo "Builder publication history check passed\n";
} catch (Throwable $e) { fwrite(STDERR, "Builder history check failed; verify database access and schema.\n"); exit(1); }
