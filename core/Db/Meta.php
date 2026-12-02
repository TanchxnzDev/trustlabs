<?php

declare(strict_types=1);

namespace Core\Db;

use Core\Db\Fields\BigAutoField;
use Core\Db\Fields\Field;
use Core\Db\Fields\ForeignKey;

/** Model._meta: table name, fields, primary key, ordering, constraints. */
final class Meta
{
    /** @var array<string, Field> name => field */
    public array $fields = [];
    /** @var array<string, Field> attname => field (booking_id => booking FK) */
    public array $byAttname = [];
    public Field $pk;

    /**
     * @param class-string<Model> $model
     * @param array<string, Field> $fields
     */
    public function __construct(
        public readonly string $model,
        public readonly string $table,
        array $fields,
        public readonly array $ordering = [],
        public readonly array $uniqueTogether = [],
        public readonly array $indexes = [],
        public readonly array $checks = [],
    ) {
        $hasPk = false;
        foreach ($fields as $field) {
            if ($field->primaryKey) {
                $hasPk = true;
            }
        }
        if (!$hasPk) {
            $fields = ['id' => new BigAutoField()] + $fields;
        }
        foreach ($fields as $name => $field) {
            $field->bind($model, $name);
            $this->fields[$name] = $field;
            $this->byAttname[$field->attname()] = $field;
            if ($field->primaryKey) {
                $this->pk = $field;
            }
        }
    }

    public function field(string $name): ?Field
    {
        if ($name === 'pk') {
            return $this->pk;
        }
        return $this->fields[$name] ?? $this->byAttname[$name] ?? null;
    }

    public function fieldOrFail(string $name): Field
    {
        return $this->field($name) ?? throw new FieldError("Cannot resolve keyword '{$name}' into field of {$this->model}. Choices: " . implode(', ', array_keys($this->fields)));
    }

    /** @return list<ForeignKey> */
    public function relations(): array
    {
        return array_values(array_filter($this->fields, fn (Field $f) => $f instanceof ForeignKey));
    }
}
