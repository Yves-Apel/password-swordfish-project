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
use Psp\Vault;
use Psp\Generator\Options;

/**
 * Functional bookmarks.
 *
 * The key in the browser bookmark is a random 32-byte token. Only its HMAC
 * (with the server key) is stored, so a database leak reveals no usable
 * key. A key only allows "generate and show passwords"; it can never read
 * the history or change settings.
 *
 * Names are not stored readable (rule 12 in CLAUDE.md): name_enc is sealed
 * for the owner (bookmark list), title_enc is encrypted with the bookmark
 * key (bookmark page). key_enc holds the key sealed for the owner, so that
 * a renamed bookmark can update title_enc; only the owner can open it.
 */
final class Bookmarks
{
    /** Settings source of a bookmark. */
    public const SOURCE_DEFAULT = 'default';
    public const SOURCE_PROFILE = 'profile';
    public const SOURCE_FIXED = 'fixed';

    public static function hashKey(string $key): string
    {
        return Crypto::hmac('bookmark:' . $key);
    }

    /** Context for the title encrypted with the bookmark key. */
    private const TITLE_CONTEXT = 'bookmark_title';

    /**
     * Active ones first, then by name. 'name' and 'profile_name' are
     * readable for the logged-in owner only.
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(int $userId): array
    {
        $rows = Database::get()->all(
            'SELECT b.*, p.name AS profile_name, p.name_enc AS profile_name_enc FROM {bookmarks} b
             LEFT JOIN {profiles} p ON p.id = b.profile_id
             WHERE b.user_id = ? ORDER BY b.id',
            [$userId],
        );
        foreach ($rows as &$row) {
            if ($row['profile_name_enc'] !== null) {
                $row['profile_name'] = Vault::open((string) $row['profile_name_enc'], $userId) ?? '';
            }
        }
        unset($row);
        return self::sorted(self::prepare($rows));
    }

    public static function find(int $userId, int $id): ?array
    {
        $row = Database::get()->one('SELECT * FROM {bookmarks} WHERE id = ? AND user_id = ?', [$id, $userId]);
        return $row === null ? null : self::prepare([$row])[0];
    }

    /**
     * The name for the bookmark page, which only knows the bookmark key.
     * A bookmark from before 0.8.1 still has a readable name; it is
     * encrypted now that the key is known (then the readable name is gone).
     *
     * @param array<string, mixed> $bookmark raw row from findByKey()
     */
    public static function titleForKey(array $bookmark, string $key): string
    {
        if ($bookmark['title_enc'] !== null) {
            return Crypto::unlockWithToken((string) $bookmark['title_enc'], $key, self::TITLE_CONTEXT) ?? '';
        }
        $name = (string) $bookmark['name'];
        Database::get()->update('bookmarks', [
            'title_enc' => Crypto::lockWithToken($name, $key, self::TITLE_CONTEXT),
            'key_enc'   => Vault::seal($key, (int) $bookmark['user_id']),
            'name_enc'  => $bookmark['name_enc'] ?? Vault::seal($name, (int) $bookmark['user_id']),
            'name'      => '',
        ], ['id' => (int) $bookmark['id']]);
        return $name;
    }

