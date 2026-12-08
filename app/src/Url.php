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
 * Builds links. The base URL comes from config (app.url); before the
 * installer has run it is guessed from the current request.
 */
final class Url
{
    /** Scheme and host, e.g. "https://pw.example.com". */
    public static function origin(): string
    {
        $configured = (string) Config::get('app.url', '');
        if ($configured !== '') {
            $parts = parse_url($configured);
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $port;
        }
        $scheme = Request::isHttps() ? 'https' : 'http';
        return $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    /** Path below the host where the application lives, "" for the root. */
    public static function basePath(): string
    {
        $configured = (string) Config::get('app.url', '');
        if ($configured !== '') {
            return rtrim((string) parse_url($configured, PHP_URL_PATH), '/');
        }
        $script = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        return rtrim($script, '/');
    }

    /** Full base URL without trailing slash. */
    public static function base(): string
    {
        return self::origin() . self::basePath();
    }

    /**
     * Link to an application route.
     *
     * @param array<string, string|int> $query
     */
    public static function to(string $path = '/', array $query = [], bool $absolute = false): string
    {
        $front = Config::get('app.pretty_urls', true) ? '' : '/index.php';
        $url = ($absolute ? self::base() : self::basePath()) . $front . '/' . ltrim($path, '/');
        if ($url === '') {
            $url = '/';
        }
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }
        return $url;
    }

    /**
     * A local path that is safe to redirect to after login ("next"), or
     * null. Only simple paths of this application; no other hosts, no
     * query strings, no logout.
     */
    public static function safeNext(string $next): ?string
    {
        if (!preg_match('#^/[A-Za-z0-9/_-]*$#', $next) || str_starts_with($next, '//') || $next === '/logout') {
            return null;
        }
        return $next;
    }

    /** Link to a file in public/assets, with the version for cache busting. */
    public static function asset(string $path): string
    {
        return self::basePath() . '/assets/' . ltrim($path, '/') . '?v=' . self::versionToken();
    }

    /**
     * Changes with every version, but does not show the version number to
     * visitors of public pages (it is a keyed hash of it).
     */
    public static function versionToken(): string
    {
        return substr(hash('sha256', PSP_VERSION . '|' . (string) Config::get('app.secret', '')), 0, 12);
    }
}
