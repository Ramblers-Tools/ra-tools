CREATE TABLE `#__ra_walk_notifiers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `run_day` TINYINT UNSIGNED NOT NULL,
    `lookahead_days` SMALLINT UNSIGNED NOT NULL,
    `days` TEXT NOT NULL,
    `min` TINYINT UNSIGNED NOT NULL,
    `max` TINYINT UNSIGNED NOT NULL,
    `radius` TINYINT UNSIGNED NOT NULL,
    `postcode` VARCHAR(8) NOT NULL,
    `published` TINYINT NOT NULL DEFAULT 1,
    `created` DATETIME NOT NULL,
    `modified` DATETIME NULL DEFAULT NULL,

    PRIMARY KEY (`id`),

    KEY `idx_user_id` (`user_id`),
    KEY `idx_run_day` (`run_day`),
    KEY `idx_published_run_day` (`published`, `run_day`),

    CONSTRAINT `chk_walk_notifier_run_day`
        CHECK (`run_day` BETWEEN 1 AND 7),

    CONSTRAINT `chk_walk_notifier_lookahead`
        CHECK (`lookahead_days` BETWEEN 1 AND 180),

    CONSTRAINT `chk_walk_notifier_min`
        CHECK (`min` BETWEEN 4 AND 12),

    CONSTRAINT `chk_walk_notifier_max`
        CHECK (`max` BETWEEN 6 AND 50),

    CONSTRAINT `chk_walk_notifier_radius`
        CHECK (`radius` BETWEEN 10 AND 80)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;