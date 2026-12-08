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
use Psp\Database;
use Psp\Lang;
use Psp\Mailer;
use Psp\Repository\Enterprise;
use Psp\Repository\History;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Url;

/**
 * Enterprise mode (phase 6): the admin page, the user's account setting
 * and the opening of a user's history by a super admin. See
 * Repository\Enterprise.
 */
final class EnterpriseController extends Controller
{
    private const BACK = '/admin/enterprise';

    /** Words typed to confirm switching the mode on or off. */
    public const WORD_ON = 'ENTERPRISE';
    public const WORD_OFF = 'OFF';

    // ------------------------------------------------------------------
    // Users

    /** Account: mail on every access on or off (off only with confirmation). */
    public function notify(): void
    {
        $on = Request::postBool('on');
        if (!$on && !Request::postBool('understood')) {
            $this->back('/account#enterprise', 'error', 'enterprise.notify_error');
        }
        Users::update(Auth::id(), ['enterprise_notify' => $on ? 1 : 0]);
        $this->back('/account#enterprise', $on ? 'success' : 'warning', $on ? 'enterprise.notify_on_done' : 'enterprise.notify_off_done');
    }

    // ------------------------------------------------------------------
    // Admin page

    public function index(): void
    {
        $users = Database::get()->all(
            "SELECT u.id, u.name, u.email, u.role, u.status, u.enterprise_ack_at, e.user_id IS NOT NULL AS has_escrow
             FROM {users} u LEFT JOIN {key_escrow} e ON e.user_id = u.id ORDER BY u.name, u.email",
        );
        $me = $this->user();
        $pending = array_values(array_filter(Enterprise::accessLog(), static fn (array $a): bool => $a['status'] === Enterprise::PENDING));
        $mine = array_values(array_filter(
            Enterprise::accessLog(),
            static fn (array $a): bool => (int) $a['requested_by'] === (int) $me['id'] && $a['status'] === Enterprise::APPROVED
                && ($a['expires_at'] === null || (string) $a['expires_at'] > Users::now()) && !Enterprise::approvalExpired($a),
        ));
        $this->page('admin/enterprise', [
            'title'       => 'enterprise.title',
            'enabled'     => Enterprise::enabled(),
            'canEnable'   => Enterprise::canEnable((int) $me['id']),
            'isSuper'     => Auth::isSuperadmin(),
            'hasKey'      => Enterprise::enabled() && Auth::isSuperadmin()
                && Database::get()->value('SELECT COUNT(*) FROM {enterprise_keys} WHERE user_id = ?', [(int) $me['id']]) > 0,
            'superadmins' => Enterprise::superadmins(),
            'users'       => $users,
            'pending'     => $pending,
            'mine'        => $mine,
            'log'         => Enterprise::accessLog(),
            'events'      => Enterprise::events(),
            'rescues'     => Enterprise::rescues(),
            'fourEyes'    => Enterprise::fourEyes(),
            'keyHolders'  => Enterprise::keyHolders(),
            'actions'     => Enterprise::enabled() ? Enterprise::pendingActions() : [],
        ]);
    }

    public function enable(): void
    {
        $me = $this->user();
        if (Enterprise::enabled()) {
            $this->back(self::BACK, 'error', 'enterprise.error_already_on');
        }
        if (!Enterprise::canEnable((int) $me['id'])) {
            $this->back(self::BACK, 'error', 'enterprise.error_not_empty');
        }
        $this->checkCurrentPassword(self::BACK, 'password', 'enterprise.error_password');
        if (Request::post('confirm_word') !== self::WORD_ON) {
            $this->back(self::BACK, 'error', 'enterprise.error_word');
        }
        $recovery = Enterprise::enable($me, $this->secret());
        $this->page('admin/enterprise-recovery', ['title' => 'enterprise.title', 'recovery' => $recovery]);
    }

