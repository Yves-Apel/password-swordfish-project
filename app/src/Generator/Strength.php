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
 * Turns an entropy value into a rating and a rough cracking-time estimate.
 *
 * The estimate assumes an attacker who can test 10^10 guesses per second
 * against a stolen, quickly hashed password database, and who needs on
 * average half of all possibilities. It is an illustration, not a promise.
 * Mirrored in public/assets/js/generator.js.
 */
final class Strength
{
    public const GUESSES_PER_SECOND = 1e10;

    /** Rating keys used in lang files: strength.<key>. */
    public static function rating(float $bits): string
    {
        return match (true) {
            $bits < 40  => 'weak',
            $bits < 60  => 'fair',
            $bits < 80  => 'strong',
            default     => 'very_strong',
        };
    }

    /** Average seconds needed to guess the password. */
    public static function seconds(float $bits): float
    {
        return 2 ** ($bits - 1) / self::GUESSES_PER_SECOND;
    }
}
