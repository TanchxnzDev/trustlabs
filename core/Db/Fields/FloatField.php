<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class FloatField extends Field
{
    public function dbType(): string
    {
        return 'DOUBLE';
    }

    public function toPhp(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
