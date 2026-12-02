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
 * Generates memorable passwords from random words ("passphrases").
 *
 * Every word is drawn independently with random_int() from the whole list,
 * so the strength is exactly words × log2(list size). Options:
 * - separator: "-", ".", "_", " " or "digit" (a random digit between
 *   every two words)
 * - capitalize: every word starts with a capital letter
 * - number: one random digit is added to the end of one random word
 *
 * The same rules are implemented in public/assets/js/generator.js.
 */
final class MemorableGenerator
{
    public const SEPARATORS = ['-', '.', '_', ' ', 'digit'];

    /** @param array<string, mixed> $options */
    public static function generate(array $options): string
    {
        $list = Wordlist::words((string) ($options['wordlist'] ?? ''));
        $size = count($list);
        if ($size < 2) {
            throw new \RuntimeException('Word list missing.');
        }
        $count = (int) $options['words'];
        $words = [];
        for ($i = 0; $i < $count; $i++) {
            $word = $list[random_int(0, $size - 1)];
            $words[] = !empty($options['capitalize']) ? ucfirst($word) : $word;
        }
        if (!empty($options['number'])) {
            $words[random_int(0, $count - 1)] .= (string) random_int(0, 9);
        }
        $separator = (string) ($options['separator'] ?? '-');
        if ($separator !== 'digit') {
            return implode($separator, $words);
        }
        $out = $words[0];
        for ($i = 1; $i < $count; $i++) {
            $out .= random_int(0, 9) . $words[$i];
        }
        return $out;
    }

    /**
     * Strength in bits.
     *
     * @param array<string, mixed> $options
     */
    public static function entropy(array $options): float
    {
        $size = Wordlist::size((string) ($options['wordlist'] ?? ''));
        $count = (int) $options['words'];
        if ($size < 2 || $count < 1) {
            return 0.0;
        }
        $bits = $count * log($size, 2);
        if (($options['separator'] ?? '') === 'digit') {
            $bits += ($count - 1) * log(10, 2);
        }
        if (!empty($options['number'])) {
            $bits += log(10 * $count, 2);
        }
        return $bits;
    }
}
