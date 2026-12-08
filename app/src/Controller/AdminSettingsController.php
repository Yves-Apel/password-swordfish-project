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
use Psp\MailConfig;
use Psp\Mail\ImapException;
use Psp\Mail\SystemMailbox;
use Psp\Repository\Pages;
use Psp\Mailer;
use Psp\Request;
use Psp\Response;
use Psp\Security\Limits;
use Psp\Security\Retention;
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
        // Installations from before 1.2.0: try again to move the mail
        // servers into config.php (migration 014 could not write it).
        if (MailConfig::legacyInUse()) {
            MailConfig::moveToConfig();
        }
        $smtp = MailConfig::smtp();
        $imap = MailConfig::imap();
        $this->page('admin/settings', [
            // Never the passwords, only whether one is set.
            'smtp'       => ['pass' => $smtp['pass'] !== ''] + $smtp,
            'imap'       => ['pass' => $imap['pass'] !== ''] + $imap,
            'mailLegacy' => MailConfig::legacyInUse(),
            'mailBlock'  => MailConfig::legacyInUse() ? MailConfig::pasteBlock() : '',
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

    /**
     * Mail commands on or off. The system mailbox itself (IMAP) is set in
     * config.php (see MailConfig), not here.
     */
    public function mailbox(): void
    {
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
        Settings::set('default_lang', in_array($lang, Lang::available(), true) ? $lang : Lang::FALLBACK);
        Settings::set('require_2fa', Request::postBool('require_2fa') ? '1' : '0');
        Settings::set('notes_enabled', Request::postBool('notes_enabled') ? '1' : '0');
        // Retention: only super admins in enterprise mode; a shorter period waits (Security\Retention).
        $result = 'unchanged';
        if (Request::post('retention_days') !== '' && Retention::mayChange($this->user())) {
            $retention = (int) Request::post('retention_days');
            $result = Retention::change($this->user(), in_array($retention, self::RETENTION_CHOICES, true) ? $retention : 0);
        }
        if ($result === 'pending') {
            $at = new \DateTimeImmutable(Settings::get('retention_pending_at'), new \DateTimeZone('UTC'));
            $this->back('/admin/settings', 'warning', 'admin.settings.retention_pending', [
                'days' => Settings::int('retention_pending'),
                'date' => $at->format(Lang::current() === 'de' ? 'd.m.Y H:i' : 'Y-m-d H:i') . ' UTC',
            ]);
        }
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

    /**
     * The sender name of outgoing mails. Server, user, password and sender
     * address are set in config.php (see MailConfig), not here.
     */
    public function mail(): void
    {
        $name = trim(mb_substr(Request::post('smtp_from_name'), 0, 100));
        Settings::set('smtp_from_name', $name !== '' ? $name : 'Password Swordfish Project');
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
