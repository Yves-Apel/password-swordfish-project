<?php
/**
 * Password Swordfish Project
 *
 * @var string $email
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
    <h1><?= View::t('login.title') ?></h1>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <?= View::render('enterprise/banner', ['link' => false]) ?>
    <form method="post" action="<?= View::publicUrl('/login') ?>" data-once>
        <?php if (($next ?? '') !== ''): ?>
            <input type="hidden" name="next" value="<?= View::e($next) ?>">
        <?php endif; ?>
        <div class="field">
            <label for="email"><?= View::t('login.email') ?></label>
            <input type="email" id="email" name="email" value="<?= View::e($email) ?>" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <label for="password"><?= View::t('login.password') ?></label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-lg btn-block"><?= View::icon('lock') ?><?= View::t('login.submit') ?></button>
    </form>
    <p class="center small form-link"><a href="<?= View::publicUrl('/forgot') ?>"><?= View::t('login.forgot') ?></a></p>
</div>
<?php if (\Psp\Controller\GeneratorController::publicEnabled()): ?>
    <a class="card card-soft public-link" href="<?= View::publicUrl('/generate') ?>">
        <?= View::icon('password') ?>
        <span><strong><?= View::t('public.login_link') ?></strong><br><span class="small muted"><?= View::t('public.login_link_hint') ?></span></span>
        <?= View::icon('chevron_right') ?>
    </a>
<?php endif; ?>
<p class="center small muted"><?= View::t('login.no_cookies') ?></p>
