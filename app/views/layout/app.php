<?php
/**
 * Password Swordfish Project
 *
 * Layout for logged-in pages.
 *
 * @var array<string, mixed> $user
 * @var string $content
 * @var list<array{type: string, message: string}> $flash
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Csrf;
use Psp\Lang;
use Psp\Request;
use Psp\Branding;
use Psp\View;

$path = Request::path();
$isAdmin = in_array($user['role'] ?? '', ['admin', 'superadmin'], true);
$nav = [
    ['/', 'password', 'nav.generator'],
    ['/history', 'history', 'nav.history'],
    ['/profiles', 'tune', 'nav.profiles'],
    ['/bookmarks', 'bookmark', 'nav.bookmarks'],
    ['/account', 'person', 'nav.account'],
];
if ($isAdmin) {
    $nav[] = ['/admin/users', 'group', 'nav.users'];
    $nav[] = ['/admin/pages', 'article', 'nav.pages'];
    $nav[] = ['/admin/settings', 'settings', 'nav.settings'];
    if (\Psp\Repository\Enterprise::enabled()) {
        $nav[] = ['/admin/enterprise', 'shield', 'nav.enterprise'];
    }
}
// The audit report is reached from the enterprise page; without enterprise mode that page is opened from the settings.
$auditParent = \Psp\Repository\Enterprise::enabled() ? '/admin/enterprise' : '/admin/settings';
$icons = ['success' => 'check_circle', 'error' => 'error', 'warning' => 'warning', 'info' => 'info'];
?>
<!DOCTYPE html>
<html lang="<?= View::e(Lang::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= View::e(Csrf::token()) ?>">
    <title><?= isset($title) ? View::t($title) . ' · ' : '' ?><?= View::e(Branding::name()) ?></title>
<?php require __DIR__ . '/head-icons.php'; ?>
    <link rel="stylesheet" href="<?= View::asset('css/app.css') ?>">
</head>
<body<?php require __DIR__ . '/js-texts.php'; ?>>
<header class="app-bar">
    <div class="app-bar-inner">
        <a class="brand" href="<?= View::url('/') ?>">
            <?php $smallLogo = Branding::logoUrl('small'); ?>
            <?php if ($smallLogo !== null): ?>
            <img class="brand-logo" src="<?= View::e($smallLogo) ?>" alt="" width="32" height="32">
            <?php endif; ?>
            <?php if (Branding::hasOwnName()): ?>
                <span class="brand-own" title="<?= View::e(Branding::name()) ?>"><?= View::e(Branding::name()) ?></span>
            <?php else: ?>
                <span>Password <span class="brand-word">Swordfish</span> Project</span>
            <?php endif; ?>
        </a>
        <nav class="nav<?= $isAdmin ? ' nav-admin' : '' ?><?= count($nav) > 8 ? ' nav-wide' : '' ?>" aria-label="<?= View::t('nav.label') ?>">
            <?php foreach ($nav as [$href, $icon, $label]): ?>
                <?php $active = $href === '/' ? $path === '/' : str_starts_with($path, $href) || ($href === $auditParent && str_starts_with($path, '/admin/audit')); ?>
                <a href="<?= View::url($href) ?>"<?= $active ? ' aria-current="page"' : '' ?> title="<?= View::t($label) ?>">
                    <?= View::icon($icon) ?><span class="nav-label"><?= View::t($label) ?></span>
                </a>
            <?php endforeach; ?>
            <form method="post" action="<?= View::url('/logout') ?>">
                <?= Csrf::field() ?>
                <button type="submit" title="<?= View::t('nav.logout') ?>">
                    <?= View::icon('logout') ?><span class="nav-label"><?= View::t('nav.logout') ?></span>
                </button>
            </form>
        </nav>
    </div>
</header>
<main<?= $path === '/' ? ' class="wide"' : '' ?>>
    <?php foreach ($flash ?? [] as $message): ?>
        <div class="alert alert-<?= View::e($message['type']) ?>" role="status">
            <?= View::icon($icons[$message['type']] ?? 'info') ?>
            <p><?= View::e($message['message']) ?></p>
        </div>
    <?php endforeach; ?>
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
