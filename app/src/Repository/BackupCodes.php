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
 * Emergency codes for the second login step. Each code works once and
 * replaces the e-mail code, e.g. when mail delivery is broken.
 */
final class BackupCodes
{
    public const COUNT = 10;

    /** Characters without look-alikes. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Replaces all codes of a user with new ones.
     *
     * @return list<string> the new codes, shown once
     */
    public static function regenerate(int $userId): array
    {
        $db = Database::get();
        $codes = [];
        $db->transaction(function (Database $db) use ($userId, &$codes): void {
            $db->run('DELETE FROM {backup_codes} WHERE user_id = ?', [$userId]);
            for ($i = 0; $i < self::COUNT; $i++) {
                $code = self::randomCode();
                $codes[] = $code;
                $db->insert('backup_codes', [
                    'user_id'   => $userId,
                    'code_hash' => Crypto::hmac('backup:' . self::normalize($code)),
                ]);
            }
        });
        return $codes;
    }

    /** Uses a code. Returns true if it was valid and unused. */
    public static function use(int $userId, string $input): bool
    {
        $hash = Crypto::hmac('backup:' . self::normalize($input));
        $db = Database::get();
        $row = $db->one(
            'SELECT id FROM {backup_codes} WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
            [$userId, $hash],
        );
        if ($row === null) {
            return false;
        }
        $db->update('backup_codes', ['used_at' => gmdate('Y-m-d H:i:s')], ['id' => (int) $row['id']]);
        return true;
    }

    public static function remaining(int $userId): int
    {
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {backup_codes} WHERE user_id = ? AND used_at IS NULL',
            [$userId],
        );
    }

    /** Format: XXXXX-XXXXX (50 bits). */
    private static function randomCode(): string
    {
        $chars = '';
        for ($i = 0; $i < 10; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return substr($chars, 0, 5) . '-' . substr($chars, 5);
    }

    private static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $code));
    }
}
