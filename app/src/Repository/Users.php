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

use Psp\Crypto;
use Psp\Database;
use Psp\Vault;
use Psp\Generator\Options;
use Psp\Lang;

/**
 * Accounts and their key material.
 */
final class Users
{
    public const ROLE_ADMIN = 'admin';
    /** Enterprise mode: an admin who can decrypt histories (see Enterprise). */
    public const ROLE_SUPERADMIN = 'superadmin';
    public const ROLE_USER = 'user';
    public const STATUS_INVITED = 'invited';
    public const STATUS_ACTIVE = 'active';
    /** Locked by an admin: no sign-in, no bookmarks, no mail commands; data stays. */
    public const STATUS_LOCKED = 'locked';

    /** Minimum length of login passwords. */
    /** @deprecated since 0.11.0: the minimum is set by admins, see Security\PasswordPolicy::minLength(). */
    public const MIN_PASSWORD = 12;

    public static function find(int $id): ?array
    {
        return Database::get()->one('SELECT * FROM {users} WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::get()->one('SELECT * FROM {users} WHERE email = ?', [self::normalizeEmail($email)]);
    }

    /** Columns the user list can be sorted by (key => SQL expression). */
    public const SORTS = [
        'name'   => "COALESCE(NULLIF(name, ''), email)",
        'role'   => 'role',
        'status' => 'status',
        'login'  => 'last_login_at',
    ];

    /**
     * All accounts, sorted by one of SORTS. Ties are broken by name and
     * e-mail, so the order never changes on its own.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(string $sort = 'name', string $dir = 'asc'): array
    {
        $column = self::SORTS[$sort] ?? self::SORTS['name'];
        $direction = $dir === 'desc' ? 'DESC' : 'ASC';
        return Database::get()->all(
            "SELECT * FROM {users} ORDER BY $column $direction, " . self::SORTS['name'] . ', email, id',
        );
    }

    public static function countAdmins(): int
    {
        return (int) Database::get()->value(
            "SELECT COUNT(*) FROM {users} WHERE role IN ('admin', 'superadmin') AND status = 'active'",
        );
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Key for counting attempts per address. The database compares
     * addresses loosely (accents, width, invisible characters), so the
     * counter must not tell "bob@" and "bób@" apart either: this removes
     * invisible characters, spaces and accents and folds the case.
     * (Known accounts are counted by their id, see AuthController.)
     */
    public static function rateKey(string $email): string
    {
        $s = $email;
        if (class_exists(\Normalizer::class)) {
            $s = (string) \Normalizer::normalize($s, \Normalizer::FORM_KD);
        }
        $s = (string) preg_replace('/[\p{Mn}\p{Cf}\p{Z}\s]+/u', '', $s);
        return mb_strtolower($s);
    }

    public static function validEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254;
    }

