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
 * Access to the current HTTP request.
 */
final class Request
{
    /** @var array<string, mixed>|null decoded JSON body */
    private static ?array $json = null;

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    /**
     * Path of the request relative to the installation, always starting
     * with "/", e.g. "/history". Works with and without URL rewriting
     * ("/index.php/history").
     */
    public static function path(): string
    {
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = Url::basePath();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php'));
        }
        $uri = '/' . trim(rawurldecode($uri), '/');
        return $uri;
    }

    /** Trimmed text field from a form. */
    public static function post(string $name, string $default = ''): string
    {
        $value = $_POST[$name] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    /** Untrimmed field, for passwords (spaces may be intentional). */
    public static function postRaw(string $name): string
    {
        $value = $_POST[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    /**
     * List of positive integers from a form array (e.g. name="ids[]").
     *
     * @return list<int>
     */
    public static function postIds(string $name, int $max = 500): array
    {
        $value = $_POST[$name] ?? [];
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $item) {
            if (is_string($item) && ctype_digit($item) && (int) $item > 0) {
                $ids[] = (int) $item;
            }
            if (count($ids) >= $max) {
                break;
            }
        }
        return array_values(array_unique($ids));
    }

    public static function postBool(string $name): bool
    {
        return isset($_POST[$name]) && $_POST[$name] !== '0' && $_POST[$name] !== '';
    }

    public static function query(string $name, string $default = ''): string
    {
        $value = $_GET[$name] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    /** @return array<string, mixed> */
    public static function json(): array
    {
        if (self::$json === null) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            self::$json = is_array($decoded) ? $decoded : [];
        }
        return self::$json;
    }

    public static function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return (string) ($_SERVER[$key] ?? '');
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    /**
     * Client IP address as seen by the web server. Forwarding headers are
     * ignored on purpose: they can be forged by the client.
     */
    public static function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * The client address for rate limits: an IPv4 address as it is, an
     * IPv6 address as its /64 network. One IPv6 connection usually gets a
     * whole /64, so counting single addresses would not limit anything.
     */
    public static function ipScope(): string
    {
        $ip = self::ip();
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = inet_pton($ip);
            if ($packed !== false && strlen($packed) === 16) {
                return bin2hex(substr($packed, 0, 8)) . '::/64';
            }
        }
        return $ip;
    }

    /**
     * Checks that a state-changing request was sent by a page of this
     * installation. Uses the Origin header, falling back to Sec-Fetch-Site.
     * This protects forms that must work without a cookie (login, password
     * reset, installer), where a classic CSRF token is not available.
     */
    public static function isSameOrigin(): bool
    {
        $origin = self::header('Origin');
        if ($origin !== '' && $origin !== 'null') {
            return strcasecmp(rtrim($origin, '/'), Url::origin()) === 0;
        }
        $site = self::header('Sec-Fetch-Site');
        if ($site !== '') {
            return in_array($site, ['same-origin', 'none'], true);
        }
        // Very old browsers send neither header. Session-based forms are
        // still protected by their CSRF token in that case.
        return true;
    }

    /** Credentials from HTTP Basic authentication (also on FastCGI). */
    public static function basicAuth(): ?array
    {
        if (isset($_SERVER['PHP_AUTH_USER'])) {
            return [(string) $_SERVER['PHP_AUTH_USER'], (string) ($_SERVER['PHP_AUTH_PW'] ?? '')];
        }
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($header, 'basic ') === 0) {
            $decoded = base64_decode(substr($header, 6), true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                return explode(':', $decoded, 2);
            }
        }
        return null;
    }
}
