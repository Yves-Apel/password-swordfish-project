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
 * DKIM verification (RFC 6376, Ed25519 per RFC 8463) without external libraries.
 *
 * Checks the digital seal of an incoming message. Only this shows reliably
 * that a message really comes from the sender's domain.
 */
final class Dkim
{
    /** Replaceable for tests: fn(string $name): ?string (TXT record or null) */
    public static $resolver = null;

    /** Replaceable for tests: current time */
    public static ?int $now = null;

    /** Smallest RSA key accepted (RFC 8301). */
    public const MIN_RSA_BITS = 1024;

    /**
     * Verifies all DKIM signatures of a message.
     * @return list<array{domain:string, selector:string, result:string, reason:string}>
     */
    public static function verify(string $raw): array
    {
        $raw = preg_replace("/(?<!\r)\n/", "\r\n", $raw) ?? $raw;
        $pos = strpos($raw, "\r\n\r\n");
        if ($pos === false) {
            return [];
        }
        $headerBlock = substr($raw, 0, $pos + 2);
        $body = substr($raw, $pos + 4);
        $headers = self::splitHeaders($headerBlock);

        $results = [];
        foreach ($headers as $idx => [$name, $field]) {
            if (strtolower($name) !== 'dkim-signature') {
                continue;
            }
            $results[] = self::verifyOne($field, $headers, $body);
            if (count($results) >= 5) {
                break; // protection against deliberately overloaded messages
            }
        }
        return $results;
    }

