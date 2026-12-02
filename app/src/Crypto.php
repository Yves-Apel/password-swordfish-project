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
 * All cryptography of the application, built on libsodium.
 *
 * Two independent layers exist:
 *
 * 1. Server key (config: app.secret). Protects settings such as the SMTP
 *    password and keys the HMAC used for tokens and rate-limit scopes.
 *
 * 2. Per-user key pair (X25519). Protects the password history:
 *    - new entries are sealed with the user's PUBLIC key, so bookmarks and
 *      mail commands can add entries without being able to read them;
 *    - the PRIVATE key is stored encrypted with a key derived from the
 *      user's login password (Argon2id) and, separately, with the user's
 *      recovery key;
 *    - after login the private key is kept in the session, encrypted with a
 *      random key that only exists in the user's browser cookie.
 *
 * Binary values are returned base64-encoded so they can be stored in text
 * columns.
 */
final class Crypto
{
    /** Context for sodium_crypto_kdf_derive_from_key (exactly 8 bytes). */
    private const KDF_CONTEXT = 'PSP_KEY1';
    private const SUBKEY_ENCRYPT = 1;
    private const SUBKEY_HMAC = 2;

    /**
     * Key used to derive the wrapping key from a recovery key. Internal
     * value, never shown to users. It must NEVER change: existing recovery
     * keys would stop working.
     */
    private const RECOVERY_CONTEXT = 'Password Swordfish recovery v1';

    /** Crockford base32 alphabet (no I, L, O, U). */
    private const BASE32 = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    // ------------------------------------------------------------------
    // Server key
    // ------------------------------------------------------------------

