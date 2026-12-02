<?php

declare(strict_types=1);

namespace Core\Db\Fields;

class BooleanField extends Field
{
    public function dbType(): string
    {
        return 'TINYINT(1)';
    }

    protected function emptyDefault(): mixed
    {
        return false;
    }

    public function toPhp(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 't', 'yes', 'on'], true);
        }
        return (bool) $value;
    }

    public function toDb(mixed $value): mixed
    {
        $v = $this->toPhp($value);
        return $v === null ? null : ($v ? 1 : 0);
    }
}
