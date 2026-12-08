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
 * Who is logged in, and access to their unlocked private key.
 *
 * Login is a two-step process:
 *  1. password check → a session is created and the private key is
 *     unlocked (it is needed later and the password is not kept);
 *  2. e-mail code or emergency code, if two-factor login applies.
 * Only after step 2 is the user considered logged in.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    /**
     * Key cookie value set during the current request. The browser only
     * sends it back from the next request on; it is never stored in the
     * session (the session file alone must not be able to decrypt the key).
     */
    private static ?string $freshCookieKey = null;

    /** The logged-in user, or null. */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = (int) Session::get('uid', 0);
        if ($id <= 0) {
            return null;
        }
        $user = Users::find($id);
        if ($user === null
            || $user['status'] !== Users::STATUS_ACTIVE
            || (int) $user['session_version'] !== (int) Session::get('sv', -1)
        ) {
            Session::destroy();
            return null;
        }
        self::$user = $user;
        return $user;
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    /** Admins and super admins (super admins have all admin rights). */
    public static function isAdmin(): bool
    {
        return in_array(self::user()['role'] ?? '', [Users::ROLE_ADMIN, Users::ROLE_SUPERADMIN], true);
    }

    public static function isSuperadmin(): bool
    {
        return (self::user()['role'] ?? '') === Users::ROLE_SUPERADMIN;
    }

    /** Whether the second login step is required for this user. */
    public static function needsSecondFactor(array $user): bool
    {
        if (Config::get('security.disable_2fa', false) === true) {
            return false;
        }
        return (int) $user['twofa_enabled'] === 1 || Settings::bool('require_2fa')
            || $user['role'] === Users::ROLE_SUPERADMIN; // always for super admins
    }

    /**
     * Step 1 succeeded: start the session in "pending" state and keep the
     * unlocked private key (encrypted with a cookie-held key).
     */
    public static function beginLogin(array $user, string $secret): void
    {
        Session::begin();
        self::storeSecret($secret);
        Session::set('pending_uid', (int) $user['id']);
        Session::set('pending_at', time());
    }

    /** The user waiting for the second step, if any (valid 10 minutes). */
    public static function pendingUser(): ?array
    {
        $id = (int) Session::get('pending_uid', 0);
        if ($id <= 0 || time() - (int) Session::get('pending_at', 0) > 600) {
            return null;
        }
        return Users::find($id);
    }

    /** Completes the login. */
    public static function completeLogin(array $user): void
    {
        $key = Session::get('sk');
        $next = Session::get('login_next');
        Session::begin(); // new session id after privilege change
        if (is_string($key)) {
            Session::set('sk', $key);
        }
        if (is_string($next) && $next !== '') {
            Session::set('login_next', $next);
        }
        Session::set('uid', (int) $user['id']);
        Session::set('sv', (int) $user['session_version']);
        Users::update((int) $user['id'], ['last_login_at' => Users::now()]);
        \Psp\Repository\LoginEvents::add((int) $user['id'], \Psp\Repository\LoginEvents::SUCCESS);
        self::$user = Users::find((int) $user['id']);
        self::$loaded = true;
        Lang::set((string) $user['lang']);
        // This browser may now skip the attempt limit of the account.
        \Psp\Security\KnownDevice::remember(self::$user ?? $user);
    }

    /**
     * The unlocked private key of the logged-in user, or null when it is
     * not available (e.g. the key cookie was deleted).
     */
    public static function secret(): ?string
    {
        $blob = Session::get('sk');
        $cookie = self::$freshCookieKey ?? ($_COOKIE[Session::KEY_COOKIE] ?? null);
        if (!is_string($blob) || !is_string($cookie)) {
            return null;
        }
        return Crypto::unwrapFromSession($blob, $cookie);
    }

    /** The key from the psp_key cookie of this request (or the one just set), or null. */
    public static function cookieKey(): ?string
    {
        $cookie = self::$freshCookieKey ?? ($_COOKIE[Session::KEY_COOKIE] ?? null);
        return is_string($cookie) && $cookie !== '' ? $cookie : null;
    }

    /** Replaces the key kept in the session (after password changes). */
    public static function storeSecret(string $secret): void
    {
        $wrapped = Crypto::wrapForSession($secret);
        Session::set('sk', $wrapped['blob']);
        self::$freshCookieKey = $wrapped['cookie_key'];
        Session::setCookie(Session::KEY_COOKIE, $wrapped['cookie_key']);
    }

    /** Keeps the current session valid after the session version changed. */
    public static function refreshSessionVersion(int $version): void
    {
        Session::set('sv', $version);
        self::$loaded = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }
}
