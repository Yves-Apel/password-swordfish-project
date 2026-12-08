<?php
/**
 * Password Swordfish Project
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

namespace Psp\Repository;

use Psp\Config;
use Psp\Controller\AuthController;
use Psp\Database;
use Psp\Security\Limits;
use Psp\Settings;

/**
 * Audit report: evidence about this installation for audits, on demand.
 * It never contains passwords, history contents, notes or the names users
 * chose (those are encrypted anyway). Sections:
 *
 *  system     – version, encryption, where the data lives
 *  roles      – what each role may and may not do
 *  passwords  – rules for sign-in passwords and their change
 *  settings   – security settings
 *  users      – every account (access review)
 *  admin_log  – privileged actions in the period
 *  logins     – sign-in events in the period (counts and list)
 *  enterprise – accesses to histories and events (enterprise mode)
 *
 * The same rows feed the HTML page and the CSV file. The SHA-256 checksum
 * is taken over the CSV, so a printed report and the file can be matched,
 * and later changes to a kept file show.
 */
final class AuditReport
{
    /** Longest period of one report, in days. */
    public const MAX_DAYS = 400;

    /**
     * @param array<string, mixed> $creator
     * @return array<string, mixed>
     */
    public static function build(string $fromDate, string $toDate, array $creator, ?string $at = null): array
    {
        // $at: the moment the report shows. Logs are cut there, so the CSV
        // downloaded from a report page has the same content and checksum.
        $at ??= Users::now();
        $utc = new \DateTimeZone('UTC');
        $from = $fromDate . ' 00:00:00';
        $to = min(
            (new \DateTimeImmutable($toDate . ' 00:00:00', $utc))->modify('+1 day')->format('Y-m-d H:i:s'),
            (new \DateTimeImmutable($at, $utc))->modify('+1 second')->format('Y-m-d H:i:s'),
        );
        $db = Database::get();

        $users = $db->all(
            'SELECT u.*, c.name AS creator_name, c.email AS creator_email FROM {users} u
             LEFT JOIN {users} c ON c.id = u.created_by ORDER BY u.email',
        );
        $enterprise = Enterprise::enabled();

        return [
            'from'       => $fromDate,
            'to'         => $toDate,
            'created_at' => $at,
            'creator'    => Enterprise::label($creator),
            'system'     => [
                'version'         => PSP_VERSION,
                'php'             => PHP_VERSION,
                'database'        => (string) $db->value('SELECT VERSION()'),
                'libsodium'       => SODIUM_LIBRARY_VERSION,
                'address'         => (string) Config::get('app.url', ''),
                'external'        => 'none',
                'mail_transport'  => (string) Config::get('mail.transport', 'smtp'),
            ],
            'passwords'  => [
                'min_length'      => \Psp\Security\PasswordPolicy::minLength(),
                'required_classes' => implode(', ', \Psp\Security\PasswordPolicy::classes()),
                'block_common'    => \Psp\Security\PasswordPolicy::blocksCommon(),
                'require_2fa'     => Settings::bool('require_2fa'),
                'accounts_2fa'    => (int) $db->value("SELECT COUNT(*) FROM {users} WHERE status <> 'invited' AND (twofa_enabled = 1 OR role = 'superadmin')"),
                'accounts'        => (int) $db->value("SELECT COUNT(*) FROM {users} WHERE status <> 'invited'"),
                'login_limit_ip'  => AuthController::LIMIT_LOGIN_IP,
                'login_limit_email' => AuthController::LIMIT_LOGIN_EMAIL,
                'code_limit'      => AuthController::LIMIT_CODE,
                'must_change'     => (int) $db->value('SELECT COUNT(*) FROM {users} WHERE must_change_password = 1'),
            ],
            'settings'   => [
                'retention_days'   => Settings::int('retention_days'),
                'notes_enabled'    => Settings::bool('notes_enabled'),
                'public_generator' => Settings::bool('public_generator'),
                'mail_commands'    => Settings::bool('mail_commands'),
                'limits'           => array_map(static fn (string $k): int => Settings::int($k), array_combine(array_keys(Limits::DEFAULTS), array_keys(Limits::DEFAULTS))),
                'enterprise'       => $enterprise,
                'four_eyes'        => $enterprise && Enterprise::fourEyes(),
                'superadmins'      => $enterprise ? count(Enterprise::superadmins()) : 0,
                'company_key_changed_at' => $enterprise ? Settings::get('enterprise_key_rotated_at') : '',
                'company_key_pending'    => $enterprise ? Enterprise::rotationPending() : '',
                'company_recovery_key'   => $enterprise ? Enterprise::recoveryState() : '',
                'cron_last_run'    => Settings::get('cron_last_run'),
            ],
            'users'      => array_map(static fn (array $u): array => [
                'name'                => (string) $u['name'],
                'email'               => (string) $u['email'],
                'role'                => (string) $u['role'],
                'status'              => (string) $u['status'],
                'twofa'               => (int) $u['twofa_enabled'] === 1 || $u['role'] === Users::ROLE_SUPERADMIN,
                'created_at'          => (string) $u['created_at'],
                'created_by'          => $u['creator_email'] !== null ? Enterprise::label(['name' => $u['creator_name'], 'email' => $u['creator_email']]) : '',
                'last_login_at'       => (string) ($u['last_login_at'] ?? ''),
                'password_changed_at' => (string) ($u['password_changed_at'] ?? ''),
                'must_change'         => (int) $u['must_change_password'] === 1,
                'locked_at'           => (string) ($u['locked_at'] ?? ''),
            ], $users),
            'admin_log'  => AdminLog::between($from, $to, 5000),
            'login_counts' => LoginEvents::counts($from, $to),
            'logins'     => LoginEvents::between($from, $to, 2000),
            'enterprise_access' => $db->all(
                'SELECT * FROM {enterprise_access} WHERE created_at >= ? AND created_at < ? ORDER BY id DESC',
                [$from, $to],
            ),
            'enterprise_events' => $db->all(
                'SELECT * FROM {enterprise_events} WHERE created_at >= ? AND created_at < ? ORDER BY id DESC',
                [$from, $to],
            ),
        ];
    }

