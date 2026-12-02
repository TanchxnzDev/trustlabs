<?php

declare(strict_types=1);

namespace Core\Db;

use Core\Db\Fields\DateField;
use Core\Db\Fields\DateTimeField;
use Core\Db\Fields\Field;
use Core\Db\Fields\ForeignKey;
use JsonSerializable;

/**
 * Base model (django.db.models.Model).
 *
 *   final class Brand extends Model {
 *       protected static string $table = 'brands';
 *       protected static array $ordering = ['name'];
 *       protected static function fields(): array {
 *           return ['name' => new CharField(max_length: 100, unique: true)];
 *       }
 *   }
 *
 *   $brand = Brand::objects()->get(['pk' => 3]);
 *   $brand->name = 'Chanel'; $brand->save();
 *
 * Foreign keys: $job->booking (loads the Booking), $job->booking_id (raw id).
 *
 * @property mixed $pk
 */
abstract class Model implements JsonSerializable
{
    protected static string $table = '';
    protected static array $ordering = [];
    /** @var list<list<string>> */
    protected static array $uniqueTogether = [];
    /** @var list<array{fields: list<string>, name?: string}> */
    protected static array $indexes = [];
    /** @var array<string, string> constraint name => SQL condition */
    protected static array $checks = [];

    /** @var array<class-string, Meta> */
    private static array $metaCache = [];

    /** @var array<string, mixed> attname => PHP value */
    protected array $attributes = [];
    /** @var array<string, ?Model> loaded related objects */
    protected array $related = [];
    /** Extra values from annotate() / raw columns. */
    protected array $extra = [];
    /** False until the row exists in the database (Django: _state.adding = True). */
    public bool $exists = false;

    /** @return array<string, Field> */
    abstract protected static function fields(): array;

    public function __construct(array $values = [])
    {
        foreach (static::meta()->fields as $field) {
            if ($field->isAutoIncrement()) {
                $this->attributes[$field->attname()] = null;
                continue;
            }
            $this->attributes[$field->attname()] = $field->toPhp($field->getDefault());
        }
        $this->fill($values);
    }

    public static function meta(): Meta
    {
        return self::$metaCache[static::class] ??= new Meta(
            static::class,
            static::$table !== '' ? static::$table : self::defaultTable(),
            static::fields(),
            static::$ordering,
            static::$uniqueTogether,
            static::$indexes,
            static::$checks,
        );
    }

