<?php
/**
 * Password Swordfish Project
 *
 * Minimal test runner without dependencies: php tests/run.php
 * Tests that need a database run only when PSP_TEST_DB is set, e.g.
 *   PSP_TEST_DB="mysql:host=127.0.0.1;dbname=psp_test;user=psp;pass=secret" php tests/run.php
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Psp\Config;
use Psp\Crypto;
use Psp\Generator\Options;
use Psp\Generator\RandomGenerator;
use Psp\Generator\Strength;
use Psp\Lang;
use Psp\Migrator;

$failures = 0;
$count = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $count;
    $count++;
    if ($ok) {
        echo "  ok    $name\n";
    } else {
        $failures++;
        echo "  FAIL  $name" . ($detail !== '' ? " – $detail" : '') . "\n";
    }
}

Config::set(['app' => ['secret' => Crypto::newMasterSecret(), 'url' => 'https://pw.example.com']]);

echo "Generator\n";
$all = ['length' => 32, 'upper' => true, 'digits' => true, 'symbols' => true, 'unambiguous' => false];
$ok = true;
for ($i = 0; $i < 500; $i++) {
    $pw = RandomGenerator::generate($all);
    if (strlen($pw) !== 32 || !preg_match('/[a-z]/', $pw) || !preg_match('/[A-Z]/', $pw)
        || !preg_match('/\d/', $pw) || strpbrk($pw, RandomGenerator::SYMBOLS) === false) {
        $ok = false;
        break;
    }
}
check('every password has length and all classes', $ok);

$short = ['length' => 4, 'upper' => true, 'digits' => true, 'symbols' => true, 'unambiguous' => false];
$ok = true;
for ($i = 0; $i < 300; $i++) {
    $pw = RandomGenerator::generate($short);
    $ok = $ok && strlen($pw) === 4 && preg_match('/[a-z]/', $pw) && preg_match('/[A-Z]/', $pw) && preg_match('/\d/', $pw);
}
check('length 4 with all classes converges', (bool) $ok);

$onlyLower = ['length' => 20, 'upper' => false, 'digits' => false, 'symbols' => false, 'unambiguous' => false];
check('lower case only', (bool) preg_match('/^[a-z]{20}$/', RandomGenerator::generate($onlyLower)));

$upperDigits = ['length' => 12, 'lower' => false, 'upper' => true, 'digits' => true, 'symbols' => false, 'unambiguous' => false];
$ok = true;
for ($i = 0; $i < 300; $i++) {
    $ok = $ok && preg_match('/^[A-Z0-9]{12}$/', RandomGenerator::generate($upperDigits)) === 1;
}
check('upper case and digits only (lower switched off)', $ok);
check('digits only', (bool) preg_match('/^\d{10}$/', RandomGenerator::generate(['length' => 10, 'lower' => false, 'upper' => false, 'digits' => true, 'symbols' => false])));
$threw = false;
try {
    RandomGenerator::generate(['length' => 8, 'lower' => false, 'upper' => false, 'digits' => false, 'symbols' => false]);
} catch (\InvalidArgumentException) {
    $threw = true;
}
check('no class selected: refused', $threw);
check('hasClass', !Options::hasClass(['lower' => false]) && Options::hasClass(Options::defaults()));
check('old profiles keep lower case', Options::fromJson('{"length":16,"upper":true}')['lower'] === true);

$unamb = $all + [];
$unamb['unambiguous'] = true;
$ok = true;
for ($i = 0; $i < 300; $i++) {
    if (strpbrk(RandomGenerator::generate($unamb), RandomGenerator::AMBIGUOUS) !== false) {
        $ok = false;
    }
}
check('no look-alike characters when unambiguous', $ok);

$set = [];
for ($i = 0; $i < 1000; $i++) {
    $set[RandomGenerator::generate(['length' => 12] + $all)] = true;
}
check('1000 passwords are all different', count($set) === 1000);

// Rough uniformity check: each of the 26 lower case letters should appear
// close to 1/26 of the time in lower-case-only passwords.
$freq = array_fill_keys(str_split(RandomGenerator::LOWER), 0);
for ($i = 0; $i < 2000; $i++) {
    foreach (str_split(RandomGenerator::generate($onlyLower)) as $c) {
        $freq[$c]++;
    }
}
$expected = 2000 * 20 / 26;
$maxDev = max(array_map(static fn (int $n): float => abs($n - $expected) / $expected, $freq));
check('characters are evenly distributed (max deviation < 10 %)', $maxDev < 0.10, sprintf('%.1f %%', $maxDev * 100));

check('entropy 16 chars full set ≈ 103 bit', abs(RandomGenerator::entropy(['length' => 16] + $all) - 16 * log(79, 2)) < 0.01);
check('rating thresholds', Strength::rating(39) === 'weak' && Strength::rating(59) === 'fair'
    && Strength::rating(79) === 'strong' && Strength::rating(80) === 'very_strong');

echo "Options\n";
$n = Options::normalize(['length' => '999', 'count' => '99', 'upper' => '0', 'digits' => 'on']);
check('length clamped to maximum', $n['length'] === Options::MAX_LENGTH);
check('count clamped to profile maximum', $n['count'] === Options::MAX_PROFILE_COUNT);
check('booleans parsed', $n['upper'] === false && $n['digits'] === true);
check('defaults kept for missing keys', $n['symbols'] === true);
check('garbage length falls back', Options::normalize(['length' => 'abc'])['length'] === Options::DEFAULT_LENGTH);
check('JSON round trip', Options::fromJson(Options::toJson(['length' => 20] + Options::defaults()))['length'] === 20);

echo "Crypto\n";
check('server encrypt/decrypt', Crypto::decrypt(Crypto::encrypt('hello')) === 'hello');
$tampered = base64_encode(substr(base64_decode(Crypto::encrypt('hello')), 0, -1) . 'x');
check('tampered ciphertext rejected', Crypto::decrypt($tampered) === null);

$keys = Crypto::createUserKeys('correct horse battery staple');
$user = $keys;
check('private key unwraps with password', Crypto::unwrapSecret('correct horse battery staple', $user) === $keys['secret']);
check('wrong password does not unwrap', Crypto::unwrapSecret('wrong password!!', $user) === null);
check('public key matches private key', Crypto::publicFromSecret($keys['secret']) === $keys['public_key']);

$sealed = Crypto::seal('S3cret!', $keys['public_key']);
check('sealed entry opens with private key', Crypto::open($sealed, $keys['secret'], $keys['public_key']) === 'S3cret!');
$other = Crypto::createUserKeys('another password 123');
check('sealed entry does not open with another key', Crypto::open($sealed, $other['secret'], $other['public_key']) === null);

$recovery = Crypto::newRecoveryKey();
check('recovery key format', (bool) preg_match('/^([0-9A-HJKMNP-TV-Z]{4}-){7}[0-9A-HJKMNP-TV-Z]{4}$/', $recovery), $recovery);
$wrapped = Crypto::wrapWithRecovery($keys['secret'], $recovery);
check('recovery key unwraps', Crypto::unwrapWithRecovery($recovery, $wrapped) === $keys['secret']);
check('recovery key accepts lower case without dashes', Crypto::unwrapWithRecovery(strtolower(str_replace('-', '', $recovery)), $wrapped) === $keys['secret']);
check('wrong recovery key rejected', Crypto::unwrapWithRecovery(Crypto::newRecoveryKey(), $wrapped) === null);

$s = Crypto::wrapForSession($keys['secret']);
check('session wrapping round trip', Crypto::unwrapFromSession($s['blob'], $s['cookie_key']) === $keys['secret']);
check('session blob useless without cookie key', Crypto::unwrapFromSession($s['blob'], Crypto::token(32)) === null);
check('hmac is stable and keyed', Crypto::hmac('a') === Crypto::hmac('a') && Crypto::hmac('a') !== hash('sha256', 'a'));

echo "Languages\n";
check('German and English available', Lang::available() === ['de', 'en']);
Lang::set('de');
check('German text', Lang::t('nav.logout') === 'Abmelden');
check('placeholder replacement', Lang::t('history.count', ['count' => 3]) === '3 Einträge');
check('unknown key falls back to key', Lang::t('does.not.exist') === 'does.not.exist');
$en = require PSP_LANG . '/en/ui.php';
$de = require PSP_LANG . '/de/ui.php';
check('German has every English key', array_diff_key($en, $de) === []);

echo "Migrations\n";
$statements = Migrator::statements((string) file_get_contents(PSP_APP . '/migrations/001_initial.sql'));
check('migration 001 splits into 8 statements', count($statements) === 8, (string) count($statements));
$files = array_merge(glob(PSP_APP . '/migrations/[0-9][0-9][0-9]_*.sql') ?: [], glob(PSP_APP . '/migrations/[0-9][0-9][0-9]_*.php') ?: []);
$highest = max(array_map(static fn (string $f): int => (int) basename($f), $files));
check('Migrator::LATEST matches the newest file', Migrator::LATEST === $highest, Migrator::LATEST . ' vs ' . $highest);
check('English has every German key', array_diff_key($de, $en) === []);

echo "Memorable passwords\n";
use Psp\Generator\MemorableGenerator;
use Psp\Generator\Passwords;
use Psp\Generator\Wordlist;
check('English list 7776 words, German list minus exclude list', Wordlist::size('en') === 7776
    && Wordlist::size('de') > 7700 && Wordlist::size('de') < 7776 && !in_array('erstochen', Wordlist::words('de'), true));
check('word lists without duplicates; German a-z only', count(array_unique(Wordlist::words('de'))) === Wordlist::size('de')
    && count(array_unique(Wordlist::words('en'))) === 7776
    && preg_grep('/[^a-z]/', Wordlist::words('de')) === []);
$m = Options::normalize(['mode' => 'memorable', 'words' => 5, 'separator' => '.', 'capitalize' => true, 'number' => false, 'wordlist' => 'en']);
$en = array_flip(Wordlist::words('en'));
$ok = true;
for ($i = 0; $i < 200; $i++) {
    $parts = explode('.', Passwords::generate($m));
    $ok = $ok && count($parts) === 5;
    foreach ($parts as $part) {
        $ok = $ok && ctype_upper($part[0]) && isset($en[strtolower($part)]);
    }
}
check('5 capitalised words from the list, separated by "."', $ok);
check('entropy 5 words = 64.6 bit', abs(Passwords::entropy($m) - 5 * log(7776, 2)) < 1e-9);
$d = Options::normalize(['mode' => 'memorable', 'words' => 4, 'separator' => 'digit', 'capitalize' => false, 'number' => true, 'wordlist' => 'de']);
$ok = true;
for ($i = 0; $i < 200; $i++) {
    $pw = Passwords::generate($d);
    // 4 words, 3 separating digits, one extra digit at the end of a word
    $ok = $ok && preg_match('/^[a-z]+\d?(\d[a-z]+\d?){3}$/', $pw) === 1 && preg_match_all('/\d/', $pw) === 4;
}
check('digit separators and one added number', $ok);
check('entropy with digit separator and number (actual list size)', abs(MemorableGenerator::entropy($d) - (4 * log(Wordlist::size('de'), 2) + 3 * log(10, 2) + log(40, 2))) < 1e-9);
$n = Options::normalize(['mode' => 'memorable', 'words' => 99, 'separator' => '<', 'wordlist' => 'xx']);
check('memorable options normalised', $n['words'] === Options::MAX_WORDS && $n['separator'] === '-' && $n['wordlist'] === '');
check('old profiles get memorable defaults', Options::fromJson('{"length":16}')['mode'] === 'random' && Options::fromJson('{"length":16}')['words'] === Options::DEFAULT_WORDS);
check('space separator kept', Options::normalize(['separator' => ' '])['separator'] === ' ');

echo "UUIDs\n";
use Psp\Generator\UuidGenerator;
$re = '/^[0-9a-f]{8}-[0-9a-f]{4}-([147])[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
$ok = true;
$seen = [];
foreach (UuidGenerator::VERSIONS as $v) {
    foreach (\Psp\Generator\Passwords::many(['mode' => 'uuid', 'uuid_version' => $v], 300) as $u) {
        $ok = $ok && preg_match($re, $u, $m) === 1 && (int) $m[1] === $v && !isset($seen[$u]);
        if ($v === 1) {
            $ok = $ok && (hexdec(substr($u, 24, 2)) & 1) === 1; // random node ID, multicast bit
        }
        $seen[$u] = true;
    }
}
check('UUIDs 1, 4, 7: well-formed, right version and variant, unique, v1 node random', $ok);
check('UUID default: version 4, lower case', Options::defaults()['uuid_version'] === 4 && Options::defaults()['uuid_upper'] === false
    && preg_match('/-4[0-9a-f]{3}-/', UuidGenerator::generate([])) === 1);
check('UUID capital letters: only A-F upper case, value unchanged', (static function (): bool {
    $u = UuidGenerator::generate(['uuid_version' => 7, 'uuid_upper' => true]);
    return preg_match('/^[0-9A-F-]{36}$/', $u) === 1 && UuidGenerator::isValid($u);
})());
$t7 = hexdec(substr(str_replace('-', '', UuidGenerator::v7()), 0, 12));
$u1 = UuidGenerator::v1();
$t1 = intdiv(hexdec(substr($u1, 15, 3) . substr($u1, 9, 4) . substr($u1, 0, 8)) - 0x01B21DD213814000, 10000);
$nowMs = (int) (microtime(true) * 1000);
check('UUID v1 and v7 carry the current time', abs($t7 - $nowMs) < 5000 && abs($t1 - $nowMs) < 5000);
check('UUID v1 at the Unix epoch starts with 13814000-1dd2-11b2', str_starts_with(UuidGenerator::v1(0x01B21DD213814000), '13814000-1dd2-11b2-'));
check('UUID v7 time field (fixed time)', str_starts_with(UuidGenerator::v7(1765100000123), '019af828-937b-7'));
check('UUID entropy counts only random bits (61 / 122 / 74)', array_map(
    static fn (int $v): float => \Psp\Generator\Passwords::entropy(['mode' => 'uuid', 'uuid_version' => $v]), [1, 4, 7]) === [61.0, 122.0, 74.0]);
$n = Options::normalize(['mode' => 'uuid', 'uuid_version' => '5', 'uuid_upper' => '1']);
check('UUID options normalised (unknown version → 4)', $n['mode'] === 'uuid' && $n['uuid_version'] === 4 && $n['uuid_upper'] === true
    && Options::normalize(['mode' => 'uuid', 'uuid_version' => '7'])['uuid_version'] === 7 && Options::hasClass(['mode' => 'uuid', 'lower' => false]));
check('old profiles get UUID defaults', Options::fromJson('{"length":16}')['uuid_version'] === 4 && Options::fromJson('{"length":16}')['uuid_upper'] === false);

echo "Bookmarks\n";
check('safe next: own path', \Psp\Url::safeNext('/bookmarks/approve') === '/bookmarks/approve');
check('safe next: other host, query, logout refused', \Psp\Url::safeNext('//evil.example.org') === null
    && \Psp\Url::safeNext('https://evil.example.org/') === null && \Psp\Url::safeNext('/x?y=1') === null
    && \Psp\Url::safeNext('/logout') === null);
check('device label', \Psp\Repository\Devices::label('Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Gecko/20100101 Firefox/133.0') === 'Firefox · macOS'
    && \Psp\Repository\Devices::label('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36') === 'Chrome · Android');
check('bookmark key format checked', \Psp\Repository\Bookmarks::findByKey('short') === null);
check('limit kind', \Psp\Security\Limits::kind(1) === 'single' && \Psp\Security\Limits::kind(3) === 'group');

echo "Cron credentials\n";
$valid = \Psp\Controller\AdminSettingsController::class;
check('cron password: 12 printable characters accepted', $valid::validCronPassword('Abc-123_x.!Z'));
check('cron password: too short refused', !$valid::validCronPassword('short-pw'));
check('cron password: space refused', !$valid::validCronPassword('with space in it 123'));
check('cron password: umlaut refused', !$valid::validCronPassword('Passwört-mit-Umlaut'));
check('cron user: colon refused', preg_match($valid::CRON_USER_PATTERN, 'a:b') === 0);
check('cron user: default accepted', preg_match($valid::CRON_USER_PATTERN, 'cron') === 1);

echo "Mail commands\n";
$C = \Psp\Mail\Commands::class;
$profileNames = ['Arbeit', 'Mein Profil'];
$p = static fn (string $line, string $lang = 'de') => $C::parse($line, $lang, $profileNames);
check('command: "pw" alone = default profile', $p('pw') === ['type' => 'profile', 'profile' => null]);
check('command: profile name without case', ($p('pw arbeit')['profile'] ?? '') === 'Arbeit' && ($p('pw MEIN PROFIL')['profile'] ?? '') === 'Mein Profil');
$o = $p('pw 20z gb zn sym')['options'] ?? [];
check('command: German shortcuts', ($o['length'] ?? 0) === 20 && $o['lower'] && $o['upper'] && $o['digits'] && $o['symbols'] && !$o['unambiguous']);
$o = $p('pw 20c uc num')['options'] ?? [];
check('command: English shortcuts understood in German', ($o['length'] ?? 0) === 20 && $o['upper'] && $o['digits'] && !$o['symbols']);
$o = $p('pw 20 Zeichen, Großbuchstaben, Zahlen')['options'] ?? [];
check('command: long form', ($o['length'] ?? 0) === 20 && $o['upper'] && $o['digits'] && !$o['symbols']);
$o = $p('pw 12z ohne kb gb mp3x')['options'] ?? [];
check('command: only what is written applies, lower case off on request', !$o['lower'] && $o['upper'] && !$o['digits'] && $o['count'] === 3);
$o = $p('pw wort4 gb zn tz.')['options'] ?? [];
check('command: memorable', ($o['mode'] ?? '') === 'memorable' && $o['words'] === 4 && $o['capitalize'] && $o['number'] && $o['separator'] === '.');
check('command: count capped at 5', ($p('pw mp9x')['options']['count'] ?? 0) === 5);
check('command: info in both languages', $p('pw-info')['type'] === 'info' && $p('pw-help')['type'] === 'info' && $p('PW-INFO')['type'] === 'info');
check('command: unknown shortcut reported', $p('pw 20z xyz') === ['type' => 'error', 'reason' => 'unknown', 'unknown' => ['xyz']]);
check('command: no character class left', ($p('pw -kb')['reason'] ?? '') === 'no_class');
check('command: German shortcuts not understood in English', $p('pw 20z gb', 'en')['type'] === 'error');
check('extract: subject wins', $C::extract('pw 20z', 'pw arbeit') === 'pw 20z');
check('extract: first line after empty lines and "-- "', $C::extract('Hallo', "\r\n\r\n-- \r\npw arbeit\r\nGrüße") === 'pw arbeit');
check('extract: no command in the first line', $C::extract('Hallo', "Hallo du\npw") === null);
$same = true;
foreach ([
    ['mode' => 'random', 'length' => 20, 'upper' => true, 'digits' => true, 'symbols' => true],
    ['mode' => 'random', 'length' => 12, 'lower' => false, 'upper' => true, 'digits' => false, 'symbols' => false, 'unambiguous' => true, 'count' => 3],
    ['mode' => 'memorable', 'words' => 5, 'capitalize' => true, 'number' => true, 'separator' => '.', 'wordlist' => 'en', 'count' => 2],
    ['mode' => 'memorable', 'words' => 4, 'capitalize' => false, 'number' => false, 'separator' => 'digit'],
    ['mode' => 'uuid', 'uuid_version' => 7, 'uuid_upper' => true, 'count' => 3],
    ['mode' => 'uuid', 'uuid_version' => 1],
    ['mode' => 'uuid'],
] as $opts) {
    $opts = Options::normalize($opts);
    foreach (['de', 'en'] as $lang) {
        $same = $same && ($C::parse($C::shortcuts($opts, $lang), $lang, [])['options'] ?? null) == $opts;
    }
}
check('shortcuts of a profile give the same options back', $same);
$o = $p('pw uuid')['options'] ?? [];
check('command: "pw uuid" = UUID version 4, lower case', ($o['mode'] ?? '') === 'uuid' && $o['uuid_version'] === 4 && !$o['uuid_upper']);
$o = $p('pw uuid7 gb mp3x')['options'] ?? [];
check('command: "pw uuid7 gb mp3x" (German)', ($o['mode'] ?? '') === 'uuid' && $o['uuid_version'] === 7 && $o['uuid_upper'] && $o['count'] === 3);
$o = $p('pw UUID1 uc x2', 'en')['options'] ?? [];
check('command: "pw UUID1 uc x2" (English, any case)', ($o['mode'] ?? '') === 'uuid' && $o['uuid_version'] === 1 && $o['uuid_upper'] && $o['count'] === 2);
check('command: "pw uuid4" and unknown "pw uuid9"', ($p('pw uuid4')['options']['uuid_version'] ?? 0) === 4 && ($p('pw uuid9')['unknown'] ?? []) === ['uuid9']);
check('short names "uuid", "uuid7" are reserved', \Psp\Repository\Profiles::shortError('uuid') === 'profiles.error_short_reserved'
    && \Psp\Repository\Profiles::shortError('uuid7') === 'profiles.error_short_reserved' && \Psp\Repository\Profiles::shortError('uuids') === null);
check('shortcuts of a UUID profile: "pw uuid7 gb" / "pw uuid4"', $C::shortcuts(Options::normalize(['mode' => 'uuid', 'uuid_version' => 7, 'uuid_upper' => true]), 'de') === 'pw uuid7 gb'
    && $C::shortcuts(Options::normalize(['mode' => 'uuid']), 'en') === 'pw uuid4');

echo "DKIM\n";
$dkimKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$dkimPub = preg_replace('/-----[^-]+-----|\s/', '', (string) openssl_pkey_get_details($dkimKey)['key']);
\Psp\Mail\Dkim::$resolver = static fn (string $name): ?string
    => $name === 'test._domainkey.example.org' ? 'v=DKIM1; k=rsa; p=' . $dkimPub : null;
/** Builds a signed raw mail (relaxed/relaxed, like most providers). */
$dkimMail = static function (array $fields, string $body, bool $sign = true, array $unsigned = []) use ($dkimKey): string {
    $body = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body));
    $head = implode("\r\n", array_merge($unsigned, $fields));
    if (!$sign) {
        return $head . "\r\n\r\n" . $body;
    }
    $bh = base64_encode(hash('sha256', \Psp\Mail\Dkim::bodyRelaxed($body), true));
    $names = implode(':', array_map(static fn (string $f): string => strtolower((string) strstr($f, ':', true)), $fields));
    $sig = "DKIM-Signature: v=1; a=rsa-sha256; c=relaxed/relaxed; d=example.org; s=test; h=$names; bh=$bh; b=";
    $data = '';
    foreach ($fields as $f) {
        $data .= \Psp\Mail\Dkim::headerRelaxed($f) . "\r\n";
    }
    $data .= \Psp\Mail\Dkim::headerRelaxed($sig);
    openssl_sign($data, $signature, $dkimKey, OPENSSL_ALGO_SHA256);
    return $sig . base64_encode($signature) . "\r\n" . $head . "\r\n\r\n" . $body;
};
$fields = ['From: Alice <alice@example.org>', 'To: pw@example.com', 'Subject: pw 20z', 'Date: Sat, 28 Nov 2026 12:00:00 +0000', 'Message-ID: <t1@example.org>'];
$signed = $dkimMail($fields, "Hello\r\n");
check('DKIM: valid signature passes', \Psp\Mail\Dkim::alignedPass(\Psp\Mail\Dkim::verify($signed), 'example.org'));
check('DKIM: other domain does not align', !\Psp\Mail\Dkim::alignedPass(\Psp\Mail\Dkim::verify($signed), 'example.com'));
check('DKIM: changed body fails', !\Psp\Mail\Dkim::alignedPass(\Psp\Mail\Dkim::verify(str_replace("Hello", "Hallo", $signed)), 'example.org'));
check('DKIM: changed subject fails', !\Psp\Mail\Dkim::alignedPass(\Psp\Mail\Dkim::verify(str_replace('Subject: pw 20z', 'Subject: pw 30z', $signed)), 'example.org'));
check('DKIM: unsigned mail fails', !\Psp\Mail\Dkim::alignedPass(\Psp\Mail\Dkim::verify($dkimMail($fields, "Hello", false)), 'example.org'));

