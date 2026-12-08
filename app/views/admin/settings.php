<?php
/**
 * Password Swordfish Project
 *
 * @var array<string, string> $languages
 * @var list<int> $retentions
 * @var string $cronUrl
 * @var string $cronLast
 * @var string $cronUser
 * @var string $cronPass  '' = unknown (hash only, older installation)
 * @var array<string, mixed>|null $mailRun  summary of the last mail command run
 * @var array<string, mixed> $smtp  outgoing mail server from config.php ('pass' = whether one is set)
 * @var array<string, mixed> $imap  system mailbox from config.php ('pass' = whether one is set)
 * @var bool $mailLegacy  values still come from the settings table (before 1.2.0)
 * @var string $mailBlock  section to paste into config.php while $mailLegacy
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Branding;
use Psp\Controller\AdminSettingsController;
use Psp\Controller\BrandingController;
use Psp\Controller\GeneratorController;
use Psp\Security\PasswordPolicy;
use Psp\Csrf;
use Psp\Mail\SystemMailbox;
use Psp\Repository\Pages;
use Psp\Settings;
use Psp\View;

$encLabels = ['starttls' => 'mailcfg.enc_starttls', 'ssl' => 'mailcfg.enc_ssl', 'none' => 'mailcfg.enc_none'];
$imapEncLabels = ['ssl' => 'admin.mailbox.enc_ssl', 'tls' => 'admin.mailbox.enc_tls'];
$dash = static fn (string $value): string => $value !== '' ? View::e($value) : '<span class="muted">–</span>';
?>
<div class="page-head"><h1><?= View::t('admin.settings.title') ?></h1></div>

<div class="card">
    <div class="card-title"><?= View::icon('tune') ?><h2><?= View::t('admin.settings.general') ?></h2></div>
    <form method="post" action="<?= View::url('/admin/settings') ?>">
        <?= Csrf::field() ?>
        <div class="grid grid-2">
            <div class="field">
                <label for="s-lang"><?= View::t('admin.settings.default_lang') ?></label>
                <select id="s-lang" name="default_lang">
                    <?php foreach ($languages as $code => $name): ?>
                        <option value="<?= View::e($code) ?>"<?= Settings::get('default_lang') === $code ? ' selected' : '' ?>><?= View::e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint"><?= View::t('admin.settings.default_lang_hint') ?></p>
            </div>
            <div class="field">
                <label for="s-retention"><?= View::t('admin.settings.retention') ?></label>
                <?php $mayRetention = \Psp\Security\Retention::mayChange($user); ?>
                <select id="s-retention" name="retention_days"<?= $mayRetention ? '' : ' disabled' ?>>
                    <?php foreach ($retentions as $days): ?>
                        <option value="<?= $days ?>"<?= Settings::int('retention_days') === $days ? ' selected' : '' ?>>
                            <?= $days === 0 ? View::t('admin.settings.retention_never') : View::t('admin.settings.retention_days', ['days' => $days]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint"><?= View::t('admin.settings.retention_hint') ?></p>
                <?php if (Settings::get('retention_pending') !== ''): ?>
                    <p class="hint warning-text"><?= View::icon('warning') ?><?= View::tHtml('admin.settings.retention_waiting', ['days' => Settings::int('retention_pending')], ['date' => View::date(Settings::get('retention_pending_at'))]) ?></p>
                <?php endif; ?>
                <?php if (!$mayRetention): ?><p class="hint"><?= View::t('admin.settings.retention_super_only') ?></p><?php endif; ?>
            </div>
        </div>
        <label class="switch">
            <span><?= View::t('admin.settings.require_2fa') ?><br><span class="small muted"><?= View::t('admin.settings.require_2fa_hint') ?></span></span>
            <input type="checkbox" name="require_2fa" value="1"<?= Settings::bool('require_2fa') ? ' checked' : '' ?>>
        </label>
        <label class="switch">
            <span><?= View::t('admin.settings.notes') ?><br><span class="small muted"><?= View::t('admin.settings.notes_hint') ?></span></span>
            <input type="checkbox" name="notes_enabled" value="1"<?= Settings::bool('notes_enabled') ? ' checked' : '' ?>>
        </label>
        <button type="submit" class="btn"><?= View::t('common.save') ?></button>
    </form>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('mail') ?><h2><?= View::t('admin.settings.mail') ?></h2></div>
    <p class="small muted"><?= View::t('admin.settings.mail_intro') ?></p>
    <?php if ($mailLegacy): ?>
        <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('mailcfg.legacy') ?></p></div>
        <textarea class="pw-textarea mono" readonly id="mail-block" rows="12"><?= View::e($mailBlock) ?></textarea>
        <div class="row"><button type="button" class="btn btn-text" data-copy-target="#mail-block"><?= View::icon('content_copy') ?><?= View::t('common.copy') ?></button></div>
    <?php elseif ($smtp['host'] === ''): ?>
        <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('mailcfg.smtp_missing') ?></p></div>
    <?php endif; ?>
    <dl class="audit-facts">
        <dt><?= View::t('mailcfg.host') ?></dt><dd><?= $dash((string) $smtp['host']) ?><?= $smtp['host'] !== '' ? ':' . (int) $smtp['port'] : '' ?></dd>
        <dt><?= View::t('mailcfg.encryption') ?></dt><dd><?= View::t($encLabels[$smtp['encryption']] ?? 'mailcfg.enc_starttls') ?></dd>
        <dt><?= View::t('mailcfg.user') ?></dt><dd><?= $dash((string) $smtp['user']) ?></dd>
        <dt><?= View::t('mailcfg.pass') ?></dt><dd><?= View::t($smtp['pass'] ? 'mailcfg.pass_set' : 'mailcfg.pass_not_set') ?></dd>
        <dt><?= View::t('mailcfg.from') ?></dt><dd><?= $dash((string) $smtp['from']) ?></dd>
    </dl>
    <p class="hint"><?= View::t('mailcfg.where') ?></p>
    <form method="post" action="<?= View::url('/admin/settings/mail') ?>" class="card-section">
        <?= Csrf::field() ?>
        <div class="field"><label for="smtp_from_name"><?= View::t('mailcfg.from_name') ?></label>
            <input type="text" id="smtp_from_name" name="smtp_from_name" maxlength="100" value="<?= View::e(Settings::get('smtp_from_name')) ?>"></div>
        <button type="submit" class="btn"><?= View::t('common.save') ?></button>
    </form>
    <form method="post" action="<?= View::url('/admin/settings/mail/test') ?>" class="card-section test-row" id="mail-test" data-once>
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-outline"><?= View::icon('mail') ?><?= View::t('admin.settings.test') ?></button>
        <?= View::inlineResult('mail-test') ?>
    </form>
</div>

<div class="card" id="mailbox">
    <div class="card-title"><?= View::icon('mail') ?><h2><?= View::t('admin.mailbox.title') ?></h2></div>
    <?php $mailOn = Settings::bool('mail_commands') && SystemMailbox::configured(); ?>
    <div class="status-box <?= $mailOn ? 'is-on' : 'is-off' ?>" role="status">
        <?= View::icon($mailOn ? 'check_circle' : 'warning') ?>
        <div>
            <strong><?= View::t($mailOn ? 'admin.mailbox.status_on' : 'admin.mailbox.status_off') ?></strong>
            <p class="small"><?= View::t($mailOn ? 'admin.mailbox.status_on_hint' : 'admin.mailbox.status_off_hint') ?></p>
        </div>
    </div>
    <p class="small"><?= View::t('admin.mailbox.intro') ?></p>
    <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('admin.mailbox.own_mailbox') ?></p></div>
    <dl class="audit-facts">
        <dt><?= View::t('admin.mailbox.address') ?></dt><dd><?= $dash(SystemMailbox::address()) ?></dd>
        <dt><?= View::t('admin.mailbox.host') ?></dt><dd><?= $dash((string) $imap['host']) ?><?= $imap['host'] !== '' ? ':' . (int) $imap['port'] : '' ?></dd>
        <dt><?= View::t('mailcfg.encryption') ?></dt><dd><?= View::t($imapEncLabels[$imap['encryption']] ?? 'admin.mailbox.enc_ssl') ?></dd>
        <dt><?= View::t('admin.mailbox.folder') ?></dt><dd><?= View::e((string) $imap['folder']) ?></dd>
        <dt><?= View::t('mailcfg.user') ?></dt><dd><?= $dash((string) $imap['user']) ?></dd>
        <dt><?= View::t('mailcfg.pass') ?></dt><dd><?= View::t($imap['pass'] ? 'mailcfg.pass_set' : 'mailcfg.pass_not_set') ?></dd>
    </dl>
    <p class="hint"><?= View::t('mailcfg.where_imap') ?></p>
    <form method="post" action="<?= View::url('/admin/settings/mailbox') ?>" class="card-section">
        <?= Csrf::field() ?>
        <label class="switch switch-box">
            <span><strong><?= View::t('admin.mailbox.enabled') ?></strong><br><span class="small muted"><?= View::t('admin.mailbox.enabled_hint') ?></span></span>
            <input type="checkbox" name="mail_commands" value="1"<?= Settings::bool('mail_commands') ? ' checked' : '' ?>>
        </label>
        <div class="test-row" id="mailbox-save">
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            <?= View::inlineResult('mailbox-save') ?>
        </div>
    </form>
    <form method="post" action="<?= View::url('/admin/settings/mailbox/test') ?>" class="card-section test-row" id="mailbox-test" data-once>
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-outline"><?= View::icon('mail') ?><?= View::t('admin.mailbox.test') ?></button>
        <?= View::inlineResult('mailbox-test') ?>
        <?php if ($mailRun !== null): ?>
            <p class="small muted"><?= View::t('admin.mailbox.last_run') ?> <?= View::date((string) ($mailRun['at'] ?? '')) ?> ·
                <?= View::t('admin.mailbox.last_run_counts', ['answered' => (int) ($mailRun['answered'] ?? 0), 'ignored' => (int) ($mailRun['ignored'] ?? 0)]) ?><?php if (!empty($mailRun['error'])): ?><br><span class="warning-text"><?= View::icon('warning') ?><?= View::e((string) $mailRun['error']) ?></span><?php endif; ?></p>
        <?php endif; ?>
    </form>
</div>

<div class="card" id="public">
    <div class="card-title"><?= View::icon('open_in_new') ?><h2><?= View::t('admin.public.title') ?></h2></div>
    <?php
    $hasImprint = Pages::hasContent(Pages::IMPRINT);
    $publicOn = Settings::bool('public_generator') && $hasImprint;
    ?>
    <div class="status-box <?= $publicOn ? 'is-on' : 'is-off' ?>" role="status">
        <?= View::icon($publicOn ? 'check_circle' : 'info') ?>
        <div>
            <strong><?= View::t($publicOn ? 'admin.public.status_on' : 'admin.public.status_off') ?></strong>
            <p class="small"><?php if ($publicOn): ?><a href="<?= View::publicUrl('/generate') ?>" target="_blank" rel="noopener"><?= View::e(\Psp\Url::to('/generate', [], true)) ?></a><?php else: ?><?= View::t('admin.public.status_off_hint') ?><?php endif; ?></p>
        </div>
    </div>
    <p class="small"><?= View::t('admin.public.intro') ?></p>
    <?php if (!$hasImprint): ?>
        <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('admin.public.no_imprint') ?> <a href="<?= View::url('/admin/pages') ?>"><?= View::t('nav.pages') ?></a></p></div>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/admin/settings/public') ?>">
        <?= Csrf::field() ?>
        <label class="switch switch-box">
            <span><strong><?= View::t('admin.public.enabled') ?></strong><br><span class="small muted"><?= View::t('admin.public.enabled_hint') ?></span></span>
            <input type="checkbox" name="public_generator" value="1"<?= Settings::bool('public_generator') ? ' checked' : '' ?><?= $hasImprint ? '' : ' disabled' ?>>
        </label>
        <div class="field">
            <label for="source_url"><?= View::t('admin.public.source') ?></label>
            <input type="url" id="source_url" name="source_url" value="<?= View::e(Settings::get('source_url')) ?>" placeholder="https://example.com/password-swordfish-project">
            <p class="hint"><?= View::t('admin.public.source_hint') ?></p>
        </div>
        <div class="test-row" id="public-save">
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            <?= View::inlineResult('public-save') ?>
        </div>
    </form>
</div>

<div class="card" id="branding">
    <div class="card-title"><?= View::icon('palette') ?><h2><?= View::t('branding.title') ?></h2></div>
    <p class="small"><?= View::t('branding.intro') ?></p>
    <form method="post" action="<?= View::url('/admin/settings/branding') ?>" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <div class="field">
            <label for="b-name"><?= View::t('branding.name') ?></label>
            <input type="text" id="b-name" name="brand_name" maxlength="<?= BrandingController::MAX_NAME ?>"
                   value="<?= View::e(Settings::get('brand_name')) ?>" placeholder="<?= View::e(Branding::PROJECT_NAME) ?>">
            <p class="hint"><?= View::t('branding.name_hint') ?></p>
        </div>
        <div class="grid grid-2">
            <?php foreach (['main', 'small'] as $kind): ?>
            <div class="field">
                <label for="b-logo-<?= $kind ?>"><?= View::icon('image') ?><?= View::t('branding.logo_' . $kind) ?></label>
                <div class="brand-preview brand-preview-<?= $kind ?>"><?php $preview = Branding::logoUrl($kind); if ($preview !== null): ?><img src="<?= View::e($preview) ?>" alt=""><?php endif; ?></div>
                <input type="file" id="b-logo-<?= $kind ?>" name="logo_<?= $kind ?>" accept="image/png,image/jpeg,image/webp">
                <p class="hint"><?= View::t('branding.logo_' . $kind . '_hint') ?></p>
                <?php if (Branding::hasOwnLogo($kind)): ?>
                <label class="check"><input type="checkbox" name="remove_<?= $kind ?>" value="1"><span><?= View::t('branding.remove') ?></span></label>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="hint"><?= View::t('branding.files_hint', ['max' => intdiv(BrandingController::MAX_BYTES, 1000), 'side' => BrandingController::MAX_SIDE]) ?></p>
        <div class="test-row" id="branding-save">
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            <?= View::inlineResult('branding') ?>
        </div>
    </form>
    <?php if (Branding::hasOwnName() || Branding::hasOwnLogo('main') || Branding::hasOwnLogo('small')): ?>
    <form method="post" action="<?= View::url('/admin/settings/branding/reset') ?>" class="card-section">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-outline"><?= View::icon('settings_backup_restore') ?><?= View::t('branding.reset') ?></button>
    </form>
    <?php endif; ?>
    <?php
    $appStart = Settings::get('app_start');
    $generatorOn = GeneratorController::publicEnabled();
    $effectiveStart = Branding::appStart();
    $shortcutNames = array_map(static fn (string $t): string => \Psp\Lang::t('app.shortcut_' . $t), array_keys(Branding::appShortcuts($effectiveStart)));
    ?>
    <form method="post" action="<?= View::url('/admin/settings/app') ?>" class="card-section" id="app">
        <?= Csrf::field() ?>
        <h3 class="card-heading"><?= View::t('app.title') ?></h3>
        <p class="small"><?= View::t('app.intro') ?></p>
        <fieldset data-choice>
            <legend><?= View::t('app.start') ?></legend>
            <?php foreach (Branding::APP_STARTS as $value): ?>
            <label class="check">
                <input type="radio" name="app_start" value="<?= $value ?>"<?= $appStart === $value ? ' checked' : '' ?><?= $value === 'generator' && !$generatorOn && $appStart !== 'generator' ? ' disabled' : '' ?>>
                <span><?= View::t('app.start_' . $value) ?></span>
            </label>
            <?php endforeach; ?>
            <p class="hint"><?= View::t($generatorOn ? 'app.start_hint' : 'app.start_hint_off') ?></p>
        </fieldset>
        <div class="field" data-show-for="custom">
            <label for="app-path"><?= View::t('app.path') ?></label>
            <input type="text" id="app-path" name="app_start_path" maxlength="<?= Branding::MAX_APP_PATH ?>"
                   value="<?= View::e(Settings::get('app_start_path')) ?>" placeholder="/about" spellcheck="false" autocapitalize="off">
            <p class="hint"><?= View::t('app.path_hint') ?></p>
        </div>
        <div class="field">
            <label for="app-name"><?= View::t('app.name') ?></label>
            <input type="text" id="app-name" name="app_name" maxlength="<?= Branding::MAX_APP_NAME ?>"
                   value="<?= View::e(Settings::get('app_name')) ?>" placeholder="<?= View::e(Branding::name()) ?>">
            <p class="hint"><?= View::t('app.name_hint') ?></p>
        </div>
        <p class="hint"><?= View::t('app.now', ['start' => \Psp\Url::to($effectiveStart, [], true), 'shortcuts' => $shortcutNames === [] ? \Psp\Lang::t('app.no_shortcut') : implode(', ', $shortcutNames)]) ?></p>
        <div class="test-row" id="app-save">
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            <?= View::inlineResult('app') ?>
        </div>
    </form>
</div>

<div class="card" id="password-policy">
    <div class="card-title"><?= View::icon('password') ?><h2><?= View::t('policy.title') ?></h2></div>
    <p class="small"><?= View::t('policy.intro') ?></p>
    <form method="post" action="<?= View::url('/admin/settings/password-policy') ?>">
        <?= Csrf::field() ?>
        <div class="field">
            <label for="pw_min_length"><?= View::t('policy.min_length') ?></label>
            <?= View::render('partials/stepper', [
                'id' => 'pw_min_length', 'name' => 'pw_min_length', 'min' => PasswordPolicy::FLOOR, 'max' => PasswordPolicy::CEILING,
                'value' => PasswordPolicy::minLength(),
            ]) ?>
            <p class="hint"><?= View::t('policy.min_length_hint', ['floor' => PasswordPolicy::FLOOR]) ?></p>
        </div>
        <label class="switch">
            <span><?= View::t('policy.block_common') ?><br><span class="small muted"><?= View::t('policy.block_common_hint') ?></span></span>
            <input type="checkbox" name="pw_block_common" value="1"<?= PasswordPolicy::blocksCommon() ? ' checked' : '' ?>>
        </label>
        <fieldset class="limit-group">
            <legend><?= View::t('policy.classes') ?></legend>
            <p class="small muted"><?= View::t('policy.classes_hint') ?></p>
            <?php foreach (array_keys(PasswordPolicy::CLASSES) as $class): ?>
                <label class="check"><input type="checkbox" name="pw_require_<?= $class ?>" value="1"<?= in_array($class, PasswordPolicy::classes(), true) ? ' checked' : '' ?>><span><?= View::e(mb_strtoupper(mb_substr(\Psp\Lang::t('password.class_' . $class), 0, 1)) . mb_substr(\Psp\Lang::t('password.class_' . $class), 1)) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <p class="small muted"><?= View::t('policy.existing') ?></p>
        <button type="submit" class="btn"><?= View::t('common.save') ?></button>
    </form>
</div>

<div class="card" id="limits">
    <div class="card-title"><?= View::icon('schedule') ?><h2><?= View::t('admin.settings.limits') ?></h2></div>
    <p class="small"><?= View::t('admin.settings.limits_intro') ?></p>
    <form method="post" action="<?= View::url('/admin/settings/limits') ?>">
        <?= Csrf::field() ?>
        <?php // Two groups, each with what it limits; the field names stay as before. ?>
        <?php foreach (['single' => ['limit_single_burst', 'limit_single_hour', 'limit_single_day'], 'group' => ['limit_group_hour', 'limit_group_day']] as $kind => $names): ?>
        <fieldset class="limit-group">
            <legend><?= View::t('admin.settings.limits_' . $kind . '_title') ?></legend>
            <p class="small muted"><?= View::t('admin.settings.limits_' . $kind . '_text') ?></p>
            <div class="grid grid-limits">
                <?php foreach ($names as $name): ?>
                    <div class="field">
                        <label for="<?= $name ?>"><?= View::t('admin.settings.' . $name . '_short') ?></label>
                        <?= View::render('partials/stepper', [
                            'id' => $name, 'name' => $name, 'min' => 0, 'max' => 10000, 'value' => \Psp\Settings::int($name),
                        ]) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php endforeach; ?>
        <button type="submit" class="btn"><?= View::t('common.save') ?></button>
    </form>
</div>

<div class="card" id="cron">
    <div class="card-title"><?= View::icon('schedule') ?><h2><?= View::t('admin.settings.cron') ?></h2></div>
    <p class="small"><?= View::t('admin.settings.cron_intro') ?></p>
    <?= View::render('partials/cron-table', [
        'cronUrl' => $cronUrl, 'cronUser' => $cronUser, 'cronPass' => $cronPass, 'cronLast' => $cronLast, 'cronMasked' => true,
    ]) ?>
    <div class="row">
        <details class="cron-edit">
            <summary class="btn btn-outline"><?= View::icon('edit') ?><?= View::t('admin.settings.cron_edit') ?></summary>
            <form method="post" action="<?= View::url('/admin/settings/cron-credentials') ?>" class="sub-box" data-once>
                <?= Csrf::field() ?>
                <p class="small"><?= View::t('admin.settings.cron_edit_hint') ?></p>
                <div class="grid grid-2">
                    <div class="field">
                        <label for="cron_user"><?= View::t('cron.user') ?></label>
                        <input type="text" id="cron_user" name="cron_user" value="<?= View::e($cronUser) ?>"
                               maxlength="64" pattern="[A-Za-z0-9._\-]{1,64}" required autocomplete="off" spellcheck="false">
                        <p class="hint"><?= View::t('admin.settings.cron_user_hint') ?></p>
                    </div>
                    <div class="field">
                        <label for="cron_password"><?= View::t('admin.settings.cron_new_password') ?></label>
                        <input type="password" id="cron_password" name="cron_password" minlength="<?= AdminSettingsController::CRON_MIN_PASSWORD ?>" maxlength="128" autocomplete="new-password">
                        <p class="hint"><?= View::t('admin.settings.cron_password_hint', ['min' => AdminSettingsController::CRON_MIN_PASSWORD]) ?></p>
                    </div>
                </div>
                <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            </form>
        </details>
        <details>
            <summary class="btn btn-outline"><?= View::icon('refresh') ?><?= View::t('admin.settings.cron_new') ?></summary>
            <form method="post" action="<?= View::url('/admin/settings/cron') ?>" class="confirm-box">
                <?= Csrf::field() ?>
                <p class="small"><?= View::t('admin.settings.cron_new_confirm') ?></p>
                <button type="submit" class="btn btn-danger"><?= View::t('admin.settings.cron_new') ?></button>
            </form>
        </details>
    </div>
</div>

<div class="card" id="enterprise">
    <div class="card-title"><?= View::icon('shield') ?><h2><?= View::t('enterprise.title') ?></h2></div>
    <p class="small"><?= View::t(\Psp\Repository\Enterprise::enabled() ? 'enterprise.settings_on' : 'enterprise.settings_off') ?></p>
    <a class="btn btn-outline" href="<?= View::url('/admin/enterprise') ?>"><?= View::icon('shield') ?><?= View::t('enterprise.settings_link') ?></a>
</div>
