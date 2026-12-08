<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Security;

use Psp\Database;
use Psp\Settings;

/**
 * Limits for requests without login (bookmarks, later mail commands),
 * per user over all ways together. A request with one password counts as
 * "single", a request with 2 to 5 passwords as one "group" request.
 * Logged in, there are no limits. The administrator sets the values.
 */
final class Limits
{
    public const SINGLE = 'single';
    public const GROUP = 'group';

    /** Setting name => default. Windows: burst = 10 minutes, hour, day. */
    public const DEFAULTS = [
        'limit_single_burst' => 5,
        'limit_single_hour'  => 10,
        'limit_single_day'   => 30,
        'limit_group_hour'   => 2,
        'limit_group_day'    => 4,
    ];

    /** @return list<array{0: int, 1: int}> [max, window in seconds] for a kind */
    public static function rules(string $kind): array
    {
        $get = static fn (string $name): int => max(0, Settings::int($name));
        return $kind === self::GROUP
            ? [[$get('limit_group_hour'), 3600], [$get('limit_group_day'), 86400]]
            : [[$get('limit_single_burst'), 600], [$get('limit_single_hour'), 3600], [$get('limit_single_day'), 86400]];
    }

    public static function kind(int $count): string
    {
        return $count > 1 ? self::GROUP : self::SINGLE;
    }

    /**
     * Null when the request is allowed, otherwise the Unix time from which
     * it is allowed again.
     */
    public static function blockedUntil(int $userId, string $kind): ?int
    {
        $now = time();
        $until = null;
        foreach (self::rules($kind) as [$max, $window]) {
            $since = gmdate('Y-m-d H:i:s', $now - $window);
            $rows = Database::get()->all(
                'SELECT created_at FROM {usage_log} WHERE user_id = ? AND kind = ? AND created_at > ?
                 ORDER BY created_at DESC',
                [$userId, $kind, $since],
            );
            if (count($rows) >= $max) {
                // Allowed again when the oldest request that still counts
                // leaves the window.
                $oldest = $max > 0 ? $rows[$max - 1]['created_at'] : gmdate('Y-m-d H:i:s', $now);
                $free = strtotime($oldest . ' UTC') + $window + 1;
                $until = max($until ?? 0, $free);
            }
        }
        return $until;
    }

    /** Number of entries of a kind for a user within the last $window seconds. */
    public static function countSince(int $userId, string $kind, int $window): int
    {
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {usage_log} WHERE user_id = ? AND kind = ? AND created_at > ?',
            [$userId, $kind, gmdate('Y-m-d H:i:s', time() - $window)],
        );
    }

    public static function record(int $userId, string $kind): void
    {
        Database::get()->insert('usage_log', [
            'user_id'    => $userId,
            'kind'       => $kind,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** Deletes entries older than one day (called by the cron job). */
    public static function purge(): int
    {
        return Database::get()->run(
            'DELETE FROM {usage_log} WHERE created_at < ?',
            [gmdate('Y-m-d H:i:s', time() - 86400)],
        )->rowCount();
    }
}
