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
use Psp\Settings;

/**
 * Enterprise mode (phase 6): super admins can decrypt the history of the
 * users, with permanent transparency for everybody. It is the only
 * exception to rule 12 (anonymity) in CLAUDE.md.
 *
 * The mode can only be switched on while the installation is empty (the
 * acting admin is the only account), in the installer or right after it.
 * So every user is covered from the activation of their account, and an
 * installation in use can never be switched over silently. Switching off
 * is possible at any time; switching on again only while empty again.
 *
 * Keys:
 * - A company key pair is created when the mode is switched on. Its public
 *   key is a setting; its private key is sealed for every super admin
 *   (enterprise_keys) and for the company recovery key, which is shown
 *   once (see "Company recovery key" below).
 * - Every user's private key is sealed with the company public key
 *   (key_escrow) when their account is activated; the notice is part of
 *   the invitation and the activation page. With it, all entries sealed
 *   for the user open.
 * - Since 1.3.0 the company key pair is changed when a super admin leaves
 *   (removed, stepped down, account deleted) and on request (rotate()):
 *   every copy is sealed for a new pair, the old one is gone. A copy kept
 *   by someone who left opens nothing sealed afterwards. Known limit: the
 *   key pairs of the users stay, so escrow copies from an old backup still
 *   give those users' keys (stated in the audit report).
 *
 * Company recovery key (since 1.3.0): it unwraps a key pair of its own
 * (enterprise_recovery_secret_enc, enterprise_recovery_public_key), and the
 * company private key is sealed for that pair (enterprise_recovery_key_copy),
 * like for a super admin. So a change of the company key needs no input
 * and the key in the safe stays valid. Installations switched on before
 * 1.3.0 have the old form (enterprise_recovery_enc wraps the company key
 * directly); it is converted the first time the key is entered.
 *
 * Opening a history always needs a reason and is logged (enterprise_access).
 * With the four-eyes principle a second super admin has to approve. An
 * approved access is valid for ACCESS_MINUTES after the first opening.
 * Switching the mode off deletes all company keys and escrow copies; the
 * logs stay.
 */
final class Enterprise
{
    /**
     * SQL that gives a former super admin their own login code setting
     * back (kept in twofa_before_super when they became super admin).
     */
    private const RESTORE_TWOFA = 'twofa_enabled = COALESCE(twofa_before_super, twofa_enabled), twofa_before_super = NULL';

    public const ACCESS_MINUTES = 60;

    /** An approval that was not used within this time expires (hours). */
    public const APPROVAL_HOURS = 72;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    /**
     * Actions that need a second super admin while the four-eyes principle
     * is on (or the company recovery key): see requestAction().
     */
    public const ACTION_FOUR_EYES_OFF = 'four_eyes_off';
    public const ACTION_REMOVE = 'remove_superadmin';
    public const ACTION_DISABLE = 'disable';
    public const ACTIONS = [self::ACTION_FOUR_EYES_OFF, self::ACTION_REMOVE, self::ACTION_DISABLE];
    /** A request for such an action expires after this many hours. */
    public const ACTION_HOURS = 72;

    /** State of the company recovery key, see recoveryState(). */
    public const RECOVERY_OK = 'ok';
    public const RECOVERY_LEGACY = 'legacy';
    public const RECOVERY_MISSING = 'missing';

    /** Settings of the company recovery key (1.3.0 form). */
    private const RECOVERY_SETTINGS = ['enterprise_recovery_secret_enc', 'enterprise_recovery_public_key', 'enterprise_recovery_key_copy'];

    /** Settings that describe the change of the company key. */
    private const ROTATION_SETTINGS = ['enterprise_key_rotated_at', 'enterprise_key_rotation_pending', 'enterprise_key_rotation_pending_for'];

    public static function enabled(): bool
    {
        return Settings::bool('enterprise') && self::publicKey() !== '';
    }

    public static function publicKey(): string
    {
        return Settings::get('enterprise_public_key');
    }

    public static function fourEyes(): bool
    {
        return self::enabled() && Settings::bool('enterprise_four_eyes');
    }

    /** True while the given admin is the only account (no one invited yet). */
    public static function canEnable(int $adminId): bool
    {
        return (int) Database::get()->value('SELECT COUNT(*) FROM {users} WHERE id <> ?', [$adminId]) === 0;
    }

    /** "Name (address)" for the logs. */
    public static function label(array $user): string
    {
        $name = trim((string) $user['name']);
        return $name !== '' ? $name . ' (' . $user['email'] . ')' : (string) $user['email'];
    }

    // ------------------------------------------------------------------
    // Switching on and off

