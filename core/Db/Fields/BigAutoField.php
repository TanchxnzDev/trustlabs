<?php

declare(strict_types=1);

namespace Core\Db\Fields;

/** BIGINT AUTO_INCREMENT primary key (Django DEFAULT_AUTO_FIELD). */
class BigAutoField extends BigIntegerField
{
    public bool $primaryKey = true;

    public function dbType(): string
    {
        return 'BIGINT';
    }

    public function isAutoIncrement(): bool
    {
        return true;
    }
}
