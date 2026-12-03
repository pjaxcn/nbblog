<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * PDO 连接与查询入口
 */
final class DB
{
    private static ?\PDO $pdo = null;
    private static string $prefix = 'nb_';

    public static function init(): void
    {
        self::$prefix = (string) Config::get('DB_PREFIX', 'nb_');

        $dsn = sprintf(
            '%s:host=%s;port=%s;dbname=%s;charset=%s',
            (string) Config::get('DB_TYPE', 'mysql'),
            (string) Config::get('DB_HOST', '127.0.0.1'),
            (string) Config::get('DB_PORT', '3306'),
            (string) Config::get('DB_NAME', ''),
            (string) Config::get('DB_CHARSET', 'utf8mb4')
        );

        self::$pdo = new \PDO($dsn, (string) Config::get('DB_USER', 'root'), (string) Config::get('DB_PASS', ''), [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
            \PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    }

    public static function pdo(): \PDO
    {
        if (self::$pdo === null) {
            self::init();
        }

        /** @var \PDO */
        return self::$pdo;
    }

    public static function prefix(): string
    {
        if (self::$prefix === 'nb_') {
            self::$prefix = (string) Config::get('DB_PREFIX', 'nb_');
        }

        return self::$prefix;
    }

    /** 完整表名 */
    public static function tableName(string $table): string
    {
        return str_contains($table, '.') ? $table : self::prefix() . $table;
    }

    public static function table(string $table): QueryBuilder
    {
        return new QueryBuilder($table);
    }

    /** 执行原生查询 */
    public static function select(string $sql, array $bindings = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($bindings);

        return $stmt->fetchAll();
    }

    public static function statement(string $sql, array $bindings = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($bindings);

        return $stmt->rowCount();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
