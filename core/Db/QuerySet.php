<?php

declare(strict_types=1);

namespace Core\Db;

use ArrayIterator;
use Core\Db\Fields\CharField;
use Core\Db\Fields\DateField;
use Core\Db\Fields\TextField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\DecimalField;
use Core\Db\Fields\Field;
use Core\Db\Fields\ForeignKey;
use Core\Db\Fields\IntegerField;
use Core\Support\Decimal;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Lazy, chainable query (django.db.models.QuerySet). Each method returns a new QuerySet.
 *
 *   Job::objects()
 *       ->filter(['status__in' => ['waiting', 'checking'], 'booking__customer__phone' => $phone])
 *       ->exclude(['result' => 'fake'])
 *       ->orderBy('-created_at')
 *       ->selectRelated('booking', 'booking__customer')
 *       ->limit(20);
 *
 * Supported lookups: exact iexact contains icontains startswith istartswith endswith iendswith
 * in gt gte lt lte isnull range. Transforms: date year month day hour (in the display time zone).
 *
 * @template T of Model
 * @implements IteratorAggregate<int, T>
 */
class QuerySet implements IteratorAggregate, Countable
{
    private const LOOKUPS = ['exact', 'iexact', 'contains', 'icontains', 'startswith', 'istartswith', 'endswith', 'iendswith', 'in', 'gt', 'gte', 'lt', 'lte', 'isnull', 'range'];
    private const TRANSFORMS = ['date', 'year', 'month', 'day', 'hour'];

    private Meta $meta;
    /** @var list<Q> */
    private array $where = [];
    /** @var list<array{0:string,1:array}> raw SQL conditions */
    private array $rawWhere = [];
    private ?array $order = null;
    private ?int $limitValue = null;
    private int $offsetValue = 0;
    private bool $distinctFlag = false;
    private string $lock = '';
    /** @var list<string> */
    private array $related = [];
    private ?array $valueFields = null;
    /** @var array<string, Aggregate> */
    private array $annotations = [];
    private bool $empty = false;
    /** @var list<T>|null */
    private ?array $cache = null;

    // Per-compile state.
    private array $joins = [];
    private array $params = [];

    /** @param class-string<T> $model */
    public function __construct(private readonly string $model)
    {
        $this->meta = $model::meta();
    }

    public function model(): string
    {
        return $this->model;
    }

    // ------------------------------------------------------------------ chaining

    /** @return static<T> */
    public function all(): static
    {
        return $this->cloneWith(fn () => null);
    }

    /** @return static<T> */
    public function filter(Q|array ...$conditions): static
    {
        return $this->cloneWith(function (self $qs) use ($conditions): void {
            foreach ($conditions as $c) {
                $q = $c instanceof Q ? $c : Q::of($c);
                if (!$q->isEmpty()) {
                    $qs->where[] = $q;
                }
            }
        });
    }

    /** @return static<T> */
    public function exclude(Q|array ...$conditions): static
    {
        return $this->cloneWith(function (self $qs) use ($conditions): void {
            foreach ($conditions as $c) {
                $q = $c instanceof Q ? $c : Q::of($c);
                if (!$q->isEmpty()) {
                    $qs->where[] = $q->not();
                }
            }
        });
    }

