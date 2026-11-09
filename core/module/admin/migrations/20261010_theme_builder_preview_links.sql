-- Theme builder: short-lived storefront draft-preview links.
CREATE TABLE IF NOT EXISTS theme_builder_preview_links (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    theme_name VARCHAR(100) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tbpl_hash (token_hash),
    KEY idx_tbpl_theme_exp (theme_name, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
