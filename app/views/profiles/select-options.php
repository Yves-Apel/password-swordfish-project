<?php
/**
 * Password Swordfish Project
 *
 * <option> elements for a profile choice: own profiles, then shared ones
 * in a group "For everyone" (only when there are shared profiles).
 *
 * @var list<array<string, mixed>> $profiles  from Profiles::forUser()
 * @var int $selected
 * @var bool $star  mark the default profile with ★
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$star = $star ?? false;
$option = static fn (array $p): string => '<option value="' . (int) $p['id'] . '"' . ((int) $p['id'] === $selected ? ' selected' : '') . '>'
    . View::e((string) $p['name']) . ($star && (int) $p['is_default'] === 1 ? ' ★' : '') . '</option>';
$own = array_filter($profiles, static fn (array $p): bool => (int) $p['shared'] === 0);
$shared = array_filter($profiles, static fn (array $p): bool => (int) $p['shared'] === 1);

if ($shared === []) {
    echo implode('', array_map($option, $own));
    return;
}
?>
<?php if ($own !== []): ?>
<optgroup label="<?= View::t('profiles.own_title') ?>"><?= implode('', array_map($option, $own)) ?></optgroup>
<?php endif; ?>
<optgroup label="<?= View::t('profiles.shared_title') ?>"><?= implode('', array_map($option, $shared)) ?></optgroup>
