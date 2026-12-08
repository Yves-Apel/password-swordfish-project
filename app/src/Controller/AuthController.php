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
use Psp\Crypto;
use Psp\Csrf;
use Psp\Lang;
use Psp\Mailer;
use Psp\Repository\BackupCodes;
use Psp\Repository\Tokens;
use Psp\Repository\LoginEvents;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Security\KnownDevice;
use Psp\Security\RateLimiter;
use Psp\Session;
use Psp\Url;

/**
 * Login with optional e-mail code, password reset and invitations.
 *
 * None of the GET pages here create a session or set a cookie.
 */
final class AuthController extends Controller
{
    /** Rate limits: [max attempts, window in seconds]. */
    public const LIMIT_LOGIN_IP = [20, 900];
    public const LIMIT_LOGIN_EMAIL = [8, 900];
    public const LIMIT_CODE = [10, 900];
    private const LIMIT_RESEND = [3, 900];
    public const LIMIT_FORGOT_IP = [5, 3600];
    public const LIMIT_FORGOT_EMAIL = [3, 3600];
    /** Wrong login codes within a day (since the last password change) that block the code login for a day. */
    public const CODE_BLOCK_AFTER = 20;
    public const CODE_BLOCK_SECONDS = 86400;

    // ------------------------------------------------------------------
    // Login
    // ------------------------------------------------------------------

    public function loginForm(): void
    {
        if (Auth::user() !== null) {
            Response::redirect('/');
        }
        $this->publicPage('auth/login', ['email' => '', 'error' => null, 'next' => Url::safeNext(Request::query('next')) ?? '']);
    }

    /** Where to go after a complete login: the requested page or the generator. */
    private function afterLogin(): never
    {
        $next = Url::safeNext((string) Session::get('login_next', '')) ?? '/';
        Session::set('login_next', '');
        Response::redirect($next);
    }

