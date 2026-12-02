<?php
/**
 * Password Swordfish Project
 *
 * @var int $status
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<div class="card center">
    <h1><?= View::t('error.' . $status . '.title') ?></h1>
    <p><?= View::t('error.' . $status . '.text') ?></p>
    <a class="btn" href="<?= View::url('/') ?>"><?= View::t('error.home') ?></a>
</div>
