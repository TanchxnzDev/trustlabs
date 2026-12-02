<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class URLField extends CharField
{
    public int $maxLength = 200;
}
