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
 * Keeps e-mail addresses on public pages out of the HTML.
 *
 * Every address in the rendered page (mailto links, <name@example.com>,
 * bare addresses in text or code) is replaced by a button that carries
 * only a number. A click asks the server for that one address
 * (PageController::mail), with a rate limit per network address. So the
 * page source, cached or archived copies and tools that read pages
 * without clicking contain no address in any form, not even an encoded
 * one.
 *
 * The same text always yields the same addresses in the same order, so
 * the server finds an address again by its number.
 */
final class MailShield
{
    /** An e-mail address in text (deliberately simple and generous). */
    public const PATTERN = '[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}';

    /**
     * @return array{0: string, 1: list<string>} HTML with buttons, and the
     *         hidden targets in order (address, possibly with ?subject=…)
     */
    public static function protect(string $html): array
    {
        $found = [];
        $button = static function (string $target, ?string $label) use (&$found): string {
            $found[] = $target;
            $text = $label ?? View::e(Lang::t('pages.mail_show'));
            return '<button type="button" class="mail-shield" data-mail="' . (count($found) - 1) . '" disabled>'
                . $text . '</button>';
        };

        // 1. mailto links, as Markdown writes them: <a href="mailto:…">label</a>
        $html = (string) preg_replace_callback(
            '#<a href="mailto:([^"]*)"[^>]*>(.*?)</a>#is',
            static function (array $m) use ($button): string {
                $target = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                // A label that shows an address (or is empty) gets the neutral text.
                $label = trim(strip_tags($m[2])) === '' || preg_match('/' . self::PATTERN . '/', html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1
                    ? null
                    : $m[2];
                return $button($target, $label);
            },
            $html,
        );

        // 2. Addresses anywhere else in the text (also inside code), never in tags.
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            if ($part === '' || $part[0] === '<') {
                continue;
            }
            $plain = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/' . self::PATTERN . '/', $plain) !== 1) {
                continue;
            }
            $out = '';
            $offset = 0;
            preg_match_all('/' . self::PATTERN . '/', $plain, $hits, PREG_OFFSET_CAPTURE);
            foreach ($hits[0] as [$address, $pos]) {
                $out .= View::e(substr($plain, $offset, $pos - $offset)) . $button($address, null);
                $offset = $pos + strlen($address);
            }
            $parts[$i] = $out . View::e(substr($plain, $offset));
        }
        return [implode('', $parts), $found];
    }

    /** The visible address of a target (without ?subject=…). */
    public static function address(string $target): string
    {
        return rawurldecode(explode("?", $target, 2)[0]);
    }
}
