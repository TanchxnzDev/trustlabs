<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class PositiveSmallIntegerField extends IntegerField
{
    public function dbType(): string
    {
        return 'SMALLINT UNSIGNED';
    }
}