echo "Security fixes 1.2.0\n";
// F01: mail servers only in config.php, written with explanations.
$cfg = ['db' => ['host' => 'localhost', 'pass' => "it's \"secret\"\n"], 'app' => ['secret' => 'x', 'debug' => false],
    'mail' => ['transport' => 'log', 'smtp' => ['host' => 'mail.example.com', 'port' => '465', 'encryption' => 'ssl', 'user' => 'u', 'pass' => "p'w", 'from' => 'noreply@example.com']]];
$src = Config::render($cfg);
$tmpCfg = tempnam(sys_get_temp_dir(), 'pspcfg');
file_put_contents($tmpCfg, $src);
$loaded = require $tmpCfg;
unlink($tmpCfg);
check('F01 config: rendered file loads back exactly (prepared form)', $loaded === Config::prepare($cfg));
check('F01 config: SMTP values normalised, IMAP section added empty with instructions', ($loaded['mail']['smtp']['port'] ?? 0) === 465
    && ($loaded['mail']['imap']['host'] ?? 'x') === '' && str_contains($src, "fill in only if you want passwords by e-mail")
    && str_contains($src, "'smtp' => [") && str_contains($src, 'encryption: \'starttls\''));
check('F01 config: an empty SMTP section says it is not set up yet', str_contains(Config::render(['app' => []]), 'NOT SET UP YET'));
$savedCfg = Config::all();
Config::set(['app' => ['secret' => $savedCfg['app']['secret'], 'url' => 'https://pw.example.com'], 'mail' => $loaded['mail']]);
check('F01 config: MailConfig reads the servers from config.php', \Psp\MailConfig::inConfig() && \Psp\MailConfig::smtp()['host'] === 'mail.example.com'
    && \Psp\MailConfig::smtpConfigured() && !\Psp\MailConfig::imapConfigured());
Config::set(['app' => ['secret' => $savedCfg['app']['secret'], 'url' => 'https://pw.example.com']]);
check('F01 config: values set by tests or the installer are never written back to config.php', !Config::loadedFromFile() && \Psp\MailConfig::moveToConfig() === false);
Config::set($savedCfg);

// F02: one counter for all spellings of an address; IPv6 per /64.
$k = \Psp\Repository\Users::rateKey('bob@example.com');
check('F02 rate key: accents, width, invisible characters and spaces count as the same address',
    \Psp\Repository\Users::rateKey("BÓB@example.com") === $k && \Psp\Repository\Users::rateKey("b\u{200B}ob@example.com") === $k
    && \Psp\Repository\Users::rateKey("bob@example.com\u{00A0}") === $k
    && (!class_exists(\Normalizer::class) || \Psp\Repository\Users::rateKey("\u{FF42}\u{FF4F}\u{FF42}@example.com") === $k)
    && \Psp\Repository\Users::rateKey('jimbob@example.com') !== $k);
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:aaaa::1';
$scopeA = \Psp\Request::ipScope();
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:bbbb::99';
$scopeB = \Psp\Request::ipScope();
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
$scopeC = \Psp\Request::ipScope();
$_SERVER['REMOTE_ADDR'] = '192.0.2.7';
check('F02 IPv6: addresses of one /64 share a counter, IPv4 stays exact', $scopeA === $scopeB && $scopeA !== $scopeC && \Psp\Request::ipScope() === '192.0.2.7');
$AC = \Psp\Controller\AuthController::class;
check('F02 scope: known accounts by id, unknown addresses by the loose key, known devices on their own',
    $AC::accountScope('BÓB@example.com', ['id' => 7], null) === 'login-user:7'
    && $AC::accountScope("b\u{200B}ob@example.com", null, null) === $AC::accountScope('bob@example.com', null, null)
    && $AC::accountScope('bob@example.com', ['id' => 7], '1999999999-' . str_repeat('a', 32)) === 'login-device:1999999999-' . str_repeat('a', 32));

// F07: known device token.
$kdUser = ['id' => 42, 'session_version' => 3];
$expires = time() + 3600;
$mac = substr(Crypto::hmac('known-device:42:' . $expires . ':3'), 0, 32);
$_COOKIE[\Psp\Security\KnownDevice::COOKIE] = 'junk.' . $expires . '-' . $mac;
check('F07 known device: a valid token is found', \Psp\Security\KnownDevice::token($kdUser) === $expires . '-' . $mac);
check('F07 known device: other account, new session version or expiry make it worthless',
    \Psp\Security\KnownDevice::token(['id' => 43, 'session_version' => 3]) === null
    && \Psp\Security\KnownDevice::token(['id' => 42, 'session_version' => 4]) === null);
$_COOKIE[\Psp\Security\KnownDevice::COOKIE] = (time() - 10) . '-' . substr(Crypto::hmac('known-device:42:' . (time() - 10) . ':3'), 0, 32);
check('F07 known device: expired token refused', \Psp\Security\KnownDevice::token($kdUser) === null);
unset($_COOKIE[\Psp\Security\KnownDevice::COOKIE]);

// F13/F25: exactly one sender, the address itself never decoded.
$fromOf = static fn (string $head): ?string => \Psp\Mail\MimeParser::singleFromAddress(\Psp\Mail\MimeParser::parse($head . "\r\nSubject: x\r\n\r\nbody"));
check('F13 sender: two From fields are not trusted', $fromOf("From: bob@example.com\r\nFrom: mallory@example.com") === null);
check('F13 sender: two addresses in one From field are not trusted', $fromOf('From: bob@example.com, mallory@example.com') === null);
check('F25 sender: an encoded display name cannot pose as the address', $fromOf('From: =?utf-8?q?=3Cbob=40example.com=3E?= <mallory@evil.org>') === 'mallory@evil.org'
    && $fromOf('From: <mallory@evil.org> =?utf-8?q?=3Cbob=40example.com=3E?=') !== 'bob@example.com'
    && $fromOf('From: =?utf-8?q?bob=40example.com?=') === null);
check('F13 sender: a normal sender still works', $fromOf('From: "Bob B." <Bob@Example.com>') === 'Bob@Example.com');

// F19: limited number of MIME parts.
$manyParts = "From: a@example.org\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n";
for ($i = 0; $i < 500; $i++) {
    $manyParts .= "--b\r\nContent-Type: text/plain\r\n\r\npart $i\r\n";
}
$manyParts .= "--b--\r\n";
$mp = \Psp\Mail\MimeParser::parse($manyParts);
check('F19 MIME: at most ' . \Psp\Mail\MimeParser::MAX_PARTS . ' parts are parsed', count($mp->children) < \Psp\Mail\MimeParser::MAX_PARTS && count($mp->children) > 50);

// F26: RSA keys below 1024 bits.
$weakKey = @openssl_pkey_new(['private_key_bits' => 512, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
if ($weakKey !== false) {
    $weakPub = preg_replace('/-----[^-]+-----|\s/', '', (string) openssl_pkey_get_details($weakKey)['key']);
    $resolverBefore = \Psp\Mail\Dkim::$resolver;
    \Psp\Mail\Dkim::$resolver = static fn (string $name): ?string => $name === 'test._domainkey.example.org' ? 'v=DKIM1; k=rsa; p=' . $weakPub : null;
    $weakBody = "Hello\r\n";
    $weakFields = ['From: Alice <alice@example.org>', 'Subject: pw', 'Message-ID: <w1@example.org>'];
    $bh = base64_encode(hash('sha256', \Psp\Mail\Dkim::bodyRelaxed($weakBody), true));
    $sig = "DKIM-Signature: v=1; a=rsa-sha256; c=relaxed/relaxed; d=example.org; s=test; h=from:subject:message-id; bh=$bh; b=";
    $data = '';
    foreach ($weakFields as $f) {
        $data .= \Psp\Mail\Dkim::headerRelaxed($f) . "\r\n";
    }
    openssl_sign($data . \Psp\Mail\Dkim::headerRelaxed($sig), $weakSig, $weakKey, OPENSSL_ALGO_SHA256);
    $weakMail = $sig . base64_encode($weakSig) . "\r\n" . implode("\r\n", $weakFields) . "\r\n\r\n" . $weakBody;
    $res = \Psp\Mail\Dkim::verify($weakMail);
    check('F26 DKIM: a 512-bit RSA key is refused', ($res[0]['result'] ?? '') === 'permerror' && !\Psp\Mail\Dkim::alignedPass($res, 'example.org'));
    \Psp\Mail\Dkim::$resolver = $resolverBefore;
} else {
    check('F26 DKIM: (512-bit key not available in this OpenSSL, skipped)', true);
}

// F17: installation code from a file on the server.
$IC = \Psp\Controller\InstallController::class;
$codeFileExisted = is_file($IC::codeFile());
$code = $IC::installCode();
check('F17 installer: code written to storage, 4 groups of 4', is_string($code) && preg_match('/^[A-Z0-9]{4}(-[A-Z0-9]{4}){3}$/', $code) === 1
    && trim((string) file_get_contents($IC::codeFile())) === $code);
check('F17 installer: code checked case- and dash-insensitively, wrong code refused', $IC::codeMatches(strtolower(str_replace('-', ' ', $code)))
    && !$IC::codeMatches('AAAA-BBBB-CCCC-DDDD') && !$IC::codeMatches(''));
if (!$codeFileExisted) {
    @unlink($IC::codeFile());
}
check('F17 installer: without the file nothing matches', is_file($IC::codeFile()) || !$IC::codeMatches((string) $code));
check('installer: the address is suggested with https:// (1.3.1)', $IC::suggestedUrl('http://example.com') === 'https://example.com'
    && $IC::suggestedUrl('http://example.com/psp') === 'https://example.com/psp'
    && $IC::suggestedUrl('https://example.org') === 'https://example.org'
    && $IC::suggestedUrl('http://localhost:8080') === 'http://localhost:8080'
    && $IC::suggestedUrl('http://127.0.0.1') === 'http://127.0.0.1');

// F30: logos drawn anew (metadata and appended data removed), when GD is there.
if (function_exists('imagecreatetruecolor')) {
    $im = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($im);
    $png = (string) ob_get_clean();
    $evil = $png . '<html><script>alert(1)</script>';
    $clean = \Psp\Controller\BrandingController::reencode($evil, 'png');
    check('F30 logo: appended data removed by re-encoding', !str_contains($clean, '<script>') && \Psp\Controller\BrandingController::check($clean) === 'png');
} else {
    check('F30 logo: (GD not available here, original kept)', \Psp\Controller\BrandingController::reencode('x', 'png') === 'x');
}

// F32: the version number only for signed-in users, never on the public generator.
check('F32 version: asset links carry a token, not the version number', !str_contains(\Psp\Url::asset('css/app.css'), PSP_VERSION)
    && str_contains(\Psp\Url::asset('css/app.css'), '?v=' . \Psp\Url::versionToken()));
// Pretends a signed-in user (null: nobody) without a session.
$asUser = static function (?array $user): void {
    (new ReflectionProperty(\Psp\Auth::class, 'user'))->setValue(null, $user);
    (new ReflectionProperty(\Psp\Auth::class, 'loaded'))->setValue(null, $user !== null);
};
$footerOut = \Psp\View::render('layout/footer', []);
$asUser(['id' => 1, 'role' => 'user']);
$footerIn = \Psp\View::render('layout/footer', []);
$footerPublicGen = \Psp\View::render('layout/footer', ['hideVersion' => true]);
$asUser(null);
check('F32 version: footer shows it only to signed-in users (login and open pages without), never on the public generator',
    !str_contains($footerOut, PSP_VERSION) && str_contains($footerIn, PSP_VERSION) && !str_contains($footerPublicGen, PSP_VERSION));

// Confirmations in <details> open as a dialog (app.js) unless the form
// has data-inline. A dialog shows only the text and the button, so a form
// with its own fields (password, key, checkbox) would never submit.
$dialogForms = [];
$viewFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PSP_ROOT . '/app/views', FilesystemIterator::SKIP_DOTS));
foreach ($viewFiles as $viewFile) {
    if ($viewFile->getExtension() !== 'php') {
        continue;
    }
    $src = (string) file_get_contents($viewFile->getPathname());
    $at = 0;
    while (($pos = strpos($src, 'class="confirm-box', $at)) !== false) {
        $at = $pos + 1;
        $start = strrpos(substr($src, 0, $pos), '<form');
        $end = strpos($src, '</form>', $pos);
        if ($start === false || $end === false) {
            continue;
        }
        $lineEnd = strpos($src, "\n", $pos);
        $openTag = substr($src, $start, ($lineEnd === false ? strlen($src) : $lineEnd) - $start);
        $block = substr($src, $start, $end - $start);
        // An embedded PHP tag counts as one piece: its closing mark does not end the element.
        preg_match_all('/<(?:input|select|textarea)\b(?:<\?=.*?\?>|[^>])*>|\$recoveryField\(/s', $block, $found);
        foreach ($found[0] as $field) {
            $hiddenField = str_contains($field, 'type="hidden"') || preg_match('/\shidden[\s>]/', $field) === 1;
            if (!$hiddenField && !str_contains($field, 'data-confirm-word') && !str_contains($openTag, 'data-inline')) {
                $dialogForms[] = substr($viewFile->getPathname(), strlen(PSP_ROOT) + 1) . ':' . (substr_count(substr($src, 0, $start), "\n") + 1);
                break;
            }
        }
    }
}
check('Views: confirmations with their own fields unfold in place (data-inline); the dialog could not show them',
    $dialogForms === [], implode(', ', $dialogForms));

