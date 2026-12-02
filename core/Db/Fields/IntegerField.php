<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class IntegerField extends Field
{
    public function dbType(): string
    {
        return 'INT';
    }

    public function toPhp(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    public function toDb(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
