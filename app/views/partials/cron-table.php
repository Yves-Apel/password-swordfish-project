<?php
/**
 * Password Swordfish Project
 *
 * Cron job details with copy buttons. Used by the installer result and
 * the admin settings. In the settings the password is masked and can be
 * shown with the eye button; the installer shows it in plain text so the
 * page can be printed.
 *
 * @var string $cronUrl
 * @var string $cronUser
 * @var string $cronPass   '' = not known (older installation, see below)
 * @var string|null $cronLast  null = do not show the "last run" row
 * @var bool $cronMasked
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$copy = static fn (string $id, string $label): string =>
    '<button type="button" class="btn-icon no-print" data-copy-target="#' . $id . '" title="' . View::t('common.copy')
    . '" aria-label="' . View::t('common.copy') . ': ' . View::t($label) . '">' . View::icon('content_copy') . '</button>';
?>
<table class="table cron-table">
    <tr>
        <th><?= View::t('cron.url') ?></th>
        <td class="mono"><span id="cron-url"><?= View::e($cronUrl) ?></span></td>
        <td class="cell-action"><?= $copy('cron-url', 'cron.url') ?></td>
    </tr>
    <tr>
        <th><?= View::t('cron.user') ?></th>
        <td class="mono"><span id="cron-user"><?= View::e($cronUser) ?></span></td>
        <td class="cell-action"><?= $copy('cron-user', 'cron.user') ?></td>
    </tr>
    <tr>
        <th><?= View::t('cron.password') ?></th>
        <?php if ($cronPass === ''): ?>
            <td colspan="2" class="small muted"><?= View::t('cron.password_unknown') ?></td>
        <?php elseif ($cronMasked ?? false): ?>
            <td class="mono">
                <label class="visually-hidden" for="cron-pass"><?= View::t('cron.password') ?></label>
                <input type="password" id="cron-pass" class="secret-field" value="<?= View::e($cronPass) ?>" readonly autocomplete="off">
            </td>
            <td class="cell-action"><?= $copy('cron-pass', 'cron.password') ?></td>
        <?php else: ?>
            <td class="mono"><span id="cron-pass"><?= View::e($cronPass) ?></span></td>
            <td class="cell-action"><?= $copy('cron-pass', 'cron.password') ?></td>
        <?php endif; ?>
    </tr>
    <?php if ($cronLast !== null): ?>
        <tr><th><?= View::t('cron.last_run') ?></th><td colspan="2"><?= $cronLast !== '' ? View::date($cronLast) : View::t('cron.never') ?></td></tr>
    <?php endif; ?>
</table>
