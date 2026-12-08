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

use Psp\Mail\CommandProcessor;
use Psp\Repository\History;
use Psp\Repository\Tokens;
use Psp\Request;
use Psp\Response;
use Psp\Security\Limits;
use Psp\Security\RateLimiter;
use Psp\Settings;

/**
 * Endpoint for the server's cron job (recommended: every minute; mail
 * commands in a later version need it).
 *
 * Authentication: HTTP Basic with user "cron" and the password shown by the
 * installer. Hosts whose cron cannot send Basic credentials may append
 * ?key=<password> instead (less private: the key can appear in logs).
 */
final class CronController
{
    public function run(): void
    {
        if (!$this->authorized()) {
            header('WWW-Authenticate: Basic realm="cron"');
            Response::json(['error' => 'unauthorized'], 401);
        }
        \Psp\Security\Retention::applyDue();
        $result = [
            'history_deleted'  => History::purge(Settings::int('retention_days')),
            'tokens_deleted'   => Tokens::purge(),
            'attempts_deleted' => RateLimiter::purge(),
            'usage_deleted'    => Limits::purge(),
            'login_events_deleted' => \Psp\Repository\LoginEvents::purge(),
        ];
        $this->purgeSessions();
        // Mail commands: read and answer the system mailbox (null = off).
        $mail = CommandProcessor::run();
        if ($mail !== null) {
            $result['mail_answered'] = $mail['answered'];
            $result['mail_ignored'] = $mail['ignored'];
            if ($mail['error'] !== '') {
                $result['mail_error'] = $mail['error'];
            }
        }
        Settings::set('cron_last_run', gmdate('Y-m-d H:i:s'));
        Response::json(['ok' => true] + $result);
    }

    private function authorized(): bool
    {
        $credentials = Request::basicAuth();
        if ($credentials !== null) {
            [$user, $password] = $credentials;
            return hash_equals(self::user(), $user) && self::checkPassword($password);
        }
        $key = Request::query('key');
        return $key !== '' && self::checkPassword($key);
    }

    /** User name for HTTP Basic authentication (default "cron"). */
    public static function user(): string
    {
        $user = Settings::get('cron_user');
        return $user !== '' ? $user : 'cron';
    }

    /**
     * The cron password is stored encrypted with the server key, so
     * administrators can view and copy it. Installations before 0.3.0 only
     * stored a hash; the first successful run moves such a password to the
     * encrypted form.
     */
    private static function checkPassword(string $password): bool
    {
        $stored = Settings::secret('cron_password');
        if ($stored !== '') {
            return hash_equals($stored, $password);
        }
        $hash = Settings::get('cron_password_hash');
        if ($hash === '' || !password_verify($password, $hash)) {
            return false;
        }
        self::setPassword($password);
        return true;
    }

    public static function setPassword(string $password): void
    {
        Settings::setSecret('cron_password', $password);
        Settings::set('cron_password_hash', '');
    }

    /** Removes expired session files in case PHP's own clean-up is off. */
    private function purgeSessions(): void
    {
        foreach (glob(PSP_STORAGE . '/sessions/sess_*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - 43200) {
                @unlink($file);
            }
        }
    }
}
