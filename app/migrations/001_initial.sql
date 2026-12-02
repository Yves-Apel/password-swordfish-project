-- Password Swordfish Project – initial schema (migration 001)
--
-- {name} is replaced with the prefixed table name, e.g. {users} -> `psp_users`.
-- Binary values (keys, ciphertexts) are stored base64-encoded, hashes as hex.
-- Migrations must stay additive: never drop or rename existing columns.
-- Constraints are left unnamed on purpose: MariaDB/MySQL then derives
-- their names from the (prefixed) table name, so several installations
-- with different prefixes can share one database.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

CREATE TABLE IF NOT EXISTS {settings} (
    `name`  VARCHAR(100) NOT NULL,
    `value` MEDIUMTEXT   NULL,
    PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per account. The per-user key pair protects the password history:
-- public_key encrypts new entries, secret_enc is the private key encrypted
-- with a key derived from the login password (Argon2id, kdf_* columns),
-- recovery_enc is the same private key encrypted with the recovery key.
CREATE TABLE IF NOT EXISTS {users} (
    `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `email`           VARCHAR(254)  NOT NULL,
    `name`            VARCHAR(100)  NOT NULL DEFAULT '',
    `role`            VARCHAR(10)   NOT NULL DEFAULT 'user',
    `status`          VARCHAR(10)   NOT NULL DEFAULT 'invited',
    `lang`            VARCHAR(10)   NOT NULL DEFAULT 'en',
    `password_hash`   VARCHAR(255)  NULL,
    `twofa_enabled`   TINYINT(1)    NOT NULL DEFAULT 1,
    `session_version` INT UNSIGNED  NOT NULL DEFAULT 1,
    `public_key`      VARCHAR(64)   NULL,
    `secret_enc`      VARCHAR(255)  NULL,
    `kdf_salt`        VARCHAR(64)   NULL,
    `kdf_ops`         INT UNSIGNED  NULL,
    `kdf_mem`         INT UNSIGNED  NULL,
    `recovery_enc`    VARCHAR(255)  NULL,
    `created_at`      DATETIME      NOT NULL,
    `updated_at`      DATETIME      NOT NULL,
    `last_login_at`   DATETIME      NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time tokens: invitations, password resets and e-mail login codes.
-- Only an HMAC of the token is stored.
CREATE TABLE IF NOT EXISTS {tokens} (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED NOT NULL,
    `type`        VARCHAR(20)  NOT NULL,
    `token_hash`  CHAR(64)     NOT NULL,
    `attempts`    INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`  DATETIME     NOT NULL,
    `expires_at`  DATETIME     NOT NULL,
    `used_at`     DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_hash` (`token_hash`),
    KEY `idx_user_type` (`user_id`, `type`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Emergency codes for two-factor login (used when the e-mail code cannot be
-- received). Only an HMAC of each code is stored.
CREATE TABLE IF NOT EXISTS {backup_codes} (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `code_hash`  CHAR(64)     NOT NULL,
    `used_at`    DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Generator settings saved by a user. options holds JSON.
CREATE TABLE IF NOT EXISTS {profiles} (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED NOT NULL,
    `name`        VARCHAR(60)  NOT NULL,
    `is_default`  TINYINT(1)   NOT NULL DEFAULT 0,
    `options`     TEXT         NOT NULL,
    `created_at`  DATETIME     NOT NULL,
    `updated_at`  DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_user_name` (`user_id`, `name`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Password history. A batch is one generation request (one or more
-- passwords); every password is an item. Item ciphertexts are libsodium
-- sealed boxes for the owner's public key.
CREATE TABLE IF NOT EXISTS {history_batches} (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED NOT NULL,
    `source`        VARCHAR(10)  NOT NULL,
    `source_label`  VARCHAR(100) NULL,
    `item_count`    INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at`    DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_user_created` (`user_id`, `created_at`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {history_items} (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id`    INT UNSIGNED NOT NULL,
    `position`    INT UNSIGNED NOT NULL DEFAULT 0,
    `cipher`      TEXT         NOT NULL,
    `note_cipher` TEXT         NULL,
    `used`        TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_batch` (`batch_id`),
    FOREIGN KEY (`batch_id`) REFERENCES {history_batches} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Failed or rate-limited actions (logins, reset requests). The scope is an
-- HMAC of e.g. the client IP or the e-mail address, never the raw value.
CREATE TABLE IF NOT EXISTS {attempts} (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope_hash`  CHAR(64)     NOT NULL,
    `created_at`  DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_scope_created` (`scope_hash`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
