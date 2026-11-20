<?php
/** Install the AI auto-blog tables: model connections, schedules and the run log. */

function aiBlogTablesReady(PDO $conn): bool
{
    $required = [
        'ai_blog_providers' => ['id', 'label', 'provider', 'base_url', 'api_key_enc', 'text_model', 'image_model', 'status', 'created_at'],
        'ai_blog_campaigns' => ['id', 'name', 'status', 'text_provider_id', 'image_provider_id', 'niche', 'topics', 'keywords', 'language', 'tone', 'word_count', 'faq_count', 'featured_image', 'inline_images', 'image_style', 'category_ids', 'publish_status', 'custom_instructions', 'frequency', 'run_time', 'weekdays', 'month_day', 'interval_hours', 'next_run_at', 'last_run_at', 'topic_cursor', 'fail_count', 'created_at'],
        'ai_blog_runs' => ['id', 'campaign_id', 'trigger_type', 'status', 'topic', 'post_id', 'text_model', 'image_model', 'images_made', 'note', 'started_at', 'finished_at'],
    ];
    $query = $conn->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
    foreach ($required as $table => $columns) {
        $query->execute([$table]);
        $existing = $query->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff($columns, $existing) !== []) return false;
    }
    return true;
}

function migration_20261202_ai_blog(PDO $conn): void
{
    $conn->exec("CREATE TABLE IF NOT EXISTS `ai_blog_providers` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `label` varchar(100) NOT NULL,
      `provider` varchar(30) NOT NULL,
      `base_url` varchar(255) DEFAULT NULL,
      `api_key_enc` text NOT NULL,
      `text_model` varchar(120) DEFAULT NULL,
      `image_model` varchar(120) DEFAULT NULL,
      `status` tinyint(1) NOT NULL DEFAULT 1,
      `created_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    $conn->exec("CREATE TABLE IF NOT EXISTS `ai_blog_campaigns` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(150) NOT NULL,
      `status` enum('active','paused') NOT NULL DEFAULT 'active',
      `text_provider_id` int(11) NOT NULL,
      `image_provider_id` int(11) DEFAULT NULL,
      `niche` varchar(255) DEFAULT NULL,
      `topics` text DEFAULT NULL,
      `keywords` text DEFAULT NULL,
      `language` varchar(60) NOT NULL DEFAULT 'English',
      `tone` varchar(60) NOT NULL DEFAULT 'Friendly and professional',
      `word_count` int(11) NOT NULL DEFAULT 1000,
      `faq_count` tinyint(4) NOT NULL DEFAULT 4,
      `featured_image` tinyint(1) NOT NULL DEFAULT 1,
      `inline_images` tinyint(4) NOT NULL DEFAULT 0,
      `image_style` varchar(255) DEFAULT NULL,
      `category_ids` varchar(255) DEFAULT NULL,
      `publish_status` enum('published','draft') NOT NULL DEFAULT 'published',
      `custom_instructions` text DEFAULT NULL,
      `frequency` enum('daily','weekly','monthly','custom') NOT NULL DEFAULT 'daily',
      `run_time` char(5) NOT NULL DEFAULT '09:00',
      `weekdays` varchar(20) DEFAULT NULL,
      `month_day` tinyint(4) NOT NULL DEFAULT 1,
      `interval_hours` int(11) NOT NULL DEFAULT 24,
      `next_run_at` int(10) unsigned NOT NULL DEFAULT 0,
      `last_run_at` int(10) unsigned DEFAULT NULL,
      `topic_cursor` int(11) NOT NULL DEFAULT 0,
      `fail_count` int(11) NOT NULL DEFAULT 0,
      `created_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_ai_blog_due` (`status`,`next_run_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    $conn->exec("CREATE TABLE IF NOT EXISTS `ai_blog_runs` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `campaign_id` int(11) NOT NULL,
      `trigger_type` varchar(10) NOT NULL DEFAULT 'schedule',
      `status` enum('running','success','failed') NOT NULL DEFAULT 'running',
      `topic` varchar(255) DEFAULT NULL,
      `post_id` int(11) DEFAULT NULL,
      `text_model` varchar(120) DEFAULT NULL,
      `image_model` varchar(120) DEFAULT NULL,
      `images_made` tinyint(4) NOT NULL DEFAULT 0,
      `note` text DEFAULT NULL,
      `started_at` datetime NOT NULL,
      `finished_at` datetime DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_ai_blog_runs_campaign` (`campaign_id`),
      KEY `idx_ai_blog_runs_post` (`post_id`),
      KEY `idx_ai_blog_runs_started` (`started_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    if (!aiBlogTablesReady($conn)) throw new RuntimeException('Existing ai_blog tables differ from the supported schema; inspect them before retrying.');
}
