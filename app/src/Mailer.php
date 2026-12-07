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

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends system e-mails (login codes, invitations, password resets) through
 * the SMTP account configured in the admin settings.
 *
 * Every mail has a plain-text part and a simple HTML part. HTML e-mails
 * need inline styles; that is the only place where they are used.
 *
 * For local development, config mail.transport = 'log' writes mails to
 * storage/logs/mail.log instead of sending them. Never use it in production.
 */
final class Mailer
{
    /** Project colour used in HTML mails (dark variant of #1B7CC0 for readable white text). */
    private const COLOR = '#176FAE';

    /** Last error message, for the admin test function. */
    public static string $lastError = '';

    /**
     * For tests: fn(string $to, string $subject, string $text, string $html, array $headers): bool
     * receives every mail instead of sending it.
     */
    public static ?\Closure $sink = null;

    public static function configured(): bool
    {
        return Settings::get('smtp_host') !== '' && Settings::get('smtp_from') !== '';
    }

    /**
     * @param list<string> $paragraphs plain text paragraphs
     * @param array{code?: string, codes?: list<string>, button?: array{0: string, 1: string},
     *              passwords?: list<string>, sections?: list<array{0: string, 1: list<array{0: string, 1: string}>, 2?: bool}>,
     *              headers?: array<string, string>, compact?: bool} $extra
     *        passwords: shown large, one per line, in a monospace font (after the first paragraph);
     *        compact: passwords in a smaller font, each on one line without wrapping
     *                 (UUIDs: 36 characters fit on a phone screen);
     *        sections: titled lists of [code, explanation] at the end (e.g. the shortcuts);
     *                  a third value true puts the explanation below long codes;
     *        headers: additional mail headers (e.g. Auto-Submitted, In-Reply-To)
     */
    public static function send(string $to, string $subject, array $paragraphs, array $extra = []): bool
    {
        self::$lastError = '';
        $text = self::text($paragraphs, $extra);
        $html = self::html($subject, $paragraphs, $extra);

        if (self::$sink !== null) {
            return (bool) (self::$sink)($to, $subject, $text, $html, $extra['headers'] ?? []);
        }
        if (Config::get('mail.transport') === 'log') {
            return self::log($to, $subject, $text, $extra['headers'] ?? []);
        }
        if (!self::configured()) {
            self::$lastError = 'SMTP is not configured.';
            return false;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = Settings::get('smtp_host');
            $mail->Port = Settings::int('smtp_port');
            $encryption = Settings::get('smtp_encryption');
            $mail->SMTPSecure = match ($encryption) {
                'ssl'      => PHPMailer::ENCRYPTION_SMTPS,
                'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
                default    => '',
            };
            $mail->SMTPAutoTLS = $encryption !== 'none';
            $user = Settings::get('smtp_user');
            if ($user !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $user;
                $mail->Password = Settings::secret('smtp_pass');
            }
            $mail->Timeout = 20;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;

            $from = Settings::get('smtp_from');
            $domain = substr((string) strrchr($from, '@'), 1);
            if ($domain !== '') {
                // Message-ID and HELO use the sender domain instead of the
                // server's internal host name.
                $mail->Hostname = $domain;
            }
            $mail->setFrom($from, Settings::get('smtp_from_name'));
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
            $mail->XMailer = ' '; // do not advertise the mailer library
            foreach ($extra['headers'] ?? [] as $name => $value) {
                $mail->addCustomHeader($name, $value);
            }
            $mail->send();
            return true;
        } catch (\Throwable $e) {
            self::$lastError = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
            error_log('PSP mail error: ' . self::scrub(self::$lastError));
            return false;
        }
    }

    /** @param array<string, mixed> $extra */
    private static function text(array $paragraphs, array $extra): string
    {
        $parts = $paragraphs;
        if (isset($extra['code'])) {
            array_splice($parts, 1, 0, ['    ' . $extra['code']]);
        }
        if (isset($extra['passwords'])) {
            // Each password alone on its line, so a long tap selects exactly it.
            array_splice($parts, 1, 0, [implode("\n\n", $extra['passwords'])]);
        }
        foreach ($extra['sections'] ?? [] as $section) {
            [$title, $rows] = $section;
            $lines = [mb_strtoupper($title)];
            foreach ($rows as [$code, $explanation]) {
                $lines[] = '- ' . $code . ' : ' . $explanation;
            }
            $parts[] = implode("\n", $lines);
        }
        if (isset($extra['codes'])) {
            $parts[] = implode("\n", $extra['codes']);
        }
        if (isset($extra['button'])) {
            $parts[] = $extra['button'][0] . ":\n" . $extra['button'][1];
        }
        $parts[] = '-- ' . "\n" . Branding::name() . (Branding::hasOwnName() ? "\n" . Lang::t('branding.powered_by') : '');
        return implode("\n\n", $parts) . "\n";
    }

    /** @param array<string, mixed> $extra */
    private static function html(string $subject, array $paragraphs, array $extra): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $p = static fn (string $s): string => '<p style="margin:0 0 16px;font-size:15px;line-height:1.5;color:#212121">'
            . nl2br($e($s)) . '</p>';

