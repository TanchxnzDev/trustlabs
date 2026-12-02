<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class BigIntegerField extends IntegerField
{
    public function dbType(): string
    {
        return 'BIGINT';
    }
}
