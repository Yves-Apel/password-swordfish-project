<?php
/**
 * Password Swordfish Project – migration 007
 *
 * Mail command addresses are no longer stored readable. Like the password
 * history they are sealed with the owner's public key (email_enc), so
 * nobody who looks into the database – not even with the server key from
 * config.php – can read them. Incoming mails are matched with a keyed hash
 * of the address (email_hash). While an address is unconfirmed, a second
 * copy is encrypted with the confirmation token (confirm_email_enc) so the
 * public confirmation page can show it.
 *
 * Exception to "additive only" (see CLAUDE.md, rule 7): the readable column
 * `email` is emptied after the encrypted copy was written. No data is lost
 * (the owner still sees the address in the account). Older versions keep
 * running, but cannot answer mail commands from converted addresses.
 *
 * Safe to run again if interrupted.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Crypto;
use Psp\Database;
use Psp\Repository\MailSenders;

return static function (Database $db): void {
    $db->run('ALTER TABLE {mail_senders} ADD COLUMN IF NOT EXISTS `email_hash` CHAR(64) NULL AFTER `email`');
    $db->run('ALTER TABLE {mail_senders} ADD COLUMN IF NOT EXISTS `email_enc` TEXT NULL AFTER `email_hash`');
    $db->run('ALTER TABLE {mail_senders} ADD COLUMN IF NOT EXISTS `confirm_email_enc` TEXT NULL AFTER `confirm_expires`');
    $db->run('ALTER TABLE {mail_senders} MODIFY `email` VARCHAR(254) NULL');
    $db->run('ALTER TABLE {mail_senders} ADD UNIQUE INDEX IF NOT EXISTS `uniq_email_hash` (`email_hash`)');

    $rows = $db->all(
        'SELECT s.id, s.email, u.public_key FROM {mail_senders} s JOIN {users} u ON u.id = s.user_id
         WHERE s.email IS NOT NULL',
    );
    foreach ($rows as $row) {
        $email = (string) $row['email'];
        if ((string) $row['public_key'] === '') {
            // Cannot happen (only users with keys add addresses); keep it usable.
            $db->update('mail_senders', ['email_hash' => MailSenders::hash($email)], ['id' => (int) $row['id']]);
            continue;
        }
        $db->update('mail_senders', [
            'email_hash' => MailSenders::hash($email),
            'email_enc'  => Crypto::seal($email, (string) $row['public_key']),
            'email'      => null,
        ], ['id' => (int) $row['id']]);
    }
};
