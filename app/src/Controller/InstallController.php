<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Controller;

use Psp\Config;
use Psp\Crypto;
use Psp\Database;
use Psp\Lang;
use Psp\Mailer;
use Psp\Migrator;
use Psp\Repository\BackupCodes;
use Psp\Repository\Enterprise;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Settings;
use Psp\Url;
use Psp\View;

/**
 * Browser-based installer. Runs only while config/config.php does not
 * exist; afterwards every request to /install goes to the login page.
 *
 * Run it right after uploading the files: until the installation is
 * finished, anyone who can reach the address could complete it.
 */
final class InstallController
{
    public function form(): void
    {
        Response::noStore();
        $this->render([
            'values' => $this->defaults(),
            'errors' => [],
        ]);
    }

    public function run(): void
    {
        Response::noStore();
        if (!Request::isSameOrigin()) {
            ErrorController::show(403);
        }
        $v = $this->input();
        $errors = $this->validate($v);
        if (self::requirements()['ok'] === false) {
            $errors[] = Lang::t('install.error_requirements');
        }

        $db = null;
        if ($errors === []) {
            try {
                $db = Database::connect($v['db_host'], (int) $v['db_port'], $v['db_name'], $v['db_user'], $v['db_pass'], $v['db_prefix']);
            } catch (\PDOException $e) {
                $errors[] = Lang::t('install.error_db', ['message' => $e->getMessage()]);
            }
        }
        if ($db !== null && $errors === [] && self::alreadyInstalled($db)) {
            $errors[] = Lang::t('install.error_exists');
        }
        if ($errors !== []) {
            $v['db_pass'] = '';
            $v['admin_password'] = $v['admin_password2'] = $v['smtp_pass'] = '';
            $this->render(['values' => $v, 'errors' => $errors], 422);
        }

        // 1. Configuration (kept in memory until the end).
        $config = [
            'db' => [
                'host'   => $v['db_host'],
                'port'   => (int) $v['db_port'],
                'name'   => $v['db_name'],
                'user'   => $v['db_user'],
                'pass'   => $v['db_pass'],
                'prefix' => $v['db_prefix'],
            ],
            'app' => [
                'url'         => $v['app_url'],
                'secret'      => Crypto::newMasterSecret(),
                'pretty_urls' => !str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/index.php'),
                'debug'       => false,
            ],
            'security' => [
                'disable_2fa' => false,
            ],
            'mail' => [
                'transport' => 'smtp',
            ],
        ];
        Config::set($config);
        Database::use($db);

        try {
            // 2. Database schema and settings.
            (new Migrator($db))->migrate();
            Settings::reset();
            Settings::set('default_lang', $v['default_lang']);
            Settings::set('smtp_host', $v['smtp_host']);
            Settings::set('smtp_port', $v['smtp_port']);
            Settings::set('smtp_encryption', $v['smtp_encryption']);
            Settings::set('smtp_user', $v['smtp_user']);
            Settings::setSecret('smtp_pass', $v['smtp_pass']);
            Settings::set('smtp_from', $v['smtp_from']);
            Settings::set('smtp_from_name', $v['smtp_from_name'] !== '' ? $v['smtp_from_name'] : 'Password Swordfish Project');
            $cronPassword = Crypto::token(18);
            CronController::setPassword($cronPassword);

            // 3. First administrator.
            $adminId = Users::createInvited($v['admin_email'], $v['admin_name'], Users::ROLE_ADMIN, $v['default_lang']);
            $recovery = Users::activate($adminId, $v['admin_password']);
            $codes = BackupCodes::regenerate($adminId);

            // Enterprise installation: decided now, while the installation
            // is empty (it cannot be switched on later once others joined).
            $companyRecovery = null;
            if ($v['enterprise']) {
                $admin = Users::find($adminId) ?? throw new \RuntimeException('Administrator not found.');
                $secret = Crypto::unwrapSecret($v['admin_password'], $admin) ?? throw new \RuntimeException('Key not available.');
                $companyRecovery = Enterprise::enable($admin, $secret);
                sodium_memzero($secret);
            }
        } catch (\Throwable $e) {
            error_log('PSP install error: ' . $e->getMessage());
            $v['db_pass'] = '';
            $v['admin_password'] = $v['admin_password2'] = $v['smtp_pass'] = '';
            $this->render(['values' => $v, 'errors' => [Lang::t('install.error_failed', ['message' => $e->getMessage()])]], 500);
        }

        // 4. Optional test mail.
        $mailResult = null;
        if ($v['send_test'] && Mailer::configured()) {
            $sent = Mailer::send($v['admin_email'], Lang::t('mail.test.subject'), [Lang::t('mail.test.body')]);
            $mailResult = $sent ? 'ok' : Mailer::$lastError;
        }

        // 5. Write the configuration file last, so that a failure above
        //    leaves the installer available.
        $source = Config::render($config);
        $written = @file_put_contents(PSP_CONFIG_FILE, $source, LOCK_EX) !== false;
        if ($written) {
            @chmod(PSP_CONFIG_FILE, 0640);
        }

        View::page('install/done', [
            'recovery'   => $recovery,
            'codes'      => $codes,
            'company'    => $companyRecovery,
            'cronUrl'    => Url::to('/cron', [], true),
            'cronPass'   => $cronPassword,
            'written'    => $written,
            'source'     => $written ? null : $source,
            'mailResult' => $mailResult,
            'loginUrl'   => Url::to('/login'),
            'wide'       => true,
        ], 'layout/public');
    }

