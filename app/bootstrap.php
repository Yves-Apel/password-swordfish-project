<?php
/**
 * Password Swordfish Project
 *
 * Application bootstrap: constants, autoloading and error handling.
 * Included by public/index.php before anything else runs.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

/** Current application version (Semantic Versioning). */
const PSP_VERSION = '0.11.5';

/** Lowest PHP version the application supports. */
const PSP_MIN_PHP = '8.2.0';

define('PSP_ROOT', dirname(__DIR__));
define('PSP_APP', PSP_ROOT . '/app');
define('PSP_CONFIG_FILE', PSP_ROOT . '/config/config.php');
define('PSP_STORAGE', PSP_ROOT . '/storage');
define('PSP_LANG', PSP_ROOT . '/lang');
define('PSP_VIEWS', PSP_APP . '/views');
define('PSP_VENDOR', PSP_ROOT . '/vendor');

/*
 * Autoloader for the application (namespace Psp\) and the bundled
 * third-party libraries. No Composer is needed on the server.
 */
spl_autoload_register(static function (string $class): void {
    $map = [
        'Psp\\'                 => PSP_APP . '/src/',
        'PHPMailer\\PHPMailer\\' => PSP_VENDOR . '/phpmailer/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

/*
 * Errors are never shown to visitors in production; they are written to the
 * PHP error log of the server instead. Debug mode (config: app.debug) shows
 * them, which is only meant for local development.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');
