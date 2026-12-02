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

use PDO;
use PDOStatement;

/**
 * Thin wrapper around PDO for MariaDB/MySQL.
 *
 * All table names go through table() so that the configurable prefix
 * (default "psp_") is applied consistently.
 */
final class Database
{
    private static ?Database $instance = null;

    private function __construct(
        private readonly PDO $pdo,
        private readonly string $prefix,
    ) {
    }

    /** Shared connection built from config/config.php. */
    public static function get(): Database
    {
        if (self::$instance === null) {
            self::$instance = self::connect(
                (string) Config::get('db.host', 'localhost'),
                (int) Config::get('db.port', 3306),
                (string) Config::get('db.name', ''),
                (string) Config::get('db.user', ''),
                (string) Config::get('db.pass', ''),
                (string) Config::get('db.prefix', 'psp_'),
            );
        }
        return self::$instance;
    }

    /** Opens a new connection; throws \PDOException on failure. */
    public static function connect(
        string $host,
        int $port,
        string $name,
        string $user,
        string $pass,
        string $prefix,
    ): Database {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        return new Database($pdo, $prefix);
    }

    /** Makes a connection the shared one (used by the installer). */
    public static function use(Database $db): void
    {
        self::$instance = $db;
    }

    /** Returns the prefixed table name. */
    public function table(string $name): string
    {
        return '`' . $this->prefix . $name . '`';
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Runs a statement. Use {name} in the SQL for prefixed table names,
     * e.g. "SELECT * FROM {users} WHERE id = ?".
     *
     * @param array<int|string, mixed> $params
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($this->expand($sql));
        if (array_is_list($params)) {
            foreach ($params as $i => $value) {
                $stmt->bindValue($i + 1, $value, self::type($value));
            }
        } else {
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . ltrim((string) $key, ':'), $value, self::type($value));
            }
        }
        $stmt->execute();
        return $stmt;
    }

    /** @return array<string, mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /**
     * Inserts a row and returns the new auto-increment id.
     *
     * @param array<string, mixed> $data
     */
    public function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table($table),
            implode(', ', array_map(static fn (string $c): string => "`$c`", $cols)),
            implode(', ', array_fill(0, count($cols), '?')),
        );
        $this->run($sql, array_values($data));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Updates rows matching a simple "column = value" condition.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    public function update(string $table, array $data, array $where): int
    {
        $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($data)));
        $cond = implode(' AND ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($where)));
        $sql = sprintf('UPDATE %s SET %s WHERE %s', $this->table($table), $set, $cond);
        return $this->run($sql, [...array_values($data), ...array_values($where)])->rowCount();
    }

    /**
     * Runs $fn in a transaction. Inside a running transaction it simply
     * joins it (the outer one commits or rolls back), so repository methods
     * that use transactions can call each other.
     */
    public function transaction(callable $fn): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $fn($this);
        }
        $this->pdo->beginTransaction();
        try {
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Replaces {table} placeholders with prefixed, quoted table names. */
    public function expand(string $sql): string
    {
        return (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            fn (array $m): string => $this->table($m[1]),
            $sql,
        );
    }

    private static function type(mixed $value): int
    {
        return match (true) {
            is_int($value)  => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            $value === null => PDO::PARAM_NULL,
            default         => PDO::PARAM_STR,
        };
    }
}