    /** Creates an invited account without password (activated later). */
    public static function createInvited(string $email, string $name, string $role, string $lang, ?int $createdBy = null): int
    {
        $now = self::now();
        return Database::get()->insert('users', [
            'email'      => self::normalizeEmail($email),
            'name'       => $name,
            'role'       => $role === self::ROLE_ADMIN ? self::ROLE_ADMIN : self::ROLE_USER,
            'status'     => self::STATUS_INVITED,
            'lang'       => $lang,
            'created_by' => $createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Locks an account: no sign-in, no bookmarks and no mail commands. All
     * data stays (in enterprise mode the company can still open the
     * history). Open sessions end at once.
     */
    public static function lock(int $id): void
    {
        Database::get()->run(
            "UPDATE {users} SET status = 'locked', locked_at = ?, session_version = session_version + 1, updated_at = ? WHERE id = ? AND status = 'active'",
            [self::now(), self::now(), $id],
        );
    }

    public static function unlock(int $id): void
    {
        Database::get()->run(
            "UPDATE {users} SET status = 'active', locked_at = NULL, updated_at = ? WHERE id = ? AND status = 'locked'",
            [self::now(), $id],
        );
    }

    /**
     * The user has to choose a new password at the next sign-in (for a
     * reason, e.g. when a password may have become known). The history
     * stays: only the private key is wrapped anew.
     */
    public static function requirePasswordChange(int $id, bool $required = true): void
    {
        Database::get()->update('users', ['must_change_password' => $required ? 1 : 0, 'updated_at' => self::now()], ['id' => $id]);
    }

    /**
     * Activates an account: sets the password and creates the key pair; the
     * system profile becomes the default and the login address is added as
     * a confirmed sender for mail commands. Returns the recovery key, which
     * is shown once.
     */
    public static function activate(int $id, string $password): string
    {
        $keys = Crypto::createUserKeys($password);
        $recovery = Crypto::newRecoveryKey();
        $user = self::find($id) ?? throw new \RuntimeException('User not found.');

        Database::get()->transaction(function (Database $db) use ($id, $password, $keys, $recovery, $user): void {
            $db->update('users', [
                'password_hash'   => Crypto::hashPassword($password),
                'password_changed_at' => self::now(),
                'must_change_password' => 0,
                'status'          => self::STATUS_ACTIVE,
                'public_key'      => $keys['public_key'],
                'secret_enc'      => $keys['secret_enc'],
                'kdf_salt'        => $keys['kdf_salt'],
                'kdf_ops'         => $keys['kdf_ops'],
                'kdf_mem'         => $keys['kdf_mem'],
                'recovery_enc'    => Crypto::wrapWithRecovery($keys['secret'], $recovery),
                'session_version' => (int) $user['session_version'] + 1,
                'updated_at'      => self::now(),
            ], ['id' => $id]);
            // New accounts start with the system profile as default.
            if (Profiles::countFor($id) === 0 && $user['default_profile_id'] === null) {
                $system = (int) $db->value('SELECT id FROM {profiles} WHERE `system` = 1 ORDER BY id LIMIT 1');
                if ($system > 0) {
                    $db->update('users', ['default_profile_id' => $system], ['id' => $id]);
                }
            }
        });
        // The login address may send mail commands from the start: the
        // invitation link proved it, so no confirmation mail is needed. Runs
        // again after a reset with new keys (the old list was deleted).
        // Skipped quietly if another account confirmed the address already.
        MailSenders::addLogin(['public_key' => $keys['public_key']] + $user);
        // Enterprise mode: the notice was shown in the invitation and on the
        // activation page, so the key is sealed for the company right away.
        if (Enterprise::enabled()) {
            Enterprise::escrow(['id' => $id], $keys['secret']);
        }
        sodium_memzero($keys['secret']);
        return $recovery;
    }

    /**
     * Changes the password while keeping the key pair (history stays
     * readable). Other sessions are signed out.
     */
    public static function changePassword(int $id, string $secret, string $newPassword): void
    {
        $user = self::find($id) ?? throw new \RuntimeException('User not found.');
        $wrapped = Crypto::wrapSecret($secret, $newPassword);
        Database::get()->update('users', $wrapped + [
            'password_hash'   => Crypto::hashPassword($newPassword),
            'password_changed_at' => self::now(),
            'must_change_password' => 0,
            'session_version' => (int) $user['session_version'] + 1,
            'updated_at'      => self::now(),
        ], ['id' => $id]);
    }

    /**
     * Password reset with a recovery key: the existing key pair is kept.
     */
    public static function resetWithSecret(int $id, string $secret, string $newPassword): void
    {
        self::changePassword($id, $secret, $newPassword);
        Database::get()->update('users', ['status' => self::STATUS_ACTIVE], ['id' => $id]);
    }

    /**
     * Password reset without recovery key: a new key pair is created. The
     * addresses for mail commands, which can no longer be decrypted, are
     * deleted. The old history is deleted too, except in enterprise mode
     * when the company holds a copy of the old key: then it is set aside
     * until a super admin rescues it (Enterprise::rescue) or it is
     * discarded. Returns the new recovery key.
     */
    public static function resetWithNewKeys(int $id, string $newPassword): string
    {
        $db = Database::get();
        $escrow = Enterprise::enabled() ? $db->value('SELECT secret_enc FROM {key_escrow} WHERE user_id = ?', [$id]) : null;
        $current = (int) $db->value('SELECT COUNT(*) FROM {history_batches} WHERE user_id = ? AND pending_rescue = 0', [$id]);
        if (is_string($escrow) && $current > 0) {
            // Only one older key can be kept: entries still waiting from an
            // even earlier reset give way to the newer ones.
            $db->run('DELETE FROM {history_batches} WHERE user_id = ? AND pending_rescue = 1', [$id]);
            $db->run('UPDATE {history_batches} SET pending_rescue = 1 WHERE user_id = ?', [$id]);
            $db->update('users', ['rescue_escrow' => $escrow, 'rescue_since' => self::now()], ['id' => $id]);
        } else {
            $db->run('DELETE FROM {history_batches} WHERE user_id = ? AND pending_rescue = 0', [$id]);
        }
        $db->run('DELETE FROM {mail_senders} WHERE user_id = ?', [$id]);
        // A super admin's copy of the company key was sealed for the old key
        // pair and can never be opened again: remove it, so that the rules
        // about key holders (Enterprise::removeBlocker) see the truth.
        $db->run('DELETE FROM {enterprise_keys} WHERE user_id = ?', [$id]);
        $recovery = self::activate($id, $newPassword);
        self::renameAfterNewKeys(self::find($id) ?? throw new \RuntimeException('User not found.'));
        return $recovery;
    }

    /**
     * After new keys, names sealed with the old key cannot be opened any
     * more. Profiles, bookmarks and devices keep working and get numbered
     * names ("Profile 1", …) sealed with the new key; short names are
     * removed.
     *
     * @param array<string, mixed> $user with the new public key
     */
    private static function renameAfterNewKeys(array $user): void
    {
        $db = Database::get();
        $lang = (string) $user['lang'];
        $tables = [
            'profiles'  => ["SELECT id FROM {profiles} WHERE user_id = ? AND name_enc IS NOT NULL ORDER BY id", 'reset.profile_name'],
            'bookmarks' => ["SELECT id FROM {bookmarks} WHERE user_id = ? AND name_enc IS NOT NULL ORDER BY id", 'reset.bookmark_name'],
            'devices'   => ["SELECT id FROM {devices} WHERE user_id = ? AND label_enc IS NOT NULL ORDER BY id", 'reset.device_name'],
        ];
        foreach ($tables as $table => [$sql, $key]) {
            foreach ($db->all($sql, [(int) $user['id']]) as $n => $row) {
                $name = Lang::t($key, ['n' => $n + 1], $lang);
                $data = match ($table) {
                    'profiles'  => [
                        'name_hash'  => Profiles::commandHash((int) $user['id'], $name),
                        'name_enc'   => Vault::seal($name, $user),
                        'short_hash' => null,
                        'short_enc'  => null,
                    ],
                    // The page title (title_enc) still opens with the bookmark key.
                    'bookmarks' => ['name_enc' => Vault::seal($name, $user), 'key_enc' => null],
                    'devices'   => ['label_enc' => Vault::seal($name, $user)],
                };
                $db->update($table, $data, ['id' => (int) $row['id']]);
            }
        }
    }

    /** Number of history entries set aside for a rescue. */
    public static function pendingRescue(int $id): int
    {
        return (int) Database::get()->value('SELECT COUNT(*) FROM {history_batches} WHERE user_id = ? AND pending_rescue = 1', [$id]);
    }

    /** Creates a new recovery key for an unlocked private key. */
    public static function newRecoveryKey(int $id, string $secret): string
    {
        $recovery = Crypto::newRecoveryKey();
        Database::get()->update('users', [
            'recovery_enc' => Crypto::wrapWithRecovery($secret, $recovery),
            'updated_at'   => self::now(),
        ], ['id' => $id]);
        return $recovery;
    }

    /** Invalidates all sessions of a user except the caller's, if given. */
    public static function bumpSessionVersion(int $id): int
    {
        Database::get()->run('UPDATE {users} SET session_version = session_version + 1 WHERE id = ?', [$id]);
        return (int) Database::get()->value('SELECT session_version FROM {users} WHERE id = ?', [$id]);
    }

    /** @param array<string, mixed> $data */
    public static function update(int $id, array $data): void
    {
        Database::get()->update('users', $data + ['updated_at' => self::now()], ['id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::get()->run('DELETE FROM {users} WHERE id = ?', [$id]);
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
