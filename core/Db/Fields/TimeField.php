<?php

declare(strict_types=1);

namespace Core\Db\Fields;

/** TIME. PHP value: "HH:MM:SS" string. */
class TimeField extends Field
{
    public function dbType(): string
    {
        return 'TIME';
    }

    public function toPhp(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }
        $v = (string) $value;
        return strlen($v) === 5 ? $v . ':00' : substr($v, 0, 8);
    }
}
