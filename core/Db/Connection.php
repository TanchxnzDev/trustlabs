<?php

declare(strict_types=1);

namespace Core\Db;

use PDO;
use PDOException;
use PDOStatement;

/** One PDO connection with Django-style transaction.atomic() and on_commit(). */
final class Connection
{
    private ?PDO $pdo = null;
    private int $depth = 0;
    /** @var list<array{depth:int, fn:callable}> */
    private array $onCommit = [];
    /** @var list<array{sql:string, params:array, ms:float}> */
    public array $queryLog = [];
    public bool $logQueries = false;

    public function __construct(private readonly array $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $c = $this->config;
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) ($c['port'] ?? 3306), $c['name']);
            $this->pdo = new PDO($dsn, $c['user'], $c['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            $this->pdo->exec("SET time_zone = '+00:00'");
            $this->pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return $this->pdo;
    }

    public function databaseName(): string
    {
        return (string) $this->config['name'];
    }

    public function statement(string $sql, array $params = []): PDOStatement
    {
        $start = microtime(true);
        try {
            $stmt = $this->pdo()->prepare($sql);
            foreach (array_values($params) as $i => $value) {
                $type = match (true) {
                    is_int($value) => PDO::PARAM_INT,
                    is_bool($value) => PDO::PARAM_BOOL,
                    $value === null => PDO::PARAM_NULL,
                    default => PDO::PARAM_STR,
                };
                $stmt->bindValue($i + 1, $value, $type);
            }
            $stmt->execute();
        } catch (PDOException $e) {
            throw DatabaseError::from($e, $sql);
        } finally {
            if ($this->logQueries) {
                $this->queryLog[] = ['sql' => $sql, 'params' => $params, 'ms' => (microtime(true) - $start) * 1000];
            }
        }
        return $stmt;
    }

    /** @return list<array<string, mixed>> */
    public function select(string $sql, array $params = []): array
    {
        return $this->statement($sql, $params)->fetchAll();
    }

    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->statement($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function scalar(string $sql, array $params = []): mixed
    {
        $value = $this->statement($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** Run INSERT/UPDATE/DELETE and return the affected row count. */
    public function execute(string $sql, array $params = []): int
    {
        return $this->statement($sql, $params)->rowCount();
    }

    /** Run DDL or several statements without parameters. */
    public function unprepared(string $sql): void
    {
        try {
            $this->pdo()->exec($sql);
        } catch (PDOException $e) {
            throw DatabaseError::from($e, $sql);
        }
    }

    public function lastInsertId(): string
    {
        return (string) $this->pdo()->lastInsertId();
    }

    public function inTransaction(): bool
    {
        return $this->depth > 0;
    }

    /**
     * transaction.atomic(): commit on success, roll back on any exception.
     * Nested calls use savepoints.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function atomic(callable $callback): mixed
    {
        $this->begin();
        try {
            $result = $callback();
        } catch (\Throwable $e) {
            $this->rollBack();
            throw $e;
        }
        $this->commit();
        return $result;
    }

    public function begin(): void
    {
        if ($this->depth === 0) {
            $this->pdo()->beginTransaction();
        } else {
            $this->pdo()->exec('SAVEPOINT sp' . $this->depth);
        }
        $this->depth++;
    }

    public function commit(): void
    {
        if ($this->depth === 0) {
            throw new \LogicException('commit() without an open transaction');
        }
        $this->depth--;
        if ($this->depth === 0) {
            $this->pdo()->commit();
            $callbacks = $this->onCommit;
            $this->onCommit = [];
            foreach ($callbacks as $item) {
                ($item['fn'])();
            }
        } else {
            $this->pdo()->exec('RELEASE SAVEPOINT sp' . $this->depth);
            // Callbacks of the released savepoint now belong to the outer block.
            foreach ($this->onCommit as &$item) {
                if ($item['depth'] > $this->depth) {
                    $item['depth'] = $this->depth;
                }
            }
            unset($item);
        }
    }

    public function rollBack(): void
    {
        if ($this->depth === 0) {
            return;
        }
        $this->depth--;
        if ($this->depth === 0) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            $this->onCommit = [];
        } else {
            $this->pdo()->exec('ROLLBACK TO SAVEPOINT sp' . $this->depth);
            $this->onCommit = array_values(array_filter($this->onCommit, fn ($i) => $i['depth'] <= $this->depth));
        }
    }

    /** transaction.on_commit(): run after the outermost commit, or now if no transaction. */
    public function onCommit(callable $fn): void
    {
        if ($this->depth === 0) {
            $fn();
            return;
        }
        $this->onCommit[] = ['depth' => $this->depth, 'fn' => $fn];
    }

    public function quoteName(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}
