-- Password Swordfish Project – migration 011: second factor of super admins
--
-- Super admins always sign in with a login code, so the own setting is
-- switched on when someone becomes super admin. twofa_before_super keeps
-- the previous setting, so it is restored when the role ends (enterprise
-- mode switched off, or removed as super admin). NULL: nothing to restore.
--
-- Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
-- additional terms (AGPL section 7) and the terms for the logos: NOTICE

ALTER TABLE {users} ADD COLUMN IF NOT EXISTS `twofa_before_super` TINYINT(1) NULL AFTER `twofa_enabled`;
