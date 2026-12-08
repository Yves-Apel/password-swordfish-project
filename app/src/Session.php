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

/**
 * PHP sessions with one important rule: a session (and therefore a cookie)
 * is only created after the password has been checked successfully.
 * The login page and the public generator never set a cookie.
 *
 * Existing sessions are resumed only when the browser already sends the
 * session cookie.
 */
final class Session
{
    public const COOKIE = 'psp_session';

    /** Second cookie: key that decrypts the private key kept in the session. */
    public const KEY_COOKIE = 'psp_key';

    /** Idle timeout and absolute lifetime in seconds. */
    private const IDLE = 7200;
    private const ABSOLUTE = 43200;

    private static bool $active = false;

    /** Resumes an existing session if the browser sent its cookie. */
    public static function resume(): bool
    {
        if (self::$active) {
            return true;
        }
        if (empty($_COOKIE[self::COOKIE])) {
            return false;
        }
        self::configure();
        session_start();
        self::$active = true;

        $now = time();
        $started = (int) ($_SESSION['_started'] ?? 0);
        $seen = (int) ($_SESSION['_seen'] ?? 0);
        if ($started === 0 || $now - $seen > self::IDLE || $now - $started > self::ABSOLUTE) {
            self::destroy();
            return false;
        }
        $_SESSION['_seen'] = $now;
        return true;
    }

    /** Starts a fresh session (after a successful password check). */
    public static function begin(): void
    {
        if (!self::$active) {
            self::configure();
            session_start();
            self::$active = true;
        }
        session_regenerate_id(true);
        $_SESSION = ['_started' => time(), '_seen' => time()];
    }

    public static function active(): bool
    {
        return self::$active;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$active ? ($_SESSION[$key] ?? $default) : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        if (self::$active) {
            $_SESSION[$key] = $value;
        }
    }

    public static function forget(string $key): void
    {
        if (self::$active) {
            unset($_SESSION[$key]);
        }
    }

    /** One-time message shown on the next page. */
    public static function flash(string $type, string $message): void
    {
        if (self::$active) {
            // Messages often name a bookmark, profile or address: sealed,
            // so the session file on the server shows nothing (rule 12).
            $_SESSION['_flash'][] = ['type' => $type, 'message' => self::seal($message)];
        }
    }

    /** @return list<array{type: string, message: string}> */
    public static function takeFlash(): array
    {
        if (!self::$active) {
            return [];
        }
        $messages = [];
        foreach ($_SESSION['_flash'] ?? [] as $item) {
            $text = self::open($item['message'] ?? '');
            if (is_string($text)) {
                $messages[] = ['type' => (string) ($item['type'] ?? 'info'), 'message' => $text];
            }
        }
        unset($_SESSION['_flash']);
        return $messages;
    }

    /**
     * Stores a value that must not be readable in the session file (e.g. a
     * new bookmark link with its key). It is encrypted with a key derived
     * from the psp_key cookie, which only the browser holds. Without that
     * cookie (before login) the value is stored as it is.
     */
    public static function setSealed(string $name, mixed $value): void
    {
        self::set($name, ['_sealed' => self::seal((string) json_encode($value))]);
    }

    /** Reads a value stored with setSealed() (null when it cannot be opened). */
    public static function getSealed(string $name): mixed
    {
        $value = self::get($name);
        if (!is_array($value) || !array_key_exists('_sealed', $value)) {
            return $value;
        }
        $json = self::open($value['_sealed']);
        return is_string($json) ? json_decode($json, true) : null;
    }

    /** @return string|array{s: string} the text, or its sealed form when a key is available */
    private static function seal(string $text): string|array
    {
        $key = self::sealKey();
        if ($key === null) {
            return $text;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return ['s' => base64_encode($nonce . sodium_crypto_secretbox($text, $nonce, $key))];
    }

    private static function open(mixed $stored): ?string
    {
        if (is_string($stored)) {
            return $stored;
        }
        if (!is_array($stored) || !is_string($stored['s'] ?? null)) {
            return null;
        }
        $key = self::sealKey();
        $raw = base64_decode($stored['s'], true);
        if ($key === null || $raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $key,
        );
        return $plain === false ? null : $plain;
    }

    /** Encryption key for session values: derived from the psp_key cookie. */
    private static function sealKey(): ?string
    {
        $cookie = Auth::cookieKey();
        $raw = $cookie !== null ? base64_decode(strtr($cookie, '-_', '+/'), true) : false;
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            return null;
        }
        return sodium_crypto_generichash('psp-session-values', $raw, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /** Ends the session and removes both cookies. */
    public static function destroy(): void
    {
        if (self::$active) {
            $_SESSION = [];
            session_destroy();
            self::$active = false;
        }
        self::expireCookie(self::COOKIE);
        self::expireCookie(self::KEY_COOKIE);
    }

    /** Sets a cookie with the same safe attributes as the session cookie. */
    public static function setCookie(string $name, string $value): void
    {
        setcookie($name, $value, self::cookieOptions());
    }

    private static function expireCookie(string $name): void
    {
        if (isset($_COOKIE[$name]) && !headers_sent()) {
            setcookie($name, '', ['expires' => time() - 3600] + self::cookieOptions());
        }
    }

    /** @return array<string, mixed> */
    private static function cookieOptions(): array
    {
        return [
            'expires'  => 0,
            'path'     => (Url::basePath() ?: '') . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    private static function configure(): void
    {
        $dir = PSP_STORAGE . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE);
        session_name(self::COOKIE);
        session_cache_limiter('nocache');
        $options = self::cookieOptions();
        unset($options['expires']);
        session_set_cookie_params(['lifetime' => 0] + $options);
    }
}
