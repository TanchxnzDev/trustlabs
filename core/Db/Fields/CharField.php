<?php

declare(strict_types=1);

namespace Core\Db\Fields;

/** VARCHAR(max_length). */
class CharField extends Field
{
    protected const EXTRA_OPTIONS = ['max_length'];
    public int $maxLength = 255;

    public function dbType(): string
    {
        return "VARCHAR({$this->maxLength})";
    }

    protected function emptyDefault(): mixed
    {
        return '';
    }

    public function toPhp(mixed $value): mixed
    {
        return $value === null ? null : (string) $value;
    }
}
