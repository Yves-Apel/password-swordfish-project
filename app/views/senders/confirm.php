<?php
/**
 * Password Swordfish Project
 *
 * Confirms an address for mail commands with the link from the mail.
 * Public page: whoever can read the mail may confirm the address.
 *
 * @var array<string, mixed>|null $row
 * @var string $token
 * @var bool $done
 * @var string|null $address  system mailbox (after confirming)
 * @var bool $pending  token still in the address after "#" (read by script)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<div class="card">
    <h1><?= View::t('senders.confirm_title') ?></h1>
    <?php $email = $row !== null && (string) $row['email'] !== '' ? (string) $row['email'] : View::t('senders.address_from_mail'); ?>
    <?php if ($pending ?? false): ?>
        <form method="post" action="<?= View::publicUrl('/mail-sender/confirm/check') ?>" id="confirm-check">
            <input type="hidden" name="t" value="">
            <p class="muted"><?= View::t('senders.confirm_checking') ?></p>
        </form>
        <noscript><p><?= View::t('senders.confirm_noscript') ?></p></noscript>
    <?php elseif ($row === null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t('senders.confirm_invalid') ?></p></div>
    <?php elseif ($done): ?>
        <div class="alert alert-success" role="status"><?= View::icon('check_circle') ?><p><?= View::t('senders.confirm_done', ['email' => $email]) ?></p></div>
        <?php if (($address ?? '') !== ''): ?>
            <p><?= View::t('senders.confirm_next', ['address' => (string) $address]) ?></p>
        <?php endif; ?>
    <?php else: ?>
        <p><?= View::t('senders.confirm_intro', [
            'email' => $email,
            'name'  => (string) ($row['user_name'] !== '' ? $row['user_name'] : $row['user_email']),
        ]) ?></p>
        <p class="small muted"><?= View::t('senders.confirm_not_you') ?></p>
        <form method="post" action="<?= View::publicUrl('/mail-sender/confirm') ?>" data-once>
            <input type="hidden" name="t" value="<?= View::e($token) ?>" data-keep-token>
            <button type="submit" class="btn btn-lg btn-block"><?= View::icon('check') ?><?= View::t('senders.confirm_button') ?></button>
        </form>
    <?php endif; ?>
    <p class="center small form-link"><a href="<?= View::publicUrl('/login') ?>"><?= View::t('common.back_to_login') ?></a></p>
</div>
