<?php
/**
 * Password Swordfish Project
 *
 * Number field with large minus and plus buttons (the browser's own
 * arrows are too small to hit, especially on phones). The buttons are
 * wired up in app.js; holding a button repeats the step. Without
 * JavaScript the field still works as a plain number input.
 *
 * @var string $id
 * @var int $min
 * @var int $max
 * @var int $value
 * @var string|null $name         form field name (optional)
 * @var string|null $describedBy  id of a hint (optional)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$name ??= null;
$describedBy ??= null;
?>
<span class="stepper">
    <button type="button" class="stepper-btn" data-step="-1" data-for="<?= View::e($id) ?>" tabindex="-1"
            aria-label="<?= View::t('common.decrease') ?>" title="<?= View::t('common.decrease') ?>">−</button>
    <input type="number" id="<?= View::e($id) ?>"<?= $name !== null ? ' name="' . View::e($name) . '"' : '' ?>
           min="<?= (int) $min ?>" max="<?= (int) $max ?>" value="<?= (int) $value ?>" inputmode="numeric" required
           <?= $describedBy !== null ? ' aria-describedby="' . View::e($describedBy) . '"' : '' ?>>
    <button type="button" class="stepper-btn" data-step="1" data-for="<?= View::e($id) ?>" tabindex="-1"
            aria-label="<?= View::t('common.increase') ?>" title="<?= View::t('common.increase') ?>">+</button>
</span>