    /**
     * Decrypts the name for the logged-in owner.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function prepare(array $rows): array
    {
        foreach ($rows as &$row) {
            if ($row['name_enc'] !== null) {
                $row['name'] = Vault::open((string) $row['name_enc'], (int) $row['user_id']) ?? '';
            }
        }
        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function sorted(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => [$a['revoked_at'] !== null, mb_strtolower($a['name']), (int) $a['id']]
            <=> [$b['revoked_at'] !== null, mb_strtolower($b['name']), (int) $b['id']]);
        return $rows;
    }

    /** Active bookmark for a key, or null (unknown or revoked). */
    public static function findByKey(string $key): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $key)) {
            return null;
        }
        return Database::get()->one(
            'SELECT * FROM {bookmarks} WHERE key_hash = ? AND revoked_at IS NULL',
            [self::hashKey($key)],
        );
    }

    /**
     * Creates a bookmark and returns [id, key]. The key is shown once and
     * never stored readable.
     *
     * @param array<string, mixed>|null $options fixed options, or null
     * @return array{0: int, 1: string}
     */
    public static function create(int $userId, string $name, ?int $profileId, ?array $options, bool $deviceLock): array
    {
        $key = Crypto::token(32);
        $id = Database::get()->insert('bookmarks', [
            'user_id'     => $userId,
            'name'        => '',
            'name_enc'    => Vault::seal($name, $userId),
            'title_enc'   => Crypto::lockWithToken($name, $key, self::TITLE_CONTEXT),
            'key_hash'    => self::hashKey($key),
            'key_enc'     => Vault::seal($key, $userId),
            'profile_id'  => $profileId,
            'options'     => $options !== null ? Options::toJson($options) : null,
            'device_lock' => $deviceLock ? 1 : 0,
            'created_at'  => gmdate('Y-m-d H:i:s'),
        ]);
        return [$id, $key];
    }

    /** @param array<string, mixed>|null $options */
    public static function update(int $userId, int $id, string $name, ?int $profileId, ?array $options, bool $deviceLock): void
    {
        $row = Database::get()->one('SELECT key_enc, title_enc FROM {bookmarks} WHERE id = ? AND user_id = ?', [$id, $userId]);
        $key = Vault::open($row['key_enc'] ?? null, $userId);
        $names = match (true) {
            $key !== null => ['name' => '', 'title_enc' => Crypto::lockWithToken($name, $key, self::TITLE_CONTEXT)],
            // Key unknown after a reset with new keys: the page keeps its title
            // until a new link is created.
            ($row['title_enc'] ?? null) !== null => [],
            // Not opened since 0.8.1 and the key is unknown: the new name is
            // not written readable (rule 12), and the old readable one goes
            // too. The page shows its general heading until a new link is
            // created (which sets the encrypted title).
            default => ['name' => '', 'title_enc' => null],
        };
        Database::get()->update('bookmarks', [
            'name_enc'        => Vault::seal($name, $userId),
            'profile_id'      => $profileId,
            'options'         => $options !== null ? Options::toJson($options) : null,
            'profile_missing' => 0,
            'device_lock'     => $deviceLock ? 1 : 0,
        ] + $names, ['id' => $id, 'user_id' => $userId]);
    }

    /** Replaces the key (the old browser bookmark stops working). Returns the new key. */
    public static function newKey(int $userId, int $id): string
    {
        $key = Crypto::token(32);
        $name = (string) (self::find($userId, $id)['name'] ?? '');
        Database::get()->update('bookmarks', [
            'key_hash'   => self::hashKey($key),
            'key_enc'    => Vault::seal($key, $userId),
            'title_enc'  => Crypto::lockWithToken($name, $key, self::TITLE_CONTEXT),
            'name'       => '',
            'revoked_at' => null,
        ], ['id' => $id, 'user_id' => $userId]);
        return $key;
    }

    /**
     * The key of a bookmark, opened with the owner's private key (needs the
     * owner to be logged in). Null for a revoked bookmark or one from before
     * 0.8.1 without a sealed key.
     */
    public static function key(int $userId, int $id): ?string
    {
        $row = Database::get()->one('SELECT key_enc, key_hash, revoked_at FROM {bookmarks} WHERE id = ? AND user_id = ?', [$id, $userId]);
        if ($row === null || $row['revoked_at'] !== null) {
            return null;
        }
        $key = Vault::open($row['key_enc'] ?? null, $userId);
        // The sealed key must still match the stored check value.
        return $key !== null && hash_equals((string) $row['key_hash'], self::hashKey($key)) ? $key : null;
    }

    public static function revoke(int $userId, int $id): void
    {
        Database::get()->run(
            'UPDATE {bookmarks} SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL',
            [gmdate('Y-m-d H:i:s'), $id, $userId],
        );
    }

    public static function delete(int $userId, int $id): void
    {
        Database::get()->run('DELETE FROM {bookmarks} WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function touch(int $id): void
    {
        Database::get()->run(
            'UPDATE {bookmarks} SET last_used_at = ? WHERE id = ?',
            [gmdate('Y-m-d H:i:s'), $id],
        );
    }

    /** @return list<array<string, mixed>> bookmarks linked to a profile */
    public static function linkedTo(int $userId, int $profileId): array
    {
        return self::sorted(self::prepare(Database::get()->all(
            'SELECT * FROM {bookmarks} WHERE user_id = ? AND profile_id = ?',
            [$userId, $profileId],
        )));
    }

    /** Called before a profile is deleted: its bookmarks fall back to the default profile. */
    public static function profileDeleted(int $userId, int $profileId): void
    {
        Database::get()->run(
            'UPDATE {bookmarks} SET profile_id = NULL, profile_missing = 1 WHERE user_id = ? AND profile_id = ?',
            [$userId, $profileId],
        );
    }

    public static function source(array $bookmark): string
    {
        if ($bookmark['options'] !== null) {
            return self::SOURCE_FIXED;
        }
        return $bookmark['profile_id'] !== null ? self::SOURCE_PROFILE : self::SOURCE_DEFAULT;
    }

    /**
     * The options that apply right now: fixed options, the linked profile
     * or the default profile.
     *
     * @return array<string, mixed>
     */
    public static function effectiveOptions(array $bookmark): array
    {
        if ($bookmark['options'] !== null) {
            return Options::fromJson((string) $bookmark['options']);
        }
        $userId = (int) $bookmark['user_id'];
        if ($bookmark['profile_id'] !== null) {
            $profile = Profiles::find($userId, (int) $bookmark['profile_id']);
            if ($profile !== null) {
                return $profile['options'];
            }
        }
        return Profiles::defaultOptions($userId);
    }
}
