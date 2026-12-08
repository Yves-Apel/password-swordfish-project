<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp;

use Psp\Controller as C;

/**
 * Application kernel: prepares the request and dispatches it to a
 * controller method.
 */
final class App
{
    /**
     * Route table: [method, path pattern, handler, access].
     * Access: 'public', 'auth' (logged in) or 'admin'.
     * Path parameters are written as {id} (numeric) or {slug} (a-z, 0-9, -).
     */
    private const ROUTES = [
        ['GET',  '/',                              [C\GeneratorController::class, 'index'],        'auth'],

        ['GET',  '/login',                         [C\AuthController::class, 'loginForm'],         'public'],
        ['POST', '/login',                         [C\AuthController::class, 'login'],             'public'],
        ['GET',  '/login/code',                    [C\AuthController::class, 'codeForm'],          'public'],
        ['POST', '/login/code',                    [C\AuthController::class, 'code'],              'public'],
        ['POST', '/login/code/resend',             [C\AuthController::class, 'resendCode'],        'public'],
        ['POST', '/logout',                        [C\AuthController::class, 'logout'],            'public'],
        ['GET',  '/forgot',                        [C\AuthController::class, 'forgotForm'],        'public'],
        ['POST', '/forgot',                        [C\AuthController::class, 'forgot'],            'public'],
        ['GET',  '/reset',                         [C\AuthController::class, 'resetForm'],         'public'],
        ['POST', '/reset',                         [C\AuthController::class, 'reset'],             'public'],
        ['GET',  '/invite',                        [C\AuthController::class, 'inviteForm'],        'public'],
        ['POST', '/invite',                        [C\AuthController::class, 'invite'],            'public'],

        ['GET',  '/words',                         [C\WordsController::class, 'show'],             'public'],
        ['GET',  '/p/{slug}',                      [C\PageController::class, 'show'],              'public'],
        ['POST', '/p/{slug}/mail',                 [C\PageController::class, 'mail'],              'public'],
        ['GET',  '/brand/{slug}',                  [C\BrandingController::class, 'logo'],         'public'],
        ['GET',  '/manifest.webmanifest',          [C\BrandingController::class, 'manifest'],     'public'],
        ['GET',  '/about',                         [C\PageController::class, 'about'],             'public'],
        ['GET',  '/generate',                      [C\GeneratorController::class, 'publicIndex'],  'public'],
        ['GET',  '/g',                             [C\BookmarkPageController::class, 'show'],     'public'],
        ['POST', '/api/g',                         [C\BookmarkPageController::class, 'generate'], 'public'],

        ['GET',  '/bookmarks',                     [C\BookmarkController::class, 'index'],        'auth'],
        ['POST', '/bookmarks',                     [C\BookmarkController::class, 'create'],       'auth'],
        ['GET',  '/bookmarks/approve',             [C\BookmarkController::class, 'approveForm'],  'auth'],
        ['POST', '/bookmarks/approve',             [C\BookmarkController::class, 'approve'],      'auth'],
        ['GET',  '/bookmarks/{id}',                [C\BookmarkController::class, 'edit'],         'auth'],
        ['POST', '/bookmarks/{id}',                [C\BookmarkController::class, 'update'],       'auth'],
        ['POST', '/bookmarks/{id}/key',            [C\BookmarkController::class, 'newKey'],       'auth'],
        ['POST', '/bookmarks/{id}/link',           [C\BookmarkController::class, 'link'],         'auth'],
        ['POST', '/bookmarks/{id}/revoke',         [C\BookmarkController::class, 'revoke'],       'auth'],
        ['POST', '/bookmarks/{id}/delete',         [C\BookmarkController::class, 'delete'],       'auth'],
        ['POST', '/devices/{id}/revoke',           [C\BookmarkController::class, 'revokeDevice'], 'auth'],
        ['POST', '/devices/{id}/delete',           [C\BookmarkController::class, 'deleteDevice'], 'auth'],

        ['GET',  '/history',                       [C\HistoryController::class, 'index'],          'auth'],
        ['POST', '/api/history',                   [C\HistoryController::class, 'store'],          'auth'],
        ['GET',  '/api/history/item/{id}',         [C\HistoryController::class, 'reveal'],         'auth'],
        ['GET',  '/api/history/batch/{id}',        [C\HistoryController::class, 'revealBatch'],    'auth'],
        ['POST', '/history/item/{id}/used',        [C\HistoryController::class, 'used'],           'auth'],
        ['POST', '/history/item/{id}/note',        [C\HistoryController::class, 'note'],           'auth'],
        ['POST', '/history/batch/{id}/delete',     [C\HistoryController::class, 'delete'],         'auth'],
        ['POST', '/history/delete-selected',       [C\HistoryController::class, 'deleteSelected'], 'auth'],
        ['POST', '/history/delete-filtered',       [C\HistoryController::class, 'deleteFiltered'], 'auth'],
        ['POST', '/history/cleanup/used',          [C\HistoryController::class, 'cleanupUsed'],    'auth'],
        ['POST', '/history/cleanup/older',         [C\HistoryController::class, 'cleanupOlder'],   'auth'],
        ['POST', '/history/cleanup/all',           [C\HistoryController::class, 'cleanupAll'],     'auth'],
        ['POST', '/history/rescue/discard',        [C\HistoryController::class, 'discardRescue'],  'auth'],

        ['GET',  '/profiles',                      [C\ProfileController::class, 'index'],          'auth'],
        ['POST', '/profiles',                      [C\ProfileController::class, 'create'],         'auth'],
        ['GET',  '/profiles/{id}',                 [C\ProfileController::class, 'edit'],           'auth'],
        ['POST', '/profiles/{id}',                 [C\ProfileController::class, 'update'],         'auth'],
        ['POST', '/profiles/{id}/default',         [C\ProfileController::class, 'makeDefault'],    'auth'],
        ['POST', '/profiles/{id}/share',           [C\ProfileController::class, 'share'],          'admin'],
        ['POST', '/profiles/{id}/unshare',         [C\ProfileController::class, 'unshare'],        'admin'],
        ['POST', '/profiles/{id}/copy',            [C\ProfileController::class, 'copy'],           'auth'],
        ['POST', '/profiles/{id}/delete',          [C\ProfileController::class, 'delete'],         'auth'],

        ['GET',  '/account',                       [C\AccountController::class, 'index'],          'auth'],
        ['POST', '/account',                       [C\AccountController::class, 'update'],         'auth'],
        ['POST', '/account/password',              [C\AccountController::class, 'password'],       'auth'],
        ['GET',  '/account/password-change',       [C\AccountController::class, 'passwordChange'], 'auth'],
        ['POST', '/account/2fa',                   [C\AccountController::class, 'twofa'],          'auth'],
        ['POST', '/account/backup-codes',          [C\AccountController::class, 'backupCodes'],    'auth'],
        ['POST', '/account/recovery',              [C\AccountController::class, 'recovery'],       'auth'],
        ['POST', '/account/recovery/check',        [C\AccountController::class, 'recoveryCheck'],  'auth'],
        ['POST', '/account/sessions',              [C\AccountController::class, 'sessions'],       'auth'],
        ['GET',  '/account/export',                [C\AccountController::class, 'export'],         'auth'],
        ['POST', '/account/delete',                [C\AccountController::class, 'deleteSelf'],     'auth'],
        ['POST', '/account/mail-senders',          [C\MailSenderController::class, 'add'],          'auth'],
        ['POST', '/account/mail-senders/login',    [C\MailSenderController::class, 'addLogin'],     'auth'],
        ['POST', '/account/mail-senders/{id}/resend', [C\MailSenderController::class, 'resend'],    'auth'],
        ['POST', '/account/mail-senders/{id}/dkim', [C\MailSenderController::class, 'dkim'],        'auth'],
        ['POST', '/account/mail-senders/{id}/delete', [C\MailSenderController::class, 'delete'],    'auth'],
        ['GET',  '/mail-sender/confirm',           [C\MailSenderController::class, 'confirmForm'],  'public'],
        ['POST', '/mail-sender/confirm',           [C\MailSenderController::class, 'confirm'],      'public'],
        ['POST', '/mail-sender/confirm/check',     [C\MailSenderController::class, 'check'],        'public'],

        ['GET',  '/admin/users',                   [C\AdminUserController::class, 'index'],        'admin'],
        ['GET',  '/admin/audit',                   [C\AuditController::class, 'index'],          'admin'],
        ['GET',  '/admin/audit/csv',               [C\AuditController::class, 'csv'],            'admin'],
        ['POST', '/admin/users',                   [C\AdminUserController::class, 'invite'],       'admin'],
        ['POST', '/admin/users/{id}/role',         [C\AdminUserController::class, 'role'],         'admin'],
        ['POST', '/admin/users/{id}/reset',        [C\AdminUserController::class, 'reset'],        'admin'],
        ['POST', '/admin/users/{id}/lock',         [C\AdminUserController::class, 'lock'],            'admin'],
        ['POST', '/admin/users/{id}/unlock',       [C\AdminUserController::class, 'unlock'],          'admin'],
        ['POST', '/admin/users/{id}/password-change', [C\AdminUserController::class, 'requirePasswordChange'], 'admin'],
        ['POST', '/admin/users/{id}/invite',       [C\AdminUserController::class, 'resendInvite'], 'admin'],
        ['GET',  '/admin/users/{id}/delete',       [C\AdminUserController::class, 'confirmDelete'], 'admin'],
        ['POST', '/admin/users/{id}/delete',       [C\AdminUserController::class, 'delete'],       'admin'],

        ['POST', '/account/enterprise-notify',     [C\EnterpriseController::class, 'notify'],        'auth'],
        ['GET',  '/admin/enterprise',              [C\EnterpriseController::class, 'index'],         'admin'],
        ['POST', '/admin/enterprise/enable',       [C\EnterpriseController::class, 'enable'],        'admin'],
        ['POST', '/admin/enterprise/disable',      [C\EnterpriseController::class, 'disable'],       'admin'],
        ['POST', '/admin/enterprise/recover',      [C\EnterpriseController::class, 'recover'],       'admin'],
        ['POST', '/admin/enterprise/rotate',       [C\EnterpriseController::class, 'rotate'],        'admin'],
        ['POST', '/admin/enterprise/recovery-key', [C\EnterpriseController::class, 'newRecoveryKey'], 'admin'],
        ['POST', '/admin/enterprise/recovery-convert', [C\EnterpriseController::class, 'convertRecovery'], 'admin'],
        ['POST', '/admin/enterprise/superadmins',  [C\EnterpriseController::class, 'addSuperadmin'], 'admin'],
        ['POST', '/admin/enterprise/superadmins/{id}/remove', [C\EnterpriseController::class, 'removeSuperadmin'], 'admin'],
        ['POST', '/admin/enterprise/four-eyes',    [C\EnterpriseController::class, 'fourEyes'],      'admin'],
        ['POST', '/admin/enterprise/access',       [C\EnterpriseController::class, 'request'],       'admin'],
        ['GET',  '/admin/enterprise/access/{id}',  [C\EnterpriseController::class, 'view'],          'admin'],
        ['GET',  '/admin/enterprise/import-template', [C\EnterpriseBatchController::class, 'template'], 'admin'],
        ['POST', '/admin/enterprise/import',       [C\EnterpriseBatchController::class, 'import'],  'admin'],
        ['POST', '/admin/enterprise/password-change-all', [C\EnterpriseBatchController::class, 'passwordChangeAll'], 'admin'],
        ['POST', '/admin/enterprise/rescue/{id}',  [C\EnterpriseController::class, 'rescue'],        'admin'],
        ['POST', '/admin/enterprise/access/{id}/approve', [C\EnterpriseController::class, 'approve'], 'admin'],
        ['POST', '/admin/enterprise/access/{id}/reject',  [C\EnterpriseController::class, 'reject'],  'admin'],
        ['POST', '/admin/enterprise/actions/{id}/approve', [C\EnterpriseController::class, 'approveAction'], 'admin'],
        ['POST', '/admin/enterprise/actions/{id}/reject',  [C\EnterpriseController::class, 'rejectAction'],  'admin'],
        ['GET',  '/admin/settings',                [C\AdminSettingsController::class, 'index'],    'admin'],
        ['POST', '/admin/settings',                [C\AdminSettingsController::class, 'save'],     'admin'],
        ['POST', '/admin/settings/mail',           [C\AdminSettingsController::class, 'mail'],     'admin'],
        ['POST', '/admin/settings/password-policy', [C\AdminSettingsController::class, 'passwordPolicy'], 'admin'],
        ['POST', '/admin/settings/limits',         [C\AdminSettingsController::class, 'limits'],   'admin'],
        ['POST', '/admin/settings/mail/test',      [C\AdminSettingsController::class, 'testMail'], 'admin'],
        ['POST', '/admin/settings/cron',           [C\AdminSettingsController::class, 'cron'],     'admin'],
        ['GET',  '/admin/pages',                   [C\AdminPageController::class, 'index'],        'admin'],
        ['POST', '/admin/pages',                   [C\AdminPageController::class, 'create'],       'admin'],
        ['POST', '/admin/pages/language',          [C\AdminPageController::class, 'language'],     'admin'],
        ['GET',  '/admin/pages/{id}',              [C\AdminPageController::class, 'edit'],         'admin'],
        ['POST', '/admin/pages/{id}',              [C\AdminPageController::class, 'update'],       'admin'],
        ['POST', '/admin/pages/{id}/template',     [C\AdminPageController::class, 'template'],     'admin'],
        ['POST', '/admin/pages/{id}/delete',       [C\AdminPageController::class, 'delete'],       'admin'],
        ['POST', '/admin/settings/public',         [C\AdminSettingsController::class, 'publicSettings'], 'admin'],
        ['POST', '/admin/settings/mailbox',        [C\AdminSettingsController::class, 'mailbox'],  'admin'],
        ['POST', '/admin/settings/mailbox/test',   [C\AdminSettingsController::class, 'mailboxTest'], 'admin'],
        ['POST', '/admin/settings/branding',       [C\BrandingController::class, 'save'],         'admin'],
        ['POST', '/admin/settings/branding/reset', [C\BrandingController::class, 'reset'],        'admin'],
        ['POST', '/admin/settings/app',            [C\BrandingController::class, 'saveApp'],      'admin'],
        ['POST', '/admin/settings/cron-credentials', [C\AdminSettingsController::class, 'cronCredentials'], 'admin'],

        ['GET',  '/cron',                          [C\CronController::class, 'run'],               'cron'],
        ['POST', '/cron',                          [C\CronController::class, 'run'],               'cron'],
    ];

