-- Password Swordfish Project – migration 005
--
-- Additional pages (phase 5): imprint, privacy policy and any number of
-- further pages, each with a title and Markdown text per language.
-- Additive only.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

CREATE TABLE IF NOT EXISTS {pages} (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`       VARCHAR(60)  NOT NULL,
    -- 'imprint' and 'privacy' are fixed pages that cannot be deleted.
    `kind`       VARCHAR(10)  NOT NULL DEFAULT 'custom',
    `position`   INT          NOT NULL DEFAULT 100,
    `in_footer`  TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at` DATETIME     NOT NULL,
    `updated_at` DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {page_texts} (
    `page_id`    INT UNSIGNED NOT NULL,
    `lang`       VARCHAR(10)  NOT NULL,
    `title`      VARCHAR(120) NOT NULL DEFAULT '',
    `body`       MEDIUMTEXT   NOT NULL,
    `updated_at` DATETIME     NOT NULL,
    PRIMARY KEY (`page_id`, `lang`),
    FOREIGN KEY (`page_id`) REFERENCES {pages} (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO {pages} (`slug`, `kind`, `position`, `in_footer`, `created_at`, `updated_at`)
VALUES ('imprint', 'imprint', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
       ('privacy', 'privacy', 2, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP());
