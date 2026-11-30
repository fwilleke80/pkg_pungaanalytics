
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
