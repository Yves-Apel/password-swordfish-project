<?php
/**
 * Password Swordfish Project – migration 014
 *
 * Since 1.2.0 the mail servers (SMTP and the IMAP mailbox for mail
 * commands) are set in config/config.php, no longer in the web interface
 * (see Psp\MailConfig). This moves the values of an older installation
 * from the settings table into config.php, if the file can be written.
 * Otherwise the old values stay in use (read only) and the settings page
 * shows the section to paste; it tries again on every visit.
 *
 * The settings table keeps the old values (no data is lost; an older
 * version still works after a downgrade). Nothing in the schema changes.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Database;
use Psp\MailConfig;
use Psp\Settings;

return static function (Database $db): void {
    Settings::reset();
    try {
        MailConfig::moveToConfig();
    } catch (\Throwable $e) {
        // Never block the update: the old values keep working.
        error_log('PSP migration 014: ' . $e->getMessage());
    }
};
