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

use Psp\Auth;
use Psp\Config;
use Psp\Crypto;
use Psp\Lang;
use Psp\Mail\SystemMailbox;
use Psp\Repository\MailSenders;
use Psp\Repository\BackupCodes;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Settings;
use Psp\Url;

/**
 * The user's own account: name, language, password, two-factor login,
 * emergency codes, recovery key and sessions.
 */
final class AccountController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        $this->page('account/index', [
            'languages'       => Lang::names(),
            'backupRemaining' => BackupCodes::remaining((int) $user['id']),
            // Super admins always use the second factor (enterprise mode).
            'require2fa'      => Settings::bool('require_2fa') || $user['role'] === Users::ROLE_SUPERADMIN,
            'disabled2fa'     => Config::get('security.disable_2fa', false) === true,
            'error'           => null,
            'mailActive'      => SystemMailbox::active(),
            'mailAddress'     => SystemMailbox::address(),
            'senders'         => MailSenders::forUser($user, $this->secret()),
        ]);
    }

    public function update(): void
    {
        $user = $this->user();
        $name = mb_substr(Request::post('name'), 0, 100);
        $lang = Request::post('lang');
        if (!in_array($lang, Lang::available(), true)) {
            $lang = (string) $user['lang'];
        }
        Users::update((int) $user['id'], [
            'name'           => $name,
            'lang'           => $lang,
            'show_passwords' => Request::postBool('show_passwords') ? 1 : 0,
        ]);
        Lang::set($lang);
        $this->back('/account', 'success', 'account.saved');
    }

    /** Page shown after sign-in when an admin requires a new password. */
    public function passwordChange(): void
    {
        if ((int) $this->user()['must_change_password'] !== 1) {
            Response::redirect('/account');
        }
        $this->page('account/password-change', ['title' => 'force_pw.title']);
    }

    public function password(): void
    {
        $user = $this->user();
        $secret = $this->secret();
        $back = (int) $user['must_change_password'] === 1 ? '/account/password-change' : '/account';
        $this->checkCurrentPassword($back);
        $new = Request::postRaw('password');
        $error = AuthController::passwordError($new, Request::postRaw('password_confirm'), (string) $user['email'], (string) $user['name']);
        if ($error !== null) {
            $this->back($back, 'error', $error, \Psp\Security\PasswordPolicy::params());
        }
        if (hash_equals(Request::postRaw('current_password'), $new)) {
            $this->back($back, 'error', 'force_pw.error_same');
        }
        Users::changePassword((int) $user['id'], $secret, $new);
        \Psp\Repository\LoginEvents::add((int) $user['id'], \Psp\Repository\LoginEvents::PASSWORD_CHANGED);
        // Other sessions are now signed out; keep this one.
        $fresh = Users::find((int) $user['id']);
        Auth::refreshSessionVersion((int) $fresh['session_version']);
        // Other browsers are no longer "known"; this one stays known.
        \Psp\Security\KnownDevice::remember($fresh);
        Auth::storeSecret($secret);
        sodium_memzero($secret);
        $this->back('/account', 'success', 'account.password_changed');
    }

    public function twofa(): void
    {
        $user = $this->user();
        if (Settings::bool('require_2fa')) {
            $this->back('/account', 'error', 'account.error_2fa_required');
        }
        if ($user['role'] === Users::ROLE_SUPERADMIN) {
            $this->back('/account', 'error', 'enterprise.error_2fa_super');
        }
        $enable = Request::postBool('enabled');
        if (!$enable) {
            // Switching the second factor off needs the password.
            $this->checkCurrentPassword('/account');
        }
        Users::update((int) $user['id'], ['twofa_enabled' => $enable ? 1 : 0]);
        $this->back('/account', 'success', $enable ? 'account.2fa_on' : 'account.2fa_off');
    }

    public function backupCodes(): void
    {
        Response::noStore();
        $this->checkCurrentPassword('/account');
        $codes = BackupCodes::regenerate((int) $this->user()['id']);
        $this->page('account/secrets', [
            'title'    => 'account.codes_title',
            'intro'    => 'account.codes_intro',
            'recovery' => null,
            'codes'    => $codes,
            'next'     => Url::to('/account'),
        ]);
    }

    public function recovery(): void
    {
        Response::noStore();
        $this->checkCurrentPassword('/account');
        $user = $this->user();
        $secret = $this->secret();
        $recovery = Users::newRecoveryKey((int) $user['id'], $secret);
        sodium_memzero($secret);
        $this->page('account/secrets', [
            'title'    => 'account.recovery_title',
            'intro'    => 'account.recovery_intro',
            'recovery' => $recovery,
            'codes'    => null,
            'next'     => Url::to('/account'),
        ]);
    }

    /**
     * Checks a recovery key the user typed in, so they know before they
     * need it that the key they kept works. Nothing changes.
     */
    public function recoveryCheck(): void
    {
        $user = $this->user();
        $ok = Crypto::unwrapWithRecovery(Request::post('recovery_key'), (string) ($user['recovery_enc'] ?? '')) !== null;
        $this->backInline('/account', 'recovery-check', $ok ? 'success' : 'error', $ok ? 'account.recovery_check_ok' : 'account.recovery_check_fail');
    }

    /** Signs out every other session of this user. */
    public function sessions(): void
    {
        $version = Users::bumpSessionVersion((int) $this->user()['id']);
        Auth::refreshSessionVersion($version);
        \Psp\Security\KnownDevice::remember(['session_version' => $version] + $this->user());
        $this->back('/account', 'success', 'account.sessions_done');
    }

    // ------------------------------------------------------------------
    // Own data (GDPR): export and delete
    // ------------------------------------------------------------------

    /** GET /account/export: everything stored about this account, as JSON. */
    public function export(): void
    {
        $data = \Psp\Repository\DataExport::build((int) $this->user()['id']);
        Response::noStore();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . \Psp\Repository\DataExport::fileName() . '"');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Why the user may not delete their own account, as a text key; null
     * when allowed. In enterprise mode only super admins delete accounts
     * (the company may have to keep the history); the last admin stays.
     *
     * @param array<string, mixed> $user
     */
    public static function selfDeleteBlocker(array $user): ?string
    {
        if (\Psp\Repository\Enterprise::enabled()) {
            return 'account.delete_blocked_enterprise';
        }
        if ($user['role'] !== Users::ROLE_USER && Users::countAdmins() <= 1) {
            return 'account.delete_blocked_last_admin';
        }
        return null;
    }

    /** POST /account/delete: deletes the own account with all its data. */
    public function deleteSelf(): void
    {
        $user = $this->user();
        $blocked = self::selfDeleteBlocker($user);
        if ($blocked !== null) {
            $this->back('/account#own-data', 'error', $blocked);
        }
        $this->checkCurrentPassword('/account#own-data');
        $word = Lang::t('account.delete_word');
        if (mb_strtolower(trim(Request::post('confirm_word'))) !== mb_strtolower($word)) {
            $this->back('/account#own-data', 'error', 'account.delete_error_word', ['word' => $word]);
        }
        // Recorded without name or address: the account asked to be erased.
        \Psp\Repository\AdminLog::add(null, 'account_self_deleted', null, (string) $user['role']);
        Users::delete((int) $user['id']);
        \Psp\Auth::logout();
        $this->publicPage('account/deleted', ['title' => 'account.deleted_title', 'hideLang' => true]);
    }
}
