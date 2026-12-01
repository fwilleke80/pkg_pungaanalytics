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
