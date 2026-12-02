<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class OneToOneField extends ForeignKey
{
    public bool $unique = true;
}
