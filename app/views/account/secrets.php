<?php
/**
 * Password Swordfish Project
 *
 * New emergency codes or a new recovery key, shown once.
 *
 * @var string $title
 * @var string $intro
 * @var string|null $recovery
 * @var list<string>|null $codes
 * @var string $next
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<div class="card">
    <h1><?= View::t($title) ?></h1>
    <p><?= View::t($intro) ?></p>
    <?= View::render('partials/secrets', ['recovery' => $recovery, 'codes' => $codes]) ?>
    <hr>
    <a class="btn no-print" href="<?= View::e($next) ?>" data-confirm-secrets="<?= !empty($recovery) ? 'recovery' : 'codes' ?>"><?= View::t('secrets.continue') ?></a>
</div>
