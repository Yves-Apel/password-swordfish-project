<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Controller;

use Psp\Crypto;
use Psp\Lang;
use Psp\Mail\ImapException;
use Psp\Mail\SystemMailbox;
use Psp\Repository\Pages;
use Psp\Mailer;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Security\Limits;
use Psp\Settings;
use Psp\Url;

/**
 * Global settings: general options, outgoing mail and the cron job.
 */
final class AdminSettingsController extends Controller
{
    public const RETENTION_CHOICES = [0, 30, 180, 365];

    public function index(): void
    {
        // The page shows the cron password: keep it out of caches.
        Response::noStore();
        $this->page('admin/settings', [
            'languages'  => Lang::names(),
            'retentions' => self::RETENTION_CHOICES,
            'cronUrl'    => Url::to('/cron', [], true),
            'cronLast'   => Settings::get('cron_last_run'),
            'cronUser'   => CronController::user(),
            'cronPass'   => Settings::secret('cron_password'),
            'mailRun'    => json_decode(Settings::get('mail_last_run'), true) ?: null,
        ]);
    }

    /** Public generator (only with an imprint) and the source code link (About page). */
    public function publicSettings(): void
    {
        $url = trim(Request::post('source_url'));
        if ($url !== '' && (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false)) {
            $this->backInline('/admin/settings', 'public-save', 'error', 'admin.public.error_url');
        }
        Settings::set('source_url', $url);
        $on = Request::postBool('public_generator');
        if ($on && !Pages::hasContent(Pages::IMPRINT)) {
            Settings::set('public_generator', '0');
            $this->backInline('/admin/settings', 'public-save', 'warning', 'admin.public.needs_imprint');
        }
        Settings::set('public_generator', $on ? '1' : '0');
        $this->backInline('/admin/settings', 'public-save', 'success', $on ? 'admin.public.saved_on' : 'admin.public.saved_off');
    }

