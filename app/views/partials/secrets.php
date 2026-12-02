<?php
/**
 * Password Swordfish Project
 *
 * Shows a recovery key and/or emergency codes exactly once, with copy,
 * download and print buttons.
 *
 * @var string|null $recovery
 * @var list<string>|null $codes
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('secrets.once') ?></p></div>

<?php if (!empty($recovery)): ?>
    <div class="card-section">
        <h2><?= View::icon('key') ?> <?= View::t('secrets.recovery_title') ?></h2>
        <p class="small"><?= View::t('secrets.recovery_intro') ?></p>
        <div class="secret-box" id="secret-recovery"><?= View::e($recovery) ?></div>
        <div class="row no-print">
            <button type="button" class="btn btn-text" data-copy-target="#secret-recovery"><?= View::icon('content_copy') ?><?= View::t('common.copy') ?></button>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($codes)): ?>
    <div class="card-section">
        <h2><?= View::icon('lock') ?> <?= View::t('secrets.codes_title') ?></h2>
        <p class="small"><?= View::t('secrets.codes_intro') ?></p>
        <div class="secret-box code-grid" id="secret-codes"><?php foreach ($codes as $code): ?><span><?= View::e($code) ?></span>
<?php endforeach; ?></div>
        <div class="row no-print">
            <button type="button" class="btn btn-text" data-copy-target="#secret-codes"><?= View::icon('content_copy') ?><?= View::t('common.copy') ?></button>
        </div>
    </div>
<?php endif; ?>

<pre class="visually-hidden" id="secret-all"><?= View::t('secrets.file_header') ?>

<?php if (!empty($recovery)): ?><?= View::t('secrets.recovery_title') ?>:
<?= View::e($recovery) ?>

<?php endif; ?><?php if (!empty($codes)): ?><?= View::t('secrets.codes_title') ?>:
<?= View::e(implode("\n", $codes)) ?>
<?php endif; ?></pre>

<div class="row no-print">
    <button type="button" class="btn btn-outline" data-download-target="#secret-all" data-filename="password-swordfish-recovery.txt">
        <?= View::icon('download') ?><?= View::t('secrets.download') ?>
    </button>
    <button type="button" class="btn btn-outline" data-print><?= View::icon('print') ?><?= View::t('secrets.print') ?></button>
</div>
