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

/**
 * Encrypted password history.
 *
 * Writing needs only the owner's public key; reading needs the private
 * key, which is available only inside the owner's logged-in session.
 */
final class History
{
    public const SOURCES = ['web', 'mail', 'bookmark'];
    public const PER_PAGE = 20;

    /** Longest password accepted for storage. */
    public const MAX_PASSWORD_LENGTH = 512;

    /** Passwords a user may store from the generator page within 24 hours (keeps the database from being filled). */
    public const WEB_DAY_LIMIT = 5000;

    /** Passwords stored from the generator page by a user within the last $seconds. */
    public static function webCountSince(int $userId, int $seconds): int
    {
        return (int) Database::get()->value(
            "SELECT COUNT(*) FROM {history_items} i JOIN {history_batches} b ON b.id = i.batch_id
             WHERE b.user_id = ? AND b.source = 'web' AND b.created_at > ?",
            [$userId, gmdate('Y-m-d H:i:s', time() - $seconds)],
        );
    }

    /**
     * Stores one generation request.
     *
     * @param list<string> $passwords
     */
    public static function add(array $user, string $source, array $passwords, ?string $label = null): int
    {
        if (!in_array($source, self::SOURCES, true) || $passwords === []) {
            throw new \InvalidArgumentException('Invalid history entry.');
        }
        $publicKey = (string) $user['public_key'];
        return Database::get()->transaction(function (Database $db) use ($user, $source, $passwords, $label, $publicKey): int {
            $batchId = $db->insert('history_batches', [
                'user_id'      => (int) $user['id'],
                'source'       => $source,
                // Bookmark name or mail command: sealed like the passwords.
                'label_enc'    => $label !== null && $label !== '' ? Crypto::seal($label, $publicKey) : null,
                'item_count'   => count($passwords),
                'created_at'   => gmdate('Y-m-d H:i:s'),
            ]);
            foreach (array_values($passwords) as $position => $password) {
                $db->insert('history_items', [
                    'batch_id' => $batchId,
                    'position' => $position,
                    'cipher'   => Crypto::seal($password, $publicKey),
                ]);
            }
            return $batchId;
        });
    }

