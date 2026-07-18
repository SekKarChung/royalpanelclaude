-- Theme Builder V7 stabilization migration.

ALTER TABLE theme_layouts
    MODIFY COLUMN schema_version INT NOT NULL DEFAULT 7,
    MODIFY COLUMN layout_mode VARCHAR(64) NOT NULL
        DEFAULT 'section-slots-with-node-overrides-v2';

ALTER TABLE theme_builder_theme_settings
    DROP PRIMARY KEY,
    ADD COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST,
    ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'published' AFTER theme_name,
    ADD COLUMN version INT NOT NULL DEFAULT 0 AFTER status,
    ADD COLUMN published_by INT DEFAULT NULL AFTER updated_by,
    ADD COLUMN published_at DATETIME DEFAULT NULL AFTER updated_at,
    ADD PRIMARY KEY (id),
    ADD UNIQUE KEY uq_builder_theme_settings_status (theme_name, status),
    ADD KEY idx_builder_theme_settings_theme (theme_name);

UPDATE theme_builder_theme_settings
SET status = 'published',
    version = CASE WHEN version < 1 THEN 1 ELSE version END,
    published_by = COALESCE(published_by, updated_by),
    published_at = COALESCE(published_at, updated_at);

CREATE TABLE IF NOT EXISTS theme_builder_theme_setting_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    theme_name VARCHAR(100) NOT NULL,
    version INT NOT NULL,
    color_vars_json LONGTEXT NOT NULL,
    checksum CHAR(64) NOT NULL,
    published_by INT DEFAULT NULL,
    published_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_builder_theme_setting_version (theme_name, version),
    KEY idx_builder_theme_setting_theme (theme_name)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

INSERT INTO theme_builder_theme_setting_versions
    (theme_name, version, color_vars_json, checksum, published_by, published_at)
SELECT
    theme_name,
    version,
    color_vars_json,
    checksum,
    published_by,
    published_at
FROM theme_builder_theme_settings
WHERE status = 'published'
ON DUPLICATE KEY UPDATE
    color_vars_json = VALUES(color_vars_json),
    checksum = VALUES(checksum),
    published_by = VALUES(published_by),
    published_at = VALUES(published_at);

INSERT INTO theme_builder_schema_versions (version, applied_at)
VALUES (7, NOW())
ON DUPLICATE KEY UPDATE applied_at = VALUES(applied_at);