    public function disable(): void
    {
        $me = $this->requireSuperadmin();
        $this->checkCurrentPassword(self::BACK, 'password', 'enterprise.error_password');
        if (Request::post('confirm_word') !== self::WORD_OFF) {
            $this->back(self::BACK, 'error', 'enterprise.error_word');
        }
        $this->protectedAction($me, Enterprise::ACTION_DISABLE, null, '#disable');
    }

    /**
     * Carries out an action that needs a second super admin while the
     * four-eyes principle is on: with the company recovery key at once,
     * otherwise as a request the others confirm. Without four-eyes it runs
     * at once and the other super admins are told by mail.
     *
     * @param array<string, mixed> $me
     * @param array<string, mixed>|null $target
     */
    private function protectedAction(array $me, string $type, ?array $target, string $anchor): never
    {
        $recoveryKey = Request::post('company_recovery_key');
        if (Enterprise::actionsNeedApproval()) {
            if ($recoveryKey !== '') {
                $error = Enterprise::executeWithRecoveryKey($me, $type, $target, $recoveryKey);
                if ($error !== null) {
                    $this->back(self::BACK . $anchor, 'error', $error);
                }
                $this->afterAction($me, $type, $target, 'recovery');
            }
            if ($type === Enterprise::ACTION_REMOVE && $target !== null) {
                $error = Enterprise::removeBlocker($me, $target);
                if ($error !== null) {
                    $this->back(self::BACK . $anchor, 'error', $error);
                }
            }
            $id = Enterprise::requestAction($me, $type, $target);
            $this->mailActionRequest($me, Enterprise::action($id) ?? []);
            $this->back(self::BACK . '#actions', 'success', 'enterprise.action_requested');
        }
        $error = Enterprise::execute($me, ['type' => $type, 'target_id' => $target['id'] ?? null]);
        if ($error !== null) {
            $this->back(self::BACK . $anchor, 'error', $error);
        }
        $this->afterAction($me, $type, $target, 'direct');
    }

    /**
     * Mails and the message after a protected action was carried out.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed>|null $target
     */
    private function afterAction(array $actor, string $type, ?array $target, string $how): never
    {
        if ($type === Enterprise::ACTION_DISABLE) {
            $this->mailAll('disabled');
            $this->back(self::BACK, 'success', 'enterprise.disabled_done');
        }
        $this->mailActionDone($actor, $type, $target, $how);
        match ($type) {
            Enterprise::ACTION_FOUR_EYES_OFF => $this->back(self::BACK . '#four-eyes', 'success', 'enterprise.four_eyes_off_done'),
            default => $this->back(self::BACK . '#superadmins', 'success', 'enterprise.superadmin_removed', ['name' => $target !== null ? Enterprise::label($target) : '']),
        };
    }

    /** Confirms a request of another super admin (four-eyes principle). */
    public function approveAction(int $id): void
    {
        $me = $this->requireSuperadmin();
        $row = Enterprise::action($id);
        $error = Enterprise::decideAction($me, $id, true);
        if ($error !== null) {
            $this->back(self::BACK . '#actions', 'error', $error);
        }
        if ($row !== null && $row['type'] === Enterprise::ACTION_DISABLE) {
            $this->mailAll('disabled');
            $this->back(self::BACK, 'success', 'enterprise.disabled_done');
        }
        if ($row !== null) {
            $requester = $row['requested_by'] !== null ? Users::find((int) $row['requested_by']) : null;
            $target = $row['target_id'] !== null ? Users::find((int) $row['target_id']) : null;
            if ($requester !== null) {
                $this->mailActionDone($requester, (string) $row['type'], $target, 'confirmed', $me);
            }
        }
        $this->back(self::BACK . '#actions', 'success', 'enterprise.action_confirmed');
    }

    public function rejectAction(int $id): void
    {
        $error = Enterprise::decideAction($this->requireSuperadmin(), $id, false);
        $error === null
            ? $this->back(self::BACK . '#actions', 'success', 'enterprise.action_rejected')
            : $this->back(self::BACK . '#actions', 'error', $error);
    }

