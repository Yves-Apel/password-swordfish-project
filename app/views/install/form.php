<?php
/**
 * Password Swordfish Project
 *
 * Installer form.
 *
 * @var array<string, mixed> $values
 * @var list<string> $errors
 * @var array{ok: bool, checks: list<array{label: string, ok: bool, detail: string}>} $requirements
 * @var array<string, string> $languages
 * @var string $codeFile  where the installation code is (relative path)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Repository\Users;
use Psp\View;

$v = static fn (string $key): string => View::e((string) ($values[$key] ?? ''));
?>
<div class="card">
    <h1><?= View::t('install.title') ?></h1>
    <p><?= View::t('install.intro') ?></p>

    <h2><?= View::t('install.requirements') ?></h2>
    <ul class="req-list">
        <?php foreach ($requirements['checks'] as $check): ?>
            <li class="<?= $check['ok'] ? 'req-ok' : 'req-fail' ?>">
                <?= View::icon($check['ok'] ? 'check_circle' : 'cancel') ?>
                <span><?= View::e($check['label']) ?></span>
                <?php if ($check['detail'] !== ''): ?><span class="muted small"><?= View::e($check['detail']) ?></span><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?= View::icon('error') ?>
            <ul><?php foreach ($errors as $error): ?><li><?= View::e($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
</div>

<form method="post" action="<?= View::publicUrl('/install') ?>" data-once>
    <div class="card">
        <div class="card-title"><?= View::icon('key') ?><h2><?= View::t('install.section_code') ?></h2></div>
        <p class="small"><?= View::tHtml('install.code_intro', [], ['file' => '<code>' . View::e($codeFile) . '</code>']) ?></p>
        <div class="field">
            <label for="install_code"><?= View::t('install.code') ?></label>
            <input type="text" id="install_code" name="install_code" class="mono" autocomplete="off" required
                   placeholder="XXXX-XXXX-XXXX-XXXX" spellcheck="false">
            <p class="hint"><?= View::t('install.code_hint') ?></p>
        </div>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('settings') ?><h2><?= View::t('install.section_app') ?></h2></div>
        <div class="field">
            <label for="app_url"><?= View::t('install.app_url') ?></label>
            <input type="url" id="app_url" name="app_url" value="<?= $v('app_url') ?>" required>
            <p class="hint"><?= View::t('install.app_url_hint') ?></p>
        </div>
        <div class="field">
            <label for="default_lang"><?= View::t('install.default_lang') ?></label>
            <select id="default_lang" name="default_lang">
                <?php foreach ($languages as $code => $name): ?>
                    <option value="<?= View::e($code) ?>"<?= $values['default_lang'] === $code ? ' selected' : '' ?>><?= View::e($name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('lock') ?><h2><?= View::t('install.section_db') ?></h2></div>
        <div class="grid grid-2">
            <div class="field"><label for="db_host"><?= View::t('install.db_host') ?></label>
                <input type="text" id="db_host" name="db_host" value="<?= $v('db_host') ?>" required>
                <p class="hint"><?= View::t('install.db_host_hint') ?></p></div>
            <div class="field"><label for="db_port"><?= View::t('install.db_port') ?></label>
                <input type="number" id="db_port" name="db_port" value="<?= $v('db_port') ?>" placeholder="3306">
                <p class="hint"><?= View::t('install.db_port_hint') ?></p></div>
            <div class="field"><label for="db_name"><?= View::t('install.db_name') ?></label>
                <input type="text" id="db_name" name="db_name" value="<?= $v('db_name') ?>" required></div>
            <div class="field"><label for="db_user"><?= View::t('install.db_user') ?></label>
                <input type="text" id="db_user" name="db_user" value="<?= $v('db_user') ?>" autocomplete="off" required></div>
            <div class="field"><label for="db_pass"><?= View::t('install.db_pass') ?></label>
                <input type="password" id="db_pass" name="db_pass" autocomplete="off"></div>
            <div class="field"><label for="db_prefix"><?= View::t('install.db_prefix') ?></label>
                <input type="text" id="db_prefix" name="db_prefix" value="<?= $v('db_prefix') ?>" pattern="[a-z0-9_]{0,20}">
                <p class="hint"><?= View::t('install.db_prefix_hint') ?></p></div>
        </div>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('person') ?><h2><?= View::t('install.section_admin') ?></h2></div>
        <div class="grid grid-2">
            <div class="field"><label for="admin_name"><?= View::t('account.name') ?></label>
                <input type="text" id="admin_name" name="admin_name" value="<?= $v('admin_name') ?>" autocomplete="name"></div>
            <div class="field"><label for="admin_email"><?= View::t('login.email') ?></label>
                <input type="email" id="admin_email" name="admin_email" value="<?= $v('admin_email') ?>" autocomplete="username" required></div>
            <div class="field"><label for="admin_password"><?= View::t('password.choose') ?></label>
                <input type="password" id="admin_password" name="admin_password" autocomplete="new-password" minlength="<?= \Psp\Security\PasswordPolicy::minLength() ?>" required>
                <p class="hint"><?= View::e(\Psp\Security\PasswordPolicy::describe()) . ' ' . View::t('password.hint_tip') ?></p></div>
            <div class="field"><label for="admin_password2"><?= View::t('password.confirm') ?></label>
                <input type="password" id="admin_password2" name="admin_password2" autocomplete="new-password" required></div>
        </div>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('shield') ?><h2><?= View::t('install.section_mode') ?></h2></div>
        <p class="small"><?= View::t('install.mode_intro') ?></p>
        <?php $ent = !empty($values['enterprise']); ?>
        <label class="check">
            <input type="radio" name="enterprise" value="0"<?= $ent ? '' : ' checked' ?>>
            <span><strong><?= View::t('install.mode_standard') ?></strong><br><span class="small muted"><?= View::t('install.mode_standard_hint') ?></span></span>
        </label>
        <label class="check">
            <input type="radio" name="enterprise" value="1"<?= $ent ? ' checked' : '' ?>>
            <span><strong><?= View::t('install.mode_enterprise') ?></strong><br><span class="small muted"><?= View::t('install.mode_enterprise_hint') ?></span></span>
        </label>
        <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('install.mode_warning') ?></p></div>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('mail') ?><h2><?= View::t('install.section_mail') ?></h2></div>
        <p class="small muted"><?= View::t('install.mail_intro') ?></p>
        <?= View::render('partials/smtp-fields', ['values' => $values, 'passwordHint' => null]) ?>
        <label class="check">
            <input type="checkbox" name="send_test" value="1"<?= !empty($values['send_test']) ? ' checked' : '' ?>>
            <span><?= View::t('install.send_test') ?></span>
        </label>
        <p class="hint"><?= View::t('install.mail_config_hint') ?></p>
    </div>

    <div class="card">
        <div class="card-title"><?= View::icon('mail') ?><h2><?= View::t('install.section_imap') ?></h2></div>
        <p class="small muted"><?= View::t('install.imap_intro') ?></p>
        <details<?= ($values['imap_host'] ?? '') !== '' ? ' open' : '' ?>>
            <summary class="btn btn-outline"><?= View::t('install.imap_open') ?></summary>
            <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('admin.mailbox.own_mailbox') ?></p></div>
            <div class="grid grid-2">
                <div class="field"><label for="imap_host"><?= View::t('admin.mailbox.host') ?></label>
                    <input type="text" id="imap_host" name="imap_host" value="<?= $v('imap_host') ?>" placeholder="imap.example.com"></div>
                <div class="field"><label for="imap_port"><?= View::t('mailcfg.port') ?></label>
                    <input type="number" id="imap_port" name="imap_port" min="1" max="65535" value="<?= $v('imap_port') ?>"></div>
                <div class="field"><label for="imap_encryption"><?= View::t('mailcfg.encryption') ?></label>
                    <select id="imap_encryption" name="imap_encryption">
                        <option value="ssl"<?= ($values['imap_encryption'] ?? '') !== 'tls' ? ' selected' : '' ?>><?= View::t('admin.mailbox.enc_ssl') ?></option>
                        <option value="tls"<?= ($values['imap_encryption'] ?? '') === 'tls' ? ' selected' : '' ?>><?= View::t('admin.mailbox.enc_tls') ?></option>
                    </select></div>
                <div class="field"><label for="imap_folder"><?= View::t('admin.mailbox.folder') ?></label>
                    <input type="text" id="imap_folder" name="imap_folder" value="<?= $v('imap_folder') ?>"></div>
                <div class="field"><label for="imap_user"><?= View::t('mailcfg.user') ?></label>
                    <input type="text" id="imap_user" name="imap_user" value="<?= $v('imap_user') ?>" autocomplete="off"></div>
                <div class="field"><label for="imap_pass"><?= View::t('mailcfg.pass') ?></label>
                    <input type="password" id="imap_pass" name="imap_pass" autocomplete="new-password"></div>
            </div>
            <div class="field">
                <label for="imap_address"><?= View::t('admin.mailbox.address') ?></label>
                <input type="email" id="imap_address" name="imap_address" value="<?= $v('imap_address') ?>" placeholder="pw@example.com">
                <p class="hint"><?= View::t('admin.mailbox.address_hint') ?></p>
            </div>
            <p class="hint"><?= View::t('install.imap_later') ?></p>
        </details>
    </div>

    <div class="card">
        <button type="submit" class="btn btn-lg btn-block"<?= $requirements['ok'] ? '' : ' disabled' ?>><?= View::t('install.submit') ?></button>
        <p class="hint center"><?= View::t('install.submit_hint') ?></p>
    </div>
</form>
