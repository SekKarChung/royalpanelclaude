-- Theme Builder V5 migration
-- Changes layout CSS columns to MEDIUMTEXT, updates schema version to 5,
-- adds theme_builder_theme_settings table, and fixes version calculation.

ALTER TABLE theme_layouts
    MODIFY COLUMN schema_version INT NOT NULL DEFAULT 5,
    MODIFY COLUMN layout_mode VARCHAR(64) NOT NULL
        DEFAULT 'section-slots-with-base-overrides',
    MODIFY COLUMN layout_css MEDIUMTEXT DEFAULT NULL;

ALTER TABLE theme_layout_versions
    MODIFY COLUMN layout_mode VARCHAR(64) NOT NULL,
    MODIFY COLUMN layout_css MEDIUMTEXT DEFAULT NULL;

CREATE TABLE IF NOT EXISTS theme_builder_theme_settings (
    theme_name VARCHAR(100) NOT NULL,
    color_vars_json LONGTEXT NOT NULL,
    checksum CHAR(64) NOT NULL,
    updated_by INT DEFAULT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (theme_name)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

UPDATE theme_layouts AS published
JOIN (
    SELECT theme_name, page_slug, MAX(version) AS max_version
    FROM theme_layout_versions
    GROUP BY theme_name, page_slug
) AS history
  ON history.theme_name = published.theme_name
 AND history.page_slug = published.page_slug
SET published.version = GREATEST(published.version, history.max_version)
WHERE published.status = 'published';

CREATE TABLE IF NOT EXISTS theme_builder_schema_versions (
    version INT NOT NULL,
    applied_at DATETIME NOT NULL,
    PRIMARY KEY (version)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

INSERT INTO theme_builder_schema_versions (version, applied_at)
VALUES (5, NOW())
ON DUPLICATE KEY UPDATE applied_at = VALUES(applied_at);
