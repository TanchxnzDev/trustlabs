<?php

declare(strict_types=1);

namespace Core\Db\Fields;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * DATETIME(6) stored in UTC (USE_TZ = True). PHP value: DateTimeImmutable in UTC.
 * Strings without an offset coming from users are read in the display time zone (Asia/Bangkok).
 */
class DateTimeField extends Field
{
    protected const EXTRA_OPTIONS = ['auto_now', 'auto_now_add'];
    public bool $autoNow = false;
    public bool $autoNowAdd = false;

    public function dbType(): string
    {
        return 'DATETIME(6)';
    }

    public function toPhp(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        $utc = new DateTimeZone('UTC');
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone($utc);
        }
        if (is_int($value)) {
            return (new DateTimeImmutable('@' . $value))->setTimezone($utc);
        }
        $value = (string) $value;
        // Values read back from MySQL are UTC without an offset.
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d+)?$/', $value)) {
            return new DateTimeImmutable($value, $utc);
        }
        return (new DateTimeImmutable($value, local_tz()))->setTimezone($utc);
    }

    public function toDb(mixed $value): mixed
    {
        return $this->toPhp($value)?->format('Y-m-d H:i:s.u');
    }

    /** Called by Model::save() before writing. */
    public function preSave(bool $adding, mixed $current): mixed
    {
        if ($this->autoNow || ($this->autoNowAdd && $adding)) {
            return now();
        }
        return $current;
    }
}
