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

use Psp\Generator\Passwords;
use Psp\Lang;
use Psp\Repository\Bookmarks;
use Psp\Repository\Devices;
use Psp\Repository\History;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Security\Limits;
use Psp\Security\RateLimiter;
use Psp\Settings;
use Psp\View;

/**
 * The page a functional bookmark opens: /g#k=<key>.
 *
 * The key stands after "#", so the browser never sends it in the address
 * and it appears in no server log. The page reads it with JavaScript and
 * sends it in the header X-Bookmark-Key. No login, no cookie (only a
 * device cookie that exists after the user approved the device).
 * Every generated password is stored in the user's history.
 */
final class BookmarkPageController extends Controller
{
    /** Failed key checks per IP before a pause (brute-force protection). */
    private const LIMIT_BAD_KEY = [30, 900];

    public function show(): never
    {
        Response::noStore();
        View::page('bookmark/page', ['scripts' => ['js/generator.js', 'js/bookmark-page.js'], 'wide' => true, 'title' => 'bookmark.title', 'hideLang' => true, 'compactLogo' => true], 'layout/public', 200);
    }

    public function generate(): void
    {
        Response::noStore();
        $ipScope = 'bookmark-ip:' . Request::ip();
        if (RateLimiter::tooMany($ipScope, ...self::LIMIT_BAD_KEY)) {
            Response::json(['error' => 'rate', 'message' => Lang::t('bookmark.error_rate')], 429);
        }
        $bookmark = Bookmarks::findByKey(Request::header('X-Bookmark-Key'));
        $user = $bookmark !== null ? Users::find((int) $bookmark['user_id']) : null;
        if ($bookmark === null || $user === null || $user['status'] !== Users::STATUS_ACTIVE) {
            RateLimiter::hit($ipScope);
            Response::json(['error' => 'invalid', 'message' => Lang::t('bookmark.error_invalid')], 404);
        }
        Lang::set((string) $user['lang']);

        if ((int) $bookmark['device_lock'] === 1) {
            $device = Devices::current((int) $user['id']);
            if ($device === null) {
                Response::json(['error' => 'device', 'message' => Lang::t('bookmark.error_device')], 403);
            }
            Devices::touch((int) $device['id']);
        }

        $options = Bookmarks::effectiveOptions($bookmark);
        $count = max(1, min(5, (int) $options['count']));
        $kind = Limits::kind($count);
        $until = Limits::blockedUntil((int) $user['id'], $kind);
        if ($until !== null) {
            Response::json([
                'error'   => 'limit',
                'until'   => gmdate('c', $until),
                'message' => Lang::t('bookmark.error_limit'),
            ], 429);
        }

        $passwords = Passwords::many($options, $count);
        $name = Bookmarks::titleForKey($bookmark, Request::header('X-Bookmark-Key'));
        History::add($user, 'bookmark', $passwords, $name);
        Limits::record((int) $user['id'], $kind);
        Bookmarks::touch((int) $bookmark['id']);

        Response::json([
            'ok'        => true,
            'name'      => $name,
            'passwords' => $passwords,
            // Lets the page colour passwords but not UUIDs (1.3.1).
            'mode'      => (string) ($options['mode'] ?? 'random'),
            'bits'      => (int) round(Passwords::entropy($options)),
            'saved'     => Lang::t('bookmark.saved'),
        ]);
    }
}
