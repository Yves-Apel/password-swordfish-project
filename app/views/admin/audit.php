<?php
/**
 * Password Swordfish Project
 *
 * Audit report: who has access with which rights, how passwords are
 * handled, what administrators did and how sign-ins went in a period.
 * Printable; the same content is available as CSV.
 *
 * @var array<string, mixed> $report  result of AuditReport::build()
 * @var string $checksum
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

use Psp\Branding;
use Psp\Lang;
use Psp\View;

$r = $report;
$yesNo = static fn (bool $v): string => View::t($v ? 'audit.yes' : 'audit.no');
$limit = static fn (array $l): string => View::t('audit.limit_value', ['max' => $l[0], 'minutes' => intdiv($l[1], 60)]);
$range = ['from' => $r['from'], 'to' => $r['to']];
$action = static function (string $a): string {
    $key = 'audit.action_' . $a;
    $text = Lang::t($key);
    return $text === $key ? $a : $text;
};
?>
<div class="page-head">
    <h1><?= View::t('audit.title') ?></h1>
</div>

<div class="card no-print">
    <p class="small"><?= View::t('audit.intro') ?></p>
    <form method="get" action="<?= View::url('/admin/audit') ?>" class="row audit-period">
        <div class="field"><label for="a-from"><?= View::t('audit.from') ?></label>
            <input type="date" id="a-from" name="from" value="<?= View::e($r['from']) ?>" required></div>
        <div class="field"><label for="a-to"><?= View::t('audit.to') ?></label>
            <input type="date" id="a-to" name="to" value="<?= View::e($r['to']) ?>" required></div>
        <button type="submit" class="btn btn-outline"><?= View::icon('refresh') ?><?= View::t('audit.show') ?></button>
    </form>
    <div class="row">
        <button type="button" class="btn btn-outline" data-print><?= View::icon('print') ?><?= View::t('audit.print') ?></button>
        <a class="btn btn-outline" href="<?= View::url('/admin/audit/csv', $range + ['at' => $r['created_at']]) ?>"><?= View::icon('download') ?><?= View::t('audit.csv') ?></a>
    </div>
</div>

<div class="card" id="report">
    <div class="card-title"><?= View::icon('fact_check') ?><h2><?= View::t('audit.report_title', ['name' => Branding::name()]) ?></h2></div>
    <dl class="audit-facts">
        <dt><?= View::t('audit.period') ?></dt><dd><?= View::e($r['from'] . ' – ' . $r['to']) ?> (UTC)</dd>
        <dt><?= View::t('audit.created') ?></dt><dd><?= View::date($r['created_at']) ?> · <?= View::e($r['creator']) ?></dd>
        <dt><?= View::t('audit.checksum') ?></dt><dd><code><?= View::e($checksum) ?></code></dd>
    </dl>
    <p class="small muted"><?= View::t('audit.checksum_hint') ?></p>
    <p class="small muted"><?= View::t('audit.never_contains') ?></p>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('info') ?><h2><?= View::t('audit.system_title') ?></h2></div>
    <dl class="audit-facts">
        <dt><?= View::t('audit.version') ?></dt><dd><?= View::e($r['system']['version']) ?></dd>
        <dt><?= View::t('audit.address') ?></dt><dd><?= View::e($r['system']['address']) ?></dd>
        <dt><?= View::t('audit.software') ?></dt><dd>PHP <?= View::e($r['system']['php']) ?> · <?= View::e($r['system']['database']) ?> · libsodium <?= View::e($r['system']['libsodium']) ?></dd>
        <dt><?= View::t('audit.encryption') ?></dt><dd><?= View::t('audit.encryption_text') ?></dd>
        <dt><?= View::t('audit.external') ?></dt><dd><?= View::t('audit.external_text') ?></dd>
        <dt><?= View::t('audit.cron') ?></dt><dd><?= View::date($r['settings']['cron_last_run']) ?></dd>
    </dl>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('group') ?><h2><?= View::t('audit.roles_title') ?></h2></div>
    <p class="small"><?= View::t('audit.roles_intro') ?></p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th><?= View::t('admin.users.col_role') ?></th><th><?= View::t('audit.may') ?></th><th><?= View::t('audit.may_not') ?></th></tr></thead>
        <tbody>
            <tr><td><?= View::t('role.user') ?></td><td><?= View::t('audit.role_user_may') ?></td><td><?= View::t('audit.role_user_not') ?></td></tr>
            <tr><td><?= View::t('role.admin') ?></td><td><?= View::t('audit.role_admin_may') ?></td><td><?= View::t('audit.role_admin_not') ?></td></tr>
            <?php if ($r['settings']['enterprise']): ?>
            <tr><td><?= View::t('role.superadmin') ?></td><td><?= View::t('audit.role_super_may') ?></td><td><?= View::t('audit.role_super_not') ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('person') ?><h2><?= View::t('audit.users_title') ?></h2></div>
    <p class="small"><?= View::t('audit.users_intro', ['count' => count($r['users'])]) ?></p>
    <div class="table-wrap"><table class="table audit-table">
        <thead><tr>
            <th><?= View::t('admin.users.col_user') ?></th>
            <th><?= View::t('admin.users.col_role') ?></th>
            <th><?= View::t('admin.users.col_status') ?></th>
            <th><?= View::t('audit.col_2fa') ?></th>
            <th><?= View::t('audit.col_created') ?></th>
            <th><?= View::t('admin.users.col_last_login') ?></th>
            <th><?= View::t('audit.col_password') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($r['users'] as $u): ?>
            <tr>
                <td><?= View::e($u['name']) ?><div class="small muted"><?= View::e($u['email']) ?></div></td>
                <td><?= View::t('role.' . $u['role']) ?></td>
                <td><?= View::t('status.' . $u['status']) ?><?php if ($u['locked_at'] !== ''): ?><div class="small muted"><?= View::date($u['locked_at']) ?></div><?php endif; ?></td>
                <td><?= $yesNo($u['twofa']) ?></td>
                <td><?= View::date($u['created_at']) ?><?php if ($u['created_by'] !== ''): ?><div class="small muted"><?= View::e($u['created_by']) ?></div><?php endif; ?></td>
                <td><?= View::date($u['last_login_at']) ?></td>
                <td><?= View::date($u['password_changed_at']) ?><?php if ($u['must_change']): ?><div class="small muted"><?= View::t('admin.users.pw_change_chip') ?></div><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('key') ?><h2><?= View::t('audit.passwords_title') ?></h2></div>
    <?php $p = $r['passwords']; ?>
    <dl class="audit-facts">
        <dt><?= View::t('audit.pw_length') ?></dt><dd><?= View::e(\Psp\Security\PasswordPolicy::describe()) ?> <?= View::t('audit.pw_personal') ?></dd>
        <dt><?= View::t('audit.pw_storage') ?></dt><dd><?= View::t('audit.pw_storage_text') ?></dd>
        <dt><?= View::t('audit.pw_2fa') ?></dt><dd><?= View::t($p['require_2fa'] ? 'audit.pw_2fa_required' : 'audit.pw_2fa_optional') ?> · <?= View::t('audit.pw_2fa_count', ['n' => $p['accounts_2fa'], 'total' => $p['accounts']]) ?></dd>
        <dt><?= View::t('audit.pw_limits') ?></dt><dd><?= View::t('audit.pw_limits_value', ['ip' => $limit($p['login_limit_ip']), 'email' => $limit($p['login_limit_email']), 'code' => $limit($p['code_limit'])]) ?></dd>
        <dt><?= View::t('audit.pw_reset') ?></dt><dd><?= View::t('audit.pw_reset_text') ?></dd>
        <dt><?= View::t('audit.pw_change') ?></dt><dd><?= View::t('audit.pw_change_text') ?> <?= View::t('audit.pw_must_change', ['n' => $p['must_change']]) ?></dd>
        <dt><?= View::t('audit.pw_lock') ?></dt><dd><?= View::t('audit.pw_lock_text') ?></dd>
    </dl>
    <p class="small muted"><?= View::t('audit.pw_sources') ?></p>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('settings') ?><h2><?= View::t('audit.settings_title') ?></h2></div>
    <?php $s = $r['settings']; ?>
    <dl class="audit-facts">
        <dt><?= View::t('audit.set_retention') ?></dt><dd><?= $s['retention_days'] > 0 ? View::t('audit.days', ['n' => $s['retention_days']]) : View::t('audit.set_retention_off') ?></dd>
        <dt><?= View::t('audit.set_notes') ?></dt><dd><?= $yesNo($s['notes_enabled']) ?></dd>
        <dt><?= View::t('audit.set_public') ?></dt><dd><?= $yesNo($s['public_generator']) ?></dd>
        <dt><?= View::t('audit.set_mail') ?></dt><dd><?= $yesNo($s['mail_commands']) ?></dd>
        <dt><?= View::t('audit.set_limits') ?></dt><dd><?= View::e(implode(' · ', array_map(static fn ($k, $v): string => $k . ' = ' . $v, array_keys($s['limits']), $s['limits']))) ?></dd>
        <dt><?= View::t('audit.set_enterprise') ?></dt><dd><?= $yesNo($s['enterprise']) ?><?php if ($s['enterprise']): ?> · <?= View::t('audit.set_four_eyes', ['state' => $yesNo($s['four_eyes'])]) ?> · <?= View::t('audit.set_superadmins', ['n' => $s['superadmins']]) ?><?php endif; ?></dd>
    </dl>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('receipt_long') ?><h2><?= View::t('audit.admin_log_title') ?></h2></div>
    <p class="small"><?= View::t('audit.admin_log_intro') ?></p>
    <?php if ($r['admin_log'] === []): ?>
        <p class="small muted"><?= View::t('audit.none') ?></p>
    <?php else: ?>
    <div class="table-wrap"><table class="table audit-table">
        <thead><tr><th><?= View::t('audit.col_time') ?></th><th><?= View::t('audit.col_who') ?></th><th><?= View::t('audit.col_action') ?></th><th><?= View::t('audit.col_detail') ?></th></tr></thead>
        <tbody>
        <?php foreach ($r['admin_log'] as $e): ?>
            <tr>
                <td><?= View::date($e['created_at']) ?></td>
                <td><?= View::e($e['actor_label']) ?></td>
                <td><?= View::e($action((string) $e['action'])) ?></td>
                <td class="audit-detail"><?= View::e(trim($e['target_label'] . ' ' . $e['detail'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-title"><?= View::icon('login') ?><h2><?= View::t('audit.logins_title') ?></h2></div>
    <p class="small"><?= View::t('audit.logins_intro') ?></p>
    <?php if ($r['login_counts'] === []): ?>
        <p class="small muted"><?= View::t('audit.none') ?></p>
    <?php else: ?>
    <dl class="audit-facts">
        <?php foreach ($r['login_counts'] as $type => $n): ?>
            <dt><?= View::t('audit.login_' . $type) ?></dt><dd><?= (int) $n ?></dd>
        <?php endforeach; ?>
    </dl>
    <details class="print-open">
        <summary><?= View::t('audit.logins_list', ['n' => count($r['logins'])]) ?></summary>
        <div class="table-wrap"><table class="table audit-table">
            <thead><tr><th><?= View::t('audit.col_time') ?></th><th><?= View::t('admin.users.col_user') ?></th><th><?= View::t('audit.col_event') ?></th></tr></thead>
            <tbody>
            <?php foreach ($r['logins'] as $e): ?>
                <tr>
                    <td><?= View::date($e['created_at']) ?></td>
                    <td><?= $e['user_email'] !== null ? View::e($e['user_name'] . ' <' . $e['user_email'] . '>') : '<span class="muted">' . View::t('audit.unknown_account') . '</span>' ?></td>
                    <td><?= View::t('audit.login_' . $e['type']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </details>
    <?php endif; ?>
</div>

<?php if ($r['settings']['enterprise'] || $r['enterprise_access'] !== [] || $r['enterprise_events'] !== []): ?>
<div class="card">
    <div class="card-title"><?= View::icon('shield') ?><h2><?= View::t('audit.enterprise_title') ?></h2></div>
    <p class="small"><?= View::t('audit.enterprise_intro') ?></p>
    <?php if ($r['settings']['enterprise']): ?>
    <div class="card-section" id="enterprise-key">
        <h3 class="card-heading"><?= View::t('audit.key_title') ?></h3>
        <dl class="audit-facts">
            <dt><?= View::t('audit.key_changed') ?></dt>
            <dd><?= $r['settings']['company_key_changed_at'] !== '' ? View::date($r['settings']['company_key_changed_at']) : View::t('audit.key_never') ?><?php if ($r['settings']['company_key_pending'] !== ''): ?> · <?= View::tHtml('audit.key_pending', [], ['date' => View::date($r['settings']['company_key_pending'])]) ?><?php endif; ?></dd>
            <dt><?= View::t('audit.key_recovery') ?></dt>
            <dd><?= View::t('audit.key_recovery_' . $r['settings']['company_recovery_key']) ?></dd>
        </dl>
    </div>
    <div class="card-section" id="enterprise-limits">
        <h3 class="card-heading"><?= View::t('audit.limits_title') ?></h3>
        <p class="small"><?= View::t('audit.limits_intro') ?></p>
        <dl class="audit-facts">
            <dt><?= View::t('audit.limit_backup_title') ?></dt><dd><?= View::t('audit.limit_backup_text') ?></dd>
            <dt><?= View::t('audit.limit_recovery_title') ?></dt><dd><?= View::t('audit.limit_recovery_text') ?></dd>
        </dl>
    </div>
    <?php endif; ?>
    <div class="card-section">
        <h3 class="card-heading"><?= View::t('audit.enterprise_access') ?></h3>
        <?php if ($r['enterprise_access'] === []): ?>
            <p class="small muted"><?= View::t('audit.none') ?></p>
        <?php else: ?>
        <div class="table-wrap"><table class="table audit-table">
            <thead><tr><th><?= View::t('audit.col_time') ?></th><th><?= View::t('audit.col_who') ?></th><th><?= View::t('admin.users.col_user') ?></th><th><?= View::t('audit.col_reason') ?></th><th><?= View::t('admin.users.col_status') ?></th></tr></thead>
            <tbody>
            <?php foreach ($r['enterprise_access'] as $a): ?>
                <tr>
                    <td><?= View::date($a['created_at']) ?></td>
                    <td><?= View::e($a['requested_label']) ?><?php if (($a['decided_label'] ?? '') !== ''): ?><div class="small muted"><?= View::e($a['decided_label']) ?></div><?php endif; ?></td>
                    <td><?= View::e($a['target_label']) ?></td>
                    <td class="audit-detail"><?= View::e($a['reason']) ?></td>
                    <td><?= View::e($a['status']) ?><?php if (($a['opened_at'] ?? '') !== ''): ?><div class="small muted"><?= View::date($a['opened_at']) ?></div><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <h3 class="card-heading"><?= View::t('audit.enterprise_events') ?></h3>
        <?php if ($r['enterprise_events'] === []): ?>
            <p class="small muted"><?= View::t('audit.none') ?></p>
        <?php else: ?>
        <div class="table-wrap"><table class="table audit-table">
            <thead><tr><th><?= View::t('audit.col_time') ?></th><th><?= View::t('audit.col_who') ?></th><th><?= View::t('audit.col_event') ?></th></tr></thead>
            <tbody>
            <?php foreach ($r['enterprise_events'] as $e): ?>
                <tr>
                    <td><?= View::date($e['created_at']) ?></td>
                    <td><?= View::e($e['actor_label']) ?></td>
                    <td class="audit-detail"><?= View::t('enterprise.event_' . $e['type'], ['detail' => $e['detail']]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