    public function recover(): void
    {
        Enterprise::recover($this->user(), Request::post('recovery_key'))
            ? $this->back(self::BACK, 'success', 'enterprise.recovered')
            : $this->back(self::BACK, 'error', 'enterprise.error_recovery');
    }

    public function addSuperadmin(): void
    {
        $me = $this->requireSuperadmin();
        $target = Users::find((int) Request::post('user_id')) ?? ErrorController::show(404);
        if (!in_array($target['role'], [Users::ROLE_ADMIN, Users::ROLE_SUPERADMIN], true)) {
            $this->back(self::BACK, 'error', 'enterprise.error_not_admin');
        }
        $error = Enterprise::addSuperadmin($me, $this->secret(), $target);
        $error === null
            ? $this->back(self::BACK, 'success', 'enterprise.superadmin_added', ['name' => Enterprise::label($target)])
            : $this->back(self::BACK, 'error', $error);
    }

    public function removeSuperadmin(int $id): void
    {
        $me = $this->requireSuperadmin();
        $target = Users::find($id) ?? ErrorController::show(404);
        // Giving up the own role needs no confirmation (only a remaining key holder).
        if ((int) $target['id'] === (int) $me['id']) {
            $error = Enterprise::removeSuperadmin($me, $target);
            if ($error !== null) {
                $this->back(self::BACK . '#superadmins', 'error', $error);
            }
            $this->mailActionDone($me, Enterprise::ACTION_REMOVE, $target, 'self');
            $this->back('/admin/users', 'success', 'enterprise.stepped_down');
        }
        $error = Enterprise::removeBlocker($me, $target);
        if ($error !== null) {
            $this->back(self::BACK . '#superadmins', 'error', $error);
        }
        $this->protectedAction($me, Enterprise::ACTION_REMOVE, $target, '#superadmins');
    }

    public function fourEyes(): void
    {
        $me = $this->requireSuperadmin();
        $on = Request::postBool('on');
        if ($on) {
            $error = Enterprise::setFourEyes($me, true);
            if ($error !== null) {
                $this->back(self::BACK . '#four-eyes', 'error', $error);
            }
            $this->mailActionDone($me, 'four_eyes_on', null, 'direct');
            $this->back(self::BACK . '#four-eyes', 'success', 'enterprise.four_eyes_on_done');
        }
        if (!Enterprise::fourEyes()) {
            $this->back(self::BACK . '#four-eyes', 'success', 'enterprise.four_eyes_off_done');
        }
        $this->protectedAction($me, Enterprise::ACTION_FOUR_EYES_OFF, null, '#four-eyes');
    }

    /** Asks to open a user's history (with a reason). */
    public function request(): void
    {
        $me = $this->requireSuperadmin();
        $target = Users::find((int) Request::post('user_id')) ?? ErrorController::show(404);
        $result = Enterprise::request($me, $target, Request::post('reason'));
        if (is_string($result)) {
            $this->back(self::BACK . '#open', 'error', $result);
        }
        if (Enterprise::fourEyes()) {
            $this->mailSuperadmins($me, $target);
            $this->back(self::BACK . '#open', 'success', 'enterprise.requested');
        }
        Response::redirect('/admin/enterprise/access/' . $result);
    }

    public function approve(int $id): void
    {
        $error = Enterprise::decide($this->requireSuperadmin(), $id, true);
        $error === null
            ? $this->back(self::BACK . '#open', 'success', 'enterprise.approved')
            : $this->back(self::BACK . '#open', 'error', $error);
    }

    public function reject(int $id): void
    {
        $error = Enterprise::decide($this->requireSuperadmin(), $id, false);
        $error === null
            ? $this->back(self::BACK . '#open', 'success', 'enterprise.rejected')
            : $this->back(self::BACK . '#open', 'error', $error);
    }

