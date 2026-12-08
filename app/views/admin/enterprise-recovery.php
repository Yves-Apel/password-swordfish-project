<?php
/**
 * Password Swordfish Project
 *
 * The company recovery key, shown once after switching the enterprise
 * mode on or after creating a new one.
 *
 * @var string $recovery
 * @var bool $renewed  a new key replaced the old one (not switched on)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$renewed ??= false;
?>
<div class="card">
    <?php if ($renewed): ?>
        <div class="card-title"><?= View::icon('key') ?><h1><?= View::t('enterprise.recovery_new_title') ?></h1></div>
        <p><?= View::t('enterprise.recovery_new_intro') ?></p>
    <?php else: ?>
        <div class="card-title"><?= View::icon('shield') ?><h1><?= View::t('enterprise.enabled_title') ?></h1></div>
        <p><?= View::t('enterprise.enabled_intro') ?></p>
    <?php endif; ?>
    <div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('enterprise.recovery_once') ?></p></div>
    <div class="card-section">
        <h2><?= View::icon('key') ?> <?= View::t('enterprise.recovery_title') ?></h2>
        <p class="small"><?= View::t('enterprise.recovery_intro') ?></p>
        <div class="secret-box" id="secret-recovery"><?= View::e($recovery) ?></div>
        <div class="row no-print">
            <button type="button" class="btn btn-text" data-copy-target="#secret-recovery"><?= View::icon('content_copy') ?><?= View::t('common.copy') ?></button>
            <button type="button" class="btn btn-text" data-print><?= View::icon('print') ?><?= View::t('secrets.print') ?></button>
        </div>
    </div>
    <?php if (!$renewed): ?><p class="small"><?= View::t('enterprise.enabled_next') ?></p><?php endif; ?>
    <a class="btn btn-lg no-print" href="<?= View::url('/admin/enterprise') ?>" data-confirm-secrets="recovery"><?= View::t('secrets.continue') ?></a>
</div>
