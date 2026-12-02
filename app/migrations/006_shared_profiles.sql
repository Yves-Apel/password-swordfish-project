-- Password Swordfish Project – migration 006
--
-- Shared profiles: admins share a profile with everybody. A shared profile
-- belongs to the installation, not to a person (user_id NULL), so it stays
-- when the admin who shared it is deleted. Any admin may change or delete
-- it; users use it but cannot change it.
--
-- Exception to "additive only" (see CLAUDE.md, rule 7): profiles.user_id
-- may now be NULL. No data changes; older versions keep working, they
-- simply do not see shared profiles.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

ALTER TABLE {profiles} MODIFY `user_id` INT UNSIGNED NULL;

ALTER TABLE {profiles} ADD COLUMN `shared` TINYINT(1) NOT NULL DEFAULT 0;

-- A user's default may be a shared profile. If that profile is deleted,
-- the user's own default profile applies again.
ALTER TABLE {users} ADD COLUMN `default_profile_id` INT UNSIGNED NULL;

ALTER TABLE {users} ADD FOREIGN KEY (`default_profile_id`) REFERENCES {profiles} (`id`) ON DELETE SET NULL;
