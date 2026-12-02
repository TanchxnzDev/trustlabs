<?php

declare(strict_types=1);

namespace Core\Db;

/**
 * Q objects for OR / NOT conditions.
 *   Q::of(['status' => 'paid'])->or(Q::of(['status' => 'done']))
 *   Q::of(['name__icontains' => 'x'])->not()
 */
final class Q
{
    public const AND = 'AND';
    public const OR = 'OR';

    /** @param list<array{0:string,1:mixed}|Q> $children */
    private function __construct(
        public readonly array $children,
        public readonly string $connector = self::AND,
        public readonly bool $negated = false,
    ) {
    }

    /** Each array item is ANDed together, like Q(a=1, b=2). */
    public static function of(array $conditions = []): self
    {
        $children = [];
        foreach ($conditions as $key => $value) {
            $children[] = [(string) $key, $value];
        }
        return new self($children);
    }

    public static function any(Q|array ...$items): self
    {
        return new self(array_map(fn ($i) => $i instanceof Q ? $i : self::of($i), $items), self::OR);
    }

    public static function all(Q|array ...$items): self
    {
        return new self(array_map(fn ($i) => $i instanceof Q ? $i : self::of($i), $items), self::AND);
    }

    public function and(Q|array $other): self
    {
        return new self([$this, $other instanceof Q ? $other : self::of($other)], self::AND);
    }

    public function or(Q|array $other): self
    {
        return new self([$this, $other instanceof Q ? $other : self::of($other)], self::OR);
    }

    public function not(): self
    {
        return new self($this->children, $this->connector, !$this->negated);
    }

    public function isEmpty(): bool
    {
        return $this->children === [];
    }
}
