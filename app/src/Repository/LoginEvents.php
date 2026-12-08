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

use Psp\Database;

/**
 * Sign-in events for security monitoring and the audit report: kind and
 * time, and the account if it is known. No address and no IP address are
 * stored (rule 12); a failed attempt with an unknown address has no
 * account. Entries older than one year are deleted by the cron job.
 */
final class LoginEvents
{
    public const SUCCESS = 'success';
    public const FAILED = 'failed';
    public const LOCKED = 'locked';          // correct password, account locked
    public const THROTTLED = 'throttled';    // refused by a rate limit
    public const CODE_FAILED = 'code_failed';
    public const CODE_BLOCKED = 'code_blocked'; // too many wrong codes: code login blocked for a day
    public const PASSWORD_CHANGED = 'password_changed';
    public const PASSWORD_RESET = 'password_reset';

    public const KEEP_DAYS = 365;

    public static function add(?int $userId, string $type): void
    {
        Database::get()->insert('login_events', [
            'user_id'    => $userId,
            'type'       => $type,
            'created_at' => Users::now(),
        ]);
    }

    /** Number of events of one kind for an account since a point in time. */
    public static function countSince(int $userId, string $type, string $since): int
    {
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {login_events} WHERE user_id = ? AND type = ? AND created_at >= ?',
            [$userId, $type, $since],
        );
    }

    /**
     * Number of events per kind in a period.
     *
     * @return array<string, int>
     */
    public static function counts(string $from, string $to): array
    {
        $rows = Database::get()->all(
            'SELECT type, COUNT(*) AS n FROM {login_events} WHERE created_at >= ? AND created_at < ? GROUP BY type',
            [$from, $to],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['type']] = (int) $row['n'];
        }
        return $out;
    }

    /**
     * Events of a period with the account's name, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function between(string $from, string $to, int $limit = 1000): array
    {
        return Database::get()->all(
            'SELECT e.*, u.name AS user_name, u.email AS user_email FROM {login_events} e
             LEFT JOIN {users} u ON u.id = e.user_id
             WHERE e.created_at >= ? AND e.created_at < ? ORDER BY e.id DESC LIMIT ' . max(1, $limit),
            [$from, $to],
        );
    }

    public static function purge(): int
    {
        return Database::get()->run(
            'DELETE FROM {login_events} WHERE created_at < ?',
            [gmdate('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400)],
        )->rowCount();
    }
}
