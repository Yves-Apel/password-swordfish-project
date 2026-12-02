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

use Psp\Lang;
use Psp\Settings;

/**
 * Rules for sign-in passwords, set by admins (Settings → Sign-in
 * passwords). Defaults follow NIST SP 800-63B: a minimum length, no rules
 * for character classes, and no passwords from lists of common ones.
 *
 * Character classes can still be required, because many companies ask
 * for them; the settings page explains why it is not recommended.
 *
 * The list of common passwords (app/data/common-passwords.txt) holds the
 * entries of 12 to 64 characters from the 1,000,000 most common ones of
 * the "xato-net-10-million-passwords" list in SecLists (MIT licence),
 * lower case. It is compared without regard to case.
 */
final class PasswordPolicy
{
    public const FLOOR = 12;
    public const CEILING = 64;
    public const MAX_LENGTH = 1024;

    /** Character classes that can be required, with their test. */
    public const CLASSES = [
        'lower'  => '/\p{Ll}/u',
        'upper'  => '/\p{Lu}/u',
        'digit'  => '/\p{Nd}/u',
        'symbol' => '/[^\p{L}\p{Nd}\s]/u',
    ];

    public static function minLength(): int
    {
        return max(self::FLOOR, min(self::CEILING, self::setting('pw_min_length', self::FLOOR)));
    }

    /** @return list<string> required classes, keys of CLASSES */
    public static function classes(): array
    {
        return array_values(array_filter(array_keys(self::CLASSES), static fn (string $c): bool => self::setting('pw_require_' . $c, 0) === 1));
    }

    public static function blocksCommon(): bool
    {
        return self::setting('pw_block_common', 1) === 1;
    }

    /**
     * Problem with a new password as a text key, or null when it is fine.
     * Use params() for the placeholders of the text.
     */
    public static function check(string $password, string $confirm, string $email = '', string $name = ''): ?string
    {
        $length = mb_strlen($password);
        if ($length < self::minLength()) {
            return 'password.error_short';
        }
        if ($length > self::MAX_LENGTH) {
            return 'password.error_long';
        }
        foreach (self::classes() as $class) {
            if (preg_match(self::CLASSES[$class], $password) !== 1) {
                return 'password.error_classes';
            }
        }
        if (self::blocksCommon() && self::isCommon($password)) {
            return 'password.error_common';
        }
        if (self::isPersonal($password, $email, $name)) {
            return 'password.error_personal';
        }
        if (!hash_equals($password, $confirm)) {
            return 'password.error_mismatch';
        }
        return null;
    }

    /** @return array<string, string|int> placeholders for the texts */
    public static function params(?string $lang = null): array
    {
        return ['min' => self::minLength(), 'classes' => self::classList($lang)];
    }

    /** The rules in one sentence, e.g. for hints under fields and the invitation mail. */
    public static function describe(?string $lang = null): string
    {
        $parts = [Lang::t('password.rule_min', ['min' => self::minLength()], $lang)];
        if (self::classes() !== []) {
            $parts[] = Lang::t('password.rule_classes', ['classes' => self::classList($lang)], $lang);
        }
        if (self::blocksCommon()) {
            $parts[] = Lang::t('password.rule_common', [], $lang);
        }
        return implode(' ', $parts);
    }

    /** "upper case letters, digits" in the given language. */
    public static function classList(?string $lang = null): string
    {
        return implode(', ', array_map(static fn (string $c): string => Lang::t('password.class_' . $c, [], $lang), self::classes()));
    }

    public static function isCommon(string $password): bool
    {
        $needle = mb_strtolower($password);
        // One character repeated ("aaaaaaaaaaaa") is as weak as a listed one.
        if (preg_match('/^(.)\1*$/us', $needle) === 1) {
            return true;
        }
        $list = @file(dirname(__DIR__, 2) . '/data/common-passwords.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return is_array($list) && in_array($needle, $list, true);
    }

    /** The password contains the address, its part before the @ or the name (from 4 characters). */
    public static function isPersonal(string $password, string $email, string $name): bool
    {
        $hay = mb_strtolower($password);
        $email = mb_strtolower(trim($email));
        $local = explode('@', $email)[0];
        foreach ([$email, $local, mb_strtolower(trim($name))] as $part) {
            if (mb_strlen($part) >= 4 && str_contains($hay, $part)) {
                return true;
            }
        }
        return false;
    }

    /** Setting as integer; the installer has no database yet and uses the default. */
    private static function setting(string $name, int $default): int
    {
        try {
            $value = Settings::get($name);
            return $value === '' ? $default : (int) $value;
        } catch (\Throwable) {
            return $default;
        }
    }
}
