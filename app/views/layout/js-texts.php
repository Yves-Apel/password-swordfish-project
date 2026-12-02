<?php
/**
 * Password Swordfish Project
 *
 * Texts used by the browser scripts, rendered as data-t-* attributes on
 * <body> (no inline scripts, see the Content Security Policy).
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\View;

$keys = [
    'copied', 'copy-failed', 'load-failed', 'saved', 'save-failed', 'copy', 'copy-all',
    'download-hint', 'crack-time', 'bits', 'bookmark-no-key',
    'strength-weak', 'strength-fair', 'strength-strong', 'strength-very-strong',
    'time-instant', 'time-seconds', 'time-minutes', 'time-hours', 'time-days', 'time-years',
    'time-centuries', 'time-millennia', 'time-million-years', 'time-forever',
    'show-password', 'hide-password',
    'dialog-cancel', 'secrets-question-both', 'secrets-checkbox-both', 'secrets-question-recovery',
    'secrets-checkbox-recovery', 'secrets-question-codes', 'secrets-checkbox-codes', 'secrets-continue',
    'secrets-question-bookmark', 'secrets-checkbox-bookmark', 'bookmark-drag-hint', 'bookmark-drag-title', 'bookmark-link-hint', 'bookmark-link-unavailable',
    'default-question', 'default-confirm', 'delete', 'delete-input-label',
];
foreach ($keys as $key) {
    echo ' data-t-' . $key . '="' . View::t('js.' . $key) . '"';
}
