-- Password Swordfish Project – migration 004
--
-- Mail commands (phase 4): addresses from which a user may send commands
-- to the system mailbox. An address belongs to one user only and works
-- once it is confirmed via a link sent to it. Additive only.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

CREATE TABLE IF NOT EXISTS {mail_senders} (
    `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`              INT UNSIGNED NOT NULL,
    `email`                VARCHAR(254) NOT NULL,
    -- 1 = a valid DKIM signature of the sender's domain is required.
    `dkim`                 TINYINT(1)   NOT NULL DEFAULT 1,
    `confirmed_at`         DATETIME     NULL,
    `confirm_hash`         CHAR(64)     NULL,
    `confirm_expires`      DATETIME     NULL,
    `created_at`           DATETIME     NOT NULL,
    `last_used_at`         DATETIME     NULL,
    -- Last mail from this address that was not answered, and why
    -- (e.g. 'dkim'), so the owner can see it in the account.
    `last_rejected_at`     DATETIME     NULL,
    `last_rejected_reason` VARCHAR(20)  NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_email` (`email`),
    KEY `idx_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES {users} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
