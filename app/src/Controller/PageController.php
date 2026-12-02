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

use Psp\Lang;
use Psp\Markdown;
use Psp\MailShield;
use Psp\Repository\Pages;
use Psp\Request;
use Psp\Response;
use Psp\Security\RateLimiter;
use Psp\Url;
use Psp\Settings;

/**
 * Public pages without login and without cookies: additional pages
 * (imprint, privacy policy, …) and the "About" page.
 */
final class PageController extends Controller
{
    public function show(string $slug): void
    {
        $page = Pages::findBySlug($slug);
        $text = $page !== null ? Pages::text($page, Lang::current()) : null;
        if ($text === null) {
            ErrorController::show(404);
        }
        [$html, $mails] = MailShield::protect(Markdown::toHtml($text['body']));
        $this->publicPage('pages/show', [
            'title'    => $text['title'],
            'html'     => $html,
            'mailUrl'  => $mails !== [] ? Url::to('/p/' . $slug . '/mail') : null,
            'fallback' => $text['lang'] !== Lang::current() ? Pages::languages()[$text['lang']] ?? $text['lang'] : null,
            'lang'     => $text['lang'],
            'wide'     => true,
        ]);
    }

    /** Most addresses one network address may reveal per hour. */
    public const MAIL_LIMIT = [30, 3600];

    /**
     * POST /p/{slug}/mail with {"i": n, "lang": "de"}: the n-th e-mail
     * address of the page, after a click on its button (MailShield).
     */
    public function mail(string $slug): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        $scope = 'page-mail:' . Request::ip();
        if (RateLimiter::tooMany($scope, ...self::MAIL_LIMIT)) {
            Response::json(['error' => 'too_many'], 429);
        }
        RateLimiter::hit($scope);
        $data = Request::json();
        $page = Pages::findBySlug($slug);
        $lang = is_string($data['lang'] ?? null) ? $data['lang'] : Lang::current();
        $text = $page !== null ? Pages::text($page, $lang) : null;
        $index = $data['i'] ?? null;
        $mails = $text !== null ? MailShield::protect(Markdown::toHtml($text['body']))[1] : [];
        if (!is_int($index) || !isset($mails[$index])) {
            Response::json(['error' => 'not_found'], 404);
        }
        Response::json(['target' => $mails[$index], 'address' => MailShield::address($mails[$index])]);
    }

    public function about(): void
    {
        $this->publicPage('pages/about', [
            'title'     => 'about.title',
            'sourceUrl' => Settings::get('source_url'),
            'wide'      => true,
        ]);
    }
}