    /**
     * Rescues a user's old history after a password reset without recovery
     * key: re-sealed for the user's new key, nothing is shown. Logged, and
     * the user is told by mail.
     */
    public function rescue(int $id): void
    {
        $me = $this->requireSuperadmin();
        $result = Enterprise::rescue($me, $this->secret(), $id, Request::post('reason'));
        if (is_string($result)) {
            $this->back(self::BACK . '#rescue', 'error', $result);
        }
        $target = Users::find($id);
        if ($target !== null) {
            $lang = (string) $target['lang'];
            Mailer::send((string) $target['email'], Lang::t('mail.enterprise.rescued_subject', [], $lang), [
                Lang::t('mail.enterprise.rescued_intro', ['name' => Enterprise::label($me), 'count' => $result], $lang),
                Lang::t('mail.enterprise.access_reason', ['reason' => Request::post('reason')], $lang),
                Lang::t('mail.enterprise.rescued_more', [], $lang),
            ], ['button' => [Lang::t('mail.enterprise.rescued_button', [], $lang), Url::to('/history', [], true)]]);
        }
        $this->back(self::BACK . '#rescue', 'success', 'enterprise.rescued', ['count' => $result]);
    }

    /** Shows a user's history, read only, within the approved time window. */
    public function view(int $id): void
    {
        $me = $this->requireSuperadmin();
        $result = Enterprise::open($me, $this->secret(), $id);
        if (is_string($result)) {
            $this->back(self::BACK . '#open', 'error', $result);
        }
        ['user' => $target, 'secret' => $secret, 'access' => $access] = $result;
        if ($result['first'] && (int) $target['enterprise_notify'] === 1) {
            if ($this->mailAccess($target, $access)) {
                Enterprise::markNotified($id);
            }
        }
        $page = max(1, (int) Request::query('page'));
        $data = History::page((int) $target['id'], $page);
        $public = (string) $target['public_key'];
        foreach ($data['batches'] as &$batch) {
            $batch['label'] = $batch['label_enc'] !== null
                ? (Crypto::open((string) $batch['label_enc'], $secret, $public) ?? '')
                : (string) ($batch['source_label'] ?? '');
            $batch['entries'] = History::revealBatch($target, $secret, (int) $batch['id']) ?? [];
            $used = [];
            foreach ($batch['items'] as $item) {
                $used[(int) $item['id']] = (int) $item['used'] === 1;
            }
            $batch['used'] = $used;
        }
        unset($batch);
        sodium_memzero($secret);
        $this->page('admin/enterprise-history', [
            'title'   => 'enterprise.title',
            'target'  => $target,
            'access'  => $access,
            'batches' => $data['batches'],
            'total'   => $data['total'],
            'page'    => $page,
            'perPage' => History::PER_PAGE,
        ]);
    }

    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function requireSuperadmin(): array
    {
        if (!Auth::isSuperadmin() || !Enterprise::enabled()) {
            ErrorController::show(403);
        }
        return $this->user();
    }

    /** Tells every active user that the mode was switched off. */
    private function mailAll(string $what): void
    {
        $users = Database::get()->all("SELECT * FROM {users} WHERE status = 'active'");
        foreach ($users as $user) {
            $lang = (string) $user['lang'];
            $t = static fn (string $key, array $params = []): string => Lang::t('mail.enterprise.' . $what . '_' . $key, $params, $lang);
            Mailer::send((string) $user['email'], $t('subject'), [$t('intro'), $t('details'), $t('more')], [
                'button' => [$t('button'), Url::to('/account', [], true) . '#enterprise'],
            ]);
        }
    }

    /**
     * Asks the other super admins to confirm a protected action.
     *
     * @param array<string, mixed> $me
     * @param array<string, mixed> $row the request
     */
    private function mailActionRequest(array $me, array $row): void
    {
        foreach (Enterprise::superadmins() as $admin) {
            if ((int) $admin['id'] === (int) $me['id'] || $admin['status'] !== Users::STATUS_ACTIVE) {
                continue;
            }
            $lang = (string) $admin['lang'];
            Mailer::send((string) $admin['email'], Lang::t('mail.enterprise.action_subject', [], $lang), [
                Lang::t('mail.enterprise.action_intro', [
                    'name'   => Enterprise::label($me),
                    'action' => Lang::t('enterprise.action_' . ($row['type'] ?? ''), ['name' => $row['target_label'] ?? ''], $lang),
                ], $lang),
                Lang::t('mail.enterprise.action_more', ['hours' => Enterprise::ACTION_HOURS], $lang),
            ], ['button' => [Lang::t('mail.enterprise.action_button', [], $lang), Url::to('/admin/enterprise', [], true) . '#actions']]);
        }
    }

