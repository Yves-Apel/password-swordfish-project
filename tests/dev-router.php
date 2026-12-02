<?php
/**
 * Password Swordfish Project
 *
 * Router for PHP's built-in web server, for local development only:
 *   php -S 127.0.0.1:8080 -t public tests/dev-router.php
 * Static files in public/ are served directly; everything else goes to
 * public/index.php, like the .htaccess rules do on Apache.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$file = dirname(__DIR__) . '/public' . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/public/index.php';