    public function login(): void
    {
        $email = Users::normalizeEmail(Request::post('email'));
        $password = Request::postRaw('password');
        $next = Url::safeNext(Request::post('next')) ?? '';
        $user = $email !== '' ? Users::findByEmail($email) : null;
        $known = $user !== null ? KnownDevice::token($user) : null;
        $ipScope = 'login-ip:' . Request::ipScope();
        // The database finds an account under many spellings of its address
        // ("bób@", invisible characters …), so known accounts are counted by
        // their id and unknown addresses by a loose key. A browser that
        // signed in before has a counter of its own: strangers cannot lock
        // the real user out (KnownDevice).
        $accountScope = self::accountScope($email, $user, $known);
        // Parallel attempts for the same account wait for each other, so
        // sending many requests at once does not pass the limit.
        RateLimiter::lock($accountScope);

        if (RateLimiter::tooMany($ipScope, ...self::LIMIT_LOGIN_IP)
            || RateLimiter::tooMany($accountScope, ...self::LIMIT_LOGIN_EMAIL)
        ) {
            LoginEvents::add($user !== null ? (int) $user['id'] : null, LoginEvents::THROTTLED);
            $this->publicPage('auth/login', ['email' => $email, 'error' => 'login.error_rate', 'next' => $next], 429);
        }

        // Verify against a dummy hash for unknown accounts so that the
        // response time does not reveal whether an address exists.
        $hash = (string) ($user['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$ZjdhWHF3SzFZNG03R0lHeg$/qvtaNPJWCFmmp3SyF4LxnN0/u9QMAyyXEwj8A9r4xM');
        $passwordOk = password_verify($password, $hash);

        // A locked account is named only after the correct password, so the
        // message does not tell strangers that an address exists.
        if ($user !== null && $user['status'] === Users::STATUS_LOCKED && $passwordOk) {
            LoginEvents::add((int) $user['id'], LoginEvents::LOCKED);
            $this->publicPage('auth/login', ['email' => $email, 'error' => 'login.error_locked', 'next' => $next], 403);
        }
        if ($user === null || $user['status'] !== Users::STATUS_ACTIVE || !$passwordOk) {
            LoginEvents::add($user !== null ? (int) $user['id'] : null, LoginEvents::FAILED);
            RateLimiter::hit($ipScope);
            RateLimiter::hit($accountScope);
            $this->publicPage('auth/login', ['email' => $email, 'error' => 'login.error_invalid', 'next' => $next], 401);
        }

        $secret = Crypto::unwrapSecret($password, $user);
        if ($secret === null) {
            $this->publicPage('auth/login', ['email' => $email, 'error' => 'login.error_keys', 'next' => $next], 500);
        }
        if (password_needs_rehash($hash, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            Users::update((int) $user['id'], ['password_hash' => Crypto::hashPassword($password)]);
        }
        RateLimiter::clear($accountScope);

        // Too many wrong login codes: someone knows the password. No new
        // code is sent until a day has passed or the password was changed.
        if (Auth::needsSecondFactor($user) && self::codeBlocked($user)) {
            sodium_memzero($secret);
            LoginEvents::add((int) $user['id'], LoginEvents::THROTTLED);
            $this->publicPage('auth/login', ['email' => $email, 'error' => 'login.error_code_blocked', 'next' => $next], 429);
        }

        Auth::beginLogin($user, $secret);
        sodium_memzero($secret);
        Session::set('login_next', $next);

        if (!Auth::needsSecondFactor($user)) {
            Auth::completeLogin($user);
            $this->afterLogin();
        }
        $sent = $this->sendLoginCode($user);
        Session::set('code_mail_failed', !$sent);
        Response::redirect('/login/code');
    }

    public function codeForm(): void
    {
        $user = Auth::pendingUser();
        if ($user === null) {
            Response::redirect('/login');
        }
        $this->publicPage('auth/code', [
            'mailFailed' => (bool) Session::get('code_mail_failed', false),
            'error'      => null,
            'notice'     => null,
        ]);
    }

    public function code(): void
    {
        $user = Auth::pendingUser();
        if ($user === null || !Csrf::valid()) {
            Response::redirect('/login');
        }
        // Locked (or otherwise changed) while the code was on its way.
        if ($user['status'] !== Users::STATUS_ACTIVE) {
            Auth::logout();
            Response::redirect('/login');
        }
        $scope = 'code:' . $user['id'];
        if (RateLimiter::tooMany($scope, ...self::LIMIT_CODE)) {
            Auth::logout();
            Response::redirect('/login');
        }

        $input = Request::post('code');
        $digits = (string) preg_replace('/\D/', '', $input);
        $ok = false;
        $usedBackup = false;
        if (strlen($digits) === 6 && strlen(preg_replace('/[\s-]/', '', $input) ?? '') === 6) {
            $ok = Tokens::checkLoginCode((int) $user['id'], $digits);
        } elseif ($input !== '') {
            $ok = BackupCodes::use((int) $user['id'], $input);
            $usedBackup = $ok;
        }

        if (!$ok) {
            LoginEvents::add((int) $user['id'], LoginEvents::CODE_FAILED);
            RateLimiter::hit($scope);
            if (self::codeFailures($user) >= self::CODE_BLOCK_AFTER) {
                self::blockCodeLogin($user);
                Auth::logout();
                $this->publicPage('auth/login', ['email' => '', 'error' => 'login.error_code_blocked', 'next' => ''], 429);
            }
            $this->publicPage('auth/code', ['mailFailed' => false, 'error' => 'code.error_invalid', 'notice' => null], 401);
        }

        RateLimiter::clear($scope);
        Auth::completeLogin($user);
        if ($usedBackup) {
            $this->flash('info', 'code.backup_used', ['count' => BackupCodes::remaining((int) $user['id'])]);
        }
        $this->afterLogin();
    }

    public function resendCode(): void
    {
        $user = Auth::pendingUser();
        if ($user === null || !Csrf::valid()) {
            Response::redirect('/login');
        }
        $scope = 'resend:' . $user['id'];
        $notice = 'code.resend_limit';
        if (!RateLimiter::tooMany($scope, ...self::LIMIT_RESEND)) {
            RateLimiter::hit($scope);
            $notice = $this->sendLoginCode($user) ? 'code.resent' : 'code.mail_failed';
        }
        $this->publicPage('auth/code', ['mailFailed' => false, 'error' => null, 'notice' => $notice]);
    }

    /**
     * Signs out. Also with an outdated token (e.g. an old tab after signing
     * in again): signing out must never silently keep the session. The
     * origin check of every POST request still applies.
     */
    public function logout(): void
    {
        Auth::logout();
        Response::redirect('/login');
    }

    /**
     * The counter for wrong passwords: per known device, per account (all
     * spellings of its address together) or per loose address key.
     *
     * @param array<string, mixed>|null $user
     */
    public static function accountScope(string $email, ?array $user, ?string $knownToken): string
    {
        return match (true) {
            $knownToken !== null => 'login-device:' . $knownToken,
            $user !== null       => 'login-user:' . (int) $user['id'],
            default              => 'login-email:' . Users::rateKey($email),
        };
    }

    // ------------------------------------------------------------------
    // Wrong login codes (someone who knows the password guesses codes)
    // ------------------------------------------------------------------

    /** Start of the period that counts: the last day, but not before the last password change. */
    private static function codePeriodStart(array $user): string
    {
        $since = gmdate('Y-m-d H:i:s', time() - self::CODE_BLOCK_SECONDS);
        $changed = (string) ($user['password_changed_at'] ?? '');
        return $changed !== '' && $changed > $since ? $changed : $since;
    }

    /** @param array<string, mixed> $user */
    public static function codeFailures(array $user): int
    {
        return LoginEvents::countSince((int) $user['id'], LoginEvents::CODE_FAILED, self::codePeriodStart($user));
    }

    /** @param array<string, mixed> $user */
    public static function codeBlocked(array $user): bool
    {
        return LoginEvents::countSince((int) $user['id'], LoginEvents::CODE_BLOCKED, self::codePeriodStart($user)) > 0;
    }

    /**
     * Blocks the code login for a day and tells the user once: whoever
     * typed the codes knew the password.
     *
     * @param array<string, mixed> $user
     */
    private static function blockCodeLogin(array $user): void
    {
        if (self::codeBlocked($user)) {
            return;
        }
        LoginEvents::add((int) $user['id'], LoginEvents::CODE_BLOCKED);
        $lang = (string) $user['lang'];
        Mailer::send((string) $user['email'], Lang::t('mail.code_blocked.subject', [], $lang), [
            Lang::t('mail.hello', ['name' => $user['name'] ?: $user['email']], $lang),
            Lang::t('mail.code_blocked.intro', ['count' => self::CODE_BLOCK_AFTER], $lang),
            Lang::t('mail.code_blocked.action', [], $lang),
            Lang::t('mail.code_blocked.not_you', [], $lang),
        ], ['button' => [Lang::t('mail.code_blocked.button', [], $lang), Url::to('/forgot', [], true)]]);
    }

    // ------------------------------------------------------------------
    // Forgotten password
    // ------------------------------------------------------------------

    public function forgotForm(): void
    {
        $this->publicPage('auth/forgot', ['sent' => false, 'error' => null]);
    }

    public function forgot(): void
    {
        $email = Users::normalizeEmail(Request::post('email'));
        $ipScope = 'forgot-ip:' . Request::ip();
        $emailScope = 'forgot-email:' . $email;
        if (RateLimiter::tooMany($ipScope, ...self::LIMIT_FORGOT_IP)
            || RateLimiter::tooMany($emailScope, ...self::LIMIT_FORGOT_EMAIL)
        ) {
            $this->publicPage('auth/forgot', ['sent' => false, 'error' => 'forgot.error_rate'], 429);
        }
        RateLimiter::hit($ipScope);
        RateLimiter::hit($emailScope);

        $user = Users::validEmail($email) ? Users::findByEmail($email) : null;
        if ($user !== null && $user['status'] === Users::STATUS_ACTIVE) {
            // Sent after the answer, so the response time does not tell
            // whether the account exists; the mail is not delayed.
            Response::afterResponse(static fn () => self::sendResetMail($user, false));
        }
        // Same answer whether or not the account exists.
        $this->publicPage('auth/forgot', ['sent' => true, 'error' => null]);
    }

    /** Sends a password reset link. Also used by administrators. */
    public static function sendResetMail(array $user, bool $byAdmin): bool
    {
        $token = Tokens::issue((int) $user['id'], Tokens::RESET);
        $lang = (string) $user['lang'];
        $link = Url::to('/reset', [], true) . '#t=' . $token;
        $intro = $byAdmin ? 'mail.reset.admin_intro' : 'mail.reset.intro';
        return Mailer::send((string) $user['email'], Lang::t('mail.reset.subject', [], $lang), [
            Lang::t('mail.hello', ['name' => $user['name'] ?: $user['email']], $lang),
            Lang::t($intro, [], $lang),
            Lang::t('mail.reset.validity', [], $lang),
            Lang::t('mail.reset.ignore', [], $lang),
        ], ['button' => [Lang::t('mail.reset.button', [], $lang), $link]]);
    }

    public function resetForm(): void
    {
        Response::noStore();
        $this->publicPage('auth/reset', ['error' => null]);
    }

    public function reset(): void
    {
        Response::noStore();
        $token = Tokens::find(Tokens::RESET, Request::post('token'));
        $user = $token !== null ? Users::find((int) $token['user_id']) : null;
        if ($token === null || $user === null || $user['status'] === Users::STATUS_LOCKED) {
            $this->publicPage('auth/reset', ['error' => 'reset.error_token'], 400);
        }

        $password = Request::postRaw('password');
        $error = self::passwordError($password, Request::postRaw('password_confirm'), (string) $user['email'], (string) $user['name']);
        if ($error !== null) {
            $this->publicPage('auth/reset', ['error' => $error], 422);
        }

        $recoveryInput = Request::post('recovery_key');
        $newRecovery = null;
        if (Request::post('choice') === 'key' && $recoveryInput === '') {
            $this->publicPage('auth/reset', ['error' => 'reset.error_key_missing'], 422);
        }
        if ($recoveryInput !== '' && Request::post('choice') !== 'none') {
            $secret = Crypto::unwrapWithRecovery($recoveryInput, (string) ($user['recovery_enc'] ?? ''));
            if ($secret === null) {
                $this->publicPage('auth/reset', ['error' => 'reset.error_recovery'], 422);
            }
            Users::resetWithSecret((int) $user['id'], $secret, $password);
            LoginEvents::add((int) $user['id'], LoginEvents::PASSWORD_RESET);
            sodium_memzero($secret);
        } else {
            if (!Request::postBool('confirm_loss')) {
                $this->publicPage('auth/reset', ['error' => 'reset.error_confirm'], 422);
            }
            $newRecovery = Users::resetWithNewKeys((int) $user['id'], $password);
            LoginEvents::add((int) $user['id'], LoginEvents::PASSWORD_RESET);
        }
        Tokens::consume((int) $token['id']);
        RateLimiter::clear('login-user:' . (int) $user['id']);

        $this->publicPage('auth/secrets', [
            'title'    => 'reset.done_title',
            'intro'    => $newRecovery === null ? 'reset.done_kept'
                : (Users::pendingRescue((int) $user['id']) > 0 ? 'reset.done_rescue' : 'reset.done_new_keys'),
            'recovery' => $newRecovery,
            'codes'    => null,
            'next'     => Url::to('/login'),
        ]);
    }

    // ------------------------------------------------------------------
    // Invitations
    // ------------------------------------------------------------------

    public function inviteForm(): void
    {
        Response::noStore();
        $this->publicPage('auth/invite', ['error' => null, 'name' => '']);
    }

    public function invite(): void
    {
        Response::noStore();
        $token = Tokens::find(Tokens::INVITE, Request::post('token'));
        $user = $token !== null ? Users::find((int) $token['user_id']) : null;
        if ($token === null || $user === null || $user['status'] !== Users::STATUS_INVITED) {
            $this->publicPage('auth/invite', ['error' => 'invite.error_token', 'name' => ''], 400);
        }

        $name = mb_substr(Request::post('name'), 0, 100);
        $password = Request::postRaw('password');
        $error = self::passwordError($password, Request::postRaw('password_confirm'), (string) $user['email'], $name !== '' ? $name : (string) $user['name']);
        if ($error !== null) {
            $this->publicPage('auth/invite', ['error' => $error, 'name' => $name], 422);
        }

        if ($name !== '') {
            Users::update((int) $user['id'], ['name' => $name]);
        }
        $recovery = Users::activate((int) $user['id'], $password);
        $codes = BackupCodes::regenerate((int) $user['id']);
        Tokens::consume((int) $token['id']);

        $this->publicPage('auth/secrets', [
            'title'    => 'invite.done_title',
            'intro'    => 'invite.done_intro',
            'recovery' => $recovery,
            'codes'    => $codes,
            'next'     => Url::to('/login'),
        ]);
    }

    /** Sends (or re-sends) an invitation mail. */
    public static function sendInviteMail(array $user, string $inviterName): bool
    {
        $token = Tokens::issue((int) $user['id'], Tokens::INVITE);
        $lang = (string) $user['lang'];
        $link = Url::to('/invite', [], true) . '#t=' . $token;
        return Mailer::send((string) $user['email'], Lang::t('mail.invite.subject', [], $lang), array_values(array_filter([
            Lang::t('mail.hello', ['name' => $user['name'] ?: $user['email']], $lang),
            Lang::t('mail.invite.intro', ['inviter' => $inviterName], $lang),
            // Sign-in name and password rules, so nobody has to guess.
            Lang::t('mail.invite.login_name', ['email' => (string) $user['email']], $lang),
            Lang::t('mail.invite.password_rules', ['rules' => \Psp\Security\PasswordPolicy::describe($lang)], $lang),
            \Psp\Settings::bool('public_generator')
                ? Lang::t('mail.invite.generator', ['url' => Url::to('/generate', [], true)], $lang)
                : '',
            Lang::t('mail.invite.validity', [], $lang),
            // Enterprise mode: the notice is part of the invitation.
            \Psp\Repository\Enterprise::enabled() ? Lang::t('mail.invite.enterprise', [], $lang) : '',
        ])), ['button' => [Lang::t('mail.invite.button', [], $lang), $link]]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Returns a language key describing the problem, or null if valid.
     * The rules come from Security\PasswordPolicy (set by admins).
     */
    public static function passwordError(string $password, string $confirm, string $email = '', string $name = ''): ?string
    {
        return \Psp\Security\PasswordPolicy::check($password, $confirm, $email, $name);
    }

    private function sendLoginCode(array $user): bool
    {
        $code = Tokens::issueLoginCode((int) $user['id']);
        $lang = (string) $user['lang'];
        return Mailer::send((string) $user['email'], Lang::t('mail.code.subject', [], $lang), [
            Lang::t('mail.code.intro', [], $lang),
            Lang::t('mail.code.validity', [], $lang),
            Lang::t('mail.code.ignore', [], $lang),
        ], ['code' => $code]);
    }
}
