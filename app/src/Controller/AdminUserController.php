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
use Psp\Lang;
use Psp\Mailer;
use Psp\Repository\AdminLog;
use Psp\Repository\Enterprise;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Settings;

/**
 * User administration. Administrators can invite, promote, demote and
 * delete users and send password reset links. They can never see or set
 * another user's password and cannot read anyone's history.
 */
final class AdminUserController extends Controller
{
    public function index(): void
    {
        $this->listPage(['email' => '', 'name' => '', 'role' => Users::ROLE_USER, 'lang' => Settings::get('default_lang')], null);
    }

    /** Renders the user list with the invite form. */
    private function listPage(array $values, ?string $error, int $status = 200): never
    {
        $sort = Request::query('sort', 'name');
        $sort = array_key_exists($sort, Users::SORTS) ? $sort : 'name';
        $dir = Request::query('dir') === 'desc' ? 'desc' : 'asc';
        $users = Users::all($sort, $dir);
        // Why a row cannot be deleted (null = it can), same rule as delete().
        $deleteBlocked = $lockBlocked = [];
        foreach ($users as $u) {
            $deleteBlocked[(int) $u['id']] = self::deleteBlocker($this->user(), $u);
            $lockBlocked[(int) $u['id']] = self::lockBlocker($this->user(), $u);
        }
        $this->page('admin/users', [
            'users'         => $users,
            'deleteBlocked' => $deleteBlocked,
            'lockBlocked'   => $lockBlocked,
            'enterprise'    => Enterprise::enabled(),
            'sort'      => $sort,
            'dir'       => $dir,
            'languages' => Lang::names(),
            'mailReady' => Mailer::configured(),
            'values'    => $values,
            'error'     => $error,
        ], $status);
    }

    public function invite(): void
    {
        $email = Users::normalizeEmail(Request::post('email'));
        $name = mb_substr(Request::post('name'), 0, 100);
        $role = Request::post('role') === Users::ROLE_ADMIN ? Users::ROLE_ADMIN : Users::ROLE_USER;
        $lang = in_array(Request::post('lang'), Lang::available(), true) ? Request::post('lang') : Settings::get('default_lang');

        $error = null;
        if (!Users::validEmail($email)) {
            $error = 'admin.users.error_email';
        } elseif (Users::findByEmail($email) !== null) {
            $error = 'admin.users.error_exists';
        }
        if ($error !== null) {
            $this->listPage(compact('email', 'name', 'role', 'lang'), $error, 422);
        }

        $id = Users::createInvited($email, $name, $role, $lang, Auth::id());
        AdminLog::add($this->user(), 'user_invited', Users::find($id), $role);
        $sent = AuthController::sendInviteMail(Users::find($id), $this->inviterName());
        $sent
            ? $this->back('/admin/users', 'success', 'admin.users.invited', ['email' => $email])
            : $this->back('/admin/users', 'error', 'admin.users.mail_failed', ['email' => $email]);
    }

    public function role(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        // Administrators cannot change their own role; another administrator
        // has to do it. Together with the self-delete rule this means the
        // acting administrator always stays one, so a single remaining
        // account is always an administrator.
        if ($id === Auth::id()) {
            $this->back('/admin/users', 'error', 'admin.users.error_self_role');
        }
        // Super admins are managed on the enterprise page.
        if ($target['role'] === Users::ROLE_SUPERADMIN) {
            $this->back('/admin/users', 'error', 'admin.users.error_superadmin_role');
        }
        $role = Request::post('role') === Users::ROLE_ADMIN ? Users::ROLE_ADMIN : Users::ROLE_USER;
        if ($target['role'] === Users::ROLE_ADMIN && $role === Users::ROLE_USER && self::isLastAdmin($target)) {
            $this->back('/admin/users', 'error', 'admin.users.error_last_admin');
        }
        Users::update($id, ['role' => $role]);
        if ($role !== $target['role']) {
            AdminLog::add($this->user(), 'role_changed', $target, $target['role'] . ' → ' . $role);
        }
        $this->back('/admin/users', 'success', 'admin.users.role_changed');
    }

