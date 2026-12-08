<?php
/**
 * Password Swordfish Project
 *
 * @var array<string, mixed> $user
 * @var list<array<string, mixed>> $users
 * @var string $sort
 * @var string $dir
 * @var array<string, string> $languages
 * @var bool $mailReady
 * @var array<string, string> $values
 * @var string|null $error
 * @var array<int, string|null> $deleteBlocked  why a row cannot be deleted (null = it can)
 * @var array<int, string|null> $lockBlocked    why a row cannot be locked (null = it can)
 * @var bool $enterprise
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Url;
use Psp\View;

// Icon that opens a confirmation (dialog with JavaScript, small panel without).
$confirmForm = static function (string $action, string $icon, string $title, string $text, string $button, array $hidden = [], bool $danger = false): string {
    $html = '<details class="inline"><summary class="btn-icon" title="' . View::e($title) . '" aria-label="' . View::e($title) . '">'
        . View::icon($icon) . '</summary><form method="post" action="' . View::url($action) . '" class="confirm-box">' . Csrf::field();
    foreach ($hidden as $name => $value) {
        $html .= '<input type="hidden" name="' . View::e($name) . '" value="' . View::e($value) . '">';
    }
    return $html . '<p class="small">' . $text . '</p><button type="submit" class="btn' . ($danger ? ' btn-danger' : '') . '">'
        . View::e($button) . '</button></form></details>';
};

// Column header that sorts the list; a second click reverses the order.
$sortHead = static function (string $key, string $label) use ($sort, $dir): string {
    $active = $sort === $key;
    // Dates read best newest first; text columns start with A.
    $first = $key === 'login' ? 'desc' : 'asc';
    $next = $active ? ($dir === 'asc' ? 'desc' : 'asc') : $first;
    $aria = $active ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '';
    return '<th' . $aria . '><a class="sort' . ($active ? ' is-active is-' . $dir : '') . '" href="'
        . View::url('/admin/users', ['sort' => $key, 'dir' => $next]) . '">'
        . View::t($label) . View::icon('keyboard_arrow_down') . '</a></th>';
};
?>
<div class="page-head"><h1><?= View::t('admin.users.title') ?></h1></div>

<?php if (!$mailReady): ?>
    <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('admin.users.mail_missing') ?></p></div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table class="table table-stack">
            <thead>
            <tr>
                <?= $sortHead('name', 'admin.users.col_user') ?>
                <?= $sortHead('role', 'admin.users.col_role') ?>
                <?= $sortHead('status', 'admin.users.col_status') ?>
                <?= $sortHead('login', 'admin.users.col_last_login') ?>
                <th><span class="visually-hidden"><?= View::t('admin.users.col_actions') ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php $id = (int) $u['id']; $isMe = $id === (int) $user['id'];
                // Super admins are unlocked or asked for a new password only by super admins.
                $mayManage = $u['role'] !== 'superadmin' || $user['role'] === 'superadmin'; ?>
                <tr>
                    <td>
                        <strong><?= View::e($u['name'] !== '' ? $u['name'] : '–') ?></strong><?= $isMe ? '<span class="chip">' . View::t('admin.users.you') . '</span>' : '' ?>
                        <div class="small muted break"><?= View::e($u['email']) ?></div>
                    </td>
                    <td>
                        <?php if ($isMe || $u['role'] === 'superadmin'): ?>
                        <div class="row">
                            <label class="visually-hidden" for="role-<?= $id ?>"><?= View::t('admin.users.col_role') ?></label>
                            <select id="role-<?= $id ?>" disabled aria-describedby="role-hint-<?= $id ?>">
                                <option selected><?= View::t('role.' . $u['role']) ?></option>
                            </select>
                            <?php $roleHint = $isMe ? 'admin.users.own_role_hint' : 'admin.users.superadmin_role_hint'; ?>
                            <span class="btn-icon is-static" title="<?= View::t($roleHint) ?>"><?= View::icon('lock') ?></span>
                            <span class="visually-hidden" id="role-hint-<?= $id ?>"><?= View::t($roleHint) ?></span>
                        </div>
                        <?php else: ?>
                        <form method="post" action="<?= View::url('/admin/users/' . $id . '/role') ?>" class="row">
                            <?= Csrf::field() ?>
                            <label class="visually-hidden" for="role-<?= $id ?>"><?= View::t('admin.users.col_role') ?></label>
                            <select id="role-<?= $id ?>" name="role">
                                <option value="user"<?= $u['role'] === 'user' ? ' selected' : '' ?>><?= View::t('role.user') ?></option>
                                <option value="admin"<?= $u['role'] === 'admin' ? ' selected' : '' ?>><?= View::t('role.admin') ?></option>
                            </select>
                            <button type="submit" class="btn-icon" title="<?= View::t('common.save') ?>" aria-label="<?= View::t('common.save') ?>"><?= View::icon('check') ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="chips">
                            <span class="chip<?= $u['status'] === 'active' ? ' chip-primary' : ($u['status'] === 'locked' ? ' chip-warning' : '') ?>"><?= View::t('status.' . $u['status']) ?></span>
                            <?php if ((int) $u['must_change_password'] === 1): ?><span class="chip chip-warning"><?= View::icon('lock_reset') ?><?= View::t('admin.users.pw_change_chip') ?></span><?php endif; ?>
                            <?php if ((int) $u['twofa_enabled'] === 1): ?><span class="chip" title="<?= View::t('admin.users.2fa') ?>"><?= View::icon('mail') ?>2FA</span><?php endif; ?>
                        </span>
                    </td>
                    <td class="small"><?= View::date($u['last_login_at']) ?></td>
                    <td>
                        <div class="actions">
                            <?php if ($u['status'] === 'active'): ?>
                                <form method="post" action="<?= View::url('/admin/users/' . $id . '/reset') ?>">
                                    <?= Csrf::field() ?>
                                    <button type="submit" class="btn-icon" title="<?= View::t('admin.users.send_reset') ?>" aria-label="<?= View::t('admin.users.send_reset') ?>"><?= View::icon('key') ?></button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?= View::url('/admin/users/' . $id . '/invite') ?>">
                                    <?= Csrf::field() ?>
                                    <button type="submit" class="btn-icon" title="<?= View::t('admin.users.resend_invite') ?>" aria-label="<?= View::t('admin.users.resend_invite') ?>"><?= View::icon('mail') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($u['status'] === 'active' && !$isMe && $mayManage): ?>
                                <?php if ((int) $u['must_change_password'] === 1): ?>
                                    <?= $confirmForm('/admin/users/' . $id . '/password-change', 'lock_reset', View::t('admin.users.pw_change_cancel'),
                                        View::t('admin.users.pw_change_cancel_question', ['email' => $u['email']]), View::t('admin.users.pw_change_cancel'), ['required' => '0']) ?>
                                <?php else: ?>
                                    <?= $confirmForm('/admin/users/' . $id . '/password-change', 'lock_reset', View::t('admin.users.pw_change'),
                                        View::t('admin.users.pw_change_question', ['email' => $u['email']]), View::t('admin.users.pw_change'), ['required' => '1']) ?>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($u['status'] === 'locked' && $mayManage): ?>
                                <?= $confirmForm('/admin/users/' . $id . '/unlock', 'lock_open', View::t('admin.users.unlock'),
                                    View::t('admin.users.unlock_question', ['email' => $u['email']]), View::t('admin.users.unlock')) ?>
                            <?php // array_key_exists: "?? " would treat the null (= allowed) like a missing entry. ?>
                            <?php elseif (array_key_exists($id, $lockBlocked) && $lockBlocked[$id] === null): ?>
                                <?= $confirmForm('/admin/users/' . $id . '/lock', 'lock', View::t('admin.users.lock'),
                                    View::t('admin.users.lock_question', ['email' => $u['email']]), View::t('admin.users.lock'), [], true) ?>
                            <?php elseif (!$isMe && $u['status'] === 'active'): ?>
                                <span class="btn-icon is-static" title="<?= View::t((string) $lockBlocked[$id]) ?>"><?= View::icon('lock') ?></span>
                            <?php endif; ?>
                            <?php $blocked = $deleteBlocked[$id] ?? null; ?>
                            <?php if ($blocked === null): ?>
                                <a class="btn-icon" href="<?= View::url('/admin/users/' . $id . '/delete') ?>"
                                   data-confirm-delete="<?= View::e(Url::to('/admin/users/' . $id . '/delete')) ?>"
                                   data-expected="<?= View::e($u['email']) ?>"
                                   data-message="<?= View::t('admin.users.delete_question', ['email' => $u['email']]) ?><?= $enterprise ? ' ' . View::t('admin.users.delete_enterprise_note') : '' ?>"
                                   title="<?= View::t('common.delete') ?>" aria-label="<?= View::t('common.delete') ?>"><?= View::icon('delete') ?></a>
                            <?php elseif (!$isMe): ?>
                                <span class="btn-icon is-static" title="<?= View::t($blocked) ?>"><?= View::icon('block') ?></span>
                            <?php else: ?>
                                <span class="btn-icon is-placeholder" aria-hidden="true"></span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="small muted"><?= View::t('admin.users.privacy') ?></p>
</div>

<form method="post" id="delete-user-form" hidden>
    <?= Csrf::field() ?>
    <input type="hidden" name="confirm_email" value="">
</form>

<div class="card">
    <div class="card-title"><?= View::icon('add') ?><h2><?= View::t('admin.users.invite_title') ?></h2></div>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/admin/users') ?>" data-once>
        <?= Csrf::field() ?>
        <div class="grid grid-2">
            <div class="field"><label for="i-email"><?= View::t('login.email') ?></label>
                <input type="email" id="i-email" name="email" value="<?= View::e($values['email']) ?>" required></div>
            <div class="field"><label for="i-name"><?= View::t('account.name') ?></label>
                <input type="text" id="i-name" name="name" value="<?= View::e($values['name']) ?>" maxlength="100"></div>
            <div class="field"><label for="i-role"><?= View::t('admin.users.col_role') ?></label>
                <select id="i-role" name="role">
                    <option value="user"<?= $values['role'] === 'user' ? ' selected' : '' ?>><?= View::t('role.user') ?></option>
                    <option value="admin"<?= $values['role'] === 'admin' ? ' selected' : '' ?>><?= View::t('role.admin') ?></option>
                </select></div>
            <div class="field"><label for="i-lang"><?= View::t('account.language') ?></label>
                <select id="i-lang" name="lang">
                    <?php foreach ($languages as $code => $name): ?>
                        <option value="<?= View::e($code) ?>"<?= $values['lang'] === $code ? ' selected' : '' ?>><?= View::e($name) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button type="submit" class="btn"<?= $mailReady ? '' : ' disabled' ?>><?= View::icon('mail') ?><?= View::t('admin.users.invite_submit') ?></button>
    </form>
</div>
