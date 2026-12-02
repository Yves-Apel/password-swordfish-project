<?php
/**
 * Password Swordfish Project
 *
 * An additional page (imprint, privacy policy, …), converted from
 * Markdown by Psp\Markdown (safe: embedded HTML is not executed).
 *
 * @var string $title
 * @var string $html
 * @var string|null $fallback  name of the language shown instead
 * @var string $lang            language of the text
 * @var string|null $mailUrl    where the buttons of hidden e-mail addresses ask (MailShield)
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

?>
<article class="card prose" lang="<?= View::e($lang) ?>"<?php if ($mailUrl !== null): ?> data-mail-url="<?= View::e($mailUrl) ?>" data-mail-lang="<?= View::e($lang) ?>" data-mail-error="<?= View::t('pages.mail_error') ?>"<?php endif; ?>>
    <h1><?= View::e($title) ?></h1>
    <?php if ($fallback !== null): ?>
        <p class="small muted"><?= View::t('pages.fallback', ['lang' => $fallback]) ?></p>
    <?php endif; ?>
    <?= $html ?>
</article>
