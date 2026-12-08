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

use Psp\Database;

/**
 * Admin log: privileged actions (accounts invited, deleted, locked, roles
 * changed, password resets, settings). Names and addresses are stored as
 * copies so that an entry stays meaningful after an account is deleted.
 * It never holds passwords, history contents or setting values that are
 * secrets. There is no way to delete entries in the interface.
 */
final class AdminLog
{
    /**
     * @param array<string, mixed>|null $actor  null = the system (cron)
     * @param array<string, mixed>|null $target account the action was about
     */
    public static function add(?array $actor, string $action, ?array $target = null, string $detail = ''): void
    {
        Database::get()->insert('admin_log', [
            'action'       => mb_substr($action, 0, 40),
            'actor_id'     => $actor !== null ? (int) $actor['id'] : null,
            'actor_label'  => $actor !== null ? Enterprise::label($actor) : '',
            'target_user_id' => $target !== null && isset($target['id']) ? (int) $target['id'] : null,
            'target_label' => $target !== null ? Enterprise::label($target) : '',
            'detail'       => mb_substr($detail, 0, 300),
            'created_at'   => Users::now(),
        ]);
    }

    /** @var array<string, string>|null settings before an admin request */
    private static ?array $settingsBefore = null;

    /**
     * Called before an admin form is handled: after the request, every
     * changed setting is logged (secrets by name only, never the value).
     *
     * @param array<string, mixed> $actor
     */
    public static function watchSettings(array $actor): void
    {
        self::$settingsBefore = self::settings();
        register_shutdown_function(static function () use ($actor): void {
            try {
                $changes = [];
                foreach (self::settings() as $name => $value) {
                    $old = self::$settingsBefore[$name] ?? '';
                    if ($old === $value) {
                        continue;
                    }
                    $changes[] = preg_match('/pass|secret|key|token|_enc$|^cron$/i', $name) === 1
                        ? $name
                        : $name . ': ' . mb_substr($old, 0, 40) . ' → ' . mb_substr($value, 0, 40);
                }
                if ($changes !== []) {
                    self::add($actor, 'settings_changed', null, implode('; ', $changes));
                }
            } catch (\Throwable) {
                // Logging must never break the request that already ran.
            }
        });
    }

    /** @return array<string, string> */
    private static function settings(): array
    {
        $out = \Psp\Settings::DEFAULTS;
        foreach (Database::get()->all('SELECT name, value FROM {settings}') as $row) {
            $out[(string) $row['name']] = (string) $row['value'];
        }
        return $out;
    }

    /**
     * Entries of a period, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function between(string $from, string $to, int $limit = 1000): array
    {
        return Database::get()->all(
            'SELECT * FROM {admin_log} WHERE created_at >= ? AND created_at < ? ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$from, $to],
        );
    }

    /** @return list<array<string, mixed>> */
    public static function latest(int $limit = 50): array
    {
        return Database::get()->all('SELECT * FROM {admin_log} ORDER BY id DESC LIMIT ' . max(1, $limit));
    }
}
