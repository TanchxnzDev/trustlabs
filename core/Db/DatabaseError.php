<?php

declare(strict_types=1);

namespace Core\Db;

use PDOException;
use RuntimeException;

/** django.db.DatabaseError; IntegrityError is raised for constraint violations. */
class DatabaseError extends RuntimeException
{
    public ?string $sql = null;

    public static function from(PDOException $e, string $sql): self
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $class = str_starts_with($sqlState, '23') ? IntegrityError::class : self::class;
        $error = new $class($e->getMessage(), 0, $e);
        $error->sql = $sql;
        return $error;
    }
}