    /** Escape hatch: ->whereRaw('t0.`price` > t0.`vat_amount` * ?', [2]). Table alias of the model is t0. */
    public function whereRaw(string $sql, array $params = []): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->rawWhere[] = [$sql, $params]);
    }

    /** @return static<T> */
    public function orderBy(string ...$fields): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->order = array_values($fields));
    }

    /** @return static<T> */
    public function limit(int $limit): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->limitValue = $limit);
    }

    /** Python slicing qs[offset:offset+limit]. */
    public function slice(int $offset, ?int $limit = null): static
    {
        return $this->cloneWith(function (self $qs) use ($offset, $limit): void {
            $qs->offsetValue = $offset;
            $qs->limitValue = $limit;
        });
    }

    public function distinct(): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->distinctFlag = true);
    }

    /** SELECT ... FOR UPDATE (must run inside DB::atomic()). */
    public function selectForUpdate(bool $nowait = false, bool $skipLocked = false): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->lock = ' FOR UPDATE' . ($nowait ? ' NOWAIT' : ($skipLocked ? ' SKIP LOCKED' : '')));
    }

    /** Load foreign keys in batches after the main query ("booking", "booking__customer"). */
    public function selectRelated(string ...$names): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->related = array_values(array_unique([...$qs->related, ...$names])));
    }

    /** Alias of selectRelated() (FK-only in this ORM). */
    public function prefetchRelated(string ...$names): static
    {
        return $this->selectRelated(...$names);
    }

    /** @param array<string, Aggregate> $aggregates */
    public function annotate(array $aggregates): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->annotations = [...$qs->annotations, ...$aggregates]);
    }

    public function none(): static
    {
        return $this->cloneWith(fn (self $qs) => $qs->empty = true);
    }

    // ------------------------------------------------------------------ evaluation

    /** @return list<T> */
    public function toList(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        if ($this->empty) {
            return $this->cache = [];
        }
        $this->reset();
        $sql = $this->compileSelect($this->modelColumns());
        $rows = DB::connection()->select($sql, $this->params);
        $model = $this->model;
        $objects = [];
        foreach ($rows as $row) {
            $obj = $model::fromRow($row);
            foreach ($this->annotations as $alias => $agg) {
                $obj->{$alias} = $this->convertAggregate($agg, $row[$alias] ?? null);
            }
            $objects[] = $obj;
        }
        foreach ($this->related as $path) {
            self::loadRelated($objects, explode('__', $path));
        }
        return $this->cache = $objects;
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->toList());
    }

    /** @return T */
    public function get(Q|array $conditions = []): Model
    {
        $qs = ($conditions === [] ? $this : $this->filter($conditions))->slice($this->offsetValue, 2);
        $qs->order = $this->order ?? [];
        $items = $qs->toList();
        if ($items === []) {
            throw new DoesNotExist($this->model);
        }
        if (count($items) > 1) {
            throw new MultipleObjectsReturned('get() returned more than one ' . $this->model);
        }
        return $items[0];
    }

    /** @return T|null */
    public function first(): ?Model
    {
        $qs = $this->order === null && $this->meta->ordering === [] ? $this->orderBy('pk') : $this->all();
        return $qs->slice($this->offsetValue, 1)->toList()[0] ?? null;
    }

    /** @return T|null */
    public function last(): ?Model
    {
        $order = $this->order ?? ($this->meta->ordering ?: ['pk']);
        $reversed = array_map(fn (string $f) => str_starts_with($f, '-') ? substr($f, 1) : '-' . $f, $order);
        return $this->orderBy(...$reversed)->slice(0, 1)->toList()[0] ?? null;
    }

    /** @return T|null */
    public function latest(string $field = 'created_at'): ?Model
    {
        return $this->orderBy('-' . $field)->first();
    }

    /** @return T|null */
    public function earliest(string $field = 'created_at'): ?Model
    {
        return $this->orderBy($field)->first();
    }

    public function exists(): bool
    {
        if ($this->empty) {
            return false;
        }
        if ($this->cache !== null) {
            return $this->cache !== [];
        }
        $this->reset();
        $qs = clone $this;
        $qs->order = [];
        $qs->limitValue = 1;
        $sql = $qs->compileSelect('1');
        $this->params = $qs->params;
        return DB::connection()->selectOne($sql, $qs->params) !== null;
    }

    public function count(): int
    {
        if ($this->empty) {
            return 0;
        }
        if ($this->cache !== null) {
            return count($this->cache);
        }
        $qs = clone $this;
        $qs->reset();
        $qs->order = [];
        if ($qs->distinctFlag || $qs->limitValue !== null || $qs->offsetValue > 0 || $qs->valueFields !== null || $qs->annotations !== []) {
            $inner = $qs->compileSelect($qs->valueFields !== null ? null : $qs->modelColumns());
            return (int) DB::connection()->scalar("SELECT COUNT(*) FROM ({$inner}) AS sub", $qs->params);
        }
        $sql = $qs->compileSelect('COUNT(*)');
        return (int) DB::connection()->scalar($sql, $qs->params);
    }

    /**
     * values('status', 'booking__customer__name') -> list of arrays.
     * With annotate() the values become the GROUP BY columns.
     */
    public function values(string ...$fields): array
    {
        $qs = clone $this;
        $qs->valueFields = $fields === [] ? array_map(fn (Field $f) => $f->attname(), array_values($this->meta->fields)) : $fields;
        return $qs->fetchValues();
    }

    /** values_list(): flat list for one field, or list of tuples. */
    public function valuesList(string ...$fields): array
    {
        $rows = $this->values(...$fields);
        if (count($fields) === 1) {
            return array_map(fn (array $r) => $r[$fields[0]], $rows);
        }
        return array_map(fn (array $r) => array_values($r), $rows);
    }

    /** @param array<string, Aggregate> $aggregates */
    public function aggregate(array $aggregates): array
    {
        if ($this->empty) {
            return array_map(fn (Aggregate $a) => $a->function === 'COUNT' ? 0 : null, $aggregates);
        }
        $qs = clone $this;
        $qs->reset();
        $qs->order = [];
        $qs->annotations = [];
        $cols = [];
        foreach ($aggregates as $alias => $agg) {
            $cols[] = $qs->compileAggregate($agg) . ' AS ' . $qs->q($alias);
        }
        $row = DB::connection()->selectOne($qs->compileSelect(implode(', ', $cols)), $qs->params) ?? [];
        $out = [];
        foreach ($aggregates as $alias => $agg) {
            $out[$alias] = $this->convertAggregate($agg, $row[$alias] ?? null);
        }
        return $out;
    }

    /** UPDATE matching rows; values may be F expressions. Returns affected rows. */
    public function update(array $values): int
    {
        if ($this->empty || $values === []) {
            return 0;
        }
        $qs = clone $this;
        $qs->reset();
        $sets = [];
        $setParams = [];
        foreach ($values as $name => $value) {
            $field = $this->meta->fieldOrFail((string) $name);
            $col = 't0.' . $qs->q($field->column());
            if ($value instanceof F) {
                $sets[] = "{$col} = " . $qs->compileF($value);
                $setParams = [...$setParams, ...$qs->params];
                $qs->params = [];
            } else {
                $sets[] = "{$col} = ?";
                $setParams[] = $field->toDb($value instanceof Model ? $value->pk : $value);
            }
        }
        $where = $qs->compileWhere();
        $sql = 'UPDATE ' . $qs->q($this->meta->table) . ' AS t0' . $qs->compileJoins() . ' SET ' . implode(', ', $sets) . $where;
        // Join params come first in the SQL text, then SET, then WHERE.
        return DB::connection()->execute($sql, [...$setParams, ...$qs->params]);
    }

    /** DELETE matching rows. ON DELETE rules of foreign keys are applied by the database. */
    public function delete(): int
    {
        if ($this->empty) {
            return 0;
        }
        if ($this->limitValue !== null || $this->offsetValue > 0) {
            throw new \LogicException('Cannot delete a sliced QuerySet');
        }
        $qs = clone $this;
        $qs->reset();
        $where = $qs->compileWhere();
        $sql = 'DELETE t0 FROM ' . $qs->q($this->meta->table) . ' AS t0' . $qs->compileJoins() . $where;
        return DB::connection()->execute($sql, $qs->params);
    }

    /** @return array{0: T, 1: bool} [object, created] */
    public function getOrCreate(array $lookup, array $defaults = []): array
    {
        $found = $this->filter($lookup)->first();
        if ($found !== null) {
            return [$found, false];
        }
        $model = $this->model;
        try {
            return [$model::create(self::plainValues($lookup) + $defaults), true];
        } catch (IntegrityError $e) {
            $found = $this->filter($lookup)->first();
            if ($found === null) {
                throw $e;
            }
            return [$found, false];
        }
    }

    /** @return array{0: T, 1: bool} [object, created] */
    public function updateOrCreate(array $lookup, array $defaults = []): array
    {
        $found = $this->filter($lookup)->first();
        if ($found === null) {
            $model = $this->model;
            return [$model::create(self::plainValues($lookup) + $defaults), true];
        }
        $found->fill($defaults)->save();
        return [$found, false];
    }

    /**
     * @param list<T> $objects
     * @return list<T>
     */
    public function bulkCreate(array $objects): array
    {
        DB::atomic(function () use ($objects): void {
            foreach ($objects as $obj) {
                $obj->save();
            }
        });
        return $objects;
    }

    /** @return array<int|string, T> pk => object */
    public function inBulk(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->filter(['pk__in' => $ids]) as $obj) {
            $out[$obj->pk] = $obj;
        }
        return $out;
    }

    /** The SQL that would run (debugging): [sql, params]. */
    public function toSql(): array
    {
        $qs = clone $this;
        $qs->reset();
        $sql = $qs->valueFields !== null ? $qs->compileSelect(null) : $qs->compileSelect($qs->modelColumns());
        return [$sql, $qs->params];
    }

    // ------------------------------------------------------------------ compiler

    private function cloneWith(callable $mutate): static
    {
        $qs = clone $this;
        $qs->cache = null;
        $mutate($qs);
        return $qs;
    }

    private function reset(): void
    {
        $this->joins = [];
        $this->params = [];
    }

    private function q(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private function modelColumns(): string
    {
        $cols = [];
        foreach ($this->meta->fields as $field) {
            $cols[] = 't0.' . $this->q($field->column());
        }
        return implode(', ', $cols);
    }

    /**
     * @param string|null $columns SELECT list; null = build from valueFields
     */
    private function compileSelect(?string $columns): string
    {
        $groupBy = '';
        if ($columns === null) {
            $parts = [];
            $groupCols = [];
            foreach ($this->valueFields as $name) {
                if (isset($this->annotations[$name])) {
                    continue;
                }
                [$expr] = $this->resolve($name, true);
                $parts[] = "{$expr} AS " . $this->q($name);
                $groupCols[] = $expr;
            }
            foreach ($this->annotations as $alias => $agg) {
                $parts[] = $this->compileAggregate($agg) . ' AS ' . $this->q($alias);
            }
            $columns = implode(', ', $parts);
            if ($this->annotations !== [] && $groupCols !== []) {
                $groupBy = ' GROUP BY ' . implode(', ', $groupCols);
            }
        } elseif ($this->annotations !== [] && str_starts_with($columns, 't0.')) {
            foreach ($this->annotations as $alias => $agg) {
                $columns .= ', ' . $this->compileAggregate($agg) . ' AS ' . $this->q($alias);
            }
            $groupBy = ' GROUP BY t0.' . $this->q($this->meta->pk->column());
        }

        $where = $this->compileWhere();
        $order = $this->compileOrder();
        $sql = 'SELECT ' . ($this->distinctFlag ? 'DISTINCT ' : '') . $columns
            . ' FROM ' . $this->q($this->meta->table) . ' AS t0'
            . $this->compileJoins() . $where . $groupBy . $order;
        if ($this->limitValue !== null) {
            $sql .= ' LIMIT ' . (int) $this->limitValue;
            if ($this->offsetValue > 0) {
                $sql .= ' OFFSET ' . (int) $this->offsetValue;
            }
        } elseif ($this->offsetValue > 0) {
            $sql .= ' LIMIT 18446744073709551615 OFFSET ' . (int) $this->offsetValue;
        }
        return $sql . $this->lock;
    }

    private function compileJoins(): string
    {
        $sql = '';
        foreach ($this->joins as $join) {
            $sql .= $join['sql'];
        }
        return $sql;
    }

    private function compileWhere(): string
    {
        $parts = [];
        foreach ($this->where as $q) {
            $parts[] = $this->compileQ($q, false);
        }
        foreach ($this->rawWhere as [$sql, $params]) {
            $parts[] = '(' . $sql . ')';
            $this->params = [...$this->params, ...$params];
        }
        return $parts === [] ? '' : ' WHERE ' . implode(' AND ', $parts);
    }

    private function compileOrder(): string
    {
        $order = $this->order ?? $this->meta->ordering;
        if ($order === []) {
            return '';
        }
        $parts = [];
        foreach ($order as $item) {
            if ($item === '?') {
                $parts[] = 'RAND()';
                continue;
            }
            $desc = str_starts_with($item, '-');
            $name = ltrim($item, '-');
            if (isset($this->annotations[$name]) || ($this->valueFields !== null && in_array($name, $this->valueFields, true) && !$this->meta->field($name))) {
                $expr = $this->q($name);
            } else {
                [$expr, $field, , $transform] = $this->resolve($name, true);
                // Columns compare exactly (utf8mb4_bin, like PostgreSQL) but sort by language rules.
                if ($transform === null && ($field instanceof CharField || $field instanceof TextField) && !$field instanceof ForeignKey) {
                    $expr .= ' COLLATE utf8mb4_unicode_ci';
                }
            }
            $parts[] = $expr . ($desc ? ' DESC' : ' ASC');
        }
        return ' ORDER BY ' . implode(', ', $parts);
    }

    private function compileQ(Q $q, bool $negatedContext): string
    {
        $negated = ($negatedContext xor $q->negated);
        $parts = [];
        foreach ($q->children as $child) {
            if ($child instanceof Q) {
                $parts[] = $this->compileQ($child, $negated);
            } else {
                $parts[] = $this->compileCondition($child[0], $child[1], $negated);
            }
        }
        if ($parts === []) {
            return '1=1';
        }
        $sql = count($parts) === 1 ? $parts[0] : '(' . implode(" {$q->connector} ", $parts) . ')';
        return $q->negated ? "NOT ({$sql})" : $sql;
    }

    /**
     * Resolve "booking__customer__phone__icontains" into [sql expression, field, lookup, transform].
     *
     * @return array{0:string, 1:Field, 2:string, 3:?string}
     */
    private function resolve(string $key, bool $forColumn = false): array
    {
        $parts = explode('__', $key);
        $meta = $this->meta;
        $alias = 't0';
        $path = '';
        $lookup = 'exact';
        $transform = null;
        $field = null;
        $expr = '';

        for ($i = 0, $n = count($parts); $i < $n; $i++) {
            $part = $parts[$i];
            if ($field !== null) {
                // Past the final field: transforms and lookups.
                if (in_array($part, self::TRANSFORMS, true) && $transform === null && ($field instanceof DateTimeField || $field instanceof DateField)) {
                    $transform = $part;
                    continue;
                }
                if (in_array($part, self::LOOKUPS, true) && $i === $n - 1 && !$forColumn) {
                    $lookup = $part;
                    continue;
                }
                throw new FieldError("Unsupported lookup '{$part}' in '{$key}'");
            }
            $f = $meta->field($part);
            if ($f === null) {
                throw new FieldError("Cannot resolve keyword '{$part}' into field of {$meta->model} (in '{$key}')");
            }
            $next = $parts[$i + 1] ?? null;
            $traverse = $f instanceof ForeignKey && $next !== null
                && !in_array($next, self::LOOKUPS, true)
                && !in_array($next, self::TRANSFORMS, true);
            if ($traverse) {
                $to = $f->to;
                $targetMeta = $to::meta();
                // "booking__id" / "booking__pk" can use the local column without a join.
                if (($next === 'pk' || $next === $targetMeta->pk->name) && ($parts[$i + 2] ?? null) === null) {
                    $field = $f;
                    $expr = "{$alias}." . $this->q($f->column());
                    $i++;
                    continue;
                }
                $path .= ($path === '' ? '' : '__') . $part;
                $alias = $this->join($path, $alias, $f, $targetMeta);
                $meta = $targetMeta;
                continue;
            }
            $field = $f;
            $expr = "{$alias}." . $this->q($f->column());
        }
        if ($field === null) {
            throw new FieldError("'{$key}' does not end in a field");
        }
        if ($transform !== null) {
            $expr = $this->applyTransform($expr, $transform, $field);
        }
        return [$expr, $field, $lookup, $transform];
    }

    private function join(string $path, string $fromAlias, ForeignKey $fk, Meta $target): string
    {
        if (isset($this->joins[$path])) {
            return $this->joins[$path]['alias'];
        }
        $alias = 't' . (count($this->joins) + 1);
        $this->joins[$path] = [
            'alias' => $alias,
            'sql' => ' LEFT JOIN ' . $this->q($target->table) . " AS {$alias} ON {$alias}." . $this->q($target->pk->column())
                . " = {$fromAlias}." . $this->q($fk->column()),
        ];
        return $alias;
    }

    private function applyTransform(string $expr, string $transform, Field $field): string
    {
        if ($field instanceof DateTimeField) {
            $offset = (new \DateTimeImmutable('now', local_tz()))->format('P');
            $expr = "CONVERT_TZ({$expr}, '+00:00', '{$offset}')";
        }
        return match ($transform) {
            'date' => "DATE({$expr})",
            'year' => "YEAR({$expr})",
            'month' => "MONTH({$expr})",
            'day' => "DAYOFMONTH({$expr})",
            'hour' => "HOUR({$expr})",
        };
    }

    private function lookupValue(Field $field, ?string $transform, mixed $value): mixed
    {
        if ($value instanceof Model) {
            $value = $value->pk;
        }
        if ($transform === 'date') {
            return (new DateField())->toDb($value);
        }
        if ($transform !== null) {
            return (int) $value;
        }
        if ($field instanceof DateField && $value instanceof \DateTimeInterface) {
            return $field->toDb($value);
        }
        return $field->toLookupValue($value);
    }

    private function compileCondition(string $key, mixed $value, bool $negated): string
    {
        [$expr, $field, $lookup, $transform] = $this->resolve($key);

        if ($value instanceof F) {
            $op = ['exact' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='][$lookup]
                ?? throw new FieldError("Lookup {$lookup} does not support F()");
            return "{$expr} {$op} " . $this->compileF($value);
        }
        if ($value instanceof QuerySet) {
            $value = $value->valuesList('pk');
        }

        $sql = match ($lookup) {
            'exact' => $value === null ? "{$expr} IS NULL" : $this->bind("{$expr} = ?", $this->lookupValue($field, $transform, $value)),
            'iexact' => $value === null ? "{$expr} IS NULL" : $this->bind("LOWER({$expr}) = LOWER(?)", (string) $value),
            'contains' => $this->bind("CAST({$expr} AS CHAR) COLLATE utf8mb4_bin LIKE ?", '%' . self::escapeLike((string) $value) . '%'),
            'icontains' => $this->bind("LOWER({$expr}) LIKE LOWER(?)", '%' . self::escapeLike((string) $value) . '%'),
            'startswith' => $this->bind("CAST({$expr} AS CHAR) COLLATE utf8mb4_bin LIKE ?", self::escapeLike((string) $value) . '%'),
            'istartswith' => $this->bind("LOWER({$expr}) LIKE LOWER(?)", self::escapeLike((string) $value) . '%'),
            'endswith' => $this->bind("CAST({$expr} AS CHAR) COLLATE utf8mb4_bin LIKE ?", '%' . self::escapeLike((string) $value)),
            'iendswith' => $this->bind("LOWER({$expr}) LIKE LOWER(?)", '%' . self::escapeLike((string) $value)),
            'gt' => $this->bind("{$expr} > ?", $this->lookupValue($field, $transform, $value)),
            'gte' => $this->bind("{$expr} >= ?", $this->lookupValue($field, $transform, $value)),
            'lt' => $this->bind("{$expr} < ?", $this->lookupValue($field, $transform, $value)),
            'lte' => $this->bind("{$expr} <= ?", $this->lookupValue($field, $transform, $value)),
            'isnull' => $value ? "{$expr} IS NULL" : "{$expr} IS NOT NULL",
            'range' => $this->bindMany("{$expr} BETWEEN ? AND ?", [
                $this->lookupValue($field, $transform, $value[0]),
                $this->lookupValue($field, $transform, $value[1]),
            ]),
            'in' => $this->compileIn($expr, $field, $transform, $value),
        };

        // Django's exclude() keeps rows where a nullable column is NULL.
        if ($negated && $field->null && !in_array($lookup, ['isnull'], true) && $value !== null) {
            $sql = "({$sql} AND {$expr} IS NOT NULL)";
        }
        return $sql;
    }

    private function compileIn(string $expr, Field $field, ?string $transform, mixed $values): string
    {
        $values = is_iterable($values) ? (is_array($values) ? $values : iterator_to_array($values, false)) : [$values];
        if ($values === []) {
            return '1=0';
        }
        $converted = array_map(fn ($v) => $this->lookupValue($field, $transform, $v), array_values($values));
        return $this->bindMany("{$expr} IN (" . implode(', ', array_fill(0, count($converted), '?')) . ')', $converted);
    }

    private function bind(string $sql, mixed $param): string
    {
        $this->params[] = $param;
        return $sql;
    }

    private function bindMany(string $sql, array $params): string
    {
        $this->params = [...$this->params, ...$params];
        return $sql;
    }

    private function compileF(F $f): string
    {
        [$expr] = $this->resolve($f->field, true);
        foreach ($f->ops as [$op, $operand]) {
            if ($operand instanceof F) {
                $expr = "({$expr} {$op} " . $this->compileF($operand) . ')';
            } else {
                $this->params[] = is_int($operand) ? $operand : Decimal::of($operand);
                $expr = "({$expr} {$op} ?)";
            }
        }
        return $expr;
    }

    private function compileAggregate(Aggregate $agg): string
    {
        if ($agg->field === '*' || ($agg->function === 'COUNT' && $agg->field === 'pk' && $agg->filter === null && !$agg->distinct)) {
            return 'COUNT(*)';
        }
        [$expr] = $this->resolve($agg->field, true);
        if ($agg->filter !== null) {
            $cond = $this->compileQ($agg->filter, false);
            $expr = "CASE WHEN {$cond} THEN {$expr} ELSE NULL END";
        }
        return $agg->function . '(' . ($agg->distinct ? 'DISTINCT ' : '') . $expr . ')';
    }

    private function convertAggregate(Aggregate $agg, mixed $value): mixed
    {
        if ($agg->function === 'COUNT') {
            return (int) $value;
        }
        if ($value === null) {
            return null;
        }
        if ($agg->field !== '*') {
            try {
                $field = $this->fieldForPath($agg->field);
            } catch (FieldError) {
                $field = null;
            }
            if ($field instanceof DecimalField) {
                return $agg->function === 'AVG' ? Decimal::round($value, $field->decimalPlaces) : Decimal::round($value, $field->decimalPlaces);
            }
            if ($field instanceof IntegerField && $agg->function !== 'AVG') {
                return (int) $value;
            }
            if ($field !== null && in_array($agg->function, ['MAX', 'MIN'], true)) {
                return $field->toPhp($value);
            }
        }
        return is_numeric($value) && $agg->function === 'AVG' ? (float) $value : $value;
    }

    private function fieldForPath(string $path): Field
    {
        $qs = clone $this;
        $qs->reset();
        return $qs->resolve($path, true)[1];
    }

    private function fetchValues(): array
    {
        if ($this->empty) {
            return [];
        }
        $this->reset();
        $sql = $this->compileSelect(null);
        $rows = DB::connection()->select($sql, $this->params);
        $fields = [];
        foreach ($this->valueFields as $name) {
            if (!isset($this->annotations[$name])) {
                $fields[$name] = $this->fieldForPath($name);
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $item = [];
            foreach ($fields as $name => $field) {
                $item[$name] = $field->toPhp($row[$name] ?? null);
            }
            foreach ($this->annotations as $alias => $agg) {
                $item[$alias] = $this->convertAggregate($agg, $row[$alias] ?? null);
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Batch-load a chain of foreign keys onto already fetched objects.
     * @param list<Model> $objects
     * @param list<string> $chain
     */
    private static function loadRelated(array $objects, array $chain): void
    {
        if ($objects === [] || $chain === []) {
            return;
        }
        $name = array_shift($chain);
        $meta = $objects[0]::meta();
        $fk = $meta->fields[$name] ?? null;
        if (!$fk instanceof ForeignKey) {
            throw new FieldError("selectRelated: '{$name}' is not a ForeignKey of {$meta->model}");
        }
        $needed = [];
        foreach ($objects as $obj) {
            if (!$obj->isRelatedLoaded($name)) {
                $id = $obj->attributes()[$fk->attname()] ?? null;
                if ($id !== null) {
                    $needed[$id] = true;
                }
            }
        }
        $to = $fk->to;
        $loaded = $needed === [] ? [] : $to::objects()->inBulk(array_keys($needed));
        $next = [];
        foreach ($objects as $obj) {
            if (!$obj->isRelatedLoaded($name)) {
                $id = $obj->attributes()[$fk->attname()] ?? null;
                $obj->setRelatedCache($name, $id === null ? null : ($loaded[$id] ?? null));
            }
            $rel = $obj->{$name};
            if ($rel !== null) {
                $next[spl_object_id($rel)] = $rel;
            }
        }
        if ($chain !== []) {
            self::loadRelated(array_values($next), $chain);
        }
    }

    private static function escapeLike(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
    }

    /** Drop lookups ("phone__iexact") and keep plain field values for create(). */
    private static function plainValues(array $lookup): array
    {
        $out = [];
        foreach ($lookup as $key => $value) {
            $key = (string) $key;
            if (str_ends_with($key, '__exact') || str_ends_with($key, '__iexact')) {
                $key = substr($key, 0, strrpos($key, '__'));
            }
            if (!str_contains($key, '__')) {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
