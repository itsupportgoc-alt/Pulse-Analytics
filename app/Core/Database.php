<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Thin PDO wrapper. Always uses prepared statements with bound parameters.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $db = (array) config('db', []);
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'] ?? '127.0.0.1',
            (int) ($db['port'] ?? 3306),
            $db['name'] ?? '',
            $db['charset'] ?? 'utf8mb4'
        );

        try {
            self::$pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "', sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'",
            ]);
        } catch (PDOException $e) {
            log_exception($e);
            throw new \RuntimeException('Database connection failed. Check config/config.php.', 0, $e);
        }

        return self::$pdo;
    }

    /** @param array<string,mixed> $params */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $started = microtime(true);
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $elapsed = microtime(true) - $started;
        if ($elapsed > 1.5 && (bool) config('app.debug', false)) {
            error_log(sprintf('Slow query (%.2fs): %s', $elapsed, preg_replace('/\s+/', ' ', $sql)));
        }
        return $stmt;
    }

    /** @param array<string,mixed> $params */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $params @return list<array<string,mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** @param array<string,mixed> $params */
    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** @param array<string,mixed> $data */
    public static function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        $sql = 'INSERT INTO `' . self::identifier($table) . '` ('
            . implode(', ', array_map([self::class, 'quoteIdentifier'], $columns))
            . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        self::query($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    /** @param array<string,mixed> $data @param array<string,mixed> $params */
    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = self::quoteIdentifier($column) . ' = ?';
        }
        $sql = 'UPDATE `' . self::identifier($table) . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return self::query($sql, array_merge(array_values($data), $params))->rowCount();
    }

    /** @param array<string,mixed> $params */
    public static function delete(string $table, string $where, array $params = []): int
    {
        $sql = 'DELETE FROM `' . self::identifier($table) . '` WHERE ' . $where;
        return self::query($sql, $params)->rowCount();
    }

    public static function quoteIdentifier(string $name): string
    {
        return '`' . self::identifier($name) . '`';
    }

    private static function identifier(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException('Invalid SQL identifier: ' . $name);
        }
        return $name;
    }

    public static function begin(): void
    {
        if (!self::pdo()->inTransaction()) {
            self::pdo()->beginTransaction();
        }
    }

    public static function commit(): void
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->commit();
        }
    }

    public static function rollback(): void
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->rollBack();
        }
    }
}
