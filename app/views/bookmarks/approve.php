<?php
/**
 * Password Swordfish Project
 *
 * Approve this browser for bookmarks with device approval. Reached from a
 * bookmark page; bookmark-approve.js then returns to that bookmark (the
 * key waits in sessionStorage and never goes to the server here).
 *
 * @var string $label     browser and system of this device
 * @var bool $approved    this browser is already approved
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\View;
?>
<div class="page-head"><h1><?= View::t('devices.approve_title') ?></h1></div>

<div class="card card-narrow-wide">
    <?php if ($approved): ?>
        <div class="alert alert-success"><?= View::icon('check_circle') ?><p><?= View::t('devices.already', ['label' => $label]) ?></p></div>
        <p id="approve-return" hidden><a class="btn" href="#"><?= View::icon('bookmark') ?><?= View::t('devices.back_to_bookmark') ?></a></p>
        <p><a href="<?= View::url('/bookmarks') ?>"><?= View::t('devices.manage') ?></a></p>
    <?php else: ?>
        <p><?= View::t('devices.approve_text', ['label' => $label]) ?></p>
        <p class="small muted"><?= View::t('devices.approve_hint') ?></p>
        <form method="post" action="<?= View::url('/bookmarks/approve') ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="btn"><?= View::icon('devices') ?><?= View::t('devices.approve_this') ?></button>
        </form>
    <?php endif; ?>
</div>
