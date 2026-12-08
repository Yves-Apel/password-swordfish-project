<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Security;

use Psp\Database;
use Psp\Lang;
use Psp\Mailer;
use Psp\Repository\Enterprise;
use Psp\Settings;
use Psp\Url;

/**
 * How long histories are kept (setting retention_days, applied by the cron
 * job). Deleting old entries cannot be undone, so a shorter period does not
 * apply at once: it waits WAIT_DAYS, and all administrators are told by
 * mail, so that a change by mistake or with bad intent can be taken back
 * in time. A longer period (or "keep forever") applies at once.
 * In enterprise mode only super admins change the period.
 */
final class Retention
{
    public const WAIT_DAYS = 7;

    /** Who may change the period: everybody with the admin role, in enterprise mode only super admins. */
    public static function mayChange(array $user): bool
    {
        return !Enterprise::enabled() || $user['role'] === \Psp\Repository\Users::ROLE_SUPERADMIN;
    }

    /** True when $new deletes more than $current (0 = keep forever). */
    public static function isShorter(int $current, int $new): bool
    {
        return $new > 0 && ($current === 0 || $new < $current);
    }

    /**
     * Applies a new period chosen by an administrator. Returns 'unchanged',
     * 'applied' or 'pending' (shorter: waits, mails sent).
     *
     * @param array<string, mixed> $actor
     */
    public static function change(array $actor, int $new): string
    {
        $current = Settings::int('retention_days');
        $pending = Settings::get('retention_pending');
        if ($new === $current) {
            if ($pending !== '') {
                self::clearPending(); // back to the old value: nothing waits any more
                return 'applied';
            }
            return 'unchanged';
        }
        if (!self::isShorter($current, $new)) {
            Settings::set('retention_days', (string) $new);
            self::clearPending();
            return 'applied';
        }
        if ($pending === (string) $new) {
            return 'pending'; // already waiting, the date stays
        }
        $at = gmdate('Y-m-d H:i:s', time() + self::WAIT_DAYS * 86400);
        Settings::set('retention_pending', (string) $new);
        Settings::set('retention_pending_at', $at);
        self::mailAdmins($actor, $new, $at);
        return 'pending';
    }

    /** Called by the cron job before cleaning up: a waiting period whose date has come applies. */
    public static function applyDue(): void
    {
        $pending = Settings::get('retention_pending');
        $at = Settings::get('retention_pending_at');
        if ($pending !== '' && $at !== '' && $at <= gmdate('Y-m-d H:i:s')) {
            Settings::set('retention_days', $pending);
            self::clearPending();
        }
    }

    private static function clearPending(): void
    {
        Settings::set('retention_pending', '');
        Settings::set('retention_pending_at', '');
    }

    /** @param array<string, mixed> $actor */
    private static function mailAdmins(array $actor, int $days, string $at): void
    {
        $admins = Database::get()->all("SELECT * FROM {users} WHERE status = 'active' AND role IN ('admin', 'superadmin')");
        foreach ($admins as $admin) {
            $lang = (string) $admin['lang'];
            $name = trim((string) $actor['name']) !== '' ? $actor['name'] . ' (' . $actor['email'] . ')' : (string) $actor['email'];
            Mailer::send((string) $admin['email'], Lang::t('mail.retention.subject', [], $lang), [
                Lang::t('mail.retention.intro', ['name' => $name, 'days' => $days, 'date' => gmdate('d.m.Y H:i', (int) strtotime($at . ' UTC')) . ' UTC'], $lang),
                Lang::t('mail.retention.undo', [], $lang),
            ], ['button' => [Lang::t('mail.retention.button', [], $lang), Url::to('/admin/settings', [], true)]]);
        }
    }
}
