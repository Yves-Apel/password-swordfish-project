<?php
/**
 * Password Swordfish Project
 *
 * "About": version (only for signed-in users), licence, source code
 * (AGPL section 13), third-party components and how the project was made.
 *
 * @var string $sourceUrl  set by the administrator; empty = not set
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Auth;
use Psp\View;

// The page is open to everybody; version numbers only for signed-in users.
$signedIn = Auth::user() !== null;

// Component, licence, link. Names and licences are not translated.
$components = [
    ['PHPMailer' . ($signedIn ? ' 7.5.0' : ''), 'LGPL 2.1', 'https://github.com/PHPMailer/PHPMailer'],
    ['Roboto, Roboto Mono', 'SIL Open Font License 1.1', 'https://github.com/googlefonts/roboto-classic'],
    ['Material Symbols', 'Apache License 2.0', 'https://github.com/google/material-design-icons'],
    ['EFF Large Wordlist – Electronic Frontier Foundation', 'CC BY 3.0 US', 'https://www.eff.org/deeplinks/2016/07/new-wordlists-random-passphrases'],
    ['de-7776 – dys2p', 'CC0 1.0', 'https://github.com/dys2p/wordlists-de'],
];
$safeSource = preg_match('#^https?://#i', $sourceUrl) === 1 ? $sourceUrl : '';
?>
<article class="card prose">
    <h1><?= View::t('about.title') ?></h1>
    <p><?= View::t('about.intro') ?></p>

    <?php if ($signedIn): ?>
    <h2><?= View::t('about.version_title') ?></h2>
    <p>Password Swordfish Project <?= View::e(PSP_VERSION) ?></p>
    <?php endif; ?>

    <h2><?= View::t('about.license_title') ?></h2>
    <p><?= View::t('about.license_text') ?>
        <a href="https://www.gnu.org/licenses/agpl-3.0.html" rel="noopener noreferrer">GNU Affero General Public License 3.0</a></p>
    <p>
        <?php if ($safeSource !== ''): ?>
            <?= View::t('about.source') ?> <a href="<?= View::e($safeSource) ?>" rel="noopener noreferrer"><?= View::e($safeSource) ?></a>
        <?php else: ?>
            <?= View::t('about.source_ask') ?>
        <?php endif; ?>
    </p>

    <h2><?= View::t('about.ai_title') ?></h2>
    <p><?= View::t('about.ai_text') ?></p>
    <p><?= View::t('about.private_text') ?></p>
    <p class="small muted"><?= View::t('about.not_affiliated') ?></p>

    <h2><?= View::t('about.components_title') ?></h2>
    <p class="small"><?= View::t('about.components_intro') ?></p>
    <ul>
        <?php foreach ($components as [$name, $licence, $url]): ?>
            <li><a href="<?= View::e($url) ?>" rel="noopener noreferrer"><?= View::e($name) ?></a> · <?= View::e($licence) ?></li>
        <?php endforeach; ?>
    </ul>
    <p class="small muted"><?= View::t('about.wordlist_note') ?></p>

    <h2><?= View::t('about.logo_title') ?></h2>
    <p><?= View::t('about.logo_text') ?></p>
    <ul>
        <li><a href="https://fonts.google.com/specimen/Firjar" rel="noopener noreferrer">Firjar</a> · Yazeed Omar · SIL Open Font License 1.1</li>
        <li><a href="https://fonts.google.com/specimen/Kalam" rel="noopener noreferrer">Kalam</a> · Indian Type Foundry · SIL Open Font License 1.1</li>
    </ul>
    <p class="small muted"><?= View::t('about.logo_rights') ?></p>

    <h2><?= View::t('about.privacy_title') ?></h2>
    <p><?= View::t(\Psp\Repository\Enterprise::enabled() ? 'about.privacy_text_enterprise' : 'about.privacy_text') ?></p>
</article>
