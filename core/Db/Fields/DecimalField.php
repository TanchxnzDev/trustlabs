<?php

declare(strict_types=1);

namespace Core\Db\Fields;

use Core\Support\Decimal;

/** DECIMAL(max_digits, decimal_places). PHP value is a numeric string, e.g. "1250.00". */
class DecimalField extends Field
{
    protected const EXTRA_OPTIONS = ['max_digits', 'decimal_places'];
    public int $maxDigits = 10;
    public int $decimalPlaces = 2;

    public function dbType(): string
    {
        return "DECIMAL({$this->maxDigits},{$this->decimalPlaces})";
    }

    public function toPhp(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : Decimal::round($value, $this->decimalPlaces);
    }

    public function toDb(mixed $value): mixed
    {
        return $this->toPhp($value);
    }
}
