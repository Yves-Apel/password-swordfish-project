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
use Psp\Request;
use Psp\Url;

/**
 * Browsers that signed in successfully before ("known devices").
 *
 * The attempt limit per account (8 wrong passwords in 15 minutes) would let
 * a stranger lock the real user out just by typing wrong passwords. A
 * browser that once completed the sign-in carries a cookie that proves it;
 * for it the account limit does not apply (it has its own counter, and the
 * limit per network address applies as always).
 *
 * The cookie holds up to MAX_ENTRIES tokens (several accounts on one
 * device). A token is an expiry time and an HMAC of account id, expiry and
 * session version: nothing is stored on the server, and a new password, a
 * reset or "sign out everywhere" makes old tokens worthless. It is set only
 * after a complete sign-in, never on the login page itself (rule 4).
 */
final class KnownDevice
{
    public const COOKIE = 'psp_known';
    public const LIFETIME = 180 * 86400;
    private const MAX_ENTRIES = 5;

    /** @param array<string, mixed> $user */
    private static function mac(array $user, int $expires): string
    {
        return substr(Crypto::hmac('known-device:' . (int) $user['id'] . ':' . $expires . ':' . (int) $user['session_version']), 0, 32);
    }

    /** @return list<string> */
    private static function entries(): array
    {
        $raw = (string) ($_COOKIE[self::COOKIE] ?? '');
        if ($raw === '' || strlen($raw) > 400) {
            return [];
        }
        return array_values(array_filter(explode('.', $raw), static fn (string $t): bool => (bool) preg_match('/^\d{10}-[0-9a-f]{32}$/', $t)));
    }

    /**
     * The token of this browser for the account, or null.
     *
     * @param array<string, mixed> $user
     */
    public static function token(array $user): ?string
    {
        foreach (self::entries() as $entry) {
            [$expires, $mac] = explode('-', $entry, 2);
            if ((int) $expires > time() && hash_equals(self::mac($user, (int) $expires), $mac)) {
                return $entry;
            }
        }
        return null;
    }

    /**
     * Marks this browser as known for the account (after a complete sign-in).
     *
     * @param array<string, mixed> $user with the current session version
     */
    public static function remember(array $user): void
    {
        if (headers_sent()) {
            return;
        }
        $expires = time() + self::LIFETIME;
        $keep = array_filter(self::entries(), static function (string $entry) use ($user): bool {
            [$exp, $mac] = explode('-', $entry, 2);
            // Drop expired tokens and older tokens of the same account.
            return (int) $exp > time() && !hash_equals(self::mac($user, (int) $exp), $mac);
        });
        $entries = array_slice(array_merge([$expires . '-' . self::mac($user, $expires)], array_values($keep)), 0, self::MAX_ENTRIES);
        setcookie(self::COOKIE, implode('.', $entries), [
            'expires'  => $expires,
            'path'     => (Url::basePath() ?: '') . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