    /**
     * Switches the mode on. The acting admin becomes the first super admin.
     * Returns the company recovery key (shown once). Only on an empty
     * installation (see canEnable()).
     *
     * @param array<string, mixed> $admin
     */
    public static function enable(array $admin, string $adminSecret): string
    {
        if (!self::canEnable((int) $admin['id'])) {
            throw new \RuntimeException('The enterprise mode can only be switched on in an empty installation.');
        }
        $pair = sodium_crypto_box_keypair();
        $companySecret = sodium_crypto_box_secretkey($pair);
        $companyPublic = base64_encode(sodium_crypto_box_publickey($pair));
        $recovery = Crypto::newRecoveryKey();
        $now = Users::now();

        Database::get()->transaction(function (Database $db) use ($admin, $adminSecret, $companySecret, $companyPublic, $recovery, $now): void {
            // Leftovers of an earlier enterprise phase must not stay usable.
            $db->run('DELETE FROM {enterprise_keys}');
            $db->run('DELETE FROM {key_escrow}');
            // Without the company key, entries set aside can never be rescued.
            $db->run('DELETE FROM {history_batches} WHERE pending_rescue = 1');
            $db->run('UPDATE {users} SET rescue_escrow = NULL, rescue_since = NULL');
            $db->run('UPDATE {users} SET enterprise_ack_at = NULL');
            Settings::set('enterprise_public_key', $companyPublic);
            self::storeRecovery($companySecret, $recovery);
            foreach (self::ROTATION_SETTINGS as $name) {
                Settings::set($name, '');
            }
            Settings::set('enterprise_four_eyes', '0');
            Settings::set('enterprise_since', $now);
            Settings::set('enterprise', '1');
            self::grantKey($admin, $companySecret);
            self::escrow($admin, $adminSecret);
            self::event('enabled', $admin);
        });
        sodium_memzero($companySecret);
        return $recovery;
    }

    /**
     * Switches the mode off: deletes the company keys and every escrow
     * copy. Super admins become admins. The logs stay.
     *
     * @param array<string, mixed> $actor
     */
    public static function disable(array $actor): void
    {
        Database::get()->transaction(function (Database $db) use ($actor): void {
            $db->run('DELETE FROM {enterprise_keys}');
            $db->run('DELETE FROM {key_escrow}');
            // Without the company key, entries set aside can never be rescued.
            $db->run('DELETE FROM {history_batches} WHERE pending_rescue = 1');
            $db->run('UPDATE {users} SET rescue_escrow = NULL, rescue_since = NULL');
            $db->run("UPDATE {users} SET role = 'admin', " . self::RESTORE_TWOFA . " WHERE role = 'superadmin'");
            $db->run('UPDATE {users} SET enterprise_ack_at = NULL');
            $db->run("UPDATE {enterprise_access} SET status = 'rejected', decided_at = ? WHERE status = 'pending'", [Users::now()]);
            $db->run("UPDATE {enterprise_access} SET expires_at = ? WHERE expires_at > ?", [Users::now(), Users::now()]);
            $db->run("UPDATE {enterprise_actions} SET status = 'expired' WHERE status = 'pending'");
            foreach (['enterprise', 'enterprise_four_eyes'] as $name) {
                Settings::set($name, '0');
            }
            foreach (['enterprise_public_key', 'enterprise_recovery_enc', 'enterprise_since', ...self::RECOVERY_SETTINGS, ...self::ROTATION_SETTINGS] as $name) {
                Settings::set($name, '');
            }
            self::event('disabled', $actor);
        });
    }

    /**
     * Restores access with the company recovery key: the admin becomes a
     * super admin. False if the key does not match. A key in the form from
     * before 1.3.0 is converted on the way.
     *
     * @param array<string, mixed> $admin
     */
    public static function recover(array $admin, string $recoveryKey): bool
    {
        $companySecret = self::companySecretFromRecovery($recoveryKey);
        if ($companySecret === null) {
            return false;
        }
        Database::get()->transaction(function () use ($admin, $companySecret, $recoveryKey): void {
            self::convertIfLegacy($companySecret, $recoveryKey, $admin);
            self::grantKey($admin, $companySecret);
            self::event('recovered', $admin);
        });
        sodium_memzero($companySecret);
        return true;
    }

    // ------------------------------------------------------------------
    // Company recovery key

    /**
     * RECOVERY_OK: the key holds its own copy of the company key, which
     * follows every change of the company key. RECOVERY_LEGACY: the form
     * from before 1.3.0 (it opens the company key directly); converted the
     * first time the key is entered. RECOVERY_MISSING: there is no valid
     * company recovery key (a new one has to be created).
     */
    public static function recoveryState(): string
    {
        foreach (self::RECOVERY_SETTINGS as $name) {
            if (Settings::get($name) === '') {
                return Settings::get('enterprise_recovery_enc') !== '' ? self::RECOVERY_LEGACY : self::RECOVERY_MISSING;
            }
        }
        return self::RECOVERY_OK;
    }

    /** True when the company recovery key is right (for confirming without a second super admin). */
    public static function recoveryKeyValid(string $recoveryKey): bool
    {
        $companySecret = self::companySecretFromRecovery($recoveryKey);
        if ($companySecret === null) {
            return false;
        }
        sodium_memzero($companySecret);
        return true;
    }

    /**
     * Creates a new company recovery key (shown once). The old one stops
     * working at once. Needs a super admin who holds a copy of the company
     * key. Returns the new key, or null without a copy.
     *
     * @param array<string, mixed> $actor
     */
    public static function newRecoveryKey(array $actor, string $actorSecret): ?string
    {
        $companySecret = self::companySecret($actor, $actorSecret);
        if ($companySecret === null) {
            return null;
        }
        $recovery = Crypto::newRecoveryKey();
        Database::get()->transaction(function () use ($actor, $companySecret, $recovery): void {
            self::storeRecovery($companySecret, $recovery);
            self::event('recovery_key_new', $actor);
            AdminLog::add($actor, 'enterprise_recovery_key_new');
        });
        sodium_memzero($companySecret);
        return $recovery;
    }

