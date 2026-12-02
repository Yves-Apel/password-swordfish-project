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
 * Generator settings, as stored in profiles and sent by the browser.
 *
 * normalize() is the single place that turns untrusted input into a valid
 * set of options. The same limits are mirrored in public/assets/js/generator.js.
 */
final class Options
{
    public const MIN_LENGTH = 4;
    public const MAX_LENGTH = 64;
    public const DEFAULT_LENGTH = 16;

    /** Maximum number of passwords per profile (bookmarks, mail commands). */
    public const MAX_PROFILE_COUNT = 5;

    /** Number of words for memorable passwords. */
    public const MIN_WORDS = 3;
    public const MAX_WORDS = 12;
    public const DEFAULT_WORDS = 5;

    /** Maximum number of passwords per request in the web interface. */
    public const MAX_WEB_COUNT = 500;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'mode'        => 'random',
            'length'      => self::DEFAULT_LENGTH,
            'lower'       => true,
            'upper'       => true,
            'digits'      => true,
            'symbols'     => true,
            'unambiguous' => false,
            'count'       => 1,
            // Memorable passwords
            'words'       => self::DEFAULT_WORDS,
            'separator'   => '-',
            'capitalize'  => true,
            'number'      => true,
            'wordlist'    => '',   // '' = language of the user
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input, int $maxCount = self::MAX_PROFILE_COUNT): array
    {
        $d = self::defaults();
        $bool = static fn (string $k): bool => array_key_exists($k, $input)
            ? filter_var($input[$k], FILTER_VALIDATE_BOOLEAN)
            : $d[$k];

        $length = filter_var($input['length'] ?? $d['length'], FILTER_VALIDATE_INT);
        $count = filter_var($input['count'] ?? $d['count'], FILTER_VALIDATE_INT);
        $words = filter_var($input['words'] ?? $d['words'], FILTER_VALIDATE_INT);
        $separator = (string) ($input['separator'] ?? $d['separator']);
        $wordlist = (string) ($input['wordlist'] ?? $d['wordlist']);

        return [
            'mode'        => ($input['mode'] ?? '') === 'memorable' ? 'memorable' : 'random',
            'length'      => max(self::MIN_LENGTH, min(self::MAX_LENGTH, $length === false ? $d['length'] : $length)),
            'lower'       => $bool('lower'),
            'upper'       => $bool('upper'),
            'digits'      => $bool('digits'),
            'symbols'     => $bool('symbols'),
            'unambiguous' => $bool('unambiguous'),
            'count'       => max(1, min($maxCount, $count === false ? 1 : $count)),
            'words'       => max(self::MIN_WORDS, min(self::MAX_WORDS, $words === false ? $d['words'] : $words)),
            'separator'   => in_array($separator, MemorableGenerator::SEPARATORS, true) ? $separator : $d['separator'],
            'capitalize'  => $bool('capitalize'),
            'number'      => $bool('number'),
            'wordlist'    => in_array($wordlist, Wordlist::languages(), true) ? $wordlist : '',
        ];
    }

    /** Character classes that can be switched on and off. */
    public const CLASSES = ['lower', 'upper', 'digits', 'symbols'];

    /**
     * True when a password can be generated: memorable passwords always,
     * random ones only with at least one character class switched on.
     *
     * @param array<string, mixed> $options
     */
    public static function hasClass(array $options): bool
    {
        if (($options['mode'] ?? 'random') === 'memorable') {
            return true;
        }
        foreach (self::CLASSES as $class) {
            if (!empty($options[$class])) {
                return true;
            }
        }
        return false;
    }

    /** Decodes options stored as JSON (profiles table). Older profiles without "lower" keep lower case on. */
    public static function fromJson(string $json): array
    {
        $data = json_decode($json, true);
        return self::normalize(is_array($data) ? $data : []);
    }

    public static function toJson(array $options): string
    {
        return (string) json_encode(self::normalize($options), JSON_UNESCAPED_SLASHES);
    }
}
