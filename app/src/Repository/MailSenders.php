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

/**
 * Addresses from which a user may send mail commands.
 *
 * An address belongs to exactly one user. It works only after the owner
 * confirmed it with the link sent to that address, so nobody can claim an
 * address they cannot read. The login address is added as confirmed on
 * activation (addLogin()), because the invitation link already proved it.
 *
 * Addresses are not stored readable (PSP stays as anonymous as possible,
 * also towards the operator): email_enc is sealed with the owner's public
 * key and only opens with the unlocked private key of the logged-in owner.
 * Incoming mails are matched by email_hash, a keyed hash of the address.
 * An unconfirmed address also has a copy encrypted with the confirmation
 * token (confirm_email_enc) for the public confirmation page.
 * The column `email` only holds addresses not yet converted (none after
 * migration 007).
 */
final class MailSenders
{
    /** Most addresses per user. */
    public const MAX_PER_USER = 10;

    /** Validity of the confirmation link in seconds. */
    public const CONFIRM_TTL = 86400;

    /** Reasons stored in last_rejected_reason. */
    public const REJECT_DKIM = 'dkim';

    /** Keyed hash of an address, used to match incoming mails. */
    public static function hash(string $email): string
    {
        return Crypto::hmac('mail_sender_email:' . Users::normalizeEmail($email));
    }