    /**
     * Converts a company recovery key from before 1.3.0 into the new form
     * (the same key stays valid). Returns null or an error key.
     *
     * @param array<string, mixed> $actor
     */
    public static function convertRecovery(array $actor, string $recoveryKey): ?string
    {
        if (self::recoveryState() !== self::RECOVERY_LEGACY) {
            return 'enterprise.error_recovery_converted';
        }
        $companySecret = self::companySecretFromRecovery($recoveryKey);
        if ($companySecret === null) {
            return 'enterprise.error_recovery';
        }
        Database::get()->transaction(function () use ($actor, $companySecret, $recoveryKey): void {
            self::convertIfLegacy($companySecret, $recoveryKey, $actor);
        });
        sodium_memzero($companySecret);
        return null;
    }

    /** The company private key, opened with the company recovery key (both forms); null if it does not match. */
    private static function companySecretFromRecovery(string $recoveryKey): ?string
    {
        if (trim($recoveryKey) === '' || !self::enabled()) {
            return null;
        }
        if (self::recoveryState() === self::RECOVERY_OK) {
            $own = Crypto::unwrapWithRecovery($recoveryKey, Settings::get('enterprise_recovery_secret_enc'));
            if ($own === null) {
                return null;
            }
            $companySecret = Crypto::open(Settings::get('enterprise_recovery_key_copy'), $own, Settings::get('enterprise_recovery_public_key'));
            sodium_memzero($own);
        } else {
            $companySecret = Crypto::unwrapWithRecovery($recoveryKey, Settings::get('enterprise_recovery_enc'));
        }
        if ($companySecret === null) {
            return null;
        }
        if (Crypto::publicFromSecret($companySecret) !== self::publicKey()) {
            sodium_memzero($companySecret);
            return null;
        }
        return $companySecret;
    }

    /**
     * Stores the company recovery key in the 1.3.0 form: a key pair of its
     * own, wrapped with the recovery key, and a copy of the company key
     * sealed for that pair. The old form is removed.
     */
    private static function storeRecovery(string $companySecret, string $recoveryKey): void
    {
        $pair = sodium_crypto_box_keypair();
        $own = sodium_crypto_box_secretkey($pair);
        $ownPublic = base64_encode(sodium_crypto_box_publickey($pair));
        Settings::set('enterprise_recovery_secret_enc', Crypto::wrapWithRecovery($own, $recoveryKey));
        Settings::set('enterprise_recovery_public_key', $ownPublic);
        Settings::set('enterprise_recovery_key_copy', Crypto::seal($companySecret, $ownPublic));
        Settings::set('enterprise_recovery_enc', '');
        sodium_memzero($own);
        sodium_memzero($pair);
    }

    /** @param array<string, mixed> $actor */
    private static function convertIfLegacy(string $companySecret, string $recoveryKey, array $actor): void
    {
        if (self::recoveryState() === self::RECOVERY_LEGACY) {
            self::storeRecovery($companySecret, $recoveryKey);
            self::event('recovery_key_converted', $actor);
        }
    }

    // ------------------------------------------------------------------
    // Changing the company key (F06 of the security test of 1.1.0)

    /**
     * Changes the company key pair. Every escrow copy, every copy kept for
     * a rescue, the copies of the remaining super admins and the copy for
     * the company recovery key are sealed for a new pair in one
     * transaction; the old pair is gone afterwards. Who left with an old
     * copy opens nothing that is sealed for the company from now on.
     *
     * New copies get the active super admins who hold one now; a locked
     * super admin gets none (so "lock, then change the key" really shuts
     * someone out). With fewer than two key holders the four-eyes principle
     * is switched off, like when a super admin is removed.
     *
     * Returns null or an error key; on an error the change is marked as
     * pending (see rotationPending()).
     *
     * @param array<string, mixed> $actor who caused it (for the logs)
     * @param array{user: array<string, mixed>, secret: string}|null $holder a super admin with a copy of the current company key (the signed-in user)
     * @param string $after label of the super admin who left ('' when asked for directly)
     */
    public static function rotate(array $actor, ?array $holder, string $after = ''): ?string
    {
        if (!self::enabled()) {
            return 'enterprise.error_request';
        }
        return self::rotateWith($actor, self::holderSecret($holder), $after);
    }

    /** The company private key from the copy of $holder; null without one. */
    private static function holderSecret(?array $holder): ?string
    {
        return $holder !== null ? self::companySecret($holder['user'], $holder['secret']) : null;
    }

