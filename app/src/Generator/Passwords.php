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
 * Entry point for server-side generation: picks the generator for the
 * mode of the options ("random", "memorable" or "uuid").
 */
final class Passwords
{
    /** @param array<string, mixed> $options */
    public static function generate(array $options): string
    {
        return match ($options['mode'] ?? 'random') {
            'memorable' => MemorableGenerator::generate($options),
            'uuid'      => UuidGenerator::generate($options),
            default     => RandomGenerator::generate($options),
        };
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

    /** @param array<string, mixed> $options */
    public static function entropy(array $options): float
    {
        return match ($options['mode'] ?? 'random') {
            'memorable' => MemorableGenerator::entropy($options),
            'uuid'      => UuidGenerator::entropy($options),
            default     => RandomGenerator::entropy($options),
        };
    }
}
