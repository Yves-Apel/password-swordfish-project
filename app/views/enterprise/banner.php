<?php
/**
 * Password Swordfish Project
 *
 * Permanent notice while the enterprise mode is on (login, activation,
 * account, history).
 *
 * @var bool $link  link to the details in the account
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Repository\Enterprise;
use Psp\View;

if (!Enterprise::enabled()) {
    return;
}
?>
<div class="enterprise-note" role="note">
    <?= View::icon('shield') ?>
    <p class="small"><strong><?= View::t('enterprise.banner_title') ?></strong> <?= View::t('enterprise.banner_text') ?>
        <?php if (!empty($link)): ?><a href="<?= View::url('/account') ?>#enterprise"><?= View::t('enterprise.banner_link') ?></a><?php endif; ?></p>
</div>
