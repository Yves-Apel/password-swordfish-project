<?php
/**
 * Password Swordfish Project
 *
 * Form fields of a bookmark (create and edit). The fixed options are only
 * shown when "own settings" is chosen (app.js, data-show-for).
 *
 * @var string $name
 * @var string $source      default, profile or fixed
 * @var int $profileId
 * @var bool $deviceLock
 * @var array<string, mixed> $options
 * @var list<array<string, mixed>> $profiles
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Repository\Bookmarks;
use Psp\View;

$sources = [
    Bookmarks::SOURCE_DEFAULT => 'bookmarks.source_default',
    Bookmarks::SOURCE_PROFILE => 'bookmarks.source_profile',
    Bookmarks::SOURCE_FIXED   => 'bookmarks.source_fixed',
];
?>
<div class="field">
    <label for="b-name"><?= View::t('bookmarks.name') ?></label>
    <input type="text" id="b-name" name="name" value="<?= View::e($name) ?>" maxlength="60" required>
    <p class="hint"><?= View::t('bookmarks.name_hint') ?></p>
</div>

<fieldset data-choice>
    <legend><?= View::t('bookmarks.settings') ?></legend>
    <?php foreach ($sources as $value => $label): ?>
        <label class="check">
            <input type="radio" name="source" value="<?= $value ?>"<?= $source === $value ? ' checked' : '' ?>
                <?= $value === Bookmarks::SOURCE_PROFILE && $profiles === [] ? ' disabled' : '' ?>>
            <span><?= View::t($label) ?></span>
        </label>
    <?php endforeach; ?>
    <p class="hint"><?= View::t('bookmarks.settings_hint') ?></p>
</fieldset>

<div class="field" data-show-for="<?= Bookmarks::SOURCE_PROFILE ?>">
    <label for="b-profile"><?= View::t('gen.profile') ?></label>
    <select id="b-profile" name="profile_id">
        <?= View::render('profiles/select-options', ['profiles' => $profiles, 'selected' => $profileId]) ?>
    </select>
</div>

<div class="sub-box" data-show-for="<?= Bookmarks::SOURCE_FIXED ?>">
    <?= View::render('profiles/options-fields', ['options' => $options]) ?>
</div>

<label class="switch">
    <span><?= View::t('bookmarks.device_lock') ?><span class="hint"><?= View::t('bookmarks.device_lock_hint') ?></span></span>
    <input type="checkbox" name="device_lock" value="1"<?= $deviceLock ? ' checked' : '' ?>>
</label>
