<?php
/**
 * Password Swordfish Project
 *
 * Installer result: secrets shown once, cron details, next steps.
 *
 * @var string $recovery
 * @var string|null $company  company recovery key (enterprise installation)
 * @var list<string> $codes
 * @var string $cronUrl
 * @var string $cronPass
 * @var bool $written
 * @var string|null $source
 * @var string|null $mailResult
 * @var string $loginUrl
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<div class="card">
    <h1><?= View::t('install.done_title') ?></h1>
    <?php if ($written): ?>
        <div class="alert alert-success" role="status"><?= View::icon('check_circle') ?><p><?= View::t('install.done_written') ?></p></div>
    <?php else: ?>
        <div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('install.done_manual') ?></p></div>
        <textarea class="pw-textarea" readonly id="config-source"><?= View::e($source) ?></textarea>
        <div class="row no-print"><button type="button" class="btn btn-text" data-copy-target="#config-source"><?= View::icon('content_copy') ?><?= View::t('common.copy') ?></button></div>
    <?php endif; ?>

    <?php if ($mailResult === 'ok'): ?>
        <div class="alert alert-success" role="status"><?= View::icon('mail') ?><p><?= View::t('install.mail_ok') ?></p></div>
    <?php elseif ($mailResult !== null): ?>
        <div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('install.mail_failed', ['error' => $mailResult]) ?></p></div>
    <?php endif; ?>
</div>

<div class="card">
    <h2><?= View::t('install.secrets_title') ?></h2>
    <p><?= View::t('install.secrets_intro') ?></p>
    <?= View::render('partials/secrets', ['recovery' => $recovery, 'codes' => $codes]) ?>
</div>

<?php if (!empty($company)): ?>
<div class="card">
    <div class="card-title"><?= View::icon('shield') ?><h2><?= View::t('enterprise.recovery_title') ?></h2></div>
    <p><?= View::t('install.company_intro') ?></p>
    <div class="alert alert-warning" role="alert"><?= View::icon('warning') ?><p><?= View::t('enterprise.recovery_once') ?></p></div>
    <p class="small"><?= View::t('enterprise.recovery_intro') ?></p>
    <div class="secret-box" id="secret-company"><?= View::e($company) ?></div>
    <div class="row no-print">
        <button type="button" class="btn btn-text" data-copy-target="#secret-company"><?= View::icon('content_copy') ?><?= View::t('common.copy') ?></button>
        <button type="button" class="btn btn-text" data-print><?= View::icon('print') ?><?= View::t('secrets.print') ?></button>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-title"><?= View::icon('schedule') ?><h2><?= View::t('install.cron_title') ?></h2></div>
    <p><?= View::t('install.cron_intro') ?></p>
    <?= View::render('partials/cron-table', ['cronUrl' => $cronUrl, 'cronUser' => 'cron', 'cronPass' => $cronPass, 'cronLast' => null, 'cronMasked' => false]) ?>
    <p class="small muted"><?= View::t('install.cron_hint') ?></p>
</div>

<div class="card">
    <a class="btn btn-lg btn-block no-print" href="<?= View::e($loginUrl) ?>" data-confirm-secrets="both"><?= View::t('install.to_login') ?></a>
</div>
