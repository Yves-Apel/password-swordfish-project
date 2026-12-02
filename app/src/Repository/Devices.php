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
use Psp\Request;
use Psp\Vault;

/**
 * Devices approved for bookmarks with "device approval".
 *
 * A browser is approved by logging in once; it then keeps a random token
 * in the cookie psp_device (only its HMAC is stored). Each device can be
 * blocked on its own. Background: without a login a device cannot be
 * recognised reliably, and bookmark sync tools copy the same key to every
 * device.
 */
final class Devices
{
    public const COOKIE = 'psp_device';

    /** About 400 days, the longest lifetime browsers accept. */
    public const LIFETIME = 34560000;

    private static function hash(string $token): string
    {
        return Crypto::hmac('device:' . $token);
    }

    /** @return list<array<string, mixed>> */
    public static function forUser(int $userId): array
    {
        $rows = Database::get()->all(
            'SELECT * FROM {devices} WHERE user_id = ? ORDER BY revoked_at IS NOT NULL, last_used_at DESC, id DESC',
            [$userId],
        );
        foreach ($rows as &$row) {
            // Sealed for the owner (rule 12 in CLAUDE.md); readable only when logged in.
            $row['label'] = Vault::open($row['label_enc'], $userId) ?? (string) $row['label'];
        }
        return $rows;
    }

    /** The active device of this browser for the user, or null. */
    public static function current(int $userId): ?array
    {
        $token = (string) ($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        return Database::get()->one(
            'SELECT * FROM {devices} WHERE token_hash = ? AND user_id = ? AND revoked_at IS NULL',
            [self::hash($token), $userId],
        );
    }

    /** Approves this browser for the user and sets the cookie. */
    public static function approve(int $userId): void
    {
        if (self::current($userId) !== null) {
            return;
        }
        $token = Crypto::token(32);
        Database::get()->insert('devices', [
            'user_id'    => $userId,
            'token_hash' => self::hash($token),
            'label'      => '',
            'label_enc'  => Vault::seal(self::label((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), $userId),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        setcookie(self::COOKIE, $token, [
            'expires'  => time() + self::LIFETIME,
            'path'     => '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function touch(int $id): void
    {
        Database::get()->run('UPDATE {devices} SET last_used_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $id]);
    }

    public static function revoke(int $userId, int $id): void
    {
        Database::get()->run(
            'UPDATE {devices} SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL',
            [gmdate('Y-m-d H:i:s'), $id, $userId],
        );
    }

    public static function delete(int $userId, int $id): void
    {
        Database::get()->run('DELETE FROM {devices} WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** Short description from the user agent, e.g. "Firefox · macOS". */
    public static function label(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Vivaldi') => 'Vivaldi',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => '?',
        };
        $system = match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Linux') => 'Linux',
            default => '?',
        };
        return $browser . ' · ' . $system;
    }
}
