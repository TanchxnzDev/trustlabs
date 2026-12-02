<?php

declare(strict_types=1);

namespace Core\Db\Fields;

/** JSON column. PHP value: decoded array/scalar. */
class JSONField extends Field
{
    public function dbType(): string
    {
        return 'JSON';
    }

    public function toPhp(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            try {
                return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return $value;
            }
        }
        return $value;
    }

    public function toDb(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    public function toLookupValue(mixed $value): mixed
    {
        return $this->toDb($value);
    }
}
