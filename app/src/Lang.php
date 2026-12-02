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
 * Translations from lang/<code>/*.php.
 *
 * Each language folder contains PHP files returning flat arrays
 * ("key" => "text"). Placeholders look like :name. Missing keys fall back
 * to English, then to the key itself.
 *
 * Adding a language: copy lang/en to lang/<code>, translate the texts and
 * set "lang.name" in ui.php.
 */
final class Lang
{
    public const FALLBACK = 'en';

    private static string $current = self::FALLBACK;

    /** @var array<string, array<string, string>> loaded texts per language */
    private static array $texts = [];

    /** Language codes that have a folder with ui.php. */
    public static function available(): array
    {
        $codes = [];
        foreach (glob(PSP_LANG . '/*/ui.php') ?: [] as $file) {
            $code = basename(dirname($file));
            if (preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $code)) {
                $codes[] = $code;
            }
        }
        sort($codes);
        return $codes;
    }

    /** @return array<string, string> code => native name */
    public static function names(): array
    {
        $names = [];
        foreach (self::available() as $code) {
            $names[$code] = self::text($code, 'lang.name') ?? $code;
        }
        return $names;
    }

    public static function set(string $code): void
    {
        self::$current = in_array($code, self::available(), true) ? $code : self::FALLBACK;
    }

    public static function current(): string
    {
        return self::$current;
    }

    /**
     * Picks the language for visitors who are not logged in: an explicit
     * ?lang= parameter, then the browser preference, then the default.
     * Nothing is stored (no cookie).
     */
    public static function detect(string $default): string
    {
        $available = self::available();
        $explicit = Request::query('lang');
        if ($explicit !== '' && in_array($explicit, $available, true)) {
            return $explicit;
        }
        $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        foreach (explode(',', $header) as $part) {
            $code = strtolower(substr(trim(explode(';', $part)[0]), 0, 2));
            if (in_array($code, $available, true)) {
                return $code;
            }
        }
        return in_array($default, $available, true) ? $default : self::FALLBACK;
    }

    /**
     * Translates a key into the current language.
     *
     * @param array<string, string|int> $params
     */
    public static function t(string $key, array $params = [], ?string $lang = null): string
    {
        $text = self::text($lang ?? self::$current, $key)
            ?? self::text(self::FALLBACK, $key)
            ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }
        // :app is the name of this installation (own name or project name).
        if (str_contains($text, ':app')) {
            $text = str_replace(':app', Branding::name(), $text);
        }
        return $text;
    }

    private static function text(string $lang, string $key): ?string
    {
        if (!isset(self::$texts[$lang])) {
            self::$texts[$lang] = [];
            foreach (glob(PSP_LANG . '/' . $lang . '/*.php') ?: [] as $file) {
                $data = require $file;
                if (is_array($data)) {
                    self::$texts[$lang] += $data;
                }
            }
        }
        return self::$texts[$lang][$key] ?? null;
    }
}
