<?php
/**
 * Password Swordfish Project
 *
 * @var array<string, mixed> $profile
 * @var string|null $error
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\View;

?>
<div class="page-head"><h1><?= View::t('profiles.edit_title') ?></h1></div>
<div class="card">
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/profiles/' . (int) $profile['id']) ?>" data-once>
        <?= Csrf::field() ?>
        <div class="field">
            <label for="p-name"><?= View::t('profiles.name') ?></label>
            <input type="text" id="p-name" name="name" value="<?= View::e($profile['name']) ?>" maxlength="60" required>
        </div>
        <div class="field">
            <label for="p-short"><?= View::t('profiles.short') ?></label>
            <input type="text" id="p-short" name="short" value="<?= View::e($profile['short']) ?>" maxlength="20" class="mono" autocapitalize="none" spellcheck="false" placeholder="my20" aria-describedby="p-short-hint">
            <p class="small muted" id="p-short-hint"><?= View::t('profiles.short_hint') ?></p>
        </div>
        <?= View::render('profiles/options-fields', ['options' => $profile['options']]) ?>
        <div class="row">
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            <a class="btn btn-text" href="<?= View::url('/profiles') ?>"><?= View::t('common.cancel') ?></a>
        </div>
    </form>
</div>
