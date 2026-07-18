-- Theme Builder V6 migration
-- Adds fine-grained node content and attribute overrides inside layout_json.

ALTER TABLE theme_layouts
    MODIFY COLUMN schema_version INT NOT NULL DEFAULT 6,
    MODIFY COLUMN layout_mode VARCHAR(64) NOT NULL
        DEFAULT 'section-slots-with-node-overrides';

INSERT INTO theme_builder_schema_versions (version, applied_at)
VALUES (6, NOW())
ON DUPLICATE KEY UPDATE applied_at = VALUES(applied_at);
