-- Password Swordfish Project – migration 010: enterprise mode (phase 6)
--
-- enterprise_keys: the company private key, sealed for each super admin.
-- key_escrow:      each user's private key, sealed with the company public
--                  key (only while the enterprise mode is on).
-- enterprise_access: every opening of a user's history (cannot be deleted
--                  in the interface; stays when the mode is switched off).
-- enterprise_events: switching the mode, super admins, four-eyes principle.
-- Names and addresses in the logs are copied (labels), so the logs stay
-- readable after an account was deleted.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

CREATE TABLE IF NOT EXISTS {enterprise_keys} (
  `user_id`    INT UNSIGNED NOT NULL,
  `secret_enc` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {key_escrow} (
  `user_id`    INT UNSIGNED NOT NULL,
  `secret_enc` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {enterprise_access} (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `target_id`       INT UNSIGNED NULL,
  `target_label`    VARCHAR(300) NOT NULL,
  `requested_by`    INT UNSIGNED NULL,
  `requested_label` VARCHAR(300) NOT NULL,
  `reason`          TEXT NOT NULL,
  `status`          VARCHAR(10) NOT NULL,
  `decided_by`      INT UNSIGNED NULL,
  `decided_label`   VARCHAR(300) NULL,
  `decided_at`      DATETIME NULL,
  `opened_at`       DATETIME NULL,
  `expires_at`      DATETIME NULL,
  `notified`        TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`      DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_target` (`target_id`),
  FOREIGN KEY (`target_id`) REFERENCES {users} (`id`) ON DELETE SET NULL,
  FOREIGN KEY (`requested_by`) REFERENCES {users} (`id`) ON DELETE SET NULL,
  FOREIGN KEY (`decided_by`) REFERENCES {users} (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {enterprise_events} (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type`        VARCHAR(30) NOT NULL,
  `actor_id`    INT UNSIGNED NULL,
  `actor_label` VARCHAR(300) NOT NULL,
  `detail`      VARCHAR(300) NOT NULL DEFAULT '',
  `created_at`  DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`actor_id`) REFERENCES {users} (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `enterprise_notify` TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `enterprise_ack_at` DATETIME NULL;
