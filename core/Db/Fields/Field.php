<?php

declare(strict_types=1);

namespace Core\Db\Fields;

use Core\Db\NotProvided;

/**
 * Base model field (django.db.models.Field). Options use Django's names:
 *   new CharField(max_length: 100, null: true, blank: true, default: '', unique: true,
 *                 db_index: true, db_column: 'x', choices: ['a' => 'A'], help_text: '...')
 */
abstract class Field
{
    public string $name = '';
    /** @var class-string */
    public string $model = '';

    public bool $null = false;
    public bool $blank = false;
    public bool $unique = false;
    public bool $dbIndex = false;
    public bool $primaryKey = false;
    public ?string $dbColumn = null;
    /** @var array<string|int, string> */
    public array $choices = [];
    public string $verboseName = '';
    public string $helpText = '';
    public mixed $default;

    /** Option keys this field accepts on top of the common ones. */
    protected const EXTRA_OPTIONS = [];
    private const COMMON = ['null', 'blank', 'unique', 'db_index', 'primary_key', 'db_column', 'choices', 'default', 'verbose_name', 'help_text', 'editable'];

    public function __construct(mixed ...$options)
    {
        $this->default = NotProvided::instance();
        foreach ($options as $key => $value) {
            if (is_int($key)) {
                $this->positional($key, $value);
                continue;
            }
            if (!in_array($key, self::COMMON, true) && !in_array($key, static::EXTRA_OPTIONS, true)) {
                throw new \InvalidArgumentException(static::class . " does not accept option '{$key}'");
            }
            match ($key) {
                'null' => $this->null = (bool) $value,
                'blank' => $this->blank = (bool) $value,
                'unique' => $this->unique = (bool) $value,
                'db_index' => $this->dbIndex = (bool) $value,
                'primary_key' => $this->primaryKey = (bool) $value,
                'db_column' => $this->dbColumn = $value,
                'choices' => $this->choices = $value,
                'default' => $this->default = $value,
                'verbose_name' => $this->verboseName = (string) $value,
                'help_text' => $this->helpText = (string) $value,
                'editable' => null,
                default => $this->option($key, $value),
            };
        }
        $this->validateOptions();
    }

    protected function positional(int $index, mixed $value): void
    {
        throw new \InvalidArgumentException(static::class . ' does not take positional arguments');
    }

    protected function option(string $key, mixed $value): void
    {
        $prop = lcfirst(str_replace('_', '', ucwords($key, '_')));
        $this->{$prop} = $value;
    }

    protected function validateOptions(): void
    {
    }

    public function bind(string $model, string $name): void
    {
        $this->model = $model;
        $this->name = $name;
    }

    /** Attribute name on the instance (ForeignKey "booking" -> "booking_id"). */
    public function attname(): string
    {
        return $this->name;
    }

    public function column(): string
    {
        return $this->dbColumn ?? $this->attname();
    }

    public function hasDefault(): bool
    {
        return !$this->default instanceof NotProvided;
    }

    public function getDefault(): mixed
    {
        if ($this->hasDefault()) {
            return is_callable($this->default) && !is_string($this->default) ? ($this->default)() : $this->default;
        }
        return $this->null ? null : $this->emptyDefault();
    }

    /** Value a NOT NULL field gets when no default is given ('' for strings, like Django). */
    protected function emptyDefault(): mixed
    {
        return null;
    }

    /** SQL column type, e.g. VARCHAR(100). */
    abstract public function dbType(): string;

    /** Convert a database value to PHP. */
    public function toPhp(mixed $value): mixed
    {
        return $value;
    }

    /** Convert a PHP value to a database parameter. */
    public function toDb(mixed $value): mixed
    {
        return $value;
    }

    /** Value used when comparing in a lookup (filter params). */
    public function toLookupValue(mixed $value): mixed
    {
        return $this->toDb($this->toPhp($value));
    }

    public function isRelation(): bool
    {
        return false;
    }

    public function isAutoIncrement(): bool
    {
        return false;
    }

    public function choiceLabel(mixed $value): string
    {
        return (string) ($this->choices[$value] ?? $value ?? '');
    }

    /** Column definition for CREATE TABLE. */
    public function columnSql(): string
    {
        $sql = '`' . $this->column() . '` ' . $this->dbType() . ($this->null ? ' NULL' : ' NOT NULL');
        if ($this->isAutoIncrement()) {
            $sql .= ' AUTO_INCREMENT';
        }
        return $sql;
    }
}
