<?php

declare(strict_types=1);

namespace Core\Db;

/**
 * Count / Sum / Avg / Max / Min for aggregate() and annotate().
 *   Job::objects()->aggregate(['total' => Aggregate::sum('price'), 'n' => Aggregate::count('id')])
 */
final class Aggregate
{
    private function __construct(
        public readonly string $function,
        public readonly string $field,
        public readonly bool $distinct = false,
        public readonly ?Q $filter = null,
    ) {
    }

    public static function count(string $field = 'pk', bool $distinct = false, Q|array|null $filter = null): self
    {
        return new self('COUNT', $field, $distinct, self::q($filter));
    }

    public static function sum(string $field, Q|array|null $filter = null): self
    {
        return new self('SUM', $field, false, self::q($filter));
    }

    public static function avg(string $field, Q|array|null $filter = null): self
    {
        return new self('AVG', $field, false, self::q($filter));
    }

    public static function max(string $field): self
    {
        return new self('MAX', $field);
    }

    public static function min(string $field): self
    {
        return new self('MIN', $field);
    }

    private static function q(Q|array|null $filter): ?Q
    {
        return is_array($filter) ? Q::of($filter) : $filter;
    }
}
