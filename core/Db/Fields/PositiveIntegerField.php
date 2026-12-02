<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class PositiveIntegerField extends IntegerField
{
    public function dbType(): string
    {
        return 'INT UNSIGNED';
    }
}
