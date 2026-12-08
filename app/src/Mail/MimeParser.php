<?php
/**
 * Password Swordfish Project
 *
 * Adapted from the author's earlier project "Mailhub" (same author).
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Mail;

/**
 * MIME parser without external dependencies.
 * Supports nested multiparts, Base64/quoted-printable,
 * RFC 2047 (encoded words) and RFC 2231 (file names with special characters).
 */
final class MimeParser
{
    private const MAX_DEPTH = 20;

    /**
     * At most this many parts per message. A command mail needs a handful;
     * a crafted mail of 1 MB could otherwise hold 100,000 parts and use a
     * lot of memory in the cron job. Further parts are ignored.
     */
    public const MAX_PARTS = 100;

    /** Parts still allowed while a message is parsed. */
    private static int $budget = 0;

    public static function parse(string $raw, int $depth = 0): MimePart
    {
        if ($depth === 0) {
            self::$budget = self::MAX_PARTS;
        }
        self::$budget--;
        $part = new MimePart();

        // Split header and body
        $pos = self::findHeaderEnd($raw, $sepLen);
        if ($pos === null) {
            $headerRaw = $raw;
            $bodyRaw = '';
        } else {
            $headerRaw = substr($raw, 0, $pos);
            $bodyRaw = substr($raw, $pos + $sepLen);
        }
        $part->headers = self::parseHeaders($headerRaw);

        [$type, $params] = self::parseValueWithParams((string)$part->header('content-type'));
        $type = strtolower($type);
        if ($type === '' || !str_contains($type, '/')) {
            $type = 'text/plain';
        }
        $part->type = $type;
        $part->typeParams = $params;

        [$disp, $dparams] = self::parseValueWithParams((string)$part->header('content-disposition'));
        $part->disposition = strtolower($disp);
        $part->dispositionParams = $dparams;

        $part->encoding = strtolower(trim((string)$part->header('content-transfer-encoding'))) ?: '7bit';

        if ($part->isMultipart() && !empty($params['boundary']) && $depth < self::MAX_DEPTH) {
            foreach (self::splitMultipart($bodyRaw, $params['boundary'], max(0, self::$budget)) as $childRaw) {
                if (self::$budget <= 0) {
                    break;
                }
                $part->children[] = self::parse($childRaw, $depth + 1);
            }
        } else {
            $part->body = self::decodeBody($bodyRaw, $part->encoding);
        }
        return $part;
    }

    private static function findHeaderEnd(string $raw, ?int &$sepLen): ?int
    {
        $sepLen = 0;
        // Message without header (starts with an empty line)
        if (str_starts_with($raw, "\r\n")) {
            $sepLen = 2;
            return 0;
        }
        if (str_starts_with($raw, "\n")) {
            $sepLen = 1;
            return 0;
        }
        $a = strpos($raw, "\r\n\r\n");
        $b = strpos($raw, "\n\n");
        if ($a === false && $b === false) {
            return null;
        }
        if ($a !== false && ($b === false || $a <= $b)) {
            $sepLen = 4;
            return $a;
        }
        $sepLen = 2;
        return $b;
    }

