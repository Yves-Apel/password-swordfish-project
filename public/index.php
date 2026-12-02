<?php
/**
 * Password Swordfish Project
 *
 * Front controller: every request that is not a static file ends up here.
 * The web server's document root must point to this folder (public/).
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

\Psp\App::run();
