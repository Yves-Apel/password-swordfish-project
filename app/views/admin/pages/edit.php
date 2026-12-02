<?php
/**
 * Password Swordfish Project
 *
 * Edit an additional page: title and Markdown text per language, typed in
 * or uploaded as a .md file. The fields of all languages belong to one
 * form ("page-form"); the template buttons are separate forms.
 *
 * @var array<string, mixed> $page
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

$id = (int) $page['id'];
$text = Pages::text($page, Lang::current());
$title = $text['title'] ?? Pages::defaultTitle($page, Lang::current());
$isPrivacy = $page['kind'] === Pages::PRIVACY;
?>
<div class="page-head">
    <h1><?= View::e($title) ?></h1>
    <?php if ($text !== null): ?>
        <a class="btn btn-outline" href="<?= View::publicUrl('/p/' . $page['slug']) ?>" target="_blank" rel="noopener"><?= View::icon('open_in_new') ?><?= View::t('pages.view') ?></a>
    <?php endif; ?>
</div>
<p><a href="<?= View::url('/admin/pages') ?>"><?= View::icon('chevron_left') ?><?= View::t('pages.back') ?></a></p>

<form method="post" action="<?= View::url('/admin/pages/' . $id) ?>" enctype="multipart/form-data" id="page-form" class="card">
    <?= Csrf::field() ?>
    <p class="small muted"><?= View::t('pages.address') ?> <span class="mono">/p/<?= View::e((string) $page['slug']) ?></span></p>
    <label class="switch">
        <span><?= View::t('pages.in_footer') ?></span>
        <input type="checkbox" name="in_footer" value="1"<?= (int) $page['in_footer'] === 1 ? ' checked' : '' ?>>
    </label>
    <div class="field field-narrow">
        <label for="position"><?= View::t('pages.position') ?></label>
        <input type="number" id="position" name="position" min="0" max="9999" value="<?= (int) $page['position'] ?>">
        <p class="hint"><?= View::t('pages.position_hint') ?></p>
    </div>
</form>

<?php $mainLang = Pages::mainLang(); ?>
<?php foreach (Pages::editLanguages() as $code => $name): ?>
    <?php
    $t = $page['texts'][$code] ?? ['title' => '', 'body' => ''];
    $isMain = $code === $mainLang;
    ?>
    <?php if (!$isMain): ?>
    <details class="card disclose lang-optional" id="lang-<?= View::e($code) ?>"<?= trim((string) $t['body']) !== '' ? ' open' : '' ?>>
        <summary><?= View::icon('add') ?><?= View::t('pages.translation', ['lang' => $name]) ?></summary>
        <p class="small muted"><?= View::t('pages.translation_hint') ?></p>
    <?php else: ?>
    <div class="card" id="lang-<?= View::e($code) ?>">
        <div class="card-title"><?= View::icon('article') ?><h2><?= View::e($name) ?></h2><span class="chip chip-primary"><?= View::t('pages.main_lang') ?></span></div>
        <p class="small muted"><?= View::t('pages.main_lang_hint') ?></p>
    <?php endif; ?>
        <div class="field">
            <label for="title-<?= View::e($code) ?>"><?= View::t('pages.field_title') ?></label>
            <input type="text" id="title-<?= View::e($code) ?>" name="title_<?= View::e($code) ?>" form="page-form" maxlength="120"
                   value="<?= View::e((string) $t['title']) ?>" placeholder="<?= View::e(Pages::defaultTitle($page, $code)) ?>">
        </div>
        <div class="field">
            <label for="body-<?= View::e($code) ?>"><?= View::t('pages.field_body') ?></label>
            <textarea id="body-<?= View::e($code) ?>" name="body_<?= View::e($code) ?>" form="page-form" rows="16" class="mono markdown-input"
                      spellcheck="true" lang="<?= View::e($code) ?>"><?= View::e((string) $t['body']) ?></textarea>
            <p class="hint"><?= View::t('pages.body_hint_safe') ?></p>
        </div>
        <div class="field">
            <label for="file-<?= View::e($code) ?>"><?= View::icon('upload_file') ?><?= View::t('pages.field_file') ?></label>
            <input type="file" id="file-<?= View::e($code) ?>" name="file_<?= View::e($code) ?>" form="page-form" accept=".md,.markdown,.txt,text/markdown,text/plain">
            <p class="hint"><?= View::t('pages.file_hint') ?></p>
        </div>
        <?php if ($isPrivacy && is_file(PSP_LANG . '/' . $code . '/privacy-template.md')): ?>
            <details class="inline">
                <summary class="btn btn-outline"><?= View::icon('article') ?><?= View::t('pages.template') ?></summary>
                <form method="post" action="<?= View::url('/admin/pages/' . $id . '/template') ?>" class="confirm-box">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="lang" value="<?= View::e($code) ?>">
                    <p class="small"><?= View::t(trim((string) $t['body']) === '' ? 'pages.template_confirm_empty' : 'pages.template_confirm', ['lang' => $name]) ?></p>
                    <button type="submit" class="btn<?= trim((string) $t['body']) === '' ? '' : ' btn-danger' ?>"><?= View::t('pages.template_insert') ?></button>
                </form>
            </details>
        <?php endif; ?>
    <?php if (!$isMain): ?>
    </details>
    <?php else: ?>
    </div>
    <?php endif; ?>
<?php endforeach; ?>

<details class="card disclose">
    <summary><?= View::icon('info') ?><?= View::t('pages.help_title') ?></summary>
    <pre class="markdown-help"><?= View::t('pages.help') ?></pre>
</details>

<div class="save-bar">
    <button type="submit" form="page-form" class="btn btn-lg"><?= View::t('common.save') ?></button>
</div>
