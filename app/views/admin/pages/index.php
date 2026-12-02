<?php
/**
 * Password Swordfish Project
 *
 * @var list<array<string, mixed>> $pages
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Lang;
use Psp\Repository\Pages;
use Psp\View;

?>
<div class="page-head">
    <h1><?= View::t('pages.title') ?></h1>
</div>
<p class="muted"><?= View::t('pages.intro') ?></p>

<?php $mainLang = Pages::mainLang(); $mainName = Pages::languages()[$mainLang]; ?>
<form method="post" action="<?= View::url('/admin/pages/language') ?>" class="card">
    <?= Csrf::field() ?>
    <div class="card-title"><?= View::icon('article') ?><h2><?= View::t('pages.lang_title') ?></h2></div>
    <p class="small"><?= View::t('pages.lang_intro') ?></p>
    <div class="row sender-add">
        <label class="visually-hidden" for="pages_lang"><?= View::t('pages.lang_title') ?></label>
        <select id="pages_lang" name="pages_lang">
            <?php foreach (Pages::languages() as $code => $name): ?>
                <option value="<?= View::e($code) ?>"<?= $code === $mainLang ? ' selected' : '' ?>><?= View::e($name) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline"><?= View::t('common.save') ?></button>
    </div>
    <p class="hint"><?= View::t('pages.lang_hint') ?></p>
</form>

<div class="card">
    <ul class="list">
        <?php foreach ($pages as $page): ?>
            <?php
            $text = Pages::text($page, Lang::current());
            $title = $text['title'] ?? Pages::defaultTitle($page, Lang::current());
            $langs = array_keys(array_filter($page['texts'], static fn (array $t): bool => trim((string) $t['body']) !== ''));
            ?>
            <li class="item-row">
                <div class="item-main">
                    <strong><?= View::e($title) ?></strong>
                    <?php if ($page['kind'] !== Pages::CUSTOM): ?><span class="chip"><?= View::t('pages.fixed') ?></span><?php endif; ?>
                    <?php if ($text === null): ?>
                        <span class="chip chip-warning"><?= View::t('pages.empty_main', ['lang' => $mainName]) ?></span>
                    <?php else: ?>
                        <?php foreach ($langs as $code): ?><span class="chip chip-primary"><?= View::e(strtoupper((string) $code)) ?></span><?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ((int) $page['in_footer'] !== 1): ?><span class="chip"><?= View::t('pages.not_in_footer') ?></span><?php endif; ?>
                    <div class="small muted mono">/p/<?= View::e((string) $page['slug']) ?></div>
                </div>
                <div class="actions">
                    <?php if ($text !== null): ?>
                        <a class="btn-icon" href="<?= View::publicUrl('/p/' . $page['slug']) ?>" target="_blank" rel="noopener" title="<?= View::t('pages.view') ?>" aria-label="<?= View::t('pages.view') ?>"><?= View::icon('open_in_new') ?></a>
                    <?php endif; ?>
                    <a class="btn-icon" href="<?= View::url('/admin/pages/' . $page['id']) ?>" title="<?= View::t('common.edit') ?>" aria-label="<?= View::t('common.edit') ?>"><?= View::icon('edit') ?></a>
                    <?php if ($page['kind'] === Pages::CUSTOM): ?>
                        <details class="inline">
                            <summary class="btn-icon" title="<?= View::t('common.delete') ?>" aria-label="<?= View::t('common.delete') ?>"><?= View::icon('delete') ?></summary>
                            <form method="post" action="<?= View::url('/admin/pages/' . $page['id'] . '/delete') ?>" class="confirm-box">
                                <?= Csrf::field() ?>
                                <p class="small"><?= View::t('pages.delete_confirm', ['title' => $title]) ?></p>
                                <button type="submit" class="btn btn-danger"><?= View::t('common.delete') ?></button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('add') ?><h2><?= View::t('pages.add_title') ?></h2></div>
    <form method="post" action="<?= View::url('/admin/pages') ?>">
        <?= Csrf::field() ?>
        <label for="page-title"><?= View::t('pages.add_label') ?></label>
        <div class="row sender-add">
            <input type="text" id="page-title" name="title" required maxlength="120" placeholder="<?= View::t('pages.add_placeholder') ?>">
            <button type="submit" class="btn"><?= View::icon('add') ?><?= View::t('pages.add') ?></button>
        </div>
        <p class="hint"><?= View::t('pages.add_hint') ?></p>
    </form>
</div>
