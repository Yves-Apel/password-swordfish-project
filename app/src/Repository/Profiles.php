<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Repository;

use Psp\Crypto;
use Psp\Database;
use Psp\Generator\Options;
use Psp\Lang;
use Psp\Mail\Commands;
use Psp\Vault;

/**
 * Saved generator settings.
 *
 * Own profiles belong to one user. Shared profiles (user_id NULL, shared = 1)
 * belong to the installation: every user can use them, only admins can
 * change, unshare or delete them.
 *
 * Default profile: a user's default is either one of their own profiles
 * (is_default = 1, exactly one as long as they have own profiles) or a
 * shared profile (users.default_profile_id). The shared one wins; if it is
 * deleted, the database clears the pointer and the own default applies again.
 * Without either, the system profile applies.
 *
 * The system profile (system = 1) is a shared profile that can never be
 * deleted or made private; admins can change it. New accounts start with
 * it as default, and it sets the starting options of the public generator.
 *
 * Rows returned by forUser(), find() and findDefault() carry
 * 'is_default' as the *effective* default and 'shared' as 0/1.
 *
 * Names of own profiles are not stored readable (rule 12 in CLAUDE.md):
 * name_enc and short_enc are sealed with the owner's public key; mail
 * commands find a profile by a keyed hash of its name or short name
 * (name_hash, short_hash). `name` only holds a random placeholder for own
 * profiles. In returned rows 'name' and 'short' are readable for the
 * logged-in owner and '' for everybody else. Shared profiles belong to the
 * installation; their name and short name (short_name) stay readable.
 */
final class Profiles
{
    /** Longest short name. */
    public const SHORT_MAX = 20;

    /**
     * Own profiles first, then the shared ones; both alphabetical. So with
     * equal names the own profile comes first (and wins in mail commands).
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(int $userId): array
    {
        $rows = self::prepare(Database::get()->all(
            'SELECT * FROM {profiles} WHERE user_id = ? OR shared = 1 ORDER BY shared, name, id',
            [$userId],
        ), self::defaultId($userId));
        usort($rows, static fn (array $a, array $b): int => [$a['shared'], mb_strtolower($a['name']), (int) $a['id']]
            <=> [$b['shared'], mb_strtolower($b['name']), (int) $b['id']]);
        return $rows;
    }

    /** Keyed hash of a name or short name of an own profile (mail commands). */
    public static function commandHash(int $userId, string $value): string
    {
        return Crypto::hmac('profile_cmd:' . $userId . ':' . self::normalize($value));
    }

    /** Random value for the `name` column of own profiles (unique key). */
    public static function placeholder(): string
    {
        return '#' . bin2hex(random_bytes(12));
    }

