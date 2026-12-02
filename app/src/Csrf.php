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
 * Cross-site request forgery protection for logged-in users.
 *
 * Every form carries a token that is bound to the session; JavaScript
 * requests send it in the X-CSRF-Token header.
 */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || $token === '') {
            $token = Crypto::token(32);
            Session::set('_csrf', $token);
        }
        return $token;
    }

    /** Hidden form field. */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . View::e(self::token()) . '">';
    }

    public static function valid(): bool
    {
        $expected = Session::get('_csrf');
        $sent = (string) ($_POST['_csrf'] ?? Request::header('X-CSRF-Token'));
        return is_string($expected) && $expected !== '' && hash_equals($expected, $sent);
    }
}
