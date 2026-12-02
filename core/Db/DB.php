<?php

declare(strict_types=1);

namespace Core\Db;

/** Static access to the default connection (django.db.connection / transaction). */
final class DB
{
    private static ?Connection $connection = null;

    public static function setConnection(?Connection $connection): void
    {
        self::$connection = $connection;
    }

    public static function connection(): Connection
    {
        if (self::$connection === null) {
            $config = settings('DATABASE');
            if (!is_array($config)) {
                throw new \RuntimeException('DATABASE setting is missing');
            }
            self::$connection = new Connection($config);
        }
        return self::$connection;
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function atomic(callable $callback): mixed
    {
        return self::connection()->atomic($callback);
    }

    public static function onCommit(callable $fn): void
    {
        self::connection()->onCommit($fn);
    }

    public static function select(string $sql, array $params = []): array
    {
        return self::connection()->select($sql, $params);
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::connection()->execute($sql, $params);
    }
}
