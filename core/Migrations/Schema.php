<?php

declare(strict_types=1);

namespace Core\Migrations;

use Core\Db\Connection;
use Core\Db\Fields\Field;
use Core\Db\Fields\ForeignKey;
use Core\Db\Model;

/**
 * Migration operations. Table definitions come from the model classes, so the model
 * stays the single source of truth (like Django's CreateModel / AddField).
 *
 * Note: MySQL commits DDL implicitly, so a migration is not wrapped in a transaction.
 */
final class Schema
{
    public function __construct(private readonly Connection $conn)
    {
    }

    public function connection(): Connection
    {
        return $this->conn;
    }

    /** @param class-string<Model> $model */
    public function createModel(string $model): void
    {
        $meta = $model::meta();
        $lines = [];
        foreach ($meta->fields as $field) {
            $lines[] = '  ' . $field->columnSql();
        }
        $lines[] = '  PRIMARY KEY (' . $this->q($meta->pk->column()) . ')';
        foreach ($meta->fields as $field) {
            if ($field->unique && !$field->primaryKey) {
                $lines[] = '  UNIQUE KEY ' . $this->q($this->indexName($meta->table, [$field->column()], 'uniq')) . ' (' . $this->q($field->column()) . ')';
            } elseif ($field->dbIndex && !$field->primaryKey) {
                $lines[] = '  KEY ' . $this->q($this->indexName($meta->table, [$field->column()], 'idx')) . ' (' . $this->q($field->column()) . ')';
            }
        }
        foreach ($meta->uniqueTogether as $fields) {
            $cols = array_map(fn (string $f) => $meta->fieldOrFail($f)->column(), $fields);
            $lines[] = '  UNIQUE KEY ' . $this->q($this->indexName($meta->table, $cols, 'uniq')) . ' (' . implode(', ', array_map([$this, 'q'], $cols)) . ')';
        }
        foreach ($meta->indexes as $index) {
            $cols = array_map(fn (string $f) => $meta->fieldOrFail(ltrim($f, '-'))->column(), $index['fields']);
            $name = $index['name'] ?? $this->indexName($meta->table, $cols, 'idx');
            $lines[] = '  KEY ' . $this->q($name) . ' (' . implode(', ', array_map([$this, 'q'], $cols)) . ')';
        }
        foreach ($meta->checks as $name => $condition) {
            $lines[] = '  CONSTRAINT ' . $this->q($name) . ' CHECK (' . $condition . ')';
        }
        $sql = 'CREATE TABLE ' . $this->q($meta->table) . " (\n" . implode(",\n", $lines)
            . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin";
        $this->conn->unprepared($sql);

        foreach ($meta->fields as $field) {
            if ($field instanceof ForeignKey && $field->dbConstraint) {
                $this->addForeignKey($meta->table, $field);
            }
        }
    }

    /** @param class-string<Model> $model */
    public function deleteModel(string $model): void
    {
        $this->dropTable($model::meta()->table);
    }

    /** @param class-string<Model> $model */
    public function addField(string $model, string $name, ?string $after = null): void
    {
        $meta = $model::meta();
        $field = $meta->fieldOrFail($name);
        $sql = 'ALTER TABLE ' . $this->q($meta->table) . ' ADD COLUMN ' . $this->columnForAdd($field)
            . ($after !== null ? ' AFTER ' . $this->q($meta->fieldOrFail($after)->column()) : '');
        $this->conn->unprepared($sql);
        if ($field->unique) {
            $this->conn->unprepared('ALTER TABLE ' . $this->q($meta->table) . ' ADD UNIQUE KEY '
                . $this->q($this->indexName($meta->table, [$field->column()], 'uniq')) . ' (' . $this->q($field->column()) . ')');
        } elseif ($field->dbIndex) {
            $this->conn->unprepared('ALTER TABLE ' . $this->q($meta->table) . ' ADD KEY '
                . $this->q($this->indexName($meta->table, [$field->column()], 'idx')) . ' (' . $this->q($field->column()) . ')');
        }
        if ($field instanceof ForeignKey && $field->dbConstraint) {
            $this->addForeignKey($meta->table, $field);
        }
    }

    /** Change type/nullability of an existing column to match the model. */
    public function alterField(string $model, string $name): void
    {
        $meta = $model::meta();
        $field = $meta->fieldOrFail($name);
        $this->conn->unprepared('ALTER TABLE ' . $this->q($meta->table) . ' MODIFY COLUMN ' . $field->columnSql());
    }

    public function removeField(string $table, string $column): void
    {
        $this->conn->unprepared('ALTER TABLE ' . $this->q($table) . ' DROP COLUMN ' . $this->q($column));
    }

    public function dropTable(string $table): void
    {
        $this->conn->unprepared('DROP TABLE IF EXISTS ' . $this->q($table));
    }

    public function hasTable(string $table): bool
    {
        return (bool) $this->conn->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table],
        );
    }

    public function hasColumn(string $table, string $column): bool
    {
        return (bool) $this->conn->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column],
        );
    }

    /** RunSQL */
    public function sql(string $sql, array $params = []): void
    {
        $params === [] ? $this->conn->unprepared($sql) : $this->conn->execute($sql, $params);
    }

    private function addForeignKey(string $table, ForeignKey $fk): void
    {
        $to = $fk->to;
        $target = $to::meta();
        $name = $this->indexName($table, [$fk->column()], 'fk');
        $this->conn->unprepared(
            'ALTER TABLE ' . $this->q($table) . ' ADD CONSTRAINT ' . $this->q($name)
            . ' FOREIGN KEY (' . $this->q($fk->column()) . ') REFERENCES ' . $this->q($target->table)
            . ' (' . $this->q($target->pk->column()) . ') ON DELETE ' . $fk->onDelete
        );
    }

    /** NOT NULL columns added to existing tables need a value for old rows. */
    private function columnForAdd(Field $field): string
    {
        $sql = $field->columnSql();
        if (!$field->null && $field->hasDefault()) {
            $default = $field->toDb($field->getDefault());
            if (is_scalar($default)) {
                $sql .= ' DEFAULT ' . (is_string($default) ? $this->conn->pdo()->quote($default) : (is_bool($default) ? (int) $default : $default));
            }
        }
        return $sql;
    }

    private function indexName(string $table, array $columns, string $suffix): string
    {
        $base = $table . '_' . implode('_', $columns);
        if (strlen($base) > 50) {
            $base = substr($base, 0, 41) . '_' . substr(md5($base), 0, 8);
        }
        return $base . '_' . $suffix;
    }

    private function q(string $name): string
    {
        return $this->conn->quoteName($name);
    }
}
