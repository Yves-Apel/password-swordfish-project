<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Mail;

use Psp\Controller\ProfileController;
use Psp\Database;
use Psp\Generator\Options;
use Psp\Generator\Passwords;
use Psp\Lang;
use Psp\MailConfig;
use Psp\Mailer;
use Psp\Repository\History;
use Psp\Repository\MailSenders;
use Psp\Repository\Profiles;
use Psp\Repository\Users;
use Psp\Security\Limits;
use Psp\Settings;

/**
 * Reads the system mailbox and answers mail commands (called by the cron
 * job about once a minute).
 *
 * Every mail in the mailbox is deleted after it was read: commands as well
 * as mails from unknown senders. A mail is deleted before it is answered,
 * so a failure while answering never leads to a second answer.
 *
 * A mail is answered only when
 * - it is not an automatic mail (out-of-office, bounce, mailing list, our own answer),
 * - the sender is a confirmed address of an active user,
 * - its DKIM signature matches the sender's domain (unless the user switched
 *   the check off for that address),
 * - it contains a command (subject or first line).
 * The answer always goes to the confirmed address, never to another one.
 */
final class CommandProcessor
{
    /** Most mails handled per run; the rest waits for the next run. */
    public const MAX_PER_RUN = 20;

    /** Larger mails are deleted unread. */
    public const MAX_SIZE = 1024 * 1024;

    /** Header in every answer; mails carrying it are never answered. */
    public const LOOP_HEADER = 'X-PSP-Loop';

    /** Usage log kind for "limit reached" notices (at most one per hour). */
    public const NOTICE = 'notice';

    /**
     * Answers that contain no password (info and "not understood") count
     * too: at most REPLY_LIMIT per hour and user, further ones are dropped.
     */
    public const REPLY = 'reply';
    public const REPLY_LIMIT = 5;

