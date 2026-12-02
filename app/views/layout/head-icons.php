<?php
/**
 * Favicons and web app manifest, shared by all layouts.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Branding;
use Psp\View;

// Own small logo of the installation, else the project's icons that exist.
?>
<?php foreach (Branding::icons() as $icon): ?>
    <link rel="<?= View::e($icon['rel']) ?>" href="<?= View::e($icon['href']) ?>"<?= isset($icon['sizes']) ? ' sizes="' . View::e($icon['sizes']) . '"' : '' ?><?= isset($icon['type']) ? ' type="' . View::e($icon['type']) . '"' : '' ?>>
<?php endforeach; ?>
    <link rel="manifest" href="<?= View::url('/manifest.webmanifest') ?>">
