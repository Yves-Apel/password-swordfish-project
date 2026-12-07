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
 * Generates UUIDs of version 1, 4 or 7 (RFC 9562).
 *
 * - Version 4: 122 random bits.
 * - Version 7: 48-bit Unix time in milliseconds, then 74 random bits.
 * - Version 1: 60-bit time (100-nanosecond steps since 1582-10-15), then
 *   a 14-bit clock sequence and a 48-bit node ID. The node ID is never the
 *   MAC address of the server: it is random, with the multicast bit set as
 *   RFC 9562 section 6.10 requires for random node IDs. Clock sequence and
 *   node ID are drawn anew for every UUID, so 61 bits are random.
 *
 * All randomness comes from random_bytes(). The time in versions 1 and 7
 * is readable by anyone who sees the UUID; the strength display counts only
 * the random bits. Mirrored in public/assets/js/generator.js.
 */
final class UuidGenerator
{
    public const VERSIONS = [1, 4, 7];
    public const DEFAULT_VERSION = 4;

    /** Random bits per version (what the strength display counts). */
    public const BITS = [1 => 61, 4 => 122, 7 => 74];

    /** Offset between 1582-10-15 and 1970-01-01 in 100-nanosecond steps. */
    private const GREGORIAN_OFFSET = 0x01B21DD213814000;

    /** @param array<string, mixed> $options */
    public static function generate(array $options): string
    {
        $uuid = match (self::version($options)) {
            1       => self::v1(),
            7       => self::v7(),
            default => self::v4(),
        };
        return !empty($options['uuid_upper']) ? strtoupper($uuid) : $uuid;
    }

    /** @param array<string, mixed> $options */
    public static function entropy(array $options): float
    {
        return (float) self::BITS[self::version($options)];
    }

    /** @param array<string, mixed> $options */
    public static function version(array $options): int
    {
        $v = (int) ($options['uuid_version'] ?? self::DEFAULT_VERSION);
        return in_array($v, self::VERSIONS, true) ? $v : self::DEFAULT_VERSION;
    }

    public static function v4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return self::format(bin2hex($b));
    }

    /** @param int|null $ms Unix time in milliseconds (null = now; for tests) */
    public static function v7(?int $ms = null): string
    {
        $ms ??= intdiv(self::nowTicks(), 10000) - intdiv(self::GREGORIAN_OFFSET, 10000);
        $b = substr(pack('J', $ms), 2, 6) . random_bytes(10);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x70);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return self::format(bin2hex($b));
    }

    /** @param int|null $ticks 100-nanosecond steps since 1582-10-15 (null = now; for tests) */
    public static function v1(?int $ticks = null): string
    {
        $t = $ticks ?? self::nowTicks();
        $low = $t & 0xffffffff;
        $mid = ($t >> 32) & 0xffff;
        $hi = (($t >> 48) & 0x0fff) | 0x1000;
        $r = random_bytes(8);
        $r[0] = chr((ord($r[0]) & 0x3f) | 0x80); // variant 10xx + 14-bit clock sequence
        $r[2] = chr(ord($r[2]) | 0x01);          // multicast bit: random node ID
        return sprintf('%08x-%04x-%04x-', $low, $mid, $hi)
            . bin2hex(substr($r, 0, 2)) . '-' . bin2hex(substr($r, 2));
    }

    /** True for a well-formed UUID of version 1, 4 or 7 with the RFC 9562 variant. */
    public static function isValid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[147][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid) === 1;
    }

    private static function format(string $hex): string
    {
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    /** Current time in 100-nanosecond steps since 1582-10-15 (microsecond precision). */
    private static function nowTicks(): int
    {
        [$usec, $sec] = explode(' ', microtime());
        return (int) $sec * 10000000 + (int) round((float) $usec * 10000000) + self::GREGORIAN_OFFSET;
    }
}
