-- Password Swordfish Project – migration 012: account lock, password
-- change on request, admin log, sign-in events, rescue of a history
-- (enterprise mode). Additive only.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `locked_at` DATETIME NULL;
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `password_changed_at` DATETIME NULL;
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `must_change_password` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `created_by` INT UNSIGNED NULL;
-- Enterprise mode, reset without recovery key: the company copy of the
-- previous private key, kept until a super admin rescues the history.
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `rescue_escrow` TEXT NULL;
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `rescue_since` DATETIME NULL;
ALTER TABLE {history_batches} ADD COLUMN IF NOT EXISTS `pending_rescue` TINYINT(1) NOT NULL DEFAULT 0;

-- Privileged actions: who did what to whom. Labels are copies, so an
-- entry stays meaningful after an account is deleted.
CREATE TABLE IF NOT EXISTS {admin_log} (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `action`       VARCHAR(40) NOT NULL,
  `actor_id`     INT UNSIGNED NULL,
  `actor_label`  VARCHAR(300) NOT NULL DEFAULT '',
  `target_label` VARCHAR(300) NOT NULL DEFAULT '',
  `detail`       VARCHAR(300) NOT NULL DEFAULT '',
  `created_at`   DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  FOREIGN KEY (`actor_id`) REFERENCES {users} (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sign-in events: kind and time, the account if it is known. No address,
-- no IP. Deleted by the cron job after one year.
CREATE TABLE IF NOT EXISTS {login_events} (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NULL,
  `type`       VARCHAR(20) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_user` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
