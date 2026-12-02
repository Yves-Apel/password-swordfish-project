<?php
/**
 * Password Swordfish Project
 *
 * Password history. Entries stay encrypted in the page; a password is
 * decrypted only when the user asks for it (eye or copy button).
 *
 * @var list<array<string, mixed>> $batches
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var string $source
 * @var string $used
 * @var bool $notesEnabled
 * @var int $retention
 * @var bool $autoReveal
 * @var array{total: int, used: int, older: array<int, int>} $cleanup
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Url;
use Psp\View;

$hidden = static function () use ($page, $source, $used): string {
    return Csrf::field()
        . '<input type="hidden" name="page" value="' . (int) $page . '">'
        . '<input type="hidden" name="source" value="' . View::e($source) . '">'
        . '<input type="hidden" name="used_filter" value="' . View::e($used) . '">';
};

$noteForm = static function (array $item) use ($hidden, $notesEnabled): string {
    if (!$notesEnabled) {
        return '';
    }
    $id = (int) $item['id'];
    ob_start(); ?>
    <form method="post" action="<?= View::url('/history/item/' . $id . '/note') ?>" class="row">
        <?= $hidden() ?>
        <label class="visually-hidden" for="note-<?= $id ?>"><?= View::t('history.note') ?></label>
        <input type="text" id="note-<?= $id ?>" name="note" maxlength="500" placeholder="<?= View::t((int) $item['has_note'] === 1 ? 'history.note_hidden' : 'history.note_placeholder') ?>">
        <button type="submit" class="btn btn-outline"><?= View::t('common.save') ?></button>
    </form>
    <?php
    return (string) ob_get_clean();
};

$itemRow = static function (array $item, bool $withNote) use ($hidden, $notesEnabled, $noteForm): string {
    $id = (int) $item['id'];
    $isUsed = (int) $item['used'] === 1;
    ob_start(); ?>
    <div class="history-item<?= $isUsed ? ' is-used' : '' ?>">
        <span class="history-secret" id="secret-<?= $id ?>">••••••••••••</span>
        <button type="button" class="btn-icon" data-reveal="<?= View::e(Url::to('/api/history/item/' . $id)) ?>"
                data-target="#secret-<?= $id ?>"<?= $notesEnabled ? ' data-note-target="#note-' . $id . '"' : '' ?>
                aria-pressed="false" title="<?= View::t('history.show') ?>" aria-label="<?= View::t('history.show') ?>"><?= View::icon('visibility') ?></button>
        <button type="button" class="btn-icon" data-copy-url="<?= View::e(Url::to('/api/history/item/' . $id)) ?>"
                title="<?= View::t('common.copy') ?>" aria-label="<?= View::t('common.copy') ?>"><?= View::icon('content_copy') ?></button>
        <?php // With JavaScript the mark is set without reloading, so open groups and shown passwords stay as they are. ?>
        <form method="post" action="<?= View::url('/history/item/' . $id . '/used') ?>" class="inline" data-used-form>
            <?= $hidden() ?>
            <input type="hidden" name="used" value="<?= $isUsed ? '0' : '1' ?>">
            <button type="submit" class="btn btn-text used-toggle<?= $isUsed ? ' is-on' : '' ?>" aria-pressed="<?= $isUsed ? 'true' : 'false' ?>">
                <span class="used-on"><?= View::icon('check_box') ?></span><span class="used-off"><?= View::icon('check_box_outline_blank') ?></span><?= View::t('history.used') ?>
            </button>
        </form>
    </div>
    <?= $withNote ? $noteForm($item) : '' ?>
    <?php
    return (string) ob_get_clean();
};
?>
<div class="page-head">
    <h1><?= View::t('history.title') ?></h1>
    <span class="chip"><?= View::t($total === 1 ? 'history.count_one' : 'history.count', ['count' => $total]) ?></span>
    <?php if ($batches !== []): ?>
        <button type="button" class="btn btn-outline" id="history-reveal-all" aria-pressed="false"<?= $autoReveal ? ' data-auto="1"' : '' ?>
                data-label-show="<?= View::t('history.show_all') ?>" data-label-hide="<?= View::t('history.hide_all') ?>">
            <?= View::icon('visibility') ?><span><?= View::t('history.show_all') ?></span>
        </button>
    <?php endif; ?>
</div>
<?= View::render('enterprise/banner', ['link' => true]) ?>
<?php if ($rescue > 0): ?>
<div class="alert" id="rescue">
    <?= View::icon('settings_backup_restore') ?>
    <div>
        <p><?= View::t('history.rescue_waiting', ['count' => $rescue]) ?></p>
        <details class="inline">
            <summary class="btn btn-outline"><?= View::icon('delete') ?><?= View::t('history.rescue_discard') ?></summary>
            <form method="post" action="<?= View::url('/history/rescue/discard') ?>" class="confirm-box">
                <?= Csrf::field() ?>
                <p><?= View::t('history.rescue_discard_question') ?></p>
                <button type="submit" class="btn btn-danger"><?= View::t('history.rescue_discard') ?></button>
            </form>
        </details>
    </div>
</div>
<?php endif; ?>

<p class="muted small">
    <?= View::t(\Psp\Repository\Enterprise::enabled() ? 'history.encrypted_enterprise' : 'history.encrypted') ?>
    <?= $retention > 0 ? View::t('history.retention', ['days' => $retention]) : View::t('history.retention_never') ?>
    <?= View::t('history.not_a_manager') ?>
</p>

<form method="get" action="<?= View::url('/history') ?>" class="filters card">
    <div class="field">
        <label for="f-source"><?= View::t('history.filter_source') ?></label>
        <select id="f-source" name="source">
            <option value=""><?= View::t('history.all') ?></option>
            <?php foreach (['web', 'mail', 'bookmark'] as $s): ?>
                <option value="<?= $s ?>"<?= $source === $s ? ' selected' : '' ?>><?= View::t('history.source.' . $s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="f-used"><?= View::t('history.filter_used') ?></label>
        <select id="f-used" name="used">
            <option value=""><?= View::t('history.all') ?></option>
            <option value="used"<?= $used === 'used' ? ' selected' : '' ?>><?= View::t('history.only_used') ?></option>
            <option value="unused"<?= $used === 'unused' ? ' selected' : '' ?>><?= View::t('history.only_unused') ?></option>
        </select>
    </div>
    <button type="submit" class="btn btn-outline"><?= View::t('history.filter') ?></button>
</form>

<div class="card">
    <?php if ($batches === []): ?>
        <p class="muted center"><?= View::t('history.empty') ?></p>
    <?php else: ?>
        <?php $filtered = $source !== '' || $used !== ''; ?>
        <div class="history-toolbar no-print">
            <label class="check history-select-all" hidden>
                <input type="checkbox" data-bulk-all><span><?= View::t('history.bulk.select_all') ?></span>
            </label>
            <span class="small muted" data-bulk-count hidden
                  data-one="<?= View::t('history.bulk.selected_one') ?>" data-many="<?= View::t('history.bulk.selected') ?>"></span>
            <div class="history-toolbar-actions">
                <details class="inline" data-bulk-delete>
                    <summary class="btn btn-danger-outline"><?= View::icon('delete') ?><?= View::t('history.bulk.delete') ?></summary>
                    <form method="post" action="<?= View::url('/history/delete-selected') ?>" class="confirm-box" id="history-bulk">
                        <?= $hidden() ?>
                        <p class="small" data-bulk-confirm
                           data-one="<?= View::t('history.bulk.confirm_one') ?>" data-many="<?= View::t('history.bulk.confirm_count') ?>"><?= View::t('history.bulk.confirm') ?></p>
                        <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                    </form>
                </details>
                <?php if ($filtered): ?>
                    <details class="inline">
                        <summary class="btn btn-danger-outline"><?= View::icon('filter_list') ?><?= View::t('history.bulk.delete_filtered', ['count' => $total]) ?></summary>
                        <form method="post" action="<?= View::url('/history/delete-filtered') ?>" class="confirm-box">
                            <?= $hidden() ?>
                            <p class="small"><?= View::t($total === 1 ? 'history.bulk.filtered_confirm_one' : 'history.bulk.filtered_confirm', ['count' => $total]) ?></p>
                            <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        </div>
        <ul class="list">
            <?php foreach ($batches as $batch): ?>
                <?php $count = count($batch['items']); ?>
                <?php $batchUrl = Url::to('/api/history/batch/' . (int) $batch['id']); ?>
                <li data-batch="<?= View::e($batchUrl) ?>">
                    <div class="history-item">
                        <input type="checkbox" class="history-select no-print" name="ids[]" value="<?= (int) $batch['id'] ?>" form="history-bulk"
                               data-bulk-item aria-label="<?= View::t('history.bulk.select_entry') ?>">
                        <div class="history-meta">
                            <?= View::date((string) $batch['created_at']) ?>
                            <span class="chip chip-primary"><?= View::t('history.source.' . $batch['source']) ?><?= $batch['source_label'] ? ': ' . View::e($batch['source_label']) : '' ?></span>
                            <?php if ($count > 1): ?><span class="chip"><?= View::t('history.group', ['count' => $count]) ?></span><?php endif; ?>
                        </div>
                        <?php if ($count > 1): ?>
                            <button type="button" class="btn-icon" data-batch-copy="<?= View::e($batchUrl) ?>"
                                    title="<?= View::t('history.copy_all') ?>" aria-label="<?= View::t('history.copy_all') ?>"><?= View::icon('content_copy') ?></button>
                            <button type="button" class="btn-icon" data-batch-download="<?= View::e($batchUrl) ?>"
                                    data-filename="<?= View::e('passwords-' . str_replace([' ', ':'], ['_', '-'], (string) $batch['created_at']) . '.txt') ?>"
                                    title="<?= View::t('history.download_all') ?>" aria-label="<?= View::t('history.download_all') ?>"><?= View::icon('download') ?></button>
                        <?php endif; ?>
                        <?php if ($count === 1): ?>
                            <?= $itemRow($batch['items'][0], false) ?>
                        <?php endif; ?>
                        <details class="no-print">
                            <summary class="btn-icon" title="<?= View::t('common.delete') ?>" aria-label="<?= View::t('common.delete') ?>"><?= View::icon('delete') ?></summary>
                            <form method="post" action="<?= View::url('/history/batch/' . (int) $batch['id'] . '/delete') ?>" class="confirm-box">
                                <?= $hidden() ?>
                                <p class="small"><?= View::t($count > 1 ? 'history.delete_group_confirm' : 'history.delete_confirm') ?></p>
                                <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                            </form>
                        </details>
                    </div>
                    <?php if ($count === 1): ?>
                        <?= $noteForm($batch['items'][0]) ?>
                    <?php endif; ?>
                    <?php if ($count > 1): ?>
                        <details class="disclose">
                            <summary><?= View::icon('keyboard_arrow_down') ?><?= View::t('history.show_group') ?></summary>
                            <ol class="history-sub">
                                <?php foreach ($batch['items'] as $item): ?>
                                    <li><?= $itemRow($item, true) ?></li>
                                <?php endforeach; ?>
                            </ol>
                        </details>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="<?= View::t('history.pages') ?>">
        <?php $q = static fn (int $p): array => array_filter(['page' => $p > 1 ? $p : null, 'source' => $source ?: null, 'used' => $used ?: null]); ?>
        <?php if ($page > 1): ?>
            <a href="<?= View::url('/history', $q($page - 1)) ?>" aria-label="<?= View::t('history.prev') ?>"><?= View::icon('chevron_left') ?></a>
        <?php endif; ?>
        <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
            <?php if ($p === $page): ?>
                <span aria-current="page"><?= $p ?></span>
            <?php else: ?>
                <a href="<?= View::url('/history', $q($p)) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
        <?php if ($page < $pages): ?>
            <a href="<?= View::url('/history', $q($page + 1)) ?>" aria-label="<?= View::t('history.next') ?>"><?= View::icon('chevron_right') ?></a>
        <?php endif; ?>
    </nav>
<?php endif; ?>

<?php if ($cleanup['total'] > 0): ?>
    <div class="card no-print history-cleanup" id="history-cleanup">
        <div class="card-title"><?= View::icon('cleaning_services') ?><h2><?= View::t('history.cleanup.title') ?></h2></div>
        <p class="muted small"><?= View::t('history.cleanup.intro') ?></p>

        <div class="cleanup-row">
            <div class="cleanup-text">
                <h3><?= View::t('history.cleanup.used_title') ?></h3>
                <p class="small muted"><?= View::t('history.cleanup.used_text') ?></p>
            </div>
            <div class="cleanup-action">
                <?php if ($cleanup['used'] > 0): ?>
                    <details class="inline">
                        <summary class="btn btn-danger-outline"><?= View::t('history.cleanup.used_button', ['count' => $cleanup['used']]) ?></summary>
                        <form method="post" action="<?= View::url('/history/cleanup/used') ?>" class="confirm-box">
                            <?= Csrf::field() ?>
                            <p class="small"><?= View::t($cleanup['used'] === 1 ? 'history.cleanup.used_confirm_one' : 'history.cleanup.used_confirm', ['count' => $cleanup['used']]) ?></p>
                            <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                        </form>
                    </details>
                <?php else: ?>
                    <span class="small muted"><?= View::t('history.cleanup.used_none') ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($cleanup['older'] !== []): ?>
            <div class="cleanup-row">
                <div class="cleanup-text">
                    <h3><?= View::t('history.cleanup.older_title') ?></h3>
                    <p class="small muted"><?= View::t('history.cleanup.older_text') ?> <?= View::t('history.cleanup.older_note') ?></p>
                </div>
                <div class="cleanup-action">
                    <label class="visually-hidden" for="cleanup-days"><?= View::t('history.cleanup.older_label') ?></label>
                    <select id="cleanup-days" name="days" form="cleanup-older" data-confirm-target="#cleanup-older-text">
                        <?php foreach ($cleanup['older'] as $days => $count): ?>
                            <?php $period = View::t('history.cleanup.days.' . $days); ?>
                            <option value="<?= (int) $days ?>"<?= $days === 30 ? ' selected' : '' ?>
                                    data-confirm="<?= View::t('history.cleanup.older_confirm', ['period' => $period, 'count' => $count]) ?>">
                                <?= View::t('history.cleanup.older_label') ?> <?= View::t('history.cleanup.older_option', ['period' => $period, 'count' => $count]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <details class="inline">
                        <summary class="btn btn-danger-outline"><?= View::t('history.cleanup.older_button') ?></summary>
                        <form method="post" action="<?= View::url('/history/cleanup/older') ?>" class="confirm-box" id="cleanup-older">
                            <?= Csrf::field() ?>
                            <p class="small" id="cleanup-older-text"><?= View::t('history.cleanup.older_confirm_generic') ?></p>
                            <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                        </form>
                    </details>
                </div>
            </div>
        <?php endif; ?>

        <div class="cleanup-row">
            <div class="cleanup-text">
                <h3><?= View::t('history.cleanup.all_title') ?></h3>
                <p class="small muted"><?= View::t($cleanup['total'] === 1 ? 'history.cleanup.all_text_one' : 'history.cleanup.all_text', ['count' => $cleanup['total']]) ?></p>
            </div>
            <div class="cleanup-action">
                <details class="inline">
                    <summary class="btn btn-danger-outline"><?= View::t('history.cleanup.all_button') ?></summary>
                    <form method="post" action="<?= View::url('/history/cleanup/all') ?>" class="confirm-box">
                        <?= Csrf::field() ?>
                        <?php $word = View::t('history.cleanup.all_word'); ?>
                        <p class="small"><?= View::t('history.cleanup.all_confirm', ['word' => $word]) ?></p>
                        <div class="field">
                            <label for="cleanup-all-word"><?= View::t('history.cleanup.all_label') ?></label>
                            <input type="text" id="cleanup-all-word" name="confirm_word" autocomplete="off" required
                                   placeholder="<?= $word ?>" data-confirm-word="<?= $word ?>" data-confirm-label="<?= View::t('history.cleanup.all_label') ?>">
                        </div>
                        <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                    </form>
                </details>
            </div>
        </div>
    </div>
<?php endif; ?>
