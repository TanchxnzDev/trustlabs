<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class EmailField extends CharField
{
    public int $maxLength = 254;
}
