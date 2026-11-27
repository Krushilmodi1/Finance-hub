-- Non-destructive migration for Finance Hub FLUX
USE `expense_management`;

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `preferences_json` TEXT DEFAULT NULL AFTER `avatar`;

ALTER TABLE `branches`
    ADD COLUMN IF NOT EXISTS `warning_threshold` TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER `monthly_budget`;
