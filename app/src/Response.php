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
 * Sends responses and the security headers every page carries.
 */
final class Response
{
    /**
     * Strict Content Security Policy: only files from this installation,
     * no inline scripts or styles, no framing.
     */
    private const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; "
        . "font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; "
        . "base-uri 'none'; object-src 'none'";

    public static function securityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        // Do not tell the PHP version (some servers add it by default).
        header_remove('X-Powered-By');
        header('Content-Security-Policy: ' . self::CSP);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        if (Request::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    /** Pages that show secrets must never be cached. */
    public static function noStore(): void
    {
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');
    }

    public static function redirect(string $path, array $query = []): never
    {
        $target = str_starts_with($path, 'http') ? $path : Url::to($path, $query);
        header('Location: ' . $target, true, 303);
        exit;
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        self::noStore();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function html(string $html, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        if (self::$afterResponse !== [] && !self::canFinish() && !self::compressed()) {
            // No way to end the request early: with its length known, the
            // browser shows the page as soon as it has all of it.
            header('Content-Length: ' . strlen($html));
            header('Connection: close');
            if (function_exists('apache_setenv')) {
                // Compression by the web server would drop the length again.
                apache_setenv('no-gzip', '1');
            }
        }
        echo $html;
        exit;
    }

    /** @var list<callable> */
    private static array $afterResponse = [];

    /**
     * Runs $job after the answer was handed to the browser, e.g. a mail
     * whose sending time must not show in the response time ("forgot
     * password" would otherwise reveal whether an account exists). PHP-FPM
     * and the LiteSpeed web server end the request early. Elsewhere the job
     * still runs at the end of the request; the browser usually does not
     * wait for it because the page carries its length.
     */
    public static function afterResponse(callable $job): void
    {
        if (self::$afterResponse === []) {
            register_shutdown_function([self::class, 'runAfterResponse']);
        }
        self::$afterResponse[] = $job;
    }

    /** @internal shutdown function registered by afterResponse() */
    public static function runAfterResponse(): void
    {
        $jobs = self::$afterResponse;
        self::$afterResponse = [];
        if ($jobs === []) {
            return;
        }
        ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close(); // the next request of this browser must not wait
        }
        while (ob_get_level() > 0 && @ob_end_flush()) {
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            flush();
        }
        foreach ($jobs as $job) {
            try {
                $job();
            } catch (\Throwable $e) {
                error_log('PSP error after response: ' . Mailer::scrub($e->getMessage()));
            }
        }
    }

    private static function canFinish(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    /** PHP compresses the output itself: the length of $html would be wrong. */
    private static function compressed(): bool
    {
        // "On", "1" or a buffer size such as "4096" all mean on.
        $zlib = strtolower(trim((string) ini_get('zlib.output_compression')));
        return !in_array($zlib, ['', '0', 'off', 'false', 'no'], true)
            || (string) ini_get('output_handler') !== '';
    }
}