// F16: work after the response (the reset mail of "forgot password").
$afterRan = [];
\Psp\Response::afterResponse(static function () use (&$afterRan): void { $afterRan[] = 'a'; });
\Psp\Response::afterResponse(static function (): void { throw new RuntimeException('test failure'); });
\Psp\Response::afterResponse(static function () use (&$afterRan): void { $afterRan[] = 'c'; });
$afterBefore = $afterRan;
$oldLog = ini_set('error_log', '/dev/null');
\Psp\Response::runAfterResponse();
ini_set('error_log', (string) $oldLog);
\Psp\Response::runAfterResponse(); // queue is empty now: nothing runs twice
check('F16 forgot: jobs run only after the response, in order, once, a failing one does not stop the others',
    $afterBefore === [] && $afterRan === ['a', 'c']);

echo "Markdown (additional pages)\n";
$md = static fn (string $s): string => \Psp\Markdown::toHtml($s);
check('markdown: heading shifted below the page title', $md('# Impressum') === '<h2>Impressum</h2>');
check('markdown: line breaks kept inside a paragraph', $md("Max Muster\nMusterstrasse 1") === "<p>Max Muster<br>\nMusterstrasse 1</p>");
check('markdown: bold, italic, code', $md('**a** *b* `<c>`') === '<p><strong>a</strong> <em>b</em> <code>&lt;c&gt;</code></p>');
check('markdown: lists', $md("- a\n- b\n\n1. x\n2. y") === "<ul><li>a</li><li>b</li></ul>\n<ol><li>x</li><li>y</li></ol>");
check('markdown: links', $md('[Seite](https://example.com/a?b=1&c=2)') === '<p><a href="https://example.com/a?b=1&amp;c=2" rel="noopener noreferrer">Seite</a></p>');
check('markdown: mail address in angle brackets', $md('<info@example.com>') === '<p><a href="mailto:info@example.com">info@example.com</a></p>');
check('markdown: bare link, trailing dot outside', $md('Siehe https://example.org.') === '<p>Siehe <a href="https://example.org" rel="noopener noreferrer">https://example.org</a>.</p>');
$evil = [
    '<script>x()</script>', '<img src=x onerror=x()>', '[x](javascript:x())', '[x](JaVaScRiPt:x())',
    '[x](data:text/html;base64,AAAA)', '[x](//evil.example)', "<a href='javascript:x()'>x</a>", '[x](java&#115;cript:x())',
    "```\n<b>\n```", '> <iframe src=x>', '- <svg onload=x()>', '[a](https://e.com" onclick="x)', '**<b>**',
];
$safe = true;
foreach ($evil as $input) {
    $out = $md($input);
    // Only tags written by the converter may appear; nothing executable.
    $tags = preg_match_all('/<(?!\/?(?:p|br|h[2-6]|ul|ol|li|strong|em|code|pre|blockquote|hr|a)\b)[a-z]/i', $out);
    if ($tags > 0 || preg_match('/href="(?!https?:|mailto:|tel:|\/|#)/i', $out) || preg_match('/<a [^>]*\son\w+=/i', $out)) {
        $safe = false;
        echo "    unsafe: $input => $out\n";
    }
}
check('markdown: embedded HTML and unsafe links stay inactive', $safe);

echo "Project name\n";
$short = [];
foreach (['app', 'lang', 'public'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PSP_ROOT . '/' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!preg_match('/\.(php|js|css|svg)$/', $file->getFilename()) || str_ends_with($file->getPathname(), 'Crypto.php')) {
            continue;
        }
        if (preg_match('/Password Swordfish(?! Project)/', (string) file_get_contents($file->getPathname()))) {
            $short[] = substr($file->getPathname(), strlen(PSP_ROOT) + 1);
        }
    }
}
check('full name "Password Swordfish Project" everywhere', $short === [], implode(', ', $short));

// --- 0.11.0: rules for sign-in passwords (defaults without database)
$PP = \Psp\Security\PasswordPolicy::class;
check('password rules: default minimum 12, no classes, common ones refused', $PP::minLength() === 12 && $PP::classes() === [] && $PP::blocksCommon());
check('password rules: too short, mismatch', $PP::check('kurz', 'kurz') === 'password.error_short'
    && $PP::check('Ein langer Satz zum Merken', 'Ein langer Satz zum merken') === 'password.error_mismatch');
check('password rules: common and repeated passwords are refused', $PP::check('Q1W2E3R4T5Y6', 'Q1W2E3R4T5Y6') === 'password.error_common'
    && $PP::check('aaaaaaaaaaaaaa', 'aaaaaaaaaaaaaa') === 'password.error_common');
check('password rules: e-mail address and name are refused', $PP::check('maxmustermann-2026', 'maxmustermann-2026', 'maxmustermann@example.com') === 'password.error_personal'
    && $PP::check('Ich heiße Annabell und so', 'Ich heiße Annabell und so', 'x@example.com', 'Annabell') === 'password.error_personal');
check('password rules: a long sentence passes', $PP::check('Mein Fahrrad steht im Keller', 'Mein Fahrrad steht im Keller', 'max@example.com', 'Max') === null);
check('password rules: the list is bundled with its licence', is_file(__DIR__ . '/../app/data/common-passwords.txt') && is_file(__DIR__ . '/../app/data/common-passwords.LICENSE'));

// --- 0.11.0: CSV import of invitations (enterprise mode)
$EB = \Psp\Controller\EnterpriseBatchController::class;
$parsed = $EB::parse("\u{FEFF}email;name;role;language\r\nanna@example.com;Anna;user;de\r\n\r\nben@example.org;Ben;Administrator;EN\r\n");
check('import: semicolon CSV with BOM, empty lines skipped, line numbers kept', $parsed !== null && count($parsed) === 2
    && $parsed[2]['email'] === 'anna@example.com' && $parsed[4]['role'] === 'admin' && $parsed[4]['language'] === 'en');
check('import: comma and German headers, missing columns empty', ($EB::parse("E-Mail,Name\nc@example.com,C")[2] ?? null) === ['email' => 'c@example.com', 'name' => 'C', 'role' => '', 'language' => '']);
check('import: no email column, no import', $EB::parse("name;role\nX;user") === null);

// --- 0.10.1: e-mail addresses on public pages
[$shielded, $mails] = \Psp\MailShield::protect(\Psp\Markdown::toHtml(
    "Mail: a.b@example.com, <c@example.org>\n\n[Write](mailto:d@example.net?subject=Hi%20there) [e@example.com](mailto:e@example.com)\n\n`f@example.com`\n\n```\ng@example.com\n```\n\nhttps://example.com/x"
));
check('mail shield: no address left in the HTML, not even encoded', preg_match('/@|&#64;|%40/', $shielded) === 0
    && !str_contains($shielded, 'mailto:'), $shielded);
check('mail shield: every address is kept for the button, with its subject', count($mails) === 6
    && in_array('d@example.net?subject=Hi%20there', $mails, true) && in_array('g@example.com', $mails, true)
    && \Psp\MailShield::address('d@example.net?subject=Hi%20there') === 'd@example.net');
check('mail shield: the same text gives the same numbers', \Psp\MailShield::protect(\Psp\Markdown::toHtml("x@example.com y@example.org"))[1] === ['x@example.com', 'y@example.org']);
check('mail shield: own link texts stay, other links are untouched', str_contains($shielded, '>Write</button>')
    && str_contains($shielded, '<a href="https://example.com/x"') && substr_count($shielded, 'class="mail-shield"') === 6);

// --- 0.10.0: own logos
$B = \Psp\Controller\BrandingController::class;
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
check('branding: a PNG is accepted, judged by content', $B::check($png) === 'png');
check('branding: SVG, PHP and empty files are refused', $B::check('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>') === null
    && $B::check('<?php echo 1;') === null && $B::check('') === null);
check('branding: :app in texts becomes the name of the installation', str_contains(\Psp\Lang::t('mail.invite.subject', [], 'en'), 'Password Swordfish Project')
    && !str_contains(\Psp\Lang::t('mail.invite.subject', [], 'en'), ':app'));

// --- 0.11.2: project logos replaceable everywhere, deletable in a fork
$icons = \Psp\Branding::icons();
check('branding: without own logo the project icons are linked', count($icons) === 3
    && str_contains($icons[0]['href'], 'favicon/favicon-32x32.png') && $icons[2]['rel'] === 'apple-touch-icon');
$manifest = \Psp\Branding::manifest();
check('branding: the manifest names the installation and lists the project icons', $manifest['name'] === 'Password Swordfish Project'
    && count($manifest['icons']) === 2 && $manifest['display'] === 'standalone');
check('branding: logo URLs point to the project files while they exist', str_contains((string) \Psp\Branding::logoUrl('main'), 'img/logo/logo-main-pos.svg'));
// --- 0.11.3: installed app (start page, shortcuts, own name)
$Br = \Psp\Branding::class;
check('app: the manifest has a fixed id and scope, start page "/" by default', $manifest['id'] === \Psp\Url::to('/')
    && $manifest['scope'] === \Psp\Url::to('/') && $manifest['start_url'] === \Psp\Url::to('/') && $manifest['short_name'] === $manifest['name']);
check('app: without public generator no shortcut', !isset($manifest['shortcuts']) && $Br::appShortcuts('/') === []);
check('app: own paths of this installation are accepted', $Br::appPath('/p/kontakt') === '/p/kontakt' && $Br::appPath(' /generate ') === '/generate'
    && $Br::appPath('/p/x?lang=en') === '/p/x?lang=en' && $Br::appPath('/') === '/');
check('app: other sites, fragments, "..", bookmark page and logout are refused', $Br::appPath('https://example.com/') === null
    && $Br::appPath('//example.com/x') === null && $Br::appPath('example.com') === null && $Br::appPath('/g#k=abc') === null
    && $Br::appPath('/g') === null && $Br::appPath('/g/') === null && $Br::appPath('/g?k=abc') === null && $Br::appPath('/logout') === null
    && $Br::appPath('/p/../../x') === null && $Br::appPath('/p/./x') === null && $Br::appPath('/p/a b') === null
    && $Br::appPath('/javascript:alert(1)') === null && $Br::appPath('') === null && $Br::appPath('/' . str_repeat('a', 200)) === null);
check('app: shortcuts offer the other target', array_keys($Br::appShortcuts('/generate')) === ['home'] && array_keys($Br::appShortcuts('/p/x')) === ['home']);
check('branding: no fixed project logo outside Psp\\Branding', !str_contains((string) file_get_contents(dirname(__DIR__) . '/app/views/pages/about.php'), 'img/logo')
    && !str_contains((string) file_get_contents(dirname(__DIR__) . '/app/views/layout/head-icons.php'), 'favicon/'));

// --------------------------------------------------------------------
// Database tests (only with PSP_TEST_DB). They use their own table
// prefix "psptest_" and remove those tables afterwards.
// --------------------------------------------------------------------

