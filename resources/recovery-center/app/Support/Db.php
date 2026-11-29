<?php

declare(strict_types=1);

namespace NizamRecovery\Support;

use PDO;
use PDOException;

/**
 * One connection for the whole request.
 *
 * MySQL uses real server-side prepares (the application does the same), so a
 * named placeholder may never appear twice in one statement. Every query in
 * this tool follows that rule.
 */
final class Db
{
    private static ?PDO $connection = null;

    public static function connect(Config $config): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $driver = strtolower($config->string('db.driver', 'mysql'));
        $host = $config->string('db.host', '127.0.0.1');
        $port = $config->int('db.port', $driver === 'pgsql' ? 5432 : 3306);
        $database = $config->string('db.database');
        $username = $config->string('db.username');
        $password = $config->string('db.password');

        if ($driver === 'pgsql') {
            $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database);
            self::$connection = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Supabase's transaction pooler cannot keep a server-side
                // prepare and its execute on the same backend connection.
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            return self::$connection;
        }

        if ($driver !== 'mysql') {
            throw new PDOException('Unsupported database driver');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
        self::$connection = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
            PDO::MYSQL_ATTR_INIT_COMMAND =>
                "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'",
        ]);

        return self::$connection;
    }

    public static function driver(PDO $pdo): string
    {
        return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function falseLiteral(PDO $pdo): string
    {
        return self::driver($pdo) === 'pgsql' ? 'FALSE' : '0';
    }

    /** Portable insert that returns the generated id. */
    public static function insert(PDO $pdo, string $sql, array $params = []): int
    {
        if (self::driver($pdo) === 'pgsql') {
            $stmt = $pdo->prepare($sql . ' RETURNING id');
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $pdo->lastInsertId();
    }

    public static function bool(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
    }

    /**
     * Timestamp in the shape the column expects. Both schemas store local
     * wall-clock time in MySQL and TIMESTAMPTZ in PostgreSQL.
     */
    public static function timestamp(PDO $pdo, int $timestamp): string
    {
        if (self::driver($pdo) === 'pgsql') {
            return gmdate('Y-m-d H:i:sP', $timestamp);
        }

        return date('Y-m-d H:i:s', $timestamp);
    }
}
