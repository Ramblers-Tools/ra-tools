-- 07/12/26 CB walk notifier preferences: one record per user
-- Also in install.mysql.utf8.sql; run this script to create the table on an existing site
CREATE TABLE IF NOT EXISTS `#__ra_walk_notifiers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `run_day` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `lookahead_weeks` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `days` VARCHAR(30) NOT NULL DEFAULT '[]',
  `min` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `max` TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `radius` TINYINT UNSIGNED NOT NULL DEFAULT 20,
  `postcode` VARCHAR(8) NOT NULL,
  `latitude` DECIMAL(9,6) NULL DEFAULT NULL,
  `longitude` DECIMAL(9,6) NULL DEFAULT NULL,
  `state` TINYINT NOT NULL DEFAULT 1,
  `agreed_conditions` TINYINT NOT NULL DEFAULT 0,
  `last_sent` DATETIME NULL DEFAULT NULL,
  `created` DATETIME NOT NULL,
  `modified` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user_id` (`user_id`),
  KEY `idx_state_run_day` (`state`, `run_day`),
  CONSTRAINT `chk_walk_notifier_run_day` CHECK (`run_day` BETWEEN 1 AND 7),
  CONSTRAINT `chk_walk_notifier_lookahead` CHECK (`lookahead_weeks` BETWEEN 1 AND 26),
  CONSTRAINT `chk_walk_notifier_min` CHECK (`min` BETWEEN 4 AND 12),
  CONSTRAINT `chk_walk_notifier_max` CHECK (`max` BETWEEN 6 AND 50),
  CONSTRAINT `chk_walk_notifier_radius` CHECK (`radius` BETWEEN 10 AND 80)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