    /**
     * Tells the other super admins that a protected action was carried out
     * ($how: direct, recovery, confirmed, self).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed>|null $target
     * @param array<string, mixed>|null $confirmer
     */
    private function mailActionDone(array $actor, string $type, ?array $target, string $how, ?array $confirmer = null): void
    {
        foreach (Enterprise::superadmins() as $admin) {
            if ((int) $admin['id'] === (int) $actor['id'] || ($confirmer !== null && (int) $admin['id'] === (int) $confirmer['id'])
                || $admin['status'] !== Users::STATUS_ACTIVE) {
                continue;
            }
            $lang = (string) $admin['lang'];
            $paragraphs = [Lang::t('mail.enterprise.done_intro', [
                'name'   => Enterprise::label($actor),
                'action' => Lang::t('enterprise.action_' . $type, ['name' => $target !== null ? Enterprise::label($target) : ''], $lang),
            ], $lang)];
            $paragraphs[] = match ($how) {
                'recovery'  => Lang::t('mail.enterprise.done_recovery', [], $lang),
                'confirmed' => Lang::t('mail.enterprise.done_confirmed', ['name' => $confirmer !== null ? Enterprise::label($confirmer) : ''], $lang),
                default     => Lang::t('mail.enterprise.done_more', [], $lang),
            };
            Mailer::send((string) $admin['email'], Lang::t('mail.enterprise.done_subject', [], $lang), $paragraphs, [
                'button' => [Lang::t('mail.enterprise.action_button', [], $lang), Url::to('/admin/enterprise', [], true) . '#events'],
            ]);
        }
    }

    /** Four-eyes principle: asks the other super admins to decide. */
    private function mailSuperadmins(array $me, array $target): void
    {
        foreach (Enterprise::superadmins() as $admin) {
            if ((int) $admin['id'] === (int) $me['id'] || (int) $admin['id'] === (int) $target['id']) {
                continue;
            }
            $lang = (string) $admin['lang'];
            Mailer::send((string) $admin['email'], Lang::t('mail.enterprise.request_subject', [], $lang), [
                Lang::t('mail.enterprise.request_intro', ['name' => Enterprise::label($me), 'target' => Enterprise::label($target)], $lang),
                Lang::t('mail.enterprise.request_reason', ['reason' => Request::post('reason')], $lang),
            ], ['button' => [Lang::t('mail.enterprise.request_button', [], $lang), Url::to('/admin/enterprise', [], true) . '#open']]);
        }
    }

    /** Tells the user that their history was opened. */
    private function mailAccess(array $target, array $access): bool
    {
        $lang = (string) $target['lang'];
        $paragraphs = [
            Lang::t('mail.enterprise.access_intro', ['name' => $access['requested_label'], 'minutes' => Enterprise::ACCESS_MINUTES], $lang),
            Lang::t('mail.enterprise.access_reason', ['reason' => $access['reason']], $lang),
        ];
        if ($access['decided_label'] !== null) {
            $paragraphs[] = Lang::t('mail.enterprise.access_approved', ['name' => $access['decided_label']], $lang);
        }
        $paragraphs[] = Lang::t('mail.enterprise.access_more', [], $lang);
        return Mailer::send((string) $target['email'], Lang::t('mail.enterprise.access_subject', [], $lang), $paragraphs, [
            'button' => [Lang::t('mail.enterprise.access_button', [], $lang), Url::to('/account', [], true) . '#enterprise'],
        ]);
    }
}