    /**
     * One run over the system mailbox. Null when mail commands are off.
     *
     * @return array{at: string, answered: int, ignored: int, error: string}|null
     */
    public static function run(): ?array
    {
        if (!SystemMailbox::active()) {
            return null;
        }
        $stats = ['at' => gmdate('Y-m-d H:i:s'), 'answered' => 0, 'ignored' => 0, 'error' => ''];
        $db = Database::get();
        $lock = $db->prefix() . 'mail_commands';
        if ((int) $db->value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return null; // another run is still busy
        }
        try {
            [$mailbox] = SystemMailbox::open();
            foreach (array_slice($mailbox->allUids(), 0, self::MAX_PER_RUN) as $uid) {
                $size = $mailbox->size($uid);
                $raw = $size !== null && $size <= self::MAX_SIZE ? $mailbox->fetchRaw($uid) : null;
                $mailbox->deleteMessage($uid);
                if ($raw === null) {
                    $stats['ignored']++;
                    continue;
                }
                try {
                    self::handle($raw) ? $stats['answered']++ : $stats['ignored']++;
                } catch (\Throwable $e) {
                    $stats['ignored']++;
                    error_log('PSP mail command error: ' . Mailer::scrub($e->getMessage()));
                }
            }
            $mailbox->logout();
        } catch (ImapException $e) {
            $stats['error'] = $e->getMessage();
        } finally {
            $db->value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        Settings::set('mail_last_run', (string) json_encode($stats));
        return $stats;
    }

    /**
     * Handles one raw mail. Returns true when an answer was sent.
     */
    public static function handle(string $raw): bool
    {
        $message = MimeParser::parse($raw);
        if (self::isAutomatic($message)) {
            return false;
        }
        $from = MimeParser::singleFromAddress($message) ?? '';
        $sender = $from !== '' ? MailSenders::findConfirmed($from) : null;
        if ($sender === null) {
            return false;
        }
        $user = Users::find((int) $sender['user_id']);
        if ($user === null || $user['status'] !== Users::STATUS_ACTIVE) {
            return false;
        }
        // The stored address is encrypted; answer the address the mail came from.
        $address = Users::normalizeEmail($from);
        if ((int) $sender['dkim'] === 1) {
            $domain = substr((string) strrchr($address, '@'), 1);
            if (!Dkim::alignedPass(Dkim::verify($raw), $domain)) {
                MailSenders::rejected((int) $sender['id'], MailSenders::REJECT_DKIM);
                return false;
            }
        }

        $content = new MessageContent($message);
        $line = Commands::extract($message->decodedHeader('subject'), $content->text);
        if ($line === null) {
            return false;
        }

        $lang = (string) $user['lang'];
        Lang::set($lang);
        $userId = (int) $user['id'];
        MailSenders::touch((int) $sender['id']);
        $headers = self::answerHeaders($message->header('message-id') ?? '');
        // Own profile names are only stored as keyed hashes: ask the repository.
        $result = Commands::parse($line, $lang, static fn (string $text): bool => Profiles::findByCommand($userId, $text) !== null);

        if (in_array($result['type'], [Commands::INFO, Commands::ERROR], true)) {
            if (Limits::countSince($userId, self::REPLY, 3600) >= self::REPLY_LIMIT) {
                return false;
            }
            Limits::record($userId, self::REPLY);
        }
        switch ($result['type']) {
            case Commands::INFO:
                return self::sendInfo($address, $lang, Profiles::shared(), $headers);
            case Commands::ERROR:
                return self::sendError($address, $lang, $result, $headers);
            case Commands::PROFILE:
                $profile = $result['profile'] === null ? Profiles::findDefault($userId) : Profiles::findByCommand($userId, $result['profile']);
                $options = $profile['options'] ?? Options::defaults();
                $label = $line;
                break;
            default:
                $options = $result['options'];
                $label = $line;
        }

        $count = max(1, min(Options::MAX_PROFILE_COUNT, (int) $options['count']));
        $kind = Limits::kind($count);
        $until = Limits::blockedUntil($userId, $kind);
        if ($until !== null) {
            if (self::noticeSentRecently($userId)) {
                return false;
            }
            Limits::record($userId, self::NOTICE);
            return Mailer::send($address, Lang::t('mail.cmd.limit_subject'), [
                Lang::t('mail.cmd.limit_text', ['time' => gmdate('d.m.Y H:i', $until) . ' UTC']),
                Lang::t('mail.cmd.limit_once'),
            ], ['headers' => $headers]);
        }

        $passwords = Passwords::many($options, $count);
        History::add($user, 'mail', $passwords, mb_substr($label, 0, 100));
        Limits::record($userId, $kind);
        $uuid = ($options['mode'] ?? 'random') === 'uuid';
        $kind = ($uuid ? 'uuid_' : '') . ($count === 1 ? 'one' : 'many');
        return Mailer::send(
            $address,
            Lang::t('mail.cmd.subject_' . $kind, ['count' => $count]),
            [
                Lang::t('mail.cmd.intro', ['command' => $line]),
                Lang::t('mail.cmd.delete_hint_' . $kind),
            ],
            ['passwords' => $passwords, 'headers' => $headers, 'compact' => $uuid],
        );
    }

    /**
     * Out-of-office replies, bounces, mailing lists and our own answers.
     */
    public static function isAutomatic(MimePart $message): bool
    {
        if ($message->header(strtolower(self::LOOP_HEADER)) !== null) {
            return true;
        }
        $auto = strtolower(trim((string) $message->header('auto-submitted')));
        if ($auto !== '' && $auto !== 'no') {
            return true;
        }
        $precedence = strtolower(trim((string) $message->header('precedence')));
        if (in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true)) {
            return true;
        }
        if ($message->header('list-id') !== null || $message->header('list-unsubscribe') !== null
            || $message->header('x-autoreply') !== null || $message->header('x-autorespond') !== null) {
            return true;
        }
        if (trim((string) $message->header('return-path')) === '<>') {
            return true;
        }
        $from = strtolower(MimeParser::singleFromAddress($message) ?? '');
        $local = strstr($from, '@', true) ?: $from;
        if (in_array($local, ['mailer-daemon', 'postmaster', 'noreply', 'no-reply'], true)) {
            return true;
        }
        $own = array_filter([
            strtolower(SystemMailbox::address()),
            strtolower(MailConfig::imap()['user']),
            strtolower(MailConfig::smtp()['from']),
        ]);
        return in_array($from, $own, true);
    }

    // ------------------------------------------------------------------

    /** @return array<string, string> */
    private static function answerHeaders(string $messageId): array
    {
        $headers = [
            'Auto-Submitted'           => 'auto-replied',
            'X-Auto-Response-Suppress' => 'All',
            self::LOOP_HEADER          => '1',
        ];
        $messageId = trim($messageId);
        if (preg_match('/^<[^<>\s]{1,250}>$/', $messageId)) {
            $headers['In-Reply-To'] = $messageId;
            $headers['References'] = $messageId;
        }
        return $headers;
    }

    private static function noticeSentRecently(int $userId): bool
    {
        return (int) Database::get()->value(
            'SELECT COUNT(*) FROM {usage_log} WHERE user_id = ? AND kind = ? AND created_at > ?',
            [$userId, self::NOTICE, gmdate('Y-m-d H:i:s', time() - 3600)],
        ) > 0;
    }

