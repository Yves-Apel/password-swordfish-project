<?php
/**
 * Password Swordfish Project
 *
 * Confirmation page for deleting a user. The user list normally asks in a
 * dialog; this page is the fallback when JavaScript is switched off.
 *
 * @var array<string, mixed> $target
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\View;

$id = (int) $target['id'];
?>
<div class="page-head"><h1><?= View::t('admin.users.delete_title') ?></h1></div>

<div class="card card-narrow">
    <p><?= View::t('admin.users.delete_question', ['email' => $target['email']]) ?></p>
    <?php if ($enterprise ?? false): ?>
        <p class="small warning-text"><?= View::icon('warning') ?><span><?= View::t('admin.users.delete_enterprise_note') ?></span></p>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/admin/users/' . $id . '/delete') ?>">
        <?= Csrf::field() ?>
        <div class="field">
            <label for="confirm-email"><?= View::t('admin.users.delete_input_label') ?></label>
            <input type="email" id="confirm-email" name="confirm_email" autocomplete="off" placeholder="<?= View::e($target['email']) ?>" required>
        </div>
        <div class="row">
            <a class="btn btn-text" href="<?= View::url('/admin/users') ?>"><?= View::t('common.cancel') ?></a>
            <button type="submit" class="btn btn-danger"><?= View::icon('delete') ?><?= View::t('common.delete') ?></button>
        </div>
    </form>
</div>
