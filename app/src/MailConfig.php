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
 * Connection data of the mail servers: outgoing mail (SMTP) and the system
 * mailbox for mail commands (IMAP).
 *
 * Since 1.2.0 these values live only in config/config.php (section
 * 'mail'), written by the installer. Administrators of the web interface
 * can no longer change them: whoever controls the mail server could read
 * login codes, reset links and the passwords answered by mail, and could
 * take over accounts. Only the operator of the server, who controls the
 * installation anyway, changes them by editing the file.
 *
 * Installations from before 1.2.0 kept them in the settings table.
 * Migration 014 moves them into config.php; until that worked (config.php
 * not writable), the old values are used read-only.
 */
final class MailConfig
{
    /** @var array{host: string, port: int, encryption: string, user: string, pass: string, from: string} */
    public const SMTP_DEFAULTS = [
        'host'       => '',
        'port'       => 587,
        'encryption' => 'starttls', // starttls, ssl or none
        'user'       => '',
        'pass'       => '',
        'from'       => '',
    ];

    /** @var array{host: string, port: int, encryption: string, user: string, pass: string, folder: string, address: string} */
    public const IMAP_DEFAULTS = [
        'host'       => '',
        'port'       => 993,
        'encryption' => 'ssl', // ssl (port 993) or tls (STARTTLS, port 143)
        'user'       => '',
        'pass'       => '',
        'folder'     => 'INBOX',
        'address'    => '', // address users write to; empty = user
    ];

    public const SMTP_ENCRYPTIONS = ['starttls', 'ssl', 'none'];
    public const IMAP_ENCRYPTIONS = ['ssl', 'tls'];

    /** Settings that held the values before 1.2.0 (kept in the table, unused afterwards). */
    private const LEGACY_SMTP = ['host' => 'smtp_host', 'port' => 'smtp_port', 'encryption' => 'smtp_encryption', 'user' => 'smtp_user', 'pass' => 'smtp_pass', 'from' => 'smtp_from'];
    private const LEGACY_IMAP = ['host' => 'imap_host', 'port' => 'imap_port', 'encryption' => 'imap_encryption', 'user' => 'imap_user', 'pass' => 'imap_pass', 'folder' => 'imap_folder', 'address' => 'mail_command_address'];

    /** True when config.php holds the mail servers (installed or moved with 1.2.0 or later). */
    public static function inConfig(): bool
    {
        return is_array(Config::get('mail.smtp'));
    }

    /** @return array{host: string, port: int, encryption: string, user: string, pass: string, from: string} */
    public static function smtp(): array
    {
        $raw = self::inConfig() ? (array) Config::get('mail.smtp') : self::legacy(self::LEGACY_SMTP);
        return self::normalizeSmtp($raw);
    }

    /** @return array{host: string, port: int, encryption: string, user: string, pass: string, folder: string, address: string} */
    public static function imap(): array
    {
        $raw = self::inConfig() ? (array) (Config::get('mail.imap') ?? []) : self::legacy(self::LEGACY_IMAP);
        return self::normalizeImap($raw);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{host: string, port: int, encryption: string, user: string, pass: string, from: string}
     */
    public static function normalizeSmtp(array $raw): array
    {
        $v = self::SMTP_DEFAULTS;
        foreach (['host', 'user', 'pass', 'from'] as $key) {
            $v[$key] = trim((string) ($raw[$key] ?? ''));
        }
        $v['pass'] = (string) ($raw['pass'] ?? ''); // passwords keep their spaces
        $encryption = (string) ($raw['encryption'] ?? 'starttls');
        $v['encryption'] = in_array($encryption, self::SMTP_ENCRYPTIONS, true) ? $encryption : 'starttls';
        $port = (int) ($raw['port'] ?? 0);
        $v['port'] = $port >= 1 && $port <= 65535 ? $port : ($v['encryption'] === 'ssl' ? 465 : 587);
        return $v;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{host: string, port: int, encryption: string, user: string, pass: string, folder: string, address: string}
     */
    public static function normalizeImap(array $raw): array
    {
        $v = self::IMAP_DEFAULTS;
        foreach (['host', 'user', 'address'] as $key) {
            $v[$key] = trim((string) ($raw[$key] ?? ''));
        }
        $v['pass'] = (string) ($raw['pass'] ?? '');
        $folder = trim((string) ($raw['folder'] ?? ''));
        $v['folder'] = $folder !== '' ? $folder : 'INBOX';
        $v['address'] = mb_strtolower($v['address']);
        $encryption = (string) ($raw['encryption'] ?? 'ssl');
        $v['encryption'] = in_array($encryption, self::IMAP_ENCRYPTIONS, true) ? $encryption : 'ssl';
        $port = (int) ($raw['port'] ?? 0);
        $v['port'] = $port >= 1 && $port <= 65535 ? $port : ($v['encryption'] === 'tls' ? 143 : 993);
        return $v;
    }

    public static function smtpConfigured(): bool
    {
        $smtp = self::smtp();
        return $smtp['host'] !== '' && $smtp['from'] !== '';
    }

    public static function imapConfigured(): bool
    {
        $imap = self::imap();
        return $imap['host'] !== '' && $imap['user'] !== '' && $imap['pass'] !== '';
    }

    /**
     * True while the values still come from the settings table (an
     * installation from before 1.2.0 whose config.php could not be written).
     */
    public static function legacyInUse(): bool
    {
        return !self::inConfig();
    }

    /**
     * Moves the values from the settings table into config.php. Does
     * nothing when they are already there or when config.php is missing or
     * not writable. The table keeps the old values (older versions keep
     * working after a downgrade), they are just no longer used.
     */
    public static function moveToConfig(): bool
    {
        if (self::inConfig()) {
            return true;
        }
        if (!Config::loadedFromFile() || !Config::exists() || !is_writable(PSP_CONFIG_FILE)) {
            return false;
        }
        $data = Config::all();
        $data['mail'] = self::section($data['mail'] ?? [], self::smtp(), self::imap());
        $data = Config::prepare($data);
        if (!Config::write($data)) {
            return false;
        }
        Config::reload($data);
        return true;
    }

    /**
     * The 'mail' section of config.php with the given servers.
     *
     * @param mixed $current the existing section (other keys are kept)
     * @param array<string, mixed> $smtp
     * @param array<string, mixed> $imap
     * @return array<string, mixed>
     */
    public static function section(mixed $current, array $smtp, array $imap): array
    {
        $current = is_array($current) ? $current : [];
        $section = [
            'transport' => (string) ($current['transport'] ?? 'smtp'),
            'smtp'      => self::normalizeSmtp($smtp),
            'imap'      => self::normalizeImap($imap),
        ];
        foreach ($current as $key => $value) {
            if (!array_key_exists($key, $section)) {
                $section[$key] = $value; // other keys stay, after the servers
            }
        }
        return $section;
    }

    /**
     * The 'mail' section as PHP source to paste into config.php by hand
     * (when the file cannot be written). Passwords are left empty on
     * purpose: they are never shown in the web interface.
     */
    public static function pasteBlock(): string
    {
        $smtp = self::smtp();
        $imap = self::imap();
        $smtp['pass'] = '';
        $imap['pass'] = '';
        return Config::renderMail(self::section(Config::get('mail'), $smtp, $imap));
    }

    /**
     * @param array<string, string> $map
     * @return array<string, string>
     */
    private static function legacy(array $map): array
    {
        $values = [];
        foreach ($map as $key => $setting) {
            $values[$key] = $key === 'pass' ? Settings::secret($setting) : Settings::get($setting);
        }
        return $values;
    }
}