    public function reset(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        if ($target['status'] !== Users::STATUS_ACTIVE) {
            $this->back('/admin/users', 'error', 'admin.users.error_not_active');
        }
        AdminLog::add($this->user(), 'reset_sent', $target);
        AuthController::sendResetMail($target, true)
            ? $this->back('/admin/users', 'success', 'admin.users.reset_sent', ['email' => $target['email']])
            : $this->back('/admin/users', 'error', 'admin.users.mail_failed', ['email' => $target['email']]);
    }

    public function resendInvite(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        if ($target['status'] !== Users::STATUS_INVITED) {
            $this->back('/admin/users', 'error', 'admin.users.error_not_invited');
        }
        AdminLog::add($this->user(), 'invite_resent', $target);
        AuthController::sendInviteMail($target, $this->inviterName())
            ? $this->back('/admin/users', 'success', 'admin.users.invited', ['email' => $target['email']])
            : $this->back('/admin/users', 'error', 'admin.users.mail_failed', ['email' => $target['email']]);
    }

    /**
     * Locks an account (no sign-in, no bookmarks, no mail commands; data
     * stays). Same rules as for deleting, except that in enterprise mode
     * admins may lock: this is what they do instead of deleting.
     */
    public function lock(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        $blocked = self::lockBlocker($this->user(), $target);
        if ($blocked !== null) {
            $this->back('/admin/users', 'error', $blocked);
        }
        Users::lock($id);
        AdminLog::add($this->user(), 'user_locked', $target);
        if (Enterprise::enabled()) {
            Enterprise::logEvent('user_locked', $this->user(), Enterprise::label($target));
        }
        $this->back('/admin/users', 'success', 'admin.users.locked', ['email' => $target['email']]);
    }

    public function unlock(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        if ($target['status'] !== Users::STATUS_LOCKED) {
            $this->back('/admin/users', 'error', 'admin.users.error_not_locked');
        }
        if (!self::mayManageSuperadmin($this->user(), $target)) {
            $this->back('/admin/users', 'error', 'admin.users.error_superadmin_unlock');
        }
        Users::unlock($id);
        AdminLog::add($this->user(), 'user_unlocked', $target);
        if (Enterprise::enabled()) {
            Enterprise::logEvent('user_unlocked', $this->user(), Enterprise::label($target));
        }
        $this->back('/admin/users', 'success', 'admin.users.unlocked', ['email' => $target['email']]);
    }

    /** The user chooses a new password at the next sign-in (for a reason). */
    public function requirePasswordChange(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        if ($target['status'] !== Users::STATUS_ACTIVE || $id === Auth::id()) {
            $this->back('/admin/users', 'error', 'admin.users.error_not_active');
        }
        if (!self::mayManageSuperadmin($this->user(), $target)) {
            $this->back('/admin/users', 'error', 'admin.users.error_superadmin_pw_change');
        }
        $on = Request::post('required') !== '0';
        Users::requirePasswordChange($id, $on);
        AdminLog::add($this->user(), $on ? 'password_change_required' : 'password_change_cancelled', $target);
        $this->back('/admin/users', 'success', $on ? 'admin.users.pw_change_set' : 'admin.users.pw_change_cancelled', ['email' => $target['email']]);
    }

    /** Confirmation page for deleting a user (used when JavaScript is off). */
    public function confirmDelete(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        $blocked = self::deleteBlocker($this->user(), $target);
        if ($blocked !== null) {
            $this->back('/admin/users', 'error', $blocked);
        }
        $this->page('admin/user-delete', ['target' => $target, 'enterprise' => Enterprise::enabled()]);
    }

    public function delete(int $id): void
    {
        $target = Users::find($id) ?? ErrorController::show(404);
        $blocked = self::deleteBlocker($this->user(), $target);
        if ($blocked !== null) {
            $this->back('/admin/users', 'error', $blocked);
        }
        if (Users::normalizeEmail(Request::post('confirm_email')) !== $target['email']) {
            $this->back('/admin/users', 'error', 'admin.users.error_confirm');
        }
        AdminLog::add($this->user(), 'user_deleted', $target);
        // Enterprise mode: every deletion is recorded (the history of the
        // account is gone afterwards, also for the company).
        if (Enterprise::enabled()) {
            Enterprise::logEvent(
                $target['role'] === Users::ROLE_SUPERADMIN ? 'superadmin_deleted' : 'user_deleted',
                $this->user(),
                Enterprise::label($target),
            );
        }
        Users::delete($id);
        // A super admin left: the company key is changed with the copy of
        // the signed-in super admin (or marked as pending), see Enterprise::rotate().
        if ($target['role'] === Users::ROLE_SUPERADMIN && Enterprise::enabled()) {
            Enterprise::afterSuperadminLeft($this->user(), $target, ['user' => $this->user(), 'secret' => $this->secret()]);
            EnterpriseController::mailSuperadminDeleted($this->user(), $target);
            if (Enterprise::rotationPending() !== '') {
                $this->back('/admin/users', 'warning', 'admin.users.deleted_key_pending', ['email' => $target['email']]);
            }
        }
        $this->back('/admin/users', 'success', 'admin.users.deleted', ['email' => $target['email']]);
    }

