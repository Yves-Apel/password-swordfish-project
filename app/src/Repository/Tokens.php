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

/**
 * One-time tokens (invitations, password resets) and e-mail login codes.
 * Only an HMAC of the secret value is stored, so a database leak does not
 * reveal usable links or codes.
 */
final class Tokens
{
    public const INVITE = 'invite';
    public const RESET = 'reset';
    public const LOGIN_CODE = 'login_code';

    /** Validity in seconds. */
    public const TTL = [
        self::INVITE     => 7 * 86400,
        self::RESET      => 86400,
        self::LOGIN_CODE => 600,
    ];

    /** Wrong login code entries allowed before the code is invalidated. */
    public const MAX_CODE_ATTEMPTS = 5;

    /**
     * Creates a token and removes older unused tokens of the same type.
     * Returns the secret value that goes into the link or e-mail.
     */
    public static function issue(int $userId, string $type, ?string $value = null): string
    {
        $value ??= Crypto::token(32);
        $db = Database::get();
        $db->run('DELETE FROM {tokens} WHERE user_id = ? AND type = ? AND used_at IS NULL', [$userId, $type]);
        $db->insert('tokens', [
            'user_id'    => $userId,
            'type'       => $type,
            'token_hash' => Crypto::hmac($type . ':' . $value),
            'created_at' => gmdate('Y-m-d H:i:s'),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TTL[$type]),
        ]);
        return $value;
    }

    /** Six-digit login code. */
    public static function issueLoginCode(int $userId): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        return self::issue($userId, self::LOGIN_CODE, $code);
    }

    /** Finds a valid, unused token. Returns the token row or null. */
    public static function find(string $type, string $value): ?array
    {
        if ($value === '') {
            return null;
        }
        return Database::get()->one(
            'SELECT * FROM {tokens} WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > ?',
            [Crypto::hmac($type . ':' . $value), $type, gmdate('Y-m-d H:i:s')],
        );
    }

    public static function consume(int $tokenId): void
    {
        Database::get()->update('tokens', ['used_at' => gmdate('Y-m-d H:i:s')], ['id' => $tokenId]);
    }

    /**
     * Checks a login code for a user. Wrong entries count against the
     * current code; after MAX_CODE_ATTEMPTS it becomes invalid.
     */
    public static function checkLoginCode(int $userId, string $code): bool
    {
        $db = Database::get();
        $row = $db->one(
            'SELECT * FROM {tokens} WHERE user_id = ? AND type = ? AND used_at IS NULL AND expires_at > ?
             ORDER BY id DESC LIMIT 1',
            [$userId, self::LOGIN_CODE, gmdate('Y-m-d H:i:s')],
        );
        if ($row === null || (int) $row['attempts'] >= self::MAX_CODE_ATTEMPTS) {
            return false;
        }
        $code = (string) preg_replace('/\D/', '', $code);
        if (hash_equals((string) $row['token_hash'], Crypto::hmac(self::LOGIN_CODE . ':' . $code))) {
            self::consume((int) $row['id']);
            return true;
        }
        $db->run('UPDATE {tokens} SET attempts = attempts + 1 WHERE id = ?', [(int) $row['id']]);
        return false;
    }

    /** Removes expired and used tokens (called by the cron job). */
    public static function purge(): int
    {
        return Database::get()->run(
            'DELETE FROM {tokens} WHERE expires_at < ? OR used_at < ?',
            [gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() - 86400)],
        )->rowCount();
    }
}
