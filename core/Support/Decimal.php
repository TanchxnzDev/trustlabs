<?php

declare(strict_types=1);

namespace Core\Support;

/**
 * Money math on numeric strings with bcmath (replacement for Python's Decimal).
 * Never use float for money.
 *
 *   Decimal::add('10.50', '2'); // "12.50"
 *   Decimal::round('10.005', 2); // "10.01" (ROUND_HALF_UP)
 */
final class Decimal
{
    private const WORK_SCALE = 10;

    /** Normalise anything numeric into a plain decimal string. */
    public static function of(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new \InvalidArgumentException('Invalid decimal value');
            }
            $value = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }
        $value = str_replace([',', ' '], '', trim((string) $value));
        if (!preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value)) {
            throw new \InvalidArgumentException("Invalid decimal value: {$value}");
        }
        if (str_starts_with($value, '+')) {
            $value = substr($value, 1);
        }
        if (str_starts_with($value, '.')) {
            $value = '0' . $value;
        } elseif (str_starts_with($value, '-.')) {
            $value = '-0' . substr($value, 1);
        }
        return $value;
    }

    public static function isValid(mixed $value): bool
    {
        try {
            self::of($value);
            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public static function add(mixed $a, mixed $b, int $scale = 2): string
    {
        return self::round(bcadd(self::of($a), self::of($b), self::WORK_SCALE), $scale);
    }

    public static function sub(mixed $a, mixed $b, int $scale = 2): string
    {
        return self::round(bcsub(self::of($a), self::of($b), self::WORK_SCALE), $scale);
    }

    public static function mul(mixed $a, mixed $b, int $scale = 2): string
    {
        return self::round(bcmul(self::of($a), self::of($b), self::WORK_SCALE), $scale);
    }

    public static function div(mixed $a, mixed $b, int $scale = 2): string
    {
        $b = self::of($b);
        if (bccomp($b, '0', self::WORK_SCALE) === 0) {
            throw new \DivisionByZeroError('Decimal division by zero');
        }
        return self::round(bcdiv(self::of($a), $b, self::WORK_SCALE), $scale);
    }

    /** ROUND_HALF_UP (away from zero on .5), the rounding Django code used for money. */
    public static function round(mixed $value, int $scale = 2): string
    {
        $value = self::of($value);
        $negative = str_starts_with($value, '-');
        $abs = $negative ? substr($value, 1) : $value;
        $half = '0.' . str_repeat('0', $scale) . '5';
        $rounded = bcadd($abs, $half, $scale);
        if (bccomp($rounded, '0', $scale) === 0) {
            $negative = false;
        }
        return ($negative ? '-' : '') . $rounded;
    }

    /** ROUND_HALF_EVEN (banker's rounding): what Python's round(Decimal, n) does. */
    public static function roundHalfEven(mixed $value, int $scale = 2): string
    {
        $value = self::of($value);
        $negative = str_starts_with($value, '-');
        $abs = $negative ? substr($value, 1) : $value;
        $truncated = bcadd($abs, '0', $scale);
        $remainder = bcsub($abs, $truncated, self::WORK_SCALE);
        $half = '0.' . str_repeat('0', $scale) . '5';
        $unit = $scale > 0 ? '0.' . str_repeat('0', $scale - 1) . '1' : '1';
        $cmp = bccomp($remainder, $half, self::WORK_SCALE);
        $lastDigit = (int) substr(str_replace('.', '', $truncated), -1);
        if ($cmp > 0 || ($cmp === 0 && $lastDigit % 2 === 1)) {
            $truncated = bcadd($truncated, $unit, $scale);
        }
        if (bccomp($truncated, '0', $scale) === 0) {
            $negative = false;
        }
        return ($negative ? '-' : '') . $truncated;
    }

    public static function cmp(mixed $a, mixed $b): int
    {
        return bccomp(self::of($a), self::of($b), self::WORK_SCALE);
    }

    public static function isZero(mixed $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    public static function max(mixed $a, mixed $b, int $scale = 2): string
    {
        return self::round(self::cmp($a, $b) >= 0 ? $a : $b, $scale);
    }

    public static function min(mixed $a, mixed $b, int $scale = 2): string
    {
        return self::round(self::cmp($a, $b) <= 0 ? $a : $b, $scale);
    }

    public static function sum(iterable $values, int $scale = 2): string
    {
        $total = '0';
        foreach ($values as $v) {
            $total = bcadd($total, self::of($v), self::WORK_SCALE);
        }
        return self::round($total, $scale);
    }

    /** "1,234.50" for display. */
    public static function format(mixed $value, int $scale = 2): string
    {
        $v = self::round($value, $scale);
        $negative = str_starts_with($v, '-');
        [$int, $frac] = array_pad(explode('.', ltrim($v, '-')), 2, '');
        $int = strrev(implode(',', str_split(strrev($int), 3)));
        return ($negative ? '-' : '') . $int . ($scale > 0 ? '.' . $frac : '');
    }
}