        $body = '';
        foreach ($paragraphs as $i => $paragraph) {
            $body .= $p($paragraph);
            if ($i === 0 && isset($extra['passwords'])) {
                $wrap = empty($extra['compact'])
                    ? 'font-size:20px;line-height:1.4;color:#111111;word-break:break-all;overflow-wrap:anywhere;'
                    : 'font-size:14px;line-height:1.4;color:#111111;white-space:nowrap;overflow-x:auto;';
                foreach ($extra['passwords'] as $password) {
                    $body .= '<p style="margin:0 0 12px;padding:12px 16px;background:#F5F7FA;border-radius:6px;'
                        . 'font-family:\'Roboto Mono\',Consolas,\'Courier New\',monospace;' . $wrap
                        . 'hyphens:none;-webkit-hyphens:none;'
                        . '-webkit-user-select:all;user-select:all">' . $e($password) . '</p>';
                }
                $body .= '<div style="height:12px"></div>';
            }
            if ($i === 0 && isset($extra['code'])) {
                $body .= '<p style="margin:8px 0 24px;font-family:\'Roboto Mono\',Consolas,monospace;font-size:32px;'
                    . 'letter-spacing:6px;font-weight:bold;color:' . self::COLOR . '">' . $e($extra['code']) . '</p>';
            }
        }
        if (isset($extra['codes'])) {
            $body .= '<pre style="font-family:\'Roboto Mono\',Consolas,monospace;font-size:16px;line-height:1.7;'
                . 'background:#F5F5F5;padding:12px 16px;border-radius:6px">' . $e(implode("\n", $extra['codes'])) . '</pre>';
        }
        foreach ($extra['sections'] ?? [] as $section) {
            [$title, $rows] = $section;
            $stacked = (bool) ($section[2] ?? false);
            $code = static fn (string $c): string => '<code style="font-family:\'Roboto Mono\',Consolas,\'Courier New\',monospace;font-size:14px;'
                . 'background:#EAF2F9;color:#0F4C7A;padding:3px 8px;border-radius:4px;white-space:nowrap">' . $e($c) . '</code>';
            $cell = 'padding:8px 0;border-bottom:1px solid #ECEFF1;vertical-align:top;';
            $body .= '<h3 style="margin:28px 0 8px;font-size:15px;color:' . self::COLOR . '">' . $e($title) . '</h3>'
                . '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;table-layout:fixed">';
            foreach ($rows as [$c, $explanation]) {
                $body .= $stacked
                    // Long commands: the explanation goes below the command.
                    ? '<tr><td style="' . $cell . '">' . $code($c)
                        . '<div style="margin-top:6px;font-size:13px;line-height:1.45;color:#546E7A">' . $e($explanation) . '</div></td></tr>'
                    // Short codes: two columns of the same width in every section.
                    : '<tr><td style="' . $cell . 'width:150px;padding-right:12px;white-space:nowrap">' . $code($c) . '</td>'
                        . '<td style="' . $cell . 'font-size:14px;line-height:1.45;color:#212121">' . $e($explanation) . '</td></tr>';
            }
            $body .= '</table>';
        }
        if (isset($extra['button'])) {
            [$label, $url] = $extra['button'];
            $body .= '<p style="margin:24px 0"><a href="' . $e($url) . '" style="display:inline-block;background:' . self::COLOR
                . ';color:#FFFFFF;text-decoration:none;padding:12px 24px;border-radius:6px;font-weight:bold">'
                . $e($label) . '</a></p>'
                . '<p style="margin:0 0 16px;font-size:12px;color:#757575;word-break:break-all">' . $e($url) . '</p>';
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            . '<title>' . $e($subject) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#ECEFF1;font-family:Roboto,Arial,sans-serif">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ECEFF1;padding:24px 0">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border-radius:8px;overflow:hidden">'
            . '<tr><td style="background:' . self::COLOR . ';padding:16px 24px;color:#FFFFFF;font-size:18px;font-weight:bold">'
            . $e(Branding::name()) . '</td></tr>'
            . '<tr><td style="padding:24px">' . $body . '</td></tr>'
            . (Branding::hasOwnName()
                ? '<tr><td style="padding:0 24px 16px;color:#607D8B;font-size:12px">' . $e(Lang::t('branding.powered_by')) . '</td></tr>'
                : '')
            . '</table></td></tr></table></body></html>';
    }

    /** @param array<string, string> $headers */
    /**
     * Removes e-mail addresses from text written to the server log (error
     * messages of mail servers often name the recipient). Rule 12 in
     * CLAUDE.md: the operator should not learn users' addresses from logs.
     */
    public static function scrub(string $text): string
    {
        return (string) preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/u', '[address]', $text);
    }

    private static function log(string $to, string $subject, string $text, array $headers = []): bool
    {
        foreach ($headers as $name => $value) {
            $subject .= ' | ' . $name . ': ' . $value;
        }
        $dir = PSP_STORAGE . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $entry = sprintf("=== %s | To: %s | Subject: %s\n%s\n", gmdate('c'), $to, $subject, $text);
        return file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
