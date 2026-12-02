<?php
/**
 * Password Swordfish Project
 *
 * Access log of the enterprise mode (admin page and account).
 *
 * @var list<array<string, mixed>> $log
 * @var bool $showTarget  show whose history it was (admin page)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Repository\Enterprise;
use Psp\View;

?>
<?php if ($log === []): ?>
    <p class="small muted"><?= View::t('enterprise.log_none') ?></p>
<?php else: ?>
    <ul class="list">
        <?php foreach ($log as $a): ?>
            <?php $state = Enterprise::state($a); ?>
            <li class="row">
                <div class="grow">
                    <?php if ($showTarget): ?><strong><?= View::e($a['target_label']) ?></strong><?php endif; ?>
                    <div class="small"><?= View::tHtml('enterprise.log_by', ['name' => $a['requested_label']], ['date' => View::date($a['created_at'])]) ?></div>
                    <div class="small"><?= View::t('enterprise.log_reason') ?>: <?= View::e($a['reason']) ?></div>
                    <?php if ($a['decided_label'] !== null): ?>
                        <div class="small muted"><?= View::tHtml($a['status'] === 'rejected' ? 'enterprise.log_rejected_by' : 'enterprise.log_approved_by', ['name' => $a['decided_label']], ['date' => View::date($a['decided_at'])]) ?></div>
                    <?php endif; ?>
                    <?php if ($a['opened_at'] !== null): ?>
                        <div class="small muted"><?= View::tHtml('enterprise.log_opened', [], ['date' => View::date($a['opened_at']), 'until' => View::date($a['expires_at'])]) ?></div>
                    <?php endif; ?>
                </div>
                <span class="chip<?= in_array($state, ['open', 'closed'], true) ? ' chip-primary' : '' ?>"><?= View::t('enterprise.state_' . $state) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
