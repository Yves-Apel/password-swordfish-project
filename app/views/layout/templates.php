<?php
/**
 * Password Swordfish Project
 *
 * HTML templates cloned by app.js (no inline scripts needed).
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<dialog id="psp-dialog" class="dialog" aria-labelledby="psp-dialog-text">
    <form method="dialog">
        <p id="psp-dialog-text"></p>
        <div class="field" id="psp-dialog-field" hidden>
            <label for="psp-dialog-input" id="psp-dialog-input-label"></label>
            <input type="text" id="psp-dialog-input" autocomplete="off" autocapitalize="off" spellcheck="false">
        </div>
        <label class="check" id="psp-dialog-check" hidden>
            <input type="checkbox" id="psp-dialog-checkbox">
            <span id="psp-dialog-check-text"></span>
        </label>
        <div class="row row-end">
            <button type="submit" value="cancel" class="btn btn-text" id="psp-dialog-cancel"></button>
            <button type="submit" value="ok" class="btn" id="psp-dialog-ok"></button>
        </div>
    </form>
</dialog>
<template id="tpl-pw-toggle">
    <button type="button" class="btn-icon pw-toggle" aria-pressed="false">
        <span class="pw-toggle-show"><?= View::icon('visibility') ?></span>
        <span class="pw-toggle-hide" hidden><?= View::icon('visibility_off') ?></span>
    </button>
</template>
