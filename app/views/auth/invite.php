<?php
/**
 * Password Swordfish Project
 *
 * Accepting an invitation. The token arrives in the URL fragment (#t=…).
 *
 * @var string|null $error
 * @var string $name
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
    <h1><?= View::t('invite.title') ?></h1>
    <p><?= View::t('invite.intro') ?></p>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error, \Psp\Security\PasswordPolicy::params()) ?></p></div>
    <?php endif; ?>
    <div class="alert alert-warning" data-token-missing hidden><?= View::icon('warning') ?><p><?= View::t('invite.token_missing') ?></p></div>
    <?= View::render('enterprise/banner', ['link' => false]) ?>
    <form method="post" action="<?= View::publicUrl('/invite') ?>" data-once>
        <input type="hidden" name="token" value="<?= View::e(Request::post('token')) ?>" data-hash-token>
        <div class="field">
            <label for="name"><?= View::t('account.name') ?></label>
            <input type="text" id="name" name="name" value="<?= View::e($name) ?>" maxlength="100" autocomplete="name">
        </div>
        <div class="field">
            <label for="password"><?= View::t('password.choose') ?></label>
            <input type="password" id="password" name="password" autocomplete="new-password" minlength="<?= \Psp\Security\PasswordPolicy::minLength() ?>" required>
            <p class="hint"><?= View::e(\Psp\Security\PasswordPolicy::describe()) . ' ' . View::t('password.hint_tip') ?></p>
        </div>
        <div class="field">
            <label for="password_confirm"><?= View::t('password.confirm') ?></label>
            <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-lg btn-block"><?= View::t('invite.submit') ?></button>
    </form>
</div>
