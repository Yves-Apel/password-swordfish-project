-- Password Swordfish Project – migration 015
--
-- enterprise_actions: with the four-eyes principle on, switching it off,
-- removing a super admin and switching the enterprise mode off need the
-- confirmation of a second super admin (or the company recovery key).
-- A request waits here; it expires after 72 hours.
-- admin_log.target_user_id: the account an entry is about, so the data
-- export finds exactly the own entries (not those of "hanna@" for "anna@").
-- Additive: new table and new column only.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

CREATE TABLE IF NOT EXISTS {enterprise_actions} (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type`            VARCHAR(20) NOT NULL,
  `target_id`       INT UNSIGNED NULL,
  `target_label`    VARCHAR(300) NOT NULL DEFAULT '',
  `requested_by`    INT UNSIGNED NULL,
  `requested_label` VARCHAR(300) NOT NULL,
  `status`          VARCHAR(10) NOT NULL,
  `decided_by`      INT UNSIGNED NULL,
  `decided_label`   VARCHAR(300) NULL,
  `decided_at`      DATETIME NULL,
  `created_at`      DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE {admin_log} ADD COLUMN IF NOT EXISTS `target_user_id` INT UNSIGNED NULL AFTER `actor_label`;
ALTER TABLE {admin_log} ADD INDEX IF NOT EXISTS `idx_target_user` (`target_user_id`);
