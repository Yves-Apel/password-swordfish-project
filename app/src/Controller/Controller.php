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

use Psp\Auth;
use Psp\Lang;
use Psp\Request;
use Psp\Response;
use Psp\Session;
use Psp\View;

/**
 * Shared helpers for controllers.
 */
abstract class Controller
{
    /** Renders a page inside the logged-in layout. */
    protected function page(string $template, array $vars = [], int $status = 200): never
    {
        View::page($template, $vars + ['user' => Auth::user(), 'flash' => Session::takeFlash()], 'layout/app', $status);
    }

    /** Renders a page inside the public layout (login, reset, …). */
    protected function publicPage(string $template, array $vars = [], int $status = 200): never
    {
        View::page($template, $vars, 'layout/public', $status);
    }

    protected function flash(string $type, string $key, array $params = []): void
    {
        Session::flash($type, Lang::t($key, $params));
    }

    /**
     * Like back(), but the message is shown next to the element with the
     * id $target (e.g. a test button) instead of at the top of the page,
     * and the page scrolls there.
     */
    protected function backInline(string $path, string $target, string $type, string $key, array $params = []): never
    {
        Session::setSealed(View::INLINE_RESULT, ['target' => $target, 'type' => $type, 'message' => Lang::t($key, $params)]);
        Response::redirect($path . '#' . $target);
    }

    protected function back(string $path, string $type, string $key, array $params = []): never
    {
        $this->flash($type, $key, $params);
        Response::redirect($path);
    }

    /** @return array<string, mixed> the logged-in user (routes guarantee it) */
    /** Wrong current passwords before the session is ended: [max, window in seconds]. */
    public const LIMIT_CURRENT_PASSWORD = [5, 900];

    /**
     * Checks the current password typed into a form (field
     * current_password) before a sensitive change. Wrong guesses are
     * limited: after five within 15 minutes the session ends, so a stolen
     * session cannot be used to find out the password.
     */
    protected function checkCurrentPassword(string $back, string $field = 'current_password', string $errorKey = 'account.error_current'): void
    {
        $user = $this->user();
        $scope = 'current-password:' . (int) $user['id'];
        \Psp\Security\RateLimiter::lock($scope);
        if (\Psp\Security\RateLimiter::tooMany($scope, ...self::LIMIT_CURRENT_PASSWORD)) {
            \Psp\Repository\LoginEvents::add((int) $user['id'], \Psp\Repository\LoginEvents::THROTTLED);
            \Psp\Auth::logout();
            $this->publicPage('auth/login', ['email' => '', 'error' => 'login.error_signed_out_password', 'next' => ''], 429);
        }
        if (!password_verify(Request::postRaw($field), (string) $user['password_hash'])) {
            \Psp\Security\RateLimiter::hit($scope);
            $this->back($back, 'error', $errorKey);
        }
        \Psp\Security\RateLimiter::clear($scope);
    }

    protected function user(): array
    {
        return Auth::user() ?? throw new \LogicException('No user.');
    }

    /**
     * The unlocked private key. If it is missing (e.g. the key cookie was
     * removed), the user has to log in again.
     */
    protected function secret(): string
    {
        $secret = Auth::secret();
        if ($secret === null) {
            Auth::logout();
            if (str_starts_with(Request::path(), '/api/')) {
                Response::json(['error' => 'login_required'], 401);
            }
            Response::redirect('/login');
        }
        return $secret;
    }
}
