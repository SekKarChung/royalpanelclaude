-- Theme builder: immutable read-only preview snapshots for phone links.
-- Separate from theme_builder_preview_links because those legacy tokens lack
-- snapshot and page binding and must never activate draft rendering.
CREATE TABLE IF NOT EXISTS theme_builder_preview_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    theme_name VARCHAR(100) NOT NULL,
    page_slug VARCHAR(100) NOT NULL,
    audience VARCHAR(5) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    layout_checksum CHAR(64) DEFAULT NULL,
    brand_checksum CHAR(64) DEFAULT NULL,
    document_html MEDIUMTEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tbps_hash (token_hash),
    KEY idx_tbps_theme_exp (theme_name, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