    /**
     * True if at least one valid signature matches the sender's domain.
     */
    public static function alignedPass(array $results, string $fromDomain): bool
    {
        $fromDomain = strtolower(trim($fromDomain));
        foreach ($results as $r) {
            if ($r['result'] !== 'pass') {
                continue;
            }
            $d = strtolower($r['domain']);
            if ($d === $fromDomain || str_ends_with($fromDomain, '.' . $d) || str_ends_with($d, '.' . $fromDomain)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<array{0:string,1:string}> [name, complete raw line without the trailing CRLF] */
    private static function splitHeaders(string $block): array
    {
        $out = [];
        $lines = explode("\r\n", rtrim($block, "\r\n"));
        $cur = null;
        foreach ($lines as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $cur !== null) {
                $cur .= "\r\n" . $line;
                continue;
            }
            if ($cur !== null) {
                $out[] = $cur;
            }
            $cur = $line;
        }
        if ($cur !== null) {
            $out[] = $cur;
        }
        $res = [];
        foreach ($out as $field) {
            $p = strpos($field, ':');
            if ($p === false) {
                continue;
            }
            $res[] = [trim(substr($field, 0, $p)), $field];
        }
        return $res;
    }

    private static function tags(string $value): array
    {
        $tags = [];
        foreach (explode(';', $value) as $part) {
            $part = trim($part);
            if ($part === '' || !str_contains($part, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $part, 2);
            $tags[strtolower(trim($k))] = preg_replace('/\s+/', '', $v) ?? '';
        }
        return $tags;
    }

    private static function result(array $t, string $result, string $reason): array
    {
        return ['domain' => (string)($t['d'] ?? ''), 'selector' => (string)($t['s'] ?? ''), 'result' => $result, 'reason' => $reason];
    }

    private static function verifyOne(string $sigField, array $headers, string $body): array
    {
        $value = substr($sigField, strpos($sigField, ':') + 1);
        $t = self::tags(str_replace("\r\n", '', $value));

        foreach (['v', 'a', 'b', 'bh', 'd', 'h', 's'] as $req) {
            if (!isset($t[$req]) || ($t[$req] === '' && $req !== 'b')) {
                return self::result($t, 'permerror', "required tag \"$req\" missing");
            }
        }
        if ($t['v'] !== '1') {
            return self::result($t, 'permerror', 'unknown version');
        }
        $algo = strtolower($t['a']);
        if (!in_array($algo, ['rsa-sha256', 'ed25519-sha256'], true)) {
            return self::result($t, 'permerror', "algorithm $algo not accepted");
        }
        if (isset($t['l'])) {
            return self::result($t, 'fail', 'body length limit (l=) not accepted for security reasons');
        }
        $h = array_map(fn($x) => strtolower(trim($x)), explode(':', $t['h']));
        if (!in_array('from', $h, true)) {
            return self::result($t, 'permerror', 'From header is not signed');
        }
        $now = self::$now ?? time();
        if (isset($t['x']) && ctype_digit($t['x']) && (int)$t['x'] < $now - 300) {
            return self::result($t, 'fail', 'signature expired');
        }

        [$hc, $bc] = array_pad(explode('/', strtolower($t['c'] ?? 'simple/simple')), 2, 'simple');

        // Check the body
        $canonBody = $bc === 'relaxed' ? self::bodyRelaxed($body) : self::bodySimple($body);
        $bh = base64_encode(hash('sha256', $canonBody, true));
        if (!hash_equals($t['bh'], $bh)) {
            return self::result($t, 'fail', 'body was changed (body hash mismatch)');
        }

        // Collect the signed header fields (bottom up, per name)
        $data = '';
        $used = [];
        foreach ($h as $name) {
            for ($i = count($headers) - 1; $i >= 0; $i--) {
                if (isset($used[$i]) || strtolower($headers[$i][0]) !== $name) {
                    continue;
                }
                $used[$i] = true;
                $data .= ($hc === 'relaxed' ? self::headerRelaxed($headers[$i][1]) : $headers[$i][1]) . "\r\n";
                break;
            }
        }
        // The signature header itself, with an empty b=
        $sigNoB = preg_replace('/([:;])(\s*)b=[^;]*/', '$1$2b=', $sigField) ?? $sigField;
        $data .= $hc === 'relaxed' ? self::headerRelaxed($sigNoB) : $sigNoB;

        // Fetch the public key
        $txt = self::lookup($t['s'] . '._domainkey.' . $t['d']);
        if ($txt === null) {
            return self::result($t, 'temperror', 'key could not be retrieved (DNS)');
        }
        $k = self::tags($txt);
        if (($k['p'] ?? '') === '') {
            return self::result($t, 'permerror', 'key revoked or not found');
        }
        $sig = base64_decode($t['b'], true);
        if ($sig === false) {
            return self::result($t, 'permerror', 'signature not readable');
        }

        if ($algo === 'ed25519-sha256') {
            $pk = base64_decode($k['p'], true);
            if ($pk === false || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                return self::result($t, 'permerror', 'invalid Ed25519 key');
            }
            $ok = sodium_crypto_sign_verify_detached($sig, hash('sha256', $data, true), $pk);
            return $ok ? self::result($t, 'pass', '') : self::result($t, 'fail', 'invalid signature');
        }

        $key = self::rsaKey($k['p']);
        if (!$key) {
            return self::result($t, 'permerror', 'invalid RSA key');
        }
        // RFC 8301: keys shorter than 1024 bits must not be accepted (they
        // can be factored, so signatures could be forged).
        $bits = (int) (openssl_pkey_get_details($key)['bits'] ?? 0);
        if ($bits < self::MIN_RSA_BITS) {
            return self::result($t, 'permerror', 'RSA key too short');
        }
        $ok = openssl_verify($data, $sig, $key, OPENSSL_ALGO_SHA256);
        return $ok === 1 ? self::result($t, 'pass', '') : self::result($t, 'fail', 'invalid signature');
    }

    private static function rsaKey(string $p)
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($p, 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = @openssl_pkey_get_public($pem);
        if ($key) {
            return $key;
        }
        $pem = "-----BEGIN RSA PUBLIC KEY-----\n" . chunk_split($p, 64, "\n") . "-----END RSA PUBLIC KEY-----\n";
        return @openssl_pkey_get_public($pem) ?: null;
    }

    private static function lookup(string $name): ?string
    {
        if (is_callable(self::$resolver)) {
            return (self::$resolver)($name);
        }
        $records = @dns_get_record($name, DNS_TXT);
        if ($records === false) {
            return null;
        }
        foreach ($records as $r) {
            $txt = isset($r['entries']) && is_array($r['entries']) ? implode('', $r['entries']) : (string)($r['txt'] ?? '');
            if (stripos($txt, 'p=') !== false) {
                return $txt;
            }
        }
        return '';
    }

    public static function headerRelaxed(string $field): string
    {
        $p = strpos($field, ':');
        $name = strtolower(trim(substr($field, 0, $p)));
        $value = substr($field, $p + 1);
        $value = str_replace("\r\n", '', $value);
        $value = preg_replace('/[ \t]+/', ' ', $value) ?? $value;
        return $name . ':' . trim($value, " \t");
    }

    public static function bodySimple(string $body): string
    {
        $body = preg_replace("/(\r\n)+$/", '', $body) ?? $body;
        return $body . "\r\n";
    }

    public static function bodyRelaxed(string $body): string
    {
        $lines = explode("\r\n", $body);
        foreach ($lines as &$l) {
            $l = preg_replace('/[ \t]+/', ' ', $l) ?? $l;
            $l = rtrim($l, " \t");
        }
        unset($l);
        $body = implode("\r\n", $lines);
        $body = preg_replace("/(\r\n)+$/", '', $body) ?? $body;
        return $body === '' ? '' : $body . "\r\n";
    }
}
