CREATE TABLE clients (client_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, password VARCHAR(255) NOT NULL, balance DECIMAL(20,8) NOT NULL DEFAULT 0) ENGINE=InnoDB;
CREATE TABLE reset_log (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, token VARCHAR(225) NOT NULL UNIQUE, type INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE verify_log (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, token VARCHAR(225) NOT NULL UNIQUE, type INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE settings (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO settings (id) VALUES (1);
CREATE TABLE payment_methods (id INT NOT NULL PRIMARY KEY, method_get VARCHAR(255) NOT NULL, method_type INT NOT NULL) ENGINE=InnoDB;
INSERT INTO clients (password,balance) VALUES ('synthetic-hash',123.45678901);
INSERT INTO reset_log (client_id,token,type) VALUES (1,'synthetic-historical',1);
INSERT INTO verify_log (client_id,token,type) VALUES (1,'synthetic-verification',1);
INSERT INTO payment_methods VALUES (9,'2checkout',2);
INSERT INTO payment_methods VALUES (10,'PerfectMoney',2);
INSERT INTO payment_methods VALUES (11,'other',2);

CREATE TABLE payments (payment_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, payment_method INT NOT NULL, payment_amount DECIMAL(20,8) NOT NULL, payment_status ENUM('1','2','3') NOT NULL DEFAULT '1') ENGINE=InnoDB;
INSERT INTO payments (payment_method,payment_amount) VALUES (44,12.34567890);

ALTER TABLE clients ADD spent DOUBLE NOT NULL DEFAULT 0, ADD balance_type ENUM('1','2') NOT NULL DEFAULT '2', ADD debit_limit DOUBLE NOT NULL DEFAULT 0, ADD apikey VARCHAR(64) NULL;
CREATE TABLE orders (order_charge DOUBLE NULL, order_profit DOUBLE NULL, api_charge DOUBLE NULL, api_currencycharge DOUBLE NOT NULL DEFAULT 1, dripfeed_totalcharges DOUBLE NULL);
INSERT INTO orders (order_charge, order_profit, api_charge, api_currencycharge, dripfeed_totalcharges) VALUES (12.34567891, 2.125, 10.5, 1, NULL);
ALTER TABLE orders ADD `order_quantity` DOUBLE NULL, ADD `dripfeed_id` DOUBLE NULL, ADD `subscriptions_id` DOUBLE NULL, ADD `dripfeed_runs` DOUBLE NULL, ADD `dripfeed_delivery` DOUBLE NULL, ADD `dripfeed_interval` DOUBLE NULL, ADD `dripfeed_totalquantity` DOUBLE NULL, ADD `order_start` DOUBLE NULL, ADD `order_finish` DOUBLE NULL, ADD `order_remains` DOUBLE NULL, ADD `subscriptions_posts` DOUBLE NULL, ADD `subscriptions_delivery` DOUBLE NULL, ADD `subscriptions_delay` DOUBLE NULL, ADD `subscriptions_min` DOUBLE NULL, ADD `subscriptions_max` DOUBLE NULL;
UPDATE orders SET order_quantity=123, order_start=7, order_remains=116;
CREATE TABLE services (service_price DOUBLE NOT NULL DEFAULT 0);
ALTER TABLE orders ADD client_id INT NOT NULL DEFAULT 0, ADD api_orderid INT, ADD order_create DATETIME, ADD dripfeed INT, ADD subscriptions_type INT, ADD order_status INT, ADD subscriptions_parentid INT;
CREATE TABLE clients_price (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, service_id INT NOT NULL, service_price DOUBLE NOT NULL) ENGINE=InnoDB;
INSERT INTO clients_price (client_id,service_id,service_price) VALUES (9,9,0.12345678);
CREATE TABLE payments_bonus (bonus_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, bonus_method INT NOT NULL, bonus_from DECIMAL(20,8) NOT NULL, bonus_amount DECIMAL(20,8) NOT NULL) ENGINE=InnoDB;
INSERT INTO payments_bonus (bonus_method,bonus_from,bonus_amount) VALUES (43,0,10);
ALTER TABLE orders ADD KEY client_id (client_id), ADD KEY idx_orders_client (client_id), ADD KEY api_orderid (api_orderid), ADD KEY idx_orders_api_orderid (api_orderid), ADD KEY idx_orders_created (order_create), ADD KEY idx_orders_create (order_create), ADD KEY idx_orders_flags (dripfeed,subscriptions_type), ADD KEY idx_orders_dripfeed_substype (dripfeed,subscriptions_type), ADD KEY idx_orders_status_created (order_status,order_create), ADD KEY idx_orders_status_create (order_status,order_create), ADD KEY idx_subs_parentid (subscriptions_parentid), ADD KEY idx_subscriptions_parentid (subscriptions_parentid);
ALTER TABLE payments ADD client_id INT, ADD KEY client_id (client_id), ADD KEY idx_payments_client (client_id);


CREATE TABLE IF NOT EXISTS `theme_builder_preview_links` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `theme_name` varchar(100) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tbpl_hash` (`token_hash`),
  KEY `idx_tbpl_theme_exp` (`theme_name`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `theme_builder_preview_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `theme_name` varchar(100) NOT NULL,
  `page_slug` varchar(100) NOT NULL,
  `audience` varchar(5) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `layout_checksum` char(64) DEFAULT NULL,
  `brand_checksum` char(64) DEFAULT NULL,
  `document_html` mediumtext NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tbps_hash` (`token_hash`),
  KEY `idx_tbps_theme_exp` (`theme_name`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `theme_builder_schema_versions` (
  `version` int(11) NOT NULL,
  `applied_at` datetime NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `theme_builder_theme_setting_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `theme_name` varchar(100) NOT NULL,
  `version` int(11) NOT NULL,
  `color_vars_json` longtext NOT NULL,
  `checksum` char(64) NOT NULL,
  `published_by` int(11) DEFAULT NULL,
  `published_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_builder_theme_setting_version` (`theme_name`,`version`),
  KEY `idx_builder_theme_setting_theme` (`theme_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `theme_builder_theme_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `theme_name` varchar(100) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'published',
  `version` int(11) NOT NULL DEFAULT 0,
  `color_vars_json` longtext NOT NULL,
  `checksum` char(64) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `published_by` int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  `published_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_builder_theme_settings_status` (`theme_name`,`status`),
  KEY `idx_builder_theme_settings_theme` (`theme_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `theme_layout_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `theme_name` varchar(100) NOT NULL,
  `page_slug` varchar(50) NOT NULL,
  `version` int(11) NOT NULL,
  `schema_version` int(11) NOT NULL,
  `layout_mode` varchar(64) NOT NULL,
  `layout_json` longtext NOT NULL,
  `layout_html` longtext DEFAULT NULL,
  `layout_css` mediumtext DEFAULT NULL,
  `checksum` char(64) NOT NULL,
  `published_by` int(11) DEFAULT NULL,
  `published_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_theme_page_version` (`theme_name`,`page_slug`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `theme_layouts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `theme_name` varchar(100) NOT NULL DEFAULT 'Perfect',
  `page_slug` varchar(50) NOT NULL DEFAULT 'dashboard',
  `schema_version` int(11) NOT NULL DEFAULT 7,
  `layout_mode` varchar(64) NOT NULL DEFAULT 'section-slots-with-node-overrides-v2',
  `layout_json` longtext NOT NULL,
  `layout_html` longtext DEFAULT NULL,
  `layout_css` mediumtext DEFAULT NULL,
  `checksum` char(64) DEFAULT NULL,
  `validation_json` longtext DEFAULT NULL,
  `status` enum('draft','published') DEFAULT 'draft',
  `version` int(11) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `published_at` datetime DEFAULT NULL,
  `published_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_theme_page_status` (`theme_name`,`page_slug`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Legacy tables that predate the Nov 2026 migrations (base schema before
-- module recovery, child-panel claim widening, tenancy, blog URLs, coupons).
ALTER TABLE settings ADD referral ENUM('1','2') NOT NULL DEFAULT '1', ADD panel_selling INT NOT NULL DEFAULT 2, ADD free_balance INT NOT NULL DEFAULT 1, ADD ticket_system ENUM('1','2') NOT NULL DEFAULT '2', ADD guard_system_status INT NOT NULL DEFAULT 1, ADD cache INT NOT NULL DEFAULT 1;
CREATE TABLE modules (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL, ajax_name TEXT NOT NULL, status INT NOT NULL DEFAULT 2, mod_sec INT NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE child_panels (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, panel_domain VARCHAR(253) NOT NULL, panel_domain_claim VARCHAR(191) NULL DEFAULT NULL, panel_status VARCHAR(20) NOT NULL DEFAULT 'pending', UNIQUE KEY uq_child_panels_domain_claim (panel_domain_claim)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO child_panels (client_id,panel_domain,panel_domain_claim,panel_status) VALUES (1,'child.example.invalid','child.example.invalid','active');
CREATE TABLE blogs (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, blog_title TEXT NULL, blog_content TEXT NULL, blog_created TEXT NOT NULL, url VARCHAR(225) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL, blog_status ENUM('published','draft') NOT NULL DEFAULT 'published') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
INSERT INTO blogs (blog_title,blog_content,blog_created,url,blog_status) VALUES ('Fixture','Body','2026-01-01','fixture-post','published');
CREATE TABLE kuponlar (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, kuponadi VARCHAR(255) NOT NULL, adet INT NOT NULL, tutar DOUBLE NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=latin1;
CREATE TABLE kupon_kullananlar (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, uye_id INT NOT NULL, kuponadi VARCHAR(255) NOT NULL, tutar DOUBLE NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=latin1;
