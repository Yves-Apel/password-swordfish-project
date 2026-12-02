<?php
/**
 * Password Swordfish Project
 *
 * The page a functional bookmark opens (/g#k=…). Everything happens in
 * bookmark-page.js; without JavaScript a notice is shown. No cookie, no
 * login.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Url;
use Psp\View;
?>
<noscript>
    <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('gen.needs_js') ?></p></div>
</noscript>

<div class="card bookmark-page" id="bookmark" hidden
     data-api="<?= View::e(Url::to('/api/g')) ?>"
     data-approve="<?= View::e(Url::to('/bookmarks/approve')) ?>">
    <h1 class="bookmark-title" id="bm-title"><?= View::icon('bookmark') ?><span><?= View::t('bookmark.title') ?></span></h1>

    <div id="bm-loading" class="muted"><?= View::t('bookmark.loading') ?></div>

    <ul class="bm-list" id="bm-list" hidden></ul>

    <div id="bm-actions" class="row" hidden>
        <button type="button" class="btn btn-lg" id="bm-refresh"><?= View::icon('refresh') ?><span><?= View::t('gen.regenerate_short') ?></span></button>
        <button type="button" class="btn btn-lg btn-outline" id="bm-copy-all" hidden><?= View::icon('content_copy') ?><span><?= View::t('js.copy-all') ?></span></button>
    </div>
    <p class="small muted bm-saved" id="bm-saved" hidden></p>

    <div class="alert alert-error" id="bm-error" role="alert" hidden><?= View::icon('error') ?><p></p></div>
    <p id="bm-approve" hidden><a class="btn" href="#"><?= View::icon('devices') ?><?= View::t('devices.approve_this') ?></a></p>
</div>
