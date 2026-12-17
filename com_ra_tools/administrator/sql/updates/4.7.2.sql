-- 4.7.2: a one-time website login code from the app keeps the app sign-in (token) it came from,
-- so removing that sign-in deletes the code and ends the website session it started.
ALTER TABLE `#__ra_app_codes` ADD COLUMN `token_id` INT UNSIGNED NULL AFTER `expires`;