    /** Mail commands: switch and system mailbox (IMAP). */
    public function mailbox(): void
    {
        $port = Request::post('imap_port');
        $address = Request::post('mail_command_address');
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535
            || ($address !== '' && !Users::validEmail($address))) {
            $this->backInline('/admin/settings', 'mailbox-save', 'error', 'admin.mailbox.error');
        }
        $encryption = Request::post('imap_encryption');
        Settings::set('imap_host', Request::post('imap_host'));
        Settings::set('imap_port', $port);
        Settings::set('imap_encryption', $encryption === 'tls' ? 'tls' : 'ssl');
        Settings::set('imap_user', Request::post('imap_user'));
        Settings::set('imap_folder', Request::post('imap_folder') !== '' ? Request::post('imap_folder') : 'INBOX');
        Settings::set('mail_command_address', Users::normalizeEmail($address));
        $password = Request::postRaw('imap_pass');
        if ($password !== '') {
            Settings::setSecret('imap_pass', $password);
        }
        $on = Request::postBool('mail_commands');
        if ($on && !SystemMailbox::configured()) {
            Settings::set('mail_commands', '0');
            $this->backInline('/admin/settings', 'mailbox-save', 'warning', 'admin.mailbox.saved_incomplete');
        }
        Settings::set('mail_commands', $on ? '1' : '0');
        $on
            ? $this->backInline('/admin/settings', 'mailbox-save', 'success', 'admin.mailbox.saved_on')
            : $this->backInline('/admin/settings', 'mailbox-save', 'warning', 'admin.mailbox.saved_off');
    }

    /** Connects to the system mailbox and reports how many mails are waiting. */
    public function mailboxTest(): void
    {
        if (!SystemMailbox::configured()) {
            $this->backInline('/admin/settings', 'mailbox-test', 'error', 'admin.mailbox.test_incomplete');
        }
        try {
            [$mailbox, $info] = SystemMailbox::open();
            $mailbox->logout();
        } catch (ImapException $e) {
            $this->backInline('/admin/settings', 'mailbox-test', 'error', 'admin.mailbox.test_failed', ['error' => $e->getMessage()]);
        }
        Settings::bool('mail_commands')
            ? $this->backInline('/admin/settings', 'mailbox-test', 'success', 'admin.mailbox.test_ok', ['count' => $info['exists']])
            : $this->backInline('/admin/settings', 'mailbox-test', 'warning', 'admin.mailbox.test_ok_off', ['count' => $info['exists']]);
    }

    public function save(): void
    {
        $lang = Request::post('default_lang');
        $retention = (int) Request::post('retention_days');
        Settings::set('default_lang', in_array($lang, Lang::available(), true) ? $lang : Lang::FALLBACK);
        Settings::set('retention_days', (string) (in_array($retention, self::RETENTION_CHOICES, true) ? $retention : 0));
        Settings::set('require_2fa', Request::postBool('require_2fa') ? '1' : '0');
        Settings::set('notes_enabled', Request::postBool('notes_enabled') ? '1' : '0');
        $this->back('/admin/settings', 'success', 'admin.settings.saved');
    }

    /** Rules for sign-in passwords (Security\PasswordPolicy). */
    public function passwordPolicy(): void
    {
        $min = filter_var(Request::post('pw_min_length'), FILTER_VALIDATE_INT, ['options' => [
            'min_range' => \Psp\Security\PasswordPolicy::FLOOR, 'max_range' => \Psp\Security\PasswordPolicy::CEILING,
        ]]);
        if ($min === false) {
            $this->back('/admin/settings#password-policy', 'error', 'policy.error_length', [
                'floor' => \Psp\Security\PasswordPolicy::FLOOR, 'ceiling' => \Psp\Security\PasswordPolicy::CEILING,
            ]);
        }
        Settings::set('pw_min_length', (string) $min);
        foreach (array_keys(\Psp\Security\PasswordPolicy::CLASSES) as $class) {
            Settings::set('pw_require_' . $class, Request::postBool('pw_require_' . $class) ? '1' : '0');
        }
        Settings::set('pw_block_common', Request::postBool('pw_block_common') ? '1' : '0');
        $this->back('/admin/settings#password-policy', 'success', 'policy.saved');
    }

    /** Limits for requests without login (bookmarks, mail commands). */
    public function limits(): void
    {
        foreach (array_keys(Limits::DEFAULTS) as $name) {
            $value = filter_var(Request::post($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
            if ($value !== false) {
                Settings::set($name, (string) $value);
            }
        }
        $this->back('/admin/settings#limits', 'success', 'admin.settings.limits_saved');
    }

    public function mail(): void
    {
        $from = Request::post('smtp_from');
        $encryption = Request::post('smtp_encryption');
        $port = Request::post('smtp_port');
        if (($from !== '' && !Users::validEmail($from)) || !ctype_digit($port)) {
            $this->back('/admin/settings', 'error', 'admin.settings.error_mail');
        }
        Settings::set('smtp_host', Request::post('smtp_host'));
        Settings::set('smtp_port', $port);
        Settings::set('smtp_encryption', in_array($encryption, ['starttls', 'ssl', 'none'], true) ? $encryption : 'starttls');
        Settings::set('smtp_user', Request::post('smtp_user'));
        Settings::set('smtp_from', $from);
        Settings::set('smtp_from_name', Request::post('smtp_from_name'));
        $password = Request::postRaw('smtp_pass');
        if ($password !== '') {
            Settings::setSecret('smtp_pass', $password);
        }
        $this->back('/admin/settings', 'success', 'admin.settings.mail_saved');
    }

    public function testMail(): void
    {
        $user = $this->user();
        $ok = Mailer::send((string) $user['email'], Lang::t('mail.test.subject'), [Lang::t('mail.test.body')]);
        $ok
            ? $this->backInline('/admin/settings', 'mail-test', 'success', 'admin.settings.test_ok', ['email' => $user['email']])
            : $this->backInline('/admin/settings', 'mail-test', 'error', 'admin.settings.test_failed', ['error' => Mailer::$lastError]);
    }

    /** Replaces the cron password with a new random one. */
    public function cron(): void
    {
        CronController::setPassword(Crypto::token(18));
        $this->back('/admin/settings#cron', 'success', 'admin.settings.cron_new_done');
    }

    /** Saves a user name and, if given, a password of the administrator's choice. */
    public function cronCredentials(): void
    {
        $user = trim(Request::post('cron_user'));
        $password = Request::postRaw('cron_password');
        if (!preg_match(self::CRON_USER_PATTERN, $user)) {
            $this->back('/admin/settings#cron', 'error', 'admin.settings.cron_error_user');
        }
        if ($password !== '' && !self::validCronPassword($password)) {
            $this->back('/admin/settings#cron', 'error', 'admin.settings.cron_error_password', ['min' => self::CRON_MIN_PASSWORD]);
        }
        Settings::set('cron_user', $user);
        if ($password !== '') {
            CronController::setPassword($password);
        }
        $this->back('/admin/settings#cron', 'success', 'admin.settings.cron_saved');
    }

    /** Letters, digits, dot, dash and underscore; no colon (HTTP Basic). */
    public const CRON_USER_PATTERN = '/^[A-Za-z0-9._-]{1,64}$/';
    public const CRON_MIN_PASSWORD = 12;

    /** At least 12 printable ASCII characters, no spaces (safe in URLs and cron lines). */
    public static function validCronPassword(string $password): bool
    {
        return strlen($password) >= self::CRON_MIN_PASSWORD && strlen($password) <= 128
            && preg_match('/^[\x21-\x7E]+$/', $password) === 1;
    }
}
