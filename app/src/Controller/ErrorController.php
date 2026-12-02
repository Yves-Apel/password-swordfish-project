<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Controller;

use Psp\Request;
use Psp\Response;
use Psp\View;

/**
 * Error pages (404, 403, 405, 419, 500).
 */
final class ErrorController
{
    public static function show(int $status): never
    {
        if (str_starts_with(Request::path(), '/api/')) {
            Response::json(['error' => 'http_' . $status], $status);
        }
        $known = [403, 404, 405, 419, 500];
        $code = in_array($status, $known, true) ? $status : 500;
        try {
            View::page('errors/error', ['status' => $code], 'layout/public', $status);
        } catch (\Throwable) {
            Response::html('<!DOCTYPE html><title>Error</title><p>Error ' . $code . '</p>', $status);
        }
    }
}
