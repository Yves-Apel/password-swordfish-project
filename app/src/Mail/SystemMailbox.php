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
        return Settings::get('imap_host') !== '' && Settings::get('imap_user') !== ''
            && Settings::get('imap_pass') !== '';
    }

    /** True when mail commands are switched on and the mailbox is set up. */
    public static function active(): bool
    {
        return Settings::bool('mail_commands') && self::configured();
    }

    /** The address users send their commands to. */
    public static function address(): string
    {
        $address = Settings::get('mail_command_address');
        return $address !== '' ? $address : Settings::get('imap_user');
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
        $mailbox->connect(
            Settings::get('imap_host'),
            Settings::int('imap_port'),
            Settings::get('imap_encryption') === 'tls' ? 'tls' : 'ssl',
        );
        $mailbox->login(Settings::get('imap_user'), Settings::secret('imap_pass'));
        $info = $mailbox->select(Settings::get('imap_folder') !== '' ? Settings::get('imap_folder') : 'INBOX');
        return [$mailbox, $info];
    }
}
