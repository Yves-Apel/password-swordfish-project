<?php
/**
 * Password Swordfish Project
 *
 * Shown once after accepting an invitation or resetting the password.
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
    <?php if (!empty($recovery) || !empty($codes)): ?>
        <?= View::render('partials/secrets', ['recovery' => $recovery, 'codes' => $codes]) ?>
    <?php endif; ?>
    <hr>
    <a class="btn btn-lg btn-block no-print" href="<?= View::e($next) ?>"<?= !empty($recovery) || !empty($codes) ? ' data-confirm-secrets="' . (!empty($recovery) && !empty($codes) ? 'both' : (!empty($recovery) ? 'recovery' : 'codes')) . '"' : '' ?>><?= View::t('secrets.continue') ?></a>
</div>
