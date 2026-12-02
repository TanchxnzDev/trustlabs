<?php

declare(strict_types=1);

namespace Core\Db;

/**
 * F expressions: reference a column inside the query.
 *   ->update(['credit_balance' => F::of('credit_balance')->add('100.00')])
 *   ->filter(['used_count__lt' => F::of('max_uses')])
 */
final class F
{
    /** @param list<array{0:string,1:mixed}> $ops */
    private function __construct(public readonly string $field, public readonly array $ops = [])
    {
    }

    public static function of(string $field): self
    {
        return new self($field);
    }

    public function add(mixed $value): self
    {
        return new self($this->field, [...$this->ops, ['+', $value]]);
    }

    public function sub(mixed $value): self
    {
        return new self($this->field, [...$this->ops, ['-', $value]]);
    }

    public function mul(mixed $value): self
    {
        return new self($this->field, [...$this->ops, ['*', $value]]);
    }

    public function div(mixed $value): self
    {
        return new self($this->field, [...$this->ops, ['/', $value]]);
    }
}