    /**
     * One page of batches with their items (still encrypted).
     *
     * @return array{batches: list<array<string, mixed>>, total: int}
     */
    public static function page(int $userId, int $page, string $source = '', string $used = ''): array
    {
        $db = Database::get();
        [$where, $params] = self::filter($userId, $source, $used);

        $total = (int) $db->value("SELECT COUNT(*) FROM {history_batches} b WHERE $where", $params);
        // A page number from the address could be huge (integer overflow
        // in the offset): stay within the pages that exist.
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $last);
        $offset = ($page - 1) * self::PER_PAGE;
        $batches = $db->all(
            "SELECT b.* FROM {history_batches} b WHERE $where ORDER BY b.created_at DESC, b.id DESC
             LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params,
        );
        if ($batches !== []) {
            $ids = array_map(static fn (array $b): int => (int) $b['id'], $batches);
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $items = $db->all(
                "SELECT id, batch_id, position, used, note_cipher IS NOT NULL AS has_note
                 FROM {history_items} WHERE batch_id IN ($marks) ORDER BY position",
                $ids,
            );
            $byBatch = [];
            foreach ($items as $item) {
                $byBatch[(int) $item['batch_id']][] = $item;
            }
            foreach ($batches as &$batch) {
                $batch['items'] = $byBatch[(int) $batch['id']] ?? [];
                $batch['source_label'] = Vault::open($batch['label_enc'], $userId) ?? $batch['source_label'];
            }
        }
        return ['batches' => $batches, 'total' => $total];
    }

    /** Item row including ciphertexts, only if it belongs to the user. */
    public static function item(int $userId, int $itemId): ?array
    {
        return Database::get()->one(
            'SELECT i.* FROM {history_items} i JOIN {history_batches} b ON b.id = i.batch_id
             WHERE i.id = ? AND b.user_id = ? AND b.pending_rescue = 0',
            [$itemId, $userId],
        );
    }

    /** Decrypts an item for its owner. */
    public static function reveal(array $user, string $secret, int $itemId): ?array
    {
        $item = self::item((int) $user['id'], $itemId);
        if ($item === null) {
            return null;
        }
        $public = (string) $user['public_key'];
        return [
            'password' => Crypto::open((string) $item['cipher'], $secret, $public),
            'note'     => $item['note_cipher'] !== null ? Crypto::open((string) $item['note_cipher'], $secret, $public) : null,
        ];
    }

    /**
     * Decrypts all items of one batch for its owner, in their original order.
     *
     * @return list<array{id: int, password: ?string, note: ?string}>|null null if the batch is not the user's
     */
    public static function revealBatch(array $user, string $secret, int $batchId): ?array
    {
        $db = Database::get();
        $owner = $db->value('SELECT user_id FROM {history_batches} WHERE id = ? AND pending_rescue = 0', [$batchId]);
        if ($owner === null || (int) $owner !== (int) $user['id']) {
            return null;
        }
        $public = (string) $user['public_key'];
        $result = [];
        foreach ($db->all('SELECT id, cipher, note_cipher FROM {history_items} WHERE batch_id = ? ORDER BY position', [$batchId]) as $item) {
            $result[] = [
                'id'       => (int) $item['id'],
                'password' => Crypto::open((string) $item['cipher'], $secret, $public),
                'note'     => $item['note_cipher'] !== null ? Crypto::open((string) $item['note_cipher'], $secret, $public) : null,
            ];
        }
        return $result;
    }

    public static function setUsed(int $userId, int $itemId, bool $used): bool
    {
        if (self::item($userId, $itemId) === null) {
            return false;
        }
        Database::get()->update('history_items', ['used' => $used ? 1 : 0], ['id' => $itemId]);
        return true;
    }

    public static function setNote(array $user, int $itemId, string $note): bool
    {
        if (self::item((int) $user['id'], $itemId) === null) {
            return false;
        }
        Database::get()->update('history_items', [
            'note_cipher' => $note === '' ? null : Crypto::seal($note, (string) $user['public_key']),
        ], ['id' => $itemId]);
        return true;
    }

    public static function deleteBatch(int $userId, int $batchId): void
    {
        Database::get()->run('DELETE FROM {history_batches} WHERE id = ? AND user_id = ?', [$batchId, $userId]);
    }

    public static function deleteAll(int $userId): int
    {
        return Database::get()->run('DELETE FROM {history_batches} WHERE user_id = ?', [$userId])->rowCount();
    }

    /**
     * Deletes the given entries (batches) of the user. Ids of other users
     * are ignored.
     *
     * @param list<int> $batchIds
     * @return int number of deleted entries
     */
    public static function deleteSelected(int $userId, array $batchIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $batchIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return 0;
        }
        $deleted = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $deleted += Database::get()->run(
                "DELETE FROM {history_batches} WHERE user_id = ? AND id IN ($marks)",
                [$userId, ...$chunk],
            )->rowCount();
        }
        return $deleted;
    }

    /**
     * Number of entries matching a filter (same rules as the history page).
     */
    public static function count(int $userId, string $source = '', string $used = ''): int
    {
        [$where, $params] = self::filter($userId, $source, $used);
        return (int) Database::get()->value("SELECT COUNT(*) FROM {history_batches} b WHERE $where", $params);
    }

    /**
     * Deletes all entries matching a filter. An entry counts as used as
     * soon as one of its passwords is marked as used (same rule as the
     * filter on the history page).
     *
     * @return int number of deleted entries
     */
    public static function deleteFiltered(int $userId, string $source, string $used): int
    {
        [$where, $params] = self::filter($userId, $source, $used);
        $ids = array_map(
            static fn (array $row): int => (int) $row['id'],
            Database::get()->all("SELECT b.id FROM {history_batches} b WHERE $where", $params),
        );
        return self::deleteSelected($userId, $ids);
    }

    /** Number of single passwords the user marked as used. */
    public static function countUsedItems(int $userId): int
    {
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {history_items} i JOIN {history_batches} b ON b.id = i.batch_id
             WHERE b.user_id = ? AND b.pending_rescue = 0 AND i.used = 1',
            [$userId],
        );
    }

    /**
     * Deletes only the passwords marked as used. The other passwords of a
     * group stay; a group without passwords left is deleted.
     *
     * @return int number of deleted passwords
     */
    public static function deleteUsedItems(int $userId): int
    {
        return Database::get()->transaction(static function (Database $db) use ($userId): int {
            $batches = array_map('intval', array_column($db->all(
                'SELECT DISTINCT b.id FROM {history_batches} b JOIN {history_items} i ON i.batch_id = b.id
                 WHERE b.user_id = ? AND b.pending_rescue = 0 AND i.used = 1',
                [$userId],
            ), 'id'));
            $deleted = 0;
            foreach ($batches as $batchId) {
                $deleted += $db->run('DELETE FROM {history_items} WHERE batch_id = ? AND used = 1', [$batchId])->rowCount();
                $left = (int) $db->value('SELECT COUNT(*) FROM {history_items} WHERE batch_id = ?', [$batchId]);
                if ($left === 0) {
                    $db->run('DELETE FROM {history_batches} WHERE id = ? AND user_id = ?', [$batchId, $userId]);
                } else {
                    $db->update('history_batches', ['item_count' => $left], ['id' => $batchId]);
                }
            }
            return $deleted;
        });
    }

    /** Number of the user's entries older than the given number of days. */
    public static function countOlderThan(int $userId, int $days): int
    {
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {history_batches} WHERE user_id = ? AND created_at < ?',
            [$userId, gmdate('Y-m-d H:i:s', time() - $days * 86400)],
        );
    }

    /** Deletes the user's entries older than the given number of days. */
    public static function deleteOlderThan(int $userId, int $days): int
    {
        if ($days <= 0) {
            return 0;
        }
        return Database::get()->run(
            'DELETE FROM {history_batches} WHERE user_id = ? AND created_at < ?',
            [$userId, gmdate('Y-m-d H:i:s', time() - $days * 86400)],
        )->rowCount();
    }

    /**
     * WHERE clause (on alias "b") and parameters for the history filters.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private static function filter(int $userId, string $source, string $used): array
    {
        // Entries set aside for a rescue are sealed with an older key.
        $where = 'b.user_id = ? AND b.pending_rescue = 0';
        $params = [$userId];
        if (in_array($source, self::SOURCES, true)) {
            $where .= ' AND b.source = ?';
            $params[] = $source;
        }
        if ($used === 'used') {
            $where .= ' AND EXISTS (SELECT 1 FROM {history_items} i WHERE i.batch_id = b.id AND i.used = 1)';
        } elseif ($used === 'unused') {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM {history_items} i WHERE i.batch_id = b.id AND i.used = 1)';
        }
        return [$where, $params];
    }

    /** Deletes entries older than the retention period (0 = keep forever). */
    public static function purge(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }
        return Database::get()->run(
            'DELETE FROM {history_batches} WHERE created_at < ?',
            [gmdate('Y-m-d H:i:s', time() - $days * 86400)],
        )->rowCount();
    }
}
