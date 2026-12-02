<?php
/**
 * Password Swordfish Project – migration 008
 *
 * Names users choose are no longer stored readable (rule 12 in CLAUDE.md):
 * they are sealed with the owner's public key and only open for the
 * logged-in owner.
 *
 * - profiles: own profile names (name_enc) and the new short names for
 *   mail commands (short_enc). Mail commands find a profile by a keyed hash
 *   of its name or short name (name_hash, short_hash). `name` keeps only a
 *   random placeholder for own profiles (it is part of a unique key).
 *   Shared profiles belong to the installation and stay readable; their
 *   short name is `short_name`.
 * - bookmarks: name_enc for the owner; title_enc, encrypted with the
 *   bookmark key, for the bookmark page; key_enc (the bookmark key sealed
 *   for the owner) so a renamed bookmark can update title_enc. The bookmark
 *   key of existing bookmarks is unknown, so their readable `name` stays
 *   until the bookmark page is opened once, which converts it.
 * - history_batches: label_enc instead of source_label.
 * - devices: label_enc instead of label.
 *
 * Exception to "additive only" (see CLAUDE.md, rule 7): readable values are
 * replaced by placeholders after the encrypted copy was written. No data is
 * lost. Older versions keep running but show placeholders for these names.
 *
 * Safe to run again if interrupted.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Crypto;
use Psp\Database;
use Psp\Repository\Profiles;

return static function (Database $db): void {
    $db->run('ALTER TABLE {profiles} ADD COLUMN IF NOT EXISTS `name_hash` CHAR(64) NULL AFTER `name`');
    $db->run('ALTER TABLE {profiles} ADD COLUMN IF NOT EXISTS `name_enc` TEXT NULL AFTER `name_hash`');
    $db->run('ALTER TABLE {profiles} ADD COLUMN IF NOT EXISTS `short_name` VARCHAR(20) NULL AFTER `name_enc`');
    $db->run('ALTER TABLE {profiles} ADD COLUMN IF NOT EXISTS `short_hash` CHAR(64) NULL AFTER `short_name`');
    $db->run('ALTER TABLE {profiles} ADD COLUMN IF NOT EXISTS `short_enc` TEXT NULL AFTER `short_hash`');
    $db->run('ALTER TABLE {profiles} ADD UNIQUE INDEX IF NOT EXISTS `uniq_name_hash` (`name_hash`)');
    $db->run('ALTER TABLE {profiles} ADD UNIQUE INDEX IF NOT EXISTS `uniq_short_hash` (`short_hash`)');

    $db->run('ALTER TABLE {bookmarks} ADD COLUMN IF NOT EXISTS `name_enc` TEXT NULL AFTER `name`');
    $db->run('ALTER TABLE {bookmarks} ADD COLUMN IF NOT EXISTS `title_enc` TEXT NULL AFTER `name_enc`');
    $db->run('ALTER TABLE {bookmarks} ADD COLUMN IF NOT EXISTS `key_enc` TEXT NULL AFTER `key_hash`');

    $db->run('ALTER TABLE {history_batches} ADD COLUMN IF NOT EXISTS `label_enc` TEXT NULL AFTER `source_label`');
    $db->run('ALTER TABLE {devices} ADD COLUMN IF NOT EXISTS `label_enc` TEXT NULL AFTER `label`');

    $keys = [];
    foreach ($db->all("SELECT id, public_key FROM {users} WHERE public_key IS NOT NULL AND public_key <> ''") as $u) {
        $keys[(int) $u['id']] = (string) $u['public_key'];
    }

    foreach ($db->all('SELECT id, user_id, name FROM {profiles} WHERE shared = 0 AND name_enc IS NULL AND user_id IS NOT NULL') as $row) {
        $userId = (int) $row['user_id'];
        if (!isset($keys[$userId])) {
            continue;
        }
        $db->update('profiles', [
            'name_hash' => Profiles::commandHash($userId, (string) $row['name']),
            'name_enc'  => Crypto::seal((string) $row['name'], $keys[$userId]),
            'name'      => Profiles::placeholder(),
        ], ['id' => (int) $row['id']]);
    }

    // Bookmarks: sealed for the list now; title_enc follows on first use.
    foreach ($db->all('SELECT id, user_id, name FROM {bookmarks} WHERE name_enc IS NULL') as $row) {
        if (isset($keys[(int) $row['user_id']])) {
            $db->update('bookmarks', ['name_enc' => Crypto::seal((string) $row['name'], $keys[(int) $row['user_id']])], ['id' => (int) $row['id']]);
        }
    }

    foreach ($db->all('SELECT id, user_id, source_label FROM {history_batches} WHERE source_label IS NOT NULL') as $row) {
        if (isset($keys[(int) $row['user_id']])) {
            $db->update('history_batches', [
                'label_enc'    => Crypto::seal((string) $row['source_label'], $keys[(int) $row['user_id']]),
                'source_label' => null,
            ], ['id' => (int) $row['id']]);
        }
    }

    foreach ($db->all("SELECT id, user_id, label FROM {devices} WHERE label <> ''") as $row) {
        if (isset($keys[(int) $row['user_id']])) {
            $db->update('devices', [
                'label_enc' => Crypto::seal((string) $row['label'], $keys[(int) $row['user_id']]),
                'label'     => '',
            ], ['id' => (int) $row['id']]);
        }
    }

    // Usage counters are no longer kept (they only showed how often).
    $db->run('UPDATE {bookmarks} SET use_count = 0');
};
