<?php

declare(strict_types=1);

namespace Apps\legacy;

use Apps\bookings\Models\BookingPhoto;
use Apps\customers\Models\TopupRequest;
use Core\Db\Connection;
use Core\Db\Fields\FileField;
use Core\Db\Model;
use Core\Support\Decimal;

/**
 * Copies the old PostgreSQL data (plain .sql dump) into MySQL, keeping every id,
 * then copies media files and checks row counts and money totals.
 */
final class Importer
{
    /** @var list<string> */
    public array $log = [];
    /** @var array<string, array{source:int, imported:int}> */
    public array $counts = [];
    /** @var list<string> */
    public array $problems = [];
    /** @var array{referenced:int, copied:int, missing:list<string>, unreferenced:list<string>} */
    public array $media = ['referenced' => 0, 'copied' => 0, 'missing' => [], 'unreferenced' => []];

    public function __construct(
        private readonly Connection $conn,
        private readonly PgDump $dump,
        private readonly ?string $mediaSource,
        private readonly string $mediaTarget,
    ) {
    }

    public function targetHasData(): bool
    {
        foreach (LegacyTables::models() as $model) {
            if ($model::objects()->exists()) {
                return true;
            }
        }
        return false;
    }

    /** Delete existing rows (children first). */
    public function wipe(): void
    {
        foreach (array_reverse(LegacyTables::models()) as $model) {
            $this->conn->execute('DELETE FROM `' . $model::table() . '`');
        }
        $this->log[] = 'Existing rows deleted.';
    }

    public function run(): void
    {
        $known = array_map(fn (string $m) => $m::table(), LegacyTables::models());
        foreach ($this->dump->dataTables() as $table) {
            if (!in_array($table, $known, true) && !in_array($table, LegacyTables::SKIPPED, true)) {
                $this->problems[] = "Dump table {$table} is not imported (no model)";
            }
        }

        $this->conn->atomic(function (): void {
            foreach (LegacyTables::models() as $model) {
                $this->importTable($model);
            }
        });
        $this->resetAutoIncrement();
        $this->verifyMoney();
        if ($this->mediaSource !== null) {
            $this->copyMedia();
        }
    }

    /** @param class-string<Model> $model */
    private function importTable(string $model): void
    {
        $meta = $model::meta();
        $table = $meta->table;
        $source = 0;
        $imported = 0;
        $columns = null;
        $batch = [];
        foreach ($this->dump->rows($table) as $row) {
            $source++;
            $values = [];
            foreach ($meta->fields as $field) {
                $col = $field->column();
                if (!array_key_exists($col, $row)) {
                    throw new \RuntimeException("{$table}.{$col} not found in dump");
                }
                $raw = $row[$col];
                $values[$col] = $raw === null ? null : $field->toDb($field->toPhp($raw));
            }
            $columns ??= array_keys($values);
            $batch[] = $values;
            if (count($batch) >= 200) {
                $imported += $this->insert($table, $columns, $batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $imported += $this->insert($table, $columns, $batch);
        }
        $this->counts[$table] = ['source' => $source, 'imported' => $imported];
        if ($source !== $imported) {
            $this->problems[] = "{$table}: {$source} rows in dump, {$imported} imported";
        }
    }

    private function insert(string $table, array $columns, array $rows): int
    {
        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $columns) . '`) VALUES '
            . implode(', ', array_fill(0, count($rows), $placeholders));
        $params = [];
        foreach ($rows as $row) {
            foreach ($columns as $c) {
                $params[] = $row[$c];
            }
        }
        return $this->conn->execute($sql, $params);
    }

    /** Continue numbering after the old sequence so ids are never reused. */
    private function resetAutoIncrement(): void
    {
        foreach (LegacyTables::models() as $model) {
            $meta = $model::meta();
            if (!$meta->pk->isAutoIncrement()) {
                continue;
            }
            $table = $meta->table;
            $max = (int) $this->conn->scalar('SELECT COALESCE(MAX(`' . $meta->pk->column() . '`), 0) FROM `' . $table . '`');
            $seq = $this->dump->sequences[$table . '_id_seq'] ?? 0;
            $next = max($max, $seq) + 1;
            $this->conn->unprepared("ALTER TABLE `{$table}` AUTO_INCREMENT = {$next}");
        }
        $this->log[] = 'AUTO_INCREMENT continued from the old sequences.';
    }

    /** Sum every money column in the dump and in MySQL; they must be identical. */
    private function verifyMoney(): void
    {
        foreach (LegacyTables::MONEY as $table => $columns) {
            $sums = array_fill_keys($columns, '0');
            foreach ($this->dump->rows($table) as $row) {
                foreach ($columns as $c) {
                    if ($row[$c] !== null) {
                        $sums[$c] = bcadd($sums[$c], $row[$c], 2);
                    }
                }
            }
            foreach ($columns as $c) {
                $mysql = Decimal::round($this->conn->scalar("SELECT COALESCE(SUM(`{$c}`), 0) FROM `{$table}`"));
                $pg = Decimal::round($sums[$c]);
                $this->counts["{$table}.{$c} (sum)"] = ['source' => $pg, 'imported' => $mysql];
                if ($pg !== $mysql) {
                    $this->problems[] = "Money mismatch {$table}.{$c}: dump {$pg}, mysql {$mysql}";
                }
            }
        }
    }

    private function copyMedia(): void
    {
        $src = rtrim(str_replace('\\', '/', (string) $this->mediaSource), '/');
        if (!is_dir($src)) {
            $this->problems[] = "Media folder not found: {$src}";
            return;
        }
        $referenced = [];
        foreach ([[BookingPhoto::class, 'photo'], [TopupRequest::class, 'slip_photo']] as [$model, $field]) {
            foreach ($model::objects()->filter([$field . '__isnull' => false])->exclude([$field => ''])->valuesList($field) as $path) {
                $referenced[ltrim((string) $path, '/')] = true;
            }
        }
        $this->media['referenced'] = count($referenced);

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        $present = [];
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile() || in_array($file->getFilename(), ['.DS_Store', 'Thumbs.db'], true)) {
                continue;
            }
            $rel = ltrim(substr(str_replace('\\', '/', $file->getPathname()), strlen($src)), '/');
            $present[$rel] = true;
            $target = $this->mediaTarget . '/' . $rel;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0775, true);
            }
            if (!is_file($target) || filesize($target) !== $file->getSize()) {
                copy($file->getPathname(), $target);
            }
            $this->media['copied']++;
            if (!isset($referenced[$rel])) {
                $this->media['unreferenced'][] = $rel;
            }
        }
        foreach (array_keys($referenced) as $rel) {
            if (!isset($present[$rel])) {
                $this->media['missing'][] = $rel;
            }
        }
        if ($this->media['missing'] !== []) {
            $this->problems[] = count($this->media['missing']) . ' referenced file(s) missing from the media backup';
        }
    }
}
