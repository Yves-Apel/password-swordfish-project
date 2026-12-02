<?php
/**
 * Password Swordfish Project
 *
 * @var list<array<string, mixed>> $profiles
 * @var array<string, mixed> $defaults
 * @var string|null $error
 * @var string $name
 * @var string $short
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Controller\ProfileController;
use Psp\Csrf;
use Psp\Lang;
use Psp\Mail\Commands;
use Psp\Mail\SystemMailbox;
use Psp\Repository\Bookmarks;
use Psp\View;

$summary = static fn (array $o): string => ProfileController::summary($o);
// Mail commands: two ready-made commands per profile, to copy into a mail signature.
$mailCommands = SystemMailbox::active();
$copyButton = static fn (string $text): string => '<button type="button" class="btn-icon" data-copy-text="' . View::e($text) . '" title="'
    . View::t('profiles.copy_command') . '" aria-label="' . View::t('profiles.copy_command') . ': ' . View::e($text) . '">' . View::icon('content_copy') . '</button>';
?>
<div class="page-head"><h1><?= View::t('profiles.title') ?></h1></div>
<p class="muted"><?= View::t('profiles.intro') ?></p>

<?php
$isAdmin = in_array($user['role'] ?? '', ['admin', 'superadmin'], true);
$own = array_values(array_filter($profiles, static fn (array $p): bool => $p['shared'] === 0));
$sharedList = array_values(array_filter($profiles, static fn (array $p): bool => $p['shared'] === 1));
$confirmForm = static function (string $action, string $icon, string $title, array $paragraphs, string $button, bool $danger = true): string {
    $html = '<details class="inline"><summary class="btn-icon" title="' . View::e($title) . '" aria-label="' . View::e($title) . '">'
        . View::icon($icon) . '</summary><form method="post" action="' . View::url($action) . '" class="confirm-box">' . Csrf::field();
    foreach ($paragraphs as $text) {
        $html .= '<p class="small">' . $text . '</p>';
    }
    return $html . '<button type="submit" class="btn' . ($danger ? ' btn-danger' : '') . '">' . View::e($button) . '</button></form></details>';
};
$postButton = static fn (string $action, string $icon, string $title): string
    => '<form method="post" action="' . View::url($action) . '" class="inline">' . Csrf::field()
        . '<button type="submit" class="btn-icon" title="' . View::e($title) . '" aria-label="' . View::e($title) . '">' . View::icon($icon) . '</button></form>';
// One profile row; $shared rows can be changed by admins only.
$row = static function (array $p) use ($summary, $mailCommands, $copyButton, $isAdmin, $confirmForm, $postButton, $user, $own): string {
    $id = (int) $p['id'];
    $shared = $p['shared'] === 1;
    $default = (int) $p['is_default'] === 1;
    ob_start(); ?>
    <li class="row">
        <div class="spacer">
            <strong><?= View::e($p['name']) ?></strong>
            <?php if ($p['system'] === 1): ?>
                <span class="chip" title="<?= View::t('profiles.system_hint') ?>"><?= View::t('profiles.system_chip') ?></span>
            <?php endif; ?>
            <?php if ($default): ?>
                <span class="chip chip-primary"><?= View::icon('star-fill', 'icon') ?><?= View::t('profiles.default') ?></span>
            <?php endif; ?>
            <div class="small muted"><?= $summary($p['options']) ?></div>
            <?php if ($mailCommands): ?>
                <?php $byName = 'pw ' . $p['name']; $byShort = $p['short'] !== '' ? 'pw ' . $p['short'] : ''; $byShortcut = Commands::shortcuts($p['options'], Lang::current()); ?>
                <div class="shortcut-row">
                    <span class="small muted"><?= View::t('profiles.by_mail') ?></span>
                    <?php if ($byShort !== ''): ?>
                        <span class="shortcut"><code><?= View::e($byShort) ?></code><?= $copyButton($byShort) ?></span>
                    <?php endif; ?>
                    <span class="shortcut"><code><?= View::e($byName) ?></code><?= $copyButton($byName) ?></span>
                    <span class="shortcut"><code><?= View::e($byShortcut) ?></code><?= $copyButton($byShortcut) ?></span>
                </div>
            <?php endif; ?>
        </div>
        <?php if (!$shared || $isAdmin): ?>
            <a class="btn-icon" href="<?= View::url('/profiles/' . $id) ?>" title="<?= View::t('common.edit') ?>" aria-label="<?= View::t('common.edit') ?>"><?= View::icon('edit') ?></a>
        <?php endif; ?>
        <?php if (!$default): ?>
            <?= $postButton('/profiles/' . $id . '/default', 'star', View::t('profiles.make_default')) ?>
        <?php endif; ?>
        <?php if ($shared): ?>
            <?= $postButton('/profiles/' . $id . '/copy', 'content_copy', View::t('profiles.copy_own')) ?>
            <?php if ($isAdmin && $p['system'] === 0): ?>
                <?= $confirmForm('/profiles/' . $id . '/unshare', 'person', View::t('profiles.unshare'),
                    [View::t('profiles.unshare_confirm', ['name' => $p['name']])], View::t('profiles.unshare_button')) ?>
                <?= $confirmForm('/profiles/' . $id . '/delete', 'delete', View::t('common.delete'),
                    [View::t('profiles.delete_shared_confirm', ['name' => $p['name']])], View::t('common.delete')) ?>
            <?php endif; ?>
        <?php else: ?>
            <?php if ($isAdmin): ?>
                <?= $confirmForm('/profiles/' . $id . '/share', 'group', View::t('profiles.share'),
                    [View::t('profiles.share_confirm', ['name' => $p['name']])], View::t('profiles.share_button'), false) ?>
            <?php endif; ?>
            <?php if (!$default || count($own) === 1): ?>
                <?php
                $linked = Bookmarks::linkedTo((int) $user['id'], $id);
                $texts = [View::t('profiles.delete_confirm', ['name' => $p['name']])];
                if ($linked !== []) {
                    $texts[] = '<strong>' . View::t('profiles.delete_bookmarks', ['names' => implode(', ', array_map(static fn (array $b): string => $b['name'], $linked))]) . '</strong>';
                }
                ?>
                <?= $confirmForm('/profiles/' . $id . '/delete', 'delete', View::t('common.delete'), $texts, View::t('common.delete')) ?>
            <?php endif; ?>
        <?php endif; ?>
    </li>
    <?php return (string) ob_get_clean();
};
?>
<div class="card">
    <?php if ($sharedList !== []): ?>
        <div class="card-title"><?= View::icon('person') ?><h2><?= View::t('profiles.own_title') ?></h2></div>
    <?php endif; ?>
    <?php if ($own === []): ?>
        <p class="muted small"><?= View::t('profiles.own_none') ?></p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($own as $p): ?><?= $row($p) ?><?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php if ($sharedList !== []): ?>
    <div class="card">
        <div class="card-title"><?= View::icon('group') ?><h2><?= View::t('profiles.shared_title') ?></h2></div>
        <p class="small muted"><?= View::t($isAdmin ? 'profiles.shared_intro_admin' : 'profiles.shared_intro') ?></p>
        <ul class="list">
            <?php foreach ($sharedList as $p): ?><?= $row($p) ?><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-title"><?= View::icon('add') ?><h2><?= View::t('profiles.new') ?></h2></div>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/profiles') ?>" data-once>
        <?= Csrf::field() ?>
        <div class="field">
            <label for="p-name"><?= View::t('profiles.name') ?></label>
            <input type="text" id="p-name" name="name" value="<?= View::e($name) ?>" maxlength="60" required>
        </div>
        <div class="field">
            <label for="p-short"><?= View::t('profiles.short') ?></label>
            <input type="text" id="p-short" name="short" value="<?= View::e($short ?? '') ?>" maxlength="20" class="mono" autocapitalize="none" spellcheck="false" placeholder="my20" aria-describedby="p-short-hint">
            <p class="small muted" id="p-short-hint"><?= View::t('profiles.short_hint') ?></p>
        </div>
        <?= View::render('profiles/options-fields', ['options' => $defaults]) ?>
        <label class="check"><input type="checkbox" name="is_default" value="1"><span><?= View::t('profiles.set_default') ?></span></label>
        <button type="submit" class="btn"><?= View::t('profiles.create') ?></button>
    </form>
</div>
<?php if ($mailCommands): ?>
    <p class="small muted page-note"><?= View::icon('lock') ?><span><?= View::t('profiles.private_note') ?></span></p>
<?php endif; ?>
