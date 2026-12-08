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
 * Read-only access to config/config.php.
 *
 * The configuration file holds what is needed before the database is
 * available (database credentials, the base URL, the master secret) and,
 * since 1.2.0, the mail servers (see MailConfig): values that only the
 * operator of the server may change. Everything else lives in the settings
 * table and is edited in the UI.
 */
final class Config
{
    /** @var array<string, mixed>|null */
    private static ?array $data = null;

    /** True when the values in memory come from config/config.php (not set() by the installer or tests). */
    private static bool $fromFile = false;

    /** True once config/config.php exists, i.e. the installer has run. */
    public static function exists(): bool
    {
        return is_file(PSP_CONFIG_FILE);
    }

    /** Loads the configuration file. Safe to call repeatedly. */
    public static function load(): void
    {
        if (self::$data !== null) {
            return;
        }
        $data = require PSP_CONFIG_FILE;
        if (!is_array($data)) {
            throw new \RuntimeException('config/config.php must return an array.');
        }
        self::$data = $data;
        self::$fromFile = true;
    }

    /** Injects a configuration array (used by the installer and tests). */
    public static function set(array $data): void
    {
        self::$data = $data;
        self::$fromFile = false;
    }

    /**
     * True when the configuration in memory was read from config/config.php.
     * Only then may it be written back (tests and the installer use their
     * own values, which must never replace a real configuration file).
     */
    public static function loadedFromFile(): bool
    {
        return self::$fromFile;
    }

    /** Replaces the values in memory after Config::write() (still "from the file"). */
    public static function reload(array $data): void
    {
        self::$data = $data;
        self::$fromFile = true;
    }

    /** @return array<string, mixed> the whole configuration */
    public static function all(): array
    {
        return self::$data ?? [];
    }

