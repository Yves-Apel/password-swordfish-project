<?php
/**
 * Password Swordfish Project
 *
 * @var array<string, mixed> $user
 * @var array<string, string> $languages
 * @var int $backupRemaining
 * @var bool $require2fa
 * @var bool $disabled2fa
 * @var bool $mailActive
 * @var string $mailAddress
 * @var list<array<string, mixed>> $senders
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Repository\Users;
use Psp\View;

$twofaOn = (int) $user['twofa_enabled'] === 1 || $require2fa;
?>
<div class="page-head"><h1><?= View::t('account.title') ?></h1></div>
<?= View::render('enterprise/banner', ['link' => false]) ?>

<?php // Four boxes: two per row on wide screens, so no single box is left in a row of three. ?>
<div class="grid grid-2 grid-pairs">
    <div class="card">
        <div class="card-title"><?= View::icon('person') ?><h2><?= View::t('account.profile') ?></h2></div>
        <form method="post" action="<?= View::url('/account') ?>">
            <?= Csrf::field() ?>
            <div class="field">
                <label for="a-email"><?= View::t('login.email') ?></label>
                <input type="email" id="a-email" value="<?= View::e($user['email']) ?>" disabled>
            </div>
            <div class="field">
                <label for="a-name"><?= View::t('account.name') ?></label>
                <input type="text" id="a-name" name="name" value="<?= View::e($user['name']) ?>" maxlength="100">
            </div>
            <div class="field">
                <label for="a-lang"><?= View::t('account.language') ?></label>
                <select id="a-lang" name="lang">
                    <?php foreach ($languages as $code => $name): ?>
                        <option value="<?= View::e($code) ?>"<?= $user['lang'] === $code ? ' selected' : '' ?>><?= View::e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint"><?= View::t('account.language_hint') ?></p>
            </div>
            <div class="field">
                <label class="check"><input type="checkbox" name="show_passwords" value="1"<?= (int) ($user['show_passwords'] ?? 0) === 1 ? ' checked' : '' ?>><span><?= View::t('account.show_passwords') ?></span></label>
                <p class="hint"><?= View::t('account.show_passwords_hint') ?></p>
            </div>
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
        </form>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('mail') ?><h2><?= View::t('account.2fa_title') ?></h2></div>
        <p><?= View::t($twofaOn ? 'account.2fa_status_on' : 'account.2fa_status_off') ?></p>
        <?php if ($disabled2fa): ?>
            <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('account.2fa_emergency_off') ?></p></div>
        <?php endif; ?>
        <?php if ($require2fa): ?>
            <p class="small muted"><?= View::t('account.2fa_required') ?></p>
        <?php else: ?>
            <?php if ($twofaOn): ?>
            <details>
                <summary class="btn btn-outline"><?= View::t('account.2fa_disable') ?></summary>
                <form method="post" action="<?= View::url('/account/2fa') ?>" class="confirm-box" data-inline>
                    <?= Csrf::field() ?>
                    <input type="hidden" name="enabled" value="0">
                    <input type="email" value="<?= View::e($user['email']) ?>" autocomplete="username" hidden>
                    <div class="field">
                        <label for="a-2fa-pw"><?= View::t('account.current_password') ?></label>
                        <input type="password" id="a-2fa-pw" name="current_password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-danger"><?= View::t('account.2fa_disable') ?></button>
                </form>
            </details>
            <?php else: ?>
            <form method="post" action="<?= View::url('/account/2fa') ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="enabled" value="1">
                <button type="submit" class="btn"><?= View::t('account.2fa_enable') ?></button>
            </form>
            <?php endif; ?>
        <?php endif; ?>
        <div class="card-section">
            <h3><?= View::t('account.codes_title') ?></h3>
            <p class="small"><?= View::t('account.codes_remaining', ['count' => $backupRemaining]) ?></p>
            <details>
                <summary class="btn btn-outline"><?= View::icon('refresh') ?><?= View::t('account.codes_new') ?></summary>
                <form method="post" action="<?= View::url('/account/backup-codes') ?>" class="confirm-box" data-inline>
                    <?= Csrf::field() ?>
                    <input type="email" value="<?= View::e($user['email']) ?>" autocomplete="username" hidden>
                    <div class="field">
                        <label for="a-codes-pw"><?= View::t('account.current_password') ?></label>
                        <input type="password" id="a-codes-pw" name="current_password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn"><?= View::icon('refresh') ?><?= View::t('account.codes_new') ?></button>
                </form>
            </details>
        </div>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('lock') ?><h2><?= View::t('account.password_title') ?></h2></div>
        <form method="post" action="<?= View::url('/account/password') ?>" data-once>
            <?= Csrf::field() ?>
            <input type="email" value="<?= View::e($user['email']) ?>" autocomplete="username" hidden>
            <div class="field">
                <label for="a-current"><?= View::t('account.current_password') ?></label>
                <input type="password" id="a-current" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="field">
                <label for="a-new"><?= View::t('password.new') ?></label>
                <input type="password" id="a-new" name="password" autocomplete="new-password" minlength="<?= \Psp\Security\PasswordPolicy::minLength() ?>" required>
                <p class="hint"><?= View::e(\Psp\Security\PasswordPolicy::describe()) . ' ' . View::t('password.hint_tip') ?></p>
            </div>
            <div class="field">
                <label for="a-confirm"><?= View::t('password.confirm') ?></label>
                <input type="password" id="a-confirm" name="password_confirm" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn"><?= View::t('account.change_password') ?></button>
        </form>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('key') ?><h2><?= View::t('account.recovery_title') ?></h2></div>
        <p class="small"><?= View::t('account.recovery_explain') ?></p>
        <ul class="list-plain small">
            <li><?= View::t('account.recovery_when') ?></li>
            <li><?= View::t('account.recovery_not_codes') ?></li>
        </ul>
        <form method="post" action="<?= View::url('/account/recovery/check') ?>" class="card-section" id="recovery-check">
            <?= Csrf::field() ?>
            <div class="field">
                <label for="recovery-test"><?= View::t('account.recovery_check_label') ?></label>
                <div class="test-row">
                    <input type="text" id="recovery-test" name="recovery_key" class="mono" autocomplete="off" spellcheck="false"
                           placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX" required>
                    <button type="submit" class="btn btn-outline"><?= View::icon('check_circle') ?><?= View::t('account.recovery_check') ?></button>
                    <?= View::inlineResult('recovery-check') ?>
                </div>
                <p class="hint"><?= View::t('account.recovery_check_hint') ?></p>
            </div>
        </form>
        <details>
            <summary class="btn btn-outline"><?= View::icon('refresh') ?><?= View::t('account.recovery_new') ?></summary>
            <form method="post" action="<?= View::url('/account/recovery') ?>" class="confirm-box" data-inline>
                <?= Csrf::field() ?>
                <p class="small"><?= View::t('account.recovery_confirm') ?></p>
                <input type="email" value="<?= View::e($user['email']) ?>" autocomplete="username" hidden>
                <div class="field">
                    <label for="a-recovery-pw"><?= View::t('account.current_password') ?></label>
                    <input type="password" id="a-recovery-pw" name="current_password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-danger"><?= View::t('account.recovery_new') ?></button>
            </form>
        </details>
        <div class="card-section">
            <h3><?= View::t('account.sessions_title') ?></h3>
            <p class="small"><?= View::t('account.sessions_intro') ?></p>
            <form method="post" action="<?= View::url('/account/sessions') ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-outline"><?= View::icon('logout') ?><?= View::t('account.sessions_button') ?></button>
            </form>
        </div>
    </div>
</div>

<?php if ($mailActive): ?>
    <div class="card" id="mail-commands">
        <div class="card-title"><?= View::icon('mail') ?><h2><?= View::t('senders.title') ?></h2></div>
        <p class="small"><?= View::t('senders.intro') ?></p>
        <div class="row nowrap senders-address">
            <input type="text" id="mail-command-address" class="mono" value="<?= View::e($mailAddress) ?>" readonly aria-label="<?= View::t('senders.address_label') ?>">
            <button type="button" class="btn btn-outline" data-copy-target="#mail-command-address"><?= View::icon('content_copy') ?><span><?= View::t('js.copy') ?></span></button>
        </div>
        <p class="small muted"><?= View::t('senders.how') ?></p>
        <p class="small muted page-note"><?= View::icon('info') ?><span><?= View::t('senders.privacy_note') ?></span></p>

        <h3><?= View::t('senders.list_title') ?></h3>
        <?php if ($senders === []): ?>
            <p class="muted small"><?= View::t('senders.none') ?></p>
        <?php else: ?>
            <ul class="list senders">
                <?php foreach ($senders as $s): ?>
                    <?php $id = (int) $s['id']; $confirmed = $s['confirmed_at'] !== null; $dkim = (int) $s['dkim'] === 1; ?>
                    <li class="item-row sender-item">
                        <div class="item-main">
                            <strong><?= View::e((string) $s['email']) ?></strong>
                            <span class="chip<?= $confirmed ? ' chip-primary' : '' ?>"><?= View::t($confirmed ? 'senders.confirmed' : 'senders.pending') ?></span>
                            <?php if (!$dkim): ?><span class="chip chip-warning"><?= View::t('senders.dkim_off_chip') ?></span><?php endif; ?>
                            <?php if ($s['is_login']): ?><span class="chip"><?= View::t('senders.login_chip') ?></span><?php endif; ?>
                            <div class="small muted">
                                <?= View::t('senders.last_used') ?> <?= View::date($s['last_used_at'] !== null ? (string) $s['last_used_at'] : null) ?>
                            </div>
                            <?php if ($s['is_login']): ?>
                                <div class="small muted"><?= View::t('senders.login_auto') ?></div>
                            <?php endif; ?>
                            <?php if ($s['last_rejected_at'] !== null): ?>
                                <div class="small warning-text"><?= View::icon('warning') ?><span><?= View::t('senders.rejected_' . $s['last_rejected_reason']) ?> (<?= View::date((string) $s['last_rejected_at']) ?>)</span></div>
                            <?php endif; ?>
                        </div>
                        <div class="actions">
                            <?php if (!$confirmed): ?>
                                <form method="post" action="<?= View::url('/account/mail-senders/' . $id . '/resend') ?>" class="inline">
                                    <?= Csrf::field() ?>
                                    <button type="submit" class="btn btn-text"><?= View::icon('mail') ?><?= View::t('senders.resend') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($dkim): ?>
                                <details class="inline">
                                    <summary class="btn btn-text"><?= View::icon('lock') ?><?= View::t('senders.dkim_on_label') ?></summary>
                                    <form method="post" action="<?= View::url('/account/mail-senders/' . $id . '/dkim') ?>" class="confirm-box">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="dkim" value="0">
                                        <p class="small"><?= View::t('senders.dkim_off_confirm', ['email' => (string) $s['email']]) ?></p>
                                        <button type="submit" class="btn btn-danger"><?= View::t('senders.dkim_off_button') ?></button>
                                    </form>
                                </details>
                            <?php else: ?>
                                <form method="post" action="<?= View::url('/account/mail-senders/' . $id . '/dkim') ?>" class="inline">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="dkim" value="1">
                                    <button type="submit" class="btn btn-text"><?= View::icon('lock') ?><?= View::t('senders.dkim_on_button') ?></button>
                                </form>
                            <?php endif; ?>
                            <details class="inline">
                                <summary class="btn-icon" title="<?= View::t('common.delete') ?>" aria-label="<?= View::t('common.delete') ?>"><?= View::icon('delete') ?></summary>
                                <form method="post" action="<?= View::url('/account/mail-senders/' . $id . '/delete') ?>" class="confirm-box">
                                    <?= Csrf::field() ?>
                                    <p class="small"><?= View::t('senders.delete_confirm', ['email' => (string) $s['email']]) ?></p>
                                    <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                                </form>
                            </details>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!in_array(true, array_column($senders, 'is_login'), true)): ?>
            <form method="post" action="<?= View::url('/account/mail-senders/login') ?>" class="card-section">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-outline"><?= View::icon('add') ?><?= View::t('senders.login_add', ['email' => (string) $user['email']]) ?></button>
                <p class="hint"><?= View::t('senders.login_add_hint') ?></p>
            </form>
        <?php endif; ?>

        <form method="post" action="<?= View::url('/account/mail-senders') ?>" class="card-section">
            <?= Csrf::field() ?>
            <label for="sender-email"><?= View::t('senders.add_label') ?></label>
            <div class="row sender-add">
                <input type="email" id="sender-email" name="email" required placeholder="name@example.com" autocomplete="email">
                <button type="submit" class="btn"><?= View::icon('add') ?><?= View::t('senders.add') ?></button>
            </div>
            <p class="hint"><?= View::t('senders.add_hint') ?></p>
        </form>
        <p class="small muted"><?= View::t('senders.dkim_explain') ?></p>
    </div>
<?php endif; ?>

<?php
// Enterprise mode: details, mail on access, and the own access log. The log
// stays visible after the mode was switched off.
$enterpriseOn = \Psp\Repository\Enterprise::enabled();
$enterpriseLog = \Psp\Repository\Enterprise::accessFor((int) $user['id']);
?>
<?php if ($enterpriseOn || $enterpriseLog !== []): ?>
    <div class="card" id="enterprise">
        <div class="card-title"><?= View::icon('shield') ?><h2><?= View::t('enterprise.account_title') ?></h2></div>
        <p class="small"><?= View::t($enterpriseOn ? 'enterprise.account_intro' : 'enterprise.account_off') ?></p>
        <?php if ($enterpriseOn): ?>
            <?php $notify = (int) $user['enterprise_notify'] === 1; ?>
            <div class="status-box <?= $notify ? 'is-on' : 'is-off' ?>" role="status">
                <?= View::icon($notify ? 'mail' : 'warning') ?>
                <div>
                    <strong><?= View::t($notify ? 'enterprise.notify_on' : 'enterprise.notify_off') ?></strong>
                    <p class="small"><?= View::t($notify ? 'enterprise.notify_on_hint' : 'enterprise.notify_off_hint') ?></p>
                </div>
            </div>
            <?php if ($notify): ?>
                <details>
                    <summary class="btn btn-outline"><?= View::t('enterprise.notify_disable') ?></summary>
                    <form method="post" action="<?= View::url('/account/enterprise-notify') ?>" class="confirm-box" data-inline>
                        <?= Csrf::field() ?>
                        <input type="hidden" name="on" value="0">
                        <p class="small"><?= View::t('enterprise.notify_disable_confirm') ?></p>
                        <label class="check"><input type="checkbox" name="understood" value="1" required><span><?= View::t('enterprise.notify_understood') ?></span></label>
                        <button type="submit" class="btn btn-danger"><?= View::t('enterprise.notify_disable') ?></button>
                    </form>
                </details>
            <?php else: ?>
                <form method="post" action="<?= View::url('/account/enterprise-notify') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="on" value="1">
                    <button type="submit" class="btn"><?= View::icon('mail') ?><?= View::t('enterprise.notify_enable') ?></button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <div class="card-section">
            <h3><?= View::t('enterprise.account_log') ?></h3>
            <?= View::render('enterprise/log', ['log' => $enterpriseLog, 'showTarget' => false]) ?>
        </div>
    </div>
<?php endif; ?>

<?php $deleteBlocked = \Psp\Controller\AccountController::selfDeleteBlocker($user); ?>
<div class="card" id="own-data">
    <div class="card-title"><?= View::icon('folder_open') ?><h2><?= View::t('account.own_data_title') ?></h2></div>
    <div class="grid grid-2 grid-pairs">
        <div>
            <h3 class="card-heading"><?= View::t('account.export_title') ?></h3>
            <p class="small"><?= View::t('account.export_text') ?></p>
            <a class="btn btn-outline" href="<?= View::url('/account/export') ?>" download><?= View::icon('download') ?><?= View::t('account.export_button') ?></a>
        </div>
        <div>
            <h3 class="card-heading"><?= View::t('account.delete_title') ?></h3>
            <?php if ($deleteBlocked !== null): ?>
                <p class="small"><?= View::t($deleteBlocked) ?></p>
            <?php else: ?>
                <p class="small"><?= View::t('account.delete_text') ?></p>
                <details>
                    <summary class="btn btn-danger-outline"><?= View::icon('delete') ?><?= View::t('account.delete_button') ?></summary>
                    <form method="post" action="<?= View::url('/account/delete') ?>" class="confirm-box" data-inline data-once>
                        <?= Csrf::field() ?>
                        <p class="small"><?= View::t('account.delete_question') ?></p>
                        <div class="field">
                            <label for="del-password"><?= View::t('account.current_password') ?></label>
                            <input type="password" id="del-password" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="field">
                            <label for="del-word"><?= View::t('enterprise.type_word', ['word' => \Psp\Lang::t('account.delete_word')]) ?></label>
                            <input type="text" id="del-word" name="confirm_word" autocomplete="off" spellcheck="false" required>
                        </div>
                        <button type="submit" class="btn btn-danger"><?= View::t('account.delete_final') ?></button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    </div>
</div>
