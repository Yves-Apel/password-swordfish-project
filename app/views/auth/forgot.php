<?php
/**
 * Password Swordfish Project
 *
 * @var bool $sent
 * @var string|null $error
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<div class="card">
    <h1><?= View::t('forgot.title') ?></h1>
    <?php if ($sent): ?>
        <div class="alert alert-success" role="status"><?= View::icon('check_circle') ?><p><?= View::t('forgot.sent') ?></p></div>
        <p><a href="<?= View::publicUrl('/login') ?>"><?= View::t('common.back_to_login') ?></a></p>
    <?php else: ?>
        <p><?= View::t('forgot.intro') ?></p>
        <p class="small muted page-note"><?= View::icon('key') ?><span><?= View::t('forgot.recovery_hint') ?></span></p>
        <?php if ($error !== null): ?>
            <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
        <?php endif; ?>
        <form method="post" action="<?= View::publicUrl('/forgot') ?>" data-once>
            <div class="field">
                <label for="email"><?= View::t('login.email') ?></label>
                <input type="email" id="email" name="email" autocomplete="username" required autofocus>
            </div>
            <button type="submit" class="btn btn-lg btn-block"><?= View::icon('mail') ?><?= View::t('forgot.submit') ?></button>
        </form>
        <p class="center small form-link"><a href="<?= View::publicUrl('/login') ?>"><?= View::t('common.back_to_login') ?></a></p>
    <?php endif; ?>
</div>
