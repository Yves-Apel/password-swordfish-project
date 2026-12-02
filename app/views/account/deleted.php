<?php
/**
 * Password Swordfish Project
 *
 * Shown once after a user deleted their own account.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;
?>
<div class="card card-narrow">
    <div class="card-title"><?= View::icon('check_circle') ?><h1><?= View::t('account.deleted_title') ?></h1></div>
    <p><?= View::t('account.deleted_text') ?></p>
    <a class="btn" href="<?= View::url('/login') ?>"><?= View::t('account.deleted_back') ?></a>
</div>