    /**
     * rotate() with the current company private key already opened (it is
     * wiped afterwards); null marks the change as pending.
     *
     * @param array<string, mixed> $actor
     */
    private static function rotateWith(array $actor, ?string $old, string $after): ?string
    {
        if ($old === null) {
            self::markRotationPending($actor, $after);
            return 'enterprise.error_rotate_no_key';
        }
        $oldPublic = self::publicKey();
        $pair = sodium_crypto_box_keypair();
        $new = sodium_crypto_box_secretkey($pair);
        $newPublic = base64_encode(sodium_crypto_box_publickey($pair));
        $reseal = static function (string $cipher) use ($old, $oldPublic, $newPublic): string {
            $plain = Crypto::open($cipher, $old, $oldPublic);
            if ($plain === null) {
                throw new \RuntimeException('A copy does not open with the company key.');
            }
            $sealed = Crypto::seal($plain, $newPublic);
            sodium_memzero($plain);
            return $sealed;
        };
        try {
            Database::get()->transaction(function (Database $db) use ($actor, $after, $new, $newPublic, $reseal): void {
                $users = 0;
                foreach ($db->all('SELECT user_id, secret_enc FROM {key_escrow}') as $row) {
                    $db->update('key_escrow', ['secret_enc' => $reseal((string) $row['secret_enc'])], ['user_id' => (int) $row['user_id']]);
                    $users++;
                }
                foreach ($db->all('SELECT id, rescue_escrow FROM {users} WHERE rescue_escrow IS NOT NULL') as $row) {
                    $db->update('users', ['rescue_escrow' => $reseal((string) $row['rescue_escrow'])], ['id' => (int) $row['id']]);
                }
                $holders = $db->all(
                    "SELECT u.id, u.public_key FROM {enterprise_keys} k JOIN {users} u ON u.id = k.user_id
                     WHERE u.role = 'superadmin' AND u.status = 'active'",
                );
                $db->run('DELETE FROM {enterprise_keys}');
                foreach ($holders as $h) {
                    $db->insert('enterprise_keys', [
                        'user_id'    => (int) $h['id'],
                        'secret_enc' => Crypto::seal($new, (string) $h['public_key']),
                        'created_at' => Users::now(),
                    ]);
                }
                if (self::recoveryState() === self::RECOVERY_OK) {
                    Settings::set('enterprise_recovery_key_copy', Crypto::seal($new, Settings::get('enterprise_recovery_public_key')));
                } else {
                    // The form from before 1.3.0 opens only the old key: a new
                    // company recovery key has to be created (shown on the page).
                    Settings::set('enterprise_recovery_enc', '');
                }
                Settings::set('enterprise_public_key', $newPublic);
                Settings::set('enterprise_key_rotated_at', Users::now());
                Settings::set('enterprise_key_rotation_pending', '');
                Settings::set('enterprise_key_rotation_pending_for', '');
                if (count($holders) < 2) {
                    Settings::set('enterprise_four_eyes', '0');
                }
                // Event text: after whom, or how many accounts were sealed anew.
                self::event($after !== '' ? 'key_rotated_after' : 'key_rotated', $actor, $after !== '' ? $after : (string) $users);
                AdminLog::add($actor, 'enterprise_key_rotated', null, $after !== '' ? $after : (string) $users);
            });
        } catch (\RuntimeException) {
            Settings::reset();
            self::markRotationPending($actor, $after);
            return 'enterprise.error_rotate_broken';
        } finally {
            sodium_memzero($old);
            sodium_memzero($new);
            sodium_memzero($pair);
        }
        return null;
    }

    /**
     * Notes that the company key should be changed but could not be (the
     * one who acted holds no copy). Shown on the enterprise page until a
     * super admin with a copy changes it.
     *
     * @param array<string, mixed> $actor
     */
    public static function markRotationPending(array $actor, string $after): void
    {
        if (Settings::get('enterprise_key_rotation_pending') === '') {
            Settings::set('enterprise_key_rotation_pending', Users::now());
        }
        if ($after !== '') {
            $list = array_filter(explode("\n", Settings::get('enterprise_key_rotation_pending_for')));
            $list[] = $after;
            Settings::set('enterprise_key_rotation_pending_for', mb_substr(implode("\n", array_unique($list)), 0, 1000));
        }
        self::event('key_rotation_pending', $actor, $after);
    }

    /** Since when a change of the company key is pending; '' if none. */
    public static function rotationPending(): string
    {
        return self::enabled() ? Settings::get('enterprise_key_rotation_pending') : '';
    }

    /** @return list<string> labels of the super admins who left since then */
    public static function rotationPendingFor(): array
    {
        return array_values(array_filter(explode("\n", Settings::get('enterprise_key_rotation_pending_for'))));
    }

    /**
     * After a super admin left: changes the company key with the copy of
     * the signed-in super admin, or marks the change as pending.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $left
     * @param array{user: array<string, mixed>, secret: string}|null $holder
     */
    public static function afterSuperadminLeft(array $actor, array $left, ?array $holder): ?string
    {
        if (!self::enabled()) {
            return null;
        }
        return self::rotateWith($actor, self::holderSecret($holder), self::label($left));
    }

    // ------------------------------------------------------------------
    // Escrow of the users' private keys

    /**
     * Seals the user's private key for the company and records that the
     * user saw the notice.
     *
     * @param array<string, mixed> $user
     */
    public static function escrow(array $user, string $secret): void
    {
        $db = Database::get();
        $db->run('DELETE FROM {key_escrow} WHERE user_id = ?', [(int) $user['id']]);
        $db->insert('key_escrow', [
            'user_id'    => (int) $user['id'],
            'secret_enc' => Crypto::seal($secret, self::publicKey()),
            'created_at' => Users::now(),
        ]);
        $db->update('users', ['enterprise_ack_at' => Users::now()], ['id' => (int) $user['id']]);
    }

    public static function hasEscrow(int $userId): bool
    {
        return (int) Database::get()->value('SELECT COUNT(*) FROM {key_escrow} WHERE user_id = ?', [$userId]) > 0;
    }

    // ------------------------------------------------------------------
    // Super admins

    /** @return list<array<string, mixed>> */
    public static function superadmins(): array
    {
        return Database::get()->all(
            "SELECT u.*, k.user_id IS NOT NULL AS has_key FROM {users} u
             LEFT JOIN {enterprise_keys} k ON k.user_id = u.id
             WHERE u.role = 'superadmin' ORDER BY u.name, u.email",
        );
    }

    /**
     * The company private key for a super admin, opened with their private
     * key; null if they have none.
     *
     * @param array<string, mixed> $superadmin
     */
    public static function companySecret(array $superadmin, string $secret): ?string
    {
        $enc = Database::get()->value('SELECT secret_enc FROM {enterprise_keys} WHERE user_id = ?', [(int) $superadmin['id']]);
        if (!is_string($enc) || !self::enabled()) {
            return null;
        }
        return Crypto::open($enc, $secret, (string) $superadmin['public_key']);
    }

