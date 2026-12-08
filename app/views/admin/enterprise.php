<?php
/**
 * Password Swordfish Project
 *
 * Enterprise mode: switch on/off, super admins, four-eyes principle,
 * opening a user's history, logs.
 *
 * @var bool $enabled
 * @var bool $canEnable  only while the logged-in admin is the only account
 * @var bool $isSuper  the logged-in user is a super admin
 * @var bool $hasKey   … and holds the company key
 * @var list<array<string, mixed>> $superadmins
 * @var list<array<string, mixed>> $users
 * @var list<array<string, mixed>> $pending  requests waiting for approval
 * @var list<array<string, mixed>> $mine     own approved, still valid accesses
 * @var list<array<string, mixed>> $log
 * @var list<array<string, mixed>> $events
 * @var list<array<string, mixed>> $rescues  old histories waiting for a rescue
 * @var bool $fourEyes
 * @var int $keyHolders
 * @var list<array<string, mixed>> $actions  protected actions waiting for a second super admin
 * @var string $rotationPending  since when a change of the company key is pending ('' if none)
 * @var list<string> $rotationPendingFor  super admins who left since then
 * @var string $keyRotatedAt  last change of the company key ('' if never)
 * @var string $recoveryState  see Enterprise::recoveryState()
 * @var array<string, mixed> $user
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Controller\EnterpriseController;
use Psp\Csrf;
use Psp\Settings;
use Psp\View;

$meId = (int) $user['id'];
// With the four-eyes principle, protected actions need a second super admin
// or the company recovery key (optional field in each of these forms).
$recoveryField = static function (string $id) use ($fourEyes): string {
    if (!$fourEyes) {
        return '';
    }
    return '<div class="field"><label for="' . $id . '">' . View::t('enterprise.action_recovery_label') . '</label>'
        . '<input type="text" id="' . $id . '" name="company_recovery_key" class="mono" autocomplete="off" spellcheck="false">'
        . '<p class="hint">' . View::t('enterprise.action_recovery_hint') . '</p></div>';
};
?>
<div class="page-head">
    <h1><?= View::t('enterprise.title') ?></h1>
    <a class="btn btn-outline" href="<?= View::url('/admin/audit') ?>"><?= View::icon('fact_check') ?><?= View::t('audit.title') ?></a>
</div>

<div class="status-box <?= $enabled ? 'is-on' : 'is-off' ?>" role="status">
    <?= View::icon($enabled ? 'shield' : 'info') ?>
    <div>
        <strong><?= View::t($enabled ? 'enterprise.status_on' : 'enterprise.status_off') ?></strong>
        <p class="small"><?= $enabled
            ? View::tHtml('enterprise.status_on_since', [], ['date' => View::date(Settings::get('enterprise_since'))])
            : View::t('enterprise.status_off_hint') ?></p>
    </div>
</div>
<?php if ($enabled): ?>
    <p class="small muted"><?= View::t('enterprise.legal_short') ?></p>
<?php endif; ?>

<?php if (!$enabled): ?>
<div class="card">
    <div class="card-title"><?= View::icon('shield') ?><h2><?= View::t('enterprise.what_title') ?></h2></div>
    <p><?= View::t('enterprise.what_intro') ?></p>
    <ul class="list-plain small">
        <li><?= View::t('enterprise.what_1') ?></li>
        <li><?= View::t('enterprise.what_2') ?></li>
        <li><?= View::t('enterprise.what_3') ?></li>
        <li><?= View::t('enterprise.what_4') ?></li>
        <li><?= View::t('enterprise.what_5') ?></li>
    </ul>
    <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('enterprise.legal_hint') ?></p></div>
    <?php if (!$canEnable): ?>
        <div class="status-box is-off" role="status">
            <?= View::icon('lock') ?>
            <div><strong><?= View::t('enterprise.locked_title') ?></strong><p class="small"><?= View::t('enterprise.locked_text') ?></p></div>
        </div>
    <?php else: ?>
    <details>
        <summary class="btn"><?= View::icon('shield') ?><?= View::t('enterprise.enable') ?></summary>
        <form method="post" action="<?= View::url('/admin/enterprise/enable') ?>" class="confirm-box" data-inline>
            <?= Csrf::field() ?>
            <p class="small"><?= View::t('enterprise.enable_confirm') ?></p>
            <div class="field">
                <label for="ent-password"><?= View::t('enterprise.your_password') ?></label>
                <input type="password" id="ent-password" name="password" autocomplete="current-password" required>
            </div>
            <div class="field">
                <label for="ent-word"><?= View::t('enterprise.type_word', ['word' => EnterpriseController::WORD_ON]) ?></label>
                <input type="text" id="ent-word" name="confirm_word" autocomplete="off" required
                       placeholder="<?= EnterpriseController::WORD_ON ?>" data-confirm-word="<?= EnterpriseController::WORD_ON ?>">
            </div>
            <button type="submit" class="btn btn-danger"><?= View::t('enterprise.enable') ?></button>
        </form>
    </details>
    <?php endif; ?>
</div>
<?php return; endif; ?>

<?php if ($isSuper && $rotationPending !== ''): ?>
<div class="alert alert-warning" role="alert">
    <?= View::icon('warning') ?>
    <div>
        <p><strong><?= View::t('enterprise.key_pending_title') ?></strong></p>
        <p class="small"><?= View::t('enterprise.key_pending_text', ['names' => implode(', ', $rotationPendingFor)]) ?></p>
        <?php if ($hasKey): ?>
            <form method="post" action="<?= View::url('/admin/enterprise/rotate') ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="btn"><?= View::icon('refresh') ?><?= View::t('enterprise.key_rotate_now') ?></button>
            </form>
        <?php else: ?>
            <p class="small"><?= View::t('enterprise.key_pending_no_key') ?></p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if (!$isSuper || !$hasKey): ?>
<div class="card">
    <div class="card-title"><?= View::icon('key') ?><h2><?= View::t('enterprise.recover_title') ?></h2></div>
    <p class="small"><?= View::t($isSuper ? 'enterprise.recover_intro_super' : 'enterprise.recover_intro') ?></p>
    <form method="post" action="<?= View::url('/admin/enterprise/recover') ?>">
        <?= Csrf::field() ?>
        <div class="field">
            <label for="ent-recovery"><?= View::t('enterprise.recovery_label') ?></label>
            <input type="text" id="ent-recovery" name="recovery_key" class="mono" autocomplete="off" required>
        </div>
        <button type="submit" class="btn btn-outline"><?= View::t('enterprise.recover') ?></button>
    </form>
</div>
<?php endif; ?>

<?php if ($isSuper && $actions !== []): ?>
<div class="card" id="actions">
    <div class="card-title"><?= View::icon('visibility') ?><h2><?= View::t('enterprise.actions_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.actions_intro', ['hours' => \Psp\Repository\Enterprise::ACTION_HOURS]) ?></p>
    <ul class="list">
        <?php foreach ($actions as $a): ?>
            <li class="row">
                <div class="grow">
                    <strong><?= View::t('enterprise.action_' . $a['type'], ['name' => $a['target_label']]) ?></strong>
                    <div class="small muted"><?= View::tHtml('enterprise.requested_by', ['name' => $a['requested_label']], ['date' => View::date($a['created_at'])]) ?></div>
                </div>
                <?php if ((int) $a['requested_by'] !== $meId && $hasKey): ?>
                    <form method="post" action="<?= View::url('/admin/enterprise/actions/' . (int) $a['id'] . '/approve') ?>">
                        <?= Csrf::field() ?><button type="submit" class="btn"><?= View::t('enterprise.action_confirm') ?></button>
                    </form>
                    <form method="post" action="<?= View::url('/admin/enterprise/actions/' . (int) $a['id'] . '/reject') ?>">
                        <?= Csrf::field() ?><button type="submit" class="btn btn-outline"><?= View::t('enterprise.reject') ?></button>
                    </form>
                <?php else: ?>
                    <span class="chip"><?= View::t('enterprise.waiting') ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php if ($isSuper && $hasKey): ?>
<div class="card" id="open">
    <div class="card-title"><?= View::icon('visibility') ?><h2><?= View::t('enterprise.open_title') ?></h2></div>
    <p class="small"><?= View::t($fourEyes ? 'enterprise.open_intro_four_eyes' : 'enterprise.open_intro', ['minutes' => \Psp\Repository\Enterprise::ACCESS_MINUTES]) ?></p>
    <form method="post" action="<?= View::url('/admin/enterprise/access') ?>">
        <?= Csrf::field() ?>
        <div class="field">
            <label for="ent-user"><?= View::t('enterprise.open_user') ?></label>
            <select id="ent-user" name="user_id" required>
                <?php foreach ($users as $u): ?>
                    <?php if ((int) $u['has_escrow'] === 1 && (int) $u['id'] !== $meId): ?>
                        <option value="<?= (int) $u['id'] ?>"><?= View::e(trim($u['name']) !== '' ? $u['name'] . ' (' . $u['email'] . ')' : $u['email']) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="ent-reason"><?= View::t('enterprise.reason') ?></label>
            <textarea id="ent-reason" name="reason" rows="3" maxlength="1000" required></textarea>
            <p class="hint"><?= View::t('enterprise.reason_hint') ?></p>
        </div>
        <button type="submit" class="btn"><?= View::icon('visibility') ?><?= View::t($fourEyes ? 'enterprise.request' : 'enterprise.open') ?></button>
    </form>

    <?php if ($mine !== []): ?>
        <div class="card-section">
            <h3><?= View::t('enterprise.mine_title') ?></h3>
            <ul class="list">
                <?php foreach ($mine as $a): ?>
                    <li class="row">
                        <div class="grow"><strong><?= View::e($a['target_label']) ?></strong>
                            <div class="small muted"><?= View::e($a['reason']) ?></div></div>
                        <a class="btn btn-outline" href="<?= View::url('/admin/enterprise/access/' . (int) $a['id']) ?>"><?= View::t('enterprise.view') ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($pending !== []): ?>
        <div class="card-section">
            <h3><?= View::t('enterprise.pending_title') ?></h3>
            <ul class="list">
                <?php foreach ($pending as $a): ?>
                    <li class="row">
                        <div class="grow">
                            <strong><?= View::e($a['target_label']) ?></strong>
                            <div class="small muted"><?= View::tHtml('enterprise.requested_by', ['name' => $a['requested_label']], ['date' => View::date($a['created_at'])]) ?></div>
                            <div class="small"><?= View::e($a['reason']) ?></div>
                        </div>
                        <?php if ((int) $a['requested_by'] !== $meId && (int) $a['target_id'] !== $meId): ?>
                            <form method="post" action="<?= View::url('/admin/enterprise/access/' . (int) $a['id'] . '/approve') ?>">
                                <?= Csrf::field() ?><button type="submit" class="btn"><?= View::t('enterprise.approve') ?></button>
                            </form>
                            <form method="post" action="<?= View::url('/admin/enterprise/access/' . (int) $a['id'] . '/reject') ?>">
                                <?= Csrf::field() ?><button type="submit" class="btn btn-outline"><?= View::t('enterprise.reject') ?></button>
                            </form>
                        <?php else: ?>
                            <span class="chip"><?= View::t('enterprise.waiting') ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php if ($rescues !== []): ?>
<div class="card" id="rescue">
    <div class="card-title"><?= View::icon('settings_backup_restore') ?><h2><?= View::t('enterprise.rescue_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.rescue_intro') ?></p>
    <ul class="list">
        <?php foreach ($rescues as $r): ?>
            <li>
                <div class="row">
                    <div class="grow"><strong><?= View::e(\Psp\Repository\Enterprise::label($r)) ?></strong>
                        <div class="small muted"><?= View::tHtml('enterprise.rescue_since', ['count' => (int) $r['entries']], ['date' => View::date($r['rescue_since'])]) ?></div></div>
                </div>
                <?php if ((int) $r['id'] !== $meId): ?>
                <form method="post" action="<?= View::url('/admin/enterprise/rescue/' . (int) $r['id']) ?>" class="card-section">
                    <?= Csrf::field() ?>
                    <div class="field">
                        <label for="rescue-reason-<?= (int) $r['id'] ?>"><?= View::t('enterprise.reason') ?></label>
                        <input type="text" id="rescue-reason-<?= (int) $r['id'] ?>" name="reason" maxlength="500" required
                               placeholder="<?= View::t('enterprise.rescue_reason_placeholder') ?>">
                    </div>
                    <button type="submit" class="btn"><?= View::icon('settings_backup_restore') ?><?= View::t('enterprise.rescue') ?></button>
                </form>
                <?php else: ?>
                <p class="small muted"><?= View::t('enterprise.error_rescue_self') ?></p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($isSuper): ?>
<div class="card" id="company-key">
    <div class="card-title"><?= View::icon('key') ?><h2><?= View::t('enterprise.key_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.key_intro') ?></p>
    <p class="small muted"><?= $keyRotatedAt !== ''
        ? View::tHtml('enterprise.key_rotated_at', [], ['date' => View::date($keyRotatedAt)])
        : View::t('enterprise.key_never_rotated') ?></p>
    <?php if ($hasKey): ?>
        <details>
            <summary class="btn btn-outline"><?= View::icon('refresh') ?><?= View::t('enterprise.key_rotate') ?></summary>
            <form method="post" action="<?= View::url('/admin/enterprise/rotate') ?>" class="confirm-box">
                <?= Csrf::field() ?>
                <p class="small"><?= View::t('enterprise.key_rotate_confirm') ?></p>
                <button type="submit" class="btn"><?= View::t('enterprise.key_rotate') ?></button>
            </form>
        </details>
    <?php endif; ?>

    <div class="card-section">
        <h3 class="card-heading"><?= View::t('enterprise.recovery_title') ?></h3>
        <?php if ($recoveryState === \Psp\Repository\Enterprise::RECOVERY_LEGACY): ?>
            <div class="alert"><?= View::icon('info') ?><p><?= View::t('enterprise.recovery_state_legacy') ?></p></div>
        <?php elseif ($recoveryState === \Psp\Repository\Enterprise::RECOVERY_MISSING): ?>
            <div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('enterprise.recovery_state_missing') ?></p></div>
        <?php else: ?>
            <p class="small"><?= View::t('enterprise.recovery_state_ok') ?></p>
        <?php endif; ?>
        <div class="row top">
        <?php if ($recoveryState === \Psp\Repository\Enterprise::RECOVERY_LEGACY): ?>
            <details>
                <summary class="btn btn-outline"><?= View::icon('key') ?><?= View::t('enterprise.recovery_convert') ?></summary>
                <form method="post" action="<?= View::url('/admin/enterprise/recovery-convert') ?>" class="confirm-box" data-inline>
                    <?= Csrf::field() ?>
                    <p class="small"><?= View::t('enterprise.recovery_convert_confirm') ?></p>
                    <div class="field">
                        <label for="ent-convert"><?= View::t('enterprise.recovery_label') ?></label>
                        <input type="text" id="ent-convert" name="recovery_key" class="mono" autocomplete="off" spellcheck="false" required>
                    </div>
                    <button type="submit" class="btn"><?= View::t('enterprise.recovery_convert') ?></button>
                </form>
            </details>
        <?php endif; ?>
        <?php if ($hasKey): ?>
            <details>
                <summary class="btn btn-outline"><?= View::icon('key') ?><?= View::t('enterprise.recovery_new') ?></summary>
                <form method="post" action="<?= View::url('/admin/enterprise/recovery-key') ?>" class="confirm-box" data-inline>
                    <?= Csrf::field() ?>
                    <p class="small"><?= View::t('enterprise.recovery_new_confirm') ?></p>
                    <?php if ($fourEyes): ?><p class="small"><?= View::t('enterprise.recovery_new_four_eyes') ?></p><?php endif; ?>
                    <div class="field">
                        <label for="ent-new-recovery-password"><?= View::t('enterprise.your_password') ?></label>
                        <input type="password" id="ent-new-recovery-password" name="password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-danger"><?= View::t('enterprise.recovery_new') ?></button>
                </form>
            </details>
        <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card" id="superadmins">
    <div class="card-title"><?= View::icon('group') ?><h2><?= View::t('enterprise.superadmins_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.superadmins_intro') ?></p>
    <?php if (count($superadmins) < 2): ?>
        <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('enterprise.superadmins_one') ?></p></div>
    <?php endif; ?>
    <ul class="list">
        <?php foreach ($superadmins as $s): ?>
            <li class="row">
                <div class="grow"><strong><?= View::e(trim($s['name']) !== '' ? $s['name'] : $s['email']) ?></strong>
                    <div class="small muted"><?= View::e($s['email']) ?><?= (int) $s['has_key'] === 1 ? '' : ' · ' . View::t('enterprise.no_key') ?></div></div>
                <?php if ($isSuper && (int) $s['id'] !== $meId): ?>
                    <details>
                        <summary class="btn-icon" title="<?= View::t('enterprise.superadmin_remove') ?>"><?= View::icon('delete') ?></summary>
                        <form method="post" action="<?= View::url('/admin/enterprise/superadmins/' . (int) $s['id'] . '/remove') ?>" class="confirm-box"<?= $fourEyes ? ' data-inline' : '' ?>>
                            <?= Csrf::field() ?>
                            <p class="small"><?= View::t('enterprise.superadmin_remove_confirm', ['name' => trim($s['name']) !== '' ? $s['name'] : $s['email']]) ?></p>
                            <p class="small"><?= View::t('enterprise.superadmin_remove_key', ['name' => trim($s['name']) !== '' ? $s['name'] : $s['email']]) ?></p>
                            <?php if ($fourEyes): ?><p class="small"><?= View::t('enterprise.action_needs_second') ?></p><?php endif; ?>
                            <?= $recoveryField('rk-remove-' . (int) $s['id']) ?>
                            <button type="submit" class="btn btn-danger"><?= View::t('enterprise.superadmin_remove') ?></button>
                        </form>
                    </details>
                <?php elseif ($isSuper && count($superadmins) > 1): ?>
                    <details>
                        <summary class="btn-icon" title="<?= View::t('enterprise.step_down') ?>"><?= View::icon('logout') ?></summary>
                        <form method="post" action="<?= View::url('/admin/enterprise/superadmins/' . (int) $s['id'] . '/remove') ?>" class="confirm-box">
                            <?= Csrf::field() ?>
                            <p class="small"><?= View::t('enterprise.step_down_confirm') ?></p>
                            <p class="small"><?= View::t('enterprise.step_down_key') ?></p>
                            <button type="submit" class="btn btn-danger"><?= View::t('enterprise.step_down') ?></button>
                        </form>
                    </details>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
    $admins = array_filter($users, static fn (array $u): bool => $u['role'] === 'admin' && $u['status'] === 'active');
    ?>
    <?php if ($isSuper && $hasKey): ?>
        <?php if ($admins !== []): ?>
            <form method="post" action="<?= View::url('/admin/enterprise/superadmins') ?>" class="card-section">
                <?= Csrf::field() ?>
                <div class="field">
                    <label for="ent-new-super"><?= View::t('enterprise.superadmin_add') ?></label>
                    <div class="row">
                        <select id="ent-new-super" name="user_id">
                            <?php foreach ($admins as $u): ?>
                                <option value="<?= (int) $u['id'] ?>"><?= View::e(trim($u['name']) !== '' ? $u['name'] . ' (' . $u['email'] . ')' : $u['email']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-outline"><?= View::t('enterprise.superadmin_add_button') ?></button>
                    </div>
                    <p class="hint"><?= View::t('enterprise.superadmin_add_hint') ?></p>
                </div>
            </form>
        <?php else: ?>
            <p class="small muted card-section"><?= View::t('enterprise.superadmin_no_admins') ?></p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="card" id="four-eyes">
    <div class="card-title"><?= View::icon('visibility') ?><h2><?= View::t('enterprise.four_eyes_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.four_eyes_intro') ?></p>
    <?php if ($isSuper): ?>
        <form method="post" action="<?= View::url('/admin/enterprise/four-eyes') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="on" value="<?= $fourEyes ? '0' : '1' ?>">
            <?php if ($fourEyes): ?><p class="small"><?= View::t('enterprise.action_needs_second') ?></p><?= $recoveryField('rk-four-eyes') ?><?php endif; ?>
            <div class="test-row">
                <span class="chip<?= $fourEyes ? ' chip-primary' : '' ?>"><?= View::t($fourEyes ? 'enterprise.four_eyes_on' : 'enterprise.four_eyes_off') ?></span>
                <button type="submit" class="btn btn-outline"<?= !$fourEyes && $keyHolders < 2 ? ' disabled' : '' ?>><?= View::t($fourEyes ? 'enterprise.four_eyes_disable' : 'enterprise.four_eyes_enable') ?></button>
            </div>
            <?php if (!$fourEyes && $keyHolders < 2): ?><p class="hint"><?= View::t('enterprise.error_four_eyes') ?></p><?php endif; ?>
        </form>
    <?php else: ?>
        <span class="chip<?= $fourEyes ? ' chip-primary' : '' ?>"><?= View::t($fourEyes ? 'enterprise.four_eyes_on' : 'enterprise.four_eyes_off') ?></span>
    <?php endif; ?>
</div>

<div class="card" id="users">
    <div class="card-title"><?= View::icon('person') ?><h2><?= View::t('enterprise.users_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.users_intro') ?></p>
    <ul class="list">
        <?php foreach ($users as $u): ?>
            <li class="row">
                <div class="grow"><strong><?= View::e(trim($u['name']) !== '' ? $u['name'] : $u['email']) ?></strong>
                    <div class="small muted"><?= View::e($u['email']) ?></div></div>
                <span class="chip<?= (int) $u['has_escrow'] === 1 ? ' chip-primary' : '' ?>"><?= View::t((int) $u['has_escrow'] === 1 ? 'enterprise.user_covered' : ($u['status'] === 'active' ? 'enterprise.user_missing' : 'enterprise.user_invited')) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<?php $importResult = \Psp\Session::get(\Psp\Controller\EnterpriseBatchController::RESULT); \Psp\Session::forget(\Psp\Controller\EnterpriseBatchController::RESULT); ?>
<div class="card" id="import">
    <div class="card-title"><?= View::icon('upload') ?><h2><?= View::t('import.title') ?></h2></div>
    <p class="small"><?= View::t('import.intro', ['max' => \Psp\Controller\EnterpriseBatchController::MAX_ROWS]) ?></p>
    <p><a class="btn btn-outline" href="<?= View::url('/admin/enterprise/import-template') ?>" download><?= View::icon('download') ?><?= View::t('import.template') ?></a></p>
    <form method="post" action="<?= View::url('/admin/enterprise/import') ?>" enctype="multipart/form-data" class="card-section" data-once>
        <?= Csrf::field() ?>
        <div class="field">
            <label for="import-csv"><?= View::t('import.file') ?></label>
            <input type="file" id="import-csv" name="csv" accept=".csv,text/csv" required>
            <p class="hint"><?= View::t('import.file_hint') ?></p>
        </div>
        <button type="submit" class="btn"><?= View::icon('mail') ?><?= View::t('import.submit') ?></button>
    </form>
    <?php if (is_array($importResult) && $importResult['rows'] !== []): ?>
        <div class="card-section">
            <h3 class="card-heading"><?= View::t('import.result_title') ?></h3>
            <div class="table-wrap"><table class="table">
                <thead><tr><th><?= View::t('import.col_line') ?></th><th><?= View::t('admin.users.col_user') ?></th><th><?= View::t('admin.users.col_status') ?></th></tr></thead>
                <tbody>
                <?php foreach ($importResult['rows'] as $row): ?>
                    <tr><td><?= (int) $row['line'] ?></td><td><?= View::e($row['email']) ?></td>
                        <td><span class="chip<?= str_starts_with($row['status'], 'import.invited') ? ' chip-primary' : ' chip-warning' ?>"><?= View::t($row['status']) ?></span></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    <?php endif; ?>
</div>

<?php if ($isSuper): ?>
<div class="card" id="batch">
    <div class="card-title"><?= View::icon('lock_reset') ?><h2><?= View::t('batch.pw_title') ?></h2></div>
    <p class="small"><?= View::t('batch.pw_intro') ?></p>
    <details class="inline">
        <summary class="btn btn-outline"><?= View::icon('lock_reset') ?><?= View::t('batch.pw_button') ?></summary>
        <form method="post" action="<?= View::url('/admin/enterprise/password-change-all') ?>" class="confirm-box">
            <?= Csrf::field() ?>
            <p class="small"><?= View::t('batch.pw_question') ?></p>
            <button type="submit" class="btn btn-danger"><?= View::t('batch.pw_button') ?></button>
        </form>
    </details>
</div>
<?php endif; ?>

<div class="card" id="log">
    <div class="card-title"><?= View::icon('history') ?><h2><?= View::t('enterprise.log_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.log_intro') ?></p>
    <?= View::render('enterprise/log', ['log' => $log, 'showTarget' => true]) ?>
</div>

<div class="card" id="events">
    <div class="card-title"><?= View::icon('schedule') ?><h2><?= View::t('enterprise.events_title') ?></h2></div>
    <?php if ($events === []): ?>
        <p class="small muted"><?= View::t('enterprise.events_none') ?></p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($events as $e): ?>
                <li class="row"><div class="grow">
                    <strong><?= View::t('enterprise.event_' . $e['type'], ['detail' => $e['detail']]) ?></strong>
                    <div class="small muted"><?= View::e($e['actor_label']) ?> · <?= View::date($e['created_at']) ?></div>
                </div></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php if ($isSuper): ?>
<div class="card" id="disable">
    <div class="card-title"><?= View::icon('warning') ?><h2><?= View::t('enterprise.disable_title') ?></h2></div>
    <p class="small"><?= View::t('enterprise.disable_intro') ?></p>
    <details>
        <summary class="btn btn-outline"><?= View::t('enterprise.disable') ?></summary>
        <form method="post" action="<?= View::url('/admin/enterprise/disable') ?>" class="confirm-box" data-inline>
            <?= Csrf::field() ?>
            <p class="small"><?= View::t('enterprise.disable_confirm') ?></p>
            <div class="field">
                <label for="ent-off-password"><?= View::t('enterprise.your_password') ?></label>
                <input type="password" id="ent-off-password" name="password" autocomplete="current-password" required>
            </div>
            <div class="field">
                <label for="ent-off-word"><?= View::t('enterprise.type_word', ['word' => EnterpriseController::WORD_OFF]) ?></label>
                <input type="text" id="ent-off-word" name="confirm_word" autocomplete="off" required
                       placeholder="<?= EnterpriseController::WORD_OFF ?>" data-confirm-word="<?= EnterpriseController::WORD_OFF ?>">
            </div>
            <?php if ($fourEyes): ?><p class="small"><?= View::t('enterprise.action_needs_second') ?></p><?php endif; ?>
            <?= $recoveryField('rk-disable') ?>
            <button type="submit" class="btn btn-danger"><?= View::t('enterprise.disable') ?></button>
        </form>
    </details>
</div>
<?php endif; ?>
