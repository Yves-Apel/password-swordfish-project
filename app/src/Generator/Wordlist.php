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

use Psp\Lang;

/**
 * Word lists for memorable passwords.
 *
 * Lists live in lang/<code>/words/<name>.txt, one lower-case word (a–z,
 * a few English words contain a hyphen, e.g. "t-shirt") per line. Sources and licences are described in SOURCE.md next to each
 * list. Only the list "general" exists so far; topic lists (animals, food,
 * …) can be added later as further files.
 */
final class Wordlist
{
    public const GENERAL = 'general';

    /** Allowed form of a word (mirrored in generator-page.js). */
    public const PATTERN = '/^[a-z]+(-[a-z]+)*$/';

    /** @var array<string, list<string>> */
    private static array $cache = [];

    /**
     * Languages that have a general word list, e.g. ['de', 'en'].
     *
     * @return list<string>
     */
    public static function languages(): array
    {
        $out = [];
        foreach (Lang::available() as $code) {
            if (is_file(self::path($code, self::GENERAL))) {
                $out[] = $code;
            }
        }
        return $out;
    }

    /**
     * The list language for the given setting: '' means "the language of
     * the user" (or English if there is no list for it).
     */
    public static function resolve(string $lang): string
    {
        $available = self::languages();
        if ($lang !== '' && in_array($lang, $available, true)) {
            return $lang;
        }
        $current = Lang::current();
        return in_array($current, $available, true) ? $current : 'en';
    }

    /** @return list<string> */
    public static function words(string $lang, string $name = self::GENERAL): array
    {
        $lang = self::resolve($lang);
        $key = $lang . '/' . $name;
        if (!isset(self::$cache[$key])) {
            $words = self::lines(self::path($lang, $name));
            // Optional exclude list next to the list (e.g. words that are
            // unpleasant in a password). Keeps the original file untouched.
            $exclude = self::lines(PSP_LANG . '/' . basename($lang) . '/words/' . basename($name) . '.exclude.txt');
            if ($exclude !== []) {
                $words = array_diff($words, $exclude);
            }
            // Only lower-case words (optionally with inner hyphens);
            // anything else is ignored.
            self::$cache[$key] = array_values(array_filter($words, static fn (string $w): bool => preg_match(self::PATTERN, $w) === 1));
        }
        return self::$cache[$key];
    }

    public static function size(string $lang, string $name = self::GENERAL): int
    {
        return count(self::words($lang, $name));
    }

    /** @return list<string> non-empty, trimmed lines of a file ('#' starts a comment line) */
    private static function lines(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $out = [];
        foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] !== '#') {
                $out[] = $line;
            }
        }
        return $out;
    }

    public static function path(string $lang, string $name): string
    {
        return PSP_LANG . '/' . basename($lang) . '/words/' . basename($name) . '.txt';
    }
}