    /**
     * Checks the server environment.
     *
     * @return array{ok: bool, checks: list<array{label: string, ok: bool, detail: string}>}
     */
    public static function requirements(): array
    {
        $checks = [];
        $add = static function (string $label, bool $ok, string $detail = '') use (&$checks): void {
            $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
        };
        $add('PHP ' . PSP_MIN_PHP . '+', version_compare(PHP_VERSION, PSP_MIN_PHP, '>='), PHP_VERSION);
        foreach (['sodium', 'pdo_mysql', 'mbstring', 'openssl'] as $ext) {
            $add('ext-' . $ext, extension_loaded($ext));
        }
        $add('Argon2id', defined('SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13'));
        $storageOk = is_dir(PSP_STORAGE) && is_writable(PSP_STORAGE);
        $add(Lang::t('install.req_storage'), $storageOk, 'storage/');
        $add(Lang::t('install.req_config'), is_writable(dirname(PSP_CONFIG_FILE)), Lang::t('install.req_config_hint'));

        $ok = true;
        foreach ($checks as $check) {
            // A read-only config folder is not fatal: the file can be uploaded by hand.
            if (!$check['ok'] && $check['label'] !== Lang::t('install.req_config')) {
                $ok = false;
            }
        }
        return ['ok' => $ok, 'checks' => $checks];
    }

    private static function alreadyInstalled(Database $db): bool
    {
        try {
            return (int) $db->value('SELECT COUNT(*) FROM {users}') > 0;
        } catch (\PDOException) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'app_url'         => Url::base(),
            'default_lang'    => Lang::current(),
            'db_host'         => 'localhost',
            'db_port'         => '3306',
            'db_name'         => '',
            'db_user'         => '',
            'db_pass'         => '',
            'db_prefix'       => 'psp_',
            'admin_name'      => '',
            'admin_email'     => '',
            'admin_password'  => '',
            'admin_password2' => '',
            'smtp_host'       => '',
            'smtp_port'       => '587',
            'smtp_encryption' => 'starttls',
            'smtp_user'       => '',
            'smtp_pass'       => '',
            'smtp_from'       => '',
            'smtp_from_name'  => 'Password Swordfish Project',
            'send_test'       => true,
            'enterprise'      => false, // mode of the installation, see Repository\Enterprise
        ];
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        $v = [];
        foreach ($this->defaults() as $key => $default) {
            if (is_bool($default)) {
                $v[$key] = Request::postBool($key);
            } elseif (in_array($key, ['db_pass', 'admin_password', 'admin_password2', 'smtp_pass'], true)) {
                $v[$key] = Request::postRaw($key);
            } else {
                $v[$key] = Request::post($key);
            }
        }
        $v['app_url'] = rtrim($v['app_url'], '/');
        if ($v['db_port'] === '') {
            $v['db_port'] = '3306';
        }
        if ($v['smtp_port'] === '') {
            $v['smtp_port'] = $v['smtp_encryption'] === 'ssl' ? '465' : '587';
        }
        $v['admin_email'] = Users::normalizeEmail($v['admin_email']);
        return $v;
    }

    /** @return list<string> error messages */
    private function validate(array $v): array
    {
        $errors = [];
        $scheme = parse_url($v['app_url'], PHP_URL_SCHEME);
        $host = (string) parse_url($v['app_url'], PHP_URL_HOST);
        $local = in_array($host, ['localhost', '127.0.0.1'], true);
        if (!filter_var($v['app_url'], FILTER_VALIDATE_URL) || ($scheme !== 'https' && !($local && $scheme === 'http'))) {
            $errors[] = Lang::t('install.error_url');
        }
        if (!in_array($v['default_lang'], Lang::available(), true)) {
            $errors[] = Lang::t('install.error_lang');
        }
        if ($v['db_name'] === '' || $v['db_user'] === '') {
            $errors[] = Lang::t('install.error_db_fields');
        }
        if (!preg_match('/^[a-z0-9_]{0,20}$/', $v['db_prefix'])) {
            $errors[] = Lang::t('install.error_prefix');
        }
        if (!ctype_digit((string) $v['db_port']) || !ctype_digit((string) $v['smtp_port'])) {
            $errors[] = Lang::t('install.error_port');
        }
        if (!Users::validEmail($v['admin_email'])) {
            $errors[] = Lang::t('install.error_email');
        }
        $pw = AuthController::passwordError($v['admin_password'], $v['admin_password2'], (string) $v['admin_email'], (string) ($v['admin_name'] ?? ''));
        if ($pw !== null) {
            $errors[] = Lang::t($pw, \Psp\Security\PasswordPolicy::params());
        }
        if (!in_array($v['smtp_encryption'], ['starttls', 'ssl', 'none'], true)) {
            $errors[] = Lang::t('install.error_smtp');
        }
        if ($v['smtp_from'] !== '' && !Users::validEmail($v['smtp_from'])) {
            $errors[] = Lang::t('install.error_from');
        }
        return $errors;
    }

    private function render(array $vars, int $status = 200): never
    {
        View::page('install/form', $vars + [
            'requirements' => self::requirements(),
            'languages'    => Lang::names(),
            'wide'         => true,
        ], 'layout/public', $status);
    }
}
