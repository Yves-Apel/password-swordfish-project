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

use Psp\Repository\AdminLog;
use Psp\Repository\AuditReport;
use Psp\Repository\Users;
use Psp\Request;
use Psp\Response;

/**
 * Audit report for admins: page to read and print, and the same content
 * as CSV. Every report that is created is recorded in the admin log.
 */
final class AuditController extends Controller
{
    public function index(): void
    {
        [$from, $to] = self::period();
        AdminLog::add($this->user(), 'audit_report', null, $from . ' – ' . $to);
        $report = AuditReport::build($from, $to, $this->user());
        $csv = AuditReport::csv($report);
        Response::noStore();
        $this->page('admin/audit', [
            'title'    => 'audit.title',
            'report'   => $report,
            'checksum' => AuditReport::checksum($csv),
        ]);
    }

    public function csv(): void
    {
        [$from, $to] = self::period();
        $at = Request::query('at');
        $now = Users::now();
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at) !== 1 || $at > $now) {
            $at = $now;
        }
        $report = AuditReport::build($from, $to, $this->user(), $at);
        $csv = AuditReport::csv($report);
        AdminLog::add($this->user(), 'audit_report_csv', null, $from . ' – ' . $to);
        Response::noStore();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="password-swordfish-project-audit-' . $from . '-' . $to . '.csv"');
        echo AuditReport::file($csv);
        exit;
    }

    /**
     * Period from the query (YYYY-MM-DD), default the last 90 days, at
     * most AuditReport::MAX_DAYS.
     *
     * @return array{0: string, 1: string}
     */
    private static function period(): array
    {
        $today = gmdate('Y-m-d');
        $valid = static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1
            && \DateTimeImmutable::createFromFormat('!Y-m-d', $d) !== false;
        $to = $valid(Request::query('to')) ? Request::query('to') : $today;
        $to = min($to, $today);
        $from = $valid(Request::query('from')) ? Request::query('from') : gmdate('Y-m-d', time() - 89 * 86400);
        if ($from > $to) {
            $from = $to;
        }
        $earliest = (new \DateTimeImmutable($to))->modify('-' . (AuditReport::MAX_DAYS - 1) . ' days')->format('Y-m-d');
        return [max($from, $earliest), $to];
    }
}
