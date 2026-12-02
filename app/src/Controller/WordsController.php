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

use Psp\Generator\Wordlist;
use Psp\Request;

/**
 * Delivers a word list as plain text for generation in the browser.
 *
 * The lists are public data (they ship with the software), so the route
 * needs no login and sets no cookie. The address contains the version
 * (?v=…), which allows long caching.
 */
final class WordsController
{
    public function show(): void
    {
        $lang = Request::query('lang');
        if (!in_array($lang, Wordlist::languages(), true)) {
            ErrorController::show(404);
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        echo implode("\n", Wordlist::words($lang)), "\n";
        exit;
    }
}
