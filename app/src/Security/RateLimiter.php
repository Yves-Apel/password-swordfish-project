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

use Psp\Crypto;
use Psp\Database;

/**
 * Counts attempts per scope (e.g. "login by this IP") in a sliding window.
 *
 * Scopes are stored as HMAC values, so neither IP addresses nor e-mail
 * addresses end up in the table in readable form.
 */
final class RateLimiter
{
    /** True when the scope has reached $max attempts within $window seconds. */
    public static function tooMany(string $scope, int $max, int $window): bool
    {
        $count = (int) Database::get()->value(
            'SELECT COUNT(*) FROM {attempts} WHERE scope_hash = ? AND created_at > ?',
            [Crypto::hmac('rl:' . $scope), gmdate('Y-m-d H:i:s', time() - $window)],
        );
        return $count >= $max;
    }

    public static function hit(string $scope): void
    {
        Database::get()->insert('attempts', [
            'scope_hash' => Crypto::hmac('rl:' . $scope),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public static function clear(string $scope): void
    {
        Database::get()->run('DELETE FROM {attempts} WHERE scope_hash = ?', [Crypto::hmac('rl:' . $scope)]);
    }

    /** Deletes entries older than one day (called by the cron job). */
    public static function purge(): int
    {
        return Database::get()->run(
            'DELETE FROM {attempts} WHERE created_at < ?',
            [gmdate('Y-m-d H:i:s', time() - 86400)],
        )->rowCount();
    }
}