$dsn = (string) getenv('PSP_TEST_DB');
if ($dsn !== '' && str_starts_with($dsn, 'mysql:')) {
    $parts = [];
    foreach (explode(';', substr($dsn, 6)) as $pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
        $parts[trim($key)] = $value;
    }
    $testConfig = [
        'app' => ['secret' => Crypto::newMasterSecret(), 'url' => 'https://pw.example.com'],
        'db'  => [
            'host'   => $parts['host'] ?? 'localhost',
            'port'   => (int) ($parts['port'] ?? 3306),
            'name'   => $parts['dbname'] ?? '',
            'user'   => $parts['user'] ?? '',
            'pass'   => $parts['pass'] ?? '',
            'prefix' => 'psptest_',
        ],
    ];
    Config::set($testConfig);

    // Calls the bookmark API (/api/g) in a separate PHP process, because
    // the controller ends the request with exit. Returns the JSON answer.
    $bookmarkApi = static function (string $key) use ($testConfig): array {
        $code = 'require ' . var_export(PSP_APP . '/bootstrap.php', true) . ';'
            . '\Psp\Config::set(json_decode((string) getenv("PSP_TEST_CONFIG"), true));'
            . '$_SERVER["HTTP_X_BOOKMARK_KEY"] = (string) getenv("PSP_TEST_KEY");'
            . '$_SERVER["REMOTE_ADDR"] = "192.0.2.10";'
            . '(new \Psp\Controller\BookmarkPageController())->generate();';
        $env = ['PSP_TEST_CONFIG' => (string) json_encode($testConfig), 'PSP_TEST_KEY' => $key, 'PATH' => (string) getenv('PATH')];
        $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($proc)) {
            return [];
        }
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $data = json_decode($out, true);
        return is_array($data) ? $data : ['raw' => $out . $err];
    };
    $db = \Psp\Database::get();
    $dropAll = static function () use ($db): void {
        $db->run('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->all("SHOW TABLES LIKE 'psptest\\_%'") as $row) {
            $db->run('DROP TABLE `' . str_replace('`', '', (string) array_values($row)[0]) . '`');
        }
        $db->run('SET FOREIGN_KEY_CHECKS = 1');
    };
    $dropAll();
    try {
        (new Migrator($db))->migrate();

        echo "History cleanup (database)\n";
        $History = \Psp\Repository\History::class;
        $now = gmdate('Y-m-d H:i:s');
        $makeUser = static function (string $email) use ($db, $now): array {
            $keys = sodium_crypto_box_keypair();
            $id = $db->insert('users', [
                'email' => $email, 'status' => 'active', 'public_key' => base64_encode(sodium_crypto_box_publickey($keys)),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            return ['secret' => sodium_crypto_box_secretkey($keys)] + $db->one('SELECT * FROM {users} WHERE id = ?', [$id]);
        };
        $alice = $makeUser('alice@example.com');
        $bob = $makeUser('bob@example.com');
        $aliceId = (int) $alice['id'];
        $bobId = (int) $bob['id'];
        $age = static function (int $batchId, int $days) use ($db): void {
            $db->run('UPDATE {history_batches} SET created_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - $days * 86400), $batchId]);
        };

        $a1 = $History::add($alice, 'web', ['a1']);
        $a2 = $History::add($alice, 'bookmark', ['a2', 'a2b', 'a2c'], 'Work');
        $a3 = $History::add($alice, 'bookmark', ['a3'], 'Work');
        $a4 = $History::add($alice, 'mail', ['a4']);
        $b1 = $History::add($bob, 'web', ['b1']);
        $age($a3, 40);
        $age($a4, 100);
        $db->run('UPDATE {history_items} SET used = 1 WHERE batch_id = ? AND position = 1', [$a2]);

        check('count: all entries of a user', $History::count($aliceId) === 4);
        check('count: a group counts as used when one password is used', $History::count($aliceId, '', 'used') === 1);
        check('count: filter by source and status', $History::count($aliceId, 'bookmark', 'unused') === 1);
        check('count: older than 30 days', $History::countOlderThan($aliceId, 30) === 2);

        check('selected: ids of other users are ignored', $History::deleteSelected($aliceId, [$b1]) === 0 && $History::count($bobId) === 1);
        check('selected: a group is deleted with all its passwords',
            $History::deleteSelected($aliceId, [$a2, 0, -5]) === 1
            && (int) $db->value('SELECT COUNT(*) FROM {history_items} WHERE batch_id = ?', [$a2]) === 0);
        check('filtered: deletes only matching entries', $History::deleteFiltered($aliceId, 'bookmark', '') === 1 && $History::count($aliceId) === 2);
        check('older: deletes only older entries', $History::deleteOlderThan($aliceId, 30) === 1 && $History::count($aliceId) === 1);
        check('older: 0 days deletes nothing', $History::deleteOlderThan($aliceId, 0) === 0);
        check('all: deletes only the own history', $History::deleteAll($aliceId) === 1 && $History::count($aliceId) === 0 && $History::count($bobId) === 1);

        echo "Mail commands (database)\n";
        \Psp\Settings::reset();
        \Psp\Settings::set('mail_commands', '1');
        \Psp\Settings::set('imap_host', 'imap.example.com');
        \Psp\Settings::set('imap_user', 'pw@example.com');
        \Psp\Settings::setSecret('imap_pass', 'secret');
        $db->update('users', ['lang' => 'de'], ['id' => $aliceId]);
        $alice = ['secret' => $alice['secret']] + $db->one('SELECT * FROM {users} WHERE id = ?', [$aliceId]);
        \Psp\Repository\Profiles::create($aliceId, 'Standard', Options::normalize(['length' => 18]), true);
        \Psp\Repository\Profiles::create($aliceId, 'Mein Profil', Options::normalize(['mode' => 'memorable', 'words' => 4, 'count' => 2]));

        $S = \Psp\Repository\MailSenders::class;
        [$senderId, $token] = $S::add($alice, 'Alice@Example.org');
        $raw = $db->one('SELECT * FROM {mail_senders} WHERE id = ?', [$senderId]);
        check('sender: address not stored readable', $raw['email'] === null && !str_contains(json_encode($raw), 'alice@')
            && $raw['email_hash'] === $S::hash('ALICE@example.org'));
        check('sender: the server key alone does not open it', \Psp\Crypto::decrypt((string) $raw['email_enc']) === null);
        check('sender: owner reads it with the private key', ($S::forUser($alice, $alice['secret'])[0]['email'] ?? '') === 'alice@example.org');
        check('sender: confirmation page reads it with the token only', ($S::findByToken($token)['email'] ?? '') === 'alice@example.org');
        check('sender: unconfirmed address is not accepted yet', $S::findConfirmed('alice@example.org') === null);
        check('sender: confirm with the link', $S::confirm($token) !== null
            && $S::findConfirmed('ALICE@example.org') !== null
            && $db->value('SELECT confirm_email_enc FROM {mail_senders} WHERE id = ?', [$senderId]) === null);
        check('sender: link works only once', $S::confirm($token) === null);
        check('sender: address belongs to one user only', $S::add($bob, 'alice@example.org') === 'taken');
        $legacyId = $db->insert('mail_senders', ['user_id' => $bobId, 'email' => 'bob@example.net', 'dkim' => 1,
            'confirmed_at' => $now, 'created_at' => $now]);
        (require PSP_APP . '/migrations/007_mail_senders_encrypted.php')($db);
        check('sender: migration 007 encrypts existing addresses', $db->value('SELECT email FROM {mail_senders} WHERE id = ?', [$legacyId]) === null
            && ($S::findConfirmed('bob@example.net')['id'] ?? 0) === $legacyId
            && ($S::forUser($bob, $bob['secret'])[0]['email'] ?? '') === 'bob@example.net');
        $db->run('DELETE FROM {mail_senders} WHERE id = ?', [$legacyId]);

        $box = new class implements \Psp\Mail\Mailbox {
            /** @var array<int, string> */
            public array $mails = [];
            public function connect(string $host, int $port, string $security = 'ssl'): void {}
            public function login(string $user, string $pass): void {}
            public function select(string $folder): array { return ['exists' => count($this->mails), 'uidvalidity' => 1, 'uidnext' => 1]; }
            public function allUids(): array { return array_keys($this->mails); }
            public function size(int $uid): ?int { return isset($this->mails[$uid]) ? strlen($this->mails[$uid]) : null; }
            public function fetchRaw(int $uid): ?string { return $this->mails[$uid] ?? null; }
            public function deleteMessage(int $uid): void { unset($this->mails[$uid]); }
            public function logout(): void {}
        };
        \Psp\Mail\SystemMailbox::$factory = static fn () => $box;
        $sent = [];
        \Psp\Mailer::$sink = static function (string $to, string $subject, string $text, string $html, array $headers) use (&$sent): bool {
            $sent[] = compact('to', 'subject', 'text', 'html', 'headers');
            return true;
        };
        $n = 0;
        $put = static function (string $from, string $subject, string $body, bool $sign = true, array $unsigned = []) use ($box, $dkimMail, &$n): void {
            $n++;
            $box->mails[$n] = $dkimMail([
                "From: $from", 'To: pw@example.com', "Subject: $subject",
                'Date: Sat, 28 Nov 2026 12:00:00 +0000', "Message-ID: <m$n@example.org>",
            ], $body, $sign, $unsigned);
        };
        $run = static function () use (&$sent): array {
            $sent = [];
            return \Psp\Mail\CommandProcessor::run() ?? [];
        };
        $historyMail = static fn (): int => (int) $db->value("SELECT COUNT(*) FROM {history_batches} WHERE user_id = ? AND source = 'mail'", [$aliceId]);

        $put('Alice <alice@example.org>', 'pw 20z gb zn', "Hallo\r\n");
        $put('Mallory <mallory@example.org>', 'pw', "x\r\n");
        $put('Alice <alice@example.org>', 'Hallo', "\r\n-- \r\npw Mein Profil\r\n");
        $result = $run();
        check('mail: two commands answered, unknown sender ignored', $result['answered'] === 2 && $result['ignored'] === 1, json_encode($result));
        check('mail: every mail is deleted from the mailbox', $box->mails === []);
        check('mail: answers go only to the confirmed address', array_unique(array_column($sent, 'to')) === ['alice@example.org']);
        $first = $sent[0]['text'] ?? '';
        check('mail: answer has one password of the right kind', preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Za-z\d]{20}$/m', $first) === 1, $first);
        check('mail: answer is marked as automatic and threaded', ($sent[0]['headers']['Auto-Submitted'] ?? '') === 'auto-replied'
            && ($sent[0]['headers']['In-Reply-To'] ?? '') === '<m1@example.org>' && isset($sent[0]['headers']['X-PSP-Loop']));
        check('mail: profile from the signature line (2 memorable passwords)', preg_match_all('/^[A-Za-z0-9]+(-[A-Za-z0-9]+){3}$/m', $sent[1]['text'] ?? '') === 2, $sent[1]['text'] ?? '');
        check('mail: passwords stored in the history (source mail)', $historyMail() === 2);
        check('mail: answer in the user\'s language', ($sent[0]['subject'] ?? '') === 'Dein Passwort');

        $put('Alice <alice@example.org>', 'pw 20z', "x\r\n", false);
        $run();
        $row = \Psp\Repository\MailSenders::findConfirmed('alice@example.org');
        check('mail: without DKIM signature no answer, reason shown to the owner', $sent === [] && ($row['last_rejected_reason'] ?? '') === 'dkim');
        \Psp\Repository\MailSenders::setDkim($aliceId, (int) $row['id'], false);
        $put('Alice <alice@example.org>', 'pw 20z', "x\r\n", false);
        $run();
        check('mail: DKIM check switched off for the address', count($sent) === 1);
        \Psp\Repository\MailSenders::setDkim($aliceId, (int) $row['id'], true);

        $put('Alice <alice@example.org>', 'pw 20z', "x\r\n", true, ['Auto-Submitted: auto-replied']);
        $put('Alice <alice@example.org>', 'pw 20z', "x\r\n", true, ['X-PSP-Loop: 1']);
        $put('Alice <alice@example.org>', 'Urlaub', "Ich bin nicht da.\r\n");
        $result = $run();
        check('mail: automatic mails, own answers and mails without command are ignored', $sent === [] && $result['ignored'] === 3);

        $put('Alice <alice@example.org>', 'pw-info', "\r\n");
        $put('Alice <alice@example.org>', 'pw 20z xyz', "\r\n");
        $run();
        check('mail: info mail lists the German shortcuts, not the own profiles', str_contains($sent[0]['text'] ?? '', '20z')
            && !str_contains($sent[0]['text'] ?? '', 'Mein Profil') && str_contains($sent[0]['text'] ?? '', 'bewusst nicht'));
        check('mail: unknown shortcut gets an explanation', str_contains($sent[1]['text'] ?? '', 'xyz') && str_contains($sent[1]['text'] ?? '', 'pw-info'));
        check('mail: info and errors create no history entries', $historyMail() === 3);

        \Psp\Repository\Users::lock($aliceId);
        $put('Alice <alice@example.org>', 'pw 20z', "\r\n");
        $put('Alice <alice@example.org>', 'pw-info', "\r\n");
        $result = $run();
        check('mail: a locked account gets no answer and no history entry', $sent === [] && $result['ignored'] === 2
            && $historyMail() === 3 && $box->mails === [], json_encode($result));
        \Psp\Repository\Users::unlock($aliceId);

        foreach (['limit_single_burst' => '1', 'limit_single_hour' => '1', 'limit_single_day' => '1'] as $k => $v) {
            \Psp\Settings::set($k, $v);
        }
        $db->run('DELETE FROM {usage_log}');
        $put('Alice <alice@example.org>', 'pw', "\r\n");
        $put('Alice <alice@example.org>', 'pw', "\r\n");
        $put('Alice <alice@example.org>', 'pw', "\r\n");
        $run();
        check('mail: limit reached: one notice, then silence', count($sent) === 2 && ($sent[1]['subject'] ?? '') === 'Limit erreicht' && $historyMail() === 4);

        foreach (['limit_single_burst' => '5', 'limit_single_hour' => '10', 'limit_single_day' => '30'] as $k => $v) {
            \Psp\Settings::set($k, $v);
        }
        $db->run('DELETE FROM {usage_log}');
        $put('Alice <alice@example.org>', 'pw uuid7 gb mp3x', "\r\n");
        $put('Alice <alice@example.org>', 'Hallo', "pw uuid\r\n");
        $put('Alice <alice@example.org>', 'pw-info', "\r\n");
        $run();
        $uuids = [];
        preg_match_all('/^[0-9A-Fa-f-]{36}$/m', $sent[0]['text'] ?? '', $uuids);
        check('mail: "pw uuid7 gb mp3x" answers 3 UUIDs v7 in capital letters', ($sent[0]['subject'] ?? '') === 'Deine 3 UUIDs'
            && count($uuids[0]) === 3 && array_filter($uuids[0], static fn (string $u): bool
                => !preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-7[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}$/', $u)) === []
            && str_contains($sent[0]['text'] ?? '', 'die UUIDs übernommen'), $sent[0]['text'] ?? '');
        check('mail: UUIDs on one line in a smaller font (HTML)', substr_count($sent[0]['html'] ?? '', 'font-size:14px;line-height:1.4;color:#111111;white-space:nowrap') === 3
            && !str_contains($sent[0]['html'] ?? '', 'font-size:20px'));
        check('mail: "pw uuid" = one UUID version 4 in lower case', ($sent[1]['subject'] ?? '') === 'Deine UUID'
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/m', $sent[1]['text'] ?? '') === 1);
        check('mail: UUIDs stored in the history; info mail explains uuid7', $historyMail() === 6
            && str_contains($sent[2]['text'] ?? '', 'uuid7') && str_contains($sent[2]['text'] ?? '', 'UUID Version 7'));
        // --- 1.2.0: F13 two From fields, F25 encoded display name, F12 reply limit
        $n++;
        $box->mails[$n] = $dkimMail(['From: Mallory <mallory@example.org>', 'To: pw@example.com', 'Subject: pw 20z',
            'Date: Sat, 28 Nov 2026 12:00:00 +0000', "Message-ID: <m$n@example.org>"], "x\r\n", true, ['From: Alice <alice@example.org>']);
        $run();
        check('F13 mail: a signed mail with a second From on top is not answered', $sent === [] && $box->mails === []);
        $aliceRow = \Psp\Repository\MailSenders::findConfirmed('alice@example.org');
        \Psp\Repository\MailSenders::setDkim($aliceId, (int) $aliceRow['id'], false);
        $put('=?utf-8?q?=3Calice=40example.org=3E?= <mallory@evil.example>', 'pw 20z', "x\r\n", false);
        $run();
        check('F25 mail: an encoded display name does not make a mail look like the confirmed address', $sent === []);
        \Psp\Repository\MailSenders::setDkim($aliceId, (int) $aliceRow['id'], true);
        $db->run('DELETE FROM {usage_log}');
        for ($i = 0; $i < 7; $i++) {
            $put('Alice <alice@example.org>', 'pw 20z callme+1-555-0100-now-urgent-text xyz2 xyz3 xyz4', "\r\n");
        }
        $run();
        check('F12 mail: answers without passwords are limited to ' . \Psp\Mail\CommandProcessor::REPLY_LIMIT . ' per hour', count($sent) === \Psp\Mail\CommandProcessor::REPLY_LIMIT);
        check('F12 mail: unknown words are echoed shortened only', !str_contains($sent[0]['text'] ?? '', 'urgent-text') && str_contains($sent[0]['text'] ?? '', '…'), $sent[0]['text'] ?? '');
        $db->run('DELETE FROM {usage_log}');
        \Psp\Mail\SystemMailbox::$factory = null;
        \Psp\Mailer::$sink = null;

        echo "Additional pages (database)\n";
        $Pages = \Psp\Repository\Pages::class;
        check('pages: imprint and privacy exist after the migration', $Pages::findKind('imprint') !== null && $Pages::findKind('privacy') !== null);
        check('pages: empty pages are not in the footer', $Pages::footerLinks('de') === [] && !$Pages::hasContent('imprint'));
        $imprint = $Pages::findKind('imprint');
        $Pages::save((int) $imprint['id'], ['en' => ['title' => '', 'body' => 'Jane Doe']], true);
        $imprint = $Pages::findKind('imprint');
        $text = $Pages::text($imprint, 'de');
        check('pages: missing language falls back to English', ($text['lang'] ?? '') === 'en' && ($text['title'] ?? '') === 'Imprint' && $Pages::hasContent('imprint'));
        check('pages: footer shows pages with text', array_column($Pages::footerLinks('de'), 'slug') === ['imprint']);
        check('pages: slug from a German title', $Pages::slugify(' Über uns & Kontakt! ') === 'ueber-uns-kontakt');
        $id = $Pages::create('Kontakt');
        check('pages: create, same address twice refused', is_int($id) && $Pages::create('kontakt') === 'taken' && $Pages::create('About') === 'taken' && $Pages::create('!!!') === 'slug');
        check('pages: fixed pages cannot be deleted, others can', !$Pages::delete((int) $imprint['id']) && $Pages::delete((int) $id));
        \Psp\Settings::set('pages_lang', 'fr');
        $imprint = $Pages::findKind('imprint');
        check('pages: without text in the main language the page counts as empty', $Pages::text($imprint, 'en') === null && !$Pages::hasContent('imprint'));
        $Pages::save((int) $imprint['id'], ['fr' => ['title' => 'Mentions légales', 'body' => 'Jeanne Dupont']], true);
        $imprint = $Pages::findKind('imprint');
        check('pages: visitors get their translation, else the main language', ($Pages::text($imprint, 'en')['lang'] ?? '') === 'en'
            && ($Pages::text($imprint, 'de')['title'] ?? '') === 'Mentions légales');
        check('pages: main language first when editing', array_key_first($Pages::editLanguages()) === 'fr');
        \Psp\Settings::set('pages_lang', 'en');

        echo "Installed app (database)\n";
        $Br = \Psp\Branding::class;
        $Pages::save((int) $Pages::findKind('imprint')['id'], ['en' => ['title' => '', 'body' => 'Jane Doe']], true);
        \Psp\Settings::set('public_generator', '1');
        $m = $Br::manifest();
        check('app: sign-in as start, the public generator as shortcut', $m['start_url'] === \Psp\Url::to('/')
            && count($m['shortcuts'] ?? []) === 1 && $m['shortcuts'][0]['url'] === \Psp\Url::to('/generate')
            && $m['shortcuts'][0]['name'] === \Psp\Lang::t('app.shortcut_generator', [], 'en') && count($m['shortcuts'][0]['icons']) === 2);
        \Psp\Settings::set('app_start', 'generator');
        $m = $Br::manifest();
        check('app: generator as start, the sign-in as shortcut', $m['start_url'] === \Psp\Url::to('/generate')
            && array_column($m['shortcuts'] ?? [], 'url') === [\Psp\Url::to('/')] && $m['id'] === \Psp\Url::to('/'));
        \Psp\Settings::set('public_generator', '0');
        $m = $Br::manifest();
        check('app: generator switched off, back to the sign-in without shortcut', $m['start_url'] === \Psp\Url::to('/') && !isset($m['shortcuts']));
        \Psp\Settings::set('public_generator', '1');
        \Psp\Settings::set('app_start', 'custom');
        \Psp\Settings::set('app_start_path', '/p/kontakt');
        $m = $Br::manifest();
        check('app: own address as start, both shortcuts', $m['start_url'] === \Psp\Url::to('/p/kontakt')
            && array_column($m['shortcuts'] ?? [], 'url') === [\Psp\Url::to('/'), \Psp\Url::to('/generate')]);
        \Psp\Settings::set('app_start_path', '/g#k=secret');
        check('app: an invalid stored path is never used', $Br::manifest()['start_url'] === \Psp\Url::to('/'));
        \Psp\Settings::set('brand_name', 'Example Ltd');
        \Psp\Settings::set('app_name', 'Passwords');
        $m = $Br::manifest();
        check('app: own app name only in the manifest, the installation keeps its name', $m['name'] === 'Passwords'
            && $m['short_name'] === 'Passwords' && $Br::name() === 'Example Ltd');
        \Psp\Settings::set('app_name', '');
        check('app: empty app name means the name of the installation', $Br::manifest()['name'] === 'Example Ltd');
        foreach (['brand_name' => '', 'app_start' => 'home', 'app_start_path' => '', 'public_generator' => '0'] as $k => $v) {
            \Psp\Settings::set($k, $v);
        }

        echo "Shared profiles (database)\n";
        $P = \Psp\Repository\Profiles::class;
        $carol = $makeUser('carol@example.com');
        $carolId = (int) $carol['id'];
        \Psp\Vault::unlock($carol, $carol['secret']); // carol is "logged in"
        $a = $P::create($carolId, 'Alltag', Options::defaults());
        $b = $P::create($carolId, 'Firma', Options::normalize(['length' => 24]));
        check('shared: share an own profile', $P::share($carolId, $b) === null && $P::find($aliceId, $b)['shared'] === 1);
        $sharedFlags = array_column($P::forUser($aliceId), 'shared');
        $sortedFlags = $sharedFlags;
        sort($sortedFlags);
        check('shared: other users see it after their own profiles', $sharedFlags === $sortedFlags
            && in_array($b, array_map('intval', array_column($P::forUser($aliceId), 'id')), true));
        check('shared: users cannot change or delete it as own', !$P::delete($aliceId, $b) && $P::share($aliceId, $b) !== null);
        $P::makeDefault($aliceId, $b);
        check('shared: may be a user\'s default', $P::defaultId($aliceId) === $b && $P::findDefault($aliceId)['options']['length'] === 24);
        $c = $P::create($carolId, 'Richtlinie', Options::defaults(), true);
        $P::share($carolId, $c);
        check('shared: sharing the own default keeps it as default, own fallback stays', $P::defaultId($carolId) === $c
            && (int) $db->value('SELECT COUNT(*) FROM {profiles} WHERE user_id = ? AND is_default = 1', [$carolId]) === 1);
        check('shared: name must be unique among shared profiles', $P::share($carolId, $P::create($carolId, 'Firma', Options::defaults())) === 'profiles.error_shared_taken');
        [$bm] = \Psp\Repository\Bookmarks::create($aliceId, 'Arbeit', $b, null, false);
        check('shared: delete for everyone', $P::deleteShared($b));
        check('shared: bookmark falls back, default pointer cleared (no leftovers)',
            (int) $db->value('SELECT profile_missing FROM {bookmarks} WHERE id = ?', [$bm]) === 1
            && $db->value('SELECT default_profile_id FROM {users} WHERE id = ?', [$aliceId]) === null
            && $P::defaultId($aliceId) > 0 && $P::find($aliceId, $P::defaultId($aliceId))['shared'] === 0);
        $P::makeDefault($aliceId, $c);
        check('shared: make private again: owner gets it back, others lose it', $P::unshare($carolId, $c) === null
            && $P::find($aliceId, $c) === null && $P::defaultId($carolId) === $c && $db->value('SELECT default_profile_id FROM {users} WHERE id = ?', [$aliceId]) === null);
        $P::share($carolId, $c);
        [, $copyName] = $P::copy($aliceId, $c) ?? [0, ''];
        [, $copyName2] = $P::copy($aliceId, $c) ?? [0, ''];
        check('shared: copy as own profile, names kept unique', $copyName === 'Richtlinie' && $copyName2 === 'Richtlinie (2)');
        $db->run('DELETE FROM {users} WHERE id = ?', [$carolId]);
        check('shared: stays when the admin who shared it is deleted', $P::find($aliceId, $c) !== null && $P::find($aliceId, $a) === null);

        echo "Account activation (database)\n";
        $probe = \Psp\Repository\Users::createInvited('probe@example.com', 'Probe', 'user', 'de');
        $recovery = \Psp\Repository\Users::activate($probe, 'Probe-Passwort-123!');
        $probeUser = \Psp\Repository\Users::find($probe);
        \Psp\Vault::unlock($probeUser, \Psp\Crypto::unwrapSecret('Probe-Passwort-123!', $probeUser));
        $system = $P::system();
        check('system profile: exists after the migrations', $system !== null && $system['shared'] === 1 && $system['system'] === 1);
        \Psp\Settings::set('pw_min_length', '16');
        \Psp\Settings::set('pw_require_upper', '1');
        \Psp\Settings::set('pw_require_digit', '1');
        check('password rules: settings for length and classes apply', $PP::minLength() === 16
            && $PP::check('mein fahrrad steht', 'mein fahrrad steht') === 'password.error_classes'
            && $PP::check('Mein Fahrrad steht 2x', 'Mein Fahrrad steht 2x') === null
            && str_contains($PP::describe('de'), 'Mindestens 16 Zeichen') && str_contains($PP::describe('de'), 'Großbuchstaben, Zahlen'));
        \Psp\Settings::set('pw_min_length', '8');
        check('password rules: never below 12', $PP::minLength() === 12);
        foreach (['pw_min_length' => '12', 'pw_require_upper' => '0', 'pw_require_digit' => '0'] as $k => $v) {
            \Psp\Settings::set($k, $v);
        }
        check('system profile: short name "sys" from the start (pw sys)', ($system['short'] ?? $system['short_name'] ?? '') === 'sys');
        $probeBatch = \Psp\Repository\History::add($probeUser, 'web', ['P-1', 'P-2', 'P-3', 'P-4', 'P-5'], null);
        $probeItems = array_map('intval', array_column($db->all('SELECT id FROM {history_items} WHERE batch_id = ? ORDER BY position', [$probeBatch]), 'id'));
        foreach ([0, 2, 4] as $n) {
            \Psp\Repository\History::setUsed($probe, $probeItems[$n], true);
        }
        check('history: "delete used" counts passwords, not groups', \Psp\Repository\History::countUsedItems($probe) === 3);
        check('history: "delete used" removes only the used passwords of a group', \Psp\Repository\History::deleteUsedItems($probe) === 3
            && array_map('intval', array_column($db->all('SELECT id FROM {history_items} WHERE batch_id = ? ORDER BY position', [$probeBatch]), 'id')) === [$probeItems[1], $probeItems[3]]
            && (int) $db->value('SELECT item_count FROM {history_batches} WHERE id = ?', [$probeBatch]) === 2);
        foreach ([1, 3] as $n) {
            \Psp\Repository\History::setUsed($probe, $probeItems[$n], true);
        }
        check('history: a group without passwords left is deleted', \Psp\Repository\History::deleteUsedItems($probe) === 2
            && (int) $db->value('SELECT COUNT(*) FROM {history_batches} WHERE id = ?', [$probeBatch]) === 0);
        check('activation: works, new accounts start with the system profile', $recovery !== '' && $P::countFor($probe) === 0
            && $P::defaultId($probe) === (int) $system['id'] && ($P::findByCommand($probe, (string) $system['name'])['id'] ?? 0) === (int) $system['id']);
        $S = \Psp\Repository\MailSenders::class;
        $probeSecret = \Psp\Crypto::unwrapSecret('Probe-Passwort-123!', $probeUser);
        $loginRow = $S::findConfirmed('probe@example.com');
        $probeSenders = $S::forUser($probeUser, $probeSecret);
        check('activation: login address is a confirmed sender right away', (int) ($loginRow['user_id'] ?? 0) === $probe
            && (int) $loginRow['dkim'] === 1 && $loginRow['confirm_hash'] === null && count($probeSenders) === 1
            && $probeSenders[0]['email'] === 'probe@example.com' && $probeSenders[0]['is_login'] === true);
        check('activation: login address as sender is sealed, not readable', $loginRow['email'] === null
            && !str_contains(json_encode($loginRow), 'probe@') && \Psp\Crypto::decrypt((string) $loginRow['email_enc']) === null);
        check('login sender: button reports it is already there', $S::addLogin($probeUser) === 'exists');
        $S::delete($probe, (int) $loginRow['id']);
        check('login sender: removed, it stays removed until the button adds it again', $S::findConfirmed('probe@example.com') === null
            && is_int($S::addLogin($probeUser)) && ($S::forUser($probeUser, $probeSecret)[0]['is_login'] ?? false) === true);
        $other = $makeUser('other-login@example.com');
        $S::delete($probe, (int) $S::findConfirmed('probe@example.com')['id']);
        [$claimId] = $S::add($other, 'probe@example.com');
        check('login sender: another account\'s unconfirmed claim gives way', is_int($S::addLogin($probeUser))
            && $db->value('SELECT COUNT(*) FROM {mail_senders} WHERE id = ?', [$claimId]) == 0
            && (int) ($S::findConfirmed('probe@example.com')['user_id'] ?? 0) === $probe);
        check('login sender: a confirmed address of another account is not taken over', $S::addLogin(['email' => 'probe@example.com'] + $other) === 'taken');
        // Someone confirmed an address as sender before an account with this
        // login address was invited: activation still works, nothing is taken over.
        [, $lateToken] = $S::add($other, 'late@example.com');
        $S::confirm($lateToken);
        $late = \Psp\Repository\Users::createInvited('late@example.com', 'Late', 'user', 'de');
        check('activation: works even if another account confirmed the login address', \Psp\Repository\Users::activate($late, 'Spaet-Passwort-123!') !== ''
            && (int) ($S::findConfirmed('late@example.com')['user_id'] ?? 0) === (int) $other['id'] && $S::countFor($late) === 0);
        $db->run('DELETE FROM {mail_senders} WHERE user_id IN (?, ?)', [$late, (int) $other['id']]);
        $db->run('DELETE FROM {users} WHERE id IN (?, ?)', [$late, (int) $other['id']]);
        check('system profile: cannot be deleted or made private', !$P::deleteShared((int) $system['id'])
            && $P::unshare($probe, (int) $system['id']) === 'profiles.error_system' && $P::system() !== null);
        check('system profile: sets the public generator options', $P::systemOptions() === $system['options']);
        $P::create($probeUser, 'Eigenes', Options::defaults());
        check('system profile: stays default when the first own profile is created', $P::defaultId($probe) === (int) $system['id']);
        [$probeBm, $probeKey] = \Psp\Repository\Bookmarks::create($probe, 'Probe-Link', null, null, false);
        check('activation: reset without recovery key works', \Psp\Repository\Users::resetWithNewKeys($probe, 'Neues-Passwort-456!') !== ''
            && $P::countFor($probe) === 1);
        $probeUser = \Psp\Repository\Users::find($probe);
        \Psp\Vault::reset();
        \Psp\Vault::unlock($probeUser, \Psp\Crypto::unwrapSecret('Neues-Passwort-456!', $probeUser));
        check('activation: after new keys profiles and bookmarks get readable numbered names', ($P::find($probe, (int) $P::forUser($probe)[0]['id'])['name'] ?? '') === 'Profil 1'
            && ($P::findByCommand($probe, 'profil 1')['id'] ?? 0) > 0 && (\Psp\Repository\Bookmarks::find($probe, $probeBm)['name'] ?? '') === 'Bookmark 1'
            && \Psp\Repository\Bookmarks::titleForKey(\Psp\Repository\Bookmarks::findByKey($probeKey), $probeKey) === 'Probe-Link');
        $probeSenders = $S::forUser($probeUser, \Psp\Crypto::unwrapSecret('Neues-Passwort-456!', $probeUser));
        check('activation: after new keys the login address is a sender again, readable with the new key', count($probeSenders) === 1
            && $probeSenders[0]['email'] === 'probe@example.com' && $probeSenders[0]['confirmed_at'] !== null);
        \Psp\Vault::unlock(null);

        echo "Private names (database)\n";
        $V = \Psp\Vault::class;
        $B = \Psp\Repository\Bookmarks::class;
        $dave = $makeUser('dave@example.com');
        $daveId = (int) $dave['id'];
        $V::unlock($dave, $dave['secret']);
        $p1 = $P::create($dave, 'Bank 20', Options::normalize(['length' => 20]), false, 'my20');
        $raw = $db->one('SELECT * FROM {profiles} WHERE id = ?', [$p1]);
        check('names: own profile name and short name not stored readable', !str_contains(json_encode($raw), 'Bank') && !str_contains(json_encode($raw), 'my20')
            && str_starts_with((string) $raw['name'], '#'));
        check('names: readable for the logged-in owner', ($P::find($daveId, $p1)['name'] ?? '') === 'Bank 20' && ($P::find($daveId, $p1)['short'] ?? '') === 'my20');
        $V::unlock(null);
        check('names: not readable without the owner\'s key (admin, cron)', ($P::find($daveId, $p1)['name'] ?? 'x') === '');
        check('names: mail command finds the profile by name or short name', ($P::findByCommand($daveId, 'BANK  20')['id'] ?? 0) === $p1
            && ($P::findByCommand($daveId, 'My20')['id'] ?? 0) === $p1 && $P::findByCommand($aliceId, 'my20') === null);
        check('names: short names that are shortcuts are refused', $P::shortError('20') !== null && $P::shortError('gb') !== null
            && $P::shortError('uc') !== null && $P::shortError('wort5') !== null && $P::shortError('my20') === null);
        check('names: short name format', $P::shortError('My20') === 'profiles.error_short_format' && $P::shortError('-x1') === 'profiles.error_short_format');
        check('names: name and short name share one namespace', $P::nameTaken($daveId, 'MY20') && $P::nameTaken($daveId, 'bank 20') && !$P::nameTaken($daveId, 'my21'));

        $V::unlock($dave, $dave['secret']);
        [$bmId, $bmKey] = $B::create($daveId, 'Online-Banking', $p1, null, false);
        $raw = $db->one('SELECT * FROM {bookmarks} WHERE id = ?', [$bmId]);
        check('names: bookmark name not stored readable', !str_contains(json_encode($raw), 'Banking') && !str_contains(json_encode($raw), $bmKey));
        check('names: bookmark list shows name and profile name to the owner', ($B::forUser($daveId)[0]['name'] ?? '') === 'Online-Banking'
            && ($B::forUser($daveId)[0]['profile_name'] ?? '') === 'Bank 20');
        $V::unlock(null);
        check('names: bookmark page reads the title with the key only', $B::titleForKey($B::findByKey($bmKey), $bmKey) === 'Online-Banking');
        $V::unlock($dave, $dave['secret']);
        $B::update($daveId, $bmId, 'Bank neu', $p1, null, false);
        check('names: renamed bookmark updates the page title', $B::titleForKey($B::findByKey($bmKey), $bmKey) === 'Bank neu');
        $oldKey = \Psp\Crypto::token(32);
        $legacy = $db->insert('bookmarks', ['user_id' => $daveId, 'name' => 'Alt', 'key_hash' => $B::hashKey($oldKey), 'created_at' => $now]);
        check('names: bookmark from before 0.8.1 is converted on first use', $B::titleForKey($B::findByKey($oldKey), $oldKey) === 'Alt'
            && $db->value('SELECT name FROM {bookmarks} WHERE id = ?', [$legacy]) === ''
            && $B::titleForKey($B::findByKey($oldKey), $oldKey) === 'Alt' && ($B::find($daveId, $legacy)['name'] ?? '') === 'Alt');

        $batch = \Psp\Repository\History::add($dave, 'mail', ['x1'], 'pw my20');
        check('names: history label not stored readable', $db->value('SELECT source_label FROM {history_batches} WHERE id = ?', [$batch]) === null
            && !str_contains((string) $db->value('SELECT label_enc FROM {history_batches} WHERE id = ?', [$batch]), 'my20'));
        check('names: history label readable for the owner', ($History::page($daveId, 1)['batches'][0]['source_label'] ?? '') === 'pw my20');

        $legacyProfile = $db->insert('profiles', ['user_id' => $daveId, 'name' => 'Alt-Profil', 'options' => Options::toJson(Options::defaults()),
            'created_at' => $now, 'updated_at' => $now]);
        $db->insert('devices', ['user_id' => $daveId, 'token_hash' => str_repeat('d', 64), 'label' => 'Firefox · Linux', 'created_at' => $now]);
        (require PSP_APP . '/migrations/008_private_names.php')($db);
        check('names: migration 008 encrypts existing profile names and device labels', ($P::find($daveId, $legacyProfile)['name'] ?? '') === 'Alt-Profil'
            && $db->value('SELECT name FROM {profiles} WHERE id = ?', [$legacyProfile]) !== 'Alt-Profil'
            && ($P::findByCommand($daveId, 'alt-profil')['id'] ?? 0) === $legacyProfile
            && (int) $db->value("SELECT COUNT(*) FROM {devices} WHERE label = 'Firefox · Linux'") === 0
            && (\Psp\Repository\Devices::forUser($daveId)[0]['label'] ?? '') === 'Firefox · Linux');
        check('names: addresses removed from log lines', \Psp\Mailer::scrub('550 <max@example.org> rejected') === '550 <[address]> rejected');
        $V::unlock(null);

        echo "Enterprise mode (database)\n";
        $E = \Psp\Repository\Enterprise::class;
        $U = \Psp\Repository\Users::class;
        $H = \Psp\Repository\History::class;
        $boss = $makeUser('boss@example.com');
        // The admin had turned the login code off before switching on.
        $db->update('users', ['role' => 'admin', 'twofa_enabled' => 0], ['id' => (int) $boss['id']]);
        check('enterprise: off by default, not possible while other accounts exist', !$E::enabled() && !$E::canEnable((int) $boss['id']));
        $refused = false;
        try {
            $E::enable($U::find((int) $boss['id']), $boss['secret']);
        } catch (\RuntimeException) {
            $refused = true;
        }
        check('enterprise: switching on an installation in use is refused', $refused && !$E::enabled());
        // An empty installation: only the admin is left.
        $db->run('DELETE FROM {users} WHERE id <> ?', [(int) $boss['id']]);
        check('enterprise: possible while the admin is the only account', $E::canEnable((int) $boss['id']));
        $companyRecovery = $E::enable($U::find((int) $boss['id']), $boss['secret']);
        $boss = ['secret' => $boss['secret']] + $U::find((int) $boss['id']);
        check('enterprise: switching on makes the admin a super admin with 2FA and a company key', $E::enabled()
            && $boss['role'] === 'superadmin' && (int) $boss['twofa_enabled'] === 1 && $E::companySecret($boss, $boss['secret']) !== null
            && $E::keyHolders() === 1 && $E::hasEscrow((int) $boss['id']));
        check('enterprise: the own login code setting is kept for later', $boss['twofa_before_super'] !== null && (int) $boss['twofa_before_super'] === 0);
        $activate = static function (string $email, string $role = 'user') use ($U): array {
            $id = $U::createInvited($email, ucfirst(strstr($email, '@', true)), $role, 'de');
            $U::activate($id, 'Ein-Passwort-123!');
            $user = $U::find($id);
            return ['secret' => \Psp\Crypto::unwrapSecret('Ein-Passwort-123!', $user)] + $user;
        };
        $erin = $activate('erin@example.com');
        check('enterprise: new accounts are covered on activation', $E::hasEscrow((int) $erin['id'])
            && !str_contains((string) $db->value('SELECT secret_enc FROM {key_escrow} WHERE user_id = ?', [(int) $erin['id']]), $erin['secret']));
        check('enterprise: switching on again is refused once others joined', !$E::canEnable((int) $boss['id']));
        $erinBatch = $H::add($erin, 'web', ['Erin-Geheim-1'], null);
        check('enterprise: a reason is required', $E::request($boss, $erin, '  ') === 'enterprise.error_reason');
        $accessId = $E::request($boss, $erin, 'Kontrolle laut Richtlinie');
        $opened = $E::open($boss, $boss['secret'], (int) $accessId);
        $revealed = is_array($opened) ? ($H::revealBatch($opened['user'], $opened['secret'], $erinBatch)[0]['password'] ?? '') : '';
        check('enterprise: a super admin opens the user\'s entries', $revealed === 'Erin-Geheim-1' && $opened['first'] === true
            && $E::access((int) $accessId)['expires_at'] !== null);
        check('enterprise: the access is in the user\'s log', count($E::accessFor((int) $erin['id'])) === 1
            && $E::state($E::accessFor((int) $erin['id'])[0]) === 'open');
        $db->update('enterprise_access', ['expires_at' => '2000-01-01 00:00:00'], ['id' => (int) $accessId]);
        check('enterprise: the access ends after the time window', $E::open($boss, $boss['secret'], (int) $accessId) === 'enterprise.error_expired');
        $erin2 = $activate('erin2@example.com');
        check('enterprise: other users cannot open anything', $E::open($erin2, $erin2['secret'], (int) $accessId) === 'enterprise.error_request'
            && $E::companySecret($erin2, $erin2['secret']) === null);

        // 0.10.0: rescue of a history after a reset without recovery key
        $rita = $activate('rita@example.com');
        $ritaBatch = $H::add($rita, 'web', ['Rita-Alt-1', 'Rita-Alt-2'], 'Altes Label');
        $ritaItem = (int) $db->value('SELECT id FROM {history_items} WHERE batch_id = ? ORDER BY position LIMIT 1', [$ritaBatch]);
        $H::setNote($rita, $ritaItem, 'Alte Notiz');
        $U::resetWithNewKeys((int) $rita['id'], 'Rita-Neu-123456!');
        $ritaNew = $U::find((int) $rita['id']);
        $ritaNew = ['secret' => \Psp\Crypto::unwrapSecret('Rita-Neu-123456!', $ritaNew)] + $ritaNew;
        check('rescue: a reset without recovery key sets the history aside instead of deleting it', $U::pendingRescue((int) $rita['id']) === 1
            && $H::page((int) $rita['id'], 1)['total'] === 0 && $ritaNew['rescue_escrow'] !== null && $H::revealBatch($ritaNew, $ritaNew['secret'], $ritaBatch) === null);
        check('rescue: listed for super admins', in_array((int) $rita['id'], array_map('intval', array_column($E::rescues(), 'id')), true));
        check('rescue: reason required, not for oneself', $E::rescue($boss, $boss['secret'], (int) $rita['id'], ' ') === 'enterprise.error_reason'
            && $E::rescue($ritaNew, $ritaNew['secret'], (int) $rita['id'], 'x') === 'enterprise.error_rescue_self');
        check('rescue: other users have no company key', $E::rescue($erin2, $erin2['secret'], (int) $rita['id'], 'x') === 'enterprise.error_no_key');
        $rescued = $E::rescue($boss, $boss['secret'], (int) $rita['id'], 'Nutzerin hat angerufen');
        $back = $H::revealBatch($U::find((int) $rita['id']), $ritaNew['secret'], $ritaBatch) ?? [];
        check('rescue: entries, notes and label open with the new key', $rescued === 1 && ($back[0]['password'] ?? '') === 'Rita-Alt-1'
            && ($back[0]['note'] ?? '') === 'Alte Notiz' && ($back[1]['password'] ?? '') === 'Rita-Alt-2'
            && \Psp\Crypto::open((string) $db->value('SELECT label_enc FROM {history_batches} WHERE id = ?', [$ritaBatch]), $ritaNew['secret'], (string) $ritaNew['public_key']) === 'Altes Label');
        check('rescue: done, logged, nothing left to rescue', $U::pendingRescue((int) $rita['id']) === 0 && $U::find((int) $rita['id'])['rescue_escrow'] === null
            && $E::events()[0]['type'] === 'history_rescued' && str_contains((string) $E::events()[0]['detail'], 'Nutzerin hat angerufen')
            && $E::rescue($boss, $boss['secret'], (int) $rita['id'], 'x') === 'enterprise.error_rescue');
        $U::resetWithNewKeys((int) $rita['id'], 'Rita-Neuer-123456!');
        check('rescue: the user can discard the entries set aside', $E::discardRescue((int) $rita['id']) === 1 && $U::pendingRescue((int) $rita['id']) === 0
            && (int) $db->value('SELECT COUNT(*) FROM {history_batches} WHERE user_id = ?', [(int) $rita['id']]) === 0);
        $ritaNow = $U::find((int) $rita['id']);
        $H::add(['secret' => ''] + $ritaNow, 'web', ['Rita-3'], null);
        $U::resetWithNewKeys((int) $rita['id'], 'Rita-Letzt-123456!');
        check('rescue: kept until enterprise mode is switched off', $U::pendingRescue((int) $rita['id']) === 1);
        check('own data: no self-deletion in enterprise mode', \Psp\Controller\AccountController::selfDeleteBlocker($U::find((int) $rita['id'])) === 'account.delete_blocked_enterprise');
        $export = json_encode(\Psp\Repository\DataExport::build((int) $rita['id']), JSON_UNESCAPED_UNICODE);
        $ritaRow = $U::find((int) $rita['id']);
        check('own data: the export lists readable data and counts encrypted data, never secrets', str_contains($export, 'rita@example.com')
            && str_contains($export, 'encrypted_not_listed') && !str_contains($export, 'Rita-3') && !str_contains($export, 'Rita-Alt-1')
            && !str_contains($export, (string) $ritaRow['password_hash']) && !str_contains($export, (string) $ritaRow['secret_enc'])
            && !str_contains($export, (string) $ritaRow['public_key']));

        $carla = $activate('carla@example.com', 'admin');
        check('enterprise: four-eyes needs two super admins', $E::setFourEyes($boss, true) === 'enterprise.error_four_eyes');
        check('enterprise: appoint a second super admin', $E::addSuperadmin($boss, $boss['secret'], $U::find((int) $carla['id'])) === null
            && $E::keyHolders() === 2 && $E::companySecret($U::find((int) $carla['id']), $carla['secret']) !== null);
        check('enterprise: four-eyes on', $E::setFourEyes($boss, true) === null && $E::fourEyes());
        $req = $E::request($boss, $erin, 'Abwesenheit');
        check('enterprise: with four-eyes a request waits', $E::access((int) $req)['status'] === 'pending'
            && $E::open($boss, $boss['secret'], (int) $req) === 'enterprise.error_request'
            && $E::decide($boss, (int) $req, true) === 'enterprise.error_own_request');
        check('enterprise: a second super admin approves', $E::decide($U::find((int) $carla['id']), (int) $req, true) === null
            && is_array($E::open($boss, $boss['secret'], (int) $req)));
        check('enterprise: a super admin may give up the role while another key holder stays', $E::removeBlocker($boss, $U::find((int) $boss['id'])) === null);
        $E::setFourEyes($boss, false);
        $db->update('users', ['twofa_before_super' => 0], ['id' => (int) $carla['id']]); // as if carla had it off before
        check('enterprise: a removed super admin gets the own login code setting back', $E::removeSuperadmin($boss, $U::find((int) $carla['id'])) === null
            && $U::find((int) $carla['id'])['role'] === 'admin' && (int) $U::find((int) $carla['id'])['twofa_enabled'] === 0
            && $U::find((int) $carla['id'])['twofa_before_super'] === null);

        $db->update('users', ['role' => 'admin'], ['id' => (int) $erin2['id']]);
        check('enterprise: wrong company recovery key is refused', !$E::recover($U::find((int) $erin2['id']), 'AAAA-BBBB-CCCC-DDDD-EEEE-FFFF-GGGG-HHHH'));
        check('enterprise: the company recovery key makes an admin super admin', $E::recover($U::find((int) $erin2['id']), $companyRecovery)
            && $E::companySecret($U::find((int) $erin2['id']), $erin2['secret']) !== null);
        $E::recover($U::find((int) $erin2['id']), $companyRecovery);
        check('enterprise: recovering again keeps the setting from before the first appointment', (int) $U::find((int) $erin2['id'])['twofa_before_super'] === 1);

        $D = \Psp\Controller\AdminUserController::class;
        $carlaNow = $U::find((int) $carla['id']); // admin again
        check('enterprise: an admin cannot delete accounts', $D::deleteBlocker($carlaNow, $U::find((int) $erin['id'])) === 'admin.users.error_enterprise_delete'
            && $D::deleteBlocker($carlaNow, $U::find((int) $erin2['id'])) === 'admin.users.error_superadmin_delete');
        check('enterprise: a super admin can delete accounts, not their own', $D::deleteBlocker($U::find((int) $boss['id']), $U::find((int) $erin['id'])) === null
            && $D::deleteBlocker($U::find((int) $boss['id']), $U::find((int) $erin2['id'])) === null
            && $D::deleteBlocker($U::find((int) $boss['id']), $U::find((int) $boss['id'])) === 'admin.users.error_self_delete');
        $E::disable($boss);
        check('enterprise: after switching off admins delete accounts again', $D::deleteBlocker($carlaNow, $U::find((int) $erin['id'])) === null);
        check('enterprise: switching off deletes every company key and escrow copy, the log stays', !$E::enabled()
            && (int) $db->value('SELECT COUNT(*) FROM {enterprise_keys}') === 0
            && (int) $db->value('SELECT COUNT(*) FROM {key_escrow}') === 0
            && (int) $db->value("SELECT COUNT(*) FROM {users} WHERE role = 'superadmin'") === 0
            && count($E::accessLog()) === 2 && count($E::events()) >= 5);
        check('rescue: switching off deletes entries set aside, their key copy is gone', (int) $db->value('SELECT COUNT(*) FROM {history_batches} WHERE pending_rescue = 1') === 0
            && (int) $db->value('SELECT COUNT(*) FROM {users} WHERE rescue_escrow IS NOT NULL') === 0);
        check('own data: self-deletion allowed again without enterprise mode',
            \Psp\Controller\AccountController::selfDeleteBlocker($U::find((int) $rita['id'])) === null);
        check('enterprise: switching off gives every former super admin the own login code setting back',
            (int) $U::find((int) $boss['id'])['twofa_enabled'] === 0 && (int) $U::find((int) $erin2['id'])['twofa_enabled'] === 1
            && (int) $db->value('SELECT COUNT(*) FROM {users} WHERE twofa_before_super IS NOT NULL') === 0
            && !\Psp\Auth::needsSecondFactor($U::find((int) $boss['id'])));
        check('enterprise: after switching off nothing opens and it cannot be switched on again', $E::open($boss, $boss['secret'], (int) $req) === 'enterprise.error_request'
            && $E::companySecret($boss, $boss['secret']) === null && !$E::canEnable((int) $boss['id']));

        // --- 0.10.0: lock, password change on request, admin log, sign-in events
        $L = \Psp\Repository\LoginEvents::class;
        $A = \Psp\Repository\AdminLog::class;
        $lockMe = $makeUser('lockme@example.com');
        $lid = (int) $lockMe['id'];
        $sv = (int) $lockMe['session_version'];
        $U::lock($lid);
        $locked = $U::find($lid);
        check('lock: account locked, open sessions end', $locked['status'] === 'locked' && $locked['locked_at'] !== null
            && (int) $locked['session_version'] === $sv + 1);
        check('lock: locked admins do not count as the remaining admin', (function () use ($db, $U, $lid): bool {
            $before = $U::countAdmins();
            $db->run("UPDATE {users} SET role = 'admin' WHERE id = ?", [$lid]);
            $after = $U::countAdmins();
            $db->run("UPDATE {users} SET role = 'user' WHERE id = ?", [$lid]);
            return $after === $before;
        })());
        $U::unlock($lid);
        check('lock: unlock makes it active again', $U::find($lid)['status'] === 'active' && $U::find($lid)['locked_at'] === null);
        $admin1 = $makeUser('lockadmin@example.com');
        $db->run("UPDATE {users} SET role = 'admin' WHERE id = ?", [(int) $admin1['id']]);
        $admin1 = $U::find((int) $admin1['id']);
        check('lock: an admin can lock a user, not themselves', $D::lockBlocker($admin1, $U::find($lid)) === null
            && $D::lockBlocker($admin1, $admin1) === 'admin.users.error_self_lock');
        $U::lock($lid);
        check('lock: a locked account cannot be locked again', $D::lockBlocker($admin1, $U::find($lid)) === 'admin.users.error_not_active');
        $U::unlock($lid);
        [, $lockKey] = \Psp\Repository\Bookmarks::create($lid, 'Lock test', null, null, false);
        $bookmarkHistory = static fn (): int => (int) $db->value("SELECT COUNT(*) FROM {history_batches} WHERE user_id = ? AND source = 'bookmark'", [$lid]);
        $U::lock($lid);
        $answer = $bookmarkApi($lockKey);
        check('lock: a bookmark of a locked account gives no passwords', ($answer['error'] ?? '') === 'invalid'
            && !isset($answer['passwords']) && $bookmarkHistory() === 0, json_encode($answer));
        $U::unlock($lid);
        $answer = $bookmarkApi($lockKey);
        check('lock: after unlocking the same bookmark works again', ($answer['ok'] ?? false) === true
            && count($answer['passwords'] ?? []) >= 1 && $bookmarkHistory() === 1, json_encode($answer));

        $U::requirePasswordChange($lid);
        check('password change: flag set', (int) $U::find($lid)['must_change_password'] === 1);
        $db->update('users', \Psp\Crypto::wrapSecret($lockMe['secret'], 'Altes-Passwort-123!') + ['password_hash' => \Psp\Crypto::hashPassword('Altes-Passwort-123!')], ['id' => $lid]);
        $U::changePassword($lid, $lockMe['secret'], 'Neues-Passwort-123!');
        $changed = $U::find($lid);
        check('password change: done clears the flag, records the date, key stays', (int) $changed['must_change_password'] === 0
            && $changed['password_changed_at'] !== null && \Psp\Crypto::unwrapSecret('Neues-Passwort-123!', $changed) === $lockMe['secret']);

        $from = gmdate('Y-m-d H:i:s', time() - 60);
        $to = gmdate('Y-m-d H:i:s', time() + 60);
        $A::add($admin1, 'user_locked', $U::find($lid));
        $log = $A::between($from, $to);
        check('admin log: entry with copies of actor and target', count($log) >= 1 && $log[0]['action'] === 'user_locked'
            && str_contains((string) $log[0]['actor_label'], 'lockadmin@') && str_contains((string) $log[0]['target_label'], 'lockme@'));
        $L::add($lid, $L::SUCCESS);
        $L::add(null, $L::FAILED);
        $L::add($lid, $L::FAILED);
        $counts = $L::counts($from, $to);
        check('sign-in events: counted per kind, unknown address without account', ($counts['success'] ?? 0) >= 1 && ($counts['failed'] ?? 0) >= 2
            && (int) $db->value('SELECT COUNT(*) FROM {login_events} WHERE user_id IS NULL') >= 1);
        $db->run('UPDATE {login_events} SET created_at = ? WHERE user_id IS NULL', [gmdate('Y-m-d H:i:s', time() - 400 * 86400)]);
        check('sign-in events: older than a year are purged', $L::purge() >= 1 && (int) $db->value('SELECT COUNT(*) FROM {login_events} WHERE user_id IS NULL') === 0);
        check('sign-in events: no address or IP stored', !array_intersect(array_column($db->all('SHOW COLUMNS FROM {login_events}'), 'Field'), ['email', 'ip', 'ip_hash']));

        // --- 0.10.0: audit report
        $R = \Psp\Repository\AuditReport::class;
        \Psp\Settings::setSecret('smtp_pass', 'Geheimes-SMTP-123');
        $day = gmdate('Y-m-d');
        $report = $R::build($day, $day, $admin1);
        $csv = $R::csv($report);
        check('audit report: lists every account with role, 2FA and password date', count($report['users']) === (int) $db->value('SELECT COUNT(*) FROM {users}')
            && isset($report['users'][0]['role'], $report['users'][0]['twofa'], $report['users'][0]['password_changed_at']));
        check('audit report: admin log and sign-in events of the period are included', str_contains($csv, 'admin_log;') && str_contains($csv, 'login_count;'));
        check('audit report: no passwords, secrets or hashes', !str_contains($csv, 'Geheimes-SMTP-123') && !str_contains($csv, '$argon2')
            && !str_contains($csv, (string) $db->value("SELECT value FROM {settings} WHERE name = 'smtp_pass'")));
        $file = $R::file($csv);
        $lines = explode("\r\n", rtrim(substr($file, 3), "\r\n"));
        $last = array_pop($lines);
        check('audit report: the file ends with the SHA-256 of its content', $last === 'checksum;;;sha256;' . hash('sha256', implode("\r\n", $lines) . "\r\n"));
        $later = $R::build($day, $day, $admin1, $report['created_at']);
        $A::add($admin1, 'audit_report_csv');
        check('audit report: the same moment gives the same content', $R::csv($later) === $csv);
        check('audit report: formulas are neutralised for spreadsheets', (function () use ($R): bool {
            $m = new \ReflectionMethod($R, 'cell');
            return $m->invoke(null, '=HYPERLINK("x")') === "\"'=HYPERLINK(\"\"x\"\")\"" && $m->invoke(null, '-5') === '-5';
        })());

        echo "Security fixes 1.2.0 (database)\n";
        $E = \Psp\Repository\Enterprise::class;
        $U = \Psp\Repository\Users::class;
        $fxSent = [];
        \Psp\Mailer::$sink = static function (string $to, string $subject) use (&$fxSent): bool {
            $fxSent[] = [$to, $subject];
            return true;
        };
        $fx = $makeUser('fx-admin@example.com');
        $db->update('users', ['role' => 'admin', 'name' => 'Fx'], ['id' => (int) $fx['id']]);
        $fx = ['secret' => $fx['secret']] + $U::find((int) $fx['id']);
        if ($E::enabled()) {
            $E::disable($fx);
        }
        $db->run('DELETE FROM {users} WHERE id <> ?', [(int) $fx['id']]);
        $companyKey = $E::enable($U::find((int) $fx['id']), $fx['secret']);
        $fx = ['secret' => $fx['secret']] + $U::find((int) $fx['id']);
        $mk = static function (string $email, string $role) use ($U): array {
            $id = $U::createInvited($email, ucfirst(strstr($email, '@', true)), $role, 'en');
            $U::activate($id, 'Ein-Passwort-123!');
            $user = $U::find($id);
            return ['secret' => \Psp\Crypto::unwrapSecret('Ein-Passwort-123!', $user)] + $user;
        };
        $fb = $mk('fx-b@example.com', 'admin');
        $E::addSuperadmin($fx, $fx['secret'], $U::find((int) $fb['id']));
        $fb = ['secret' => $fb['secret']] + $U::find((int) $fb['id']);
        $fc = $mk('fx-c@example.com', 'admin');

        $aboutOut = \Psp\View::render('pages/about', ['sourceUrl' => '']);
        $asUser($U::find((int) $fx['id']));
        $aboutIn = \Psp\View::render('pages/about', ['sourceUrl' => '']);
        $asUser(null);
        check('F32 version: About shows the version and library versions only to signed-in users',
            !str_contains($aboutOut, PSP_VERSION) && !str_contains($aboutOut, 'PHPMailer 7.')
            && str_contains($aboutOut, 'PHPMailer') && str_contains($aboutIn, 'Password Swordfish Project ' . PSP_VERSION)
            && str_contains($aboutIn, 'PHPMailer 7.'));

        $D = \Psp\Controller\AdminUserController::class;
        check('F04 roles: a normal admin may not unlock a super admin or ask them for a new password', !$D::mayManageSuperadmin($fc, $fb)
            && $D::mayManageSuperadmin($fx, $fb) && $D::mayManageSuperadmin($fc, $mk('fx-u@example.com', 'user')));

        check('F03 four-eyes: on with two key holders', $E::setFourEyes($fx, true) === null && $E::actionsNeedApproval());
        $act = $E::requestAction($fx, $E::ACTION_FOUR_EYES_OFF);
        check('F03 four-eyes: switching off waits for a second super admin', $E::fourEyes() && count($E::pendingActions()) === 1
            && $E::decideAction($fx, $act, true) === 'enterprise.error_own_request'
            && $E::decideAction($fc, $act, true) === 'enterprise.error_no_key' && $E::fourEyes());
        check('F03 four-eyes: the second super admin confirms, then it happens', $E::decideAction($fb, $act, true) === null && !$E::fourEyes()
            && $E::action($act)['status'] === 'done');
        $E::setFourEyes($fx, true);
        check('F03 four-eyes: with a wrong company recovery key nothing happens', $E::executeWithRecoveryKey($fx, $E::ACTION_FOUR_EYES_OFF, null, 'AAAA-BBBB') === 'enterprise.error_recovery'
            && $E::fourEyes());
        check('F03 four-eyes: the company recovery key confirms instead of a second super admin', $E::executeWithRecoveryKey($fx, $E::ACTION_FOUR_EYES_OFF, null, $companyKey) === null
            && !$E::fourEyes() && (string) $db->value("SELECT type FROM {enterprise_events} ORDER BY id DESC LIMIT 1") === 'action_recovery_key');
        $old = $E::requestAction($fx, $E::ACTION_DISABLE);
        $db->update('enterprise_actions', ['created_at' => gmdate('Y-m-d H:i:s', time() - 73 * 3600)], ['id' => $old]);
        check('F03 four-eyes: a request expires after 72 hours', $E::pendingActions() === [] && $E::action($old)['status'] === 'expired');
        // A super admin whose password was reset without recovery key (e.g. by someone who took over the account) has no usable key.
        $U::resetWithNewKeys((int) $fb['id'], 'Neues-Passwort-456!');
        $fbNow = $U::find((int) $fb['id']);
        check('F03 keys: a reset with new keys removes the unusable copy of the company key', !$E::hasKey((int) $fb['id']) && $E::keyHolders() === 1);
        check('F03 keys: without a key no one else can be removed, and the last key holder stays', $E::removeBlocker($fbNow, $U::find((int) $fx['id'])) === 'enterprise.error_no_key'
            && $E::removeBlocker($fx, $U::find((int) $fx['id'])) === 'enterprise.error_last_key');
        check('F03 keys: without a key the mode cannot be switched off', $E::execute($fbNow, ['type' => $E::ACTION_DISABLE, 'target_id' => null]) === 'enterprise.error_no_key' && $E::enabled());
        check('F03 keys: a super admin without key can give up the role', $E::removeBlocker($fbNow, $fbNow) === null && $E::removeSuperadmin($fbNow, $fbNow) === null
            && $U::find((int) $fb['id'])['role'] === 'admin');
        check('F03 delete: with four-eyes a super admin is not deleted directly', (function () use ($E, $D, $fx, $mk, $U): bool {
            $s2 = $mk('fx-s2@example.com', 'admin');
            $E::addSuperadmin($fx, $fx['secret'], $U::find((int) $s2['id']));
            $E::setFourEyes($fx, true);
            $blocked = $D::deleteBlocker($fx, $U::find((int) $s2['id'])) === 'admin.users.error_superadmin_delete_four_eyes';
            $E::setFourEyes($fx, false);
            return $blocked && $D::deleteBlocker($fx, $U::find((int) $s2['id'])) === null;
        })());

        $fu = $mk('fx-user@example.com', 'user');
        $acc = (int) $E::request($fx, $fu, 'Test');
        $db->update('enterprise_access', ['decided_at' => gmdate('Y-m-d H:i:s', time() - 73 * 3600)], ['id' => $acc]);
        check('F20 approval: unused for 72 hours it expires', $E::open($fx, $fx['secret'], $acc) === 'enterprise.error_approval_expired'
            && $E::state($E::access($acc)) === 'expired');

        $R = \Psp\Security\Retention::class;
        \Psp\Settings::set('retention_days', '0');
        $fxSent = [];
        check('F05 retention: in enterprise mode only super admins change it', !$R::mayChange($fc) && $R::mayChange($fx));
        check('F05 retention: a shorter period waits 7 days and all admins are told', $R::change($fx, 30) === 'pending'
            && \Psp\Settings::int('retention_days') === 0 && \Psp\Settings::get('retention_pending') === '30'
            && count($fxSent) === (int) $db->value("SELECT COUNT(*) FROM {users} WHERE status = 'active' AND role IN ('admin', 'superadmin')"));
        check('F05 retention: choosing the old value again cancels it', $R::change($fx, 0) === 'applied' && \Psp\Settings::get('retention_pending') === '');
        $R::change($fx, 365);
        $R::applyDue();
        $notYet = \Psp\Settings::int('retention_days') === 0;
        \Psp\Settings::set('retention_pending_at', gmdate('Y-m-d H:i:s', time() - 60));
        $R::applyDue();
        check('F05 retention: the cron job applies it only when the date has come', $notYet && \Psp\Settings::int('retention_days') === 365);
        check('F05 retention: a longer period applies at once', $R::change($fx, 0) === 'applied' && \Psp\Settings::int('retention_days') === 0);

        $anna = $mk('anna@example.com', 'user');
        $hanna = $mk('hanna@example.com', 'user');
        \Psp\Repository\AdminLog::add($fx, 'user_invited', $U::find((int) $hanna['id']));
        $db->insert('admin_log', ['action' => 'role_changed', 'actor_label' => 'Fx', 'target_label' => 'Hanna (hanna@example.com)', 'detail' => 'old entry', 'created_at' => gmdate('Y-m-d H:i:s')]);
        \Psp\Repository\AdminLog::add($fx, 'reset_sent', $U::find((int) $anna['id']));
        $annaLog = \Psp\Repository\DataExport::build((int) $anna['id'])['admin_log_about_you'] ?? null;
        $hannaLog = \Psp\Repository\DataExport::build((int) $hanna['id'])['admin_log_about_you'] ?? null;
        check('F11 export: "anna@" does not get the entries about "hanna@"', is_array($annaLog) && count($annaLog) === 1 && $annaLog[0]['action'] === 'reset_sent');
        check('F11 export: own entries are found by id and old ones by the exact address', is_array($hannaLog) && count($hannaLog) === 2);

        $AC = \Psp\Controller\AuthController::class;
        $L = \Psp\Repository\LoginEvents::class;
        $db->update('users', ['password_changed_at' => gmdate('Y-m-d H:i:s', time() - 7200)], ['id' => (int) $anna['id']]);
        $annaNow = $U::find((int) $anna['id']);
        for ($i = 0; $i < $AC::CODE_BLOCK_AFTER; $i++) {
            $L::add((int) $anna['id'], $L::CODE_FAILED);
        }
        check('F08 codes: wrong codes are counted per day', $AC::codeFailures($annaNow) === $AC::CODE_BLOCK_AFTER && !$AC::codeBlocked($annaNow));
        $L::add((int) $anna['id'], $L::CODE_BLOCKED);
        check('F08 codes: after the block the code login stays blocked', $AC::codeBlocked($annaNow));
        $db->update('users', ['password_changed_at' => gmdate('Y-m-d H:i:s', time() + 1)], ['id' => (int) $anna['id']]);
        check('F08 codes: a new password ends the block', !$AC::codeBlocked($U::find((int) $anna['id'])) && $AC::codeFailures($U::find((int) $anna['id'])) === 0);

        \Psp\Security\RateLimiter::hit('fx-test');
        $db->run('UPDATE {attempts} SET created_at = ?', [gmdate('Y-m-d H:i:s', time() - 7200)]);
        \Psp\Security\RateLimiter::hit('fx-test');
        check('F23 attempts: kept only as long as the longest limit window (1 hour)', \Psp\Security\RateLimiter::purge() >= 1
            && (int) $db->value('SELECT COUNT(*) FROM {attempts}') === 1);

        $legacyBm = $db->insert('bookmarks', ['user_id' => (int) $anna['id'], 'name' => 'Old readable name', 'key_hash' => str_repeat('c', 64), 'created_at' => gmdate('Y-m-d H:i:s')]);
        \Psp\Repository\Bookmarks::update((int) $anna['id'], $legacyBm, 'New secret name', null, null, false);
        $bmRow = $db->one('SELECT * FROM {bookmarks} WHERE id = ?', [$legacyBm]);
        check('F24 bookmarks: renaming an old bookmark writes no readable name', $bmRow['name'] === ''
            && \Psp\Crypto::open((string) $bmRow['name_enc'], $anna['secret'], (string) $annaNow['public_key']) === 'New secret name');

        $H = \Psp\Repository\History::class;
        $H::add($anna, 'web', ['a', 'b', 'c']);
        $big = $H::page((int) $anna['id'], PHP_INT_MAX);
        check('F28 history: a huge page number shows the last page instead of an error', count($big['batches']) === 1);
        check('F29 history: passwords stored from the generator page are counted per day', $H::webCountSince((int) $anna['id'], 86400) === 3
            && $H::WEB_DAY_LIMIT > 0);

        $cfgNow = Config::all();
        \Psp\Settings::set('smtp_host', 'legacy.example.com');
        \Psp\Settings::set('smtp_from', 'old@example.com');
        check('F01 legacy: without the section in config.php the old values are used read-only', \Psp\MailConfig::legacyInUse()
            && \Psp\MailConfig::smtp()['host'] === 'legacy.example.com' && !\Psp\MailConfig::moveToConfig());
        Config::set($cfgNow + ['mail' => ['smtp' => ['host' => 'new.example.com', 'from' => 'n@example.com']]]);
        check('F01 legacy: once config.php has the section, the database values are ignored', \Psp\MailConfig::smtp()['host'] === 'new.example.com');
        Config::set($cfgNow);

        echo "Company key change 1.3.0 (database)\n";
        // F06 from the security test of 1.1.0 (attack Z4): a removed super
        // admin kept her row of enterprise_keys (e.g. from a backup). With
        // it, her password and a later copy of the database she must not
        // open anything that was sealed for the company after her removal.
        $kx = $makeUser('kx-admin@example.com');
        $db->update('users', ['role' => 'admin', 'name' => 'Kx'], ['id' => (int) $kx['id']]);
        $kx = ['secret' => $kx['secret']] + $U::find((int) $kx['id']);
        if ($E::enabled()) {
            $E::disable($kx);
        }
        $db->run('DELETE FROM {users} WHERE id <> ?', [(int) $kx['id']]);
        $kxPaper = $E::enable($U::find((int) $kx['id']), $kx['secret']);
        $kx = ['secret' => $kx['secret']] + $U::find((int) $kx['id']);
        $ki = $mk('kx-iris@example.com', 'admin');
        $E::addSuperadmin($kx, $kx['secret'], $U::find((int) $ki['id']));
        $ki = ['secret' => $ki['secret']] + $U::find((int) $ki['id']);
        $kg = $mk('kx-gina@example.com', 'user');
        $H::add($kg, 'web', ['Gina-before']);
        // The "backup" Iris keeps: her copy of the company key and the escrow copies of that day.
        $irisOldRow = (string) $db->value('SELECT secret_enc FROM {enterprise_keys} WHERE user_id = ?', [(int) $ki['id']]);
        $ginaOldEscrow = (string) $db->value('SELECT secret_enc FROM {key_escrow} WHERE user_id = ?', [(int) $kg['id']]);
        $holder = ['user' => $kx, 'secret' => $kx['secret']];
        check('F06 setup: Iris is removed as super admin', $E::removeSuperadmin($kx, $U::find((int) $ki['id']), $holder) === null
            && $U::find((int) $ki['id'])['role'] === 'admin' && !$E::hasKey((int) $ki['id']));
        $kk = $mk('kx-kim@example.com', 'user');
        $H::add($kk, 'web', ['Kim-after']);
        $H::add($kg, 'web', ['Gina-after']);
        $oldCompany = \Psp\Crypto::open($irisOldRow, $ki['secret'], (string) $ki['public_key']);
        $oldPublic = $oldCompany !== null ? \Psp\Crypto::publicFromSecret($oldCompany) : '';
        $escrowNow = static fn (array $u): string => (string) $db->value('SELECT secret_enc FROM {key_escrow} WHERE user_id = ?', [(int) $u['id']]);
        check('F06 Z4: the old row still gives the old company key (it cannot be taken back)', $oldCompany !== null);
        check('F06 Z4: the old company key opens nothing of a user added after the removal',
            \Psp\Crypto::open($escrowNow($kk), (string) $oldCompany, $oldPublic) === null);
        check('F06 Z4: the old company key no longer opens the current copy of a user who existed before',
            \Psp\Crypto::open($escrowNow($kg), (string) $oldCompany, $oldPublic) === null);
        check('F06 Z4: the old company key does not match the current company public key', $oldPublic !== $E::publicKey());
        // Known limit (decision 0A, stated in the audit report): the user key
        // pairs stay. An escrow copy from the old backup still gives the
        // user's key, which opens the user's later entries as well.
        $ginaFromBackup = \Psp\Crypto::open($ginaOldEscrow, (string) $oldCompany, $oldPublic);
        $ginaNewCipher = (string) $db->value(
            'SELECT i.cipher FROM {history_items} i JOIN {history_batches} b ON b.id = i.batch_id WHERE b.user_id = ? ORDER BY i.id DESC LIMIT 1',
            [(int) $kg['id']],
        );
        check('F06 limit (0A): an escrow copy from an old backup still opens later entries of that user',
            $ginaFromBackup !== null && \Psp\Crypto::open($ginaNewCipher, $ginaFromBackup, (string) $kg['public_key']) === 'Gina-after');

        // Everything else keeps working with the new company key.
        $kx = ['secret' => $kx['secret']] + $U::find((int) $kx['id']);
        $kxHolder = ['user' => $kx, 'secret' => $kx['secret']];
        $openFor = static function (array $super, array $target) use ($E): ?string {
            $acc = $E::request($super, $target, 'Test 1.3.0');
            $res = is_int($acc) ? $E::open($super, $super['secret'], $acc) : $acc;
            return is_array($res) ? $res['secret'] : null;
        };
        $kimSecret = $openFor($kx, $U::find((int) $kk['id']));
        check('F06 after the change: the remaining super admin opens the history of an old and a new user',
            $kimSecret !== null && $openFor($kx, $U::find((int) $kg['id'])) !== null
            && ($H::revealBatch($U::find((int) $kk['id']), $kimSecret, (int) $db->value('SELECT id FROM {history_batches} WHERE user_id = ?', [(int) $kk['id']]))[0]['password'] ?? '') === 'Kim-after');
        check('F06 after the change: event and admin log name the super admin who left, nothing is pending',
            (int) $db->value("SELECT COUNT(*) FROM {enterprise_events} WHERE type = 'key_rotated_after' AND detail LIKE ?", ['%kx-iris@example.com%']) === 1
            && (int) $db->value("SELECT COUNT(*) FROM {admin_log} WHERE action = 'enterprise_key_rotated'") >= 1
            && $E::rotationPending() === '' && \Psp\Settings::get('enterprise_key_rotated_at') !== '');
        check('F06 recovery key (2C): the key in the safe stays valid after the change, without being entered',
            $E::recoveryState() === $E::RECOVERY_OK && $E::recoveryKeyValid($kxPaper));
        $kr = $mk('kx-rita@example.com', 'admin');
        check('F06 recovery key (2C): an admin becomes super admin with it and can open histories',
            $E::recover($U::find((int) $kr['id']), $kxPaper) && $E::hasKey((int) $kr['id'])
            && $openFor(['secret' => $kr['secret']] + $U::find((int) $kr['id']), $U::find((int) $kk['id'])) !== null);
        $kr = ['secret' => $kr['secret']] + $U::find((int) $kr['id']);

        // A locked super admin gets no new copy; four-eyes goes off with fewer than two key holders.
        $E::setFourEyes($kx, true);
        $U::lock((int) $kr['id']);
        $publicBefore = $E::publicKey();
        check('F06 manual change: a super admin with a copy renews the key', $E::rotate($kx, $kxHolder) === null && $E::publicKey() !== $publicBefore);
        check('F06 manual change: a locked super admin gets no new copy', !$E::hasKey((int) $kr['id']) && $E::hasKey((int) $kx['id']));
        check('F06 manual change: with only one key holder left the four-eyes principle is off', !$E::fourEyes());
        $U::unlock((int) $kr['id']);
        check('F06 manual change: unlocking does not bring the copy back', !$E::hasKey((int) $kr['id'])
            && $E::companySecret($U::find((int) $kr['id']), $kr['secret']) === null);
        check('F06 manual change: without a copy nothing is changed, the change is pending', $E::rotate($kr, ['user' => $kr, 'secret' => $kr['secret']]) === 'enterprise.error_rotate_no_key'
            && $E::rotationPending() !== '');
        check('F06 manual change: the next change by a key holder clears the pending note', $E::rotate($kx, $kxHolder) === null && $E::rotationPending() === '');

        // Stepping down: the key is changed with the own copy, which the removal deletes.
        $E::recover($U::find((int) $kr['id']), $kxPaper);
        $kr = ['secret' => $kr['secret']] + $U::find((int) $kr['id']);
        $ritaRow = (string) $db->value('SELECT secret_enc FROM {enterprise_keys} WHERE user_id = ?', [(int) $kr['id']]);
        $publicBefore = $E::publicKey();
        check('F06 stepping down: allowed while another key holder stays, key renewed with the own copy',
            $E::removeSuperadmin($kr, $U::find((int) $kr['id']), ['user' => $kr, 'secret' => $kr['secret']]) === null
            && $E::publicKey() !== $publicBefore && $E::rotationPending() === '');
        $ritaCompany = \Psp\Crypto::open($ritaRow, $kr['secret'], (string) $kr['public_key']);
        check('F06 stepping down: her old copy opens no current escrow copy', $ritaCompany !== null
            && \Psp\Crypto::open($escrowNow($kk), $ritaCompany, \Psp\Crypto::publicFromSecret($ritaCompany)) === null);

        // Without a copy (password reset without recovery key): the change waits for a key holder.
        $E::recover($U::find((int) $kr['id']), $kxPaper);
        $U::resetWithNewKeys((int) $kr['id'], 'Neues-Passwort-789!');
        $krNow = $U::find((int) $kr['id']);
        $krNow = ['secret' => \Psp\Crypto::unwrapSecret('Neues-Passwort-789!', $krNow)] + $krNow;
        $publicBefore = $E::publicKey();
        check('F06 pending (5A): stepping down without a copy works, the change is marked as pending',
            $E::removeSuperadmin($krNow, $U::find((int) $kr['id']), ['user' => $krNow, 'secret' => $krNow['secret']]) === null
            && $E::publicKey() === $publicBefore && $E::rotationPending() !== '' && in_array($E::label($krNow), $E::rotationPendingFor(), true));
        check('F06 pending (5A): a key holder renews it, the note goes away', $E::rotate($kx, $kxHolder) === null
            && $E::rotationPending() === '' && $E::rotationPendingFor() === []);

        // Rescue copies are sealed for the new key as well.
        $kh = $mk('kx-hank@example.com', 'user');
        $H::add($kh, 'web', ['Hank-old']);
        $U::resetWithNewKeys((int) $kh['id'], 'Hank-Neu-Passwort-1!');
        $E::rotate($kx, $kxHolder);
        check('F06 rescue: a history set aside before the change is still rescued afterwards',
            $E::rescue($kx, $kx['secret'], (int) $kh['id'], 'Test 1.3.0') === 1);

        // Removal confirmed by a second super admin: the key is changed with the decider's copy.
        $kt = $mk('kx-tom@example.com', 'admin');
        $E::addSuperadmin($kx, $kx['secret'], $U::find((int) $kt['id']));
        $kt = ['secret' => $kt['secret']] + $U::find((int) $kt['id']);
        $ku = $mk('kx-uma@example.com', 'admin');
        $E::addSuperadmin($kx, $kx['secret'], $U::find((int) $ku['id']));
        $umaRow = (string) $db->value('SELECT secret_enc FROM {enterprise_keys} WHERE user_id = ?', [(int) $ku['id']]);
        $E::setFourEyes($kx, true);
        $req = $E::requestAction($kx, $E::ACTION_REMOVE, $U::find((int) $ku['id']));
        $publicBefore = $E::publicKey();
        check('F06 four-eyes: the confirmed removal renews the key with the copy of the one who confirms',
            $E::decideAction($kt, $req, true, $kt['secret']) === null && $U::find((int) $ku['id'])['role'] === 'admin'
            && $E::publicKey() !== $publicBefore && $E::hasKey((int) $kx['id']) && $E::hasKey((int) $kt['id']));
        $umaCompany = \Psp\Crypto::open($umaRow, $ku['secret'], (string) $ku['public_key']);
        check('F06 four-eyes: the removed super admin\'s old copy opens nothing current', $umaCompany !== null
            && \Psp\Crypto::open($escrowNow($kk), $umaCompany, \Psp\Crypto::publicFromSecret($umaCompany)) === null);

        // New company recovery key (3B): with the password, no confirmation, also with four-eyes on.
        check('F06 new recovery key: four-eyes is on with two key holders', $E::fourEyes());
        $newPaper = $E::newRecoveryKey($kt, $kt['secret']);
        check('F06 new recovery key: created without a second super admin, the old one stops working',
            is_string($newPaper) && $newPaper !== $kxPaper && !$E::recoveryKeyValid($kxPaper) && $E::recoveryKeyValid($newPaper)
            && !$E::recover($U::find((int) $ki['id']), $kxPaper));
        check('F06 new recovery key: logged as event and in the admin log',
            (int) $db->value("SELECT COUNT(*) FROM {enterprise_events} WHERE type = 'recovery_key_new'") === 1
            && (int) $db->value("SELECT COUNT(*) FROM {admin_log} WHERE action = 'enterprise_recovery_key_new'") === 1);
        check('F06 new recovery key: without a copy of the company key none is created', $E::newRecoveryKey($ku, $ku['secret']) === null);
        check('F06 new recovery key: with it a protected action needs no second super admin',
            $E::executeWithRecoveryKey($kt, $E::ACTION_FOUR_EYES_OFF, null, $newPaper, $kt['secret']) === null && !$E::fourEyes());

        // Installations switched on before 1.3.0: the recovery key opens the company key directly.
        $companyNow = $E::companySecret($kx, $kx['secret']);
        $legacyPaper = \Psp\Crypto::newRecoveryKey();
        $toLegacy = static function () use ($companyNow, $legacyPaper): void {
            \Psp\Settings::set('enterprise_recovery_enc', \Psp\Crypto::wrapWithRecovery((string) $companyNow, $legacyPaper));
            foreach (['enterprise_recovery_secret_enc', 'enterprise_recovery_public_key', 'enterprise_recovery_key_copy'] as $name) {
                \Psp\Settings::set($name, '');
            }
        };
        $toLegacy();
        check('F06 legacy recovery key: recognised and still valid', $E::recoveryState() === $E::RECOVERY_LEGACY && $E::recoveryKeyValid($legacyPaper));
        check('F06 legacy recovery key: a wrong key does not convert', $E::convertRecovery($kx, $newPaper) === 'enterprise.error_recovery'
            && $E::recoveryState() === $E::RECOVERY_LEGACY);
        check('F06 legacy recovery key: entered once it is converted and survives a change of the company key',
            $E::convertRecovery($kx, $legacyPaper) === null && $E::recoveryState() === $E::RECOVERY_OK
            && \Psp\Settings::get('enterprise_recovery_enc') === '' && $E::rotate($kx, $kxHolder) === null && $E::recoveryKeyValid($legacyPaper));
        $toLegacy();
        $E::rotate($kx, $kxHolder);
        check('F06 legacy recovery key: a change before the conversion makes it invalid, a new one is needed',
            $E::recoveryState() === $E::RECOVERY_MISSING && !$E::recoveryKeyValid($legacyPaper) && !$E::recover($U::find((int) $ki['id']), $legacyPaper));
        $newPaper = (string) $E::newRecoveryKey($kx, $kx['secret']);
        check('F06 legacy recovery key: a new key ends the missing state', $E::recoveryState() === $E::RECOVERY_OK && $E::recoveryKeyValid($newPaper));
        $companyNow = $E::companySecret($kx, $kx['secret']);
        $toLegacy = static function () use ($companyNow, $legacyPaper): void {
            \Psp\Settings::set('enterprise_recovery_enc', \Psp\Crypto::wrapWithRecovery((string) $companyNow, $legacyPaper));
            foreach (['enterprise_recovery_secret_enc', 'enterprise_recovery_public_key', 'enterprise_recovery_key_copy'] as $name) {
                \Psp\Settings::set($name, '');
            }
        };
        $toLegacy();
        check('F06 legacy recovery key: becoming super admin with it converts it too',
            $E::recover($U::find((int) $ku['id']), $legacyPaper) && $E::recoveryState() === $E::RECOVERY_OK && $E::recoveryKeyValid($legacyPaper));
        $ku = ['secret' => $ku['secret']] + $U::find((int) $ku['id']);

        // Deleting a super admin account (Admin → Users).
        $D = \Psp\Controller\AdminUserController::class;
        $E::removeSuperadmin($kx, $U::find((int) $ku['id']), $kxHolder);
        $E::removeSuperadmin($kx, $U::find((int) $kt['id']), $kxHolder);
        $kv = $mk('kx-vera@example.com', 'admin');
        $E::addSuperadmin($kx, $kx['secret'], $U::find((int) $kv['id']));
        $U::resetWithNewKeys((int) $kv['id'], 'Vera-Neu-Passwort-1!');
        check('F06 delete (note 1): the last super admin with a copy of the company key is not deleted',
            $D::deleteBlocker($U::find((int) $kv['id']), $U::find((int) $kx['id'])) === 'admin.users.error_superadmin_last_key');
        $kw = $mk('kx-walt@example.com', 'admin');
        $E::addSuperadmin($kx, $kx['secret'], $U::find((int) $kw['id']));
        $waltRow = (string) $db->value('SELECT secret_enc FROM {enterprise_keys} WHERE user_id = ?', [(int) $kw['id']]);
        check('F06 delete (note 1): with another key holder it is allowed', $D::deleteBlocker($kx, $U::find((int) $kw['id'])) === null);
        $deletedLabel = $E::label($U::find((int) $kw['id']));
        $kwRow = $U::find((int) $kw['id']);
        $U::delete((int) $kw['id']);
        $publicBefore = $E::publicKey();
        $fxSent = [];
        $E::afterSuperadminLeft($kx, $kwRow, $kxHolder);
        \Psp\Controller\EnterpriseController::mailSuperadminDeleted($kx, $kwRow);
        $waltCompany = \Psp\Crypto::open($waltRow, $kw['secret'], (string) $kw['public_key']);
        check('F06 delete: the key is renewed after a super admin account was deleted', $E::publicKey() !== $publicBefore
            && (int) $db->value("SELECT COUNT(*) FROM {enterprise_events} WHERE type = 'key_rotated_after' AND detail = ?", [$deletedLabel]) === 1
            && \Psp\Crypto::open($escrowNow($kk), (string) $waltCompany, \Psp\Crypto::publicFromSecret((string) $waltCompany)) === null);
        check('F06 delete: the other super admins are told, with the line about the company key',
            count(array_filter($fxSent, static fn (array $m): bool => $m[0] === 'kx-vera@example.com')) === 1);

        // Audit report: state of the company key and the deliberate limits.
        $kxReport = \Psp\Repository\AuditReport::build(gmdate('Y-m-d', time() - 86400), gmdate('Y-m-d'), $kx);
        check('F06 audit report: last change and state of the recovery key are listed',
            $kxReport['settings']['company_key_changed_at'] !== '' && $kxReport['settings']['company_recovery_key'] === $E::RECOVERY_OK
            && str_contains(\Psp\Repository\AuditReport::csv($kxReport), 'company_key_changed_at'));
        $asUser($U::find((int) $kx['id']));
        $auditHtml = \Psp\View::render('admin/audit', ['report' => $kxReport, 'checksum' => '']);
        $asUser(null);
        check('F06 audit report: the deliberate limits (decisions 0A and 3B) are explained',
            str_contains($auditHtml, \Psp\Lang::t('audit.limits_title')) && str_contains($auditHtml, \Psp\Lang::t('audit.limit_backup_title'))
            && str_contains($auditHtml, \Psp\Lang::t('audit.limit_recovery_title')));
        $E::disable($kx);
        check('F06 switching off: the recovery key and the notes about the key are deleted too',
            \Psp\Settings::get('enterprise_recovery_public_key') === '' && \Psp\Settings::get('enterprise_recovery_key_copy') === ''
            && \Psp\Settings::get('enterprise_recovery_secret_enc') === '' && \Psp\Settings::get('enterprise_key_rotated_at') === '');

        \Psp\Mailer::$sink = null;
    } finally {
        $dropAll();
    }
}

echo "\n$count checks, $failures failed\n";
exit($failures === 0 ? 0 : 1);
