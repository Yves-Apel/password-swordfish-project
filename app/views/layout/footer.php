<?php
/**
 * Password Swordfish Project
 *
 * Footer on every page: additional pages with content (imprint, privacy
 * policy, …), "About", version (only for signed-in users, never on the
 * public generator: $hideVersion) and licence.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Auth;
use Psp\Lang;
use Psp\Repository\Pages;
use Psp\View;

try {
    $footerLinks = Pages::footerLinks(Lang::current());
} catch (\Throwable) {
    $footerLinks = []; // e.g. in the installer, before the tables exist
}
// Login, public generator and the other open pages show no version number.
try {
    $showVersion = empty($hideVersion) && Auth::user() !== null;
} catch (\Throwable) {
    $showVersion = false;
}
?>
<footer class="footer">
    <nav class="footer-links" aria-label="<?= View::t('footer.label') ?>">
        <?php foreach ($footerLinks as $link): ?>
            <a href="<?= View::publicUrl('/p/' . $link['slug']) ?>"><?= View::e($link['title']) ?></a>
        <?php endforeach; ?>
        <a href="<?= View::publicUrl('/about') ?>"><?= View::t('about.title') ?></a>
    </nav>
    <div>Password Swordfish Project<?= $showVersion ? ' ' . View::e(PSP_VERSION) : '' ?> · <?= View::t('footer.license') ?></div>
</footer>
