-- 4.7.5: walk notifier, whether the member has agreed to the conditions (1 = agreed)
ALTER TABLE `#__ra_walk_notifiers` ADD COLUMN `agreed_conditions` TINYINT NOT NULL DEFAULT 0 AFTER `state`;
