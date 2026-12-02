<?php
/**
 * Password Swordfish Project
 *
 * SMTP fields, shared by the installer and the admin settings.
 *
 * @var array<string, mixed> $values
 * @var string|null $passwordHint
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$v = static fn (string $key): string => View::e((string) ($values[$key] ?? ''));
?>
<div class="grid grid-2">
    <div class="field"><label for="smtp_host"><?= View::t('mailcfg.host') ?></label>
        <input type="text" id="smtp_host" name="smtp_host" value="<?= $v('smtp_host') ?>" placeholder="mail.example.com"></div>
    <div class="field"><label for="smtp_port"><?= View::t('mailcfg.port') ?></label>
        <input type="number" id="smtp_port" name="smtp_port" value="<?= $v('smtp_port') ?>"></div>
    <div class="field"><label for="smtp_encryption"><?= View::t('mailcfg.encryption') ?></label>
        <select id="smtp_encryption" name="smtp_encryption">
            <?php foreach (['starttls' => 'mailcfg.enc_starttls', 'ssl' => 'mailcfg.enc_ssl', 'none' => 'mailcfg.enc_none'] as $value => $label): ?>
                <option value="<?= $value ?>"<?= ($values['smtp_encryption'] ?? '') === $value ? ' selected' : '' ?>><?= View::t($label) ?></option>
            <?php endforeach; ?>
        </select></div>
    <div class="field"><label for="smtp_user"><?= View::t('mailcfg.user') ?></label>
        <input type="text" id="smtp_user" name="smtp_user" value="<?= $v('smtp_user') ?>" autocomplete="off"></div>
    <div class="field"><label for="smtp_pass"><?= View::t('mailcfg.pass') ?></label>
        <input type="password" id="smtp_pass" name="smtp_pass" autocomplete="new-password">
        <?php if ($passwordHint !== null): ?><p class="hint"><?= View::t($passwordHint) ?></p><?php endif; ?></div>
    <div class="field"><label for="smtp_from"><?= View::t('mailcfg.from') ?></label>
        <input type="email" id="smtp_from" name="smtp_from" value="<?= $v('smtp_from') ?>" placeholder="noreply@example.com"></div>
    <div class="field"><label for="smtp_from_name"><?= View::t('mailcfg.from_name') ?></label>
        <input type="text" id="smtp_from_name" name="smtp_from_name" value="<?= $v('smtp_from_name') ?>"></div>
</div>
