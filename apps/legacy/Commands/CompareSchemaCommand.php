<?php

declare(strict_types=1);

namespace Apps\legacy\Commands;

use Apps\legacy\LegacyTables;
use Apps\legacy\PgDump;
use Core\Console\Command;
use Core\Db\DB;

/**
 * Compares the old PostgreSQL schema (from the .sql dump) with the MySQL tables built from
 * our models: same tables, same columns, compatible types, same NULL rules, same UNIQUE keys.
 */
final class CompareSchemaCommand extends Command
{
    public string $name = 'compare_schema';
    public string $help = 'Compare old PostgreSQL dump schema with the MySQL schema: compare_schema <dump.sql>';

    public function handle(array $args, array $options): int
    {
        $dump = new PgDump($args[0] ?? throw new \InvalidArgumentException('Usage: compare_schema <dump.sql>'));
        $conn = DB::connection();
        $issues = 0;
        $models = [];
        foreach (LegacyTables::models() as $model) {
            $models[$model::table()] = $model;
        }

        foreach ($dump->tables as $table => $pgCols) {
            if (in_array($table, LegacyTables::SKIPPED, true)) {
                continue;
            }
            if (!isset($models[$table])) {
                $this->error("Table {$table}: no model");
                $issues++;
                continue;
            }
            $myCols = [];
            foreach ($conn->select('SELECT COLUMN_NAME, COLUMN_TYPE, DATA_TYPE, IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $row) {
                $myCols[$row['COLUMN_NAME']] = $row;
            }
            foreach ($pgCols as $col => $info) {
                if (!isset($myCols[$col])) {
                    $this->error("{$table}.{$col}: missing in MySQL");
                    $issues++;
                    continue;
                }
                $my = $myCols[$col];
                if ($info['nullable'] !== ($my['IS_NULLABLE'] === 'YES')) {
                    $this->error("{$table}.{$col}: NULL differs (pg " . ($info['nullable'] ? 'NULL' : 'NOT NULL') . ", mysql {$my['IS_NULLABLE']})");
                    $issues++;
                }
                $problem = self::typeProblem($info['type'], $my);
                if ($problem !== null) {
                    $this->error("{$table}.{$col}: {$problem}");
                    $issues++;
                }
            }
            foreach (array_keys($myCols) as $col) {
                if (!isset($pgCols[$col])) {
                    $this->error("{$table}.{$col}: extra column in MySQL");
                    $issues++;
                }
            }
            $myUniques = [];
            foreach ($conn->select('SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 AND INDEX_NAME <> \'PRIMARY\' GROUP BY INDEX_NAME', [$table]) as $row) {
                $cols = explode(',', $row['cols']);
                sort($cols);
                $myUniques[] = implode(',', $cols);
            }
            foreach ($dump->uniques[$table] ?? [] as $cols) {
                sort($cols);
                if (!in_array(implode(',', $cols), $myUniques, true)) {
                    $this->error("{$table}: UNIQUE(" . implode(',', $cols) . ') missing in MySQL');
                    $issues++;
                }
            }
            $this->line(sprintf('  %-28s %2d columns checked', $table, count($pgCols)));
        }
        foreach ($models as $table => $model) {
            if (!isset($dump->tables[$table])) {
                $this->error("Model table {$table} does not exist in the dump");
                $issues++;
            }
        }
        if ($issues === 0) {
            $this->success('Schema matches the PostgreSQL dump.');
            return 0;
        }
        $this->error("{$issues} difference(s).");
        return 1;
    }

    private static function typeProblem(string $pg, array $my): ?string
    {
        $type = strtolower($my['DATA_TYPE']);
        $ok = match (true) {
            $pg === 'bigint' => $type === 'bigint',
            $pg === 'integer' => $type === 'int',
            $pg === 'smallint' => $type === 'smallint',
            $pg === 'boolean' => $type === 'tinyint',
            $pg === 'text' => in_array($type, ['longtext', 'text', 'mediumtext'], true),
            $pg === 'jsonb' || $pg === 'json' => in_array($type, ['json', 'longtext'], true),
            $pg === 'uuid' => $type === 'char' && (int) $my['CHARACTER_MAXIMUM_LENGTH'] === 36,
            $pg === 'date' => $type === 'date',
            $pg === 'time without time zone' => $type === 'time',
            $pg === 'timestamp with time zone' => $type === 'datetime',
            (bool) preg_match('/^character varying\((\d+)\)$/', $pg, $m) => $type === 'varchar' && (int) $my['CHARACTER_MAXIMUM_LENGTH'] === (int) $m[1],
            (bool) preg_match('/^numeric\((\d+),(\d+)\)$/', $pg, $m) => $type === 'decimal' && (int) $my['NUMERIC_PRECISION'] === (int) $m[1] && (int) $my['NUMERIC_SCALE'] === (int) $m[2],
            default => false,
        };
        return $ok ? null : "type pg '{$pg}' vs mysql '{$my['COLUMN_TYPE']}'";
    }
}
