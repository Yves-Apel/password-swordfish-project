<?php
/**
 * Password Swordfish Project
 *
 * Layout for pages without login (login, reset, invitation, installer,
 * errors). These pages never set cookies. The language switch only adds
 * ?lang= to the address ($langPath: other page to reload, for pages that
 * answer a form; $hideLang: no switch).
 *
 * @var string $content
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Lang;
use Psp\Request;
use Psp\Branding;
use Psp\View;

$wide = $wide ?? false;
$mainClass = $mainClass ?? ($wide ? 'medium' : 'narrow');
?>
<!DOCTYPE html>
<html lang="<?= View::e(Lang::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= isset($title) ? View::t($title) . ' · ' : '' ?><?= View::e(Branding::name()) ?></title>
<?php require __DIR__ . '/head-icons.php'; ?>
    <link rel="stylesheet" href="<?= View::asset('css/app.css') ?>">
</head>
<body<?php require __DIR__ . '/js-texts.php'; ?>>
<header class="public-head">
    <a class="brand" href="<?= View::url('/login') ?>">
        <?php $mainLogo = Branding::logoUrl('main'); $smallLogo = Branding::logoUrl('small'); ?>
        <?php if ($mainLogo !== null && (Branding::hasOwnLogo('main') || !Branding::hasOwnName())): ?>
            <?php // The project's large logo carries the name; an own name without an own logo shows the small logo and the name. ?>
            <?php // The bookmark page keeps the smaller logo, so its passwords stay high on the screen. ?>
            <img class="brand-logo-main<?= !empty($compactLogo) ? ' compact' : '' ?>" src="<?= View::e($mainLogo) ?>" alt="<?= View::e(Branding::name()) ?>" width="290" height="204">
        <?php else: ?>
            <?php // No large logo (own name, or the project logo was deleted): small logo if there is one, and the name. ?>
            <?php if ($smallLogo !== null): ?>
            <img class="brand-logo" src="<?= View::e($smallLogo) ?>" alt="" width="40" height="40">
            <?php endif; ?>
            <span><?= View::e(Branding::name()) ?></span>
        <?php endif; ?>
    </a>
    <?php if (empty($hideLang)): ?>
    <div class="lang-switch no-print">
        <?php foreach (Lang::names() as $code => $name): ?>
            <a href="<?= isset($langPath) ? View::url((string) $langPath, ['lang' => $code]) : View::e('?' . http_build_query(['lang' => $code])) ?>"
               <?= $code === Lang::current() ? 'aria-current="true"' : '' ?> lang="<?= View::e($code) ?>"><?= View::e($name) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</header>
<main class="<?= View::e($mainClass) ?>">
    <?= $content ?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
<?php require __DIR__ . '/templates.php'; ?>
<script src="<?= View::asset('js/app.js') ?>"></script>
<?php foreach ($scripts ?? [] as $script): ?>
<script src="<?= View::asset($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
