<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class TextField extends Field
{
    protected const EXTRA_OPTIONS = ['max_length'];
    public ?int $maxLength = null;

    public function dbType(): string
    {
        return 'LONGTEXT';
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
