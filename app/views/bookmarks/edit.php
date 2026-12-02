<?php
/**
 * Password Swordfish Project
 *
 * Edit a bookmark. The key stays the same, so the browser bookmark keeps
 * working.
 *
 * @var array<string, mixed> $bookmark
 * @var list<array<string, mixed>> $profiles
 * @var string|null $error
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Generator\Options;
use Psp\Repository\Bookmarks;
use Psp\View;

$fixed = $bookmark['options'] !== null;
?>
<div class="page-head"><h1><?= View::t('bookmarks.edit_title') ?></h1></div>

<div class="card card-narrow-wide">
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= View::icon('error') ?><p><?= View::t($error) ?></p></div>
    <?php endif; ?>
    <p class="small muted"><?= View::t('bookmarks.edit_hint') ?></p>
    <form method="post" action="<?= View::url('/bookmarks/' . (int) $bookmark['id']) ?>" data-once>
        <?= Csrf::field() ?>
        <?= View::render('bookmarks/fields', [
            'name'       => (string) $bookmark['name'],
            'source'     => Bookmarks::source($bookmark),
            'profileId'  => (int) $bookmark['profile_id'],
            'deviceLock' => (int) $bookmark['device_lock'] === 1,
            'options'    => $fixed ? Options::fromJson((string) $bookmark['options']) : Options::defaults(),
            'profiles'   => $profiles,
        ]) ?>
        <div class="row">
            <button type="submit" class="btn"><?= View::t('common.save') ?></button>
            <a class="btn btn-text" href="<?= View::url('/bookmarks') ?>"><?= View::t('common.cancel') ?></a>
        </div>
    </form>
</div>
