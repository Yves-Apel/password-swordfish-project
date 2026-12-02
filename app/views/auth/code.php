<?php
/**
 * Password Swordfish Project
 *
 * Second login step: e-mail code or emergency code.
 *
 * @var bool $mailFailed
 * @var string|null $error
 * @var string|null $notice
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\View;

?>
<div class="card">
    <h1><?= View::t('code.title') ?></h1>
    <?php if ($mailFailed): ?>
        <div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('code.mail_failed') ?></p></div>
    <?php else: ?>
        <p><?= View::t('code.intro') ?></p>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <?php if ($notice !== null): ?>
        <div class="alert" role="status"><?= View::icon('info') ?><p><?= View::t($notice) ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/login/code') ?>" data-once>
        <?= Csrf::field() ?>
        <div class="field">
            <label for="code"><?= View::t('code.label') ?></label>
            <input type="text" id="code" name="code" class="code-input" inputmode="text" autocomplete="one-time-code"
                   maxlength="20" required autofocus>
            <p class="hint"><?= View::t('code.hint') ?></p>
        </div>
        <button type="submit" class="btn btn-lg btn-block"><?= View::t('code.submit') ?></button>
    </form>
    <form method="post" action="<?= View::url('/login/code/resend') ?>" class="center">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-text"><?= View::icon('mail') ?><?= View::t('code.resend') ?></button>
    </form>
</div>
