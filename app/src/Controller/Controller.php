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
        Session::set(View::INLINE_RESULT, ['target' => $target, 'type' => $type, 'message' => Lang::t($key, $params)]);
        Response::redirect($path . '#' . $target);
    }

    protected function back(string $path, string $type, string $key, array $params = []): never
    {
        $this->flash($type, $key, $params);
        Response::redirect($path);
    }

    /** @return array<string, mixed> the logged-in user (routes guarantee it) */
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
