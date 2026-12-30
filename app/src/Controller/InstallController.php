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
use Psp\MailConfig;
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
 * Only the owner of the server can complete it: the first visit writes a
 * random installation code to storage/install-code.txt, which has to be
 * copied into the form (read with FTP or the hoster's file manager). The
 * code is never part of an update package.
 */
final class InstallController
{
    /** Characters of the installation code (no 0/O, 1/I/L). */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Hosts where http:// is accepted for the address (local tests). */
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1'];

    public static function codeFile(): string
    {
        return PSP_STORAGE . '/install-code.txt';
    }

    /**
     * The installation code; created on the first call. Null when the
     * storage folder is not writable (the requirements check says so).
     */
    public static function installCode(): ?string
    {
        $file = self::codeFile();
        if (is_file($file)) {
            $code = strtoupper(trim((string) file_get_contents($file)));
            if (preg_match('/^[A-Z0-9]{4}(-[A-Z0-9]{4}){3}$/', $code)) {
                return $code;
            }
        }
        $groups = [];
        for ($g = 0; $g < 4; $g++) {
            $group = '';
            for ($i = 0; $i < 4; $i++) {
                $group .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $groups[] = $group;
        }
        $code = implode('-', $groups);
        if (@file_put_contents($file, $code . "\n", LOCK_EX) === false) {
            return null;
        }
        @chmod($file, 0640);
        return $code;
    }

    /** Compares the typed code (spaces, dashes and case do not matter). */
    public static function codeMatches(string $input): bool
    {
        $file = self::codeFile();
        if (!is_file($file)) {
            return false;
        }
        $clean = static fn (string $s): string => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
        $expected = $clean((string) file_get_contents($file));
        return strlen($expected) === 16 && hash_equals($expected, $clean($input));
    }

    public function form(): void
    {
        Response::noStore();
        self::installCode();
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
        // The code first: without it nothing else is checked, not even the
        // database connection (no probing of other servers by strangers).
        if (!self::codeMatches(Request::post('install_code'))) {
            self::installCode();
            $this->clearSecrets($v);
            $this->render(['values' => $v, 'errors' => [Lang::t('install.error_code')]], 403);
        }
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
            $this->clearSecrets($v);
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
            'mail' => MailConfig::section(['transport' => 'smtp'], [
                'host'       => $v['smtp_host'],
                'port'       => (int) $v['smtp_port'],
                'encryption' => $v['smtp_encryption'],
                'user'       => $v['smtp_user'],
                'pass'       => $v['smtp_pass'],
                'from'       => $v['smtp_from'],
            ], [
                'host'       => $v['imap_host'],
                'port'       => (int) $v['imap_port'],
                'encryption' => $v['imap_encryption'],
                'user'       => $v['imap_user'],
                'pass'       => $v['imap_pass'],
                'folder'     => $v['imap_folder'],
                'address'    => $v['imap_address'],
            ]),
        ];
        $config = Config::prepare($config);
        Config::set($config);
        Database::use($db);

        try {
            // 2. Database schema and settings.
            (new Migrator($db))->migrate();
            Settings::reset();
            Settings::set('default_lang', $v['default_lang']);
            // The mail servers go to config.php (MailConfig); only the
            // sender name is a setting of the web interface.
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
            $this->clearSecrets($v);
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
        $written = Config::write($config);
        $source = Config::render($config);
        @unlink(self::codeFile());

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

    /**
     * Address suggested in the form. The scheme of the current request is
     * not trusted: the installer may be opened over http://, or the host
     * may not tell PHP about HTTPS. Only local test hosts keep http://;
     * everything else is suggested with https://, as the form requires.
     */
    public static function suggestedUrl(string $base): string
    {
        $host = (string) parse_url($base, PHP_URL_HOST);
        if (in_array($host, self::LOCAL_HOSTS, true)) {
            return $base;
        }
        return (string) preg_replace('~^http://~i', 'https://', $base);
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'app_url'         => self::suggestedUrl(Url::base()),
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
            'imap_host'       => '',
            'imap_port'       => '993',
            'imap_encryption' => 'ssl',
            'imap_user'       => '',
            'imap_pass'       => '',
            'imap_folder'     => 'INBOX',
            'imap_address'    => '',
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
            } elseif (in_array($key, ['db_pass', 'admin_password', 'admin_password2', 'smtp_pass', 'imap_pass'], true)) {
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
        if ($v['imap_encryption'] === '') {
            $v['imap_encryption'] = 'ssl'; // the section is optional and may be sent empty
        }
        if ($v['imap_port'] === '') {
            $v['imap_port'] = $v['imap_encryption'] === 'tls' ? '143' : '993';
        }
        $v['imap_address'] = Users::normalizeEmail($v['imap_address']);
        $v['admin_email'] = Users::normalizeEmail($v['admin_email']);
        return $v;
    }

    /** @return list<string> error messages */
    private function validate(array $v): array
    {
        $errors = [];
        $scheme = parse_url($v['app_url'], PHP_URL_SCHEME);
        $host = (string) parse_url($v['app_url'], PHP_URL_HOST);
        $local = in_array($host, self::LOCAL_HOSTS, true);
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
        if (!ctype_digit((string) $v['db_port']) || !ctype_digit((string) $v['smtp_port']) || !ctype_digit((string) $v['imap_port'])) {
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
        if (!in_array($v['imap_encryption'], MailConfig::IMAP_ENCRYPTIONS, true)
            || ($v['imap_address'] !== '' && !Users::validEmail($v['imap_address']))) {
            $errors[] = Lang::t('install.error_imap');
        }
        return $errors;
    }

    /** @param array<string, mixed> $v */
    private function clearSecrets(array &$v): void
    {
        foreach (['db_pass', 'admin_password', 'admin_password2', 'smtp_pass', 'imap_pass'] as $key) {
            $v[$key] = '';
        }
    }

    private function render(array $vars, int $status = 200): never
    {
        View::page('install/form', $vars + [
            'codeFile'     => 'storage/' . basename(self::codeFile()),
            'requirements' => self::requirements(),
            'languages'    => Lang::names(),
            'wide'         => true,
        ], 'layout/public', $status);
    }
}
