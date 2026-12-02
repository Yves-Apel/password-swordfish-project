<?php
/**
 * Password Swordfish Project
 *
 * Enterprise mode: a user's history, read only, opened by a super admin
 * within an approved and logged access.
 *
 * @var array<string, mixed> $target
 * @var array<string, mixed> $access
 * @var list<array<string, mixed>> $batches  with 'label', 'entries' and 'used'
 * @var int $total
 * @var int $page
 * @var int $perPage
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$pages = max(1, (int) ceil($total / $perPage));
$base = '/admin/enterprise/access/' . (int) $access['id'];
?>
<div class="page-head">
    <h1><?= View::t('enterprise.history_title', ['name' => trim($target['name']) !== '' ? $target['name'] : $target['email']]) ?></h1>
    <a class="btn btn-outline" href="<?= View::url('/admin/enterprise') ?>#open"><?= View::icon('chevron_left') ?><?= View::t('enterprise.back') ?></a>
</div>

<div class="enterprise-note" role="status">
    <?= View::icon('shield') ?>
    <p class="small"><?= View::tHtml('enterprise.history_note', ['reason' => $access['reason']], ['until' => View::date($access['expires_at'])]) ?></p>
</div>

<div class="card history-readonly">
    <?php if ($batches === []): ?>
        <p class="muted"><?= View::t('enterprise.history_empty') ?></p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($batches as $b): ?>
                <li>
                    <div class="small muted">
                        <?= View::date($b['created_at']) ?> · <?= View::t('history.source.' . $b['source']) ?><?= $b['label'] !== '' ? ' · ' . View::e($b['label']) : '' ?>
                    </div>
                    <?php foreach ($b['entries'] as $e): ?>
                        <div class="row">
                            <span class="pw grow"><?= View::e((string) ($e['password'] ?? '?')) ?></span>
                            <?php if (!empty($b['used'][$e['id']])): ?><span class="chip"><?= View::t('enterprise.history_used') ?></span><?php endif; ?>
                        </div>
                        <?php if ($e['note'] !== null && $e['note'] !== ''): ?>
                            <div class="small"><?= View::t('enterprise.history_note_label') ?>: <?= View::e($e['note']) ?></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($pages > 1): ?>
        <div class="row card-section">
            <?php if ($page > 1): ?><a class="btn btn-outline" href="<?= View::url($base, ['page' => $page - 1]) ?>"><?= View::icon('chevron_left') ?></a><?php endif; ?>
            <span class="small"><?= $page ?> / <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-outline" href="<?= View::url($base, ['page' => $page + 1]) ?>"><?= View::icon('chevron_right') ?></a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>
