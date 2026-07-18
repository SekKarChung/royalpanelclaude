ALTER TABLE theme_layouts
    ADD COLUMN schema_version INT NOT NULL DEFAULT 2 AFTER page_slug,
    ADD COLUMN layout_mode VARCHAR(40) NOT NULL DEFAULT 'full-layout' AFTER schema_version,
    ADD COLUMN checksum CHAR(64) DEFAULT NULL AFTER layout_css,
    ADD COLUMN validation_json LONGTEXT DEFAULT NULL AFTER checksum,
    ADD COLUMN published_by INT DEFAULT NULL AFTER published_at;

CREATE TABLE IF NOT EXISTS theme_layout_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    theme_name VARCHAR(100) NOT NULL,
    page_slug VARCHAR(50) NOT NULL,
    version INT NOT NULL,
    schema_version INT NOT NULL,
    layout_mode VARCHAR(40) NOT NULL,
    layout_json LONGTEXT NOT NULL,
    layout_html LONGTEXT DEFAULT NULL,
    layout_css TEXT DEFAULT NULL,
    checksum CHAR(64) NOT NULL,
    published_by INT DEFAULT NULL,
    published_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY idx_theme_page_version (theme_name, page_slug, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