    private static function defaultTable(): string
    {
        $short = substr(strrchr('\\' . static::class, '\\'), 1);
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));
    }

    public static function table(): string
    {
        return static::meta()->table;
    }

    /** @return QuerySet<static> */
    public static function objects(): QuerySet
    {
        return new QuerySet(static::class);
    }

    public static function create(array $values): static
    {
        $obj = new static($values);
        $obj->save();
        return $obj;
    }

    /** Build an instance from a database row (column => value). */
    public static function fromRow(array $row): static
    {
        $obj = (new \ReflectionClass(static::class))->newInstanceWithoutConstructor();
        $meta = static::meta();
        foreach ($meta->fields as $field) {
            $col = $field->column();
            $obj->attributes[$field->attname()] = array_key_exists($col, $row) ? $field->toPhp($row[$col]) : null;
            unset($row[$col]);
        }
        $obj->extra = $row;
        $obj->exists = true;
        return $obj;
    }

    public function fill(array $values): static
    {
        foreach ($values as $key => $value) {
            $this->__set((string) $key, $value);
        }
        return $this;
    }

    public function __get(string $name): mixed
    {
        $meta = static::meta();
        if ($name === 'pk') {
            return $this->attributes[$meta->pk->attname()] ?? null;
        }
        if (array_key_exists($name, $this->attributes)) {
            return $this->attributes[$name];
        }
        $field = $meta->fields[$name] ?? null;
        if ($field instanceof ForeignKey) {
            return $this->getRelated($field);
        }
        if (array_key_exists($name, $this->extra)) {
            return $this->extra[$name];
        }
        $method = 'get' . str_replace('_', '', ucwords($name, '_'));
        if (method_exists($this, $method)) {
            return $this->{$method}();
        }
        throw new FieldError(static::class . " has no attribute '{$name}'");
    }

    public function __set(string $name, mixed $value): void
    {
        $meta = static::meta();
        if ($name === 'pk') {
            $name = $meta->pk->attname();
        }
        $field = $meta->fields[$name] ?? $meta->byAttname[$name] ?? null;
        if ($field === null) {
            $this->extra[$name] = $value;
            return;
        }
        if ($field instanceof ForeignKey) {
            if ($name === $field->name) {
                // $job->booking = $booking (or null)
                $this->related[$field->name] = $value instanceof Model ? $value : null;
                if ($value !== null && !$value instanceof Model) {
                    unset($this->related[$field->name]);
                }
            } else {
                unset($this->related[$field->name]);
            }
        }
        $this->attributes[$field->attname()] = $field->toPhp($value);
    }

    public function __isset(string $name): bool
    {
        if ($name === 'pk' || array_key_exists($name, $this->attributes) || array_key_exists($name, $this->extra)) {
            return true;
        }
        return isset(static::meta()->fields[$name]);
    }

    private function getRelated(ForeignKey $field): ?Model
    {
        if (array_key_exists($field->name, $this->related)) {
            return $this->related[$field->name];
        }
        $id = $this->attributes[$field->attname()] ?? null;
        $to = $field->to;
        $obj = $id === null ? null : $to::objects()->filter(['pk' => $id])->first();
        return $this->related[$field->name] = $obj;
    }

    /** Used by select_related() to attach pre-loaded objects. */
    public function setRelatedCache(string $name, ?Model $obj): void
    {
        $this->related[$name] = $obj;
    }

    public function isRelatedLoaded(string $name): bool
    {
        return array_key_exists($name, $this->related);
    }

    /** Raw attribute values (attname => PHP value). */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function extra(): array
    {
        return $this->extra;
    }

    /**
     * INSERT or UPDATE. $updateFields limits the UPDATE to some columns (update_fields=[...]).
     * auto_now fields are always refreshed.
     */
    public function save(?array $updateFields = null): static
    {
        $meta = static::meta();
        $conn = DB::connection();
        $adding = !$this->exists;

        foreach ($meta->fields as $field) {
            if ($field instanceof DateTimeField || $field instanceof DateField) {
                $new = $field->preSave($adding, $this->attributes[$field->attname()] ?? null);
                if ($new !== ($this->attributes[$field->attname()] ?? null)) {
                    $this->attributes[$field->attname()] = $new;
                    if ($updateFields !== null && $field->autoNow) {
                        $updateFields[] = $field->name;
                    }
                }
            }
        }

        if ($adding) {
            $cols = [];
            $params = [];
            foreach ($meta->fields as $field) {
                $value = $this->attributes[$field->attname()] ?? null;
                if ($field->isAutoIncrement() && $value === null) {
                    continue;
                }
                $cols[] = $conn->quoteName($field->column());
                $params[] = $field->toDb($value);
            }
            $sql = 'INSERT INTO ' . $conn->quoteName($meta->table)
                . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
            $conn->execute($sql, $params);
            if ($meta->pk->isAutoIncrement() && $this->attributes[$meta->pk->attname()] === null) {
                $this->attributes[$meta->pk->attname()] = $meta->pk->toPhp($conn->lastInsertId());
            }
            $this->exists = true;
            return $this;
        }

        $sets = [];
        $params = [];
        $names = $updateFields === null ? array_keys($meta->fields) : array_unique($updateFields);
        foreach ($names as $name) {
            $field = $meta->fieldOrFail($name);
            if ($field->primaryKey) {
                continue;
            }
            $sets[] = $conn->quoteName($field->column()) . ' = ?';
            $params[] = $field->toDb($this->attributes[$field->attname()] ?? null);
        }
        if ($sets === []) {
            return $this;
        }
        $params[] = $meta->pk->toDb($this->pk);
        $conn->execute(
            'UPDATE ' . $conn->quoteName($meta->table) . ' SET ' . implode(', ', $sets)
            . ' WHERE ' . $conn->quoteName($meta->pk->column()) . ' = ?',
            $params,
        );
        return $this;
    }

    public function delete(): int
    {
        if (!$this->exists) {
            throw new \LogicException(static::class . ' object can\'t be deleted because it was never saved.');
        }
        $count = static::objects()->filter(['pk' => $this->pk])->delete();
        $this->exists = false;
        return $count;
    }

    /** Reload all columns (or some) from the database. */
    public function refreshFromDb(?array $fields = null): static
    {
        $fresh = static::objects()->get(['pk' => $this->pk]);
        foreach (static::meta()->fields as $field) {
            if ($fields === null || in_array($field->name, $fields, true)) {
                $this->attributes[$field->attname()] = $fresh->attributes[$field->attname()];
                unset($this->related[$field->name]);
            }
        }
        return $this;
    }

    /** Choice label of a field (get_FOO_display). */
    public function display(string $field): string
    {
        $f = static::meta()->fieldOrFail($field);
        return $f->choiceLabel($this->attributes[$f->attname()] ?? null);
    }

    public function is(?Model $other): bool
    {
        return $other !== null && $other::class === static::class && $other->pk !== null && $other->pk === $this->pk;
    }

    public function toArray(): array
    {
        $out = [];
        foreach (static::meta()->fields as $field) {
            $out[$field->attname()] = $this->attributes[$field->attname()] ?? null;
        }
        return $out + $this->extra;
    }

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        $short = substr(strrchr('\\' . static::class, '\\'), 1);
        return "{$short} object ({$this->pk})";
    }
}