    /** Lower case, single spaces: how names are compared. */
    public static function normalize(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    /**
     * Checks a short name. Returns an error key or null. Short names are
     * 2 to 20 characters (a-z, 0-9, hyphen, at least one letter) and must
     * not mean anything as a mail command shortcut in any language, e.g.
     * "gb" or "wort5".
     */
    public static function shortError(string $short): ?string
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,' . (self::SHORT_MAX - 1) . '}$/', $short) || !preg_match('/[a-z]/', $short)) {
            return 'profiles.error_short_format';
        }
        foreach (Lang::available() as $lang) {
            if (Commands::parse('pw ' . $short, $lang, [])['type'] !== Commands::ERROR) {
                return 'profiles.error_short_reserved';
            }
        }
        return null;
    }

    /**
     * The profile a mail command means ("pw <name or short name>"): own
     * profiles first (by hash), then shared ones.
     */
    public static function findByCommand(int $userId, string $text): ?array
    {
        $db = Database::get();
        $hash = self::commandHash($userId, $text);
        $id = (int) $db->value(
            'SELECT id FROM {profiles} WHERE user_id = ? AND (name_hash = ? OR short_hash = ?) LIMIT 1',
            [$userId, $hash, $hash],
        );
        if ($id === 0) {
            $value = self::normalize($text);
            $id = (int) $db->value(
                'SELECT id FROM {profiles} WHERE shared = 1 AND (LOWER(name) = ? OR short_name = ?) ORDER BY id LIMIT 1',
                [$value, $value],
            );
        }
        return $id > 0 ? self::find($userId, $id) : null;
    }

    /** The system profile (prepared), or null if it is missing. */
    public static function system(): ?array
    {
        $row = Database::get()->one('SELECT * FROM {profiles} WHERE `system` = 1 ORDER BY id LIMIT 1');
        return $row === null ? null : self::prepare([$row], 0)[0];
    }

    /** Options of the system profile (public generator), or the built-in defaults. */
    public static function systemOptions(): array
    {
        return self::system()['options'] ?? Options::defaults();
    }

    /** @return list<array<string, mixed>> shared profiles only */
    public static function shared(): array
    {
        return self::prepare(Database::get()->all('SELECT * FROM {profiles} WHERE shared = 1 ORDER BY name, id'), 0);
    }

    /** An own or a shared profile. */
    public static function find(int $userId, int $id): ?array
    {
        $row = Database::get()->one(
            'SELECT * FROM {profiles} WHERE id = ? AND (user_id = ? OR shared = 1)',
            [$id, $userId],
        );
        return $row === null ? null : self::prepare([$row], self::defaultId($userId))[0];
    }

    public static function findDefault(int $userId): ?array
    {
        $id = self::defaultId($userId);
        return $id > 0 ? self::find($userId, $id) : null;
    }

    /** Options of the default profile, or the built-in defaults. */
    public static function defaultOptions(int $userId): array
    {
        return self::findDefault($userId)['options'] ?? Options::defaults();
    }

    /** Id of the effective default profile, 0 if the user has none. */
    public static function defaultId(int $userId): int
    {
        $db = Database::get();
        $shared = (int) $db->value(
            'SELECT p.id FROM {users} u JOIN {profiles} p ON p.id = u.default_profile_id AND p.shared = 1 WHERE u.id = ?',
            [$userId],
        );
        if ($shared > 0) {
            return $shared;
        }
        $own = (int) $db->value(
            'SELECT id FROM {profiles} WHERE user_id = ? ORDER BY is_default DESC, id LIMIT 1',
            [$userId],
        );
        return $own > 0 ? $own : (int) $db->value('SELECT id FROM {profiles} WHERE `system` = 1 ORDER BY id LIMIT 1');
    }

    /** Number of own profiles. */
    public static function countFor(int $userId): int
    {
        return (int) Database::get()->value('SELECT COUNT(*) FROM {profiles} WHERE user_id = ?', [$userId]);
    }

    /**
     * Name or short name already used (as name or short name) by an own
     * profile of the user, or, with $userId null, by a shared profile.
     */
    public static function nameTaken(?int $userId, string $name, int $exceptId = 0): bool
    {
        if ($userId === null) {
            $value = self::normalize($name);
            return (int) Database::get()->value(
                'SELECT COUNT(*) FROM {profiles} WHERE shared = 1 AND (LOWER(name) = ? OR short_name = ?) AND id <> ?',
                [$value, $value, $exceptId],
            ) > 0;
        }
        $hash = self::commandHash($userId, $name);
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {profiles} WHERE user_id = ? AND (name_hash = ? OR short_hash = ?) AND id <> ?',
            [$userId, $hash, $hash, $exceptId],
        ) > 0;
    }

    /**
     * Columns for the name and short name of an own profile.
     *
     * @param array<string, mixed>|int $owner
     * @return array<string, ?string>
     */
    private static function ownNameColumns(array|int $owner, string $name, string $short): array
    {
        $userId = is_array($owner) ? (int) $owner['id'] : $owner;
        return [
            'name'       => self::placeholder(),
            'name_hash'  => self::commandHash($userId, $name),
            'name_enc'   => Vault::seal($name, $owner),
            'short_name' => null,
            'short_hash' => $short !== '' ? self::commandHash($userId, $short) : null,
            'short_enc'  => $short !== '' ? Vault::seal($short, $owner) : null,
        ];
    }

    /** @return array<string, ?string> columns for the name and short name of a shared profile */
    private static function sharedNameColumns(string $name, string $short): array
    {
        return [
            'name'       => $name,
            'name_hash'  => null,
            'name_enc'   => null,
            'short_name' => $short !== '' ? $short : null,
            'short_hash' => null,
            'short_enc'  => null,
        ];
    }

    /** @param array<string, mixed>|int $owner user row (with public_key) or id */
    public static function create(array|int $owner, string $name, array $options, bool $default = false, string $short = ''): int
    {
        $userId = is_array($owner) ? (int) $owner['id'] : $owner;
        $now = gmdate('Y-m-d H:i:s');
        $first = self::countFor($userId) === 0;
        $id = Database::get()->insert('profiles', [
            'user_id'    => $userId,
            'is_default' => $first ? 1 : 0,
            'options'    => Options::toJson($options),
            'created_at' => $now,
            'updated_at' => $now,
        ] + self::ownNameColumns($owner, $name, $short));
        if ($default && !$first) {
            self::makeDefault($userId, $id);
        }
        return $id;
    }

    /** Changes an own profile. */
    public static function update(int $userId, int $id, string $name, array $options, string $short = ''): void
    {
        Database::get()->update('profiles', [
            'options'    => Options::toJson($options),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ] + self::ownNameColumns($userId, $name, $short), ['id' => $id, 'user_id' => $userId]);
    }

    /** Changes a shared profile (admins only; checked by the caller). */
    public static function updateShared(int $id, string $name, array $options, string $short = ''): void
    {
        Database::get()->update('profiles', [
            'options'    => Options::toJson($options),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ] + self::sharedNameColumns($name, $short), ['id' => $id, 'shared' => 1]);
    }

    /** Makes an own or a shared profile the user's default. */
    public static function makeDefault(int $userId, int $id): void
    {
        $profile = self::find($userId, $id);
        if ($profile === null) {
            return;
        }
        Database::get()->transaction(function (Database $db) use ($userId, $id, $profile): void {
            if ((int) $profile['shared'] === 1) {
                $db->run('UPDATE {users} SET default_profile_id = ? WHERE id = ?', [$id, $userId]);
                return;
            }
            $db->run('UPDATE {users} SET default_profile_id = NULL WHERE id = ?', [$userId]);
            $db->run('UPDATE {profiles} SET is_default = 0 WHERE user_id = ?', [$userId]);
            $db->run('UPDATE {profiles} SET is_default = 1 WHERE user_id = ? AND id = ?', [$userId, $id]);
        });
    }

    /**
     * Deletes an own profile. The effective default can only be deleted
     * when it is the last own profile or another profile was made default
     * first.
     */
    public static function delete(int $userId, int $id): bool
    {
        $profile = self::find($userId, $id);
        if ($profile === null || (int) $profile['shared'] === 1) {
            return false;
        }
        if ((int) $profile['is_default'] === 1 && self::countFor($userId) > 1) {
            return false;
        }
        $db = Database::get();
        $db->run('DELETE FROM {profiles} WHERE id = ? AND user_id = ?', [$id, $userId]);
        // Keep exactly one own fallback default.
        if ((int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE user_id = ? AND is_default = 1', [$userId]) === 0) {
            $db->run('UPDATE {profiles} SET is_default = 1 WHERE user_id = ? ORDER BY id LIMIT 1', [$userId]);
        }
        return true;
    }

    /**
     * Shares an own profile of an admin with everybody. Returns an error
     * key or null. The admin keeps it as default if it was their default.
     */
    public static function share(int $adminId, int $id): ?string
    {
        $profile = self::find($adminId, $id);
        // The name must be readable: only the logged-in owner can share.
        if ($profile === null || (int) $profile['shared'] === 1 || $profile['name'] === '') {
            return 'profiles.error_share';
        }
        if (self::nameTaken(null, (string) $profile['name'])
            || ($profile['short'] !== '' && self::nameTaken(null, (string) $profile['short']))) {
            return 'profiles.error_shared_taken';
        }
        $wasDefault = (int) $profile['is_default'] === 1;
        $columns = self::sharedNameColumns((string) $profile['name'], (string) $profile['short']);
        Database::get()->transaction(function (Database $db) use ($adminId, $id, $wasDefault, $columns): void {
            $db->update('profiles', ['user_id' => null, 'shared' => 1, 'is_default' => 0, 'updated_at' => gmdate('Y-m-d H:i:s')] + $columns, ['id' => $id]);
            // The admin's own fallback default moves to another own profile.
            if ((int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE user_id = ? AND is_default = 1', [$adminId]) === 0) {
                $db->run('UPDATE {profiles} SET is_default = 1 WHERE user_id = ? ORDER BY id LIMIT 1', [$adminId]);
            }
            if ($wasDefault) {
                $db->run('UPDATE {users} SET default_profile_id = ? WHERE id = ?', [$id, $adminId]);
            }
        });
        return null;
    }

    /**
     * Turns a shared profile back into an own profile of the admin. Other
     * users lose it: their bookmarks fall back to their default profile and
     * their default pointer is cleared.
     */
    public static function unshare(int $adminId, int $id): ?string
    {
        $profile = Database::get()->one('SELECT * FROM {profiles} WHERE id = ? AND shared = 1', [$id]);
        if ($profile === null) {
            return 'profiles.error_share';
        }
        if ((int) $profile['system'] === 1) {
            return 'profiles.error_system';
        }
        $short = (string) ($profile['short_name'] ?? '');
        if (self::nameTaken($adminId, (string) $profile['name']) || ($short !== '' && self::nameTaken($adminId, $short))) {
            return 'profiles.error_taken';
        }
        $columns = self::ownNameColumns($adminId, (string) $profile['name'], $short);
        Database::get()->transaction(function (Database $db) use ($adminId, $id, $columns): void {
            $db->run('UPDATE {bookmarks} SET profile_id = NULL, profile_missing = 1 WHERE profile_id = ? AND user_id <> ?', [$id, $adminId]);
            $wasDefault = (int) $db->value('SELECT COUNT(*) FROM {users} WHERE id = ? AND default_profile_id = ?', [$adminId, $id]) > 0;
            $db->run('UPDATE {users} SET default_profile_id = NULL WHERE default_profile_id = ?', [$id]);
            $first = (int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE user_id = ?', [$adminId]) === 0;
            $db->update('profiles', ['user_id' => $adminId, 'shared' => 0, 'is_default' => $first ? 1 : 0, 'updated_at' => gmdate('Y-m-d H:i:s')] + $columns, ['id' => $id]);
            if ($wasDefault && !$first) {
                $db->run('UPDATE {profiles} SET is_default = 0 WHERE user_id = ?', [$adminId]);
                $db->run('UPDATE {profiles} SET is_default = 1 WHERE id = ?', [$id]);
            }
        });
        return null;
    }

    /**
     * Deletes a shared profile (admins only). Bookmarks of all users that
     * use it fall back to their default profile; default pointers are
     * cleared by the database.
     */
    public static function deleteShared(int $id): bool
    {
        $db = Database::get();
        if ((int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE id = ? AND `system` = 1', [$id]) > 0) {
            return false; // the system profile can never be deleted
        }
        $db->run('UPDATE {bookmarks} SET profile_id = NULL, profile_missing = 1 WHERE profile_id = ?', [$id]);
        return $db->run('DELETE FROM {profiles} WHERE id = ? AND shared = 1', [$id])->rowCount() > 0;
    }

    /**
     * Copies a shared profile into the user's own profiles. Returns the new
     * id and the name it got ("Name", "Name (2)", …).
     *
     * @return array{0: int, 1: string}|null
     */
    public static function copy(int $userId, int $id): ?array
    {
        $profile = self::find($userId, $id);
        if ($profile === null) {
            return null;
        }
        $base = mb_substr((string) $profile['name'], 0, 54);
        $name = $base;
        for ($n = 2; self::nameTaken($userId, $name); $n++) {
            $name = $base . ' (' . $n . ')';
        }
        return [self::create($userId, $name, $profile['options']), $name];
    }

    /**
     * Decodes options and sets the effective default flag.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function prepare(array $rows, int $defaultId): array
    {
        foreach ($rows as &$row) {
            $row['options'] = Options::fromJson((string) $row['options']);
            $row['shared'] = (int) ($row['shared'] ?? 0);
            $row['system'] = (int) ($row['system'] ?? 0);
            $row['is_default'] = (int) $row['id'] === $defaultId ? 1 : 0;
            if ($row['shared'] === 1) {
                $row['short'] = (string) ($row['short_name'] ?? '');
            } elseif (($row['name_enc'] ?? null) === null) {
                $row['short'] = ''; // not yet converted (before migration 008)
            } else {
                $owner = (int) $row['user_id'];
                $row['name'] = Vault::open((string) $row['name_enc'], $owner) ?? '';
                $row['short'] = Vault::open($row['short_enc'] ?? null, $owner) ?? '';
            }
        }
        return $rows;
    }
}
