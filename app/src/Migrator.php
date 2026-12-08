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

/**
 * Applies the files in app/migrations/ in numeric order: SQL files
 * statement by statement, PHP files by calling the function they return
 * with the database (for steps that need PHP, e.g. encrypting data).
 * PHP migrations must be safe to run again if they were interrupted.
 *
 * The number of the last applied migration is kept in the settings table
 * (schema_version). Migrations are additive, so running a newer code base on
 * an older database is always safe: missing tables and columns are added on
 * the next request.
 */
final class Migrator
{
    /** Highest migration number shipped with this version. */
    public const LATEST = 15;

    public function __construct(private readonly Database $db)
    {
    }

    /** Current schema version, 0 if the database is empty. */
    public function current(): int
    {
        try {
            $value = $this->db->value("SELECT `value` FROM {settings} WHERE `name` = 'schema_version'");
            return (int) ($value ?? 0);
        } catch (\PDOException) {
            return 0; // settings table does not exist yet
        }
    }

    /** True when migrations are waiting to be applied. */
    public function pending(): bool
    {
        return $this->current() < self::LATEST;
    }

    /**
     * Applies all pending migrations. A database lock prevents two requests
     * from migrating at the same time.
     *
     * @return int number of applied migrations
     */
    public function migrate(): int
    {
        $lockName = $this->db->prefix() . 'migrate';
        $locked = (int) $this->db->value('SELECT GET_LOCK(?, 30)', [$lockName]);
        if ($locked !== 1) {
            throw new \RuntimeException('Could not acquire the migration lock.');
        }
        try {
            $applied = 0;
            $current = $this->current();
            foreach ($this->files() as $number => $file) {
                if ($number <= $current) {
                    continue;
                }
                if (str_ends_with($file, '.php')) {
                    $step = require $file;
                    $step($this->db);
                } else {
                    foreach (self::statements((string) file_get_contents($file)) as $sql) {
                        $this->db->run($sql);
                    }
                }
                $this->db->run(
                    'INSERT INTO {settings} (`name`, `value`) VALUES (\'schema_version\', ?)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
                    [(string) $number],
                );
                $applied++;
            }
            return $applied;
        } finally {
            $this->db->value('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    /** @return array<int, string> migration number => file path */
    private function files(): array
    {
        $files = [];
        foreach (glob(PSP_APP . '/migrations/*') ?: [] as $file) {
            if (preg_match('/^(\d+)_.*\.(sql|php)$/', basename($file), $m)) {
                $files[(int) $m[1]] = $file;
            }
        }
        ksort($files);
        return $files;
    }

    /**
     * Splits a migration file into single statements. Comment lines are
     * removed; statements end with a semicolon at the end of a line.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--'),
        );
        $parts = preg_split('/;\s*$/m', implode("\n", $lines)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }
}