    /** Creates a new master secret for config/config.php. */
    public static function newMasterSecret(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_KDF_KEYBYTES));
    }

    /** Encrypts a value with the server key. */
    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::subkey(self::SUBKEY_ENCRYPT)));
    }

    /** Decrypts a value from encrypt(); null when it was tampered with. */
    public static function decrypt(string $encoded): ?string
    {
        return self::openBox($encoded, self::subkey(self::SUBKEY_ENCRYPT));
    }

    /**
     * Encrypts a value with a key derived from a random token (e.g. the
     * token of a confirmation link). Only whoever holds the token can read
     * it; the server key alone is not enough.
     */
    public static function lockWithToken(string $plain, string $token, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::tokenKey($token, $context)));
    }

    /** Decrypts a value from lockWithToken(); null for a wrong token. */
    public static function unlockWithToken(string $encoded, string $token, string $context): ?string
    {
        return self::openBox($encoded, self::tokenKey($token, $context));
    }

    /** Keyed hash (hex) for tokens, codes and rate-limit scopes. */
    public static function hmac(string $data): string
    {
        return hash_hmac('sha256', $data, self::subkey(self::SUBKEY_HMAC));
    }

    /** URL-safe random token. */
    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    // ------------------------------------------------------------------
    // Login passwords
    // ------------------------------------------------------------------

    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algo);
    }

    // ------------------------------------------------------------------
    // Per-user key pair
    // ------------------------------------------------------------------

    /**
     * Creates a new key pair and wraps the private key with the password.
     *
     * @return array{public_key: string, secret: string, secret_enc: string, kdf_salt: string, kdf_ops: int, kdf_mem: int}
     */
    public static function createUserKeys(string $password): array
    {
        $pair = sodium_crypto_box_keypair();
        $secret = sodium_crypto_box_secretkey($pair);
        return [
            'public_key' => base64_encode(sodium_crypto_box_publickey($pair)),
            'secret'     => $secret,
        ] + self::wrapSecret($secret, $password);
    }

    /**
     * Encrypts a private key with a key derived from a password.
     *
     * @return array{secret_enc: string, kdf_salt: string, kdf_ops: int, kdf_mem: int}
     */
    public static function wrapSecret(string $secret, string $password): array
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;
        $mem = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;
        $key = self::passwordKey($password, $salt, $ops, $mem);
        return [
            'secret_enc' => self::sealBox($secret, $key),
            'kdf_salt'   => base64_encode($salt),
            'kdf_ops'    => $ops,
            'kdf_mem'    => $mem,
        ];
    }

    /**
     * Decrypts a user's private key with the login password.
     *
     * @param array<string, mixed> $user row from the users table
     */
    public static function unwrapSecret(string $password, array $user): ?string
    {
        if (empty($user['secret_enc']) || empty($user['kdf_salt'])) {
            return null;
        }
        $salt = base64_decode((string) $user['kdf_salt'], true);
        if ($salt === false) {
            return null;
        }
        $key = self::passwordKey($password, $salt, (int) $user['kdf_ops'], (int) $user['kdf_mem']);
        return self::openBox((string) $user['secret_enc'], $key);
    }

    /**
     * Creates a new recovery key.
     *
     * @return string human-readable form, e.g. "7K2M-…" (8 groups of 4)
     */
    public static function newRecoveryKey(): string
    {
        $chars = self::base32Encode(random_bytes(20));
        return implode('-', str_split($chars, 4));
    }

    /** Encrypts a private key with a recovery key. */
    public static function wrapWithRecovery(string $secret, string $recoveryKey): string
    {
        return self::sealBox($secret, self::recoveryWrappingKey($recoveryKey));
    }

    /** Decrypts a private key with a recovery key; null if it does not match. */
    public static function unwrapWithRecovery(string $recoveryKey, string $recoveryEnc): ?string
    {
        $raw = self::normaliseRecovery($recoveryKey);
        if ($raw === null || $recoveryEnc === '') {
            return null;
        }
        return self::openBox($recoveryEnc, self::recoveryWrappingKey($recoveryKey));
    }

    /** Derives the public key that belongs to a private key. */
    public static function publicFromSecret(string $secret): string
    {
        return base64_encode(sodium_crypto_box_publickey_from_secretkey($secret));
    }

    /** Encrypts a history entry for its owner (anyone may seal). */
    public static function seal(string $plain, string $publicKey): string
    {
        $public = base64_decode($publicKey, true);
        if ($public === false || strlen($public) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new \InvalidArgumentException('Invalid public key.');
        }
        return base64_encode(sodium_crypto_box_seal($plain, $public));
    }

    /** Decrypts a history entry with the owner's private key. */
    public static function open(string $cipher, string $secret, string $publicKey): ?string
    {
        $raw = base64_decode($cipher, true);
        $public = base64_decode($publicKey, true);
        if ($raw === false || $public === false) {
            return null;
        }
        $pair = sodium_crypto_box_keypair_from_secretkey_and_publickey($secret, $public);
        $plain = sodium_crypto_box_seal_open($raw, $pair);
        return $plain === false ? null : $plain;
    }

    // ------------------------------------------------------------------
    // Private key inside the session
    // ------------------------------------------------------------------

    /**
     * Encrypts the private key for storage in the session. The returned
     * cookie key is sent to the browser only; the session file alone is
     * useless without it.
     *
     * @return array{cookie_key: string, blob: string}
     */
    public static function wrapForSession(string $secret): array
    {
        $key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        return [
            'cookie_key' => rtrim(strtr(base64_encode($key), '+/', '-_'), '='),
            'blob'       => self::sealBox($secret, $key),
        ];
    }

    public static function unwrapFromSession(string $blob, string $cookieKey): ?string
    {
        $key = base64_decode(strtr($cookieKey, '-_', '+/'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            return null;
        }
        return self::openBox($blob, $key);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private static function subkey(int $id): string
    {
        $master = base64_decode((string) Config::get('app.secret', ''), true);
        if ($master === false || strlen($master) !== SODIUM_CRYPTO_KDF_KEYBYTES) {
            throw new \RuntimeException('app.secret in config/config.php is missing or invalid.');
        }
        return sodium_crypto_kdf_derive_from_key(32, $id, self::KDF_CONTEXT, $master);
    }

    private static function passwordKey(string $password, string $salt, int $ops, int $mem): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            $password,
            $salt,
            $ops,
            $mem,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    private static function sealBox(string $plain, string $key): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }

    private static function tokenKey(string $token, string $context): string
    {
        return sodium_crypto_generichash('psp-token-key:' . $context . ':' . $token, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    private static function openBox(string $encoded, string $key): ?string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
        return $plain === false ? null : $plain;
    }

    private static function recoveryWrappingKey(string $recoveryKey): string
    {
        $raw = self::normaliseRecovery($recoveryKey) ?? '';
        return sodium_crypto_generichash($raw, self::RECOVERY_CONTEXT, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /** Accepts lower case, missing dashes and look-alike characters. */
    private static function normaliseRecovery(string $input): ?string
    {
        $clean = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $input));
        $clean = strtr($clean, ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($clean) !== 32) {
            return null;
        }
        return self::base32Decode($clean);
    }

    private static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    private static function base32Decode(string $chars): ?string
    {
        $bits = '';
        foreach (str_split($chars) as $char) {
            $pos = strpos(self::BASE32, $char);
            if ($pos === false) {
                return null;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8) as $byte) {
            $out .= chr((int) bindec($byte));
        }
        return $out;
    }
}
