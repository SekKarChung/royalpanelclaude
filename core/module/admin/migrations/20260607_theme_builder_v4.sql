-- Theme Builder V4 migration
-- Updates default column values for new schema version.
-- Existing schema 3 rows remain unchanged.

ALTER TABLE theme_layouts
    MODIFY COLUMN schema_version INT NOT NULL DEFAULT 4,
    MODIFY COLUMN layout_mode VARCHAR(64) NOT NULL
        DEFAULT 'section-patches-with-base-overrides';

ALTER TABLE theme_layout_versions
    MODIFY COLUMN layout_mode VARCHAR(64) NOT NULL;
