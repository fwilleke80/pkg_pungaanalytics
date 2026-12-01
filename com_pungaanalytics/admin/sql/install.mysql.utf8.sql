CREATE TABLE IF NOT EXISTS `#__pungaanalytics_events` (
	`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	`visited_at` DATETIME NOT NULL,
	`visit_date` DATE NOT NULL,
	`visit_hour` TINYINT UNSIGNED NOT NULL DEFAULT 255,
	`visit_weekday` TINYINT UNSIGNED NOT NULL DEFAULT 0,
	`visitor_hash` CHAR(32) NOT NULL,
	`path` VARCHAR(1024) NOT NULL,
	`component` VARCHAR(100) NOT NULL DEFAULT '',
	`view_name` VARCHAR(100) NOT NULL DEFAULT '',
	`referrer_host` VARCHAR(255) NOT NULL DEFAULT '',
	`referrer_path` VARCHAR(1024) NOT NULL DEFAULT '',
	`traffic_source` VARCHAR(16) NOT NULL DEFAULT '',
	`country_code` CHAR(2) NOT NULL DEFAULT 'ZZ',
	`asn_number` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`language_code` VARCHAR(16) NOT NULL DEFAULT '',
	`device_type` VARCHAR(16) NOT NULL DEFAULT 'unknown',
	`browser_family` VARCHAR(32) NOT NULL DEFAULT 'Other',
	`is_authenticated` TINYINT(1) NOT NULL DEFAULT 0,
	`is_bot` TINYINT(1) NOT NULL DEFAULT 0,
	`is_automated` TINYINT(1) NOT NULL DEFAULT 0,
	`automation_score` TINYINT UNSIGNED NOT NULL DEFAULT 0,
	`automation_reason` VARCHAR(255) NOT NULL DEFAULT '',
	`session_start_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automation_raw_score` TINYINT UNSIGNED NOT NULL DEFAULT 0,
	`human_score` TINYINT UNSIGNED NOT NULL DEFAULT 0,
	`human_reason` VARCHAR(1024) NOT NULL DEFAULT '',
	`human_likely` TINYINT(1) NOT NULL DEFAULT 0,
	`bot_name` VARCHAR(64) NOT NULL DEFAULT '',
	`event_type` VARCHAR(64) NOT NULL DEFAULT 'pageview',
	`item_type` VARCHAR(64) NOT NULL DEFAULT '',
	`item_id` VARCHAR(128) NOT NULL DEFAULT '',
	`item_title` VARCHAR(255) NOT NULL DEFAULT '',
	`http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`id`),
	KEY `idx_pungaanalytics_visited_at` (`visited_at`),
	KEY `idx_pungaanalytics_visit_date` (`visit_date`),
	KEY `idx_pungaanalytics_hour_date` (`visit_hour`, `visit_date`),
	KEY `idx_pungaanalytics_weekday_date` (`visit_weekday`, `visit_date`),
	KEY `idx_pungaanalytics_visitor_hash` (`visitor_hash`),
	KEY `idx_pungaanalytics_session_scan` (`is_bot`, `visit_date`, `visitor_hash`, `visited_at`, `id`),
	KEY `idx_pungaanalytics_bot_date` (`is_bot`, `visit_date`),
	KEY `idx_pungaanalytics_automated_date` (`is_automated`, `visit_date`),
	KEY `idx_pungaanalytics_auth_date` (`is_authenticated`, `visit_date`),
	KEY `idx_pungaanalytics_country_date` (`country_code`, `visit_date`),
	KEY `idx_pungaanalytics_asn_date` (`asn_number`, `visit_date`),
	KEY `idx_pungaanalytics_event_date` (`event_type`, `visit_date`),
	KEY `idx_pungaanalytics_item` (`item_type`, `item_id`(64)),
	KEY `idx_pungaanalytics_path` (`path`(191)),
	KEY `idx_pungaanalytics_referrer` (`referrer_host`),
	KEY `idx_pungaanalytics_referrer_path` (`referrer_path`(191)),
	KEY `idx_pungaanalytics_source_date` (`traffic_source`, `visit_date`),
	KEY `idx_pungaanalytics_status_date` (`http_status`, `visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily` (
	`visit_date` DATE NOT NULL,
	`human_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`human_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`authenticated_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`german_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`bot_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`custom_events` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_dimensions` (
	`visit_date` DATE NOT NULL,
	`dimension_key` VARCHAR(32) NOT NULL,
	`label_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	`label` VARCHAR(1024) NOT NULL,
	`event_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `dimension_key`, `label_hash`),
	KEY `idx_pungaanalytics_dimension_date` (`dimension_key`, `visit_date`),
	KEY `idx_pungaanalytics_dimension_label` (`dimension_key`, `label`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_pages` (
	`visit_date` DATE NOT NULL,
	`path_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	`path` VARCHAR(1024) NOT NULL,
	`pageview_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `path_hash`),
	KEY `idx_pungaanalytics_daily_pages_date` (`visit_date`),
	KEY `idx_pungaanalytics_daily_pages_path` (`path`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_page_status` (
	`path_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	`path` VARCHAR(1024) NOT NULL,
	`last_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
	`last_seen_at` DATETIME NOT NULL,
	PRIMARY KEY (`path_hash`),
	KEY `idx_pungaanalytics_page_status_status` (`last_status`),
	KEY `idx_pungaanalytics_page_status_path` (`path`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_time` (
	`visit_date` DATE NOT NULL,
	`bucket_kind` VARCHAR(8) NOT NULL,
	`bucket_value` TINYINT UNSIGNED NOT NULL,
	`human_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`human_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`bot_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `bucket_kind`, `bucket_value`),
	KEY `idx_pungaanalytics_time_kind_date` (`bucket_kind`, `visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_event_time` (
	`visit_date` DATE NOT NULL,
	`event_type` VARCHAR(64) NOT NULL,
	`bucket_kind` VARCHAR(8) NOT NULL,
	`bucket_value` TINYINT UNSIGNED NOT NULL,
	`event_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `event_type`, `bucket_kind`, `bucket_value`),
	KEY `idx_pungaanalytics_event_time_type` (`event_type`, `bucket_kind`, `visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_items` (
	`visit_date` DATE NOT NULL,
	`row_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	`event_type` VARCHAR(64) NOT NULL,
	`item_type` VARCHAR(64) NOT NULL DEFAULT '',
	`item_id` VARCHAR(128) NOT NULL DEFAULT '',
	`item_title` VARCHAR(255) NOT NULL DEFAULT '',
	`path` VARCHAR(1024) NOT NULL DEFAULT '',
	`event_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `row_hash`),
	KEY `idx_pungaanalytics_daily_item_event` (`event_type`, `visit_date`),
	KEY `idx_pungaanalytics_daily_item` (`item_type`, `item_id`(64))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_networks` (
	`visit_date` DATE NOT NULL,
	`asn_number` BIGINT UNSIGNED NOT NULL,
	`human_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`human_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_visits` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`bot_pageviews` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`human_404` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`automated_404` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`bot_404` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`covered` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `asn_number`),
	KEY `idx_pungaanalytics_network_asn_date` (`asn_number`, `visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_sessions` (
	`visit_date` DATE NOT NULL,
	`session_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`duration_seconds` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`pageview_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`custom_event_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`page_session_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`single_page_sessions` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_session_events` (
	`visit_date` DATE NOT NULL,
	`event_type` VARCHAR(64) NOT NULL,
	`event_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`session_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`multi_event_sessions` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `event_type`),
	KEY `idx_pungaanalytics_session_event_type` (`event_type`, `visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_404` (
	`visit_date` DATE NOT NULL,
	`row_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	`path` VARCHAR(1024) NOT NULL,
	`referrer_host` VARCHAR(255) NOT NULL DEFAULT '',
	`is_bot` TINYINT(1) NOT NULL DEFAULT 0,
	`is_automated` TINYINT(1) NOT NULL DEFAULT 0,
	`request_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`first_seen` DATETIME NOT NULL,
	`last_seen` DATETIME NOT NULL,
	PRIMARY KEY (`visit_date`, `row_hash`),
	KEY `idx_pungaanalytics_404_date` (`visit_date`),
	KEY `idx_pungaanalytics_404_path` (`path`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_automation` (
	`visit_date` DATE NOT NULL,
	`dimension_key` VARCHAR(32) NOT NULL,
	`label_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	`label` VARCHAR(1024) NOT NULL,
	`visitor_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	`pageview_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
	PRIMARY KEY (`visit_date`, `dimension_key`, `label_hash`),
	KEY `idx_pungaanalytics_automation_dimension_date` (`dimension_key`, `visit_date`),
	KEY `idx_pungaanalytics_automation_label` (`dimension_key`, `label`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_logins` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `visited_at` DATETIME NOT NULL,
    `visit_date` DATE NOT NULL,
    `client` VARCHAR(16) NOT NULL,
    `outcome` VARCHAR(16) NOT NULL,
    `country_code` CHAR(2) NOT NULL,
    `asn_number` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_login_date` (`visit_date`, `id`),
    KEY `idx_login_time` (`visited_at`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_daily_logins` (
    `visit_date` DATE NOT NULL,
    `client` VARCHAR(16) NOT NULL,
    `outcome` VARCHAR(16) NOT NULL,
    `attempts` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`visit_date`, `client`, `outcome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_rank_days` (
 `visit_date` DATE NOT NULL,
 `revision` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `ready` TINYINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (`visit_date`),
 KEY `idx_pending` (`ready`, `visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__pungaanalytics_rank_rows` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 `visit_date` DATE NOT NULL,
 `kind` VARCHAR(8) NOT NULL,
 `path` VARCHAR(1024) NOT NULL,
 `referrer_host` VARCHAR(255) NOT NULL DEFAULT '',
 `is_bot` TINYINT UNSIGNED NOT NULL DEFAULT 0,
 `is_automated` TINYINT UNSIGNED NOT NULL DEFAULT 0,
 `first_seen` DATETIME NULL,
 `last_seen` DATETIME NULL,
 `event_type` VARCHAR(64) NOT NULL DEFAULT '',
 `item_type` VARCHAR(64) NOT NULL DEFAULT '',
 `item_id` VARCHAR(128) NOT NULL DEFAULT '',
 `item_title` VARCHAR(255) NOT NULL DEFAULT '',
 `hits` BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (`id`),
 KEY `idx_kind_day` (`kind`, `visit_date`),
 KEY `idx_type_day` (`event_type`, `visit_date`),
 KEY `idx_day` (`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
