<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Mail;

use Psp\Generator\Options;
use Psp\Generator\UuidGenerator;
use Psp\Generator\Wordlist;
use Psp\Lang;

/**
 * Mail commands: finds the command line in a message and turns it into
 * generator options.
 *
 * Where the command stands:
 * - If the subject starts with "pw", the subject is the command.
 * - Otherwise the first line of the text with content. Empty lines and the
 *   signature separator "-- " are skipped, so the shortcuts can live in a
 *   mail signature. Only this one line is read.
 *
 * What it means:
 * - "pw" alone: the default profile.
 * - "pw <profile name>": that profile (compared without case).
 * - "pw" with shortcuts: only what is written applies. Switches that are
 *   not mentioned are off, except lower case, which is on unless switched
 *   off explicitly ("-kb", "ohne kb", "no lc").
 * - "pw uuid" (version 4), "pw uuid1", "pw uuid4", "pw uuid7": UUIDs; the
 *   shortcut for capital letters ("gb" / "uc") writes A–F instead of a–f,
 *   the count shortcut sets the number. Other shortcuts are ignored then.
 *   These shortcuts are the same in every language.
 * - "pw-info" / "pw-help": a mail that lists all shortcuts.
 *
 * Shortcuts come from lang/<code>/commands.php. The shortcuts of the
 * user's language and the English ones are always understood.
 */
final class Commands
{
    public const INFO = 'info';
    public const PROFILE = 'profile';
    public const OPTIONS = 'options';
    public const ERROR = 'error';

    /** Settings that can be named in a command. */
    private const SWITCHES = ['lower', 'upper', 'digits', 'symbols', 'unambiguous'];

    /** Longest command line that is looked at. */
    private const MAX_LINE = 300;

    /**
     * Picks the command line from subject and text, or null when the mail
     * contains no command.
     */
    public static function extract(string $subject, string $text): ?string
    {
        $subject = self::clean($subject);
        if (self::isCommand($subject)) {
            return $subject;
        }
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        foreach ($lines as $line) {
            $plain = self::clean($line);
            if ($plain === '' || $plain === '--') {
                continue;
            }
            return self::isCommand($plain) ? $plain : null;
        }
        return null;
    }

    /**
     * Parses a command line.
     *
     * @param list<string>|callable(string): bool $profiles the user's profile
     *        names, or a function telling whether a text names a profile
     *        (own profile names are only stored as keyed hashes)
     * @return array{type: string, profile?: ?string, options?: array<string, mixed>, unknown?: list<string>, reason?: string}
     */
    public static function parse(string $line, string $lang, array|callable $profiles): array
    {
        $line = self::clean($line);
        $lower = mb_strtolower($line);
        $languages = self::languages($lang);

        // Info mail
        $info = ['pw ?', 'pw-?'];
        foreach ($languages as $code) {
            $info[] = mb_strtolower(Lang::t('cmd.info', [], $code));
            foreach (self::list('cmd.syn.info', $code) as $syn) {
                $info[] = $syn;
            }
        }
        if (in_array($lower, $info, true)) {
            return ['type' => self::INFO];
        }

        $rest = trim(mb_substr($line, 2));
        if ($rest === '') {
            return ['type' => self::PROFILE, 'profile' => null];
        }

        // A profile name (or short name) wins over shortcuts.
        if (is_callable($profiles)) {
            if ($profiles($rest)) {
                return ['type' => self::PROFILE, 'profile' => $rest];
            }
        } else {
            foreach ($profiles as $name) {
                if (mb_strtolower(trim($name)) === mb_strtolower($rest)) {
                    return ['type' => self::PROFILE, 'profile' => $name];
                }
            }
        }

        return self::parseShortcuts(mb_strtolower($rest), $languages);
    }