    public static function run(): void
    {
        Response::securityHeaders();
        try {
            if (!Config::exists()) {
                self::runInstaller();
                return;
            }
            Config::load();
            if (Config::get('app.debug', false) === true) {
                ini_set('display_errors', '1');
            }

            $migrator = new Migrator(Database::get());
            if ($migrator->pending()) {
                $migrator->migrate();
            }

            Session::resume();
            $user = Auth::user();
            Lang::set($user !== null ? (string) $user['lang'] : Lang::detect(Settings::get('default_lang')));
            // Logged in, the language switch of public pages (About, imprint …)
            // still works for that page; the account language stays.
            $explicit = Request::query('lang');
            if ($user !== null && Request::method() === 'GET' && in_array($explicit, Lang::available(), true)) {
                Lang::set($explicit);
            }

            self::dispatch(Request::method(), Request::path());
        } catch (\Throwable $e) {
            error_log('PSP error: ' . Mailer::scrub($e->getMessage()) . ' in ' . $e->getFile() . ':' . $e->getLine());
            if (Config::get('app.debug', false) === true) {
                throw $e;
            }
            C\ErrorController::show(500);
        }
    }

    private static function runInstaller(): void
    {
        Lang::set(Lang::detect('en'));
        $path = Request::path();
        if ($path !== '/install') {
            Response::redirect('/install');
        }
        $controller = new C\InstallController();
        Request::isPost() ? $controller->run() : $controller->form();
    }

