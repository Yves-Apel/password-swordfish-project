<?php
/**
 * Password Swordfish Project – example configuration.
 *
 * You normally do not need this file: the installer creates
 * config/config.php for you. Use it only if the installer cannot write to
 * the config/ folder and you want to create the file by hand.
 *
 * Keep config/config.php private. Never upload it to a public repository.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

return [
    'db' => [
        'host'   => 'localhost',
        'port'   => 3306,
        'name'   => 'database_name',
        'user'   => 'database_user',
        'pass'   => 'database_password',
        'prefix' => 'psp_',
    ],
    'app' => [
        // Address of the installation, without trailing slash.
        'url'         => 'https://pw.example.com',
        // 32 random bytes, base64-encoded. Generate one with:
        //   php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
        // Changing it later makes encrypted settings unreadable.
        'secret'      => '',
        // false if the server does not support URL rewriting
        // (links then look like /index.php/history).
        'pretty_urls' => true,
        // Shows PHP errors in the browser. Local development only.
        'debug'       => false,
    ],
    'security' => [
        // Emergency switch: true lets everybody log in without the e-mail
        // code (e.g. when mail delivery fails). Set back to false afterwards.
        'disable_2fa' => false,
    ],
    'mail' => [
        // 'smtp' in production. 'log' writes mails to storage/logs/mail.log
        // instead of sending them (local development only).
        'transport' => 'smtp',
    ],
];
