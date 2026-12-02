<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Generator;

/**
 * Generates random character passwords.
 *
 * Every character is drawn with random_int(), which uses the operating
 * system's cryptographically secure random source. Each installation and
 * each request therefore produces independent, unpredictable results.
 *
 * Required character classes ("at least one digit", …) are enforced by
 * rejection sampling: a whole password is drawn from the combined
 * alphabet and discarded if a class is missing. This keeps the result
 * uniformly distributed over all valid passwords, unlike "insert one digit
 * and shuffle", which favours certain positions.
 *
 * The character sets are mirrored in public/assets/js/generator.js.
 */
final class RandomGenerator
{
    public const LOWER = 'abcdefghijklmnopqrstuvwxyz';
    public const UPPER = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    public const DIGITS = '0123456789';

    /**
     * Symbols that are accepted by virtually every website and are easy to
     * type on phones. Quotes, backslash, space and angle brackets are left
     * out on purpose.
     */
    public const SYMBOLS = '!#$%&*+-=?@^_.:;~';

    /** Characters that are easily confused when read or typed. */
    public const AMBIGUOUS = 'Il1O0o';

    /** Safety net against endless loops (never reached in practice). */
    private const MAX_ATTEMPTS = 10000;

    /**
     * @param array{length: int, lower?: bool, upper: bool, digits: bool, symbols: bool, unambiguous: bool} $options
     * @throws \InvalidArgumentException when no character class is switched on
     */
    public static function generate(array $options): string
    {
        $classes = self::classes($options);
        if ($classes === []) {
            throw new \InvalidArgumentException('No character class selected.');
        }
        $alphabet = implode('', $classes);
        $size = strlen($alphabet);
        $length = (int) $options['length'];

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= $alphabet[random_int(0, $size - 1)];
            }
            if ($length < count($classes) || self::containsAll($password, $classes)) {
                return $password;
            }
        }
        throw new \RuntimeException('Password generation did not converge.');
    }

    /**
     * @param array<string, mixed> $options
     * @return list<string>
     */
    public static function many(array $options, int $count): array
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = self::generate($options);
        }
        return $out;
    }

    /**
     * Strength in bits: log2(alphabet size) per character. The small loss
     * caused by required classes is ignored (it is below one bit for
     * typical lengths).
     *
     * @param array<string, mixed> $options
     */
    public static function entropy(array $options): float
    {
        $size = strlen(implode('', self::classes($options)));
        return $size < 2 ? 0.0 : (int) $options['length'] * log($size, 2);
    }

    /**
     * Character classes that are switched on. A missing "lower" key means
     * lower case is on (profiles saved before version 0.4.0).
     *
     * @param array<string, mixed> $options
     * @return list<string>
     */
    public static function classes(array $options): array
    {
        $classes = [];
        if (!array_key_exists('lower', $options) || !empty($options['lower'])) {
            $classes[] = self::LOWER;
        }
        if (!empty($options['upper'])) {
            $classes[] = self::UPPER;
        }
        if (!empty($options['digits'])) {
            $classes[] = self::DIGITS;
        }
        if (!empty($options['symbols'])) {
            $classes[] = self::SYMBOLS;
        }
        if (!empty($options['unambiguous'])) {
            $classes = array_map(
                static fn (string $set): string => str_replace(str_split(self::AMBIGUOUS), '', $set),
                $classes,
            );
        }
        return $classes;
    }

    /** @param list<string> $classes */
    private static function containsAll(string $password, array $classes): bool
    {
        foreach ($classes as $set) {
            if (strpbrk($password, $set) === false) {
                return false;
            }
        }
        return true;
    }
}
