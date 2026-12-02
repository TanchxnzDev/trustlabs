<?php

declare(strict_types=1);

namespace Core\Db\Fields;

use DateTimeImmutable;
use DateTimeInterface;

/** DATE. PHP value: DateTimeImmutable at midnight in the display time zone. */
class DateField extends Field
{
    protected const EXTRA_OPTIONS = ['auto_now', 'auto_now_add'];
    public bool $autoNow = false;
    public bool $autoNowAdd = false;

    public function dbType(): string
    {
        return 'DATE';
    }

    public function toPhp(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            $local = DateTimeImmutable::createFromInterface($value)->setTimezone(local_tz());
            return new DateTimeImmutable($local->format('Y-m-d'), local_tz());
        }
        return new DateTimeImmutable(substr((string) $value, 0, 10), local_tz());
    }

    public function toDb(mixed $value): mixed
    {
        return $this->toPhp($value)?->format('Y-m-d');
    }

    public function preSave(bool $adding, mixed $current): mixed
    {
        if ($this->autoNow || ($this->autoNowAdd && $adding)) {
            return $this->toPhp(now());
        }
        return $current;
    }
}
