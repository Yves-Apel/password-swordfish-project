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
 * Global settings stored in the settings table (edited by administrators).
 *
 * Secret values such as the SMTP password are encrypted with the server key
 * (see Crypto::encrypt()) before they are written.
 */
final class Settings
{
    /** Default values for every known setting. */
    public const DEFAULTS = [
        'default_lang'      => 'en',
        'retention_days'    => '0',   // 0 = keep forever; 30, 180 or 365
        'retention_pending'    => '',  // a shorter period waiting for retention_pending_at (see Retention)
        'retention_pending_at' => '',
        'require_2fa'       => '0',
        'notes_enabled'     => '0',
        'smtp_host'         => '',
        'smtp_port'         => '587',
        'smtp_encryption'   => 'starttls', // starttls, ssl or none
        'smtp_user'         => '',
        'smtp_from'         => '',
        'smtp_from_name'    => 'Password Swordfish Project',
        'cron_last_run'     => '',
        'cron_user'         => 'cron',
        // Limits for bookmarks and mail commands (see Security\Limits)
        'limit_single_burst' => '5',
        'limit_single_hour'  => '10',
        'limit_single_day'   => '30',
        'limit_group_hour'   => '2',
        'limit_group_day'    => '4',
        // Mail commands (phase 4): system mailbox read via IMAP
        'mail_commands'        => '0',
        'mail_command_address' => '',  // shown to users; empty = IMAP user
        'imap_host'            => '',
        'imap_port'            => '993',
        'imap_encryption'      => 'ssl', // ssl (port 993) or tls (STARTTLS, port 143)
        'imap_user'            => '',
        'imap_folder'          => 'INBOX',
        'mail_last_run'        => '',  // JSON summary of the last run
        // Phase 5: About page and public generator
        'source_url'           => '',  // link to the source code (AGPL section 13)
        'public_generator'     => '0',
        'pw_min_length'        => '12', // sign-in passwords (Security\PasswordPolicy)
        'pw_require_lower'     => '0',
        'pw_require_upper'     => '0',
        'pw_require_digit'     => '0',
        'pw_require_symbol'    => '0',
        'pw_block_common'      => '1',
        'brand_name'           => '',  // own name of the installation (empty: project name)
        'brand_logo'           => '',  // own large logo, file in storage/uploads
        'brand_logo_small'     => '',  // own small logo for header and icons
        'app_start'            => 'home', // installed web app opens: home, generator, custom
        'app_start_path'       => '',  // own start path of the installed app (Branding::appPath)
        'app_name'             => '',  // own name of the installed app (empty: name of the installation)
        'pages_lang'           => 'en', // main language of imprint, privacy policy, …
        // Phase 6: enterprise mode (see Repository\Enterprise)
        'enterprise'              => '0',
        'enterprise_public_key'   => '',
        'enterprise_recovery_enc' => '',
        'enterprise_four_eyes'    => '0',
        'enterprise_since'        => '',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    public static function get(string $name): string
    {
        self::warm();
        return self::$cache[$name] ?? (self::DEFAULTS[$name] ?? '');
    }

    public static function bool(string $name): bool
    {
        return self::get($name) === '1';
    }

    public static function int(string $name): int
    {
        return (int) self::get($name);
    }

    public static function set(string $name, string $value): void
    {
        Database::get()->run(
            'INSERT INTO {settings} (`name`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [$name, $value],
        );
        self::warm();
        self::$cache[$name] = $value;
    }

    /** Reads an encrypted setting; returns '' when unset or unreadable. */
    public static function secret(string $name): string
    {
        $stored = self::get($name);
        if ($stored === '') {
            return '';
        }
        return Crypto::decrypt($stored) ?? '';
    }

    public static function setSecret(string $name, string $value): void
    {
        self::set($name, $value === '' ? '' : Crypto::encrypt($value));
    }

    /** Clears the in-memory cache (after writes from other code paths). */
    public static function reset(): void
    {
        self::$cache = null;
    }

    private static function warm(): void
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = [];
        foreach (Database::get()->all('SELECT `name`, `value` FROM {settings}') as $row) {
            self::$cache[(string) $row['name']] = (string) ($row['value'] ?? '');
        }
    }
}