    /**
     * The user's addresses, readable (field `email`), sorted by address.
     * Needs the unlocked private key of the user.
     *
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public static function forUser(array $user, string $secret): array
    {
        $login = self::hash((string) $user['email']);
        $rows = array_map(
            static fn (array $row): array => [
                'email'    => self::address($row, $user, $secret),
                'is_login' => hash_equals($login, (string) $row['email_hash']),
            ] + $row,
            Database::get()->all('SELECT * FROM {mail_senders} WHERE user_id = ? ORDER BY id', [(int) $user['id']]),
        );
        usort($rows, static fn (array $a, array $b): int => strcmp($a['email'], $b['email']) ?: $a['id'] <=> $b['id']);
        return $rows;
    }

    public static function countFor(int $userId): int
    {
        return (int) Database::get()->value('SELECT COUNT(*) FROM {mail_senders} WHERE user_id = ?', [$userId]);
    }

    /** Raw entry (address still encrypted). */
    public static function find(int $userId, int $id): ?array
    {
        return Database::get()->one('SELECT * FROM {mail_senders} WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /**
     * The readable address of an entry for its owner; '?' when it cannot
     * be opened (e.g. after a recovery with a new key pair).
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $user
     */
    public static function address(array $row, array $user, string $secret): string
    {
        if (($row['email_enc'] ?? null) === null) {
            return (string) ($row['email'] ?? '?'); // not yet converted
        }
        return Crypto::open((string) $row['email_enc'], $secret, (string) $user['public_key']) ?? '?';
    }

    /** Confirmed entry for an address, or null. */
    public static function findConfirmed(string $email): ?array
    {
        return Database::get()->one(
            'SELECT * FROM {mail_senders} WHERE email_hash = ? AND confirmed_at IS NOT NULL',
            [self::hash($email)],
        );
    }

    /**
     * Adds an unconfirmed address. Returns [id, confirmation token] or an
     * error key: 'invalid', 'taken', 'limit', 'exists' (already confirmed).
     *
     * @param array<string, mixed> $user
     * @return array{0: int, 1: string}|string
     */
    public static function add(array $user, string $email): array|string
    {
        $userId = (int) $user['id'];
        $email = Users::normalizeEmail($email);
        if (!Users::validEmail($email)) {
            return 'invalid';
        }
        $db = Database::get();
        $hash = self::hash($email);
        $existing = $db->one('SELECT * FROM {mail_senders} WHERE email_hash = ?', [$hash]);
        if ($existing !== null) {
            $expired = $existing['confirmed_at'] === null
                && (string) $existing['confirm_expires'] < gmdate('Y-m-d H:i:s');
            if (!$expired && (int) $existing['user_id'] !== $userId) {
                return 'taken';
            }
            if (!$expired) {
                // Own address again: send a fresh link if still unconfirmed.
                if ($existing['confirmed_at'] !== null) {
                    return 'exists';
                }
                return [(int) $existing['id'], self::newConfirmToken((int) $existing['id'], $email)];
            }
            // An unconfirmed claim that ran out does not block the address.
            $db->run('DELETE FROM {mail_senders} WHERE id = ?', [(int) $existing['id']]);
        }
        if (self::countFor($userId) >= self::MAX_PER_USER) {
            return 'limit';
        }
        $id = $db->insert('mail_senders', [
            'user_id'    => $userId,
            'email'      => null,
            'email_hash' => $hash,
            'email_enc'  => Crypto::seal($email, (string) $user['public_key']),
            'dkim'       => 1,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return [$id, self::newConfirmToken($id, $email)];
    }

    /**
     * Adds the user's login address as a confirmed sender, without a
     * confirmation mail: the user already proved they can read it with the
     * invitation link (or, for the first admin, set it up in the installer).
     * Called on activation and by the button in the account.
     *
     * Another account's unconfirmed claim on the address is removed, since
     * only the owner of the address could ever confirm it. Returns the id or
     * an error key: 'invalid', 'taken' (confirmed by another account),
     * 'limit', 'exists' (already confirmed in the own list).
     *
     * @param array<string, mixed> $user with email and public_key
     */
    public static function addLogin(array $user): int|string
    {
        $userId = (int) $user['id'];
        $email = Users::normalizeEmail((string) $user['email']);
        if (!Users::validEmail($email) || (string) ($user['public_key'] ?? '') === '') {
            return 'invalid';
        }
        $db = Database::get();
        $hash = self::hash($email);
        $now = gmdate('Y-m-d H:i:s');
        $existing = $db->one('SELECT * FROM {mail_senders} WHERE email_hash = ?', [$hash]);
        if ($existing !== null) {
            if ((int) $existing['user_id'] === $userId) {
                if ($existing['confirmed_at'] !== null) {
                    return 'exists';
                }
                $db->update('mail_senders', [
                    'confirmed_at'      => $now,
                    'confirm_hash'      => null,
                    'confirm_expires'   => null,
                    'confirm_email_enc' => null,
                ], ['id' => (int) $existing['id']]);
                return (int) $existing['id'];
            }
            if ($existing['confirmed_at'] !== null) {
                return 'taken';
            }
            $db->run('DELETE FROM {mail_senders} WHERE id = ?', [(int) $existing['id']]);
        }
        if (self::countFor($userId) >= self::MAX_PER_USER) {
            return 'limit';
        }
        return $db->insert('mail_senders', [
            'user_id'      => $userId,
            'email'        => null,
            'email_hash'   => $hash,
            'email_enc'    => Crypto::seal($email, (string) $user['public_key']),
            'dkim'         => 1,
            'created_at'   => $now,
            'confirmed_at' => $now,
        ]);
    }

    /**
     * Creates a new confirmation token for an unconfirmed address. The
     * address is stored once more, encrypted with the token, so that the
     * confirmation page can show it.
     */
    public static function newConfirmToken(int $id, string $email): string
    {
        $token = Crypto::token(32);
        Database::get()->update('mail_senders', [
            'confirm_hash'      => Crypto::hmac('mail_sender:' . $token),
            'confirm_expires'   => gmdate('Y-m-d H:i:s', time() + self::CONFIRM_TTL),
            'confirm_email_enc' => Crypto::lockWithToken(Users::normalizeEmail($email), $token, 'mail_sender'),
        ], ['id' => $id]);
        return $token;
    }

    /** Unconfirmed entry for a valid confirmation token, with the owner's name. */
    public static function findByToken(string $token): ?array
    {
        if ($token === '' || strlen($token) > 100) {
            return null;
        }
        $row = Database::get()->one(
            'SELECT s.*, u.name AS user_name, u.email AS user_email, u.lang AS user_lang
             FROM {mail_senders} s JOIN {users} u ON u.id = s.user_id
             WHERE s.confirm_hash = ? AND s.confirm_expires > ? AND s.confirmed_at IS NULL',
            [Crypto::hmac('mail_sender:' . $token), gmdate('Y-m-d H:i:s')],
        );
        if ($row === null) {
            return null;
        }
        // Readable only with the token; '' for links created before 0.8.1.
        $row['email'] = $row['confirm_email_enc'] !== null
            ? (Crypto::unlockWithToken((string) $row['confirm_email_enc'], $token, 'mail_sender') ?? '')
            : (string) ($row['email'] ?? '');
        return $row;
    }

    /**
     * Confirms the address that belongs to the token. Whoever can read the
     * mail sent to the address may confirm it; no login is needed.
     */
    public static function confirm(string $token): ?array
    {
        $row = self::findByToken($token);
        if ($row === null) {
            return null;
        }
        Database::get()->update('mail_senders', [
            'confirmed_at'    => gmdate('Y-m-d H:i:s'),
            'confirm_hash'      => null,
            'confirm_expires'   => null,
            'confirm_email_enc' => null,
        ], ['id' => (int) $row['id']]);
        return $row;
    }

    public static function setDkim(int $userId, int $id, bool $on): bool
    {
        return Database::get()->run(
            'UPDATE {mail_senders} SET dkim = ? WHERE id = ? AND user_id = ?',
            [$on ? 1 : 0, $id, $userId],
        )->rowCount() > 0 || self::find($userId, $id) !== null;
    }

    public static function delete(int $userId, int $id): bool
    {
        return Database::get()->run('DELETE FROM {mail_senders} WHERE id = ? AND user_id = ?', [$id, $userId])->rowCount() > 0;
    }

    public static function touch(int $id): void
    {
        Database::get()->update('mail_senders', ['last_used_at' => gmdate('Y-m-d H:i:s')], ['id' => $id]);
    }

    public static function rejected(int $id, string $reason): void
    {
        Database::get()->update('mail_senders', [
            'last_rejected_at'     => gmdate('Y-m-d H:i:s'),
            'last_rejected_reason' => $reason,
        ], ['id' => $id]);
    }
}
