<?php
/**
 * Password change required by an admin (shown after sign-in until done).
 *
 * @var array<string, mixed> $user
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Repository\Users;
use Psp\View;

?>
<div class="card card-narrow">
    <div class="card-title"><?= View::icon('lock') ?><h1><?= View::t('force_pw.title') ?></h1></div>
    <p><?= View::t('force_pw.intro') ?></p>
    <form method="post" action="<?= View::url('/account/password') ?>" data-once>
        <?= Csrf::field() ?>
        <input type="email" value="<?= View::e($user['email']) ?>" autocomplete="username" hidden>
        <div class="field">
            <label for="f-current"><?= View::t('account.current_password') ?></label>
            <input type="password" id="f-current" name="current_password" autocomplete="current-password" required>
        </div>
        <div class="field">
            <label for="f-new"><?= View::t('password.new') ?></label>
            <input type="password" id="f-new" name="password" autocomplete="new-password" minlength="<?= \Psp\Security\PasswordPolicy::minLength() ?>" required>
            <p class="hint"><?= View::e(\Psp\Security\PasswordPolicy::describe()) . ' ' . View::t('password.hint_tip') ?></p>
        </div>
        <div class="field">
            <label for="f-confirm"><?= View::t('password.confirm') ?></label>
            <input type="password" id="f-confirm" name="password_confirm" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-block"><?= View::t('account.change_password') ?></button>
    </form>
</div>
