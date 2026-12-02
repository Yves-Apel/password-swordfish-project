<?php
/**
 * Password Swordfish Project – migration 009
 *
 * The system profile: one shared profile that belongs to the installation
 * and can never be deleted or made private (admins can change it). It is
 * the default for new accounts, the fallback when a user has no default,
 * and sets the starting options of the public generator. New accounts no
 * longer get an own profile "Default".
 *
 * Additive: a new column and a new row. Safe to run again.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Database;
use Psp\Generator\Options;
use Psp\Lang;

return static function (Database $db): void {
    $db->run('ALTER TABLE {profiles} ADD COLUMN IF NOT EXISTS `system` TINYINT(1) NOT NULL DEFAULT 0 AFTER `shared`');
    if ((int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE `system` = 1') > 0) {
        return;
    }
    $lang = (string) ($db->value("SELECT `value` FROM {settings} WHERE `name` = 'default_lang'") ?? 'en');
    $name = Lang::t('profiles.system_name', [], in_array($lang, Lang::available(), true) ? $lang : 'en');
    // A shared profile with the same name keeps its name; the new one gets a suffix.
    if ((int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE shared = 1 AND LOWER(name) = LOWER(?)', [$name]) > 0) {
        $name .= ' (System)';
    }
    $now = gmdate('Y-m-d H:i:s');
    $db->insert('profiles', [
        'user_id'    => null,
        'name'       => $name,
        'shared'     => 1,
        'system'     => 1,
        'is_default' => 0,
        'options'    => Options::toJson(Options::defaults()),
        'created_at' => $now,
        'updated_at' => $now,
    ]);
};
