<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class AutoField extends BigAutoField
{
    public function dbType(): string
    {
        return 'INT';
    }
}
