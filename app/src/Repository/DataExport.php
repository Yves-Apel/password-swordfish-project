<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Repository;

use Psp\Database;
use Psp\Lang;

/**
 * "Export my data" (GDPR Art. 15 and 20): everything stored about one
 * account, as JSON.
 *
 * Readable data is listed with its values. Encrypted data (passwords and
 * notes in the history, names the user chose, sender addresses, keys) is
 * only named and counted: it is sealed with the user's key or stored as a
 * check value, so this export does not contain it. A short explanation in
 * the user's language says so.
 *
 * Never in the export: password hash, keys, check values, tokens.
 */
final class DataExport
{
    /** @return array<string, mixed> */
    public static function build(int $userId): array
    {
        $db = Database::get();
        $u = Users::find($userId) ?? throw new \RuntimeException('No such user');
        $lang = (string) $u['lang'];
        $t = static fn (string $key, array $p = []): string => Lang::t($key, $p, $lang);
        $creator = $u['created_by'] !== null ? Users::find((int) $u['created_by']) : null;

        $batches = $db->all('SELECT id, source, item_count, created_at, pending_rescue FROM {history_batches} WHERE user_id = ? ORDER BY created_at', [$userId]);
        $usedPerBatch = [];
        foreach ($db->all(
            'SELECT i.batch_id, SUM(i.used) AS used, SUM(i.note_cipher IS NOT NULL) AS notes FROM {history_items} i
             JOIN {history_batches} b ON b.id = i.batch_id WHERE b.user_id = ? GROUP BY i.batch_id',
            [$userId],
        ) as $row) {
            $usedPerBatch[(int) $row['batch_id']] = [(int) $row['used'], (int) $row['notes']];
        }
        $items = array_sum(array_map(static fn (array $b): int => (int) $b['item_count'], $batches));
        $notes = array_sum(array_map(static fn (array $n): int => $n[1], $usedPerBatch));
        $profiles = $db->all('SELECT id, is_default, options, created_at, updated_at FROM {profiles} WHERE user_id = ? AND shared = 0 ORDER BY id', [$userId]);
        $bookmarks = $db->all('SELECT id, profile_id, options, device_lock, revoked_at, created_at, last_used_at FROM {bookmarks} WHERE user_id = ? ORDER BY id', [$userId]);
        $devices = $db->all('SELECT id, created_at, last_used_at, revoked_at FROM {devices} WHERE user_id = ? ORDER BY id', [$userId]);
        $senders = $db->all('SELECT id, dkim, confirmed_at, created_at, last_used_at, last_rejected_at, last_rejected_reason FROM {mail_senders} WHERE user_id = ? ORDER BY id', [$userId]);
        $label = Enterprise::label($u);
        $email = (string) $u['email'];

        return [
            'about' => [
                'software'   => 'Password Swordfish Project ' . PSP_VERSION,
                'created_at' => Users::now() . ' UTC',
                'note'       => $t('export.note'),
                'encrypted'  => $t('export.encrypted_note'),
            ],
            'account' => [
                'email'                => $email,
                'name'                 => (string) $u['name'],
                'language'             => $lang,
                'role'                 => (string) $u['role'],
                'status'               => (string) $u['status'],
                'created_at'           => (string) $u['created_at'],
                'created_by'           => $creator !== null ? Enterprise::label($creator) : null,
                'last_login_at'        => $u['last_login_at'],
                'password_changed_at'  => $u['password_changed_at'],
                'new_password_required' => (int) $u['must_change_password'] === 1,
                'locked_at'            => $u['locked_at'],
                'sign_in_code'         => (int) $u['twofa_enabled'] === 1,
                'show_passwords'       => (int) $u['show_passwords'] === 1,
                'enterprise_notice_confirmed_at' => $u['enterprise_ack_at'],
                'enterprise_mail_on_access'      => (int) $u['enterprise_notify'] === 1,
            ],
            'history' => [
                'entries'  => count($batches),
                'passwords' => $items,
                'list'     => array_map(static fn (array $b): array => [
                    'created_at'   => (string) $b['created_at'],
                    'source'       => (string) $b['source'],
                    'passwords'    => (int) $b['item_count'],
                    'marked_used'  => $usedPerBatch[(int) $b['id']][0] ?? 0,
                    'set_aside_for_rescue' => (int) $b['pending_rescue'] === 1,
                ], $batches),
            ],
            'profiles' => array_map(static fn (array $p): array => [
                'default'    => (int) $p['is_default'] === 1,
                'settings'   => json_decode((string) $p['options'], true),
                'created_at' => (string) $p['created_at'],
                'updated_at' => $p['updated_at'],
            ], $profiles),
            'bookmarks' => array_map(static fn (array $b): array => [
                'settings'        => $b['options'] !== null ? json_decode((string) $b['options'], true) : ($b['profile_id'] !== null ? 'profile' : 'default'),
                'approved_devices_only' => (int) $b['device_lock'] === 1,
                'revoked_at'      => $b['revoked_at'],
                'created_at'      => (string) $b['created_at'],
                'last_used_at'    => $b['last_used_at'],
            ], $bookmarks),
            'devices' => array_map(static fn (array $d): array => [
                'created_at'   => (string) $d['created_at'],
                'last_used_at' => $d['last_used_at'],
                'removed_at'   => $d['revoked_at'],
            ], $devices),
            'mail_senders' => array_map(static fn (array $s): array => [
                'dkim_check'     => (int) $s['dkim'] === 1,
                'confirmed_at'   => $s['confirmed_at'],
                'created_at'     => (string) $s['created_at'],
                'last_used_at'   => $s['last_used_at'],
                'last_refused_at' => $s['last_rejected_at'],
                'last_refused_reason' => $s['last_rejected_reason'],
            ], $senders),
            'sign_in_events' => $db->all('SELECT type, created_at FROM {login_events} WHERE user_id = ? ORDER BY id', [$userId]),
            'requests_without_sign_in' => $db->all('SELECT kind, created_at FROM {usage_log} WHERE user_id = ? ORDER BY id', [$userId]),
            // Exactly this account: by id, and for entries from before 1.2.0
            // (without id) by the address as the whole label or at its end
            // in brackets – "anna@…" must not find "hanna@…".
            'admin_log_about_you' => $db->all(
                "SELECT action, actor_label, detail, created_at FROM {admin_log}
                 WHERE target_user_id = ?
                    OR (target_user_id IS NULL AND (target_label = ? OR target_label LIKE ? ESCAPE '\\\\'))
                 ORDER BY id",
                [$userId, $email, '% (' . addcslashes($email, '%_\\') . ')'],
            ),
            'admin_log_by_you' => $db->all('SELECT action, target_label, detail, created_at FROM {admin_log} WHERE actor_id = ? ORDER BY id', [$userId]),
            'enterprise_access_to_your_history' => $db->all(
                'SELECT requested_label, reason, status, decided_label, decided_at, opened_at, expires_at, created_at
                 FROM {enterprise_access} WHERE target_id = ? ORDER BY id',
                [$userId],
            ),
            'encrypted_not_listed' => [
                'history_passwords'   => ['count' => $items, 'why' => $t('export.why_sealed')],
                'history_notes'       => ['count' => $notes, 'why' => $t('export.why_sealed')],
                'history_labels'      => ['count' => count($batches), 'why' => $t('export.why_sealed')],
                'profile_names'       => ['count' => count($profiles), 'why' => $t('export.why_sealed')],
                'bookmark_names_and_links' => ['count' => count($bookmarks), 'why' => $t('export.why_sealed')],
                'device_names'        => ['count' => count($devices), 'why' => $t('export.why_sealed')],
                'mail_sender_addresses' => ['count' => count($senders), 'why' => $t('export.why_sealed')],
                'password_and_keys'   => ['count' => 1, 'why' => $t('export.why_keys')],
                'company_key_copy'    => ['count' => (int) $db->value('SELECT COUNT(*) FROM {key_escrow} WHERE user_id = ?', [$userId]), 'why' => $t('export.why_escrow')],
            ],
            'name_in_logs' => $label,
        ];
    }

    /** File name for the download. */
    public static function fileName(): string
    {
        return 'password-swordfish-project-data-' . gmdate('Y-m-d') . '.json';
    }
}
