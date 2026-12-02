<?php

declare(strict_types=1);

namespace Core\Template;

/** Thai date formatting: 13 พ.ย. 2569 (Buddhist year). */
final class ThaiDate
{
    private const SHORT = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    private const LONG = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

    public static function format(mixed $value, bool $long = false, bool $withTime = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $dt = localtime_of($value instanceof \DateTimeInterface ? $value : new \DateTimeImmutable((string) $value));
        $month = ($long ? self::LONG : self::SHORT)[(int) $dt->format('n')];
        $out = $dt->format('j') . ' ' . $month . ' ' . ((int) $dt->format('Y') + 543);
        return $withTime ? $out . ' ' . $dt->format('H:i') : $out;
    }
}