    /**
     * The shortcuts for a set of options in one language, e.g.
     * "pw 20z gb zn sym". Parsing the result gives the same options
     * (apart from the word list, see below).
     *
     * @param array<string, mixed> $o
     */
    public static function shortcuts(array $o, string $lang): string
    {
        $t = static fn (string $key, ?int $n = null): string
            => str_replace(':n', (string) $n, Lang::t('cmd.' . $key, [], $lang));
        $parts = ['pw'];
        if (($o['mode'] ?? 'random') === 'uuid') {
            $parts[] = 'uuid' . UuidGenerator::version($o);
            if (!empty($o['uuid_upper'])) {
                $parts[] = $t('upper');
            }
        } elseif (($o['mode'] ?? 'random') === 'memorable') {
            $parts[] = $t('words', (int) $o['words']);
            if (!empty($o['capitalize'])) {
                $parts[] = $t('upper');
            }
            if (!empty($o['number'])) {
                $parts[] = $t('digits');
            }
            $parts[] = match ($o['separator']) {
                '-'     => null,
                ' '     => $t('sep_space'),
                'digit' => $t('sep_digit'),
                default => $t('sep') . $o['separator'],
            };
            if (($o['wordlist'] ?? '') !== '') {
                $parts[] = (string) $o['wordlist'];
            }
        } else {
            $parts[] = $t('length', (int) $o['length']);
            if (!($o['lower'] ?? true)) {
                $parts[] = '-' . $t('lower');
            }
            foreach (['upper', 'digits', 'symbols', 'unambiguous'] as $key) {
                if (!empty($o[$key])) {
                    $parts[] = $t($key);
                }
            }
        }
        if ((int) ($o['count'] ?? 1) > 1) {
            $parts[] = $t('count', (int) $o['count']);
        }
        return implode(' ', array_filter($parts, static fn ($p): bool => $p !== null && $p !== ''));
    }

    // ------------------------------------------------------------------

    /**
     * @param list<string> $languages
     * @return array{type: string, options?: array<string, mixed>, unknown?: list<string>, reason?: string}
     */
    private static function parseShortcuts(string $rest, array $languages): array
    {
        $patterns = self::patterns($languages);
        $offWords = ['-'];
        foreach ($languages as $code) {
            $offWords[] = mb_strtolower(Lang::t('cmd.off', [], $code));
        }

        $found = ['switches' => [], 'length' => null, 'words' => null, 'count' => null, 'separator' => null, 'wordlist' => null, 'uuid' => null];
        $unknown = [];
        $tokens = preg_split('/\s+/u', trim((string) preg_replace('/[,;]+/', ' ', $rest))) ?: [];
        $i = 0;
        $off = false;
        while ($i < count($tokens)) {
            $token = $tokens[$i];
            if (in_array($token, $offWords, true)) {
                $off = true;
                $i++;
                continue;
            }
            if (str_starts_with($token, '-') && strlen($token) > 1) {
                $off = true;
                $token = substr($token, 1);
                $tokens[$i] = $token;
            }
            // Longest match over up to two tokens ("20 zeichen").
            $match = null;
            foreach ([2, 1] as $width) {
                if ($i + $width > count($tokens)) {
                    continue;
                }
                $candidate = implode(' ', array_slice($tokens, $i, $width));
                foreach ($patterns as [$regex, $type, $value]) {
                    if (preg_match($regex, $candidate, $m)) {
                        $match = [$type, $value, isset($m[1]) ? (int) $m[1] : null, $width];
                        break 2;
                    }
                }
            }
            if ($match === null && in_array($token, Wordlist::languages(), true)) {
                $match = ['wordlist', $token, null, 1];
            }
            if ($match === null) {
                $unknown[] = $token;
                $off = false;
                $i++;
                continue;
            }
            [$type, $value, $number, $width] = $match;
            switch ($type) {
                case 'switch':
                    $found['switches'][$value] = !$off;
                    break;
                case 'length':
                case 'words':
                case 'count':
                    $found[$type] = $number;
                    break;
                case 'random':
                    $found['words'] = null;
                    break;
                case 'memorable':
                    $found['words'] ??= Options::DEFAULT_WORDS;
                    break;
                case 'separator':
                    $found['separator'] = $value;
                    break;
                case 'wordlist':
                    $found['wordlist'] = $value;
                    break;
                case 'uuid':
                    $found['uuid'] = (int) $value;
                    break;
            }
            $off = false;
            $i += $width;
        }

        if ($unknown !== []) {
            return ['type' => self::ERROR, 'reason' => 'unknown', 'unknown' => $unknown];
        }

        $s = $found['switches'];
        if ($found['uuid'] !== null) {
            $options = [
                'mode'         => 'uuid',
                'uuid_version' => $found['uuid'],
                'uuid_upper'   => $s['upper'] ?? false,
                'count'        => $found['count'] ?? 1,
            ];
        } elseif ($found['words'] !== null) {
            $options = [
                'mode'       => 'memorable',
                'words'      => $found['words'],
                'capitalize' => $s['upper'] ?? false,
                'number'     => $s['digits'] ?? false,
                'separator'  => $found['separator'] ?? '-',
                'wordlist'   => $found['wordlist'] ?? '',
                'count'      => $found['count'] ?? 1,
            ];
        } else {
            $options = [
                'mode'        => 'random',
                'length'      => $found['length'] ?? Options::DEFAULT_LENGTH,
                'lower'       => $s['lower'] ?? true,
                'upper'       => $s['upper'] ?? false,
                'digits'      => $s['digits'] ?? false,
                'symbols'     => $s['symbols'] ?? false,
                'unambiguous' => $s['unambiguous'] ?? false,
                'count'       => $found['count'] ?? 1,
            ];
        }
        $options = Options::normalize($options);
        if (!Options::hasClass($options)) {
            return ['type' => self::ERROR, 'reason' => 'no_class'];
        }
        return ['type' => self::OPTIONS, 'options' => $options];
    }