    /**
     * Unlocking a super admin or asking them for a new password is up to
     * super admins (a super admin locked by another one stays locked until
     * a super admin decides otherwise; same rule as for locking).
     *
     * @param array<string, mixed> $viewer
     * @param array<string, mixed> $target
     */
    public static function mayManageSuperadmin(array $viewer, array $target): bool
    {
        return $target['role'] !== Users::ROLE_SUPERADMIN || $viewer['role'] === Users::ROLE_SUPERADMIN;
    }

    private static function isLastAdmin(array $target): bool
    {
        return $target['status'] === Users::STATUS_ACTIVE && Users::countAdmins() <= 1;
    }

    /**
     * Why $viewer may not lock $target, as a text key; null when allowed.
     * Like deleting, but admins may lock in enterprise mode.
     *
     * @param array<string, mixed> $viewer
     * @param array<string, mixed> $target
     */
    public static function lockBlocker(array $viewer, array $target): ?string
    {
        if ((int) $target['id'] === (int) $viewer['id']) {
            return 'admin.users.error_self_lock';
        }
        if ($target['status'] !== Users::STATUS_ACTIVE) {
            return 'admin.users.error_not_active';
        }
        if ($target['role'] !== Users::ROLE_USER && self::isLastAdmin($target)) {
            return 'admin.users.error_last_admin';
        }
        if ($target['role'] === Users::ROLE_SUPERADMIN
            && ($viewer['role'] !== Users::ROLE_SUPERADMIN || count(Enterprise::superadmins()) <= 1)) {
            return 'admin.users.error_superadmin_lock';
        }
        return null;
    }

    /**
     * Why $viewer may not delete $target, as a text key; null when allowed.
     * - nobody deletes their own account here (another admin has to);
     * - the last admin stays;
     * - enterprise mode: only super admins delete accounts, so that an
     *   admin cannot make a history disappear that the company may need;
     * - super admins are deleted only by another super admin, never the last.
     *
     * @param array<string, mixed> $viewer
     * @param array<string, mixed> $target
     */
    public static function deleteBlocker(array $viewer, array $target): ?string
    {
        if ((int) $target['id'] === (int) $viewer['id']) {
            return 'admin.users.error_self_delete';
        }
        if ($target['role'] !== Users::ROLE_USER && self::isLastAdmin($target)) {
            return 'admin.users.error_last_admin';
        }
        $viewerIsSuper = $viewer['role'] === Users::ROLE_SUPERADMIN;
        if ($target['role'] === Users::ROLE_SUPERADMIN && (!$viewerIsSuper || count(Enterprise::superadmins()) <= 1)) {
            return 'admin.users.error_superadmin_delete';
        }
        // The last copy of the company key must not go with the account
        // (same rule as for removing a super admin on the enterprise page).
        if ($target['role'] === Users::ROLE_SUPERADMIN && Enterprise::enabled() && Enterprise::hasKey((int) $target['id'])
            && Enterprise::keyHoldersExcept((int) $target['id']) < 1) {
            return 'admin.users.error_superadmin_last_key';
        }
        // With the four-eyes principle, a super admin leaves through the
        // enterprise page ("remove", confirmed by a second super admin).
        if ($target['role'] === Users::ROLE_SUPERADMIN && Enterprise::fourEyes()) {
            return 'admin.users.error_superadmin_delete_four_eyes';
        }
        if (Enterprise::enabled() && !$viewerIsSuper) {
            return 'admin.users.error_enterprise_delete';
        }
        return null;
    }

    private function inviterName(): string
    {
        $me = $this->user();
        return (string) ($me['name'] !== '' ? $me['name'] : $me['email']);
    }
}
