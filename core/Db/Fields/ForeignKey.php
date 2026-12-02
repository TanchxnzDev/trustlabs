<?php

declare(strict_types=1);

namespace Core\Db\Fields;

use Core\Db\Model;

/**
 * new ForeignKey(Booking::class, on_delete: ForeignKey::CASCADE, null: true, related_name: 'jobs')
 * The column is "<name>_id". on_delete is enforced by the database FOREIGN KEY constraint.
 */
class ForeignKey extends Field
{
    public const CASCADE = 'CASCADE';
    public const SET_NULL = 'SET NULL';
    public const PROTECT = 'RESTRICT';
    public const DO_NOTHING = 'NO ACTION';

    protected const EXTRA_OPTIONS = ['to', 'on_delete', 'related_name', 'db_constraint'];

    /** @var class-string<Model> */
    public string $to = '';
    public string $onDelete = self::CASCADE;
    public ?string $relatedName = null;
    public bool $dbConstraint = true;
    public bool $dbIndex = true;

    protected function positional(int $index, mixed $value): void
    {
        if ($index !== 0) {
            parent::positional($index, $value);
        }
        $this->to = $value;
    }

    protected function validateOptions(): void
    {
        if ($this->to === '') {
            throw new \InvalidArgumentException('ForeignKey needs a target model');
        }
        if ($this->onDelete === self::SET_NULL && !$this->null) {
            throw new \InvalidArgumentException('on_delete SET_NULL requires null: true');
        }
    }

    public function attname(): string
    {
        return $this->name . '_id';
    }

    public function target(): Field
    {
        $to = $this->to;
        return $to::meta()->pk;
    }

    public function dbType(): string
    {
        return $this->target()->dbType();
    }

    public function toPhp(mixed $value): mixed
    {
        if ($value instanceof Model) {
            return $value->pk;
        }
        return $this->target()->toPhp($value);
    }

    public function toDb(mixed $value): mixed
    {
        return $this->target()->toDb($this->toPhp($value));
    }

    public function isRelation(): bool
    {
        return true;
    }
}