    /**
     * Makes an active admin a super admin. Returns an error key or null.
     *
     * @param array<string, mixed> $actor super admin
     * @param array<string, mixed> $target
     */
    public static function addSuperadmin(array $actor, string $actorSecret, array $target): ?string
    {
        if ($target['status'] !== Users::STATUS_ACTIVE || (string) $target['public_key'] === '') {
            return 'enterprise.error_not_active';
        }
        if ($target['role'] === Users::ROLE_SUPERADMIN) {
            return 'enterprise.error_already';
        }
        $companySecret = self::companySecret($actor, $actorSecret);
        if ($companySecret === null) {
            return 'enterprise.error_no_key';
        }
        Database::get()->transaction(function () use ($actor, $target, $companySecret): void {
            self::grantKey($target, $companySecret);
            self::event('superadmin_added', $actor, self::label($target));
        });
        sodium_memzero($companySecret);
        return null;
    }

    /**
     * Makes a super admin an admin again. The last super admin with a key
     * cannot be removed. Afterwards the company key is changed with the
     * copy of $holder (the signed-in super admin), or the change is marked
     * as pending (see rotate()); the removal stands either way.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $target
     * @param array{user: array<string, mixed>, secret: string}|null $holder
     */
    public static function removeSuperadmin(array $actor, array $target, ?array $holder = null): ?string
    {
        $error = self::removeBlocker($actor, $target);
        if ($error !== null) {
            return $error;
        }
        // Opened before the removal: a super admin who steps down changes
        // the key with the own copy, which the removal deletes.
        $companySecret = self::holderSecret($holder);
        $db = Database::get();
        $db->transaction(function (Database $db) use ($actor, $target): void {
            $db->run('DELETE FROM {enterprise_keys} WHERE user_id = ?', [(int) $target['id']]);
            $db->run("UPDATE {users} SET role = 'admin', " . self::RESTORE_TWOFA . ' WHERE id = ?', [(int) $target['id']]);
            if (self::keyHolders() < 2) {
                Settings::set('enterprise_four_eyes', '0');
            }
            $self = (int) $target['id'] === (int) $actor['id'];
            self::event($self ? 'superadmin_stepped_down' : 'superadmin_removed', $actor, self::label($target));
        });
        self::rotateWith($actor, $companySecret, self::label($target));
        return null;
    }

    /**
     * Why $actor may not remove $target from the super admins; null when
     * allowed. A super admin may give up the role themselves. Always at
     * least one super admin with a usable copy of the company key stays,
     * and only a super admin who holds a key may remove others.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $target
     */
    public static function removeBlocker(array $actor, array $target): ?string
    {
        if ($target['role'] !== Users::ROLE_SUPERADMIN) {
            return 'enterprise.error_not_superadmin';
        }
        $self = (int) $target['id'] === (int) $actor['id'];
        if (!$self && !self::hasKey((int) $actor['id'])) {
            return 'enterprise.error_no_key';
        }
        if (self::keyHoldersExcept((int) $target['id']) < 1) {
            return 'enterprise.error_last_key';
        }
        return null;
    }

    /** Active super admins other than $userId who hold a copy of the company key. */
    public static function keyHoldersExcept(int $userId): int
    {
        return (int) Database::get()->value(
            "SELECT COUNT(*) FROM {enterprise_keys} k JOIN {users} u ON u.id = k.user_id
             WHERE u.role = 'superadmin' AND u.status = 'active' AND u.id <> ?",
            [$userId],
        );
    }

    /** True when the user holds a copy of the company key. */
    public static function hasKey(int $userId): bool
    {
        return (int) Database::get()->value('SELECT COUNT(*) FROM {enterprise_keys} WHERE user_id = ?', [$userId]) > 0;
    }

    // ------------------------------------------------------------------
    // Actions that need a second super admin (four-eyes principle)

    /** True when four_eyes_off, remove_superadmin and disable need a confirmation. */
    public static function actionsNeedApproval(): bool
    {
        return self::fourEyes();
    }

    /**
     * Records a request for a protected action and returns its id (an
     * existing pending request for the same action is reused).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed>|null $target
     */
    public static function requestAction(array $actor, string $type, ?array $target = null): int
    {
        self::expireActions();
        $existing = Database::get()->value(
            "SELECT id FROM {enterprise_actions} WHERE type = ? AND status = 'pending' AND COALESCE(target_id, 0) = ?",
            [$type, $target !== null ? (int) $target['id'] : 0],
        );
        if ($existing !== null) {
            return (int) $existing;
        }
        $id = Database::get()->insert('enterprise_actions', [
            'type'            => $type,
            'target_id'       => $target !== null ? (int) $target['id'] : null,
            'target_label'    => $target !== null ? self::label($target) : '',
            'requested_by'    => (int) $actor['id'],
            'requested_label' => self::label($actor),
            'status'          => self::PENDING,
            'created_at'      => Users::now(),
        ]);
        self::event('action_requested', $actor, $type . ($target !== null ? ': ' . self::label($target) : ''));
        return $id;
    }

    /** Pending requests expire after ACTION_HOURS. */
    public static function expireActions(): void
    {
        Database::get()->run(
            "UPDATE {enterprise_actions} SET status = 'expired' WHERE status = 'pending' AND created_at < ?",
            [gmdate('Y-m-d H:i:s', time() - self::ACTION_HOURS * 3600)],
        );
    }