    /**
     * Regular expressions for all shortcuts and long forms.
     *
     * @param list<string> $languages
     * @return list<array{0: string, 1: string, 2: string}> [regex, type, value]
     */
    private static function patterns(array $languages): array
    {
        $out = [];
        $add = static function (string $template, string $type, string $value) use (&$out): void {
            $template = mb_strtolower(trim($template));
            if ($template === '') {
                return;
            }
            $regex = '/^' . str_replace(preg_quote(':n', '/'), '(\d{1,3})', preg_quote($template, '/')) . '$/u';
            $out[] = [$regex, $type, $value];
        };
        foreach ($languages as $code) {
            $t = static fn (string $key): string => Lang::t('cmd.' . $key, [], $code);
            foreach (self::SWITCHES as $key) {
                $add($t($key), 'switch', $key);
                foreach (self::list('cmd.syn.' . $key, $code) as $syn) {
                    $add($syn, 'switch', $key);
                }
            }
            foreach (['length', 'count'] as $key) {
                $add($t($key), $key, '');
                foreach (self::list('cmd.syn.' . $key, $code) as $syn) {
                    $add($syn, $key, '');
                }
            }
            $add($t('words'), 'words', '');
            foreach (self::list('cmd.syn.words', $code) as $syn) {
                $add($syn, str_contains($syn, ':n') ? 'words' : 'memorable', '');
            }
            $add($t('random'), 'random', '');
            foreach (self::list('cmd.syn.random', $code) as $syn) {
                $add($syn, 'random', '');
            }
            $add($t('sep_space'), 'separator', ' ');
            $add($t('sep_digit'), 'separator', 'digit');
            foreach (['-', '.', '_'] as $char) {
                $add($t('sep') . $char, 'separator', $char);
            }
        }
        // UUIDs: the same shortcuts in every language.
        $add('uuid', 'uuid', (string) UuidGenerator::DEFAULT_VERSION);
        foreach (UuidGenerator::VERSIONS as $v) {
            $add('uuid' . $v, 'uuid', (string) $v);
        }
        // Longer templates first, so "tzleer" is not read as something shorter.
        usort($out, static fn (array $a, array $b): int => strlen($b[0]) <=> strlen($a[0]));
        return $out;
    }

    /** @return list<string> the user's language and English */
    private static function languages(string $lang): array
    {
        return array_values(array_unique([$lang, Lang::FALLBACK]));
    }

    /** @return list<string> */
    private static function list(string $key, string $lang): array
    {
        $value = Lang::t($key, [], $lang);
        if ($value === $key) {
            return [];
        }
        return array_values(array_filter(array_map(
            static fn (string $s): string => mb_strtolower(trim($s)),
            explode(',', $value),
        )));
    }

    private static function isCommand(string $line): bool
    {
        return preg_match('/^pw(?:$|[\s\-?])/iu', $line) === 1;
    }

    /** Trims, removes control characters and limits the length. */
    private static function clean(string $line): string
    {
        $line = (string) preg_replace('/[\x00-\x1F\x7F\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', $line);
        $line = trim((string) preg_replace('/\s+/u', ' ', $line));
        return mb_substr($line, 0, self::MAX_LINE);
    }
}
