-- Password Swordfish Project – migration 003
--
-- Functional bookmarks (phase 3): a bookmark holds a random key; only an
-- HMAC of the key is stored. Devices approved by logging in once, and a
-- usage log for the limits on bookmarks (and later mail commands).
-- Additive only.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

CREATE TABLE IF NOT EXISTS {bookmarks} (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`         INT UNSIGNED NOT NULL,
    `name`            VARCHAR(60)  NOT NULL,
    `key_hash`        CHAR(64)     NOT NULL,
    -- Settings: a profile (profile_id), the default profile (both NULL)
    -- or fixed options as JSON (options).
    `profile_id`      INT UNSIGNED NULL,
    `options`         TEXT         NULL,
    -- 1 when the linked profile was deleted (the default profile is used).
    `profile_missing` TINYINT(1)   NOT NULL DEFAULT 0,
    `device_lock`     TINYINT(1)   NOT NULL DEFAULT 0,
    `revoked_at`      DATETIME     NULL,
    `created_at`      DATETIME     NOT NULL,
    `last_used_at`    DATETIME     NULL,
    `use_count`       INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_key` (`key_hash`),
    KEY `idx_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {devices} (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`      INT UNSIGNED NOT NULL,
    `token_hash`   CHAR(64)     NOT NULL,
    `label`        VARCHAR(100) NOT NULL,
    `created_at`   DATETIME     NOT NULL,
    `last_used_at` DATETIME     NULL,
    `revoked_at`   DATETIME     NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_token` (`token_hash`),
    KEY `idx_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per request without login (bookmark, later mail command).
-- kind: 'single' (one password) or 'group' (2 to 5 passwords).
CREATE TABLE IF NOT EXISTS {usage_log} (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `kind`       VARCHAR(10)  NOT NULL,
    `created_at` DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_user_kind_created` (`user_id`, `kind`, `created_at`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
