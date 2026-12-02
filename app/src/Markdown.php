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
 * A small, safe Markdown converter for the additional pages (imprint,
 * privacy policy, …).
 *
 * Safe by construction: every character of the input is escaped first;
 * only the HTML this class writes itself reaches the page. Embedded HTML
 * is shown as text, links work only with https:, http:, mailto:, tel:,
 * relative paths and anchors.
 *
 * Supported:
 * - headings "#" to "####" (shifted down one level: the page title is the h1)
 * - paragraphs; a single line break inside a paragraph is kept (handy for
 *   addresses)
 * - lists with "-", "*", "+" or "1." / "1)"
 * - quotes with ">", fenced code blocks with ```, rules with --- / *** / ___
 * - **bold**, *italic*, `code`, [text](url), <https://…>, <name@example.com>
 *   and bare https:// links
 */
final class Markdown
{
    public static function toHtml(string $markdown): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $html = [];
        $paragraph = [];
        $count = count($lines);

        $flush = static function () use (&$paragraph, &$html): void {
            if ($paragraph !== []) {
                $html[] = '<p>' . implode("<br>\n", array_map([self::class, 'inline'], $paragraph)) . '</p>';
                $paragraph = [];
            }
        };

        for ($i = 0; $i < $count; $i++) {
            $line = rtrim($lines[$i]);

            if (trim($line) === '') {
                $flush();
                continue;
            }
            // Fenced code block
            if (preg_match('/^\s*```/', $line)) {
                $flush();
                $code = [];
                for ($i++; $i < $count && !preg_match('/^\s*```/', $lines[$i]); $i++) {
                    $code[] = rtrim($lines[$i], "\r");
                }
                $html[] = '<pre><code>' . self::e(implode("\n", $code)) . '</code></pre>';
                continue;
            }
            // Heading
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $line, $m)) {
                $flush();
                $level = min(6, strlen($m[1]) + 1);
                $html[] = "<h$level>" . self::inline($m[2]) . "</h$level>";
                continue;
            }
            // Rule
            if (preg_match('/^\s*([-*_])(\s*\1){2,}\s*$/', $line)) {
                $flush();
                $html[] = '<hr>';
                continue;
            }
            // Quote
            if (preg_match('/^\s*>\s?(.*)$/', $line)) {
                $flush();
                $quote = [];
                while ($i < $count && preg_match('/^\s*>\s?(.*)$/', $lines[$i], $q)) {
                    $quote[] = rtrim($q[1]);
                    $i++;
                }
                $i--;
                $html[] = '<blockquote>' . self::toHtml(implode("\n", $quote)) . '</blockquote>';
                continue;
            }
            // List
            if (preg_match('/^\s*([-*+]|\d{1,9}[.)])\s+/', $line, $m)) {
                $flush();
                $ordered = ctype_digit(substr(trim($m[1]), 0, 1));
                $marker = $ordered ? '\d{1,9}[.)]' : '[-*+]';
                $items = [];
                while ($i < $count) {
                    $current = rtrim($lines[$i]);
                    if (preg_match('/^\s*' . $marker . '\s+(.*)$/', $current, $item)) {
                        $items[] = [$item[1]];
                    } elseif ($items !== [] && trim($current) !== '' && preg_match('/^\s{2,}\S/', $current)) {
                        $items[count($items) - 1][] = trim($current); // continuation line
                    } else {
                        break;
                    }
                    $i++;
                }
                $i--;
                $tag = $ordered ? 'ol' : 'ul';
                $html[] = "<$tag>" . implode('', array_map(
                    static fn (array $item): string => '<li>' . implode("<br>\n", array_map([self::class, 'inline'], $item)) . '</li>',
                    $items,
                )) . "</$tag>";
                continue;
            }
            // Two trailing spaces or a backslash also mean a line break; the
            // break is kept anyway, so only remove the marker.
            $paragraph[] = (string) preg_replace('/(\\\\| {2,})$/', '', $lines[$i]);
        }
        $flush();
        return implode("\n", $html);
    }

    /** Converts inline Markdown in one line of text. */
    public static function inline(string $text): string
    {
        $tokens = [];
        $keep = static function (string $html) use (&$tokens): string {
            $tokens[] = $html;
            return "\x1A" . (count($tokens) - 1) . "\x1A";
        };
        $text = str_replace("\x1A", '', trim($text));

        // `code` first, so nothing inside it is converted.
        $text = (string) preg_replace_callback('/`([^`]+)`/', static fn (array $m): string
            => $keep('<code>' . self::e($m[1]) . '</code>'), $text);

        // [text](url) and [text](url "title")
        $text = (string) preg_replace_callback('/\[([^\]]+)\]\(\s*([^\s)]+)(?:\s+"[^"]*")?\s*\)/', static function (array $m) use ($keep): string {
            $url = self::safeUrl($m[2]);
            return $url === null ? $m[0] : $keep(self::link($url, self::emphasis(self::e($m[1]))));
        }, $text);

        // <https://…> and <name@example.com>
        $text = (string) preg_replace_callback('/<((?:https?:\/\/|mailto:)[^\s<>]+|[^\s<>@]+@[^\s<>@]+\.[a-z]{2,})>/i', static function (array $m) use ($keep): string {
            $url = str_contains($m[1], '://') || stripos($m[1], 'mailto:') === 0 ? $m[1] : 'mailto:' . $m[1];
            $safe = self::safeUrl($url);
            return $safe === null ? $m[0] : $keep(self::link($safe, self::e(preg_replace('/^mailto:/i', '', $m[1]) ?? $m[1])));
        }, $text);

        // Bare https:// links (trailing punctuation stays outside)
        $text = (string) preg_replace_callback('/\bhttps?:\/\/[^\s<>"\x1A]+[^\s<>"\x1A.,;:!?)\]]/i', static function (array $m) use ($keep): string {
            $safe = self::safeUrl($m[0]);
            return $safe === null ? $m[0] : $keep(self::link($safe, self::e($m[0])));
        }, $text);

        $text = self::emphasis(self::e($text));

        // Tokens can contain tokens (code inside a link text): restore twice.
        for ($pass = 0; $pass < 2; $pass++) {
            $text = (string) preg_replace_callback("/\x1A(\d+)\x1A/", static fn (array $m): string => $tokens[(int) $m[1]] ?? '', $text);
        }
        return $text;
    }

    /** **bold**, __bold__, *italic*, _italic_ on already escaped text. */
    private static function emphasis(string $html): string
    {
        $html = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $html);
        $html = (string) preg_replace('/(?<![\p{L}\p{N}_])__(?=\S)(.+?)(?<=\S)__(?![\p{L}\p{N}_])/u', '<strong>$1</strong>', $html);
        $html = (string) preg_replace('/(?<![*\p{L}\p{N}])\*(?=\S)(.+?)(?<=\S)\*(?![*\p{L}\p{N}])/u', '<em>$1</em>', $html);
        return (string) preg_replace('/(?<![\p{L}\p{N}_])_(?=\S)(.+?)(?<=\S)_(?![\p{L}\p{N}_])/u', '<em>$1</em>', $html);
    }

    /** Allowed link targets only; null otherwise. */
    public static function safeUrl(string $url): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || preg_match('/[\x00-\x20\x7F]/', $url)) {
            return null;
        }
        if (preg_match('#^(?:https?://|mailto:|tel:)#i', $url) || preg_match('#^(?:/(?!/)|\#)#', $url)) {
            return $url;
        }
        return null;
    }

    private static function link(string $url, string $label): string
    {
        $external = preg_match('#^https?://#i', $url) === 1;
        return '<a href="' . self::e($url) . '"' . ($external ? ' rel="noopener noreferrer"' : '') . '>' . $label . '</a>';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
