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

use Psp\MailConfig;
use Psp\Settings;

/**
 * The system mailbox for mail commands, as set up by the administrator.
 */
final class SystemMailbox
{
    /** Factory for tests: fn(): Mailbox */
    public static ?\Closure $factory = null;

    public static function configured(): bool
    {
        return MailConfig::imapConfigured();
    }

    /** True when mail commands are switched on and the mailbox is set up. */
    public static function active(): bool
    {
        return Settings::bool('mail_commands') && self::configured();
    }

    /** The address users send their commands to. */
    public static function address(): string
    {
        $imap = MailConfig::imap();
        return $imap['address'] !== '' ? $imap['address'] : $imap['user'];
    }

    /**
     * Connects, logs in and opens the folder.
     *
     * @return array{0: Mailbox, 1: array{exists:int, uidvalidity:int, uidnext:int}}
     * @throws ImapException
     */
    public static function open(): array
    {
        $mailbox = self::$factory !== null ? (self::$factory)() : new ImapClient(30);
        $imap = MailConfig::imap();
        $mailbox->connect($imap['host'], $imap['port'], $imap['encryption']);
        $mailbox->login($imap['user'], $imap['pass']);
        $info = $mailbox->select($imap['folder']);
        return [$mailbox, $info];
    }
}