    private static function dispatch(string $method, string $path): void
    {
        $allowed = false;
        foreach (self::ROUTES as [$routeMethod, $pattern, $handler, $access]) {
            // {slug}: lower-case letters, digits and hyphens; any other {name}: a number.
            $regex = '#^' . preg_replace_callback(
                '#\{([a-z]+)\}#',
                static fn (array $m): string => $m[1] === 'slug' ? '([a-z0-9-]{1,60})' : '(\d+)',
                $pattern,
            ) . '$#';
            if (!preg_match($regex, $path, $matches)) {
                continue;
            }
            $allowed = true;
            if ($routeMethod !== $method) {
                continue;
            }
            self::guard($method, $access);
            preg_match_all('#\{([a-z]+)\}#', $pattern, $names);
            $args = [];
            foreach (array_slice($matches, 1) as $n => $value) {
                $args[] = ($names[1][$n] ?? '') === 'slug' ? $value : (int) $value;
            }
            [$class, $action] = $handler;
            (new $class())->$action(...$args);
            return;
        }
        if ($path === '/install') {
            Response::redirect('/login');
        }
        C\ErrorController::show($allowed ? 405 : 404);
    }

    /** Access control and request-forgery checks before a handler runs. */
    private static function guard(string $method, string $access): void
    {
        if ($method === 'POST' && $access !== 'cron' && !Request::isSameOrigin()) {
            C\ErrorController::show(403);
        }
        if ($access === 'auth' || $access === 'admin') {
            if (Auth::user() === null) {
                if (str_starts_with(Request::path(), '/api/')) {
                    Response::json(['error' => 'login_required'], 401);
                }
                // Come back to the requested page after login.
                $next = $method === 'GET' ? Url::safeNext(Request::path()) : null;
                Response::redirect('/login', $next !== null && $next !== '/' ? ['next' => $next] : []);
            }
            // A password change requested by an admin comes first: only that
            // page, the change itself and signing out are open until then.
            if ((int) (Auth::user()['must_change_password'] ?? 0) === 1
                && !in_array(Request::path(), ['/account/password-change', '/account/password', '/logout'], true)
            ) {
                if (str_starts_with(Request::path(), '/api/')) {
                    Response::json(['error' => 'password_change_required'], 403);
                }
                Response::redirect('/account/password-change');
            }
            if ($access === 'admin' && !Auth::isAdmin()) {
                C\ErrorController::show(403);
            }
            if ($access === 'admin' && $method === 'POST') {
                Repository\AdminLog::watchSettings(Auth::user());
            }
            if ($method === 'POST' && !Csrf::valid()) {
                C\ErrorController::show(419);
            }
        }
    }
}
