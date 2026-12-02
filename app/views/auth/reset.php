<?php
/**
 * Password Swordfish Project
 *
 * New password via reset link. The token arrives in the URL fragment
 * (#t=…) and is copied into the form by app.js.
 *
 * @var string|null $error
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Repository\Users;
use Psp\Request;
use Psp\View;

?>
<div class="card">
    <h1><?= View::t('reset.title') ?></h1>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error, \Psp\Security\PasswordPolicy::params()) ?></p></div>
    <?php endif; ?>
    <div class="alert alert-warning" data-token-missing hidden><?= View::icon('warning') ?><p><?= View::t('reset.token_missing') ?></p></div>
    <form method="post" action="<?= View::publicUrl('/reset') ?>" data-once>
        <input type="hidden" name="token" value="<?= View::e(Request::post('token')) ?>" data-hash-token>
        <div class="field">
            <label for="password"><?= View::t('password.new') ?></label>
            <input type="password" id="password" name="password" autocomplete="new-password" minlength="<?= \Psp\Security\PasswordPolicy::minLength() ?>" required>
            <p class="hint"><?= View::e(\Psp\Security\PasswordPolicy::describe()) . ' ' . View::t('password.hint_tip') ?></p>
        </div>
        <div class="field">
            <label for="password_confirm"><?= View::t('password.confirm') ?></label>
            <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required>
        </div>

        <h2><?= View::t('reset.history_title') ?></h2>
        <p class="small"><?= View::t('reset.history_intro') ?></p>
        <?php $choice = Request::post('choice') === 'none' ? 'none' : 'key'; ?>
        <div class="choice-group">
            <label class="choice">
                <input type="radio" name="choice" value="key" data-choice-target="#reset-key"<?= $choice === 'key' ? ' checked' : '' ?>>
                <span><strong><?= View::t('reset.choice_key') ?></strong><br><span class="small muted"><?= View::t('reset.choice_key_hint') ?></span></span>
            </label>
            <div class="choice-body" id="reset-key">
                <div class="field">
                    <label for="recovery_key"><?= View::t('reset.recovery_label') ?></label>
                    <input type="text" id="recovery_key" name="recovery_key" class="mono" autocomplete="off" spellcheck="false"
                           placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX" aria-describedby="recovery-hint">
                    <p class="hint" id="recovery-hint"><?= View::t('reset.recovery_hint') ?></p>
                </div>
            </div>
            <label class="choice">
                <input type="radio" name="choice" value="none" data-choice-target="#reset-none"<?= $choice === 'none' ? ' checked' : '' ?>>
                <span><strong><?= View::t('reset.choice_none') ?></strong><br><span class="small muted"><?= View::t('reset.choice_none_hint') ?></span></span>
            </label>
            <div class="choice-body" id="reset-none">
                <ul class="list-plain small">
                    <li><?= View::t(\Psp\Repository\Enterprise::enabled() ? 'reset.loss_1_enterprise' : 'reset.loss_1') ?></li>
                    <li><?= View::t('reset.loss_2') ?></li>
                    <li><?= View::t('reset.loss_3') ?></li>
                </ul>
                <label class="check">
                    <input type="checkbox" name="confirm_loss" value="1">
                    <span><?= View::t('reset.confirm_loss') ?></span>
                </label>
            </div>
        </div>
        <button type="submit" class="btn btn-lg btn-block"><?= View::t('reset.submit') ?></button>
    </form>
</div>
