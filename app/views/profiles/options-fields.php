<?php
/**
 * Password Swordfish Project
 *
 * Generator option fields for profile forms. The fields of the other
 * password types are hidden by app.js; without JavaScript all groups are
 * shown and only those of the chosen type are used.
 *
 * @var array<string, mixed> $options
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Generator\Options;
use Psp\Generator\Wordlist;
use Psp\Lang;
use Psp\View;

$switches = [
    'lower'       => ['gen.lower', 'abc'],
    'upper'       => ['gen.upper', 'ABC'],
    'digits'      => ['gen.digits', '123'],
    'symbols'     => ['gen.symbols', '!#$'],
    'unambiguous' => ['gen.unambiguous', 'l 1 I O 0'],
];
$separators = ['-' => 'gen.sep_hyphen', '.' => 'gen.sep_dot', '_' => 'gen.sep_underscore', ' ' => 'gen.sep_space', 'digit' => 'gen.sep_digit'];
$wordlists = Wordlist::languages();
$names = Lang::names();
?>
<div class="grid grid-2">
    <div class="field">
        <label for="p-mode"><?= View::t('profiles.mode') ?></label>
        <select id="p-mode" name="mode" data-mode-select>
            <option value="random"<?= $options['mode'] === 'random' ? ' selected' : '' ?>><?= View::t('gen.type_random') ?></option>
            <option value="memorable"<?= $options['mode'] === 'memorable' ? ' selected' : '' ?>><?= View::t('gen.type_memorable') ?></option>
            <option value="uuid"<?= $options['mode'] === 'uuid' ? ' selected' : '' ?>><?= View::t('gen.type_uuid') ?></option>
        </select>
    </div>
    <div class="field">
        <label for="p-count"><?= View::t('profiles.count') ?></label>
        <?= View::render('partials/stepper', [
            'id' => 'p-count', 'name' => 'count', 'min' => 1, 'max' => Options::MAX_PROFILE_COUNT, 'value' => $options['count'],
            'describedBy' => 'p-count-hint',
        ]) ?>
        <p class="hint" id="p-count-hint"><?= View::t('profiles.count_hint', ['max' => Options::MAX_PROFILE_COUNT]) ?></p>
    </div>
</div>

<fieldset class="mode-group" data-mode-group="random">
    <legend><?= View::t('gen.type_random') ?></legend>
    <div class="field">
        <label for="p-length"><?= View::t('gen.length') ?></label>
        <?= View::render('partials/stepper', [
            'id' => 'p-length', 'name' => 'length', 'min' => Options::MIN_LENGTH, 'max' => Options::MAX_LENGTH, 'value' => $options['length'],
        ]) ?>
    </div>
    <p class="hint"><?= View::t('profiles.classes_hint') ?></p>
    <?php foreach ($switches as $name => [$label, $sample]): ?>
        <label class="switch">
            <span><?= View::t($label) ?> <span class="chip mono"><?= View::e($sample) ?></span></span>
            <input type="checkbox" name="<?= $name ?>" value="1"<?= !empty($options[$name]) ? ' checked' : '' ?>>
        </label>
    <?php endforeach; ?>
</fieldset>

<fieldset class="mode-group" data-mode-group="memorable">
    <legend><?= View::t('gen.type_memorable') ?></legend>
    <div class="grid grid-2">
        <div class="field">
            <label for="p-words"><?= View::t('gen.words') ?></label>
            <?= View::render('partials/stepper', [
                'id' => 'p-words', 'name' => 'words', 'min' => Options::MIN_WORDS, 'max' => Options::MAX_WORDS, 'value' => $options['words'],
            ]) ?>
        </div>
        <div class="field">
            <label for="p-separator"><?= View::t('gen.separator') ?></label>
            <select id="p-separator" name="separator">
                <?php foreach ($separators as $value => $label): ?>
                    <option value="<?= View::e($value) ?>"<?= $options['separator'] === $value ? ' selected' : '' ?>><?= View::t($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (count($wordlists) > 1): ?>
            <div class="field">
                <label for="p-wordlist"><?= View::t('gen.wordlist') ?></label>
                <select id="p-wordlist" name="wordlist">
                    <option value=""<?= $options['wordlist'] === '' ? ' selected' : '' ?>><?= View::t('gen.wordlist_auto') ?></option>
                    <?php foreach ($wordlists as $code): ?>
                        <option value="<?= View::e($code) ?>"<?= $options['wordlist'] === $code ? ' selected' : '' ?>><?= View::e($names[$code] ?? $code) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
    </div>
    <label class="switch">
        <span><?= View::t('gen.capitalize') ?><span class="hint"><?= View::t('gen.capitalize_hint') ?></span></span>
        <input type="checkbox" name="capitalize" value="1"<?= !empty($options['capitalize']) ? ' checked' : '' ?>>
    </label>
    <label class="switch">
        <span><?= View::t('gen.number') ?><span class="hint"><?= View::t('gen.number_hint') ?></span></span>
        <input type="checkbox" name="number" value="1"<?= !empty($options['number']) ? ' checked' : '' ?>>
    </label>
</fieldset>

<fieldset class="mode-group" data-mode-group="uuid">
    <legend><?= View::t('gen.type_uuid') ?></legend>
    <?php $uuidVersion = (int) ($options['uuid_version'] ?? 4); ?>
    <div class="field">
        <label for="p-uuid-version"><?= View::t('gen.uuid_version') ?></label>
        <select id="p-uuid-version" name="uuid_version" data-uuid-select>
            <?php foreach ([4, 7, 1] as $v): ?>
                <option value="<?= $v ?>"<?= $uuidVersion === $v ? ' selected' : '' ?>><?= View::t('profiles.uuid_v' . $v) ?></option>
            <?php endforeach; ?>
        </select>
        <?php foreach ([1, 4, 7] as $v): ?>
            <p class="hint" data-uuid-hint="<?= $v ?>"<?= $uuidVersion === $v ? '' : ' hidden' ?>><?= View::t('gen.uuid_hint_' . $v) ?></p>
        <?php endforeach; ?>
    </div>
    <label class="switch">
        <span><?= View::t('gen.uuid_upper') ?><span class="hint"><?= View::t('gen.uuid_upper_hint') ?></span></span>
        <input type="checkbox" name="uuid_upper" value="1"<?= !empty($options['uuid_upper']) ? ' checked' : '' ?>>
    </label>
</fieldset>
