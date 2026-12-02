<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class SmallIntegerField extends IntegerField
{
    public function dbType(): string
    {
        return 'SMALLINT';
    }
}