    /**
     * The configuration as it is written: the 'mail' section in its
     * canonical form (added with empty values when missing).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        $mail = is_array($data['mail'] ?? null) ? $data['mail'] : [];
        $data['mail'] = MailConfig::section(
            $mail,
            is_array($mail['smtp'] ?? null) ? $mail['smtp'] : [],
            is_array($mail['imap'] ?? null) ? $mail['imap'] : [],
        );
        return $data;
    }

    /**
     * Writes config/config.php safely: a temporary file next to it is
     * checked by loading it, then it replaces the old file in one step.
     * False when the folder or the file is not writable.
     *
     * @param array<string, mixed> $data
     */
    public static function write(array $data): bool
    {
        $data = self::prepare($data);
        $dir = dirname(PSP_CONFIG_FILE);
        if (!is_dir($dir) || !is_writable($dir) || (is_file(PSP_CONFIG_FILE) && !is_writable(PSP_CONFIG_FILE))) {
            return false;
        }
        $tmp = PSP_CONFIG_FILE . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, self::render($data), LOCK_EX) === false) {
            return false;
        }
        @chmod($tmp, 0640);
        try {
            $check = (static fn (string $file): mixed => require $file)($tmp);
        } catch (\Throwable) {
            $check = null;
        }
        if ($check !== $data || !@rename($tmp, PSP_CONFIG_FILE)) {
            @unlink($tmp);
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(PSP_CONFIG_FILE, true);
        }
        return true;
    }

    /**
     * Returns a value by dotted path, e.g. Config::get('db.host').
     */
    public static function get(string $path, mixed $default = null): mixed
    {
        $node = self::$data ?? [];
        foreach (explode('.', $path) as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return $default;
            }
            $node = $node[$key];
        }
        return $node;
    }

    /**
     * Renders the PHP source of a configuration file. The 'mail' section
     * gets comments that explain how to fill it in by hand.
     *
     * @param array<string, mixed> $data
     */
    public static function render(array $data): string
    {
        $body = '';
        foreach (self::prepare($data) as $key => $value) {
            $body .= $key === 'mail'
                ? self::renderMail($value)
                : '    ' . var_export($key, true) . ' => ' . self::export($value, 1) . ",\n";
        }
        return <<<PHP
<?php
/**
 * Password Swordfish Project – local configuration.
 *
 * Generated by the installer. Keep this file private: it contains the
 * database password, the passwords of the mail servers and the master
 * secret that protects stored data. It is never part of an update package
 * and must not be overwritten.
 *
 * Emergency switch: set 'disable_2fa' => true in the 'security' section to
 * log in without the e-mail code (for example when mail delivery fails).
 * Set it back to false afterwards.
 */

declare(strict_types=1);

return [
{$body}];

PHP;
    }

    /**
     * The 'mail' section with explanations, indented for the top level.
     *
     * @param array<string, mixed> $mail
     */
    public static function renderMail(array $mail): string
    {
        $smtp = MailConfig::normalizeSmtp(is_array($mail['smtp'] ?? null) ? $mail['smtp'] : []);
        $imap = MailConfig::normalizeImap(is_array($mail['imap'] ?? null) ? $mail['imap'] : []);
        $line = static fn (string $key, mixed $value, int $pad): string => '            ' . str_pad(var_export($key, true), $pad) . ' => ' . var_export($value, true) . ",\n";

        $out = "    // Mail servers. Only the operator of the server can change these values\n"
            . "    // (not the administrators in the web interface): whoever controls the\n"
            . "    // mail server could read login codes and reset links. After a change,\n"
            . "    // save the file and upload it again; Settings, section E-mail (outgoing), sends a test mail.\n"
            . "    'mail' => [\n"
            . "        // 'smtp' sends mails; 'log' only writes them to storage/logs/mail.log (tests).\n"
            . '        ' . var_export('transport', true) . ' => ' . var_export((string) ($mail['transport'] ?? 'smtp'), true) . ",\n";
        if ($smtp['host'] === '') {
            $out .= "        // NOT SET UP YET: fill in the values of your mail provider below.\n";
        }
        $out .= "        // Outgoing mail (SMTP), needed for invitations, login codes and password resets.\n"
            . "        // encryption: 'starttls' (usually port 587), 'ssl' (usually port 465) or 'none'.\n"
            . "        // from: the sender address, e.g. 'noreply@example.com'.\n"
            . "        'smtp' => [\n";
        foreach ($smtp as $key => $value) {
            $out .= $line($key, $value, 12);
        }
        $out .= "        ],\n";
        if ($imap['host'] === '') {
            $out .= "        // Optional, not set up: fill in only if you want passwords by e-mail.\n";
        }
        $out .= "        // System mailbox for passwords by e-mail (IMAP). Use a mailbox only for this:\n"
            . "        // every mail in it is deleted after reading.\n"
            . "        // encryption: 'ssl' (usually port 993) or 'tls' (STARTTLS, usually port 143).\n"
            . "        // address: the address users write to, if it differs from 'user'.\n"
            . "        // Then switch the function on in Settings, section Mail commands.\n"
            . "        'imap' => [\n";
        foreach ($imap as $key => $value) {
            $out .= $line($key, $value, 12);
        }
        $out .= "        ],\n";
        foreach ($mail as $key => $value) {
            if (!in_array($key, ['transport', 'smtp', 'imap'], true)) {
                $out .= '        ' . var_export($key, true) . ' => ' . self::export($value, 2) . ",\n";
            }
        }
        return $out . "    ],\n";
    }

    /** PHP source of a value with short array syntax, indented by $level. */
    private static function export(mixed $value, int $level): string
    {
        if (!is_array($value)) {
            return var_export($value, true);
        }
        if ($value === []) {
            return '[]';
        }
        $pad = str_repeat('    ', $level + 1);
        $out = "[\n";
        foreach ($value as $key => $item) {
            $out .= $pad . var_export($key, true) . ' => ' . self::export($item, $level + 1) . ",\n";
        }
        return $out . str_repeat('    ', $level) . ']';
    }
}