    /** @return list<array<string, mixed>> requests waiting for a confirmation */
    public static function pendingActions(): array
    {
        self::expireActions();
        return Database::get()->all("SELECT * FROM {enterprise_actions} WHERE status = 'pending' ORDER BY id");
    }

    public static function action(int $id): ?array
    {
        return Database::get()->one('SELECT * FROM {enterprise_actions} WHERE id = ?', [$id]);
    }

    /**
     * Confirms or rejects a request. Only another super admin who holds a
     * key may decide; on confirmation the action is carried out at once
     * (a change of the company key uses the decider's copy, $actorSecret).
     * Returns null or an error key.
     *
     * @param array<string, mixed> $actor
     */
    public static function decideAction(array $actor, int $id, bool $approve, ?string $actorSecret = null): ?string
    {
        self::expireActions();
        $row = self::action($id);
        if ($row === null || $row['status'] !== self::PENDING) {
            return 'enterprise.error_request';
        }
        if ((int) $row['requested_by'] === (int) $actor['id']) {
            return 'enterprise.error_own_request';
        }
        if (!self::hasKey((int) $actor['id'])) {
            return 'enterprise.error_no_key';
        }
        $requester = $row['requested_by'] !== null ? Users::find((int) $row['requested_by']) : null;
        if ($requester === null || $requester['role'] !== Users::ROLE_SUPERADMIN) {
            return 'enterprise.error_request';
        }
        if ($approve) {
            $error = self::execute($requester, $row, $actorSecret !== null ? ['user' => $actor, 'secret' => $actorSecret] : null);
            if ($error !== null) {
                return $error;
            }
            self::event('action_confirmed', $actor, self::actionLabel($row));
        }
        Database::get()->update('enterprise_actions', [
            'status'        => $approve ? 'done' : self::REJECTED,
            'decided_by'    => (int) $actor['id'],
            'decided_label' => self::label($actor),
            'decided_at'    => Users::now(),
        ], ['id' => $id]);
        if (!$approve) {
            self::event('action_rejected', $actor, self::actionLabel($row));
        }
        return null;
    }

    /** "Requester → target" for the event log of a request. */
    public static function actionLabel(array $row): string
    {
        return (string) $row['requested_label'] . ($row['target_label'] !== '' ? ' → ' . $row['target_label'] : '');
    }

    /**
     * Carries out a protected action in the name of the super admin who
     * asked for it. $holder: the signed-in super admin, whose copy of the
     * company key is used when the key has to be changed.
     *
     * @param array<string, mixed> $actor
     * @param array{type: string, target_id: int|string|null} $action
     * @param array{user: array<string, mixed>, secret: string}|null $holder
     */
    public static function execute(array $actor, array $action, ?array $holder = null): ?string
    {
        switch ($action['type']) {
            case self::ACTION_FOUR_EYES_OFF:
                return self::setFourEyes($actor, false);
            case self::ACTION_REMOVE:
                $target = $action['target_id'] !== null ? Users::find((int) $action['target_id']) : null;
                return $target === null ? 'enterprise.error_request' : self::removeSuperadmin($actor, $target, $holder);
            case self::ACTION_DISABLE:
                if (!self::hasKey((int) $actor['id']) && self::keyHolders() > 0) {
                    return 'enterprise.error_no_key';
                }
                self::disable($actor);
                return null;
        }
        return 'enterprise.error_request';
    }

    /**
     * Carries out a protected action at once, confirmed with the company
     * recovery key instead of a second super admin (e.g. no one else is
     * there). Logged as such. A key in the form from before 1.3.0 is
     * converted on the way.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed>|null $target
     */
    public static function executeWithRecoveryKey(array $actor, string $type, ?array $target, string $recoveryKey, ?string $actorSecret = null): ?string
    {
        $companySecret = self::companySecretFromRecovery($recoveryKey);
        if ($companySecret === null) {
            return 'enterprise.error_recovery';
        }
        self::convertIfLegacy($companySecret, $recoveryKey, $actor);
        sodium_memzero($companySecret);
        $error = self::execute($actor, ['type' => $type, 'target_id' => $target['id'] ?? null],
            $actorSecret !== null ? ['user' => $actor, 'secret' => $actorSecret] : null);
        if ($error === null) {
            self::event('action_recovery_key', $actor, $target !== null ? self::label($target) : '');
        }
        return $error;
    }

    /** Super admins that hold a key (and can sign in). */
    public static function keyHolders(): int
    {
        return (int) Database::get()->value(
            "SELECT COUNT(*) FROM {enterprise_keys} k JOIN {users} u ON u.id = k.user_id WHERE u.role = 'superadmin' AND u.status = 'active'",
        );
    }

    /** @param array<string, mixed> $actor */
    public static function setFourEyes(array $actor, bool $on): ?string
    {
        if ($on && self::keyHolders() < 2) {
            return 'enterprise.error_four_eyes';
        }
        Settings::set('enterprise_four_eyes', $on ? '1' : '0');
        self::event($on ? 'four_eyes_on' : 'four_eyes_off', $actor);
        return null;
    }

    // ------------------------------------------------------------------
    // Opening a history

    /**
     * Asks to open a user's history. Without the four-eyes principle it is
     * approved at once. Returns the access id or an error key.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $target
     */
    public static function request(array $actor, array $target, string $reason): int|string
    {
        if (trim($reason) === '') {
            return 'enterprise.error_reason';
        }
        if (!self::hasEscrow((int) $target['id'])) {
            return 'enterprise.error_no_escrow';
        }
        $now = Users::now();
        $pending = self::fourEyes();
        return Database::get()->insert('enterprise_access', [
            'target_id'       => (int) $target['id'],
            'target_label'    => self::label($target),
            'requested_by'    => (int) $actor['id'],
            'requested_label' => self::label($actor),
            'reason'          => mb_substr(trim($reason), 0, 1000),
            'status'          => $pending ? self::PENDING : self::APPROVED,
            'decided_at'      => $pending ? null : $now,
            'created_at'      => $now,
        ]);
    }

