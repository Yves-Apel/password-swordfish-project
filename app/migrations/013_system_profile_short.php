<?php
/**
 * Password Swordfish Project – migration 013
 *
 * The system profile gets the short name "sys", so "pw sys" works by mail
 * from the start. Only when it has no short name yet and no other shared
 * profile uses "sys"; an admin can change it like any other short name.
 *
 * Additive: fills an empty value. Safe to run again.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Database;

return static function (Database $db): void {
    $taken = (int) $db->value("SELECT COUNT(*) FROM {profiles} WHERE shared = 1 AND (short_name = 'sys' OR LOWER(name) = 'sys')");
    if ($taken > 0) {
        return;
    }
    $db->run("UPDATE {profiles} SET short_name = 'sys' WHERE `system` = 1 AND (short_name IS NULL OR short_name = '')");
};