    /**
     * Own profiles are deliberately not listed: their names are not stored
     * readable, so the operator cannot learn them from this mail either.
     *
     * @param list<array<string, mixed>> $profiles shared profiles
     * @param array<string, string> $headers
     */
    private static function sendInfo(string $address, string $lang, array $profiles, array $headers): bool
    {
        $t = static fn (string $key, ?int $n = null): string
            => str_replace(':n', (string) $n, Lang::t('cmd.' . $key, [], $lang));
        $i = static fn (string $key, array $params = []): string => Lang::t('mail.cmd.info.' . $key, $params);
        // Short description of what a command produces (same as in the profile list).
        $describe = static fn (array $options): string
            => html_entity_decode(ProfileController::summary($options), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $sections = [
            [$i('section_start'), [
                ['pw', $i('default')],
                ['pw <' . $i('profile_word') . '>', $i('profile')],
                [$t('info'), $i('info')],
            ]],
            [$i('section_random'), [
                [$t('length', 20), $i('length', ['min' => Options::MIN_LENGTH, 'max' => Options::MAX_LENGTH])],
                [$t('lower'), $i('lower', ['off' => '-' . $t('lower')])],
                [$t('upper'), $i('upper')],
                [$t('digits'), $i('digits')],
                [$t('symbols'), $i('symbols')],
                [$t('unambiguous'), $i('unambiguous')],
            ]],
            [$i('section_memorable'), [
                [$t('words', 5), $i('words', ['min' => Options::MIN_WORDS, 'max' => Options::MAX_WORDS])],
                [$t('upper'), $i('upper_mem')],
                [$t('digits'), $i('digits_mem')],
                [$t('sep') . '.', $i('sep_dot')],
                [$t('sep') . '_', $i('sep_underscore')],
                [$t('sep_space'), $i('sep_space')],
                [$t('sep_digit'), $i('sep_digit')],
            ]],
            [$i('section_uuid'), [
                ['uuid / uuid4', $i('uuid4')],
                ['uuid7', $i('uuid7')],
                ['uuid1', $i('uuid1')],
                [$t('upper'), $i('upper_uuid')],
            ]],
            [$i('section_more'), [
                [$t('count', 3), $i('count', ['max' => Options::MAX_PROFILE_COUNT])],
                ['-' . $t('symbols'), $i('off', ['example' => $t('off') . ' ' . $t('symbols')])],
            ]],
        ];

        $examples = [];
        foreach ([
            'pw ' . $t('length', 20) . ' ' . $t('upper') . ' ' . $t('digits') . ' ' . $t('symbols'),
            'pw ' . $t('words', 5) . ' ' . $t('upper') . ' ' . $t('digits'),
            'pw ' . $t('count', 3) . ' ' . $t('length', 24) . ' ' . $t('upper') . ' ' . $t('digits'),
            'pw uuid7 ' . $t('upper') . ' ' . $t('count', 3),
        ] as $command) {
            $parsed = Commands::parse($command, $lang, []);
            if (isset($parsed['options'])) {
                $examples[] = [$command, $describe($parsed['options'])];
            }
        }
        $sections[] = [$i('section_examples'), $examples, true];

        if ($profiles !== []) {
            $sections[] = [$i('section_shared'), array_map(
                static fn (array $p): array => ['pw ' . $p['name'] . ($p['short'] !== '' ? ' / pw ' . $p['short'] : ''), $describe($p['options'])],
                $profiles,
            ), true];
        }

        return Mailer::send($address, $i('subject'), array_values(array_filter([$i('intro'), $i('rule'), $i('english'), $i('own_profiles')])), [
            'sections' => $sections,
            'headers'  => $headers,
        ]);
    }

    /**
     * @param array<string, mixed> $result
     * @param array<string, string> $headers
     */
    private static function sendError(string $address, string $lang, array $result, array $headers): bool
    {
        $text = ($result['reason'] ?? '') === 'no_class'
            ? Lang::t('mail.cmd.error_no_class')
            : Lang::t('mail.cmd.error_unknown', ['tokens' => self::echoTokens($result['unknown'] ?? [])]);
        return Mailer::send($address, Lang::t('mail.cmd.error_subject'), [
            $text,
            Lang::t('mail.cmd.error_info', ['info' => Lang::t('cmd.info', [], $lang)]),
        ], ['headers' => $headers]);
    }

    /**
     * The words that were not understood, shortened: enough to see the typo,
     * too little to carry a message of someone else in our mail.
     *
     * @param list<string> $tokens
     */
    private static function echoTokens(array $tokens): string
    {
        $out = [];
        foreach (array_slice($tokens, 0, 3) as $token) {
            $out[] = mb_strlen($token) > 20 ? mb_substr($token, 0, 20) . '…' : $token;
        }
        return implode(', ', $out) . (count($tokens) > 3 ? ', …' : '');
    }
}