    /**
     * Approves or rejects a pending request (four-eyes principle). Only a
     * super admin other than the requester may decide.
     *
     * @param array<string, mixed> $actor
     */
    public static function decide(array $actor, int $id, bool $approve): ?string
    {
        $row = self::access($id);
        if ($row === null || $row['status'] !== self::PENDING) {
            return 'enterprise.error_request';
        }
        if ((int) $row['requested_by'] === (int) $actor['id']) {
            return 'enterprise.error_own_request';
        }
        if ((int) $row['target_id'] === (int) $actor['id']) {
            return 'enterprise.error_own_history';
        }
        Database::get()->update('enterprise_access', [
            'status'        => $approve ? self::APPROVED : self::REJECTED,
            'decided_by'    => (int) $actor['id'],
            'decided_label' => self::label($actor),
            'decided_at'    => Users::now(),
        ], ['id' => $id]);
        return null;
    }

    public static function access(int $id): ?array
    {
        return Database::get()->one('SELECT * FROM {enterprise_access} WHERE id = ?', [$id]);
    }

    /**
     * Opens an approved access of the actor: returns the target user and
     * their private key, or an error key. The first opening starts the
     * time window and is reported to the user.
     *
     * @param array<string, mixed> $actor
     * @return array{user: array<string, mixed>, secret: string, access: array<string, mixed>, first: bool}|string
     */
    public static function open(array $actor, string $actorSecret, int $id): array|string
    {
        $row = self::access($id);
        if (!self::enabled() || $row === null || (int) $row['requested_by'] !== (int) $actor['id'] || $row['status'] !== self::APPROVED) {
            return 'enterprise.error_request';
        }
        $now = Users::now();
        if ($row['expires_at'] !== null && (string) $row['expires_at'] <= $now) {
            return 'enterprise.error_expired';
        }
        if (self::approvalExpired($row)) {
            return 'enterprise.error_approval_expired';
        }
        $target = $row['target_id'] !== null ? Users::find((int) $row['target_id']) : null;
        if ($target === null) {
            return 'enterprise.error_request';
        }
        $companySecret = self::companySecret($actor, $actorSecret);
        $escrow = Database::get()->value('SELECT secret_enc FROM {key_escrow} WHERE user_id = ?', [(int) $target['id']]);
        if ($companySecret === null || !is_string($escrow)) {
            return 'enterprise.error_no_key';
        }
        $secret = Crypto::open($escrow, $companySecret, self::publicKey());
        sodium_memzero($companySecret);
        if ($secret === null) {
            return 'enterprise.error_no_key';
        }
        $first = $row['opened_at'] === null;
        if ($first) {
            $row['opened_at'] = $now;
            $row['expires_at'] = gmdate('Y-m-d H:i:s', time() + self::ACCESS_MINUTES * 60);
            Database::get()->update('enterprise_access', [
                'opened_at'  => $row['opened_at'],
                'expires_at' => $row['expires_at'],
            ], ['id' => $id]);
        }
        return ['user' => $target, 'secret' => $secret, 'access' => $row, 'first' => $first];
    }

    /**
     * Display state of a log entry: pending, rejected, approved (not yet
     * opened), open (within the time window) or closed.
     *
     * @param array<string, mixed> $access
     */
    public static function state(array $access): string
    {
        if ($access['status'] === self::APPROVED && $access['opened_at'] !== null) {
            return (string) $access['expires_at'] > Users::now() ? 'open' : 'closed';
        }
        if (self::approvalExpired($access)) {
            return 'expired';
        }
        return (string) $access['status'];
    }

    /**
     * True for an approved access that was never opened within
     * APPROVAL_HOURS: an approval is meant for a concrete occasion.
     *
     * @param array<string, mixed> $access
     */
    public static function approvalExpired(array $access): bool
    {
        if ($access['status'] !== self::APPROVED || $access['opened_at'] !== null || $access['decided_at'] === null) {
            return false;
        }
        return strtotime((string) $access['decided_at'] . ' UTC') + self::APPROVAL_HOURS * 3600 <= time();
    }

    /** Marks that the user was told about an opening. */
    public static function markNotified(int $id): void
    {
        Database::get()->update('enterprise_access', ['notified' => 1], ['id' => $id]);
    }

