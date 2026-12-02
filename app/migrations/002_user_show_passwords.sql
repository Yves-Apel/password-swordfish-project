-- Password Swordfish Project – migration 002
--
-- Per-user display option: show history passwords without clicking the eye.
-- Off by default. Additive only.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `show_passwords` TINYINT(1) NOT NULL DEFAULT 0 AFTER `lang`;
