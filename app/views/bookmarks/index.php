<?php
/**
 * Password Swordfish Project
 *
 * Bookmarks and approved devices.
 *
 * @var array<string, mixed> $user
 * @var list<array<string, mixed>> $bookmarks
 * @var list<array<string, mixed>> $profiles
 * @var list<array<string, mixed>> $devices
 * @var array<string, mixed>|null $current  this browser's device, if approved
 * @var array{id: int, name: string, url: string}|null $newKey  shown once
 * @var string|null $error
 * @var array<string, mixed> $values
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Controller\ProfileController;
use Psp\Csrf;
use Psp\Generator\Options;
use Psp\Repository\Bookmarks;
use Psp\View;

$settings = static function (array $b): string {
    return match (Bookmarks::source($b)) {
        Bookmarks::SOURCE_PROFILE => View::t('bookmarks.uses_profile', ['name' => (string) $b['profile_name']]),
        Bookmarks::SOURCE_FIXED   => View::t('bookmarks.uses_fixed') . ': ' . ProfileController::summary(Options::fromJson((string) $b['options'])),
        default                   => View::t('bookmarks.uses_default'),
    };
};
$values += ['name' => '', 'source' => Bookmarks::SOURCE_DEFAULT, 'profile_id' => '', 'device_lock' => false, 'options' => null];
?>
<div class="page-head"><h1><?= View::t('bookmarks.title') ?></h1></div>
<p class="muted"><?= View::t('bookmarks.intro') ?></p>

<?php if ($newKey !== null): ?>
    <div class="card card-highlight" id="new-key" data-id="<?= (int) $newKey['id'] ?>">
        <div class="card-title"><?= View::icon('bookmark') ?><h2><?= View::t('bookmarks.new_link') ?></h2></div>
        <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('bookmarks.new_link_once') ?></p></div>
        <label class="label" for="bookmark-url"><?= View::t('bookmarks.link') ?></label>
        <div class="row nowrap">
            <input type="text" id="bookmark-url" class="mono" value="<?= View::e($newKey['url']) ?>" readonly>
            <button type="button" class="btn btn-outline" data-copy-target="#bookmark-url"><?= View::icon('content_copy') ?><span><?= View::t('js.copy') ?></span></button>
        </div>
        <p class="small bm-copy-hint"><?= View::t('bookmarks.new_link_copy') ?></p>

        <div class="bm-drag-row no-print">
            <p class="small"><?= View::t('bookmarks.new_link_drag') ?></p>
            <!-- The link text becomes the bookmark's name when dragged. -->
            <a class="bm-drag" href="<?= View::e($newKey['url']) ?>" draggable="true" data-bookmark-drag
               title="<?= View::t('bookmarks.drag_title') ?>"><?= View::icon('bookmark') ?><span><?= View::e($newKey['name']) ?></span></a>
        </div>

        <p class="small muted"><?= View::t('bookmarks.warning') ?></p>
        <div class="row bm-done-row no-print">
            <a class="btn" href="<?= View::url('/bookmarks') ?>"><?= View::icon('check') ?><?= View::t('bookmarks.done') ?></a>
            <a class="btn btn-text" href="<?= View::e($newKey['url']) ?>" target="_blank" rel="noopener noreferrer"><?= View::icon('open_in_new') ?><?= View::t('bookmarks.try') ?></a>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-title"><?= View::icon('bookmark') ?><h2><?= View::t('bookmarks.list') ?></h2></div>
    <?php if ($bookmarks === []): ?>
        <p class="muted"><?= View::t('bookmarks.none') ?></p>
    <?php else: ?>
        <ul class="bm-grid">
            <?php foreach ($bookmarks as $b): ?>
                <?php $id = (int) $b['id']; $revoked = $b['revoked_at'] !== null; ?>
                <li class="bm-card<?= $revoked ? ' is-revoked' : '' ?>">
                    <div class="bm-card-head">
                        <span class="bm-icon" aria-hidden="true"><?= View::icon($revoked ? 'block' : 'bookmark') ?></span>
                        <div class="bm-title">
                            <strong><?= View::e($b['name']) ?></strong>
                            <span class="chips">
                                <?php if ($revoked): ?><span class="chip"><?= View::t('bookmarks.revoked_chip') ?></span><?php endif; ?>
                                <?php if ((int) $b['device_lock'] === 1): ?><span class="chip"><?= View::icon('devices') ?><?= View::t('bookmarks.device_chip') ?></span><?php endif; ?>
                            </span>
                        </div>
                        <div class="actions">
                            <a class="btn-icon" href="<?= View::url('/bookmarks/' . $id) ?>" title="<?= View::t('common.edit') ?>" aria-label="<?= View::t('common.edit') ?>"><?= View::icon('edit') ?></a>
                            <details class="inline">
                                <summary class="btn-icon" title="<?= View::t('bookmarks.new_key') ?>" aria-label="<?= View::t('bookmarks.new_key') ?>"><?= View::icon('key') ?></summary>
                                <form method="post" action="<?= View::url('/bookmarks/' . $id . '/key') ?>" class="confirm-box">
                                    <?= Csrf::field() ?>
                                    <p class="small"><?= View::t('bookmarks.new_key_confirm') ?></p>
                                    <button type="submit" class="btn"><?= View::t('bookmarks.new_key') ?></button>
                                </form>
                            </details>
                            <?php if (!$revoked): ?>
                                <details class="inline">
                                    <summary class="btn-icon" title="<?= View::t('bookmarks.revoke') ?>" aria-label="<?= View::t('bookmarks.revoke') ?>"><?= View::icon('block') ?></summary>
                                    <form method="post" action="<?= View::url('/bookmarks/' . $id . '/revoke') ?>" class="confirm-box">
                                        <?= Csrf::field() ?>
                                        <p class="small"><?= View::t('bookmarks.revoke_confirm') ?></p>
                                        <button type="submit" class="btn btn-danger"><?= View::t('bookmarks.revoke') ?></button>
                                    </form>
                                </details>
                            <?php endif; ?>
                            <details class="inline">
                                <summary class="btn-icon" title="<?= View::t('common.delete') ?>" aria-label="<?= View::t('common.delete') ?>"><?= View::icon('delete') ?></summary>
                                <form method="post" action="<?= View::url('/bookmarks/' . $id . '/delete') ?>" class="confirm-box">
                                    <?= Csrf::field() ?>
                                    <p class="small"><?= View::t('bookmarks.delete_confirm', ['name' => $b['name']]) ?></p>
                                    <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                                </form>
                            </details>
                        </div>
                    </div>
                    <dl class="bm-meta">
                        <dt><?= View::icon('tune') ?><?= View::t('bookmarks.settings_label') ?></dt>
                        <dd><?= $settings($b) ?></dd>
                        <dt><?= View::icon('schedule') ?><?= View::t('bookmarks.last_used') ?></dt>
                        <dd><?= View::date($b['last_used_at']) ?></dd>
                    </dl>
                    <?php if ((int) $b['profile_missing'] === 1): ?>
                        <p class="small warning-text"><?= View::icon('warning') ?><?= View::t('bookmarks.profile_missing') ?></p>
                    <?php endif; ?>
                    <div class="bm-link no-print">
                        <?php if ($revoked): ?>
                            <p class="small muted"><?= View::t('bookmarks.revoked_hint') ?></p>
                        <?php else: ?>
                            <?php // The link is fetched only on request, so it is never part of the page (cache, screenshots of the list). ?>
                            <button type="button" class="btn btn-outline" data-bookmark-link="<?= View::url('/bookmarks/' . $id . '/link') ?>">
                                <?= View::icon('link') ?><?= View::t('bookmarks.show_link') ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <p class="small muted"><?= View::t('bookmarks.new_tab_hint') ?></p>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('add') ?><h2><?= View::t('bookmarks.create_title') ?></h2></div>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?= View::url('/bookmarks') ?>" data-once>
        <?= Csrf::field() ?>
        <?= View::render('bookmarks/fields', [
            'name'       => (string) $values['name'],
            'source'     => (string) $values['source'],
            'profileId'  => (int) $values['profile_id'],
            'deviceLock' => (bool) $values['device_lock'],
            'options'    => $values['options'] ?? Options::defaults(),
            'profiles'   => $profiles,
        ]) ?>
        <p class="small muted"><?= View::t('bookmarks.warning') ?></p>
        <button type="submit" class="btn"><?= View::icon('bookmark') ?><?= View::t('bookmarks.create') ?></button>
    </form>
</div>

<div class="card" id="devices">
    <div class="card-title"><?= View::icon('devices') ?><h2><?= View::t('devices.title') ?></h2></div>
    <p class="small"><?= View::t('devices.intro') ?></p>
    <?php if ($devices === []): ?>
        <p class="muted"><?= View::t('devices.none') ?></p>
    <?php else: ?>
        <ul class="list">
            <?php foreach ($devices as $d): ?>
                <?php $id = (int) $d['id']; $revoked = $d['revoked_at'] !== null; ?>
                <li class="bookmark-item<?= $revoked ? ' is-revoked' : '' ?>">
                    <div class="bookmark-main">
                        <strong><?= View::e($d['label']) ?></strong>
                        <span class="chips">
                            <?php if ($current !== null && (int) $current['id'] === $id): ?><span class="chip chip-primary"><?= View::t('devices.this') ?></span><?php endif; ?>
                            <?php if ($revoked): ?><span class="chip"><?= View::icon('block') ?><?= View::t('devices.blocked') ?></span><?php endif; ?>
                        </span>
                        <div class="small muted"><?= View::t('devices.approved_at') ?>: <?= View::date($d['created_at']) ?> · <?= View::t('bookmarks.last_used') ?>: <?= View::date($d['last_used_at']) ?></div>
                    </div>
                    <div class="actions">
                        <?php if (!$revoked): ?>
                            <form method="post" action="<?= View::url('/devices/' . $id . '/revoke') ?>">
                                <?= Csrf::field() ?>
                                <button type="submit" class="btn-icon" title="<?= View::t('devices.block') ?>" aria-label="<?= View::t('devices.block') ?>"><?= View::icon('block') ?></button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="<?= View::url('/devices/' . $id . '/delete') ?>">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn-icon" title="<?= View::t('common.delete') ?>" aria-label="<?= View::t('common.delete') ?>"><?= View::icon('delete') ?></button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($current === null): ?>
        <form method="post" action="<?= View::url('/bookmarks/approve') ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="return" value="bookmarks">
            <button type="submit" class="btn btn-outline"><?= View::icon('devices') ?><?= View::t('devices.approve_this') ?></button>
        </form>
    <?php endif; ?>
</div>