    /** @return list<array<string, mixed>> every access, newest first */
    public static function accessLog(int $limit = 200): array
    {
        return Database::get()->all('SELECT * FROM {enterprise_access} ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    /** @return list<array<string, mixed>> accesses to one user's history */
    public static function accessFor(int $userId): array
    {
        return Database::get()->all('SELECT * FROM {enterprise_access} WHERE target_id = ? ORDER BY id DESC', [$userId]);
    }

    /** @return list<array<string, mixed>> */
    public static function events(int $limit = 100): array
    {
        return Database::get()->all('SELECT * FROM {enterprise_events} ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    // ------------------------------------------------------------------
    // Rescue of a history after a password reset without recovery key

    /**
     * Users whose old history waits for a rescue, with the number of entries.
     *
     * @return list<array<string, mixed>>
     */
    public static function rescues(): array
    {
        return Database::get()->all(
            "SELECT u.id, u.name, u.email, u.rescue_since, COUNT(b.id) AS entries
             FROM {users} u JOIN {history_batches} b ON b.user_id = u.id AND b.pending_rescue = 1
             WHERE u.rescue_escrow IS NOT NULL GROUP BY u.id, u.name, u.email, u.rescue_since ORDER BY u.rescue_since",
        );
    }

    /**
     * Re-seals the entries set aside for the user's current key. The old
     * private key is opened with the company key only in memory; nothing
     * is shown to the super admin. Returns the number of rescued entries
     * or an error key.
     *
     * @param array<string, mixed> $actor super admin
     */
    public static function rescue(array $actor, string $actorSecret, int $userId, string $reason): int|string
    {
        $reason = trim($reason);
        $user = Users::find($userId);
        if (!self::enabled() || $user === null || $user['rescue_escrow'] === null) {
            return 'enterprise.error_rescue';
        }
        if ((int) $user['id'] === (int) $actor['id']) {
            return 'enterprise.error_rescue_self';
        }
        if ($reason === '') {
            return 'enterprise.error_reason';
        }
        $companySecret = self::companySecret($actor, $actorSecret);
        if ($companySecret === null) {
            return 'enterprise.error_no_key';
        }
        $oldSecret = Crypto::open((string) $user['rescue_escrow'], $companySecret, self::publicKey());
        sodium_memzero($companySecret);
        if ($oldSecret === null) {
            return 'enterprise.error_no_key';
        }
        $oldPublic = base64_encode(sodium_crypto_box_publickey_from_secretkey($oldSecret));
        $newPublic = (string) $user['public_key'];
        $reseal = static function (?string $cipher) use ($oldSecret, $oldPublic, $newPublic): ?string {
            if ($cipher === null) {
                return null;
            }
            $plain = Crypto::open($cipher, $oldSecret, $oldPublic);
            if ($plain === null) {
                throw new \RuntimeException('Entry does not open with the old key.');
            }
            $sealed = Crypto::seal($plain, $newPublic);
            sodium_memzero($plain);
            return $sealed;
        };
        try {
            $count = Database::get()->transaction(function (Database $db) use ($user, $reseal): int {
                $batches = $db->all('SELECT id, label_enc FROM {history_batches} WHERE user_id = ? AND pending_rescue = 1', [(int) $user['id']]);
                foreach ($batches as $batch) {
                    foreach ($db->all('SELECT id, cipher, note_cipher FROM {history_items} WHERE batch_id = ?', [(int) $batch['id']]) as $item) {
                        $db->update('history_items', [
                            'cipher'      => $reseal((string) $item['cipher']),
                            'note_cipher' => $reseal($item['note_cipher']),
                        ], ['id' => (int) $item['id']]);
                    }
                    $db->update('history_batches', ['label_enc' => $reseal($batch['label_enc']), 'pending_rescue' => 0], ['id' => (int) $batch['id']]);
                }
                $db->update('users', ['rescue_escrow' => null, 'rescue_since' => null], ['id' => (int) $user['id']]);
                return count($batches);
            });
        } catch (\RuntimeException) {
            return 'enterprise.error_rescue_broken';
        } finally {
            sodium_memzero($oldSecret);
        }
        self::event('history_rescued', $actor, mb_substr(self::label($user) . ': ' . $count . ' – ' . $reason, 0, 300));
        AdminLog::add($actor, 'history_rescued', $user, $count . ' – ' . mb_substr($reason, 0, 200));
        return $count;
    }

    /** Deletes the entries set aside for a rescue (the user decides). */
    public static function discardRescue(int $userId): int
    {
        $db = Database::get();
        $n = $db->run('DELETE FROM {history_batches} WHERE user_id = ? AND pending_rescue = 1', [$userId])->rowCount();
        $db->update('users', ['rescue_escrow' => null, 'rescue_since' => null], ['id' => $userId]);
        return $n;
    }

    // ------------------------------------------------------------------

    /** @param array<string, mixed> $user */
    private static function grantKey(array $user, string $companySecret): void
    {
        $db = Database::get();
        $db->run('DELETE FROM {enterprise_keys} WHERE user_id = ?', [(int) $user['id']]);
        $db->insert('enterprise_keys', [
            'user_id'    => (int) $user['id'],
            'secret_enc' => Crypto::seal($companySecret, (string) $user['public_key']),
            'created_at' => Users::now(),
        ]);
        // Super admins always sign in with a second factor. The own setting
        // is kept to be restored when the role ends (not overwritten if the
        // user is already super admin, e.g. on recovery).
        $db->run(
            "UPDATE {users} SET twofa_before_super = twofa_enabled WHERE id = ? AND role <> 'superadmin'",
            [(int) $user['id']],
        );
        $db->update('users', ['role' => Users::ROLE_SUPERADMIN, 'twofa_enabled' => 1], ['id' => (int) $user['id']]);
    }

    /** Records an event from outside this class (e.g. a deleted super admin). */
    public static function logEvent(string $type, array $actor, string $detail = ''): void
    {
        self::event($type, $actor, $detail);
    }

    /** @param array<string, mixed> $actor */
    private static function event(string $type, array $actor, string $detail = ''): void
    {
        Database::get()->insert('enterprise_events', [
            'type'        => $type,
            'actor_id'    => (int) $actor['id'],
            'actor_label' => self::label($actor),
            'detail'      => mb_substr($detail, 0, 300),
            'created_at'  => Users::now(),
        ]);
    }
}