    /** @return array<string, list<string>> */
    public static function parseHeaders(string $headerRaw): array
    {
        $headerRaw = str_replace("\r\n", "\n", $headerRaw);
        // Unfold continuation lines
        $headerRaw = preg_replace("/\n[ \t]+/", ' ', $headerRaw) ?? $headerRaw;
        $headers = [];
        foreach (explode("\n", $headerRaw) as $line) {
            $p = strpos($line, ':');
            if ($p === false || $p === 0) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $p)));
            if ($name === '' || preg_match('/\s/', $name)) {
                continue;
            }
            $headers[$name][] = trim(substr($line, $p + 1));
        }
        return $headers;
    }

    /** @return list<string> */
    private static function splitMultipart(string $body, string $boundary, int $max = PHP_INT_MAX): array
    {
        $delim = '--' . $boundary;
        $parts = [];
        $len = strlen($body);
        $offset = 0;
        $start = null;

        while ($offset <= $len) {
            $p = strpos($body, $delim, $offset);
            if ($p === false) {
                break;
            }
            // The boundary must start a line
            if ($p > 0 && $body[$p - 1] !== "\n") {
                $offset = $p + 1;
                continue;
            }
            $after = $p + strlen($delim);
            $closing = substr($body, $after, 2) === '--';
            // Skip the rest of the boundary line
            $eol = strpos($body, "\n", $after);
            $nextStart = $eol === false ? $len : $eol + 1;

            if ($start !== null) {
                // The line break before the boundary belongs to the boundary
                $end = $p - 1;
                if ($end > $start && $body[$end - 1] === "\r") {
                    $end--;
                }
                $parts[] = substr($body, $start, max(0, $end - $start));
                if (count($parts) >= $max) {
                    return $parts; // the rest is not parsed (MAX_PARTS)
                }
            }
            if ($closing) {
                $start = null;
                break;
            }
            $start = $nextStart;
            $offset = $nextStart;
        }
        // Missing closing boundary: take the rest as the last part
        if ($start !== null && $start < $len) {
            $parts[] = substr($body, $start);
        }
        return $parts;
    }

    public static function decodeBody(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => (string)base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body) ?? '', false),
            'quoted-printable' => quoted_printable_decode(str_replace("\r\n", "\n", $body)),
            default => $body,
        };
    }

    /**
     * Splits "value; a=b; c="d e"" incl. RFC 2231 (name*=utf-8''..., name*0*=...).
     * @return array{0:string, 1:array<string,string>}
     */
    public static function parseValueWithParams(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return ['', []];
        }
        $tokens = self::splitOutsideQuotes($value, ';');
        $main = trim(array_shift($tokens));
        $params = [];
        $continuations = [];
        foreach ($tokens as $tok) {
            $eq = strpos($tok, '=');
            if ($eq === false) {
                continue;
            }
            $name = strtolower(trim(substr($tok, 0, $eq)));
            $val = trim(substr($tok, $eq + 1));
            if (strlen($val) >= 2 && $val[0] === '"' && str_ends_with($val, '"')) {
                $val = stripcslashes(substr($val, 1, -1));
            }
            if (preg_match('/^([a-z0-9_\-.]+)\*(\d+)(\*?)$/', $name, $m)) {
                $continuations[$m[1]][(int)$m[2]] = [$val, $m[3] === '*'];
            } elseif (str_ends_with($name, '*')) {
                $params[substr($name, 0, -1)] = self::decodeRfc2231($val, true);
            } else {
                $params[$name] = $val;
            }
        }
        foreach ($continuations as $name => $pieces) {
            ksort($pieces);
            $charset = '';
            $out = '';
            $first = true;
            foreach ($pieces as [$val, $encoded]) {
                if ($encoded) {
                    if ($first && preg_match("/^([^']*)'[^']*'(.*)$/s", $val, $m)) {
                        $charset = $m[1];
                        $val = $m[2];
                    }
                    $out .= rawurldecode($val);
                } else {
                    $out .= $val;
                }
                $first = false;
            }
            $params[$name] = $charset !== '' ? self::toUtf8($out, $charset) : $out;
        }
        return [$main, $params];
    }

    private static function decodeRfc2231(string $val, bool $encoded): string
    {
        if ($encoded && preg_match("/^([^']*)'[^']*'(.*)$/s", $val, $m)) {
            return self::toUtf8(rawurldecode($m[2]), $m[1] ?: 'utf-8');
        }
        return rawurldecode($val);
    }

    /** @return list<string> */
    private static function splitOutsideQuotes(string $s, string $sep): array
    {
        $out = [];
        $cur = '';
        $inQ = false;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\' && $inQ && $i + 1 < $len) {
                $cur .= $c . $s[++$i];
                continue;
            }
            if ($c === '"') {
                $inQ = !$inQ;
            }
            if ($c === $sep && !$inQ) {
                $out[] = $cur;
                $cur = '';
                continue;
            }
            $cur .= $c;
        }
        $out[] = $cur;
        return $out;
    }

    /** RFC 2047: decodes =?charset?B|Q?...?=, result in UTF-8 */
    public static function decodeHeader(string $value): string
    {
        if ($value === '') {
            return '';
        }
        // Whitespace between two encoded words is dropped
        $value = preg_replace('/(\?=)\s+(=\?)/', '$1$2', $value) ?? $value;
        $decoded = preg_replace_callback(
            '/=\?([^?\s]+)\?([BbQq])\?([^?]*)\?=/',
            static function (array $m): string {
                $charset = preg_replace('/\*.*$/', '', $m[1]) ?? $m[1]; // remove the language tag
                if (strtoupper($m[2]) === 'B') {
                    $bytes = (string)base64_decode($m[3]);
                } else {
                    $bytes = quoted_printable_decode(str_replace('_', ' ', $m[3]));
                }
                return self::toUtf8($bytes, $charset);
            },
            $value
        ) ?? $value;
        // Unencoded 8-bit characters that are not valid UTF-8
        if (!mb_check_encoding($decoded, 'UTF-8')) {
            $decoded = self::toUtf8($decoded, 'windows-1252');
        }
        return $decoded;
    }

    /** Charset conversion to UTF-8 with fallbacks */
    public static function toUtf8(string $s, string $charset): string
    {
        $charset = strtolower(trim($charset, " \t\"'"));
        $aliases = [
            '' => 'utf-8', 'us-ascii' => 'utf-8', 'ascii' => 'utf-8', 'utf8' => 'utf-8',
            'latin1' => 'iso-8859-1', 'latin-1' => 'iso-8859-1', 'cp1252' => 'windows-1252',
            'x-unknown' => 'windows-1252', 'unknown-8bit' => 'windows-1252', 'ks_c_5601-1987' => 'cp949',
        ];
        $charset = $aliases[$charset] ?? $charset;
        // In practice ISO-8859-1 is almost always Windows-1252
        if ($charset === 'iso-8859-1') {
            $charset = 'windows-1252';
        }
        if ($charset === 'utf-8') {
            if (mb_check_encoding($s, 'UTF-8')) {
                return $s;
            }
            $charset = 'windows-1252';
        }
        try {
            $r = @mb_convert_encoding($s, 'UTF-8', $charset);
            if ($r !== false && mb_check_encoding($r, 'UTF-8')) {
                return $r;
            }
        } catch (\ValueError) {
            // Unknown charset → try iconv
        }
        if (function_exists('iconv')) {
            $r = @iconv($charset, 'UTF-8//IGNORE', $s);
            if ($r !== false) {
                return $r;
            }
        }
        return mb_scrub($s, 'UTF-8');
    }

    /**
     * Splits an address list ("Name" <a@b>, c@d (comment), ...).
     * @return list<array{name:string, email:string}>
     */
    /**
     * The sender address of a message, only when it is unambiguous: exactly
     * one From field (RFC 5322 allows one) with exactly one valid address.
     * Two From fields could make the parser and the DKIM check look at
     * different senders; then the mail is not trusted at all.
     */
    public static function singleFromAddress(MimePart $message): ?string
    {
        $fields = $message->headers['from'] ?? [];
        if (count($fields) !== 1) {
            return null;
        }
        $list = self::parseAddressList($fields[0]);
        if (count($list) !== 1) {
            return null;
        }
        $email = $list[0]['email'];
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public static function parseAddressList(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }
        // Split on commas only outside quotes, <> and ()
        $items = [];
        $cur = '';
        $inQ = false;
        $angle = 0;
        $paren = 0;
        $len = strlen($value);
        for ($i = 0; $i < $len; $i++) {
            $c = $value[$i];
            if ($c === '\\' && $i + 1 < $len) {
                $cur .= $c . $value[++$i];
                continue;
            }
            if ($c === '"' && !$paren) {
                $inQ = !$inQ;
            } elseif (!$inQ) {
                if ($c === '<') { $angle++; }
                if ($c === '>') { $angle = max(0, $angle - 1); }
                if ($c === '(') { $paren++; }
                if ($c === ')') { $paren = max(0, $paren - 1); }
                if (($c === ',' || $c === ';') && !$angle && !$paren) {
                    $items[] = $cur;
                    $cur = '';
                    continue;
                }
            }
            $cur .= $c;
        }
        $items[] = $cur;

        $out = [];
        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            $name = '';
            $email = '';
            if (preg_match('/^(.*)<([^>]*)>\s*(\(.*\))?$/s', $item, $m)) {
                $name = trim($m[1]);
                $email = trim($m[2]);
            } else {
                if (preg_match('/\(([^)]*)\)/', $item, $cm)) {
                    $name = trim($cm[1]);
                    $item = trim(str_replace($cm[0], '', $item));
                }
                $email = $item;
            }
            if (strlen($name) >= 2 && $name[0] === '"' && str_ends_with($name, '"')) {
                $name = stripcslashes(substr($name, 1, -1));
            }
            $name = trim(self::decodeHeader($name));
            // RFC 2047: encoded words are allowed in the display name only,
            // never in the address itself, so the address is not decoded.
            $email = trim(trim($email), " \t\"'");
            if ($email === '' && $name === '') {
                continue;
            }
            $out[] = ['name' => $name, 'email' => $email];
        }
        return $out;
    }
}
