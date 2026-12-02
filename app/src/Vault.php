<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp;

use Psp\Repository\Users;

/**
 * Small values a user chooses (profile names, bookmark names, history
 * labels, device names) are sealed with the user's public key, like the
 * password history (rule 12 in CLAUDE.md: anonymity also towards the
 * operator).
 *
 * seal() works for any user, without a login. open() only works for the
 * logged-in owner, whose private key is unlocked in the session; for
 * everybody else (other users, admins, cron jobs) it returns null.
 */
final class Vault
{
    /** @var array{id: int, secret: string, public: string}|null */
    private static ?array $context = null;

    private static bool $loaded = false;

    /** @var array<int, string> user id => public key */
    private static array $publicKeys = [];

    /**
     * Sets the unlocked key explicitly (tests, or code that already holds
     * the secret). Pass null to lock again.
     *
     * @param array<string, mixed>|null $user
     */
    public static function unlock(?array $user, ?string $secret = null): void
    {
        self::$loaded = true;
        self::$context = $user === null || $secret === null ? null : [
            'id'     => (int) $user['id'],
            'secret' => $secret,
            'public' => (string) $user['public_key'],
        ];
    }

    /** Forgets everything (start of a new request in tests). */
    public static function reset(): void
    {
        self::$context = null;
        self::$loaded = false;
        self::$publicKeys = [];
    }

    /**
     * Seals a value for a user.
     *
     * @param array<string, mixed>|int $owner user row or id
     */
    public static function seal(string $plain, array|int $owner): string
    {
        if (is_array($owner) && (string) ($owner['public_key'] ?? '') !== '') {
            return Crypto::seal($plain, (string) $owner['public_key']);
        }
        $id = is_array($owner) ? (int) $owner['id'] : $owner;
        if (!isset(self::$publicKeys[$id])) {
            self::$publicKeys[$id] = (string) (Users::find($id)['public_key'] ?? '');
        }
        return Crypto::seal($plain, self::$publicKeys[$id]);
    }

    /** Opens a sealed value of $ownerId; null unless that user is unlocked. */
    public static function open(?string $cipher, int $ownerId): ?string
    {
        if ($cipher === null || $cipher === '') {
            return null;
        }
        $context = self::context();
        if ($context === null || $context['id'] !== $ownerId) {
            return null;
        }
        return Crypto::open($cipher, $context['secret'], $context['public']);
    }

    /** True when values of this user can be opened in this request. */
    public static function canOpen(int $ownerId): bool
    {
        return (self::context()['id'] ?? 0) === $ownerId;
    }

    /** @return array{id: int, secret: string, public: string}|null */
    private static function context(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $user = Auth::user();
            $secret = $user !== null ? Auth::secret() : null;
            self::unlock($user, $secret);
        }
        return self::$context;
    }
}
