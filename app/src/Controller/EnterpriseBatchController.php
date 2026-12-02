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

use Psp\Auth;
use Psp\Database;
use Psp\Lang;
use Psp\Repository\AdminLog;
use Psp\Repository\Enterprise;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;
use Psp\Session;
use Psp\Settings;

/**
 * Enterprise mode only: invite many accounts from a CSV file, and require
 * a new password from everybody at once.
 *
 * The uploaded file is read once and deleted at the end of the request;
 * nothing of it is kept except the admin log entry (who invited how many).
 */
final class EnterpriseBatchController extends Controller
{
    /** Session key for the result of the last import (shown once). */
    public const RESULT = 'enterprise_import_result';

    public const MAX_BYTES = 500_000;
    public const MAX_ROWS = 200;

    private const BACK = '/admin/enterprise';

    /** GET /admin/enterprise/import-template: CSV to fill in. */
    public function template(): void
    {
        $this->requireEnterprise();
        $lang = Settings::get('default_lang');
        $rows = [
            ['email', 'name', 'role', 'language'],
            ['anna.example@example.com', 'Anna Example', 'user', $lang],
            ['ben.example@example.org', 'Ben Example', 'admin', $lang === 'de' ? 'en' : 'de'],
        ];
        Response::noStore();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="password-swordfish-project-invitations.csv"');
        $out = "\u{FEFF}";
        foreach ($rows as $row) {
            $out .= implode(';', $row) . "\r\n";
        }
        echo $out;
        exit;
    }

    /** POST /admin/enterprise/import: invites every valid row of the file. */
    public function import(): void
    {
        $me = $this->requireEnterprise();
        $file = $_FILES['csv'] ?? null;
        $tmp = is_array($file) ? (string) ($file['tmp_name'] ?? '') : '';
        $ok = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($tmp);
        $tooBig = $ok && (int) $file['size'] > self::MAX_BYTES;
        $content = $ok && !$tooBig ? (string) file_get_contents($tmp) : '';
        // The file is not kept: deleted before anything else happens.
        if ($tmp !== '' && is_file($tmp)) {
            @unlink($tmp);
        }
        if (!$ok) {
            $this->back(self::BACK . '#import', 'error', 'import.error_file');
        }
        if ($tooBig) {
            $this->back(self::BACK . '#import', 'error', 'import.error_size', ['max' => intdiv(self::MAX_BYTES, 1000)]);
        }
        $rows = self::parse($content);
        if ($rows === null) {
            $this->back(self::BACK . '#import', 'error', 'import.error_header');
        }
        if (count($rows) > self::MAX_ROWS) {
            $this->back(self::BACK . '#import', 'error', 'import.error_rows', ['max' => self::MAX_ROWS]);
        }

        @set_time_limit(300);
        $inviter = (string) ($me['name'] !== '' ? $me['name'] : $me['email']);
        $seen = [];
        $result = [];
        $invited = 0;
        foreach ($rows as $line => $row) {
            $email = Users::normalizeEmail($row['email']);
            $reason = match (true) {
                !Users::validEmail($email)              => 'import.skip_email',
                isset($seen[$email])                    => 'import.skip_duplicate',
                Users::findByEmail($email) !== null     => 'import.skip_exists',
                !in_array($row['role'], ['', Users::ROLE_USER, Users::ROLE_ADMIN], true) => 'import.skip_role',
                $row['language'] !== '' && !in_array($row['language'], Lang::available(), true) => 'import.skip_language',
                default                                 => null,
            };
            $seen[$email] = true;
            if ($reason !== null) {
                $result[] = ['line' => $line, 'email' => $email !== '' ? $email : $row['email'], 'status' => $reason];
                continue;
            }
            $role = $row['role'] === Users::ROLE_ADMIN ? Users::ROLE_ADMIN : Users::ROLE_USER;
            $lang = $row['language'] !== '' ? $row['language'] : Settings::get('default_lang');
            $id = Users::createInvited($email, mb_substr($row['name'], 0, 100), $role, $lang, Auth::id());
            $sent = AuthController::sendInviteMail(Users::find($id), $inviter);
            $invited++;
            $result[] = ['line' => $line, 'email' => $email, 'status' => $sent ? 'import.invited' : 'import.invited_no_mail'];
        }
        $skipped = count($rows) - $invited;
        AdminLog::add($me, 'users_imported', null, Lang::t('import.log', ['invited' => $invited, 'skipped' => $skipped], 'en'));
        Enterprise::logEvent('users_imported', $me, (string) $invited);
        Session::set(self::RESULT, ['invited' => $invited, 'skipped' => $skipped, 'rows' => $result]);
        $this->back(self::BACK . '#import', $invited > 0 ? 'success' : 'warning', 'import.done', ['invited' => $invited, 'skipped' => $skipped]);
    }

    /**
     * POST /admin/enterprise/password-change-all: every active account
     * except super admins must choose a new password at the next sign-in.
     * Super admins take care of their own passwords.
     */
    public function passwordChangeAll(): void
    {
        $me = $this->requireEnterprise();
        if (!Auth::isSuperadmin()) {
            ErrorController::show(403);
        }
        $count = Database::get()->run(
            "UPDATE {users} SET must_change_password = 1, updated_at = ? WHERE status = 'active' AND role <> 'superadmin' AND must_change_password = 0",
            [Users::now()],
        )->rowCount();
        AdminLog::add($me, 'password_change_all', null, (string) $count);
        Enterprise::logEvent('password_change_all', $me, (string) $count);
        $this->back(self::BACK . '#batch', 'success', 'batch.pw_done', ['count' => $count]);
    }

    /**
     * Rows of the CSV as [line => [email, name, role, language]], or null
     * when the header is missing. Semicolon, comma or tab; UTF-8 with or
     * without BOM; header names in English or German.
     *
     * @return array<int, array{email: string, name: string, role: string, language: string}>|null
     */
    public static function parse(string $csv): ?array
    {
        $csv = preg_replace('/^\x{FEFF}/u', '', $csv) ?? $csv;
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
        $first = (string) ($lines[0] ?? '');
        $delimiter = ';';
        foreach ([';', ',', "\t"] as $candidate) {
            if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                $delimiter = $candidate;
            }
        }
        $aliases = [
            'email' => ['email', 'e-mail', 'mail', 'e-mail-adresse', 'adresse'],
            'name' => ['name'],
            'role' => ['role', 'rolle'],
            'language' => ['language', 'lang', 'sprache'],
        ];
        $head = array_map(static fn ($h): string => mb_strtolower(trim((string) $h)), str_getcsv($first, $delimiter, '"', ''));
        $index = [];
        foreach ($aliases as $field => $names) {
            foreach ($head as $i => $h) {
                if (in_array($h, $names, true)) {
                    $index[$field] = $i;
                    break;
                }
            }
        }
        if (!isset($index['email'])) {
            return null;
        }
        $rows = [];
        foreach (array_slice($lines, 1, null, true) as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, $delimiter, '"', '');
            $get = static fn (string $f): string => isset($index[$f]) ? trim((string) ($cells[$index[$f]] ?? '')) : '';
            $rows[$n + 1] = [
                'email'    => $get('email'),
                'name'     => $get('name'),
                'role'     => mb_strtolower($get('role')) === 'administrator' ? 'admin' : mb_strtolower($get('role')),
                'language' => mb_strtolower($get('language')),
            ];
        }
        return $rows;
    }

    /** @return array<string, mixed> */
    private function requireEnterprise(): array
    {
        if (!Enterprise::enabled()) {
            ErrorController::show(403);
        }
        return $this->user();
    }
}
