<?php
/**
 * Password Swordfish Project
 *
 * Generator page. The interactive part needs JavaScript; without it a
 * notice is shown.
 *
 * Layout: three columns on wide screens (settings | password, more
 * passwords and profile | strength and history note), one column on
 * phones (password, settings, strength, more passwords, profile, note).
 * The column wrappers use display: contents on small screens, so the
 * cards can be reordered there (see app.css).
 *
 * @var list<array<string, mixed>> $profiles
 * @var array<string, mixed> $options
 * @var int $activeId
 * @var array{minLength: int, maxLength: int, maxCount: int, minWords: int, maxWords: int} $limits
 * @var list<string> $wordlists  languages that have a word list
 * @var string $wordlist         word list of the user's language
 * @var bool $public              public generator: no profiles, nothing is
 *                                stored, no cookie (so no CSRF field either)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Url;
use Psp\View;

$profileData = array_map(static fn (array $p): array => [
    'id'        => (int) $p['id'],
    'name'      => (string) $p['name'],
    'isDefault' => (int) $p['is_default'] === 1,
    'options'   => $p['options'],
], $profiles);
// Character classes shown as toggle tiles, each with a coloured sample.
$tiles = [
    'lower'   => ['gen.lower', 'abc', 'c-lower'],
    'upper'   => ['gen.upper', 'ABC', 'c-upper'],
    'digits'  => ['gen.digits', '123', 'c-digit'],
    'symbols' => ['gen.symbols', '!&*', 'c-symbol'],
];
$moreDefault = 5;
$public = $public ?? false;
?>
<noscript>
    <div class="alert alert-warning"><?= View::icon('warning') ?><p><?= View::t('gen.needs_js') ?></p></div>
</noscript>

<h1 class="visually-hidden"><?= View::t('gen.title') ?></h1>

<div class="generator" id="generator" hidden
     data-profiles="<?= View::e(json_encode($profileData, JSON_UNESCAPED_UNICODE)) ?>"
     data-min-length="<?= (int) $limits['minLength'] ?>"
     data-max-length="<?= (int) $limits['maxLength'] ?>"
     data-max-count="<?= (int) $limits['maxCount'] ?>"
     data-save-url="<?= $public ? '' : View::e(Url::to('/api/history')) ?>"
     data-words-url="<?= View::e(Url::to('/words', ['v' => Url::versionToken()])) ?>"
     data-wordlist="<?= View::e($wordlist) ?>"
     data-default-url="<?= View::e(Url::to('/profiles/0/default')) ?>">

    <div class="gen-col gen-col-left">
    <!-- Settings -->
    <section class="card gen-settings">
        <h2 class="card-heading"><?= View::t('gen.settings') ?></h2>

        <div class="segmented segmented-3" role="group" aria-label="<?= View::t('gen.type') ?>">
            <?php $mode = (string) ($options['mode'] ?? 'random'); ?>
            <?php foreach (['random' => 'gen.type_random', 'memorable' => 'gen.type_memorable', 'uuid' => 'gen.type_uuid'] as $m => $label): ?>
                <button type="button" data-mode="<?= $m ?>" aria-pressed="<?= $mode === $m ? 'true' : 'false' ?>"<?= $mode === $m ? ' class="is-active"' : '' ?>><?= View::t($label) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="mode-random" id="mode-random"<?= $mode === 'random' ? '' : ' hidden' ?>>

        <div class="length-head">
            <label for="gen-length"><?= View::t('gen.length') ?></label>
            <span class="length-value">
                <?= View::render('partials/stepper', [
                    'id' => 'gen-length', 'min' => $limits['minLength'], 'max' => $limits['maxLength'], 'value' => $options['length'],
                ]) ?>
                <span class="muted"><?= View::t('gen.characters') ?></span>
            </span>
        </div>
        <input type="range" class="range" id="gen-length-range" min="<?= (int) $limits['minLength'] ?>" max="<?= (int) $limits['maxLength'] ?>"
               value="<?= (int) $options['length'] ?>" aria-label="<?= View::t('gen.length') ?>">

        <p class="label"><?= View::t('gen.include') ?></p>
        <div class="tiles">
            <?php foreach ($tiles as $name => [$label, $sample, $class]): ?>
                <label class="tile">
                    <input type="checkbox" id="gen-<?= $name ?>"<?= !empty($options[$name]) ? ' checked' : '' ?>>
                    <span class="tile-sample <?= $class ?>" aria-hidden="true"><?= View::e($sample) ?></span>
                    <span class="tile-label"><?= View::t($label) ?></span>
                    <span class="tile-check" aria-hidden="true"><?= View::icon('check') ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <label class="switch">
            <span><?= View::t('gen.unambiguous') ?><span class="hint"><?= View::t('gen.unambiguous_hint') ?></span></span>
            <input type="checkbox" id="gen-unambiguous"<?= !empty($options['unambiguous']) ? ' checked' : '' ?>>
        </label>
        </div>

        <div class="mode-memorable" id="mode-memorable"<?= $mode === 'memorable' ? '' : ' hidden' ?>>
            <div class="length-head">
                <label for="gen-words"><?= View::t('gen.words') ?></label>
                <?= View::render('partials/stepper', [
                    'id' => 'gen-words', 'min' => $limits['minWords'], 'max' => $limits['maxWords'], 'value' => $options['words'],
                ]) ?>
            </div>
            <div class="field">
                <label for="gen-separator"><?= View::t('gen.separator') ?></label>
                <select id="gen-separator">
                    <?php foreach (['-' => 'gen.sep_hyphen', '.' => 'gen.sep_dot', '_' => 'gen.sep_underscore', ' ' => 'gen.sep_space', 'digit' => 'gen.sep_digit'] as $value => $label): ?>
                        <option value="<?= View::e($value) ?>"<?= $options['separator'] === $value ? ' selected' : '' ?>><?= View::t($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (count($wordlists) > 1): ?>
                <div class="field">
                    <label for="gen-wordlist"><?= View::t('gen.wordlist') ?></label>
                    <select id="gen-wordlist">
                        <option value=""<?= $options['wordlist'] === '' ? ' selected' : '' ?>><?= View::t('gen.wordlist_auto') ?></option>
                        <?php foreach ($wordlists as $code): ?>
                            <option value="<?= View::e($code) ?>"<?= $options['wordlist'] === $code ? ' selected' : '' ?>><?= View::e(\Psp\Lang::names()[$code] ?? $code) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <label class="switch">
                <span><?= View::t('gen.capitalize') ?><span class="hint"><?= View::t('gen.capitalize_hint') ?></span></span>
                <input type="checkbox" id="gen-capitalize"<?= !empty($options['capitalize']) ? ' checked' : '' ?>>
            </label>
            <label class="switch">
                <span><?= View::t('gen.number') ?><span class="hint"><?= View::t('gen.number_hint') ?></span></span>
                <input type="checkbox" id="gen-number"<?= !empty($options['number']) ? ' checked' : '' ?>>
            </label>
        </div>

        <div class="mode-uuid" id="mode-uuid"<?= $mode === 'uuid' ? '' : ' hidden' ?>>
            <?php $uuidVersion = (int) ($options['uuid_version'] ?? 4); ?>
            <p class="label" id="gen-uuid-version-label"><?= View::t('gen.uuid_version') ?></p>
            <div class="segmented segmented-3" role="group" aria-labelledby="gen-uuid-version-label">
                <?php foreach ([1, 4, 7] as $v): ?>
                    <button type="button" data-uuid-version="<?= $v ?>" aria-label="<?= View::t('gen.uuid_version_n', ['n' => $v]) ?>"
                            aria-pressed="<?= $uuidVersion === $v ? 'true' : 'false' ?>"<?= $uuidVersion === $v ? ' class="is-active"' : '' ?>>v<?= $v ?></button>
                <?php endforeach; ?>
            </div>
            <?php foreach ([1, 4, 7] as $v): ?>
                <p class="hint uuid-hint" data-uuid-hint="<?= $v ?>"<?= $uuidVersion === $v ? '' : ' hidden' ?>><?= View::t('gen.uuid_hint_' . $v) ?></p>
            <?php endforeach; ?>
            <label class="switch">
                <span><?= View::t('gen.uuid_upper') ?><span class="hint"><?= View::t('gen.uuid_upper_hint') ?></span></span>
                <input type="checkbox" id="gen-uuid-upper"<?= !empty($options['uuid_upper']) ? ' checked' : '' ?>>
            </label>
        </div>
    </section>

    </div>

    <div class="gen-col gen-col-mid">
    <!-- Password -->
    <section class="card gen-output" aria-label="<?= View::t('gen.password') ?>">
        <div class="pw-line">
            <div class="pw-output" id="pw-output" aria-live="polite"></div>
            <p class="pw-empty" id="pw-empty" hidden><?= View::icon('info') ?><span><?= View::t('gen.no_class') ?></span></p>
            <button type="button" class="btn btn-outline" id="gen-copy">
                <?= View::icon('content_copy') ?><span><?= View::t('js.copy') ?></span>
            </button>
        </div>
        <button type="button" class="btn btn-lg btn-block" id="gen-refresh">
            <?= View::icon('refresh') ?><span><?= View::t('gen.regenerate_short') ?></span>
        </button>
    </section>

    <div class="gen-mid-row">
    <!-- More passwords -->
    <section class="card gen-more">
        <div class="more-head">
            <h2 class="card-heading" id="gen-more-title" data-text-uuid="<?= View::t('gen.more_uuids') ?>"><?= View::t($mode === 'uuid' ? 'gen.more_uuids' : 'gen.more') ?></h2>
            <div class="more-count">
                <label for="gen-count"><?= View::t('gen.count_short') ?></label>
                <?= View::render('partials/stepper', [
                    'id' => 'gen-count', 'min' => 1, 'max' => $limits['maxCount'], 'value' => $moreDefault, 'describedBy' => 'gen-count-hint',
                ]) ?>
            </div>
        </div>
        <ul class="pw-list" id="pw-list" aria-label="<?= View::t('gen.list') ?>"></ul>
        <p class="hint" id="gen-count-hint"><?= View::t($public ? 'public.more_hint' : 'gen.more_hint', ['max' => $limits['maxCount']]) ?></p>
        <div class="row">
            <button type="button" class="btn btn-outline" id="gen-copy-all">
                <?= View::icon('content_copy') ?><span><?= View::t('js.copy-all') ?></span>
            </button>
            <button type="button" class="btn btn-outline" id="gen-download">
                <?= View::icon('download') ?><span><?= View::t('gen.download') ?></span>
            </button>
        </div>
    </section>

    <?php if ($public): ?>
    <!-- Sign-in note (public generator) -->
    <section class="card gen-profile">
        <h2 class="card-heading"><?= View::t('public.account_title') ?></h2>
        <p class="small"><?= View::t('public.account_text') ?></p>
        <a class="btn btn-outline btn-block" href="<?= View::publicUrl('/login') ?>"><?= View::icon('person') ?><?= View::t('public.login') ?></a>
    </section>
    <?php else: ?>
    <!-- Profile -->
    <section class="card gen-profile">
        <h2 class="card-heading"><?= View::t('gen.profile') ?></h2>
        <?php if (count($profiles) > 0): ?>
            <div class="row nowrap">
                <label class="visually-hidden" for="gen-profile"><?= View::t('gen.profile') ?></label>
                <select id="gen-profile">
                    <?= View::render('profiles/select-options', ['profiles' => $profiles, 'selected' => $activeId, 'star' => true]) ?>
                </select>
                <button type="button" class="btn-icon" id="gen-make-default" hidden
                        title="<?= View::t('profiles.make_default') ?>" aria-label="<?= View::t('profiles.make_default') ?>">
                    <?= View::icon('star') ?>
                </button>
            </div>
            <button type="button" class="btn btn-text" id="gen-reset" hidden title="<?= View::t('gen.reset_profile_hint') ?>">
                <?= View::icon('undo') ?><span><?= View::t('gen.reset_profile') ?></span>
            </button>
        <?php endif; ?>
        <details class="disclose">
            <summary><?= View::icon('add') ?><?= View::t('gen.save_profile') ?></summary>
            <form method="post" action="<?= View::url('/profiles') ?>" id="profile-save-form" data-once>
                <?= Csrf::field() ?>
                <input type="hidden" name="return" value="generator">
                <input type="hidden" name="length" value="<?= (int) $options['length'] ?>">
                <input type="hidden" name="count" value="<?= (int) $options['count'] ?>">
                <?php foreach (['lower', 'upper', 'digits', 'symbols', 'unambiguous', 'capitalize', 'number', 'uuid_upper'] as $name): ?>
                    <input type="hidden" name="<?= $name ?>" value="<?= !empty($options[$name]) ? '1' : '0' ?>">
                <?php endforeach; ?>
                <?php foreach (['mode', 'words', 'separator', 'wordlist', 'uuid_version'] as $name): ?>
                    <input type="hidden" name="<?= $name ?>" value="<?= View::e((string) $options[$name]) ?>">
                <?php endforeach; ?>
                <label class="visually-hidden" for="new-profile-name"><?= View::t('profiles.name') ?></label>
                <input type="text" id="new-profile-name" name="name" maxlength="60" required placeholder="<?= View::t('profiles.name') ?>">
                <button type="submit" class="btn btn-block"><?= View::t('common.save') ?></button>
            </form>
        </details>
    </section>
    <?php endif; ?>

    </div>
    </div>

    <div class="gen-col gen-col-right">
    <!-- Strength -->
    <section class="card gen-strength">
        <h2 class="card-heading"><?= View::t('gen.strength') ?></h2>
        <div class="gauge" id="strength" data-level="">
            <svg viewBox="0 0 200 112" aria-hidden="true" focusable="false">
                <path class="gauge-track" d="M 16 100 A 84 84 0 0 1 184 100" pathLength="100"/>
                <path class="gauge-value" id="gauge-value" d="M 16 100 A 84 84 0 0 1 184 100" pathLength="100" stroke-dasharray="0 100"/>
            </svg>
            <div class="gauge-text">
                <strong id="strength-label"></strong>
                <span class="small muted" id="strength-bits"></span>
            </div>
        </div>
        <p class="gauge-time" id="strength-time"></p>
        <p class="hint center"><?= View::t('gen.strength_hint') ?></p>
    </section>

    <!-- History note / privacy note (public) -->
    <section class="card card-soft gen-history">
        <?php if ($public): ?>
            <div class="card-title"><?= View::icon('lock') ?><h2><?= View::t('public.private_title') ?></h2></div>
            <p class="small"><?= View::t('public.private_text') ?></p>
        <?php else: ?>
            <div class="card-title"><?= View::icon('lock') ?><h2><?= View::t('gen.history_title') ?></h2></div>
            <p class="small"><?= View::t('gen.history_hint') ?></p>
            <a class="link-arrow" href="<?= View::url('/history') ?>"><?= View::t('gen.history_link') ?><?= View::icon('chevron_right') ?></a>
        <?php endif; ?>
    </section>

    </div>

    <?php if (!$public): ?>
    <form method="post" action="" id="profile-default-form" hidden>
        <?= Csrf::field() ?>
        <input type="hidden" name="return" value="generator">
    </form>
    <?php endif; ?>
</div>
