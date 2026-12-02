<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class SlugField extends CharField
{
    public int $maxLength = 50;
    public bool $dbIndex = true;
}