    /**
     * The report as CSV (UTF-8, semicolon, one table with a section
     * column). Columns: section; time; who; subject; value.
     *
     * @param array<string, mixed> $r result of build()
     */
    public static function csv(array $r): string
    {
        $rows = [['section', 'time_utc', 'who', 'subject', 'value']];
        $rows[] = ['report', $r['created_at'], $r['creator'], 'period', $r['from'] . ' – ' . $r['to']];
        foreach ($r['system'] as $k => $v) {
            $rows[] = ['system', '', '', $k, (string) $v];
        }
        foreach ($r['passwords'] as $k => $v) {
            $rows[] = ['passwords', '', '', $k, self::value($v)];
        }
        foreach ($r['settings'] as $k => $v) {
            $rows[] = ['settings', '', '', $k, self::value($v)];
        }
        foreach ($r['users'] as $u) {
            $rows[] = ['users', $u['created_at'], $u['created_by'], $u['email'], implode(' | ', [
                'name=' . $u['name'], 'role=' . $u['role'], 'status=' . $u['status'], '2fa=' . ($u['twofa'] ? 'yes' : 'no'),
                'last_login=' . $u['last_login_at'], 'password_changed=' . $u['password_changed_at'],
                'must_change=' . ($u['must_change'] ? 'yes' : 'no'), 'locked=' . $u['locked_at'],
            ])];
        }
        foreach ($r['admin_log'] as $e) {
            $rows[] = ['admin_log', $e['created_at'], $e['actor_label'], $e['action'], trim($e['target_label'] . ' ' . $e['detail'])];
        }
        foreach ($r['login_counts'] as $type => $n) {
            $rows[] = ['login_count', '', '', $type, (string) $n];
        }
        foreach ($r['logins'] as $e) {
            $who = $e['user_email'] !== null ? Enterprise::label(['name' => $e['user_name'], 'email' => $e['user_email']]) : '';
            $rows[] = ['login', $e['created_at'], $who, $e['type'], ''];
        }
        foreach ($r['enterprise_access'] as $a) {
            $rows[] = ['enterprise_access', $a['created_at'], $a['requested_label'], $a['target_label'],
                'status=' . $a['status'] . ' | reason=' . $a['reason'] . ' | decided_by=' . ($a['decided_label'] ?? '') . ' | opened=' . ($a['opened_at'] ?? '')];
        }
        foreach ($r['enterprise_events'] as $e) {
            $rows[] = ['enterprise_event', $e['created_at'], $e['actor_label'], $e['type'], $e['detail']];
        }
        $out = '';
        foreach ($rows as $row) {
            $out .= implode(';', array_map(static fn ($c): string => self::cell((string) $c), $row)) . "\r\n";
        }
        return $out;
    }

    /** SHA-256 of the CSV, in groups of eight for reading aloud. */
    public static function checksum(string $csv): string
    {
        return implode(' ', str_split(hash('sha256', $csv), 8));
    }

    /** The CSV file: content plus a last line with its checksum. */
    public static function file(string $csv): string
    {
        return "\u{FEFF}" . $csv . 'checksum;;;sha256;' . hash('sha256', $csv) . "\r\n";
    }

    private static function value(mixed $v): string
    {
        return match (true) {
            is_bool($v)  => $v ? 'yes' : 'no',
            is_array($v) => implode(', ', array_map(
                static fn ($k, $x): string => (is_int($k) ? '' : $k . '=') . self::value($x),
                array_keys($v),
                $v,
            )),
            default      => (string) $v,
        };
    }

    /** CSV cell: quoted when needed; formulas are neutralised for spreadsheets. */
    private static function cell(string $c): string
    {
        if ($c !== '' && str_contains('=+-@', $c[0]) && !preg_match('/^-?\d/', $c)) {
            $c = "'" . $c;
        }
        return preg_match('/[;"\r\n]/', $c) === 1 ? '"' . str_replace('"', '""', $c) . '"' : $c;
    }
}
